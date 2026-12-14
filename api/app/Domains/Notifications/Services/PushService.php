<?php

namespace App\Domains\Notifications\Services;

use App\Models\DeviceToken;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Envia notificação push pelo serviço do Expo (que repassa ao FCM/APNs).
 * Falha de envio nunca derruba a corrida: só entra no log.
 */
class PushService
{
    private const ENDPOINT = 'https://exp.host/--/api/v2/push/send';

    /** Arquivo de som dentro dos apps (res/raw no Android, pacote no iPhone). */
    public const SOM_VAIDE = 'vaide_corrida.wav';

    /** Canal do Android que tem o toque alto (a configuração de som de um canal não muda depois de criado). */
    public static function canalNovo(string $canal): string
    {
        return $canal === 'ofertas' ? 'ofertas_v2' : 'default_v2';
    }

    /** @param  array<string, mixed>  $data */
    public function toUser(string $userId, string $title, string $body, array $data = [], string $canal = 'default', ?int $ttlSegundos = null): void
    {
        $aparelhos = DeviceToken::withoutGlobalScopes()->where('user_id', $userId)->get(['token', 'canais']);
        if ($aparelhos->isEmpty()) {
            return;
        }

        $tokens = $aparelhos->pluck('token')->all();
        // App novo (canais >= 2): toque próprio, alto, em canal novo. App antigo continua com o canal e o som de antes,
        // porque canal que o aparelho não conhece cai num canal fraco.
        $messages = $aparelhos->map(fn (DeviceToken $d): array => [
            'to' => $d->token,
            'title' => $title,
            'body' => $body,
            'data' => $data,
            'sound' => ((int) $d->canais) >= 2 ? self::SOM_VAIDE : 'default',
            'priority' => 'high',
            'channelId' => ((int) $d->canais) >= 2 ? self::canalNovo($canal) : $canal,
            ...($ttlSegundos ? ['ttl' => $ttlSegundos] : []),
        ])->all();

        try {
            $response = Http::timeout(5)->acceptJson()->post(self::ENDPOINT, $messages);
            $tickets = (array) $response->json('data', []);
            $this->limparTokensInvalidos($tokens, $tickets);
            // Erros do Expo (credencial do FCM/APNs, mensagem grande etc.) apareciam em branco: agora ficam no log.
            foreach ($tickets as $ticket) {
                if (is_array($ticket) && ($ticket['status'] ?? '') === 'error' && ($ticket['details']['error'] ?? '') !== 'DeviceNotRegistered') {
                    Log::warning('push.recusado', ['user_id' => $userId, 'canal' => $canal, 'erro' => $ticket['message'] ?? '', 'detalhe' => $ticket['details'] ?? null]);
                }
            }
            if (! $response->successful()) {
                Log::warning('push.http', ['user_id' => $userId, 'status' => $response->status(), 'corpo' => mb_substr((string) $response->body(), 0, 300)]);
            }
        } catch (\Throwable $e) {
            Log::warning('push.falhou', ['user_id' => $userId, 'erro' => $e->getMessage()]);
        }
    }

    /**
     * @param  list<string>  $tokens
     * @param  array<int, mixed>  $tickets
     */
    private function limparTokensInvalidos(array $tokens, array $tickets): void
    {
        foreach ($tickets as $i => $ticket) {
            if (is_array($ticket) && ($ticket['status'] ?? '') === 'error'
                && ($ticket['details']['error'] ?? '') === 'DeviceNotRegistered' && isset($tokens[$i])) {
                DeviceToken::withoutGlobalScopes()->where('token', $tokens[$i])->delete();
            }
        }
    }
}
