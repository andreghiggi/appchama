<?php

namespace App\Filament\Resources\Companies;

use App\Filament\Resources\Companies\Pages\CreateCompany;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Models\Company;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\URL;

/** Conta para empresas: pessoas autorizadas pelo telefone, limite mensal e fatura do mes para cobrar. */
class CompanyResource extends Resource
{
    protected static ?string $model = Company::class;

    protected static ?string $modelLabel = 'Empresa';

    protected static ?string $pluralModelLabel = 'Empresas (fatura mensal)';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?int $navigationSort = 31;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nome da empresa')->required()->maxLength(120),
            TextInput::make('document')->label('CNPJ')->maxLength(20),
            TextInput::make('monthly_limit')->label('Limite por mês (R$)')->numeric()->helperText('Vazio = sem limite. Passou disso, o funcionário precisa pagar pelo app.'),
            TagsInput::make('members_phones')->label('Telefones autorizados')->helperText('Digite o telefone com DDD e aperte Enter. Quem tiver esse telefone vê "Pagar pela empresa" no app.')->columnSpanFull(),
            Toggle::make('active')->label('Ativa')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Empresa')->searchable()->weight('bold'),
            TextColumn::make('members')->label('Pessoas')->state(fn (Company $c) => count((array) $c->members_phones)),
            TextColumn::make('limite')->label('Limite/mês')->state(fn (Company $c) => $c->monthly_limit !== null ? 'R$ '.number_format((float) $c->monthly_limit, 2, ',', '.') : 'sem limite'),
            TextColumn::make('mes')->label('Consumo do mês')->state(fn (Company $c) => 'R$ '.number_format($c->consumoDoMes(), 2, ',', '.')),
            IconColumn::make('active')->label('Ativa')->boolean(),
        ])->recordActions([
            EditAction::make(),
            Action::make('fatura')->label('Fatura do mês')->icon('heroicon-o-document-text')
                ->url(fn (Company $c) => URL::temporarySignedRoute('fatura', now()->addDay(), ['company' => $c->id, 'mes' => now()->timezone('America/Sao_Paulo')->format('Y-m')]), true),
            Action::make('fatura_anterior')->label('Mês passado')->icon('heroicon-o-document-text')
                ->url(fn (Company $c) => URL::temporarySignedRoute('fatura', now()->addDay(), ['company' => $c->id, 'mes' => now()->timezone('America/Sao_Paulo')->subMonthNoOverflow()->format('Y-m')]), true),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListCompanies::route('/'), 'create' => CreateCompany::route('/create'), 'edit' => EditCompany::route('/{record}/edit')];
    }
}
