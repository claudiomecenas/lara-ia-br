<?php

namespace App\Filament\Resources\AiKnowledge\Pages;

use App\Filament\Resources\AiKnowledge\AiKnowledgeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAiKnowledge extends CreateRecord
{
    protected static string $resource = AiKnowledgeResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by_user_id'] = auth()->id();
        $data['updated_by_user_id'] = auth()->id();

        return $data;
    }
}
