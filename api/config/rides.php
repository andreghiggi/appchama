<?php

return [
    /*
     | Quantos motoristas recebem a MESMA corrida ao mesmo tempo (os mais perto da origem). Quem aceitar primeiro leva;
     | para os outros a oferta some. 1 = um de cada vez (comportamento antigo).
     */
    'simultaneous_offers' => max(1, (int) env('RIDE_SIMULTANEOUS_OFFERS', 3)),

    // Motorista sem sinal (localização ou consulta de ofertas) há mais que isso não recebe corrida: evita "fantasmas" na oferta. 0 desliga.
    'sinal_max_segundos' => (int) env('RIDES_SINAL_MAX_SEGUNDOS', 120),

    /*
     | Corrida encadeada: o motorista com passageiro no carro pode aceitar a PRÓXIMA corrida depois de concluir
     | parte do trajeto atual. A nova corrida só começa quando ele finalizar a que está em andamento.
     */
    'chain' => [
        'enabled' => (bool) env('RIDE_CHAIN_ENABLED', true),
        // fração do trajeto (em linha reta, origem -> destino) que precisa estar concluída: 0.20 = 20%
        'min_progress' => (float) env('RIDE_CHAIN_MIN_PROGRESS', 0.20),
        // o embarque da nova corrida precisa ficar perto do destino da corrida atual (km)
        'max_pickup_km' => (float) env('RIDE_CHAIN_MAX_PICKUP_KM', 5.0),
    ],

    /*
     | Atender o estado todo (embarque e destino em qualquer cidade do RS). A cidade cadastrada mais perto do embarque
     | dá a tabela de preço; Admin > Cidades segue valendo para ajustar uma cidade. false = volta ao limite de 50 km.
     */
    'estado_todo' => (bool) env('RIDES_ESTADO_TODO', true),
    'estado_raio_km' => (float) env('RIDES_ESTADO_RAIO_KM', 700),

    // Telefone de passageiro pode abrir cadastro de motorista (contas separadas). true = volta a bloquear.
    'bloquear_passageiro_virar_motorista' => (bool) env('RIDES_BLOQUEAR_PASSAGEIRO_MOTORISTA', false),
];
