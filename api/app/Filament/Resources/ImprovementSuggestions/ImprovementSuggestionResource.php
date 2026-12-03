<?php

namespace App\Filament\Resources\ImprovementSuggestions;

use App\Filament\Resources\ImprovementSuggestions\Pages\CreateImprovementSuggestion;
use App\Filament\Resources\ImprovementSuggestions\Pages\EditImprovementSuggestion;
use App\Filament\Resources\ImprovementSuggestions\Pages\ListImprovementSuggestions;
use App\Models\ImprovementSuggestion;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ImprovementSuggestionResource extends Resource
{
    protected static ?string $model = ImprovementSuggestion::class;

    protected static ?string $modelLabel = 'Sugestão de melhoria';

    protected static ?string $pluralModelLabel = 'Sugestões de melhoria';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLightBulb;

    protected static ?int $navigationSort = 90;

    /** Bolinha no menu com as sugestões ainda novas. */
    public static function getNavigationBadge(): ?string
    {
        $n = ImprovementSuggestion::query()->where('status', 'new')->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Sugestão (resumo)')->required()->maxLength(160)->columnSpanFull(),
            Textarea::make('description')->label('Detalhes')->rows(6)->columnSpanFull(),
            Select::make('target')->label('Onde')->options(ImprovementSuggestion::TARGETS)->default('all')->required(),
            TextInput::make('requested_by')->label('Quem pediu')->maxLength(120),
            Select::make('priority')->label('Prioridade')->options(ImprovementSuggestion::PRIORITIES)->default('medium')->required(),
            Select::make('status')->label('Situação')->options(ImprovementSuggestion::STATUSES)->default('new')->required(),
            Textarea::make('internal_notes')->label('Anotações internas')->rows(3)->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('title')->label('Sugestão')->searchable()->wrap(),
                TextColumn::make('target')->label('Onde')->badge()
                    ->formatStateUsing(fn (?string $state) => ImprovementSuggestion::TARGETS[$state] ?? $state),
                TextColumn::make('requested_by')->label('Quem pediu')->searchable(),
                TextColumn::make('priority')->label('Prioridade')->badge()
                    ->formatStateUsing(fn (?string $state) => ImprovementSuggestion::PRIORITIES[$state] ?? $state)
                    ->color(fn (?string $state) => match ($state) {
                        'high' => 'danger',
                        'medium' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('status')->label('Situação')->badge()
                    ->formatStateUsing(fn (?string $state) => ImprovementSuggestion::STATUSES[$state] ?? $state)
                    ->color(fn (?string $state) => match ($state) {
                        'new' => 'gray',
                        'analyzing', 'approved' => 'info',
                        'in_progress' => 'primary',
                        'implemented' => 'warning',
                        'delivered' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('created_at')->label('Anotada em')->dateTime('d/m/Y H:i', 'America/Sao_Paulo')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Situação')->options(ImprovementSuggestion::STATUSES),
                SelectFilter::make('target')->label('Onde')->options(ImprovementSuggestion::TARGETS),
                SelectFilter::make('priority')->label('Prioridade')->options(ImprovementSuggestion::PRIORITIES),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListImprovementSuggestions::route('/'),
            'create' => CreateImprovementSuggestion::route('/create'),
            'edit' => EditImprovementSuggestion::route('/{record}/edit'),
        ];
    }
}
