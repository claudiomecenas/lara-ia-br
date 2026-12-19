<?php

namespace App\Filament\Resources\LegacyConversations\Pages;

use App\Filament\Resources\LegacyConversations\LegacyConversationResource;
use Filament\Resources\Pages\ListRecords;

class ListLegacyConversations extends ListRecords
{
    protected static string $resource = LegacyConversationResource::class;
}
