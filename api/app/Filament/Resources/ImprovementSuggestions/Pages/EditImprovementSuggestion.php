<?php

namespace App\Filament\Resources\ImprovementSuggestions\Pages;

use App\Filament\Resources\Concerns\RedirectsToResourceIndex;
use App\Filament\Resources\ImprovementSuggestions\ImprovementSuggestionResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditImprovementSuggestion extends EditRecord
{
    use RedirectsToResourceIndex;

    protected static string $resource = ImprovementSuggestionResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
