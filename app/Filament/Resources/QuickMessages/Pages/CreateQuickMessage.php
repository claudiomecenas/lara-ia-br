<?php

namespace App\Filament\Resources\QuickMessages\Pages;

use App\Filament\Resources\QuickMessages\QuickMessageResource;
use Filament\Resources\Pages\CreateRecord;

class CreateQuickMessage extends CreateRecord
{
    protected static string $resource = QuickMessageResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by_user_id'] = auth()->id();

        return $data;
    }
}
