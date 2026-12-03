<?php

namespace App\Filament\Resources\ImprovementSuggestions\Pages;

use App\Filament\Resources\ImprovementSuggestions\ImprovementSuggestionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListImprovementSuggestions extends ListRecords
{
    protected static string $resource = ImprovementSuggestionResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
