<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

const HARVEST_ENTRY = 'tenants:each "contacts:harvest-emails --open" --local-time=03:00';

/**
 * @return array<string, Event>
 */
function scheduledCommands(): array
{
    return collect(app(Schedule::class)->events())
        ->mapWithKeys(fn (Event $event): array => [
            trim((string) preg_replace('/^.*\bartisan\b\S*\s+/', '', (string) $event->command)) => $event,
        ])
        ->all();
}

it('schedules exactly the four commands of the routine, each one through tenants:each', function () {
    $commands = array_keys(scheduledCommands());
    sort($commands);

    expect($commands)->toBe([
        HARVEST_ENTRY,
        'tenants:each ai:abandon-simulations',
        'tenants:each ai:close-silent',
        'tenants:each ai:watch-replies',
    ]);
});

it('closes the silent conversations and abandons the stale simulations of every company every hour', function (string $command) {
    $event = scheduledCommands()[$command];

    expect($event->expression)->toBe('0 * * * *')
        ->and($event->withoutOverlapping)->toBeFalse();
})->with(['tenants:each ai:close-silent', 'tenants:each ai:abandon-simulations']);

it('watches the replies of every company every minute without overlapping', function () {
    $event = scheduledCommands()['tenants:each ai:watch-replies'];

    expect($event->expression)->toBe('* * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('looks every 15 minutes, without overlapping, for the companies where it is 03:00 to harvest the e-mails of the open conversations', function () {
    $event = scheduledCommands()[HARVEST_ENTRY];

    expect($event->expression)->toBe('*/15 * * * *')
        ->and((string) $event->timezone)->toBe('UTC')
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('lets the lock of the watch expire in 5 minutes and the one of the harvest in 15, so an interrupted run does not block the next ones for a day', function () {
    $commands = scheduledCommands();

    expect($commands['tenants:each ai:watch-replies']->expiresAt)->toBe(5)
        ->and($commands[HARVEST_ENTRY]->expiresAt)->toBe(15);
});
