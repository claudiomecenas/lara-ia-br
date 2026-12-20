<?php

use App\Support\TenantSettings;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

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

it('schedules exactly the four commands of the routine', function () {
    $commands = array_keys(scheduledCommands());
    sort($commands);

    expect($commands)->toBe([
        'ai:abandon-simulations',
        'ai:close-silent',
        'ai:watch-replies',
        'contacts:harvest-emails --open',
    ]);
});

it('closes the silent conversations and abandons the stale simulations every hour', function (string $command) {
    $event = scheduledCommands()[$command];

    expect($event->expression)->toBe('0 * * * *')
        ->and($event->withoutOverlapping)->toBeFalse();
})->with(['ai:close-silent', 'ai:abandon-simulations']);

it('watches the replies every minute without overlapping', function () {
    $event = scheduledCommands()['ai:watch-replies'];

    expect($event->expression)->toBe('* * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('harvests the e-mails of the open conversations at 03:00 of the display timezone without overlapping', function () {
    $event = scheduledCommands()['contacts:harvest-emails --open'];

    expect($event->expression)->toBe('0 3 * * *')
        ->and((string) $event->timezone)->toBe(TenantSettings::DEFAULT_DISPLAY_TIMEZONE)
        ->and($event->withoutOverlapping)->toBeTrue();
});
