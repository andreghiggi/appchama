<?php

namespace App\Filament\Resources\SosAlerts;

use App\Filament\Resources\SosAlerts\Pages\ListSosAlerts;
use App\Models\SosAlert;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Pedidos de socorro (botao SOS): a equipe ve quem pediu, onde estava e marca como atendido. */
class SosAlertResource extends Resource
{
    protected static ?string $model = SosAlert::class;

    protected static ?string $modelLabel = 'Pedido de SOS';

    protected static ?string $pluralModelLabel = 'Pedidos de SOS';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static ?int $navigationSort = 5;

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
                TextColumn::make('user.name')->label('Quem pediu')->searchable(),
                TextColumn::make('user.phone')->label('Telefone'),
                TextColumn::make('user.emergency_name')->label('Contato de emergência'),
                TextColumn::make('user.emergency_phone')->label('Tel. emergência'),
                TextColumn::make('lat')->label('Local')->formatStateUsing(fn ($state, SosAlert $r) => $r->lat ? "{$r->lat}, {$r->lng}" : '—')
                    ->url(fn (SosAlert $r) => $r->lat ? "https://www.google.com/maps?q={$r->lat},{$r->lng}" : null, true),
                TextColumn::make('resolved_at')->label('Atendido')->dateTime('d/m H:i')->placeholder('PENDENTE')->badge()->color(fn ($state) => $state ? 'success' : 'danger'),
            ])
            ->recordActions([
                Action::make('atender')->label('Marcar como atendido')->visible(fn (SosAlert $r) => ! $r->resolved_at)
                    ->requiresConfirmation()->action(fn (SosAlert $r) => $r->update(['resolved_at' => now()])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListSosAlerts::route('/')];
    }
}
