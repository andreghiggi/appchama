<?php

namespace App\Http\Controllers\Api;

use App\Domains\Notifications\Services\PushService;
use App\Http\Controllers\Controller;
use App\Models\PassengerDriverPref;
use App\Models\Ride;
use App\Models\RideMessage;
use App\Models\SosAlert;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** Chat da corrida, compartilhar viagem por link, botao SOS e link do recibo. */
class RideSocialController extends Controller
{
    private const ATIVAS = ['accepted', 'driver_arrived', 'in_progress', 'awaiting_payment'];

    public function __construct(private PushService $push) {}

    public function messages(Request $request, Ride $ride): JsonResponse
    {
        $this->exigirParticipante($ride, $request->user());

        $q = RideMessage::query()->where('ride_id', $ride->id)->orderBy('created_at');
        if ($request->filled('after')) {
            $q->where('created_at', '>', $request->date('after'));
        }
        $lista = $q->limit(200)->get();

        // o que o outro lado escreveu passa a contar como lido
        RideMessage::query()->where('ride_id', $ride->id)->where('sender_id', '!=', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['data' => $lista->map(fn (RideMessage $m) => $this->formatar($m, $request->user()))->values()]);
    }

    public function sendMessage(Request $request, Ride $ride): JsonResponse
    {
        $user = $request->user();
        $this->exigirParticipante($ride, $user);
        $d = $request->validate(['body' => ['required', 'string', 'max:500']]);
        $texto = trim($d['body']);
        abort_if($texto === '', 422, 'Escreva a mensagem.');

        $aberta = in_array($ride->status, self::ATIVAS, true)
            || ($ride->status === 'completed' && $ride->completed_at && $ride->completed_at->gt(now()->subHour()));
        abort_unless($aberta, 422, 'O chat só funciona durante a corrida.');

        $m = RideMessage::query()->create(['tenant_id' => $ride->tenant_id, 'ride_id' => $ride->id, 'sender_id' => $user->id, 'body' => $texto]);

        $outroId = $user->id === $ride->passenger_id ? $ride->driver_id : $ride->passenger_id;
        if ($outroId) {
            $this->push->toUser($outroId, 'Mensagem de '.explode(' ', trim((string) $user->name))[0], Str::limit($texto, 120), ['type' => 'chat', 'ride_id' => $ride->id]);
        }

        return response()->json($this->formatar($m, $user), 201);
    }

    /** Gera (ou devolve) o link de acompanhamento ao vivo da viagem. */
    public function share(Request $request, Ride $ride): JsonResponse
    {
        $this->exigirParticipante($ride, $request->user());
        abort_unless(in_array($ride->status, [...self::ATIVAS, 'searching', 'requested'], true) || $ride->completed_at?->gt(now()->subHours(6)), 422, 'Esta corrida já terminou.');

        if (! $ride->share_token) {
            $ride->forceFill(['share_token' => Str::random(32)])->save();
        }

        return response()->json(['url' => url('/t/'.$ride->share_token)]);
    }

    public function sos(Request $request, Ride $ride): JsonResponse
    {
        $user = $request->user();
        $this->exigirParticipante($ride, $user);
        $d = $request->validate(['lat' => ['nullable', 'numeric'], 'lng' => ['nullable', 'numeric'], 'note' => ['nullable', 'string', 'max:200']]);

        $alerta = SosAlert::query()->create([
            'tenant_id' => $ride->tenant_id, 'ride_id' => $ride->id, 'user_id' => $user->id,
            'lat' => $d['lat'] ?? null, 'lng' => $d['lng'] ?? null, 'note' => $d['note'] ?? null,
        ]);

        if (! $ride->share_token) {
            $ride->forceFill(['share_token' => Str::random(32)])->save();
        }

        return response()->json([
            'id' => $alerta->id,
            'url' => url('/t/'.$ride->share_token),
            'emergency_name' => $user->emergency_name,
            'emergency_phone' => $user->emergency_phone,
        ], 201);
    }

    /** Link temporario (assinado) do recibo da corrida, para abrir, imprimir ou salvar em PDF. */
    public function receiptLink(Request $request, Ride $ride): JsonResponse
    {
        $this->exigirParticipante($ride, $request->user());
        abort_unless($ride->status === 'completed', 422, 'O recibo só existe depois que a corrida termina.');

        return response()->json(['url' => URL::temporarySignedRoute('recibo', now()->addDays(7), ['ride' => $ride->id])]);
    }

    /** Favoritar, bloquear ou limpar o motorista desta corrida (so o passageiro). */
    public function setPref(Request $request, Ride $ride): JsonResponse
    {
        $user = $request->user();
        abort_unless($ride->passenger_id === $user->id && $ride->driver_id, 404);
        $d = $request->validate(['kind' => ['required', 'in:favorite,blocked,none']]);

        $q = PassengerDriverPref::query()->where('passenger_id', $user->id)->where('driver_id', $ride->driver_id);
        if ($d['kind'] === 'none') {
            $q->delete();
        } else {
            PassengerDriverPref::query()->updateOrCreate(
                ['passenger_id' => $user->id, 'driver_id' => $ride->driver_id],
                ['tenant_id' => $ride->tenant_id, 'kind' => $d['kind']],
            );
        }

        return response()->json(['kind' => $d['kind']]);
    }

    /** Bloquear a outra pessoa desta corrida: os dois deixam de ser pareados em corridas novas. */
    public function block(Request $request, Ride $ride): JsonResponse
    {
        $user = $request->user();
        $this->exigirParticipante($ride, $user);
        abort_unless($ride->driver_id, 422, 'Esta corrida ainda não tem motorista.');

        if ($ride->passenger_id === $user->id) {
            PassengerDriverPref::query()->updateOrCreate(
                ['passenger_id' => $user->id, 'driver_id' => $ride->driver_id],
                ['tenant_id' => $ride->tenant_id, 'kind' => 'blocked'],
            );
        } else {
            DB::table('driver_passenger_blocks')->updateOrInsert(
                ['driver_id' => $user->id, 'passenger_id' => $ride->passenger_id],
                ['tenant_id' => $ride->tenant_id, 'created_at' => now(), 'updated_at' => now()],
            );
        }

        return response()->json(['blocked' => true]);
    }

    public function prefs(Request $request): JsonResponse
    {
        $lista = PassengerDriverPref::query()->where('passenger_id', $request->user()->id)->get(['driver_id', 'kind']);
        $nomes = User::withoutGlobalScopes()->whereIn('id', $lista->pluck('driver_id'))->pluck('name', 'id');

        return response()->json(['data' => $lista->map(fn ($p) => ['driver_id' => $p->driver_id, 'kind' => $p->kind, 'name' => $nomes[$p->driver_id] ?? 'Motorista'])->values()]);
    }

    private function exigirParticipante(Ride $ride, User $user): void
    {
        abort_unless($ride->passenger_id === $user->id || $ride->driver_id === $user->id, 404);
    }

    /** @return array<string, mixed> */
    private function formatar(RideMessage $m, User $eu): array
    {
        return [
            'id' => $m->id,
            'body' => $m->body,
            'mine' => $m->sender_id === $eu->id,
            'created_at' => optional($m->created_at)->toIso8601String(),
        ];
    }
}
