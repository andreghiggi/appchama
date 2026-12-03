<?php

namespace App\Domains\Auth\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Envio do codigo de acesso por WhatsApp (mais barato que SMS). Fornecedor em WHATSAPP_PROVIDER, sem mexer no codigo:
 *  - log    : desligado (padrao). O codigo sai so por SMS.
 *  - meta   : WhatsApp Cloud API (oficial). Exige WHATSAPP_META_TOKEN, WHATSAPP_META_PHONE_ID e um modelo de mensagem
 *             de AUTENTICACAO aprovado (WHATSAPP_META_TEMPLATE, idioma WHATSAPP_META_LANG).
 *  - twilio : Twilio WhatsApp. Exige TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN, WHATSAPP_TWILIO_FROM (whatsapp:+55...) e o
 *             modelo aprovado WHATSAPP_TWILIO_CONTENT_SID (a variavel {{1}} recebe o codigo).
 * O OtpService tenta o WhatsApp primeiro e cai para o SMS se o WhatsApp falhar.
 */
class WhatsappGateway
{
    public function provider(): string
    {
        return strtolower((string) config('services.whatsapp.provider', 'log'));
    }

    public function ativo(): bool
    {
        return $this->provider() !== 'log';
    }

    /** @throws RuntimeException quando o fornecedor recusa ou nao responde */
    public function enviarCodigo(string $phone, string $code): void
    {
        match ($this->provider()) {
            'log' => null,
            'meta' => $this->meta($phone, $code),
            'twilio' => $this->twilio($phone, $code),
            default => throw new RuntimeException('Fornecedor de WhatsApp desconhecido: '.$this->provider()),
        };
    }

    private function meta(string $phone, string $code): void
    {
        $token = (string) config('services.whatsapp.meta.token');
        $phoneId = (string) config('services.whatsapp.meta.phone_id');
        if ($token === '' || $phoneId === '') {
            throw new RuntimeException('WhatsApp (Meta) sem token ou id do numero.');
        }

        $versao = (string) config('services.whatsapp.meta.api_version', 'v21.0');
        $r = Http::withToken($token)->acceptJson()->asJson()->timeout(10)
            ->post("https://graph.facebook.com/{$versao}/{$phoneId}/messages", [
                'messaging_product' => 'whatsapp',
                'to' => ltrim(SmsGateway::e164($phone), '+'),
                'type' => 'template',
                'template' => [
                    'name' => (string) config('services.whatsapp.meta.template', 'codigo_login'),
                    'language' => ['code' => (string) config('services.whatsapp.meta.lang', 'pt_BR')],
                    // modelo de autenticacao: o codigo vai no corpo e no botao "copiar codigo"
                    'components' => [
                        ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $code]]],
                        ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $code]]],
                    ],
                ],
            ]);

        if (! $r->successful()) {
            // nunca grava token nem telefone inteiro
            throw new RuntimeException('WhatsApp (Meta) recusou o envio ('.$r->status().'): '.($r->json('error.message') ?? 'sem detalhe'));
        }
    }

    private function twilio(string $phone, string $code): void
    {
        $sid = (string) config('services.sms.twilio.account_sid');
        $token = (string) config('services.sms.twilio.auth_token');
        $from = (string) config('services.whatsapp.twilio.from');
        $conteudo = (string) config('services.whatsapp.twilio.content_sid');
        if ($sid === '' || $token === '' || $from === '' || $conteudo === '') {
            throw new RuntimeException('WhatsApp (Twilio) sem configuracao completa (conta, token, remetente e modelo).');
        }

        $r = Http::withBasicAuth($sid, $token)->asForm()->timeout(10)
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                'To' => 'whatsapp:'.SmsGateway::e164($phone),
                'From' => str_starts_with($from, 'whatsapp:') ? $from : 'whatsapp:'.$from,
                'ContentSid' => $conteudo,
                'ContentVariables' => json_encode(['1' => $code]),
            ]);

        if (! $r->successful()) {
            throw new RuntimeException('WhatsApp (Twilio) recusou o envio ('.$r->status().'): '.($r->json('message') ?? 'sem detalhe'));
        }
    }
}
