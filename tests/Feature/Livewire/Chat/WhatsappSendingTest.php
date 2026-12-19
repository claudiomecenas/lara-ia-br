<?php

use App\Actions\Atendimento\SendTemplateMessage;
use App\Enums\DeliveryStatus;
use App\Filament\Pages\Atendimento;
use App\Jobs\DeliverWhatsappMessage;
use App\Livewire\Chat\ConversationList;
use App\Livewire\Chat\ConversationThread;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\WhatsappNumber;
use App\Models\WhatsappTemplate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    Queue::fake();
    $this->me = loginAsAttendant();
    $this->api = fakeWhatsapp();
    $this->number = WhatsappNumber::factory()->default()->create(['label' => 'Principal', 'phone' => '+5511999990100']);
    $this->contact = Contact::factory()->create(['name' => 'Marina Exemplo']);
    $this->conversation = Conversation::factory()->for($this->contact)->assignedTo($this->me)->withWindowOpen($this->number)->create();
    $this->outbound = fn (array $attributes = []): Message => Message::factory()->for($this->conversation)
        ->create(['type' => 'outbound', 'sender_name' => $this->me->name, 'body' => 'Mensagem da equipe', ...$attributes]);
    $this->thread = fn (?Conversation $conversation = null) => Livewire::test(ConversationThread::class, ['conversationId' => ($conversation ?? $this->conversation)->id]);
});

it('shows where each message of the team is', function (string $status, string $label) {
    ($this->outbound)(['delivery_status' => $status]);

    ($this->thread)()
        ->assertSeeHtml('data-delivery="'.$status.'"')
        ->assertSeeHtml('aria-label="'.$label.'"');
})->with([
    ['pending', 'Enviando'],
    ['sent', 'Enviada'],
    ['delivered', 'Entregue'],
    ['read', 'Lida'],
    ['failed', 'Falhou'],
]);

it('shows no delivery mark on messages of the client or sent before this phase', function () {
    Message::factory()->for($this->conversation)->create(['body' => 'Mensagem do cliente']);
    ($this->outbound)(['delivery_status' => null]);

    ($this->thread)()->assertDontSeeHtml('data-delivery=');
});

it('explains a failed delivery and lets the attendant try again', function () {
    $failed = ($this->outbound)(['delivery_status' => 'failed', 'delivery_error' => 'Este número não recebe mensagens pelo WhatsApp']);

    ($this->thread)()
        ->assertSee('Este número não recebe mensagens pelo WhatsApp')
        ->assertSee('Tentar de novo')
        ->call('retryDelivery', $failed->id)
        ->assertDontSee('Tentar de novo');

    expect($failed->fresh()->delivery_status)->toBe(DeliveryStatus::Pending);
    Queue::assertPushed(DeliverWhatsappMessage::class, fn (DeliverWhatsappMessage $job): bool => $job->messageId === $failed->id);
});

it('ignores a retry of a message that is not of the open conversation', function () {
    $foreign = Message::factory()->create(['type' => 'outbound', 'delivery_status' => 'failed']);

    ($this->thread)()->call('retryDelivery', $foreign->id);

    expect($foreign->fresh()->delivery_status)->toBe(DeliveryStatus::Failed);
    Queue::assertNothingPushed();
});

it('shows the number of the conversation and until when the window is open, in São Paulo time', function () {
    CarbonImmutable::setTestNow('2026-11-10 15:00:00');
    $this->conversation->update(['last_inbound_at' => '2026-11-10 14:30:00']);

    ($this->thread)()
        ->assertSee('Principal')
        ->assertSee('+55 (11) 99999-0100')
        ->assertSee('Janela até 11/11 11:30')
        ->assertSeeHtml('data-window-chip="open"')
        ->assertSeeHtml('data-chat-composer');

    CarbonImmutable::setTestNow();
});

it('replaces the message field by the re-engagement notice outside the window', function () {
    WhatsappTemplate::factory()->for($this->number, 'number')->create();
    $this->conversation->update(['last_inbound_at' => now()->subHours(30)]);

    ($this->thread)()
        ->assertSee('Fora da janela de 24 h')
        ->assertSee('Só mensagem de retomada aprovada')
        ->assertSeeHtml('data-window-chip="closed"')
        ->assertSee('Enviar retomada')
        ->assertDontSeeHtml('data-chat-composer');
});

it('refuses a reply typed before the window closed and swaps the field for the notice', function () {
    WhatsappTemplate::factory()->for($this->number, 'number')->create();
    // Typed in the full field while the window was open: the text goes with the send, after it closed.
    $component = ($this->thread)()->assertSeeHtml('data-chat-composer')->set('body', 'Olá, ainda está aí?');

    $this->travel(25)->hours();

    $component->call('send')
        ->assertNotified('Fora da janela de 24 horas: envie uma mensagem de retomada')
        ->assertDontSeeHtml('data-chat-composer')
        ->assertSee('Enviar retomada');

    expect($this->conversation->messages()->count())->toBe(0);
});

it('sends the re-engagement message chosen in the modal', function () {
    $template = WhatsappTemplate::factory()->for($this->number, 'number')->withContactName()
        ->create(['name' => 'retomada_atendimento', 'body' => 'Olá, {{1}}! Podemos continuar?']);
    WhatsappTemplate::factory()->create(['name' => 'de_outro_numero']);
    $this->conversation->update(['last_inbound_at' => now()->subDays(2)]);

    $component = ($this->thread)();

    expect($component->instance()->templateTexts('utility'))->toBe([$template->id => 'Olá, Marina! Podemos continuar?']);

    $component
        ->callAction('sendTemplate', ['template_id' => $template->id])
        ->assertHasNoActionErrors()
        ->assertSee('Olá, Marina! Podemos continuar?');

    $message = $this->conversation->messages()->where('type', 'outbound')->firstOrFail();

    expect($message->meta['template']['name'])->toBe('retomada_atendimento')
        ->and($message->delivery_status)->toBe(DeliveryStatus::Pending);
    Queue::assertPushed(DeliverWhatsappMessage::class);
});

it('says so when no number has a re-engagement message registered', function () {
    WhatsappTemplate::factory()->for(WhatsappNumber::factory()->create(['is_active' => false]), 'number')->create();
    WhatsappTemplate::factory()->for(WhatsappNumber::factory()->create(), 'number')->inactive()->create();
    $this->conversation->update(['last_inbound_at' => now()->subDays(2)]);

    ($this->thread)()
        ->assertSee('Nenhum modelo de mensagem cadastrado.')
        ->assertDontSee('cadastrado para este número')
        ->assertDontSee('Enviar retomada');
});

it('asks for a number when none is active', function () {
    $this->number->update(['is_active' => false]);

    ($this->thread)()
        ->assertSee('Cadastre um número do WhatsApp para responder')
        ->assertDontSeeHtml('data-chat-composer');
});

it('keeps the field and marks the messages as not sent while WhatsApp is off', function () {
    $this->api->unconfigured();
    $this->conversation->update(['last_inbound_at' => null]);
    ($this->outbound)(['delivery_status' => null]);

    ($this->thread)()
        ->assertSeeHtml('data-chat-composer')
        ->assertSeeHtml('data-delivery="off"')
        ->assertSee('Não enviada: WhatsApp desligado neste ambiente')
        ->assertDontSee('Fora da janela')
        ->assertDontSee('Principal');
});

it('never shows the WhatsApp bar or the notice for a conversation with the ai or closed', function () {
    $withAi = Conversation::factory()->for(Stage::factory()->handledByAi())->create();
    $closed = Conversation::factory()->closed()->create();

    ($this->thread)($withAi)->assertSee('Com a '.config('services.n8n.ai_name'))->assertDontSee('Enviar retomada');
    ($this->thread)($closed)->assertSee('Conversa fechada')->assertDontSee('Enviar retomada');
});

it('flags on the cards a conversation whose last message of the team failed', function () {
    ($this->outbound)(['delivery_status' => 'failed', 'created_at' => now()->subMinute()]);
    $recovered = Conversation::factory()->for(Contact::factory()->state(['name' => 'Bruno Recuperado']))->assignedTo($this->me)->withWindowOpen()->create();
    Message::factory()->for($recovered)->create(['type' => 'outbound', 'delivery_status' => 'failed', 'created_at' => now()->subMinutes(5)]);
    Message::factory()->for($recovered)->create(['type' => 'outbound', 'delivery_status' => 'sent', 'created_at' => now()->subMinute()]);

    $list = Livewire::test(ConversationList::class)->html();
    $board = Livewire::test(Atendimento::class)->html();

    expect(substr_count($list, 'data-delivery-failed'))->toBe(1)
        ->and(substr_count($board, 'data-delivery-failed'))->toBe(1);
});

it('offers to try again a message stuck as sending for more than five minutes', function () {
    $stuck = ($this->outbound)(['delivery_status' => 'pending', 'updated_at' => now()->subMinutes(10)]);
    ($this->outbound)(['delivery_status' => 'pending', 'body' => 'Acabou de sair']);

    $html = ($this->thread)()->assertSee('Ainda não saiu')->html();

    expect(substr_count($html, 'Tentar de novo'))->toBe(1)
        ->and($html)->toContain("retryDelivery({$stuck->id})");
});

it('shows the outside-the-window notice in red on the line of the reply tabs', function () {
    $this->conversation->update(['last_inbound_at' => now()->subHours(30)]);

    $html = ($this->thread)()->html();
    $notice = substr($html, (int) strpos($html, 'data-whatsapp-notice="window_closed"'), 1500);

    expect($html)->not->toContain('data-whatsapp-bar')
        ->and($notice)->toContain('role="status"')
        ->toContain('text-danger-')
        ->toContain('Só mensagem de retomada aprovada');
});

it('puts the number actions in the number chip menu', function () {
    WhatsappNumber::factory()->create(['label' => 'Campanhas', 'phone' => '+5511999990200']);

    $html = ($this->thread)()->html();
    $chip = substr($html, (int) strpos($html, 'data-number-chip'), 4000);

    expect($html)->toContain('data-number-chip')
        ->and($chip)->toContain('Trocar número');
});

it('shows the number chip as plain text when it has no action', function () {
    $html = ($this->thread)()->html();

    expect($html)->toContain('data-number-chip')
        ->and($html)->not->toContain('Trocar número');
});

it('offers the re-engagement templates in two tabs, utility first', function () {
    $utility = WhatsappTemplate::factory()->for($this->number, 'number')->create(['name' => 'z_retomada', 'body' => 'Podemos continuar o atendimento?']);
    $marketing = WhatsappTemplate::factory()->for($this->number, 'number')->marketing()->create(['name' => 'a_contato', 'body' => 'Consegue falar comigo?']);
    $this->conversation->update(['last_inbound_at' => now()->subDays(2)]);

    $thread = ($this->thread)()->instance();

    expect($thread->defaultTemplateCategory())->toBe('utility')
        ->and($thread->templateTexts('utility'))->toBe([$utility->id => 'Podemos continuar o atendimento?'])
        ->and($thread->templateTexts('marketing'))->toBe([$marketing->id => 'Consegue falar comigo?']);

    ($this->thread)()
        ->mountAction('sendTemplate')
        ->assertActionDataSet(['category' => 'utility', 'template_id' => $utility->id]);
});

it('opens on marketing only when the number has no utility template', function () {
    $marketing = WhatsappTemplate::factory()->for($this->number, 'number')->marketing()->create();
    $this->conversation->update(['last_inbound_at' => now()->subDays(2)]);

    expect(($this->thread)()->instance()->defaultTemplateCategory())->toBe('marketing');

    ($this->thread)()
        ->mountAction('sendTemplate')
        ->assertActionDataSet(['category' => 'marketing', 'template_id' => $marketing->id]);
});

it('warns in the marketing tab that those messages cost several times more', function () {
    config(['services.whatsapp.marketing_cost_factor' => 9]);

    expect(ConversationThread::marketingCostWarning())
        ->toBe('Mensagens de Marketing costumam custar cerca de 9 vezes mais que as de Utilidade. Use só quando for mesmo um primeiro contato ou uma oferta.');

    config(['services.whatsapp.marketing_cost_factor' => 0]);

    expect(ConversationThread::marketingCostWarning())
        ->toBe('Mensagens de Marketing costumam custar bem mais que as de Utilidade. Use só quando for mesmo um primeiro contato ou uma oferta.');
});

it('sends a marketing template chosen in its tab', function () {
    WhatsappTemplate::factory()->for($this->number, 'number')->create();
    $marketing = WhatsappTemplate::factory()->for($this->number, 'number')->marketing()->create(['name' => 'contato_basico']);
    $this->conversation->update(['last_inbound_at' => now()->subDays(2)]);

    ($this->thread)()
        ->callAction('sendTemplate', ['category' => 'marketing', 'template_id' => $marketing->id])
        ->assertHasNoActionErrors();

    expect($this->conversation->messages()->where('type', 'outbound')->firstOrFail()->meta['template']['name'])->toBe('contato_basico');
});

describe('picking the number of the re-engagement message', function () {
    beforeEach(function () {
        $this->campaigns = WhatsappNumber::factory()->create(['label' => 'Campanhas', 'phone' => '+5511999990200']);
        $this->ofCampaigns = WhatsappTemplate::factory()->for($this->campaigns, 'number')->create(['name' => 'c_retomada', 'body' => 'Olá do Campanhas']);
        $this->conversation->update(['last_inbound_at' => now()->subDays(2)]);
        $this->warning = 'A conversa passa a acontecer pelo número Campanhas (+55 (11) 99999-0200). O cliente vai receber a mensagem de um número diferente do que ele usou.';
    });

    it('lets the attendant pick the number when more than one has templates, starting on the one of the conversation', function () {
        $ofMain = WhatsappTemplate::factory()->for($this->number, 'number')->create(['body' => 'Olá do Principal']);

        $thread = ($this->thread)()->instance();

        expect($thread->templateNumbers())->toBe([
            $this->campaigns->id => 'Campanhas · +55 (11) 99999-0200',
            $this->number->id => 'Principal · +55 (11) 99999-0100',
        ])
            ->and($thread->defaultTemplateNumberId())->toBe($this->number->id)
            ->and($thread->templateTexts('utility'))->toBe([$ofMain->id => 'Olá do Principal'])
            ->and($thread->numberSwitchWarning($this->number->id))->toBeNull();

        ($this->thread)()
            ->mountAction('sendTemplate')
            ->assertActionDataSet(['whatsapp_number_id' => $this->number->id, 'category' => 'utility', 'template_id' => $ofMain->id])
            ->assertFormFieldVisible('whatsapp_number_id', 'mountedActionSchema0')
            ->assertSchemaComponentHidden('number_switch_warning', 'mountedActionSchema0');
    });

    it('lists the templates of the picked number and warns that the conversation moves', function () {
        WhatsappTemplate::factory()->for($this->number, 'number')->create(['body' => 'Olá do Principal']);
        $marketing = WhatsappTemplate::factory()->for($this->campaigns, 'number')->marketing()->create(['name' => 'a_contato', 'body' => 'Oferta do Campanhas']);

        $thread = ($this->thread)()->instance();

        expect($thread->templateTexts('utility', $this->campaigns->id))->toBe([$this->ofCampaigns->id => 'Olá do Campanhas'])
            ->and($thread->templateTexts('marketing', $this->campaigns->id))->toBe([$marketing->id => 'Oferta do Campanhas'])
            ->and($thread->templateTexts('marketing', $this->number->id))->toBe([])
            ->and($thread->numberSwitchWarning($this->campaigns->id))->toBe($this->warning);

        ($this->thread)()
            ->mountAction('sendTemplate')
            ->setActionData(['whatsapp_number_id' => $this->campaigns->id])
            ->assertActionDataSet(['category' => 'utility', 'template_id' => $this->ofCampaigns->id])
            ->assertSchemaComponentVisible('number_switch_warning', 'mountedActionSchema0');
    });

    it('opens the picked number on marketing when it has no utility template', function () {
        WhatsappTemplate::factory()->for($this->number, 'number')->create();
        $this->ofCampaigns->update(['category' => 'marketing']);

        expect(($this->thread)()->instance()->defaultTemplateCategory($this->campaigns->id))->toBe('marketing');

        ($this->thread)()
            ->mountAction('sendTemplate')
            ->setActionData(['whatsapp_number_id' => $this->campaigns->id])
            ->assertActionDataSet(['category' => 'marketing', 'template_id' => $this->ofCampaigns->id]);
    });

    it('hides the number field with a single number, as before', function () {
        $this->ofCampaigns->delete();
        WhatsappTemplate::factory()->for($this->number, 'number')->create(['body' => 'Olá do Principal']);

        ($this->thread)()
            ->mountAction('sendTemplate')
            ->assertFormFieldHidden('whatsapp_number_id', 'mountedActionSchema0')
            ->assertSchemaComponentHidden('number_switch_warning', 'mountedActionSchema0');

        expect(($this->thread)()->instance()->numberSwitchWarning())->toBeNull();
    });

    it('offers the only number with templates and warns, when it is not the one of the conversation', function () {
        ($this->thread)()
            ->assertSee('Enviar retomada')
            ->mountAction('sendTemplate')
            ->assertActionDataSet(['category' => 'utility', 'template_id' => $this->ofCampaigns->id])
            ->assertFormFieldHidden('whatsapp_number_id', 'mountedActionSchema0')
            ->assertSchemaComponentVisible('number_switch_warning', 'mountedActionSchema0');

        expect(($this->thread)()->instance()->numberSwitchWarning())->toBe($this->warning);

        ($this->thread)()
            ->callAction('sendTemplate', ['template_id' => $this->ofCampaigns->id])
            ->assertHasNoActionErrors();

        expect($this->conversation->fresh()->whatsapp_number_id)->toBe($this->campaigns->id);
    });

    it('starts on the first number by name when the one of the conversation has no template and two others have', function () {
        $sales = WhatsappNumber::factory()->create(['label' => 'Vendas', 'phone' => '+5511999990300']);
        WhatsappTemplate::factory()->for($sales, 'number')->create();

        $thread = ($this->thread)()->instance();

        expect(array_keys($thread->templateNumbers()))->toBe([$this->campaigns->id, $sales->id])
            ->and($thread->defaultTemplateNumberId())->toBe($this->campaigns->id);

        ($this->thread)()
            ->mountAction('sendTemplate')
            ->assertActionDataSet(['whatsapp_number_id' => $this->campaigns->id, 'template_id' => $this->ofCampaigns->id])
            ->assertFormFieldVisible('whatsapp_number_id', 'mountedActionSchema0')
            ->assertSchemaComponentVisible('number_switch_warning', 'mountedActionSchema0');

        expect($thread->numberSwitchWarning())->toBe($this->warning);
    });

    it('sends by the picked number and shows it in the bar of the conversation', function () {
        WhatsappTemplate::factory()->for($this->number, 'number')->create();

        ($this->thread)()
            ->callAction('sendTemplate', ['whatsapp_number_id' => $this->campaigns->id, 'category' => 'utility', 'template_id' => $this->ofCampaigns->id])
            ->assertHasNoActionErrors()
            ->assertSee('passou a conversa para o número Campanhas (+55 (11) 99999-0200)')
            ->assertSeeHtml('<span class="truncate">Campanhas<span class="max-xl:hidden"> · +55 (11) 99999-0200</span></span>');

        $message = $this->conversation->messages()->where('type', 'outbound')->firstOrFail();

        expect($this->conversation->fresh()->whatsapp_number_id)->toBe($this->campaigns->id)
            ->and($message->meta['template']['whatsapp_number_id'])->toBe($this->campaigns->id);
        Queue::assertPushed(DeliverWhatsappMessage::class);
    });

    it('refuses a template that is not of the picked number', function () {
        $ofMain = WhatsappTemplate::factory()->for($this->number, 'number')->create();

        ($this->thread)()
            ->callAction('sendTemplate', ['whatsapp_number_id' => $this->campaigns->id, 'category' => 'utility', 'template_id' => $ofMain->id])
            ->assertHasActionErrors(['template_id']);

        expect($this->conversation->messages()->count())->toBe(0);
        Queue::assertNothingPushed();
    });

    it('swaps the message field for the notice when a template by another number closes an open window', function () {
        $this->conversation->update(['last_inbound_at' => now()->subHour()]);
        ($this->thread)()->assertSeeHtml('data-chat-composer');

        app(SendTemplateMessage::class)->handle($this->conversation, $this->me, $this->ofCampaigns);

        ($this->thread)()
            ->assertSee('Fora da janela de 24 h')
            ->assertDontSeeHtml('data-chat-composer');
    });

    it('does not send, nor move the conversation, when the client wrote while the modal was open', function () {
        $component = ($this->thread)()->mountAction('sendTemplate');

        // The client answers by the number of the conversation: the window is open again.
        $this->conversation->update(['last_inbound_at' => now()]);

        $component
            ->callMountedAction()
            ->assertNotified('O cliente acabou de escrever: responda em texto livre');

        expect($this->conversation->fresh()->whatsapp_number_id)->toBe($this->number->id)
            ->and($this->conversation->fresh()->whatsappWindowOpen())->toBeTrue()
            ->and($this->conversation->messages()->count())->toBe(0);
        Queue::assertNothingPushed();
    });

    describe('with the window open', function () {
        beforeEach(function () {
            WhatsappTemplate::factory()->for($this->number, 'number')->create(['body' => 'Olá do Principal']);
            $this->conversation->update(['last_inbound_at' => now()->subHour()]);
        });

        it('offers, next to the number of the conversation, to answer by another number', function () {
            ($this->thread)()
                ->assertSeeHtml('data-chat-composer')
                ->assertSee('Responder por outro número');
        });

        it('does not offer it when no other number has a template, nor outside the window', function () {
            $this->ofCampaigns->update(['is_active' => false]);
            ($this->thread)()->assertDontSee('Responder por outro número');

            $this->ofCampaigns->update(['is_active' => true]);
            $this->conversation->update(['last_inbound_at' => now()->subDays(2)]);
            ($this->thread)()->assertDontSee('Responder por outro número')->assertSee('Enviar retomada');
        });

        it('opens on the other number, never on the one of the conversation, and warns', function () {
            expect(($this->thread)()->instance()->templateNumbers(others: true))->toBe([$this->campaigns->id => 'Campanhas · +55 (11) 99999-0200']);

            ($this->thread)()
                ->mountAction('sendTemplateByOtherNumber')
                ->assertActionDataSet(['category' => 'utility', 'template_id' => $this->ofCampaigns->id])
                ->assertFormFieldHidden('whatsapp_number_id', 'mountedActionSchema0')
                ->assertSchemaComponentVisible('number_switch_warning', 'mountedActionSchema0');
        });

        it('lets the attendant pick among the other numbers when there are two', function () {
            $sales = WhatsappNumber::factory()->create(['label' => 'Vendas', 'phone' => '+5511999990300']);
            $ofSales = WhatsappTemplate::factory()->for($sales, 'number')->create();

            expect(array_keys(($this->thread)()->instance()->templateNumbers(others: true)))->toBe([$this->campaigns->id, $sales->id]);

            ($this->thread)()
                ->mountAction('sendTemplateByOtherNumber')
                ->assertActionDataSet(['whatsapp_number_id' => $this->campaigns->id, 'template_id' => $this->ofCampaigns->id])
                ->assertFormFieldVisible('whatsapp_number_id', 'mountedActionSchema0')
                ->setActionData(['whatsapp_number_id' => $sales->id])
                ->assertActionDataSet(['template_id' => $ofSales->id]);
        });

        it('sends the template by the other number, moving the conversation and closing the window', function () {
            ($this->thread)()
                ->callAction('sendTemplateByOtherNumber', ['template_id' => $this->ofCampaigns->id])
                ->assertHasNoActionErrors()
                ->assertSee('passou a conversa para o número Campanhas (+55 (11) 99999-0200)')
                ->assertSee('Olá do Campanhas')
                ->assertDontSeeHtml('data-chat-composer');

            $this->conversation->refresh();

            expect($this->conversation->whatsapp_number_id)->toBe($this->campaigns->id)
                ->and($this->conversation->whatsappWindowOpen())->toBeFalse()
                ->and($this->conversation->messages()->where('type', 'outbound')->firstOrFail()->meta['template']['whatsapp_number_id'])->toBe($this->campaigns->id);
            Queue::assertPushed(DeliverWhatsappMessage::class);
        });

        it('refuses a template of the number of the conversation in that modal', function () {
            $ofMain = WhatsappTemplate::query()->where('whatsapp_number_id', $this->number->id)->firstOrFail();

            ($this->thread)()
                ->callAction('sendTemplateByOtherNumber', ['template_id' => $ofMain->id])
                ->assertHasActionErrors(['template_id']);

            expect($this->conversation->messages()->count())->toBe(0);
        });
    });

    it('keeps asking for a number when the conversation has none to send by, even with templates elsewhere', function () {
        $this->number->update(['is_active' => false]);

        ($this->thread)()
            ->assertSee('Cadastre um número do WhatsApp para responder')
            ->assertDontSee('Enviar retomada');

        expect(($this->thread)()->instance()->templates)->toBeEmpty();
    });

    it('ignores templates of inactive numbers and inactive templates', function () {
        WhatsappTemplate::factory()->for(WhatsappNumber::factory()->create(['label' => 'Desligado', 'is_active' => false]), 'number')->create();
        WhatsappTemplate::factory()->for($this->number, 'number')->inactive()->create();

        expect(array_keys(($this->thread)()->instance()->templateNumbers()))->toBe([$this->campaigns->id]);
    });
});

describe('switching the number', function () {
    beforeEach(function () {
        CarbonImmutable::setTestNow('2026-11-13 14:00:00');
        $this->campaigns = WhatsappNumber::factory()->create(['label' => 'Campanhas', 'phone' => '+5511999990200']);
        WhatsappTemplate::factory()->for($this->campaigns, 'number')->create(['body' => 'Olá do Campanhas']);
        $this->wroteTo = fn (WhatsappNumber $number, CarbonImmutable $at): Message => Message::factory()->for($this->conversation)
            ->create(['whatsapp_number_id' => $number->id, 'created_at' => $at]);
    });

    afterEach(fn () => CarbonImmutable::setTestNow());

    it('offers the switch only while another number is active', function () {
        ($this->thread)()->assertActionVisible('switchNumber')->assertSee('Trocar número');

        $this->campaigns->update(['is_active' => false]);
        ($this->thread)()->assertActionHidden('switchNumber');
    });

    it('offers the switch with the window closed too', function () {
        $this->conversation->update(['last_inbound_at' => now()->subDays(2)]);

        ($this->thread)()->assertActionVisible('switchNumber')->assertSee('Fora da janela de 24 h');
    });

    it('does not offer it in a simulation nor while WhatsApp is off', function () {
        $simulated = Conversation::factory()->simulation()->for(Contact::factory()->simulation())->assignedTo($this->me)->create();
        ($this->thread)($simulated)->assertActionHidden('switchNumber');

        $this->api->unconfigured();
        ($this->thread)()->assertActionHidden('switchNumber');
    });

    it('lists the other numbers with the window of each', function () {
        ($this->wroteTo)($this->campaigns, now()->subHours(2));
        $sales = WhatsappNumber::factory()->create(['label' => 'Vendas', 'phone' => '+5511999990300']);

        expect(($this->thread)()->instance()->switchableNumbers())->toBe([
            $this->campaigns->id => ['label' => 'Campanhas · +55 (11) 99999-0200', 'description' => 'Janela aberta até 14/11 09:00', 'enabled' => true, 'window_open' => true],
            $sales->id => ['label' => 'Vendas · +55 (11) 99999-0300', 'description' => 'Fora da janela e sem mensagem de retomada cadastrada', 'enabled' => false, 'window_open' => false],
        ]);

        ($this->thread)()
            ->mountAction('switchNumber')
            ->assertActionDataSet(['whatsapp_number_id' => $this->campaigns->id]);
    });

    it('describes a number whose window is closed but has a re-engagement message', function () {
        expect(($this->thread)()->instance()->switchableNumbers()[$this->campaigns->id]['description'])
            ->toBe('Fora da janela: envie uma mensagem de retomada depois de trocar');
    });

    it('does not list the default number when the conversation goes out by it without one of its own', function () {
        $this->conversation->update(['whatsapp_number_id' => null]);

        expect(array_keys(($this->thread)()->instance()->switchableNumbers()))->toBe([$this->campaigns->id]);
    });

    it('switches back to the number the client wrote to lately and answers in free text', function () {
        ($this->wroteTo)($this->campaigns, now()->subHours(2));
        $this->conversation->update(['last_inbound_at' => now()->subMinutes(5)]);

        ($this->thread)()
            ->callAction('switchNumber', ['whatsapp_number_id' => $this->campaigns->id])
            ->assertHasNoActionErrors()
            ->assertNotified('Conversa passada para o número Campanhas')
            ->assertSee('passou a conversa para o número Campanhas (+55 (11) 99999-0200)')
            ->assertSeeHtml('data-chat-composer')
            ->set('body', 'Seguimos por aqui')
            ->call('send');

        expect($this->conversation->fresh()->whatsapp_number_id)->toBe($this->campaigns->id)
            ->and($this->conversation->messages()->where('type', 'outbound')->firstOrFail()->delivery_status)->toBe(DeliveryStatus::Pending);
        Queue::assertPushed(DeliverWhatsappMessage::class);
    });

    it('refuses, without an error page, a number deactivated while the modal was open', function () {
        $component = ($this->thread)()->mountAction('switchNumber');
        $this->campaigns->update(['is_active' => false]);

        $component->callMountedAction()->assertOk();

        expect($this->conversation->fresh()->whatsapp_number_id)->toBe($this->number->id);
    });

    it('does not look up the window of each number just to render the conversation', function () {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            ($this->thread)();

            return count(DB::getQueryLog());
        };

        $withTwo = $count();
        WhatsappNumber::factory()->count(3)->sequence(fn ($sequence) => ['phone' => '+55119999904'.str_pad((string) $sequence->index, 2, '0', STR_PAD_LEFT)])->create();

        expect($count())->toBe($withTwo);
    });

    it('switches to a number with the window closed and shows the re-engagement bar', function () {
        ($this->thread)()
            ->callAction('switchNumber', ['whatsapp_number_id' => $this->campaigns->id])
            ->assertSee('Fora da janela de 24 h')
            ->assertSee('Enviar retomada')
            ->assertDontSeeHtml('data-chat-composer');
    });
});
