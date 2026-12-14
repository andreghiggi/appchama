<?php

namespace App\Filament\Resources\Cities\Schemas;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CityForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Cidade')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nome')
                            ->required()
                            ->maxLength(120),
                        TextInput::make('state')
                            ->label('UF')
                            ->required()
                            ->maxLength(2)
                            ->placeholder('SP'),
                        Toggle::make('active')
                            ->label('Ativa')
                            ->default(true),
                        Toggle::make('rides_enabled')
                            ->label('Habilitar corridas')
                            ->helperText('Libera a área de 50 km em torno do endereço de partida para passageiros pedirem corridas.')
                            ->default(false),
                        Toggle::make('destination_only')
                            ->label('Só destino')
                            ->helperText('Ligado: o passageiro que sai de uma cidade atendida pode escolher um destino aqui (ex.: aeroporto), mesmo a mais de 50 km da saída. Ninguém pode pedir corrida saindo desta cidade. O preço segue a tabela da cidade de saída. Deixe "Habilitar corridas" desligado e preencha o endereço/ponto abaixo.')
                            ->default(false),
                        Toggle::make('driver_signup_enabled')
                            ->label('Aceita cadastro de motoristas pelo app')
                            ->helperText('Desligado: o motorista não consegue escolher esta cidade ao se cadastrar no app (passageiros não são afetados).')
                            ->default(true),
                    ])
                    ->columns(2),
                Section::make('Área de operação')
                    ->description('Obrigatório quando "Habilitar corridas" estiver marcado. Passageiros e destinos ficam limitados a 50 km deste ponto.')
                    ->schema([
                        TextInput::make('departure_address')
                            ->label('Endereço de partida')
                            ->required(fn ($get) => (bool) $get('rides_enabled') || (bool) $get('destination_only'))
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('departure_lat')
                            ->label('Latitude')
                            ->required(fn ($get) => (bool) $get('rides_enabled') || (bool) $get('destination_only'))
                            ->numeric()
                            ->minValue(-90)
                            ->maxValue(90)
                            ->step(0.0000001)
                            ->helperText('Entre -90 e 90 (ex.: -29.2356). Se vazio, preenchemos pelo Mapbox.'),
                        TextInput::make('departure_lng')
                            ->label('Longitude')
                            ->required(fn ($get) => (bool) $get('rides_enabled') || (bool) $get('destination_only'))
                            ->numeric()
                            ->minValue(-180)
                            ->maxValue(180)
                            ->step(0.0000001)
                            ->helperText('Brasil: use valor negativo (ex.: RS ≈ -51.87, SP ≈ -46.63). Corrigimos automaticamente se estiver muito longe do centro da cidade.'),
                    ])
                    ->columns(2),
                Section::make('Tabela de preços')
                    ->description('Arrancada/bandeirada (valor fixo inicial), valor por km, por minuto, tarifa mínima e faixas de km. Exemplo Vai de 55: arrancada R$ 15,00 (já inclui os 3 primeiros km, então valor por km 0,00), faixas: a partir do km 3 → R$ 1,20; a partir do km 6 → R$ 2,20; a partir do km 10 → R$ 3,00.')
                    ->schema([
                        TextInput::make('base_fare')
                            ->label('Bandeirada (R$)')
                            ->required()
                            ->numeric()
                            ->minValue(0)
                            ->step(0.01)
                            ->prefix('R$'),
                        TextInput::make('price_per_km')
                            ->label('Valor por km (R$)')
                            ->required()
                            ->numeric()
                            ->minValue(0)
                            ->step(0.01)
                            ->prefix('R$'),
                        TextInput::make('price_per_min')
                            ->label('Valor por minuto (R$)')
                            ->required()
                            ->numeric()
                            ->minValue(0)
                            ->step(0.01)
                            ->prefix('R$'),
                        TextInput::make('min_fare')
                            ->label('Tarifa mínima (R$)')
                            ->required()
                            ->numeric()
                            ->minValue(0)
                            ->step(0.01)
                            ->prefix('R$'),
                        TextInput::make('stop_fee')
                            ->label('Valor de cada parada no caminho (R$)')
                            ->helperText('Somado ao valor da corrida por cada parada que o passageiro incluir. O passageiro vê esse adicional antes de confirmar.')
                            ->required()
                            ->numeric()
                            ->minValue(0)
                            ->step(0.01)
                            ->default(3.00)
                            ->prefix('R$'),
                        Toggle::make('wait_rule_enabled')
                            ->label('Cobrar tempo de espera')
                            ->helperText('Depois que o motorista toca em "Cheguei", o passageiro tem a tolerância abaixo; passou disso, cobra por minuto (some ao valor da corrida). Os dois apps mostram o contador.')
                            ->default(false)
                            ->columnSpanFull(),
                        TextInput::make('wait_free_min')->label('Tolerância sem cobrar (minutos)')->numeric()->minValue(0)->maxValue(60)->default(3),
                        TextInput::make('wait_fee_per_min')->label('Valor por minuto de espera (R$)')->numeric()->minValue(0)->step(0.01)->default(0.50)->prefix('R$'),
                        TextInput::make('wait_max_min')->label('Máximo de minutos cobrados')->numeric()->minValue(1)->maxValue(120)->default(20),
                        Select::make('fare_mode')
                            ->label('Como as faixas de km são cobradas')
                            ->options([
                                'progressive' => 'Degrau (taxímetro): cada km pelo valor da faixa em que ele cai',
                                'flat' => 'Parelho: a faixa da distância total vale para todos os km',
                            ])
                            ->default('progressive')
                            ->required()
                            ->helperText('Degrau: 8 km = 15,00 + 3×1,20 + 2×2,20 = R$ 23,00. Parelho: 8 km = 8×2,20 + 15,00 = R$ 32,60 (6 km exatos ainda ficam na faixa de baixo).')
                            ->columnSpanFull(),
                        Repeater::make('km_tiers')
                            ->label('Preço por km menor em viagens longas (opcional)')
                            ->helperText('Cada linha diz: "a partir do km X, cada km passa a custar R$ Y". Vale só para os km que passam do ponto, sem degrau no preço. Exemplo: valor por km R$ 4,00; a partir do km 5 → R$ 3,50; a partir do km 10 → R$ 3,00. Uma viagem de 12 km = 5×4,00 + 5×3,50 + 2×3,00 = R$ 43,50 (mais bandeirada e minutos). Deixe vazio para cobrar o mesmo valor em todos os km.')
                            ->schema([
                                TextInput::make('from_km')->label('A partir do km')->required()->numeric()->minValue(0.1)->step(0.1)->suffix('km'),
                                TextInput::make('price')->label('Valor do km (R$)')->required()->numeric()->minValue(0)->step(0.01)->prefix('R$'),
                            ])
                            ->columns(2)
                            ->addActionLabel('Adicionar faixa')
                            ->defaultItems(0)
                            ->reorderable(false)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),
                Section::make('Quem recebe a chamada')
                    ->description('Evita chamar motorista que está longe do passageiro. Sem ninguém dentro destes limites, a corrida fica procurando até aparecer um motorista ou o passageiro cancelar.')
                    ->schema([
                        TextInput::make('offer_max_km')
                            ->label('Chamar motoristas até quantos km do embarque')
                            ->numeric()->minValue(1)->maxValue(50)->step(0.5)->default(5)->suffix('km')
                            ->helperText('Padrão 5 km. Deixe vazio para não limitar.'),
                        TextInput::make('zone_radius_km')
                            ->label('Área da cidade (raio a partir do ponto de partida)')
                            ->numeric()->minValue(1)->maxValue(100)->step(0.5)->suffix('km')
                            ->helperText('Opcional. Motorista fora deste círculo não recebe chamada, mesmo perto do embarque. Deixe vazio para não usar.'),
                    ])
                    ->columns(2),
                Section::make('Corrida com passageiro no carro')
                    ->description('Permite ao motorista aceitar a próxima corrida enquanto ainda leva um passageiro, depois de concluir parte do trajeto.')
                    ->schema([
                        Toggle::make('chain_rides_enabled')
                            ->label('Permitir nesta cidade')
                            ->default(true),
                        TextInput::make('chain_min_progress_pct')
                            ->label('Trajeto já concluído para liberar')
                            ->numeric()->minValue(1)->maxValue(95)->step(1)->default(20)->suffix('%')
                            ->helperText('Padrão 20%: o motorista só recebe a próxima depois de fazer 20% do caminho até o destino.'),
                        TextInput::make('chain_max_pickup_km')
                            ->label('Embarque da próxima: até quantos km do destino atual')
                            ->numeric()->minValue(0.5)->maxValue(50)->step(0.5)->default(5)->suffix('km')
                            ->helperText('A nova corrida só é oferecida se o embarque ficar perto de onde o motorista vai deixar o passageiro atual.'),
                    ])
                    ->columns(3),
            ]);
    }
}
