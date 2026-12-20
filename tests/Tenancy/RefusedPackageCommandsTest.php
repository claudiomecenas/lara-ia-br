<?php

use App\Console\RefusedTenantCommand;
use App\Models\Contact;
use App\Providers\TenancyServiceProvider;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

/*
 * The package ships commands that wipe, roll back or seed every company at once. They keep their names but
 * refuse: none of them may ever reach a database.
 */

test('the commands of the package that change every company at once refuse and change nothing', function (string $name) {
    inTenant($this->a, fn () => Contact::factory()->create());

    $command = Artisan::all()[$name];
    $exitCode = Artisan::call($name, ['--force' => true]);
    $output = Artisan::output();

    expect($command)->toBeInstanceOf(RefusedTenantCommand::class)
        ->and($command->isHidden())->toBeTrue()
        ->and($exitCode)->not->toBe(0)
        ->and($output)->toContain($name)->toContain('está desligado')
        ->and(tenancy()->initialized)->toBeFalse()
        ->and(inTenant($this->a, fn (): int => Contact::query()->count()))->toBe(1)
        ->and(inTenant($this->b, fn (): bool => Schema::hasTable('contacts')))->toBeTrue();
})->with(array_keys(TenancyServiceProvider::REFUSED_PACKAGE_COMMANDS));

test('the refused commands are the four of the package that are not the ones of the application', function () {
    expect(array_keys(TenancyServiceProvider::REFUSED_PACKAGE_COMMANDS))
        ->toBe(['tenants:migrate-fresh', 'tenants:rollback', 'tenants:seed', 'tenants:run']);
});
