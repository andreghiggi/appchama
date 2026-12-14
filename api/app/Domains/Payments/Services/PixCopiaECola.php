<?php

namespace App\Domains\Payments\Services;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/** Pix "copia e cola" estatico (BR Code) com valor fixo, para o passageiro pagar direto na chave do motorista. */
class PixCopiaECola
{
    public static function payload(string $chave, float $valor, string $nome, string $cidade, string $txid = '***'): string
    {
        $campo = fn (string $id, string $v): string => $id.str_pad((string) strlen($v), 2, '0', STR_PAD_LEFT).$v;
        $ascii = fn (string $s, int $max): string => mb_substr(strtoupper(preg_replace('/[^A-Za-z0-9 ]/', '', \Illuminate\Support\Str::ascii($s)) ?: 'NA'), 0, $max);

        $conta = $campo('00', 'br.gov.bcb.pix').$campo('01', $chave);
        $corpo = $campo('00', '01').$campo('01', '12')
            .$campo('26', $conta)
            .$campo('52', '0000').$campo('53', '986')
            .$campo('54', number_format($valor, 2, '.', ''))
            .$campo('58', 'BR')
            .$campo('59', $ascii($nome, 25))
            .$campo('60', $ascii($cidade, 15))
            .$campo('62', $campo('05', preg_replace('/[^A-Za-z0-9]/', '', $txid) ?: '***'))
            .'6304';

        return $corpo.self::crc16($corpo);
    }

    public static function crc16(string $s): string
    {
        $crc = 0xFFFF;
        foreach (str_split($s) as $ch) {
            $crc ^= ord($ch) << 8;
            for ($i = 0; $i < 8; $i++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    /** Matriz do QR (linhas de 0/1) para o app desenhar sem biblioteca. @return list<list<int>> */
    public static function matriz(string $payload): array
    {
        $qr = new QRCode(new QROptions(['eccLevel' => \chillerlan\QRCode\Common\EccLevel::M, 'addQuietzone' => false]));
        $qr->addByteSegment($payload);

        return array_map(fn (array $linha) => array_map(fn ($b) => $b ? 1 : 0, $linha), $qr->getQRMatrix()->getMatrix(true));
    }
}
