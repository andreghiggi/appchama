<?php

namespace App\Filament\Resources\RideMessages;

use App\Filament\Resources\RideMessages\Pages\ListRideMessages;
use App\Models\RideMessage;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Historico das conversas de passageiro e motorista durante as corridas (so leitura). */
class RideMessageResource extends Resource
{
    protected static ?string $model = RideMessage::class;

    protected static ?string $modelLabel = 'Mensagem da corrida';

    protected static ?string $pluralModelLabel = 'Conversas das corridas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?int $navigationSort = 6;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Quando')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('ride_id')->label('Corrida')->formatStateUsing(fn ($state) => substr((string) $state, 0, 8))->searchable(),
                TextColumn::make('sender.name')->label('Quem enviou')->searchable(),
                TextColumn::make('sender.role')->label('Papel')->badge()->formatStateUsing(fn ($s) => $s === 'driver' ? 'Motorista' : 'Passageiro'),
                TextColumn::make('body')->label('Mensagem')->wrap()->searchable(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRideMessages::route('/')];
    }
}
