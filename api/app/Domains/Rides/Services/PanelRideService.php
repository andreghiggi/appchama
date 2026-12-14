<?php

namespace App\Domains\Rides\Services;

use App\Domains\Maps\Services\MapboxService;
use App\Models\City;
use App\Models\Ride;
use App\Models\User;
use Illuminate\Support\Str;

/** Corrida criada pela equipe, pelo painel, para quem liga ou manda mensagem (passageiro sem o app aberto). */
class PanelRideService
{
    public function __construct(private RideService $rides, private MapboxService $mapbox) {}

    /** Acha o passageiro pelo telefone (ignora mascara) ou cria um cadastro simples. */
    public function passageiro(string $tenantId, string $telefone, ?string $nome): User
    {
        $digitos = preg_replace('/\D/', '', $telefone) ?? '';
        abort_if(strlen($digitos) < 10, 422, 'Telefone inválido. Informe DDD e número.');
        $final = substr($digitos, -10);

        $achado = User::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('role', 'passenger')
            ->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone,'(',''),')',''),'-',''),' ',''),'+','') like ?", ['%'.$final])->first();
        if ($achado) {
            return $achado;
        }

        abort_if(blank($nome) || ! preg_match('/\S+\s+\S+/u', (string) $nome), 422, 'Passageiro novo: informe nome e sobrenome.');

        return User::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId, 'name' => trim((string) $nome), 'phone' => $digitos, 'role' => 'passenger', 'status' => 'active',
            'password' => Str::random(40),
        ]);
    }

    /** @return array{latitude: float, longitude: float, label: string} */
    public function localizar(string $texto, City $city): array
    {
        $centroLat = (float) ($city->departure_lat ?? -29.2356);
        $centroLng = (float) ($city->departure_lng ?? -51.8711);
        $r = $this->mapbox->searchWithMeta(trim($texto).', '.$city->name.', RS', $centroLat, $centroLng, 700)['results'][0] ?? null;
        abort_unless($r, 422, "Não achei o endereço \"{$texto}\". Escreva rua, número e bairro.");

        return $r;
    }

    /** @param  array{city_id: string, phone: string, name?: ?string, origin: string, destination: string, pay_preference?: ?string, note?: ?string}  $d */
    public function criar(array $d): Ride
    {
        $city = City::withoutGlobalScopes()->findOrFail($d['city_id']);
        $passageiro = $this->passageiro($city->tenant_id, $d['phone'], $d['name'] ?? null);
        app()->instance('currentTenantId', $city->tenant_id);

        $origem = $this->localizar($d['origin'], $city);
        $destino = $this->localizar($d['destination'], $city);

        $ride = $this->rides->request($passageiro, [
            'city_id' => $city->id,
            'origin_lat' => $origem['latitude'], 'origin_lng' => $origem['longitude'], 'origin_address' => $origem['label'],
            'origin_reference' => $d['note'] ?? null,
            'destination_lat' => $destino['latitude'], 'destination_lng' => $destino['longitude'], 'destination_address' => $destino['label'],
            'pay_preference' => $d['pay_preference'] ?? 'direct_cash',
        ]);

        if ($ride->prepaid) {
            // corrida longa so anda depois de paga pelo app: passageiro sem o app nao consegue pagar
            $this->rides->cancel($ride, $passageiro, 'Corrida longa pedida pelo painel');
            abort(422, 'Esta corrida passa do limite de pagamento antecipado e precisa ser paga pelo aplicativo. Peça para o passageiro pedir pelo app.');
        }

        return $ride;
    }
}
