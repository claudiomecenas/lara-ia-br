<?php

use App\Enums\MessageKind;
use App\Livewire\Chat\ConversationThread;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsappNumber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Queue::fake();
    Storage::fake('s3');
    $this->me = loginAsAttendant();
    $this->api = fakeWhatsapp();
    $this->number = WhatsappNumber::factory()->default()->create(['label' => 'Principal', 'phone' => '+5511999990100']);
    $this->conversation = Conversation::factory()->for(Contact::factory()->create())->assignedTo($this->me)->withWindowOpen($this->number)->create();
    $this->thread = fn (?Conversation $conversation = null) => Livewire::test(ConversationThread::class, ['conversationId' => ($conversation ?? $this->conversation)->id]);
    $this->png = fn (string $name = 'foto.png'): UploadedFile => UploadedFile::fake()->image($name, 40, 40);
    $this->voice = fn (): UploadedFile => UploadedFile::fake()->createWithContent('voz.ogg', file_get_contents(base_path('tests/Fixtures/voz.ogg')));
});

it('sends several files in order with the caption on the first', function () {
    $pdf = UploadedFile::fake()->createWithContent('orcamento.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");

    ($this->thread)()
        ->set('attachments', [($this->png)('a.png'), ($this->png)('b.png'), $pdf])
        ->set('body', 'segue o orçamento')
        ->call('sendAttachments')
        ->assertHasNoErrors()
        ->assertSet('attachments', [])
        ->assertSet('body', '');

    $messages = Message::query()->where('conversation_id', $this->conversation->id)->where('type', 'outbound')->orderBy('id')->get();
    expect($messages)->toHaveCount(3)
        ->and($messages[0]->meta['caption'])->toBe('segue o orçamento');
});

it('sends a recorded voice note', function () {
    ($this->thread)()
        ->set('voice', ($this->voice)())
        ->call('sendVoice')
        ->assertHasNoErrors()
        ->assertSet('voice', null);

    $message = Message::query()->where('conversation_id', $this->conversation->id)->where('type', 'outbound')->sole();
    expect($message->kind)->toBe(MessageKind::Audio);
});

it('refuses a caption over 1024 characters with attachments', function () {
    ($this->thread)()
        ->set('attachments', [($this->png)()])
        ->set('body', str_repeat('a', 1025))
        ->call('sendAttachments')
        ->assertHasErrors(['body'])
        ->assertSee('O texto junto do arquivo pode ter no máximo 1024 caracteres.');

    expect(Message::query()->where('type', 'outbound')->count())->toBe(0);
});

it('keeps the preview when the window closed meanwhile', function () {
    $thread = ($this->thread)()->set('attachments', [($this->png)()])->set('body', 'legenda');

    $this->conversation->forceFill(['last_inbound_at' => now()->subDays(2)])->save();

    $thread->call('sendAttachments')
        ->assertNotified()
        ->assertSet('body', 'legenda');

    expect($thread->get('attachments'))->toHaveCount(1)
        ->and(Message::query()->where('type', 'outbound')->count())->toBe(0);
});

it('clears the preview when another conversation is selected', function () {
    $other = Conversation::factory()->for(Contact::factory()->create())->assignedTo($this->me)->withWindowOpen($this->number)->create();

    ($this->thread)()->set('attachments', [($this->png)()]);

    // the page keys the thread by conversation: selecting another one mounts a fresh component
    ($this->thread)($other)->assertSet('attachments', [])->assertSet('voice', null);
});

it('does not offer attachments outside the window', function () {
    $this->conversation->forceFill(['last_inbound_at' => now()->subDays(2)])->save();

    expect(($this->thread)()->get('canAttach'))->toBeFalse();
});

it('offers attachments inside the window and when nothing is sent over WhatsApp', function () {
    expect(($this->thread)()->get('canAttach'))->toBeTrue();
});

it('does not offer attachments on a closed conversation', function () {
    $closed = Conversation::factory()->for(Contact::factory()->create())->closed()->create();

    expect(($this->thread)($closed)->get('canAttach'))->toBeFalse();
});

it('removes one attachment from the preview', function () {
    $thread = ($this->thread)()->set('attachments', [($this->png)('a.png'), ($this->png)('b.png')]);

    $thread->call('removeAttachment', 0);

    expect($thread->get('attachments'))->toHaveCount(1);
});

it('drops a refused voice note so the next recording starts clean', function () {
    ($this->thread)()
        ->set('voice', UploadedFile::fake()->create('voz.txt', 4, 'text/plain'))
        ->call('sendVoice')
        ->assertHasErrors(['voice'])
        ->assertSet('voice', null);

    expect(Message::query()->where('conversation_id', $this->conversation->id)->where('type', 'outbound')->exists())->toBeFalse();
});
