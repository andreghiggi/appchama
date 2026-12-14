<?php

namespace App\Filament\Resources\Coupons;

use App\Filament\Resources\Coupons\Pages\CreateCoupon;
use App\Filament\Resources\Coupons\Pages\EditCoupon;
use App\Filament\Resources\Coupons\Pages\ListCoupons;
use App\Models\City;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Cupons de desconto: validade, limite de uso, cidade. O painel mostra quanto cada cupom ja custou. */
class CouponResource extends Resource
{
    protected static ?string $model = Coupon::class;

    protected static ?string $modelLabel = 'Cupom';

    protected static ?string $pluralModelLabel = 'Cupons';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static ?int $navigationSort = 30;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')->label('Código')->required()->maxLength(30)->helperText('Sem espaço. Ex.: BEMVINDO10')
                ->dehydrateStateUsing(fn (?string $s) => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $s) ?? '')),
            TextInput::make('description')->label('Descrição')->maxLength(120),
            Select::make('kind')->label('Tipo')->options(['percent' => 'Porcentagem', 'fixed' => 'Valor fixo (R$)'])->required()->default('fixed'),
            TextInput::make('value')->label('Valor (% ou R$)')->numeric()->required()->minValue(0.01),
            TextInput::make('max_discount')->label('Desconto máximo (R$)')->numeric()->helperText('Só para porcentagem. O sistema ainda limita o desconto para nunca tirar do motorista.'),
            TextInput::make('max_uses')->label('Limite total de usos')->numeric()->helperText('Vazio = sem limite'),
            TextInput::make('per_user_limit')->label('Usos por passageiro')->numeric()->default(1)->required(),
            Select::make('city_id')->label('Só nesta cidade')->options(fn () => City::query()->orderBy('name')->pluck('name', 'id'))->placeholder('Todas'),
            Toggle::make('first_ride_only')->label('Só na primeira corrida'),
            DateTimePicker::make('starts_at')->label('Começa em'),
            DateTimePicker::make('expires_at')->label('Vence em'),
            Toggle::make('active')->label('Ativo')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')->columns([
            TextColumn::make('code')->label('Código')->searchable()->weight('bold'),
            TextColumn::make('description')->label('Descrição')->limit(30),
            TextColumn::make('kind')->label('Desconto')->formatStateUsing(fn ($state, Coupon $r) => $state === 'percent' ? number_format((float) $r->value, 0).'%' : 'R$ '.number_format((float) $r->value, 2, ',', '.')),
            TextColumn::make('usos')->label('Usos')->state(fn (Coupon $r) => CouponRedemption::query()->where('coupon_id', $r->id)->where('status', 'used')->count().($r->max_uses ? ' / '.$r->max_uses : '')),
            TextColumn::make('custo')->label('Quanto já custou')->state(fn (Coupon $r) => 'R$ '.number_format((float) CouponRedemption::query()->where('coupon_id', $r->id)->where('status', 'used')->sum('amount'), 2, ',', '.')),
            TextColumn::make('expires_at')->label('Vence')->dateTime('d/m/Y')->placeholder('—'),
            IconColumn::make('active')->label('Ativo')->boolean(),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListCoupons::route('/'), 'create' => CreateCoupon::route('/create'), 'edit' => EditCoupon::route('/{record}/edit')];
    }
}
