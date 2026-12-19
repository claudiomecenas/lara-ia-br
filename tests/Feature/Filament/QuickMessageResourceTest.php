<?php

use App\Filament\Resources\QuickMessages\Pages\CreateQuickMessage;
use App\Filament\Resources\QuickMessages\Pages\EditQuickMessage;
use App\Filament\Resources\QuickMessages\Pages\ListQuickMessages;
use App\Filament\Resources\QuickMessages\QuickMessageResource;
use App\Models\QuickMessage;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Components\Component;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\get;

it('lists quick messages for an attendant', function () {
    loginAsAttendant();
    $message = QuickMessage::factory()->create(['title' => 'Boas-vindas']);

    get(QuickMessageResource::getUrl())->assertOk();

    Livewire::test(ListQuickMessages::class)
        ->assertCanSeeTableRecords([$message])
        ->assertSee('Boas-vindas');
});

it('shows the item in the Cadastros menu right after Modelos de mensagens', function () {
    expect(QuickMessageResource::getNavigationLabel())->toBe('Mensagens rápidas')
        ->and(QuickMessageResource::getNavigationGroup())->toBe('Cadastros')
        ->and(QuickMessageResource::getNavigationSort())->toBe(38)
        ->and(QuickMessageResource::getTitleCaseModelLabel())->toBe('mensagem rápida')
        ->and(QuickMessageResource::getUrl())->toEndWith('/mensagens-rapidas');
});

it('creates a quick message and records who created it', function () {
    $user = loginAsAttendant();

    Livewire::test(CreateQuickMessage::class)
        ->fillForm(['title' => 'Boas-vindas', 'body' => 'Olá! Como podemos ajudar?'])
        ->call('create')
        ->assertHasNoFormErrors();

    $message = QuickMessage::query()->firstOrFail();

    expect($message->title)->toBe('Boas-vindas')
        ->and($message->body)->toBe('Olá! Como podemos ajudar?')
        ->and($message->is_active)->toBeTrue()
        ->and($message->created_by_user_id)->toBe($user->id);
});

it('stores the body untouched', function (string $body) {
    loginAsAttendant();

    Livewire::test(CreateQuickMessage::class)
        ->fillForm(['title' => 'Texto', 'body' => $body])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(QuickMessage::query()->firstOrFail()->body)->toBe($body);
})->with([
    'line breaks' => ["Linha 1\nLinha 2"],
    'quotes, emoji and markup' => ['Olá "amigo" 😀 </script> {{ x }}'],
    'exactly 4000 characters' => [str_repeat('a', 4000)],
]);

it('refuses what does not fit the register', function (array $data, string $field) {
    loginAsAttendant();
    QuickMessage::factory()->create(['title' => 'Boas-vindas']);

    Livewire::test(CreateQuickMessage::class)
        ->fillForm(['title' => 'Nova', 'body' => 'Texto', ...$data])
        ->call('create')
        ->assertHasFormErrors([$field]);

    expect(QuickMessage::query()->count())->toBe(1);
})->with([
    'title differing only by case' => [['title' => 'BOAS-VINDAS'], 'title'],
    'title longer than 80' => [['title' => str_repeat('a', 81)], 'title'],
    'empty title' => [['title' => ''], 'title'],
    'body longer than 4000' => [['body' => str_repeat('a', 4001)], 'body'],
    'empty body' => [['body' => ''], 'body'],
    'blank body' => [['body' => "  \n  "], 'body'],
]);

it('accepts a title of exactly 80 characters', function () {
    loginAsAttendant();

    Livewire::test(CreateQuickMessage::class)
        ->fillForm(['title' => str_repeat('a', 80), 'body' => 'Texto'])
        ->call('create')
        ->assertHasNoFormErrors();
});

it('trims the title and the body on save, keeping the line breaks inside', function () {
    loginAsAttendant();

    Livewire::test(CreateQuickMessage::class)
        ->fillForm(['title' => '  Boas-vindas ', 'body' => "\n  Linha 1\nLinha 2 \n\n"])
        ->call('create')
        ->assertHasNoFormErrors();

    $message = QuickMessage::query()->firstOrFail();

    expect($message->title)->toBe('Boas-vindas')->and($message->body)->toBe("Linha 1\nLinha 2");
});

it('refuses renaming a quick message to the title of another one, in any case', function () {
    loginAsAttendant();
    QuickMessage::factory()->create(['title' => 'Boas-vindas']);
    $message = QuickMessage::factory()->create(['title' => 'Pagamento']);

    Livewire::test(EditQuickMessage::class, ['record' => $message->getRouteKey()])
        ->fillForm(['title' => ' boas-VINDAS '])
        ->call('save')
        ->assertHasFormErrors(['title']);

    expect($message->fresh()?->title)->toBe('Pagamento');
});

it('hides bulk delete from an attendant', function () {
    loginAsAttendant();
    QuickMessage::factory()->create();

    Livewire::test(ListQuickMessages::class)
        ->assertActionHidden(TestAction::make('delete')->table()->bulk());
});

it('accepts saving a quick message with its own title', function () {
    loginAsAttendant();
    $message = QuickMessage::factory()->create(['title' => 'Boas-vindas']);

    Livewire::test(EditQuickMessage::class, ['record' => $message->getRouteKey()])
        ->fillForm(['body' => 'Texto novo', 'is_active' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($message->fresh()?->body)->toBe('Texto novo')
        ->and($message->fresh()?->is_active)->toBeFalse();
});

it('hides delete from an attendant', function () {
    loginAsAttendant();
    $message = QuickMessage::factory()->create();

    Livewire::test(EditQuickMessage::class, ['record' => $message->getRouteKey()])
        ->assertActionHidden(DeleteAction::class);
});

it('deletes for who holds excluir_registros', function () {
    loginAsManager();
    $message = QuickMessage::factory()->create();

    Livewire::test(EditQuickMessage::class, ['record' => $message->getRouteKey()])
        ->callAction(DeleteAction::class);

    expect(QuickMessage::query()->count())->toBe(0);
});

it('searches by title and by body and filters by Ativa', function () {
    loginAsAttendant();
    $byBody = QuickMessage::factory()->create(['title' => 'Cobrança', 'body' => 'Aceitamos Pix como pagamento']);
    $other = QuickMessage::factory()->create(['title' => 'Boas-vindas', 'body' => 'Olá!']);
    $inactive = QuickMessage::factory()->inactive()->create(['title' => 'Antiga', 'body' => 'Olá!']);

    Livewire::test(ListQuickMessages::class)
        ->searchTable('pagamento')
        ->assertCanSeeTableRecords([$byBody])
        ->assertCanNotSeeTableRecords([$other, $inactive])
        ->searchTable('boas')
        ->assertCanSeeTableRecords([$other])
        ->searchTable()
        ->filterTable('is_active', true)
        ->assertCanSeeTableRecords([$byBody, $other])
        ->assertCanNotSeeTableRecords([$inactive]);
});

it('creates with images, stored reduced in quick-messages', function () {
    Storage::fake('s3');
    loginAsAttendant();

    Livewire::test(CreateQuickMessage::class)
        ->fillForm([
            'title' => 'Ponto de encontro',
            'body' => 'Saída pelo portão B',
            'images' => [UploadedFile::fake()->image('p.png', 3000, 2000)],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $message = QuickMessage::query()->firstOrFail();

    expect($message->images)->toHaveCount(1)
        ->and($message->images[0] ?? '')->toStartWith('quick-messages/')->toEndWith('.jpg')
        ->and($message->body)->toBe('Saída pelo portão B');

    $path = (string) $message->images[0];
    Storage::disk('s3')->assertExists($path);
    $size = getimagesizefromstring((string) Storage::disk('s3')->get($path));

    expect($size)->not->toBeFalse()
        ->and(max($size[0], $size[1]))->toBeLessThanOrEqual(1024)
        ->and(Storage::disk('s3')->allFiles('quick-messages'))->toBe([$path]);
});

it('accepts an image without text', function () {
    Storage::fake('s3');
    loginAsAttendant();

    Livewire::test(CreateQuickMessage::class)
        ->fillForm(['title' => 'Mapa', 'body' => '  ', 'images' => [UploadedFile::fake()->image('m.jpg', 400, 300)]])
        ->call('create')
        ->assertHasNoFormErrors();

    $message = QuickMessage::query()->firstOrFail();

    expect($message->body)->toBeNull()->and($message->images)->toHaveCount(1);
});

it('refuses no text and no image', function () {
    Storage::fake('s3');
    loginAsAttendant();

    Livewire::test(CreateQuickMessage::class)
        ->fillForm(['title' => 'Vazia', 'body' => ''])
        ->call('create')
        ->assertHasFormErrors(['body' => 'Escreva a mensagem ou anexe uma imagem.']);

    expect(QuickMessage::query()->count())->toBe(0);
});

it('limits the text to 1024 with an image', function () {
    Storage::fake('s3');
    loginAsAttendant();

    Livewire::test(CreateQuickMessage::class)
        ->fillForm(['title' => 'Longa', 'body' => str_repeat('a', 1025), 'images' => [UploadedFile::fake()->image('a.jpg', 200, 200)]])
        ->call('create')
        ->assertHasFormErrors(['body' => 'Com imagem, o texto vai como legenda e pode ter no máximo 1.024 caracteres.']);

    expect(QuickMessage::query()->count())->toBe(0);

    Livewire::test(CreateQuickMessage::class)
        ->fillForm(['title' => 'Certa', 'body' => str_repeat('a', 1024), 'images' => [UploadedFile::fake()->image('a.jpg', 200, 200)]])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(QuickMessage::query()->firstOrFail()->body)->toBe(str_repeat('a', 1024));
});

it('keeps 4000 without an image', function () {
    loginAsAttendant();

    Livewire::test(CreateQuickMessage::class)
        ->fillForm(['title' => 'Texto longo', 'body' => str_repeat('a', 4000)])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(QuickMessage::query()->firstOrFail()->images)->toBeNull();
});

it('refuses more than 5 images', function () {
    Storage::fake('s3');
    loginAsAttendant();

    $images = array_map(fn (int $i) => UploadedFile::fake()->image("f{$i}.jpg", 100, 100), range(1, 6));

    Livewire::test(CreateQuickMessage::class)
        ->fillForm(['title' => 'Muitas', 'body' => 'Texto', 'images' => $images])
        ->call('create')
        ->assertHasFormErrors(['images']);

    expect(QuickMessage::query()->count())->toBe(0)
        ->and(Storage::disk('s3')->allFiles('quick-messages'))->toBe([]);
});

it('refuses a file that is not JPG or PNG', function () {
    Storage::fake('s3');
    loginAsAttendant();

    Livewire::test(CreateQuickMessage::class)
        ->fillForm(['title' => 'Arquivo', 'body' => 'Texto', 'images' => [UploadedFile::fake()->createWithContent('roteiro.pdf', "%PDF-1.4\n%fake\n")]])
        ->call('create')
        ->assertHasFormErrors(['images']);

    expect(QuickMessage::query()->count())->toBe(0);
});

it('refuses a picture above 40 megapixels with a field error', function () {
    Storage::fake('s3');
    loginAsAttendant();
    $header = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NN', 10000, 5000)."\x08\x02\x00\x00\x00".pack('N', 0);

    Livewire::test(CreateQuickMessage::class)
        ->fillForm(['title' => 'Panorama', 'body' => 'Texto', 'images' => [UploadedFile::fake()->createWithContent('panorama.png', $header)]])
        ->call('create')
        ->assertHasFormErrors(['images' => 'Foto muito grande. Envie uma foto de até 40 megapixels']);

    expect(QuickMessage::query()->count())->toBe(0)
        ->and(Storage::disk('s3')->allFiles('quick-messages'))->toBe([]);
});

it('opens the edit form with the saved images pointing to the app route', function () {
    Storage::fake('s3');
    loginAsAttendant();
    $message = QuickMessage::factory()->withImages(2)->create();

    $page = Livewire::test(EditQuickMessage::class, ['record' => $message->getRouteKey()])->instance();
    $field = $page->form->getComponent(fn (Component $component): bool => $component instanceof FileUpload && $component->getName() === 'images');

    expect($field)->toBeInstanceOf(FileUpload::class);
    assert($field instanceof FileUpload);

    $urls = array_values(array_map(fn (?array $file): ?string => $file['url'] ?? null, $field->getUploadedFiles() ?? []));

    expect($urls)->toBe([
        route('quick-messages.image', [$message, 0]),
        route('quick-messages.image', [$message, 1]),
    ]);
});

it('keeps the images untouched when only the title changes', function () {
    Storage::fake('s3');
    loginAsAttendant();
    $message = QuickMessage::factory()->withImages(2)->create(['title' => 'Antigo']);
    $before = $message->images ?? [];
    $contents = array_map(fn (string $path): ?string => Storage::disk('s3')->get($path), $before);

    Livewire::test(EditQuickMessage::class, ['record' => $message->getRouteKey()])
        ->fillForm(['title' => 'Novo'])
        ->call('save')
        ->assertHasNoFormErrors();

    $message->refresh();

    expect($message->title)->toBe('Novo')
        ->and($message->images)->toBe($before)
        ->and(array_map(fn (string $path): ?string => Storage::disk('s3')->get($path), $before))->toBe($contents);

    $files = Storage::disk('s3')->allFiles('quick-messages');
    sort($files);
    $expected = $before;
    sort($expected);

    expect($files)->toBe($expected);
});

it('shows Só imagem in the table for an image-only message', function () {
    Storage::fake('s3');
    loginAsAttendant();
    $message = QuickMessage::factory()->withImages()->create(['title' => 'Mapa do aeroporto', 'body' => null]);

    Livewire::test(ListQuickMessages::class)
        ->assertCanSeeTableRecords([$message])
        ->assertSee('Só imagem')
        ->assertSee(route('quick-messages.image', [$message, 0]));
});

it('refuses a file path the record does not have and leaves that file alone', function () {
    Storage::fake('s3');
    loginAsAttendant();
    Storage::disk('s3')->put('whatsapp/1/x.jpg', 'lead photo');
    $message = QuickMessage::factory()->withImages()->create();
    $before = $message->images;

    Livewire::test(EditQuickMessage::class, ['record' => $message->getRouteKey()])
        ->set('data.images', ['a' => $before[0] ?? '', 'b' => 'whatsapp/1/x.jpg'])
        ->call('save')
        ->assertHasFormErrors(['images']);

    expect($message->fresh()?->images)->toBe($before);
    Storage::disk('s3')->assertExists('whatsapp/1/x.jpg');
});

it('shrinks the pictures in the browser before they go up, never enlarging them', function () {
    loginAsAttendant();

    $page = Livewire::test(CreateQuickMessage::class)->instance();
    $field = $page->form->getComponent(fn (Component $component): bool => $component instanceof FileUpload && $component->getName() === 'images');

    assert($field instanceof FileUpload);

    expect($field->getImageResizeTargetWidth())->toBe('2048')
        ->and($field->getImageResizeTargetHeight())->toBe('2048')
        ->and($field->getImageResizeMode())->toBe('contain')
        ->and($field->getImageResizeUpscale())->toBeFalse();
});

it('deletes the images from the disk on bulk delete', function () {
    Storage::fake('s3');
    loginAsManager();
    $messages = QuickMessage::factory()->withImages(2)->count(2)->create();
    Storage::disk('s3')->put('whatsapp/1/x.jpg', 'lead photo');

    expect(Storage::disk('s3')->allFiles('quick-messages'))->toHaveCount(4);

    Livewire::test(ListQuickMessages::class)
        ->selectTableRecords($messages->modelKeys())
        ->callAction(TestAction::make('delete')->table()->bulk());

    expect(QuickMessage::query()->count())->toBe(0)
        ->and(Storage::disk('s3')->allFiles('quick-messages'))->toBe([]);
    Storage::disk('s3')->assertExists('whatsapp/1/x.jpg');
});

it('deletes only the image taken out in the edit form', function () {
    Storage::fake('s3');
    loginAsAttendant();
    $message = QuickMessage::factory()->withImages(3)->create();
    [$first, $removed, $third] = $message->images ?? [];

    Livewire::test(EditQuickMessage::class, ['record' => $message->getRouteKey()])
        ->set('data.images', ['a' => $first, 'c' => $third])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($message->fresh()?->images)->toBe([$first, $third]);
    Storage::disk('s3')->assertMissing($removed);
    Storage::disk('s3')->assertExists($first);
    Storage::disk('s3')->assertExists($third);
});
