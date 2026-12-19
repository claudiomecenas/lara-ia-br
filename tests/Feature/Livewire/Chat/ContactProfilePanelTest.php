<?php

use App\Enums\ContactEmailAlert;
use App\Enums\ContactEmailSource;
use App\Enums\ContactPersonType;
use App\Enums\ContactPhoneKind;
use App\Enums\LaraTransferPhoneIssue;
use App\Enums\MarketingConsent;
use App\Jobs\PushContactPhoneToLaraTransfer;
use App\Livewire\Chat\ContactProfilePanel;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\ContactPhone;
use App\Models\Conversation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    $this->me = loginAsAttendant();
    $this->contact = Contact::factory()->create(['name' => 'Ana Exemplo', 'phone' => '+5521999990001']);
    $this->panel = fn (?Contact $contact = null) => Livewire::test(ContactProfilePanel::class, ['contactId' => ($contact ?? $this->contact)->id]);
});

it('fills the form from the contact, with the UF following the area code', function () {
    $this->contact->update(['city' => 'Niterói', 'birthday' => '1990-05-04', 'marketing_consent' => MarketingConsent::Granted]);

    ($this->panel)()
        ->assertSet('form.name', 'Ana Exemplo')
        ->assertSet('form.uf', '')
        ->assertSet('form.city', 'Niterói')
        ->assertSet('form.birthday', '1990-05-04')
        ->assertSet('form.marketing_consent', 'granted')
        ->assertSee('+5521999990001')
        ->assertSee('Pelo DDD (RJ)')
        ->assertSee('Salvar');
});

it('saves the fields through the Action', function () {
    ($this->panel)()
        ->set('form.name', 'Ana Exemplo Souza')
        ->set('form.uf', 'SP')
        ->set('form.city', 'Campinas')
        ->set('form.person_type', 'company')
        ->set('form.birthday', '1985-01-31')
        ->set('form.marketing_consent', 'refused')
        ->call('save')
        ->assertDispatched('contact-profile-saved')
        ->assertHasNoErrors();

    $contact = $this->contact->fresh();
    expect($contact->name)->toBe('Ana Exemplo Souza')
        ->and($contact->uf)->toBe('SP')
        ->and($contact->uf_is_manual)->toBeTrue()
        ->and($contact->city)->toBe('Campinas')
        ->and($contact->person_type)->toBe(ContactPersonType::Company)
        ->and($contact->birthday?->format('Y-m-d'))->toBe('1985-01-31')
        ->and($contact->marketing_consent)->toBe(MarketingConsent::Refused);
});

it('shows the stored values again after saving', function () {
    $this->contact->update(['uf' => 'SP', 'uf_is_manual' => true]);

    ($this->panel)()
        ->assertSet('form.uf', 'SP')
        ->set('form.name', '  Ana Nova  ')
        ->set('form.city', '  Niterói ')
        ->set('form.uf', '')
        ->call('save')
        ->assertSet('form.name', 'Ana Nova')
        ->assertSet('form.city', 'Niterói')
        ->assertSet('form.uf', '');

    expect($this->contact->fresh()->uf)->toBe('RJ');
});

it('exposes no method that takes an email row from the browser', function () {
    $methods = collect((new ReflectionClass(ContactProfilePanel::class))->getMethods(ReflectionMethod::IS_PUBLIC))
        ->filter(fn (ReflectionMethod $method) => $method->getDeclaringClass()->getName() === ContactProfilePanel::class)
        ->filter(fn (ReflectionMethod $method) => collect($method->getParameters())->contains(fn (ReflectionParameter $p) => (string) $p->getType() === ContactEmail::class))
        ->map->getName();

    expect($methods->all())->toBe([]);
});

it('turns a refusal of the Action into a notification', function () {
    ($this->panel)()
        ->set('form.name', '  ')
        ->call('save')
        ->assertNotified('Informe o nome do contato.')
        ->assertNotDispatched('contact-profile-saved');

    expect($this->contact->fresh()->name)->toBe('Ana Exemplo');
});

it('adds an email and refuses an invalid one', function () {
    ($this->panel)()
        ->set('newEmail', 'nao-e-email')
        ->call('addEmail')
        ->assertHasErrors(['newEmail'])
        ->assertSee('E-mail inválido.')
        ->set('newEmail', ' Ana@Exemplo.com ')
        ->call('addEmail')
        ->assertHasNoErrors()
        ->assertSet('newEmail', '')
        ->assertDispatched('contact-profile-saved')
        ->assertSee('ana@exemplo.com');

    expect(ContactEmail::where('contact_id', $this->contact->id)->pluck('email')->all())->toBe(['ana@exemplo.com'])
        ->and($this->contact->fresh()->email)->toBe('ana@exemplo.com');
});

it('lists the primary first with the source badges, and hides removed ones', function () {
    ContactEmail::factory()->for($this->contact)->create(['email' => 'outro@exemplo.com', 'source' => ContactEmailSource::Conversation, 'created_at' => CarbonImmutable::parse('2026-11-12 15:00:00')]);
    $this->contact->update(['email' => 'principal@exemplo.com']);
    ContactEmail::factory()->for($this->contact)->removed()->create(['email' => 'apagado@exemplo.com']);

    ($this->panel)()
        ->assertSeeInOrder(['principal@exemplo.com', 'Principal', 'outro@exemplo.com', 'Achado na conversa · 12/11'])
        ->assertSee('Digitado')
        ->assertDontSee('apagado@exemplo.com');
});

it('removes an email and makes another the primary', function () {
    $this->contact->update(['email' => 'um@exemplo.com']);
    $second = ContactEmail::factory()->for($this->contact)->create(['email' => 'dois@exemplo.com']);

    ($this->panel)()->call('makePrimary', $second->id)->assertDispatched('contact-profile-saved');
    expect($this->contact->fresh()->email)->toBe('dois@exemplo.com');

    ($this->panel)()->call('removeEmail', $second->id)->assertDontSee('dois@exemplo.com');
    expect($second->fresh()->removed_at)->not->toBeNull()
        ->and($this->contact->fresh()->email)->toBe('um@exemplo.com');
});

it('refuses an email of another contact', function (string $method) {
    $foreign = ContactEmail::factory()->create(['email' => 'alheio@exemplo.com']);

    ($this->panel)()->call($method, $foreign->id)->assertNotFound();

    expect($foreign->fresh()->removed_at)->toBeNull()
        ->and($foreign->fresh()->reviewed_at)->toBeNull();
})->with(['removeEmail', 'makePrimary', 'review', 'fixTypo']);

it('shows a suspected typo with its fixes and fixes it', function () {
    $conversation = Conversation::factory()->for($this->contact)->create();
    $typo = ContactEmail::factory()->for($this->contact)->create([
        'email' => 'ana@gmial.com', 'source' => ContactEmailSource::Conversation,
        'alert' => ContactEmailAlert::SuspectedTypo, 'alert_conversation_id' => $conversation->id,
    ]);

    ($this->panel)()
        ->assertSeeHtml('data-email-alert="suspected_typo"')
        ->assertSee('Parece erro de digitação')
        ->assertSee('Corrigir para ana@gmail.com')
        ->assertSee('Está certo')
        ->call('fixTypo', $typo->id)
        ->assertDispatched('contact-profile-saved')
        ->assertDontSee('ana@gmial.com');

    expect($typo->fresh()->removed_at)->not->toBeNull()
        ->and(ContactEmail::active()->where('contact_id', $this->contact->id)->pluck('email')->all())->toBe(['ana@gmail.com'])
        ->and($this->contact->fresh()->email)->toBe('ana@gmail.com');
});

it('confirms a suspected typo as right', function () {
    $typo = ContactEmail::factory()->for($this->contact)->create(['email' => 'ana@gmial.com', 'alert' => ContactEmailAlert::SuspectedTypo]);

    ($this->panel)()->call('review', $typo->id)->assertDontSeeHtml('data-email-alert');

    expect($typo->fresh()->reviewed_at)->not->toBeNull()
        ->and($typo->fresh()->isActive())->toBeTrue();
});

it('names the other contact on an other-contact alert and takes the Ciente', function () {
    $other = Contact::factory()->create(['name' => 'Bruno Exemplo']);
    ContactEmail::factory()->for($other)->create(['email' => 'casa@exemplo.com']);
    $row = ContactEmail::factory()->for($this->contact)->create(['email' => 'casa@exemplo.com', 'alert' => ContactEmailAlert::OtherContact]);

    ($this->panel)()
        ->assertSeeHtml('data-email-alert="other_contact"')
        ->assertSee('Bruno Exemplo')
        ->assertSee('Ciente')
        ->call('review', $row->id)
        ->assertDontSeeHtml('data-email-alert');

    expect($row->fresh()->reviewed_at)->not->toBeNull();
});

it('keeps double quotes out of the x-data blocks of the panel', function () {
    $path = resource_path('views/livewire/chat/contact-profile-panel.blade.php');
    preg_match_all('/x-data="([^"]*)"/', file_get_contents($path), $blocks);

    $html = ($this->panel)()->html();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    foreach ((new DOMXPath($dom))->query('//*[@x-data]') as $node) {
        expect($node->getAttribute('x-data'))->toStartWith('{')->toEndWith('}');
    }

    // Each x-data in the source must close at its own closing brace: a double quote inside would cut it.
    foreach ($blocks[1] as $block) {
        expect(trim($block))->toStartWith('{')->toEndWith('}');
    }
});

it('limits the name and city inputs to the column sizes', function () {
    ($this->panel)()
        ->assertSeeHtml('wire:model="form.name" maxlength="150"')
        ->assertSeeHtml('wire:model="form.city" maxlength="120"');
});

/*
 * Other numbers, possible duplicates and the merge window.
 */

/** The three duplicate warnings at once: email of another contact, primary in another contact's numbers, LaraTransfer conflict. */
function seedThreeDuplicates(Contact $contact): array
{
    $bruno = Contact::factory()->create(['name' => 'Bruno Exemplo', 'phone' => '+5511988880001']);
    ContactEmail::factory()->for($bruno)->create(['email' => 'casa@exemplo.test']);
    ContactEmail::factory()->for($contact)->create(['email' => 'casa@exemplo.test', 'alert' => ContactEmailAlert::OtherContact]);

    $carla = Contact::factory()->create(['name' => 'Carla Exemplo', 'phone' => '+5511988880002']);
    ContactPhone::factory()->for($carla)->create(['phone' => $contact->phone, 'kind' => ContactPhoneKind::Previous]);

    $davi = Contact::factory()->create(['name' => 'Davi Exemplo', 'phone' => '+5511988880003']);
    $contact->forceFill(['laratransfer_phone_conflict_contact_id' => $davi->id])->save();

    return [$bruno, $carla, $davi];
}

it('shows the three duplicate warnings to an attendant with the guidance and no merge button', function () {
    seedThreeDuplicates($this->contact);

    ($this->panel)()
        ->assertSeeHtml('data-duplicate-alert="email"')
        ->assertSeeHtml('data-duplicate-alert="phone"')
        ->assertSeeHtml('data-duplicate-alert="laratransfer"')
        ->assertSee('Também está no cadastro de Bruno Exemplo.')
        ->assertSee('Este número está registrado como número antigo de Carla Exemplo.')
        ->assertSee('O LaraTransfer trocou o telefone deste cliente para o número de Davi Exemplo.')
        ->assertSee('Avise a gerência para unir os contatos.')
        ->assertDontSee('É a mesma pessoa: unir contatos')
        ->assertDontSeeHtml('data-merge-open');
});

it('lists the duplicates with the other contact of each', function () {
    [$bruno, $carla, $davi] = seedThreeDuplicates($this->contact);

    $duplicates = collect(($this->panel)()->instance()->duplicates());

    expect($duplicates->pluck('contact_id', 'reason')->all())
        ->toBe(['email' => $bruno->id, 'phone' => $carla->id, 'laratransfer' => $davi->id]);
});

it('shows the LaraTransfer conflict from the other contact too', function () {
    $holder = clientContact(['name' => 'Ana Cliente', 'phone' => '+5511988880004']);
    $holder->forceFill(['laratransfer_phone_conflict_contact_id' => $this->contact->id])->save();

    ($this->panel)()
        ->assertSeeHtml('data-duplicate-alert="laratransfer"')
        ->assertSee('O LaraTransfer registra este número como o do cliente Ana Cliente.');
});

it('says "outro número" for a number registered as another number', function () {
    $carla = Contact::factory()->create(['name' => 'Carla Exemplo']);
    ContactPhone::factory()->for($carla)->create(['phone' => $this->contact->phone, 'kind' => ContactPhoneKind::Other]);

    ($this->panel)()->assertSee('Este número está registrado como outro número de Carla Exemplo.');
});

it('gives a manager the merge buttons instead of the guidance', function () {
    loginAsManager();
    seedThreeDuplicates($this->contact);

    ($this->panel)()
        ->assertSee('É a mesma pessoa: unir contatos')
        ->assertSeeHtml('data-merge-open')
        ->assertSee('Unir com outro contato')
        ->assertDontSee('Avise a gerência para unir os contatos.');
});

it('denies a merge called straight by an attendant', function () {
    $other = Contact::factory()->create();

    ($this->panel)()
        ->call('openMerge', $other->id)
        ->assertSet('mergeWithId', null)
        ->set('mergeWithId', $other->id)
        ->set('mergePrimary', $this->contact->phone)
        ->call('confirmMerge')
        ->assertNotified('Você não tem permissão para mudar este cadastro.');

    expect(Contact::whereKey([$this->contact->id, $other->id])->count())->toBe(2);
});

it('opens the window straight with the single owner of an email, and with the choice for two', function () {
    loginAsManager();
    [$bruno] = seedThreeDuplicates($this->contact);
    $row = ContactEmail::query()->where('contact_id', $this->contact->id)->sole();

    $panel = ($this->panel)()
        ->call('openMergeForEmail', $row->id)
        ->assertSet('mergeWithId', $bruno->id)
        ->assertSet('mergeChoosing', false)
        ->assertSet('mergePrimary', $this->contact->phone)
        ->assertSeeHtml('data-merge-modal')
        ->assertSee('Bruno Exemplo')
        ->call('cancelMerge')
        ->assertSet('mergeWithId', null)
        ->assertDontSeeHtml('data-merge-modal');

    $erica = Contact::factory()->create(['name' => 'Erica Exemplo']);
    ContactEmail::factory()->for($erica)->create(['email' => 'casa@exemplo.test']);

    $panel->call('openMergeForEmail', $row->id)
        ->assertSet('mergeWithId', null)
        ->assertSet('mergeChoosing', true)
        ->assertSeeHtml('data-merge-modal')
        ->assertSee('Erica Exemplo');

    expect(collect($panel->instance()->mergeCandidates())->pluck('id')->sort()->values()->all())
        ->toBe(collect([$bruno->id, $erica->id])->sort()->values()->all());
});

it('finds merge candidates by name, primary and other number, never itself, a simulation or the trash', function () {
    loginAsManager();
    $carla = Contact::factory()->create(['name' => 'Carla Busca', 'phone' => '+5511988880005']);
    $other = Contact::factory()->create(['name' => 'Davi Exemplo', 'phone' => '+5511988880006']);
    ContactPhone::factory()->for($other)->create(['phone' => '+5567991110002']);
    Contact::factory()->simulation()->create(['name' => 'Carla Simulada']);
    Contact::factory()->create(['name' => 'Carla Lixeira'])->delete();

    $panel = ($this->panel)()->call('openMerge')->assertSet('mergeChoosing', true);
    $ids = fn (string $search) => collect($panel->set('mergeSearch', $search)->instance()->mergeCandidates())->pluck('id')->all();

    expect($ids('carla'))->toBe([$carla->id])
        ->and($ids('988880005'))->toBe([$carla->id])
        ->and($ids('(67) 99111-0002'))->toBe([$other->id])
        ->and($ids('Ana'))->toBe([])
        ->and($ids('ca'))->toBe([]);

    $panel->set('mergeSearch', 'carla')->assertSee('Carla Busca')->call('chooseMerge', $carla->id)
        ->assertSet('mergeWithId', $carla->id)
        ->assertSet('mergeChoosing', false);
});

it('gives no candidates without the permission', function () {
    Contact::factory()->create(['name' => 'Carla Busca']);

    $panel = ($this->panel)()->set('mergeSearch', 'carla');

    expect($panel->instance()->mergeCandidates())->toBe([]);
});

it('shows both sides in the window, with the LaraTransfer sentence only when one is a client', function () {
    loginAsManager();
    Conversation::factory()->for($this->contact)->closed()->create();
    Conversation::factory()->for($this->contact)->legacy()->create();
    $other = Contact::factory()->create(['name' => 'Bruno Exemplo', 'phone' => '+5567991110000']);
    ContactEmail::factory()->for($other)->create(['email' => 'bruno@exemplo.test']);

    ($this->panel)()->call('openMerge', $other->id)
        ->assertSeeHtml('data-merge-modal')
        ->assertSee('Unir contatos')
        ->assertSee(['Ana Exemplo', '+55 (21) 99999-0001', 'Lead novo', '2 conversas'])
        ->assertSee(['Bruno Exemplo', '+55 (67) 99111-0000', 'Nenhuma conversa', 'bruno@exemplo.test'])
        ->assertSee('Número principal')
        ->assertSee('O outro número é')
        ->assertSee('Outro número (usa os dois)')
        ->assertSee('Fica um contato só, com as conversas e os e-mails dos dois.')
        ->assertSee('Não dá para desfazer.')
        ->assertDontSee('O telefone será corrigido no LaraTransfer.');

    $client = clientContact(['name' => 'Cliente Exemplo', 'phone' => '+5567991110001']);
    $client->forceFill(['laratransfer_transfers' => 4])->save();

    ($this->panel)()->call('openMerge', $client->id)
        ->assertSee('Cliente · 4 transfers')
        ->assertSee('O telefone será corrigido no LaraTransfer.');
});

it('merges and then shows the contact that stayed', function () {
    Queue::fake();
    loginAsManager();
    $conversation = Conversation::factory()->for($this->contact)->create();
    $client = clientContact(['name' => 'Cliente Exemplo', 'phone' => '+5567991110001']);

    ($this->panel)()
        ->call('openMerge', $client->id)
        ->set('mergeKind', 'other')
        ->call('confirmMerge')
        ->assertHasNoErrors()
        ->assertNotified('Contatos unidos.')
        ->assertDispatched('contact-profile-saved')
        ->assertSet('contactId', $client->id)
        ->assertSet('mergeWithId', null)
        ->assertSet('form.name', 'Cliente Exemplo')
        ->assertDontSeeHtml('data-merge-modal');

    expect(Contact::withTrashed()->find($this->contact->id))->toBeNull()
        ->and($conversation->fresh()->contact_id)->toBe($client->id)
        ->and($client->fresh()->phone)->toBe('+5521999990001')
        ->and(ContactPhone::where('contact_id', $client->id)->sole()->kind)->toBe(ContactPhoneKind::Other);
});

it('turns a refusal of the merge into a notification', function () {
    loginAsManager();
    $mine = clientContact(['name' => 'Ana Cliente', 'phone' => '+5511988880007']);
    $other = clientContact(['name' => 'Bruno Cliente', 'phone' => '+5511988880008', 'laratransfer_client_id' => 8]);

    ($this->panel)($mine)
        ->call('openMerge', $other->id)
        ->call('confirmMerge')
        ->assertNotified('Os dois contatos são clientes no LaraTransfer. Una os cadastros lá primeiro.')
        ->assertNotDispatched('contact-profile-saved')
        ->assertSet('contactId', $mine->id);

    expect(Contact::whereKey([$mine->id, $other->id])->count())->toBe(2);
});

it('lists the other numbers with their kind, and lets only the permission add and remove', function () {
    ContactPhone::factory()->for($this->contact)->create(['phone' => '+5567991110000', 'kind' => ContactPhoneKind::Previous]);

    ($this->panel)()
        ->assertSeeHtml('data-other-phones')
        ->assertSee(['+55 (67) 99111-0000', 'Número antigo'])
        ->assertDontSee('Acrescentar número')
        ->assertDontSeeHtml('removePhone(');

    loginAsManager();

    ($this->panel)()
        ->assertSee('Acrescentar número')
        ->assertSeeHtml('removePhone(');
});

it('adds and removes other numbers through the Actions', function () {
    loginAsManager();

    $panel = ($this->panel)()
        ->set('newPhone', '(67) 99111-0000')
        ->set('newPhoneKind', 'other')
        ->call('addPhone')
        ->assertHasNoErrors()
        ->assertSet('newPhone', '')
        ->assertDispatched('contact-profile-saved')
        ->assertSee('+55 (67) 99111-0000');

    $row = ContactPhone::where('contact_id', $this->contact->id)->sole();
    expect($row->phone)->toBe('+5567991110000')->and($row->kind)->toBe(ContactPhoneKind::Other);

    $panel->set('newPhone', $this->contact->phone)->call('addPhone')
        ->assertHasErrors(['newPhone'])
        ->assertSee('Este número já está no cadastro.');

    $panel->call('removePhone', $row->id)->assertDontSee('+55 (67) 99111-0000');
    expect(ContactPhone::whereKey($row->id)->exists())->toBeFalse();

    $foreign = ContactPhone::factory()->create();
    $panel->call('removePhone', $foreign->id)->assertNotFound();
});

it('refuses adding a number without the permission', function () {
    ($this->panel)()
        ->set('newPhone', '+5567991110000')
        ->call('addPhone')
        ->assertNotified('Você não tem permissão para mudar este cadastro.');

    expect(ContactPhone::count())->toBe(0);
});

it('shows the LaraTransfer pending strip with its reason and retries with the permission', function () {
    Queue::fake();
    $client = clientContact(['laratransfer_phone_pending_at' => now(), 'laratransfer_phone_issue' => LaraTransferPhoneIssue::PhoneTaken]);

    ($this->panel)($client)
        ->assertSeeHtml('data-laratransfer-pending')
        ->assertSee('O número já é de outro cliente no LaraTransfer')
        ->assertDontSee('Tentar de novo');

    loginAsManager();

    ($this->panel)($client)
        ->assertSee('Tentar de novo')
        ->call('retryLaraTransfer')
        ->assertDispatched('contact-profile-saved');

    Queue::assertPushed(PushContactPhoneToLaraTransfer::class);
    expect($client->fresh()->laratransfer_phone_issue)->toBeNull();
});

it('has no pending strip for a contact without a pending correction', function () {
    ($this->panel)()->assertDontSeeHtml('data-laratransfer-pending');
});

it('keeps double quotes out of the x-data blocks of the panel partials', function () {
    foreach (glob(resource_path('views/livewire/chat/partials/*.blade.php')) as $path) {
        preg_match_all('/x-data="([^"]*)"/', file_get_contents($path), $blocks);

        foreach ($blocks[1] as $block) {
            expect(trim($block))->toStartWith('{')->toEndWith('}');
        }
    }

    expect(file_exists(resource_path('views/livewire/chat/partials/merge-contacts.blade.php')))->toBeTrue();
});
