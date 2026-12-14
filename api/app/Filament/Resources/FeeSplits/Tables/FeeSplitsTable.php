<?php

namespace App\Filament\Resources\FeeSplits\Tables;

use App\Models\RideFeeSplit;
use Filament\Actions\BulkAction;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

/** Relatorio por periodo: total das corridas, comissao, parte do Wanderley, parte dos socios e o que falta repassar. */
class FeeSplitsTable
{
    public static function configure(Table $table): Table
    {
        $brl = fn ($state) => 'R$ '.number_format((float) $state, 2, ',', '.');

        return $table
            ->columns([
                TextColumn::make('created_at')->label('Data')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('method')->label('Pagamento')->badge()->formatStateUsing(fn (?string $s) => match ($s) {
                    'pix' => 'Pix no app', 'credit_card' => 'Cartão no app', 'direct_driver' => 'Direto ao motorista', default => $s ?? '—',
                }),
                TextColumn::make('gross')->label('Corrida')->formatStateUsing($brl)->summarize(Sum::make()->formatStateUsing($brl)->label('Total')),
                TextColumn::make('fee_total')->label('Comissão')->formatStateUsing($brl)->summarize(Sum::make()->formatStateUsing($brl)->label('Total')),
                TextColumn::make('asaas_fee')->label('Tarifa Asaas')->formatStateUsing($brl)->summarize(Sum::make()->formatStateUsing($brl)->label('Total')),
                TextColumn::make('primary_amount')->label('Wanderley')->formatStateUsing($brl)->summarize(Sum::make()->formatStateUsing($brl)->label('Total')),
                TextColumn::make('partners_amount')->label('Sócios')->formatStateUsing($brl)->summarize(Sum::make()->formatStateUsing($brl)->label('Total')),
                TextColumn::make('primary_status')->label('Repasse')->badge()->formatStateUsing(fn (?string $s) => $s === 'settled' ? 'Repassado' : 'A repassar'),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('primary_status')->label('Repasse')->options(['pending' => 'A repassar', 'settled' => 'Repassado']),
                SelectFilter::make('method')->label('Pagamento')->options(['pix' => 'Pix no app', 'credit_card' => 'Cartão no app', 'direct_driver' => 'Direto ao motorista']),
            ])
            ->toolbarActions([
                BulkAction::make('marcar_repassado')
                    ->label('Marcar como repassado')
                    ->requiresConfirmation()
                    ->action(fn (Collection $records) => $records->each(fn (RideFeeSplit $r) => $r->update(['primary_status' => 'settled', 'settled_at' => now()]))),
            ]);
    }
}
