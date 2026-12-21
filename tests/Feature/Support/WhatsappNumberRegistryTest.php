<?php

use App\Actions\Whatsapp\WhatsappActionNotAllowed;
use App\Models\Tenant;
use App\Models\WhatsappNumberOwner;
use App\Support\WhatsappNumberRegistry;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;

test('the table lives in the central database with a unique id and a foreign key to the company', function () {
    $schema = Schema::connection((string) config('tenancy.database.central_connection'));

    expect($schema->getColumnListing('whatsapp_number_owners'))
        ->toEqualCanonicalizing(['id', 'phone_number_id', 'tenant_id', 'created_at', 'updated_at'])
        ->and(collect($schema->getIndexes('whatsapp_number_owners'))->contains(fn (array $index): bool => $index['unique'] && $index['columns'] === ['phone_number_id']))->toBeTrue();

    $foreign = collect($schema->getForeignKeys('whatsapp_number_owners'))->firstWhere('columns', ['tenant_id']);

    expect($foreign['foreign_table'] ?? null)->toBe('tenants')
        ->and($foreign['on_delete'] ?? null)->toBe('cascade')
        ->and(Schema::hasTable('whatsapp_number_owners'))->toBeFalse();
});

test('claim writes one row owned by the started company', function () {
    WhatsappNumberRegistry::claim('100000000000001');

    expect(WhatsappNumberOwner::query()->get(['phone_number_id', 'tenant_id'])->toArray())
        ->toBe([['phone_number_id' => '100000000000001', 'tenant_id' => tenant()?->getTenantKey()]]);
});

test('claiming again an id the company owns is accepted and keeps one row', function () {
    WhatsappNumberRegistry::claim('100000000000001');
    WhatsappNumberRegistry::claim('100000000000001');

    expect(WhatsappNumberOwner::query()->count())->toBe(1);
});

test('the database itself refuses a second row with the same id', function () {
    WhatsappNumberRegistry::claim('100000000000001');
    $other = Tenant::query()->create(['id' => 'vizinha', 'name' => 'Vizinha Exemplo']);

    expect(fn () => WhatsappNumberRegistry::connection()->transaction(
        fn () => WhatsappNumberRegistry::connection()->table('whatsapp_number_owners')->insert(['phone_number_id' => '100000000000001', 'tenant_id' => $other->id]),
    ))->toThrow(UniqueConstraintViolationException::class);

    expect(WhatsappNumberOwner::query()->count())->toBe(1);
});

test('claiming an id of another company is refused with TAKEN, without naming the owner', function () {
    $other = centralNumberOwnedByAnotherCompany('100000000000001');

    try {
        WhatsappNumberRegistry::claim('100000000000001');
        $this->fail('The claim should have been refused.');
    } catch (WhatsappActionNotAllowed $exception) {
        expect($exception->getMessage())->toBe(WhatsappNumberRegistry::TAKEN)
            ->not->toContain($other->id)
            ->not->toContain($other->name)
            ->not->toContain('100000000000001');
    }

    expect(WhatsappNumberOwner::query()->where('phone_number_id', '100000000000001')->value('tenant_id'))->toBe($other->id)
        ->and(WhatsappNumberOwner::query()->count())->toBe(1);
});

test('the claim does not read before inserting: the unique index decides', function () {
    $queries = [];
    WhatsappNumberRegistry::connection()->listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    WhatsappNumberRegistry::claim('100000000000001');

    expect($queries)->toHaveCount(1)
        ->and($queries[0])->toStartWith('insert into "whatsapp_number_owners"');
});

test('release removes the row of the started company', function () {
    WhatsappNumberRegistry::claim('100000000000001');

    WhatsappNumberRegistry::release('100000000000001');

    expect(WhatsappNumberOwner::query()->count())->toBe(0);
});

test('release never removes a row of another company', function () {
    $other = centralNumberOwnedByAnotherCompany('100000000000001');

    WhatsappNumberRegistry::release('100000000000001');

    expect(WhatsappNumberOwner::query()->where('tenant_id', $other->id)->count())->toBe(1);
});

test('isTakenByAnother is true only for an id of another company', function () {
    centralNumberOwnedByAnotherCompany('100000000000001');
    WhatsappNumberRegistry::claim('100000000000002');

    expect(WhatsappNumberRegistry::isTakenByAnother('100000000000001'))->toBeTrue()
        ->and(WhatsappNumberRegistry::isTakenByAnother('100000000000002'))->toBeFalse()
        ->and(WhatsappNumberRegistry::isTakenByAnother('100000000000003'))->toBeFalse();
});

test('every call refuses outside of a company', function () {
    tenancy()->end();

    expect(fn () => WhatsappNumberRegistry::claim('100000000000001'))->toThrow(RuntimeException::class, 'Nenhuma empresa iniciada')
        ->and(fn () => WhatsappNumberRegistry::release('100000000000001'))->toThrow(RuntimeException::class, 'Nenhuma empresa iniciada')
        ->and(fn () => WhatsappNumberRegistry::isTakenByAnother('100000000000001'))->toThrow(RuntimeException::class, 'Nenhuma empresa iniciada');
});

test('the table starts empty in a test, after one that claimed', function () {
    expect(WhatsappNumberOwner::query()->count())->toBe(0);

    WhatsappNumberRegistry::claim('100000000000001');
});

test('the table starts empty in the next test as well', function () {
    expect(WhatsappNumberOwner::query()->count())->toBe(0);
});
