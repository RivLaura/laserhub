
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UNIQUE_INDEX = 'moderations_revision_unique';

    private const SUPPORT_INDEX = 'moderations_revision_support_index';

    public function up(): void
    {
        $connection = Schema::getConnection();

        if ($connection->getDriverName() === 'mysql'
            && ! $connection->pretending()
            && $this->hasRevisionUniqueIndex()) {
            return;
        }

        Schema::table('moderations', function (Blueprint $table) {
            $table->unique(
                'experience_revision_id',
                self::UNIQUE_INDEX
            );
        });
    }

    public function down(): void
    {
        $connection = Schema::getConnection();

        if ($connection->getDriverName() === 'mysql') {
            $hasUniqueIndex = $connection->pretending() || $this->hasRevisionUniqueIndex();

            $supportIndex = $connection->selectOne(
                <<<'SQL'
                    SELECT 1
                    FROM information_schema.STATISTICS
                    WHERE TABLE_SCHEMA = DATABASE()
                      AND TABLE_NAME = ?
                      AND INDEX_NAME <> ?
                      AND SEQ_IN_INDEX = 1
                      AND COLUMN_NAME = ?
                      AND INDEX_TYPE = 'BTREE'
                      AND SUB_PART IS NULL
                      AND IS_VISIBLE = 'YES'
                    LIMIT 1
                    SQL,
                [$connection->getTablePrefix().'moderations', self::UNIQUE_INDEX, 'experience_revision_id'],
                false,
            );

            if (! $hasUniqueIndex) {
                if ($supportIndex === null) {
                    throw new LogicException('The moderations revision unique index is missing without a supporting index.');
                }

                $this->ensureModerationForeignKeysAreIntact();

                return;
            }

            if ($supportIndex === null) {
                Schema::table('moderations', function (Blueprint $table) {
                    $table->index('experience_revision_id', self::SUPPORT_INDEX, 'btree');
                });
            }
        }

        Schema::table('moderations', function (Blueprint $table) {
            $table->dropUnique(self::UNIQUE_INDEX);
        });
    }

    private function hasRevisionUniqueIndex(): bool
    {
        foreach (Schema::getIndexes('moderations') as $index) {
            if ($index['name'] !== self::UNIQUE_INDEX) {
                continue;
            }

            if (! $index['unique'] || $index['type'] !== 'btree' || $index['columns'] !== ['experience_revision_id']) {
                throw new LogicException('Unexpected definition for the moderations revision unique index.');
            }

            $connection = Schema::getConnection();
            $keyParts = $connection->selectOne(
                <<<'SQL'
                    SELECT COUNT(*) AS key_parts
                    FROM information_schema.STATISTICS
                    WHERE TABLE_SCHEMA = DATABASE()
                      AND TABLE_NAME = ?
                      AND INDEX_NAME = ?
                    SQL,
                [$connection->getTablePrefix().'moderations', self::UNIQUE_INDEX],
                false,
            );

            if ((int) $keyParts->key_parts !== 1) {
                throw new LogicException('Unexpected definition for the moderations revision unique index.');
            }

            return true;
        }

        return false;
    }

    private function ensureModerationForeignKeysAreIntact(): void
    {
        $connection = Schema::getConnection();
        $foreignKeys = Schema::getForeignKeys('moderations');

        foreach (['experience_revision_id' => 'experience_revisions', 'moderator_id' => 'users'] as $column => $parentTable) {
            $hasExpectedForeignKey = array_any($foreignKeys, static fn (array $key): bool => $key['columns'] === [$column]
                && $key['foreign_schema'] === $connection->getDatabaseName()
                && $key['foreign_table'] === $connection->getTablePrefix().$parentTable
                && $key['foreign_columns'] === ['id']
                && $key['on_delete'] === 'restrict'
                && $key['on_update'] === 'no action');

            if (! $hasExpectedForeignKey) {
                throw new LogicException("Unexpected definition for the moderations foreign key on {$column}.");
            }
        }
    }
};
