<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

function queueWorkerEvent(): ?Event
{
    return collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'queue:work'));
}

test('la cola se procesa cada minuto desde el scheduler', function () {
    $event = queueWorkerEvent();

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('* * * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->command)->toContain('--stop-when-empty')
        ->and($event->command)->toContain('--max-time=55')
        ->and($event->command)->toContain('--tries=3');
});

test('el worker del scheduler corre solo en producción y staging', function () {
    $event = queueWorkerEvent();

    expect($event->runsInEnvironment('production'))->toBeTrue()
        ->and($event->runsInEnvironment('staging'))->toBeTrue()
        ->and($event->runsInEnvironment('local'))->toBeFalse()
        ->and($event->runsInEnvironment('testing'))->toBeFalse();
});
