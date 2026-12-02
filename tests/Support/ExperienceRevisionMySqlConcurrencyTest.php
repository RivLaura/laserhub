<?php

use App\Actions\Experiences\ResubmitApprovedExperience;
use App\Actions\Experiences\StoreHatchConfigurations;
use App\Actions\Experiences\StorePhoto;
use App\Actions\Experiences\StoreTechnicalParameters;
use App\Actions\Experiences\SubmitExperienceRevision;
use App\Actions\Experiences\UpdateExperienceRevision;
use App\Actions\Experiences\UpdateExperienceRevisionContent;
use App\Actions\Experiences\UpdateTechnicalInformation;
use App\Actions\Moderations\ApproveExperienceRevision;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\LaserTechnology;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    if (DB::getDefaultConnection() !== 'mysql'
        || config('database.connections.mysql.database') !== 'scrum243_testing'
        || config('database.connections.mysql.host') !== '127.0.0.1'
        || filled(config('database.connections.mysql.url'))
        || getenv('SCRUM243_ISOLATED_MYSQL') !== '1'
        || ! function_exists('pcntl_fork')) {
        $this->markTestSkipped('Requires opt-in, isolated scrum243_testing MySQL and pcntl.');
    }

    $server = DB::selectOne('SELECT VERSION() AS version, @@transaction_isolation AS isolation_level');
    expect($server->version)->toStartWith('8.4.')
        ->and($server->isolation_level)->toBe('REPEATABLE-READ');

    $this->artisan('migrate:fresh', ['--no-interaction' => true])->assertSuccessful();
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('experience_photos');
});

function mysqlRevisionFixture(bool $approved = false, ?string $title = null, bool $withPhoto = true): array
{
    $owner = User::factory()->create();
    $owner->assignRole('usuario');
    $experience = $owner->experiences()->create([
        'status' => $approved ? Experience::STATUS_APPROVED : Experience::STATUS_PENDING,
    ]);
    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'title' => $title ?? 'Título original',
        'description' => 'Descripción original',
        'result' => 'Resultado original',
        'material_id' => Material::create(['name' => 'MDF', 'active' => true])->id,
        'work_type_id' => WorkType::create(['name' => 'Corte', 'active' => true])->id,
        'laser_technology_id' => LaserTechnology::create(['name' => 'CO2', 'active' => true])->id,
        'observations' => 'Observación histórica',
    ]);

    if (! $approved && $withPhoto) {
        app(StorePhoto::class)->execute($owner, $revision, UploadedFile::fake()->image('original.jpg'));
    }

    return [$owner, $experience, $revision];
}

/**
 * Run the worker while the parent holds the parent-row lock. Release it only
 * after InnoDB reports a lock wait from the worker against this session.
 */
function runExperienceLockRace(
    ExperienceRevision $revision,
    bool $snapshot,
    Closure $parentWrite,
    Closure $workerWrite
): array {
    DB::disconnect();
    [$parentSocket, $childSocket] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    stream_set_timeout($parentSocket, 15);
    stream_set_timeout($childSocket, 15);
    $pid = pcntl_fork();

    if ($pid === -1) {
        throw new RuntimeException('Could not start the MySQL worker.');
    }

    if ($pid === 0) {
        fclose($parentSocket);

        try {
            DB::statement('SET SESSION innodb_lock_wait_timeout = 10');
            $session = DB::selectOne('SELECT CONNECTION_ID() AS id, @@transaction_isolation AS isolation_level');

            if (fgets($childSocket) !== "start\n") {
                throw new RuntimeException('The parent did not signal its write.');
            }

            DB::beginTransaction();
            $old = $snapshot ? ExperienceRevision::query()->findOrFail($revision->id) : null;

            fwrite($childSocket, json_encode([
                'id' => $session->id,
                'isolation' => $session->isolation_level,
                'observed_title' => $old?->title,
                'observed_submitted_at' => $old?->submitted_at,
            ], JSON_THROW_ON_ERROR)."\n");

            try {
                $result = $workerWrite();
                DB::commit();
                $reply = ['outcome' => 'committed', 'title' => $result->title];
            } catch (AuthorizationException) {
                DB::rollBack();
                $reply = ['outcome' => 'denied'];
            } catch (ValidationException $exception) {
                DB::rollBack();
                $reply = ['outcome' => 'invalid', 'fields' => array_keys($exception->errors())];
            }
        } catch (Throwable $exception) {
            $reply = ['outcome' => 'unexpected', 'error' => $exception::class.' '.$exception->getMessage()];
        }

        fwrite($childSocket, json_encode($reply, JSON_THROW_ON_ERROR)."\n");
        fclose($childSocket);

        exit(0);
    }

    fclose($childSocket);

    try {
        $parentSession = DB::selectOne('SELECT CONNECTION_ID() AS id');
        DB::beginTransaction();
        Experience::query()->whereKey($revision->experience_id)->lockForUpdate()->firstOrFail();
        $parentWrite();
        fwrite($parentSocket, "start\n");
        $worker = json_decode((string) fgets($parentSocket), true, flags: JSON_THROW_ON_ERROR);

        expect($worker['isolation'])->toBe('REPEATABLE-READ')
            ->and((int) $worker['id'])->not->toBe((int) $parentSession->id);

        if ($snapshot) {
            expect($worker['observed_title'])->toBe($revision->title)
                ->and($worker['observed_submitted_at'])->toBeNull();
        }

        $deadline = hrtime(true) + 5_000_000_000;

        do {
            $wait = DB::selectOne(<<<'SQL'
                SELECT 1 AS waiting
                FROM performance_schema.data_lock_waits AS waits
                JOIN performance_schema.threads AS waiter ON waiter.THREAD_ID = waits.REQUESTING_THREAD_ID
                JOIN performance_schema.threads AS blocker ON blocker.THREAD_ID = waits.BLOCKING_THREAD_ID
                JOIN performance_schema.data_locks AS requested
                  ON requested.ENGINE_LOCK_ID = waits.REQUESTING_ENGINE_LOCK_ID
                WHERE waiter.PROCESSLIST_ID = ? AND blocker.PROCESSLIST_ID = ?
                  AND requested.OBJECT_NAME = 'experiences'
                LIMIT 1
                SQL, [$worker['id'], $parentSession->id]);

            if ($wait === null) {
                usleep(10_000);
            }
        } while ($wait === null && hrtime(true) < $deadline);

        expect($wait)->not->toBeNull('InnoDB must confirm the worker waits for the parent experience lock.');
        DB::commit();

        return json_decode((string) fgets($parentSocket), true, flags: JSON_THROW_ON_ERROR);
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack(0);
        }

        fclose($parentSocket);
        pcntl_waitpid($pid, $status);
    }
}

test('submission commits before an editor acquires the lock', function (string $operation, bool $snapshot) {
    [$owner, $experience, $revision] = mysqlRevisionFixture();
    $before = $revision->getAttributes();
    $response = runExperienceLockRace(
        $revision,
        $snapshot,
        fn () => app(SubmitExperienceRevision::class)->execute($owner, $revision),
        fn () => match ($operation) {
            'descriptive' => app(UpdateExperienceRevision::class)->execute($owner, $revision, ['title' => 'Edición tardía']),
            'technical' => app(UpdateTechnicalInformation::class)->execute($owner, $revision, [
                'material_id' => $revision->material_id,
                'work_type_id' => $revision->work_type_id,
                'laser_technology_id' => $revision->laser_technology_id,
                'material_color' => 'Negro',
            ]),
            'combined' => app(UpdateExperienceRevisionContent::class)->execute($owner, $experience->id, $revision->id, [
                ...$revision->only(['description', 'result', 'material_id', 'work_type_id']),
                'title' => 'Edición tardía',
                'material_color' => 'Negro',
            ]),
        }
    );

    $current = $revision->fresh();
    expect($response)->toBe(['outcome' => 'denied'])
        ->and($current->submitted_at)->not->toBeNull()
        ->and($current->only(['title', 'description', 'result', 'observations']))->toBe(
            array_intersect_key($before, array_flip(['title', 'description', 'result', 'observations']))
        )
        ->and($current->material_color)->toBeNull()
        ->and($current->photos()->count())->toBe(1)
        ->and($current->moderations()->count())->toBe(0);
})->with([
    ['descriptive', false],
    ['descriptive', true],
    ['technical', true],
    ['combined', true],
]);

test('submission sees content committed by an editor even with an older snapshot', function () {
    [$owner, $experience, $revision] = mysqlRevisionFixture(title: '');
    $response = runExperienceLockRace(
        $revision,
        true,
        fn () => app(UpdateExperienceRevisionContent::class)->execute($owner, $experience->id, $revision->id, [
            ...$revision->only(['description', 'result', 'material_id', 'work_type_id']),
            'title' => 'Título completo',
        ]),
        fn () => app(SubmitExperienceRevision::class)->execute($owner, $revision)
    );

    expect($response)->toBe(['outcome' => 'committed', 'title' => 'Título completo'])
        ->and($revision->fresh()->submitted_at)->not->toBeNull();
});

test('concurrent version requests preserve the original and create one new revision', function () {
    [$owner, $experience, $revision] = mysqlRevisionFixture(approved: true);
    $photo = $revision->photos()->create([
        'path' => 'historical.jpg',
        'file_name' => 'historical.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 100,
        'alt_text' => 'Histórica',
        'display_order' => 1,
    ]);
    $decision = $revision->moderations()->create([
        'moderator_id' => User::factory()->create()->id,
        'decision' => Experience::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);
    $response = runExperienceLockRace(
        $revision,
        true,
        fn () => app(ResubmitApprovedExperience::class)->execute($owner, $revision, ['title' => 'Versión ganadora']),
        fn () => app(ResubmitApprovedExperience::class)->execute($owner, $revision, ['title' => 'Versión perdedora'])
    );

    $latest = $experience->latestRevision()->firstOrFail();
    expect($response)->toBe(['outcome' => 'invalid', 'fields' => ['experience']])
        ->and($experience->revisions()->count())->toBe(2)
        ->and($experience->fresh()->status)->toBe(Experience::STATUS_PENDING)
        ->and($latest->version_number)->toBe(2)
        ->and($latest->title)->toBe('Versión ganadora')
        ->and($latest->submitted_at)->toBeNull()
        ->and($revision->fresh()->title)->toBe('Título original')
        ->and($revision->photos()->sole()->id)->toBe($photo->id)
        ->and($revision->moderations()->sole()->id)->toBe($decision->id);
});

/** Maintain an outer reader transaction while a separate session commits. */
function withMysqlRevisionSnapshot(bool $olderSnapshot, Closure $read, Closure $write, Closure $operate): void
{
    config(['database.connections.snapshot_reader' => config('database.connections.mysql')]);
    $reader = DB::connection('snapshot_reader');
    $writer = DB::connection('mysql');
    $sql = 'SELECT CONNECTION_ID() AS id, @@transaction_isolation AS isolation_level';
    $readerSession = $reader->selectOne($sql);
    $writerSession = $writer->selectOne($sql);

    expect($readerSession->id)->not->toBe($writerSession->id)
        ->and($readerSession->isolation_level)->toBe('REPEATABLE-READ')
        ->and($writerSession->isolation_level)->toBe('REPEATABLE-READ');

    try {
        if ($olderSnapshot) {
            DB::setDefaultConnection('snapshot_reader');
            $reader->beginTransaction();
            $read();
        }

        DB::setDefaultConnection('mysql');
        $writer->transaction($write);

        DB::setDefaultConnection('snapshot_reader');
        if (! $olderSnapshot) {
            $reader->beginTransaction();
        }

        $operate();
        $reader->commit();
    } finally {
        if ($reader->transactionLevel() > 0) {
            $reader->rollBack(0);
        }

        DB::setDefaultConnection('mysql');
        DB::purge('snapshot_reader');
    }
}

function writeMysqlRevisionParameters(User $owner, ExperienceRevision $revision, bool $updated): void
{
    app(StoreTechnicalParameters::class)->execute($owner, $revision, [[
        'name' => 'Potencia',
        'value' => $updated ? 80 : 20,
        'unit' => '%',
        'value_type' => 'number',
        'display_order' => 1,
    ]]);

    app(StoreHatchConfigurations::class)->execute($owner, $revision, [[
        'name' => $updated ? 'Hatch aprobado' : 'Hatch anterior',
        'observation' => $updated ? 'Aprobada' : 'Anterior',
        'display_order' => 1,
        'parameters' => [[
            'name' => 'Distancia',
            'value' => $updated ? 0.12 : 0.04,
            'unit' => 'mm',
            'value_type' => 'number',
            'display_order' => 1,
        ]],
    ]]);
}

function mysqlRevisionParameters(ExperienceRevision $revision): array
{
    $configuration = $revision->hatchConfigurations()->sole();

    return [
        'power' => (string) $revision->technicalParameters()->sole()->value,
        'configuration' => $configuration->name,
        'observation' => $configuration->observation,
        'spacing' => (string) $configuration->hatchParameters()->sole()->value,
    ];
}

test('versioning copies approved technical values across a snapshot', function (bool $olderSnapshot) {
    [$owner, $experience, $revision] = mysqlRevisionFixture();
    $moderator = User::factory()->create();
    $moderator->assignRole('administrador');
    $photo = $revision->photos()->sole();
    $expected = ['power' => '80', 'configuration' => 'Hatch aprobado', 'observation' => 'Aprobada', 'spacing' => '0.12'];
    writeMysqlRevisionParameters($owner, $revision, false);

    $approvedAttributes = null;
    $approvedModeration = null;

    withMysqlRevisionSnapshot(
        $olderSnapshot,
        function () use ($revision): void {
            $source = ExperienceRevision::findOrFail($revision->id);
            expect($source->experience->status)->toBe(Experience::STATUS_PENDING)
                ->and(mysqlRevisionParameters($source))->toBe([
                    'power' => '20', 'configuration' => 'Hatch anterior', 'observation' => 'Anterior', 'spacing' => '0.04',
                ]);
        },
        function () use ($owner, $moderator, $experience, $revision, $expected, &$approvedAttributes, &$approvedModeration): void {
            writeMysqlRevisionParameters($owner, $revision, true);
            app(SubmitExperienceRevision::class)->execute($owner, $revision);
            app(ApproveExperienceRevision::class)->execute($moderator, $revision, 'Aprobado');

            expect($experience->fresh()->status)->toBe(Experience::STATUS_APPROVED)
                ->and(mysqlRevisionParameters($revision))->toBe($expected);

            $approvedAttributes = $revision->fresh()->getAttributes();
            $approvedModeration = $revision->moderations()->sole()->getAttributes();
        },
        function () use ($owner, $revision, $expected, $olderSnapshot): void {
            $source = ExperienceRevision::findOrFail($revision->id);
            expect(mysqlRevisionParameters($source)['spacing'])->toBe($olderSnapshot ? '0.04' : '0.12');

            $new = app(ResubmitApprovedExperience::class)->execute(
                User::findOrFail($owner->id),
                $source,
                ['title' => 'Versión con información aprobada']
            );

            expect($new->version_number)->toBe(2)
                ->and($new->submitted_at)->toBeNull()
                ->and(mysqlRevisionParameters($new))->toBe($expected)
                ->and($new->photos()->count())->toBe(0)
                ->and($new->moderations()->count())->toBe(0);
        }
    );

    expect($experience->fresh()->status)->toBe(Experience::STATUS_PENDING)
        ->and($revision->fresh()->getAttributes())->toBe($approvedAttributes)
        ->and(mysqlRevisionParameters($revision))->toBe($expected)
        ->and($revision->photos()->sole()->id)->toBe($photo->id)
        ->and($revision->moderations()->sole()->getAttributes())->toBe($approvedModeration);

    Storage::disk((string) config('photos.disk'))->assertExists($photo->path);
})->with([
    'snapshot before approval' => [true],
    'snapshot after approval' => [false],
]);

test('submission checks a committed photo row and its physical file across a snapshot', function (bool $olderSnapshot, bool $hasFile) {
    [$owner, , $revision] = mysqlRevisionFixture(withPhoto: false);
    $disk = Storage::disk((string) config('photos.disk'));
    $photo = null;

    withMysqlRevisionSnapshot(
        $olderSnapshot,
        function () use ($revision): void {
            expect(ExperienceRevision::findOrFail($revision->id)->photos()->count())->toBe(0);
        },
        function () use ($owner, $revision, $disk, $hasFile, &$photo): void {
            $photo = app(StorePhoto::class)->execute($owner, $revision, UploadedFile::fake()->image('committed.jpg'));
            $disk->assertExists($photo->path);

            if (! $hasFile) {
                $disk->delete($photo->path);
            }
        },
        function () use ($owner, $revision, $olderSnapshot, $disk, $hasFile, &$photo): void {
            $source = ExperienceRevision::findOrFail($revision->id);
            expect($source->photos()->whereKey($photo->id)->exists())->toBe(! $olderSnapshot)
                ->and($disk->exists($photo->path))->toBe($hasFile);

            if (! $hasFile) {
                expect(fn () => app(SubmitExperienceRevision::class)->execute(User::findOrFail($owner->id), $source))
                    ->toThrow(ValidationException::class, __('experiences.submission_required_photo'));

                return;
            }

            $submitted = app(SubmitExperienceRevision::class)->execute(User::findOrFail($owner->id), $source);
            expect($submitted->submitted_at)->not->toBeNull();
        }
    );

    expect($revision->photos()->sole()->id)->toBe($photo->id)
        ->and($revision->fresh()->submitted_at !== null)->toBe($hasFile);
})->with([
    'snapshot before photo commit' => [true, true],
    'snapshot after photo commit' => [false, true],
    'committed row with missing file' => [false, false],
]);
