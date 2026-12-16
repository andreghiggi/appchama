<?php

namespace App\Domains\Auth\Services;

use App\Models\DeviceToken;
use App\Models\Driver;
use App\Models\DriverWallet;
use App\Models\DriverWithdrawal;
use App\Models\OtpCode;
use App\Models\Ride;
use App\Models\SavedAddress;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Exclusão de conta pedida pelo próprio usuário (exigência das lojas e da LGPD): apaga os dados pessoais
 * e o acesso. Corridas e lançamentos financeiros ficam guardados sem identificação, por obrigação legal.
 */
class AccountDeletionService
{
    private const CORRIDA_ABERTA = ['scheduled', 'requested', 'searching', 'accepted', 'driver_arrived', 'in_progress', 'awaiting_payment'];

    public function excluir(User $user): void
    {
        abort_unless(in_array($user->role, ['passenger', 'driver'], true), 403, 'Esta conta é administrativa e não pode ser excluída pelo aplicativo.');

        $coluna = $user->role === 'driver' ? 'driver_id' : 'passenger_id';
        abort_if(
            Ride::query()->where($coluna, $user->id)->whereIn('status', self::CORRIDA_ABERTA)->exists(),
            422,
            'Você tem uma corrida agendada, em andamento ou aguardando pagamento. Termine ou cancele antes de excluir a conta.',
        );

        if ($user->role === 'driver') {
            $carteira = DriverWallet::query()->where('driver_id', $user->id)->first();
            $saldo = $carteira ? abs((float) $carteira->balance_available) + abs((float) $carteira->prepaid_balance) : 0.0;
            abort_if($saldo >= 0.01, 422, 'Sua carteira ainda tem saldo ou valor a acertar. Faça o saque ou fale com o suporte antes de excluir a conta.');
            abort_if(
                DriverWithdrawal::query()->where('driver_id', $user->id)->whereIn('status', ['pending', 'processing'])->exists(),
                422,
                'Existe um saque em processamento. Aguarde a conclusão para excluir a conta.',
            );
        }

        $arquivos = [];
        DB::transaction(function () use ($user, &$arquivos): void {
            if ($user->phone) {
                OtpCode::query()->where('tenant_id', $user->tenant_id)->where('phone', $user->phone)->delete();
            }
            DeviceToken::query()->where('user_id', $user->id)->delete();
            SavedAddress::query()->where('user_id', $user->id)->delete();

            $driver = Driver::query()->where('user_id', $user->id)->first();
            if ($driver) {
                if ($driver->cnh_document_path) {
                    $arquivos[] = $driver->cnh_document_path;
                }
                $driver->forceFill([
                    'online' => false,
                    'cnh_number' => '',
                    'cnh_document_path' => null,
                    'payout_pix_key' => null,
                    'payout_pix_key_type' => null,
                    'departure_address' => null,
                    'departure_lat' => null,
                    'departure_lng' => null,
                    'current_lat' => null,
                    'current_lng' => null,
                    'last_location_at' => null,
                    'background_check_status' => 'rejected',
                    'subscription_status' => 'suspended',
                ])->save();
                Vehicle::query()->where('driver_id', $user->id)->update(['plate' => 'EXCLUIDO', 'photo_url' => null]);
            }

            $user->tokens()->delete();
            $user->forceFill([
                'name' => 'Conta excluída',
                'phone' => null,
                'email' => null,
                'cpf' => null,
                'password' => null,
                'avatar_url' => null,
                'home_address' => null,
                'home_address_number' => null,
                'home_postal_code' => null,
                'home_city' => null,
                'home_state' => null,
                'home_lat' => null,
                'home_lng' => null,
                'asaas_customer_id' => null,
                'emergency_name' => null,
                'emergency_phone' => null,
                'remember_token' => null,
                'status' => 'blocked',
            ])->save();
        });

        foreach ($arquivos as $caminho) {
            Storage::disk('local')->delete($caminho);
        }
    }
}
