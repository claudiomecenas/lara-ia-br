<?php

use App\Enums\DeliveryStatus;
use App\Enums\MessageKind;
use App\Events\ConversationChanged;
use App\Jobs\DeliverWhatsappMessage;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsappNumber;
use App\Services\Whatsapp\WhatsappCloudApi;
use App\Services\Whatsapp\WhatsappSendFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->api = fakeWhatsapp();
    $this->number = WhatsappNumber::factory()->default()->create(['phone_number_id' => '100000000000001']);
    $this->contact = Contact::factory()->create(['phone' => '+5511999990001', 'wa_id' => '551199990001']);
    $this->conversation = Conversation::factory()->for($this->contact)->withWindowOpen($this->number)->create();
    $this->pending = fn (array $attributes = [], ?Conversation $conversation = null): Message => Message::factory()
        ->for($conversation ?? $this->conversation)
        ->create(['type' => 'outbound', 'body' => 'Olá, tudo bem?', 'delivery_status' => 'pending', ...$attributes]);
    $this->deliver = fn (Message $message) => (new DeliverWhatsappMessage($message->id))->handle(app(WhatsappCloudApi::class));
});

it('sends the text to the Meta id of the contact, by the number of the conversation', function () {
    $message = ($this->pending)();

    ($this->deliver)($message);

    expect($this->api->sent)->toBe([['type' => 'text', 'phone_number_id' => '100000000000001', 'to' => '551199990001', 'body' => 'Olá, tudo bem?', 'reply_to' => null]])
        ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Sent)
        ->and($message->fresh()->wamid)->toBe('wamid.fake.1')
        ->and($message->fresh()->meta['delivery']['sent_at'] ?? null)->not->toBeNull();
});

it('puts the name of who answers in bold above the text the contact reads', function () {
    $message = ($this->pending)(['sender_name' => 'Marina Duarte', 'body' => "Boa noite!\nSeu transfer está confirmado."]);

    ($this->deliver)($message);

    expect($this->api->sent[0]['body'])->toBe("*Marina Duarte*\nBoa noite!\nSeu transfer está confirmado.")
        ->and($message->fresh()->body)->toBe("Boa noite!\nSeu transfer está confirmado.");
});

it('keeps the bold of the name whole when the name has asterisks, breaks or spare spaces', function () {
    ($this->deliver)(($this->pending)(['sender_name' => "  Marina *Duarte*\n ", 'body' => 'Olá']));

    expect($this->api->sent[0]['body'])->toBe("*Marina Duarte*\nOlá");
});

it('sends the text alone when the message has no name of who answers', function () {
    ($this->deliver)(($this->pending)(['sender_name' => '  ', 'body' => 'Olá']));

    expect($this->api->sent[0]['body'])->toBe('Olá');
});

it('never puts the name of who answers in a template or in the caption of an attachment', function () {
    Storage::fake(Message::MEDIA_DISK);
    Storage::disk(Message::MEDIA_DISK)->put('media/foto.jpg', 'bytes');

    ($this->deliver)(($this->pending)(['sender_name' => 'Marina Duarte', 'body' => 'Olá, Ana!', 'meta' => ['template' => ['name' => 'retomada_atendimento', 'language' => 'pt_BR', 'parameters' => ['Ana']]]]));
    ($this->deliver)(($this->pending)(['sender_name' => 'Marina Duarte', 'kind' => MessageKind::Image, 'body' => 'Segue a foto', 'media_path' => 'media/foto.jpg', 'media_mime' => 'image/jpeg', 'meta' => ['caption' => 'Segue a foto']]));

    expect($this->api->sent[0]['parameters'])->toBe(['Ana'])
        ->and($this->api->sent[1]['caption'])->toBe('Segue a foto');
});

it('sends to the canonical phone digits when the contact never wrote', function () {
    $this->contact->forceFill(['wa_id' => null])->save();

    ($this->deliver)(($this->pending)());

    expect($this->api->sent[0]['to'])->toBe('5511999990001');
});

it('sends a template with its parameters', function () {
    $message = ($this->pending)(['body' => 'Olá, Marina!', 'meta' => ['template' => ['name' => 'retomada_atendimento', 'language' => 'pt_BR', 'parameters' => ['Marina']]]]);

    ($this->deliver)($message);

    expect($this->api->sent)->toBe([['type' => 'template', 'phone_number_id' => '100000000000001', 'to' => '551199990001', 'name' => 'retomada_atendimento', 'language' => 'pt_BR', 'parameters' => ['Marina'], 'reply_to' => null]])
        ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Sent)
        ->and($message->fresh()->meta['template']['name'])->toBe('retomada_atendimento');
});

it('lets the queue retry a transient failure, keeping the message pending', function () {
    $this->api->failingSend(transient: true, message: 'HTTP 503');
    $message = ($this->pending)();

    expect(fn () => ($this->deliver)($message))->toThrow(WhatsappSendFailed::class);

    expect($message->fresh()->delivery_status)->toBe(DeliveryStatus::Pending)
        ->and($message->fresh()->delivery_error)->toBeNull();
});

it('marks the message as failed, in Portuguese, when Meta refuses it', function () {
    $this->api->failingSend(transient: false, code: 131047, message: 'Re-engagement message');
    $message = ($this->pending)();

    ($this->deliver)($message);

    expect($message->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->fresh()->delivery_error)->toBe('Fora da janela de 24 horas: envie uma mensagem de retomada')
        ->and($message->fresh()->wamid)->toBeNull();
});

it('marks the message as failed when the retries run out', function () {
    $message = ($this->pending)();

    (new DeliverWhatsappMessage($message->id))->failed(new WhatsappSendFailed('HTTP 503', transient: true));

    expect($message->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->fresh()->delivery_error)->toBe('A Meta não respondeu; tente de novo');
});

it('never sends twice a message that already left or is no longer pending', function (array $attributes) {
    $message = ($this->pending)($attributes);

    ($this->deliver)($message);
    (new DeliverWhatsappMessage($message->id))->failed(new RuntimeException('x'));

    expect($this->api->attempts)->toBe(0)
        ->and($message->fresh()->delivery_status?->value)->toBe($attributes['delivery_status'] ?? 'pending');
})->with([
    'already has the Meta id' => [['wamid' => 'wamid.ja-enviada', 'delivery_status' => 'sent']],
    'delivered' => [['wamid' => 'wamid.entregue', 'delivery_status' => 'delivered']],
    'failed' => [['delivery_status' => 'failed']],
]);

it('does nothing for a message that no longer exists', function () {
    (new DeliverWhatsappMessage(999999))->handle(app(WhatsappCloudApi::class));

    expect($this->api->attempts)->toBe(0);
});

it('sends by the number the conversation has when the job runs', function () {
    $message = ($this->pending)();
    $other = WhatsappNumber::factory()->create(['phone_number_id' => '100000000000002']);
    $this->conversation->update(['whatsapp_number_id' => $other->id]);

    ($this->deliver)($message);

    expect($this->api->sent[0]['phone_number_id'])->toBe('100000000000002');
});

it('fails the message when no number is active anymore', function () {
    $message = ($this->pending)();
    $this->number->update(['is_active' => false]);

    ($this->deliver)($message);

    expect($this->api->attempts)->toBe(0)
        ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->fresh()->delivery_error)->toBe('Nenhum número do WhatsApp ativo');
});

it('never sends for simulated or legacy conversations', function () {
    $simulated = Conversation::factory()->simulation()->for(Contact::factory()->simulation())->create();
    $legacy = Conversation::factory()->legacy()->create();

    ($this->deliver)(($this->pending)(conversation: $simulated));
    ($this->deliver)(($this->pending)(conversation: $legacy));

    expect($this->api->attempts)->toBe(0);
});

it('tells the screens when the delivery status changes', function () {
    Event::fake([ConversationChanged::class]);
    $message = ($this->pending)();

    ($this->deliver)($message);

    Event::assertDispatched(ConversationChanged::class);
});

it('runs on the whatsapp queue with three tries', function () {
    $job = new DeliverWhatsappMessage(1);

    expect($job->queue)->toBe('whatsapp')
        ->and($job->tries)->toBe(3)
        ->and($job->backoff)->toBe([10, 60]);
});

it('does not retry and warns the team when Meta may have accepted without confirming', function () {
    $this->api->failingSend(transient: false, message: 'cURL error 28: Operation timed out', unconfirmed: true);
    $message = ($this->pending)();

    ($this->deliver)($message);

    expect($message->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->fresh()->delivery_error)->toBe('Sem confirmação da Meta: confira com o cliente antes de reenviar')
        ->and($this->api->attempts)->toBe(1);
});

it('treats a delivery that died halfway as unconfirmed instead of sending again', function () {
    $message = ($this->pending)(['meta' => ['delivery' => ['sending' => true]]]);

    ($this->deliver)($message);

    expect($this->api->attempts)->toBe(0)
        ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->fresh()->delivery_error)->toBe('Sem confirmação da Meta: confira com o cliente antes de reenviar');
});

it('lets the retry of a transient failure send, and leaves no trace of the attempt after success', function () {
    $this->api->failingSend(transient: true, message: 'HTTP 503');
    $message = ($this->pending)();

    expect(fn () => ($this->deliver)($message))->toThrow(WhatsappSendFailed::class);
    expect($message->fresh()->meta['delivery']['sending'] ?? false)->toBeFalse();

    $api = fakeWhatsapp();
    ($this->deliver)($message);

    expect($api->sent)->toHaveCount(1)
        ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Sent)
        ->and($message->fresh()->meta['delivery']['sending'] ?? false)->toBeFalse();
});

it('sends to the number the JetSales had when the contact never wrote to Lara Atende', function () {
    $this->contact->forceFill(['wa_id' => null, 'jetsales_data' => [['id' => '500001', 'number' => '551199990001']]])->save();

    ($this->deliver)(($this->pending)());

    expect($this->api->sent[0]['to'])->toBe('551199990001');
});

it('sends a template by the number stored in it, even if the conversation is on another number by then', function () {
    $campaigns = WhatsappNumber::factory()->create(['phone_number_id' => '100000000000002']);
    $message = ($this->pending)(['meta' => ['template' => ['name' => 'retomada', 'language' => 'pt_BR', 'parameters' => [], 'whatsapp_number_id' => $campaigns->id]]]);

    ($this->deliver)($message);

    expect($this->api->sent[0]['phone_number_id'])->toBe('100000000000002')
        ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Sent);
});

it('fails a template whose stored number was deactivated or removed, without trying another number', function (Closure $numberId) {
    $message = ($this->pending)(['meta' => ['template' => ['name' => 'retomada', 'language' => 'pt_BR', 'parameters' => [], 'whatsapp_number_id' => $numberId()]]]);

    ($this->deliver)($message);

    expect($this->api->attempts)->toBe(0)
        ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->fresh()->delivery_error)->toBe('Nenhum número do WhatsApp ativo');
})->with([
    'deactivated' => [fn () => WhatsappNumber::factory()->create(['is_active' => false])->id],
    'removed' => [fn () => 999999],
]);

it('sends a template without a stored number by the number of the conversation, as before', function () {
    $other = WhatsappNumber::factory()->create(['phone_number_id' => '100000000000002']);
    $message = ($this->pending)(['meta' => ['template' => ['name' => 'retomada', 'language' => 'pt_BR', 'parameters' => []]]]);
    $this->conversation->update(['whatsapp_number_id' => $other->id]);

    ($this->deliver)($message);

    expect($this->api->sent[0]['phone_number_id'])->toBe('100000000000002');
});

describe('team media', function () {
    beforeEach(function () {
        Storage::fake('s3');
        $this->media = function (MessageKind $kind, string $path, string $mime, array $meta = [], bool $write = true): Message {
            if ($write) {
                Storage::disk('s3')->put($path, 'bytes');
            }

            return ($this->pending)(['kind' => $kind, 'body' => '', 'media_path' => $path, 'media_mime' => $mime, 'meta' => $meta === [] ? null : $meta]);
        };
    });

    it('uploads and sends an image with its caption by the number of the conversation', function () {
        $message = ($this->media)(MessageKind::Image, 'conversations/1/a.jpg', 'image/jpeg', ['caption' => 'segue']);

        ($this->deliver)($message);

        expect($this->api->uploads[0]['mime'])->toBe('image/jpeg')
            ->and($this->api->uploads[0]['phone_number_id'])->toBe('100000000000001')
            ->and($this->api->uploads[0]['filename'])->toBe('a.jpg')
            ->and($this->api->sent[0])->toBe(['type' => 'image', 'phone_number_id' => '100000000000001', 'to' => '551199990001', 'media_id' => 'media.fake.1', 'caption' => 'segue', 'filename' => null, 'reply_to' => null])
            ->and($message->fresh()->meta['upload_id'])->toBe('media.fake.1')
            ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Sent);
    });

    it('sends a pdf with its filename', function () {
        $message = ($this->media)(MessageKind::Document, 'conversations/1/x.pdf', 'application/pdf', ['filename' => 'proposta.pdf']);

        ($this->deliver)($message);

        expect($this->api->uploads[0]['filename'])->toBe('proposta.pdf')
            ->and($this->api->sent[0]['type'])->toBe('document')
            ->and($this->api->sent[0]['filename'])->toBe('proposta.pdf');
    });

    it('sends audio as a voice note', function () {
        $message = ($this->media)(MessageKind::Audio, 'conversations/1/v.ogg', 'audio/ogg');

        ($this->deliver)($message);

        expect($this->api->sent[0]['type'])->toBe('audio')
            ->and($this->api->sent[0]['caption'])->toBeNull();
    });

    it('never puts the upload id in media_id', function () {
        $message = ($this->media)(MessageKind::Image, 'conversations/1/a.jpg', 'image/jpeg');

        ($this->deliver)($message);

        expect($message->fresh()->mediaId())->toBeNull();
    });

    it('marks the message failed when the file is gone and still sends the next one', function () {
        Queue::fake();
        $message = ($this->media)(MessageKind::Image, 'conversations/1/gone.jpg', 'image/jpeg', write: false);
        $next = ($this->pending)();

        (new DeliverWhatsappMessage($message->id, [$next->id]))->handle(app(WhatsappCloudApi::class));

        expect($message->fresh()->delivery_error)->toBe('Arquivo não encontrado')
            ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Failed);
        Queue::assertPushed(DeliverWhatsappMessage::class, fn ($j) => $j->messageId === $next->id && $j->then === []);
    });

    it('dispatches the next message after a permanent refusal', function () {
        Queue::fake();
        $this->api->failingUpload(transient: false);
        $message = ($this->media)(MessageKind::Image, 'conversations/1/a.jpg', 'image/jpeg');
        [$n1, $n2] = [($this->pending)()->id, ($this->pending)()->id];

        (new DeliverWhatsappMessage($message->id, [$n1, $n2]))->handle(app(WhatsappCloudApi::class));

        expect($message->fresh()->delivery_status)->toBe(DeliveryStatus::Failed);
        Queue::assertPushed(DeliverWhatsappMessage::class, fn ($j) => $j->messageId === $n1 && $j->then === [$n2]);
    });

    it('dispatches the next message after a successful send', function () {
        Queue::fake();
        $next = ($this->pending)();

        (new DeliverWhatsappMessage(($this->pending)()->id, [$next->id]))->handle(app(WhatsappCloudApi::class));

        Queue::assertPushed(DeliverWhatsappMessage::class, fn ($j) => $j->messageId === $next->id);
    });

    it('dispatches the next message from failed()', function () {
        Queue::fake();
        $message = ($this->pending)();
        $next = ($this->pending)();

        (new DeliverWhatsappMessage($message->id, [$next->id]))->failed(new WhatsappSendFailed('HTTP 503', transient: true));

        Queue::assertPushed(DeliverWhatsappMessage::class, fn ($j) => $j->messageId === $next->id && $j->then === []);
    });

    it('does not dispatch the next message while retrying a transient failure', function () {
        Queue::fake();
        $this->api->failingUpload(transient: true);
        $message = ($this->media)(MessageKind::Image, 'conversations/1/a.jpg', 'image/jpeg');
        $next = ($this->pending)();

        expect(fn () => (new DeliverWhatsappMessage($message->id, [$next->id]))->handle(app(WhatsappCloudApi::class)))->toThrow(WhatsappSendFailed::class);

        Queue::assertNothingPushed();
    });
});

describe('quoting a message', function () {
    beforeEach(function () {
        Storage::fake('s3');
        $this->quoted = Message::factory()->for($this->conversation)->create(['type' => 'inbound', 'body' => 'Qual o valor?', 'wamid' => 'wamid.citada']);
        $this->reply = fn (array $attributes = []): Message => ($this->pending)(['reply_to_message_id' => $this->quoted->id, ...$attributes]);
        $this->mediaReply = function (MessageKind $kind, string $path, string $mime): Message {
            Storage::disk('s3')->put($path, 'bytes');

            return ($this->reply)(['kind' => $kind, 'body' => '', 'media_path' => $path, 'media_mime' => $mime]);
        };
    });

    it('sends the text quoting the Meta id of the message it answers', function () {
        $message = ($this->reply)();

        ($this->deliver)($message);

        expect($this->api->sent[0]['reply_to'])->toBe('wamid.citada')
            ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Sent)
            ->and($message->fresh()->meta['delivery'])->not->toHaveKey('reply_dropped');
    });

    it('sends an attachment quoting the message it answers', function (MessageKind $kind, string $path, string $mime) {
        ($this->deliver)(($this->mediaReply)($kind, $path, $mime));

        expect($this->api->sent[0]['type'])->toBe($kind->value)
            ->and($this->api->sent[0]['reply_to'])->toBe('wamid.citada');
    })->with([
        'image' => [MessageKind::Image, 'conversations/1/a.jpg', 'image/jpeg'],
        'document' => [MessageKind::Document, 'conversations/1/x.pdf', 'application/pdf'],
        'audio' => [MessageKind::Audio, 'conversations/1/v.ogg', 'audio/ogg'],
    ]);

    it('never quotes in a template', function () {
        ($this->deliver)(($this->reply)(['meta' => ['template' => ['name' => 'retomada', 'language' => 'pt_BR', 'parameters' => []]]]));

        expect($this->api->sent)->toHaveCount(1)
            ->and($this->api->sent[0]['type'])->toBe('template')
            ->and($this->api->sent[0]['reply_to'])->toBeNull();
    });

    it('sends the text again without the quote, in the same run, when Meta refuses the quote', function () {
        $this->api->failingSendOnce(transient: false, code: 131009, message: 'Parameter value is not valid');
        $message = ($this->reply)();

        ($this->deliver)($message);

        expect($this->api->attempts)->toBe(2)
            ->and($this->api->sent)->toHaveCount(1)
            ->and($this->api->sent[0]['reply_to'])->toBeNull()
            ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Sent)
            ->and($message->fresh()->wamid)->toBe('wamid.fake.1')
            ->and($message->fresh()->meta['delivery']['reply_dropped'])->toBeTrue()
            ->and($message->fresh()->meta['delivery']['sending'])->toBeFalse()
            ->and($message->fresh()->reply_to_message_id)->toBe($this->quoted->id);
    });

    it('sends an attachment again without the quote reusing the upload', function () {
        $this->api->failingSendOnce(transient: false, code: 131009);
        $message = ($this->mediaReply)(MessageKind::Image, 'conversations/1/a.jpg', 'image/jpeg');

        ($this->deliver)($message);

        expect($this->api->uploads)->toHaveCount(1)
            ->and($this->api->attempts)->toBe(2)
            ->and($this->api->sent[0]['media_id'])->toBe('media.fake.1')
            ->and($this->api->sent[0]['reply_to'])->toBeNull()
            ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Sent)
            ->and($message->fresh()->meta['delivery']['reply_dropped'])->toBeTrue();
    });

    it('fails with the reason of the second try when Meta refuses the plain send too', function () {
        $this->api->failingSendOnce(transient: false, code: 131026, message: 'Recipient not on WhatsApp')
            ->failingSendOnce(transient: false, code: 131047, message: 'Re-engagement message');
        $message = ($this->reply)();

        ($this->deliver)($message);

        expect($this->api->attempts)->toBe(2)
            ->and($this->api->sent)->toBe([])
            ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
            ->and($message->fresh()->delivery_error)->toBe('Fora da janela de 24 horas: envie uma mensagem de retomada')
            ->and($message->fresh()->meta['delivery'])->not->toHaveKey('reply_dropped');
    });

    it('releases the claim and rethrows when the plain send fails before reaching Meta', function () {
        $this->api->failingSendOnce(transient: false, code: 131009, message: 'Parameter value is not valid')
            ->failingSendOnce(transient: true, message: 'HTTP 503');
        $message = ($this->reply)();

        expect(fn () => ($this->deliver)($message))->toThrow(WhatsappSendFailed::class, 'HTTP 503');

        expect($this->api->attempts)->toBe(2)
            ->and($this->api->sent)->toBe([])
            ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Pending)
            ->and($message->fresh()->meta['delivery']['sending'])->toBeFalse()
            ->and($message->fresh()->meta['delivery'])->not->toHaveKey('reply_dropped');
    });

    it('marks as unconfirmed when Meta does not confirm the plain send', function () {
        $this->api->failingSendOnce(transient: false, code: 131009, message: 'Parameter value is not valid')
            ->failingSendOnce(transient: false, message: 'cURL error 28: Operation timed out', unconfirmed: true);
        $message = ($this->reply)();

        ($this->deliver)($message);

        expect($this->api->attempts)->toBe(2)
            ->and($this->api->sent)->toBe([])
            ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
            ->and($message->fresh()->delivery_error)->toBe(DeliverWhatsappMessage::UNCONFIRMED)
            ->and($message->fresh()->meta['delivery'])->not->toHaveKey('reply_dropped');
    });

    it('never sends again a quoted message that failed in a way that may have reached Meta or never left', function () {
        $this->api->failingSend(transient: true, message: 'HTTP 503');
        $message = ($this->reply)();

        expect(fn () => ($this->deliver)($message))->toThrow(WhatsappSendFailed::class);

        expect($this->api->attempts)->toBe(1)
            ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Pending)
            ->and($message->fresh()->meta['delivery']['sending'])->toBeFalse();
    });

    it('never sends again a quoted message Meta did not confirm', function () {
        $this->api->failingSend(transient: false, message: 'cURL error 28: Operation timed out', unconfirmed: true);
        $message = ($this->reply)();

        ($this->deliver)($message);

        expect($this->api->attempts)->toBe(1)
            ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
            ->and($message->fresh()->delivery_error)->toBe(DeliverWhatsappMessage::UNCONFIRMED);
    });

    it('tries once only when a message without a quote is refused', function () {
        $this->api->failingSend(transient: false, code: 131047);
        $message = ($this->pending)();

        ($this->deliver)($message);

        expect($this->api->attempts)->toBe(1)
            ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Failed);
    });

    it('sends without a quote when the quoted message is gone or has no Meta id', function (string $case) {
        $message = ($this->reply)();
        $case === 'deleted' ? $this->quoted->delete() : $this->quoted->forceFill(['wamid' => null])->save();

        ($this->deliver)($message);

        expect($message->fresh()->reply_to_message_id)->toBe($case === 'deleted' ? null : $this->quoted->id)
            ->and($this->api->attempts)->toBe(1)
            ->and($this->api->sent[0]['reply_to'])->toBeNull()
            ->and($message->fresh()->meta['delivery'])->not->toHaveKey('reply_dropped');
    })->with([
        'deleted' => ['deleted'],
        'without wamid' => ['without wamid'],
    ]);

    it('sends without the quote a message whose quote Meta already refused', function () {
        $message = ($this->reply)(['meta' => ['delivery' => ['reply_dropped' => true, 'sending' => false]]]);

        ($this->deliver)($message);

        expect($this->api->attempts)->toBe(1)
            ->and($this->api->sent[0]['reply_to'])->toBeNull()
            ->and($message->fresh()->meta['delivery']['reply_dropped'])->toBeTrue();
    });
});
