<?php

namespace App\Filament\Resources\Contacts\Pages;

use App\Actions\Contacts\ContactActionNotAllowed;
use App\Actions\Contacts\UpdateContactProfile;
use App\Filament\Resources\Contacts\ContactProfileData;
use App\Filament\Resources\Contacts\ContactResource;
use App\Models\Contact;
use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class CreateContact extends CreateRecord
{
    protected static string $resource = ContactResource::class;

    /**
     * The contact is created with name, phone and email; the profile fields then go through their Action.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $user = auth()->user();

        try {
            return DB::transaction(function () use ($data, $user): Model {
                $record = parent::handleRecordCreation(Arr::only($data, ['name', 'phone', 'email']));

                if ($record instanceof Contact && $user instanceof User) {
                    app(UpdateContactProfile::class)->handle($record, $user, ContactProfileData::from($data));
                }

                return $record->refresh();
            });
        } catch (ContactActionNotAllowed $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
            throw new Halt;
        }
    }
}
