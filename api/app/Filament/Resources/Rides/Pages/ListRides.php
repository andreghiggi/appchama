<?php

namespace App\Filament\Resources\Rides\Pages;

use App\Domains\Rides\Services\PanelRideService;
use App\Filament\Resources\Rides\RideResource;
use App\Models\City;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListRides extends ListRecords
{
    protected static string $resource = RideResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('nova_corrida')
                ->label('Nova corrida por telefone')
                ->icon('heroicon-o-phone')
                ->modalHeading('Criar corrida para quem ligou ou mandou mensagem')
                ->modalDescription('O sistema procura o motorista como em qualquer corrida. O passageiro novo é cadastrado só com nome e telefone.')
                ->modalSubmitActionLabel('Criar e chamar motorista')
                ->form([
                    Select::make('city_id')->label('Cidade do embarque')->options(fn () => City::query()->where('active', true)->orderBy('name')->pluck('name', 'id'))->required()->searchable(),
                    TextInput::make('phone')->label('Telefone do passageiro (com DDD)')->tel()->required(),
                    TextInput::make('name')->label('Nome e sobrenome (só se for passageiro novo)'),
                    TextInput::make('origin')->label('Endereço de embarque')->required()->helperText('Rua, número e bairro.'),
                    TextInput::make('note')->label('Ponto de referência')->maxLength(120),
                    TextInput::make('destination')->label('Endereço de destino')->required(),
                    Select::make('pay_preference')->label('Como vai pagar')->options([
                        'direct_cash' => 'Dinheiro ao motorista', 'direct_pix' => 'Pix ao motorista', 'direct_card_machine' => 'Maquininha do motorista',
                    ])->default('direct_cash')->required(),
                ])
                ->action(function (array $data): void {
                    try {
                        $ride = app(PanelRideService::class)->criar($data);
                        Notification::make()->title('Corrida criada')->body('Valor R$ '.number_format((float) $ride->estimated_fare, 2, ',', '.').'. Procurando motorista.')->success()->send();
                    } catch (\Throwable $e) {
                        Notification::make()->title('Não foi possível criar a corrida')->body($e->getMessage())->danger()->send();
                    }
                }),
        ];
    }
}
