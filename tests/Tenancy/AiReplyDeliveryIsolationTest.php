<?php

use App\Enums\DeliveryStatus;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\Tenant;
use App\Models\WhatsappNumber;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

/**
 * Prepares a company that can send, with a conversation with the AI and one message of the lead.
 *
 * @return array{path: string, lead: int, key: string}
 */
function companyWhoseAiReplies(Tenant $tenant): array
{
    return inTenant($tenant, function () use ($tenant): array {
        useWhatsappToken("tok-de-{$tenant->id}");
        $number = WhatsappNumber::factory()->default()->create();
        $conversation = Conversation::factory()->for(Stage::factory()->handledByAi()->create())->withWindowOpen($number)->create();

        return [
            'path' => "/api/integrations/conversations/{$conversation->id}/ai-messages",
            'lead' => Message::factory()->for($conversation)->create()->id,
            'key' => aiAccessKeyFor($conversation),
        ];
    });
}

it('sends the reply of each company with its own token, through one worker', function () {
    config(['queue.default' => 'database']);
    $sent = 0;
    Http::fake(['graph.facebook.com/*' => function () use (&$sent) {
        $sent++;

        return Http::response(['messages' => [['id' => "wamid.teste.{$sent}"]]]);
    }]);

    $ids = [];

    foreach (['a', 'b'] as $name) {
        $company = companyWhoseAiReplies($this->{$name});

        $ids[$name] = $this->postJson(
            tenantUrl($this->{$name}, $company['path']),
            ['body' => "Resposta de {$name}", 'message_id' => $company['lead']],
            ['X-Ai-Access-Key' => $company['key']],
        )->assertCreated()->json('message.id');
    }

    Http::assertNothingSent();
    tenancy()->end();
    Artisan::call('queue:work', ['--stop-when-empty' => true, '--queue' => 'whatsapp', '--memory' => 8192]);

    $left = Http::recorded()->map(fn (array $pair): array => [
        $pair[0]->header('Authorization')[0] ?? '',
        $pair[0]->data()['text']['body'] ?? '',
    ])->all();

    expect($left)->toBe([['Bearer tok-de-a', 'Resposta de a'], ['Bearer tok-de-b', 'Resposta de b']]);

    foreach ($ids as $name => $id) {
        expect(inTenant($this->{$name}, fn (): ?DeliveryStatus => Message::query()->findOrFail($id)->delivery_status))->toBe(DeliveryStatus::Sent);
    }
});
