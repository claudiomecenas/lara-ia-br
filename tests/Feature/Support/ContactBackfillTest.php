<?php

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Support\ContactBackfill;
use Illuminate\Support\Facades\DB;

it('fills uf and source of existing contacts', function () {
    $simulation = Contact::factory()->simulation()->create();
    $whatsapp = Contact::factory()->create(['phone' => '+5521998765432']);
    $manual = Contact::factory()->create(['phone' => '+5531998765432']);

    $conversation = Conversation::factory()->create(['contact_id' => $whatsapp->id]);
    Message::factory()->withWamid('wamid.exemplo')->create(['conversation_id' => $conversation->id]);

    DB::table('contacts')->update(['uf' => null, 'source' => 'jetsales']);

    ContactBackfill::run();

    expect($simulation->refresh()->source->value)->toBe('simulation')
        ->and($whatsapp->refresh()->source->value)->toBe('whatsapp')
        ->and($manual->refresh()->source->value)->toBe('manual')
        ->and($simulation->uf)->toBe('SP')
        ->and($whatsapp->uf)->toBe('RJ')
        ->and($manual->uf)->toBe('MG');
});
