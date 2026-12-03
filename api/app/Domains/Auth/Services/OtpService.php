<?php

namespace App\Domains\Auth\Services;

use App\Domains\Drivers\Services\DriverProvisioningService;
use App\Models\OtpCode;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Cpf;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class OtpService
{
    public function send(string $phone, string $tenantSlug): void
    {
        $tenant = Tenant::query()->where('slug', $tenantSlug)->firstOrFail();

        // Novo pedido com um codigo ainda valido repete o MESMO codigo: se dois SMS chegarem juntos, qualquer um serve.
        // O prazo nao e renovado; perto de vencer (menos de 2 minutos) sai um codigo novo.
        $anterior = OtpCode::query()
            ->where('tenant_id', $tenant->id)
            ->where('phone', $phone)
            ->where('used', false)
            ->where('expires_at', '>', now()->addMinutes(2))
            ->latest()
            ->first();

        OtpCode::query()
            ->where('tenant_id', $tenant->id)
            ->where('phone', $phone)
            ->delete();

        $fixo = $this->testCodeFor($phone);
        $code = $fixo ?? $anterior?->code ?? str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $novo = OtpCode::query()->create([
            'tenant_id' => $tenant->id,
            'phone' => $phone,
            'code' => $code,
            'expires_at' => $fixo === null && $anterior ? $anterior->expires_at : now()->addMinutes(10),
        ]);

        $sms = app(SmsGateway::class);
        $whatsapp = app(WhatsappGateway::class);

        // Conta de teste (codigo fixo) nunca gasta SMS/WhatsApp; os demais saem pelo fornecedor configurado.
        if ($fixo === null && ($whatsapp->ativo() || $sms->realmenteEnvia())) {
            // 1) WhatsApp primeiro (custa menos); 2) se falhar ou nao estiver ligado, SMS.
            if ($whatsapp->ativo()) {
                try {
                    $whatsapp->enviarCodigo($phone, $code);

                    return;
                } catch (\Throwable $e) {
                    Log::warning('whatsapp.falha_envio', ['telefone' => '****'.substr(preg_replace('/\D/', '', $phone), -4), 'erro' => $e->getMessage()]);
                    if (! $sms->realmenteEnvia()) {
                        if (! $anterior) {
                            $novo->delete();
                        }
                        abort(503, 'Não foi possível enviar o código agora. Tente de novo em instantes.');
                    }
                }
            }

            try {
                $sms->send($phone, ($tenant->name ?: 'Vai de 55').": seu codigo e {$code}. Nao compartilhe com ninguem.");
            } catch (\Throwable $e) {
                // sem o SMS o codigo novo nao serve para nada: apaga (um codigo que ja tinha sido enviado continua valendo)
                if (! $anterior) {
                    $novo->delete();
                }
                Log::error('sms.falha_envio', ['telefone' => '****'.substr(preg_replace('/\D/', '', $phone), -4), 'erro' => $e->getMessage()]);
                abort(503, 'Não foi possível enviar o SMS agora. Tente de novo em instantes.');
            }

            return;
        }

        if ($fixo === null) {
            // O codigo so vai para o log em desenvolvimento; em producao o log nao guarda codigos.
            Log::info(config('services.sms.expose_debug_code')
                ? "OTP for {$phone}: {$code}"
                : 'OTP gerado para ****'.substr(preg_replace('/\D/', '', $phone), -4));
        }
    }

    /** Codigo fixo se o telefone esta na lista de contas de teste (OTP_TEST_ACCOUNTS); senao null. */
    public function testCodeFor(string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', $phone);
        if ($digits === '') {
            return null;
        }
        foreach (explode(',', (string) config('services.otp.test_accounts', '')) as $par) {
            [$tel, $cod] = array_pad(explode(':', trim($par), 2), 2, '');
            $tel = preg_replace('/\D/', '', $tel);
            $cod = trim($cod);
            if ($tel !== '' && preg_match('/^\d{6}$/', $cod)
                && ($digits === $tel || $digits === '55'.$tel || '55'.$digits === $tel)) {
                return $cod;
            }
        }

        return null;
    }

    /** So usado quando OTP_EXPOSE_DEBUG_CODE=true (desenvolvimento). */
    public function peekLatestCode(string $phone, string $tenantSlug): ?string
    {
        $tenant = Tenant::query()->where('slug', $tenantSlug)->first();
        if (! $tenant) {
            return null;
        }

        return OtpCode::query()
            ->where('tenant_id', $tenant->id)
            ->where('phone', $phone)
            ->latest()
            ->value('code');
    }

    /** O mesmo telefone pode ter uma conta de passageiro e outra de motorista: a consulta e sempre por perfil. */
    public function phoneExists(string $phone, string $tenantSlug, string $role = 'passenger'): bool
    {
        $tenant = Tenant::query()->where('slug', $tenantSlug)->firstOrFail();

        return User::query()
            ->where('tenant_id', $tenant->id)
            ->where('phone', $phone)
            ->where('role', $role)
            ->exists();
    }

    public function verify(string $phone, string $code, string $tenantSlug, ?array $registerData = null, string $role = 'passenger'): User
    {
        $role = $registerData['role'] ?? $role;

        $tenant = Tenant::query()->where('slug', $tenantSlug)->firstOrFail();

        $otp = OtpCode::query()
            ->where('tenant_id', $tenant->id)
            ->where('phone', $phone)
            ->latest()
            ->firstOrFail();

        if (! $otp->isValid($code)) {
            abort(422, 'Código OTP inválido ou expirado.');
        }

        $otp->update(['used' => true]);

        $user = User::query()
            ->where('tenant_id', $tenant->id)
            ->where('phone', $phone)
            ->where('role', $role)
            ->first();

        if (! $user && $registerData) {
            abort_if($role === 'driver' && User::telefoneDePassageiro($tenant->id, $phone), 422, User::AVISO_TELEFONE_DE_PASSAGEIRO);


            $user = User::query()->create([
                'tenant_id' => $tenant->id,
                'name' => $registerData['name'],
                'phone' => $phone,
                'email' => $registerData['email'] ?? null,
                'cpf' => $registerData['cpf'] ?? null,
                'role' => $role,
                'status' => $role === 'driver' ? 'pending' : 'active',
                'home_address' => $registerData['home_address'] ?? null,
                'home_address_number' => $registerData['home_address_number'] ?? null,
                'home_postal_code' => $registerData['home_postal_code'] ?? null,
                'home_city' => $registerData['home_city'] ?? null,
                'home_state' => $registerData['home_state'] ?? null,
                'home_lat' => $registerData['home_lat'] ?? null,
                'home_lng' => $registerData['home_lng'] ?? null,
            ]);

            if ($role === 'driver') {
                app(DriverProvisioningService::class)->provisionForUser($user);
            }
        }

        if ($user && $registerData && $role === 'passenger') {
            $updates = [];

            if (filled($registerData['name'] ?? null)) {
                $updates['name'] = $registerData['name'];
            }
            if (filled($registerData['home_address'] ?? null)) {
                $updates['home_address'] = $registerData['home_address'];
                $updates['home_lat'] = $registerData['home_lat'] ?? null;
                $updates['home_lng'] = $registerData['home_lng'] ?? null;
            }
            foreach (['email', 'cpf', 'home_address_number', 'home_postal_code', 'home_city', 'home_state'] as $field) {
                if (filled($registerData[$field] ?? null)) {
                    $updates[$field] = $field === 'home_state'
                        ? strtoupper($registerData[$field])
                        : $registerData[$field];
                }
            }

            if ($updates !== []) {
                $user->update($updates);
            }
        }

        if (! $user) {
            abort(404, 'Usuário não encontrado. Complete o cadastro.');
        }

        return $user;
    }
}
