<?php

namespace App\Filament\Resources\Conversations\Pages;

use App\Actions\Atendimento\OpenConversation;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Filament\Resources\Conversations\ConversationResource;
use App\Models\Contact;
use App\Models\Stage;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateConversation extends CreateRecord
{
    protected static string $resource = ConversationResource::class;

    /**
     * Every conversation is born through OpenConversation, which enforces one open conversation per contact.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $contact = Contact::withTrashed()->findOrFail((int) $data['contact_id']);
        $stage = Stage::query()->findOrFail((int) $data['stage_id']);

        try {
            $conversation = app(OpenConversation::class)->handle($contact, $stage, stageChosenByTeam: true);
        } catch (ConversationActionNotAllowed $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            throw new Halt;
        }

        $conversation->forceFill([
            'assigned_user_id' => $data['assigned_user_id'] ?? null,
            'last_message_preview' => $data['last_message_preview'] ?? null,
            'unread_count' => (int) ($data['unread_count'] ?? 0),
        ])->save();

        return $conversation;
    }
}
