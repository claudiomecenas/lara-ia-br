<?php

namespace Tests\Support;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use PHPUnit\Event\TestRunner\ExecutionFinished;
use PHPUnit\Event\TestRunner\ExecutionFinishedSubscriber;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;
use Throwable;

/**
 * PHPUnit extension: when the run ends, drops the company databases the suite created.
 *
 * It goes through the same guard as the arrangement (`TestTenants::guard()`), so it only ever drops databases
 * whose name starts with the test prefix, and only with APP_ENV=testing and the central database `testing`.
 * A run that created no company database drops nothing.
 */
final class DropTestTenantDatabases implements Extension
{
    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        $facade->registerSubscriber(new class implements ExecutionFinishedSubscriber
        {
            public function notify(ExecutionFinished $event): void
            {
                DropTestTenantDatabases::drop();
            }
        });
    }

    public static function drop(): void
    {
        if (! TestTenants::wasArranged()) {
            return;
        }

        try {
            /** @var Application $app */
            $app = require Application::inferBasePath().'/bootstrap/app.php';
            $app->make(Kernel::class)->bootstrap();

            TestTenants::dropTestDatabases();
            TestTenants::forget();

            $app->make('db')->disconnect();
            $app->flush();
        } catch (Throwable $exception) {
            fwrite(STDERR, PHP_EOL.'The test company databases were not dropped: '.$exception->getMessage().PHP_EOL);
        }
    }
}
