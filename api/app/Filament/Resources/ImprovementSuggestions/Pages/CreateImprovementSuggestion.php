<?php

namespace App\Filament\Resources\ImprovementSuggestions\Pages;

use App\Filament\Resources\Concerns\RedirectsToResourceIndex;
use App\Filament\Resources\ImprovementSuggestions\ImprovementSuggestionResource;
use Filament\Resources\Pages\CreateRecord;

class CreateImprovementSuggestion extends CreateRecord
{
    use RedirectsToResourceIndex;

    protected static string $resource = ImprovementSuggestionResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (! app()->bound('currentTenantId')) {
            \Filament\Notifications\Notification::make()->danger()
                ->title('Escolha a marca')
                ->body('Selecione uma marca no seletor "Marca:" do topo antes de anotar a sugestão.')
                ->send();
            $this->halt();
        }
        $data['tenant_id'] = app('currentTenantId');

        return $data;
    }
}
