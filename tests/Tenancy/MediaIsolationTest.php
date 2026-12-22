<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\Tenant;
use Illuminate\Support\Facades\Storage;
use Tests\Support\TenantDisks;

beforeEach(fn () => TenantDisks::fake(Message::MEDIA_DISK));

/**
 * Opens a conversation with the AI in the company, with a picture of the lead of the given bytes. The path is the
 * same in every company: only the root of the disk tells them apart.
 */
function pictureOfLead(Tenant $tenant, string $bytes): Message
{
    return inTenant($tenant, function () use ($bytes): Message {
        $conversation = Conversation::factory()->for(Stage::factory()->handledByAi())->create();
        Storage::disk(Message::MEDIA_DISK)->put('whatsapp/1/foto.png', $bytes);

        return Message::factory()->for($conversation)->create(['media_path' => 'whatsapp/1/foto.png', 'media_mime' => 'image/png']);
    });
}

function mediaPath(Message $message): string
{
    return "/api/integrations/conversations/{$message->conversation_id}/messages/{$message->id}/media";
}

test('the key of one company does not open the media of the other', function (string $owner, string $intruder) {
    $wanted = pictureOfLead($this->{$owner}, 'foto-da-dona');
    $own = pictureOfLead($this->{$intruder}, 'foto-da-intrusa');
    $key = inTenant($this->{$intruder}, fn (): string => aiAccessKeyFor($own->conversation));

    // The ids match on purpose: only the company tells the two conversations apart.
    expect([$own->conversation_id, $own->id])->toBe([$wanted->conversation_id, $wanted->id]);

    $response = $this->getJson(tenantUrl($this->{$owner}, mediaPath($wanted)), ['X-Ai-Access-Key' => $key])
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Chave de acesso inválida.');

    expect($response->getContent())->not->toContain('foto-da-dona')->not->toContain('foto-da-intrusa');
})->with([
    'key of b on the host of a' => ['a', 'b'],
    'key of a on the host of b' => ['b', 'a'],
]);

test('each company hands over the file of its own disk', function () {
    $messages = ['a' => pictureOfLead($this->a, 'foto-de-a'), 'b' => pictureOfLead($this->b, 'foto-de-b')];

    foreach ($messages as $company => $message) {
        $key = inTenant($this->{$company}, fn (): string => aiAccessKeyFor($message->conversation));

        $response = $this->getJson(tenantUrl($this->{$company}, mediaPath($message)), ['X-Ai-Access-Key' => $key])->assertOk();

        expect($response->getContent())->toBe("foto-de-{$company}");
    }
});
