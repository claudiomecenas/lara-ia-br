<?php

namespace App\Filament\Resources\QuickMessages\Schemas;

use App\Actions\Atendimento\SendAgentMedia;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Message;
use App\Models\QuickMessage;
use App\Support\QuickMessageImages;
use Closure;
use Filament\Forms\Components\BaseFileUpload;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class QuickMessageForm
{
    public const int TITLE_MAX = 80;

    /** The limit of the Chat message field: what fits here can always be sent. */
    public const int BODY_MAX = 4000;

    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('title')
                ->label('Título')
                ->helperText('É por ele (e pelo texto) que a equipe encontra a mensagem na busca do Chat.')
                ->required()
                ->maxLength(self::TITLE_MAX)
                ->dehydrateStateUsing(fn (?string $state): string => trim((string) $state))
                ->rule(fn (?QuickMessage $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    $taken = QuickMessage::query()
                        ->whereRaw('lower(title) = ?', [Str::lower(trim((string) $value))])
                        ->when($record, fn ($query) => $query->whereKeyNot($record->id))
                        ->exists();

                    if ($taken) {
                        $fail('Já existe uma mensagem rápida com este título.');
                    }
                }),
            Textarea::make('body')
                ->label('Mensagem')
                ->helperText('O texto vai ao cliente como está aqui, com as quebras de linha. Até 4.000 caracteres; com imagem, até 1.024, como legenda.')
                // Optional when there is an image; the rule and its message live here, the asterisk would mislead.
                ->required(fn (Get $get): bool => blank($get('images')))
                ->markAsRequired(false)
                ->validationMessages(['required' => 'Escreva a mensagem ou anexe uma imagem.'])
                ->rows(6)
                ->maxLength(self::BODY_MAX)
                // Typed text is trimmed before it is sent; the ready text is saved the same way.
                ->dehydrateStateUsing(fn (?string $state): ?string => trim((string) $state) === '' ? null : trim((string) $state))
                ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                    if (filled($get('images')) && mb_strlen(trim((string) $value)) > SendAgentMedia::MAX_CAPTION) {
                        $fail('Com imagem, o texto vai como legenda e pode ter no máximo 1.024 caracteres.');
                    }
                }),
            FileUpload::make('images')
                ->label('Imagens')
                ->helperText('Até 5 imagens (JPG ou PNG). Clique no lápis da imagem para recortar. O texto vai como legenda da primeira imagem.')
                ->multiple()
                ->maxFiles(QuickMessage::MAX_IMAGES)
                ->image()
                ->acceptedFileTypes(['image/jpeg', 'image/png'])
                ->maxSize(10240)
                // Shrunk in the browser before it goes up (the server still reduces to 1024): a phone
                // photo at full size would pass the upload limits of Nginx and PHP.
                ->imageResizeTargetWidth('2048')
                ->imageResizeTargetHeight('2048')
                ->imageResizeMode('contain')
                ->imageResizeUpscale(false)
                ->disk(Message::MEDIA_DISK)
                ->directory(QuickMessage::IMAGE_DIRECTORY)
                ->visibility('private')
                ->reorderable()
                // Existing paths come from the client: only the ones this record already has pass.
                ->preventFilePathTampering()
                ->imageEditor()
                ->imageEditorAspectRatioOptions([null, '1:1', '4:3', '16:9', '9:16'])
                // No image is stored as null, like the messages registered before images existed.
                ->dehydrateStateUsing(fn (?array $state): ?array => blank($state) ? null : array_values($state))
                // Checked per new file, before saving: the user sees it on the field.
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value instanceof UploadedFile && QuickMessageImages::tooLarge((string) file_get_contents($value->getRealPath()))) {
                        $fail(QuickMessageImages::TOO_LARGE);
                    }
                })
                // The original never reaches S3: what is stored is the reduced JPEG.
                ->saveUploadedFileUsing(function (BaseFileUpload $component, TemporaryUploadedFile $file): string {
                    try {
                        return QuickMessageImages::store((string) $file->get());
                    } catch (ConversationActionNotAllowed $e) {
                        throw ValidationException::withMessages([$component->getStatePath() => $e->getMessage()]);
                    }
                })
                // Saved images load in the browser (preview and crop editor) by fetch: same origin
                // through the app route, never the signed S3 address, which the bucket CORS blocks.
                ->getUploadedFileUsing(function (string $file, ?QuickMessage $record): ?array {
                    $index = $record === null ? false : array_search($file, $record->images ?? [], strict: true);

                    if ($record === null || $index === false) {
                        return null;
                    }

                    $disk = Storage::disk(Message::MEDIA_DISK);

                    return [
                        'name' => basename($file),
                        'size' => rescue(fn (): int => $disk->size($file), 0, report: false),
                        'type' => 'image/jpeg',
                        'url' => route('quick-messages.image', [$record, $index]),
                    ];
                }),
            Toggle::make('is_active')
                ->label('Ativa')
                ->helperText('Mensagem inativa continua no cadastro e não aparece no Chat.')
                ->default(true),
        ]);
    }
}
