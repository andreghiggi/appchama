<?php

namespace App\Filament\Resources\FeeSplits;

use App\Filament\Resources\FeeSplits\Pages\ListFeeSplits;
use App\Filament\Resources\FeeSplits\Tables\FeeSplitsTable;
use App\Models\RideFeeSplit;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class FeeSplitResource extends Resource
{
    protected static ?string $model = RideFeeSplit::class;

    protected static ?string $modelLabel = 'Divisão da comissão';

    protected static ?string $pluralModelLabel = 'Divisão da comissão';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|\UnitEnum|null $navigationGroup = 'Financeiro';

    protected static ?int $navigationSort = 25;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return FeeSplitsTable::configure($table);
    }

    public static function getPages(): array
    {
        return ['index' => ListFeeSplits::route('/')];
    }
}
