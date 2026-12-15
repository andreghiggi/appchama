export type User = {
  id: string;
  name: string;
  phone: string;
  email?: string | null;
  cpf?: string | null;
  role: 'passenger' | 'driver' | 'admin' | 'support';
  status: string;
  home_address?: string | null;
  home_address_number?: string | null;
  home_postal_code?: string | null;
  home_city?: string | null;
  home_state?: string | null;
  emergency_name?: string | null;
  emergency_phone?: string | null;
  home_lat?: ApiNumber | null;
  home_lng?: ApiNumber | null;
  driver?: DriverProfile;
};

export type DriverProfile = {
  user_id: string;
  city_id: string;
  online: boolean;
  registration_code?: string;
  registration_source?: 'admin' | 'app';
  registration_code_confirmed_at?: string | null;
  registration_validated_at?: string | null;
  background_check_status?: string;
  subscription_status: string;
  rating_avg: number;
  vehicles?: Vehicle[];
};

export type Vehicle = {
  id: string;
  plate: string;
  model: string;
  color: string;
};

/** Colunas decimais chegam como string no JSON da API. */
export type ApiNumber = number | string;

export type RideStop = {
  order: number;
  lat: ApiNumber;
  lng: ApiNumber;
  address?: string | null;
  arrived_at?: string | null;
  left_at?: string | null;
};

export type Ride = {
  /** Paradas no caminho, em ordem; cada uma soma o adicional da cidade ao valor. */
  stops?: RideStop[] | null;
  stops_count?: number;
  stops_fee?: ApiNumber;
  /** Corrida encadeada: só começa depois que esta outra (em andamento) terminar. */
  follows_ride_id?: string | null;
  canceled_reason?: string | null;
  requested_at?: string | null;
  completed_at?: string | null;
  id: string;
  status: string;
  origin_lat: ApiNumber;
  origin_lng: ApiNumber;
  origin_address?: string;
  origin_reference?: string | null;
  needs?: string[] | null;
  rider_name?: string | null;
  rider_phone?: string | null;
  destination_lat?: ApiNumber;
  destination_lng?: ApiNumber;
  destination_address?: string;
  estimated_fare?: ApiNumber;
  final_fare?: ApiNumber;
  driver_net_amount?: ApiNumber;
  distance_km?: ApiNumber;
  scheduled_for?: string | null;
  prepaid?: boolean;
  arrived_at?: string | null;
  company_id?: string | null;
  discount_amount?: ApiNumber | null;
  en_route_at?: string | null;
  payment_status?: 'pending' | 'paid' | 'failed' | 'refunded';
  payment_method?: 'pix' | 'credit_card' | 'direct_driver' | null;
  pay_preference?: 'app' | 'direct_pix' | 'direct_cash' | 'direct_card_machine' | 'company' | null;
  direct_method?: DirectMethod | null;
  cash_change_for?: ApiNumber | null;
  commission_amount?: number | null;
  commission_pct?: number | null;
  paid_at?: string | null;
  passenger?: User;
  driver?: {
    user_id: string;
    user?: User;
    vehicles?: Vehicle[];
    rating_avg?: ApiNumber;
    current_lat?: ApiNumber;
    current_lng?: ApiNumber;
  };
  city?: { id: string; name: string };
  driver_location?: { latitude: ApiNumber; longitude: ApiNumber };
  driver_distance_km?: ApiNumber;
  driver_eta_min?: ApiNumber | null;
  /** Taxa que seria cobrada se o passageiro cancelar agora (0 = cancela de graça). */
  cancel_fee_now?: ApiNumber | null;
  cancel_debt_amount?: ApiNumber | null;
  trip_duration_min?: ApiNumber | null;
  route_phase?: string;
  route_coordinates?: Array<{ latitude: ApiNumber; longitude: ApiNumber }>;
  /** Oferta ao motorista: trajeto do embarque ao destino. */
  trip_route_coordinates?: Array<{ latitude: ApiNumber; longitude: ApiNumber }>;
};

export type City = {
  id: string;
  name: string;
  state: string;
  base_fare?: string | number;
  price_per_km?: string | number;
  price_per_min?: string | number;
  min_fare?: string | number;
  departure_address?: string;
  departure_lat?: ApiNumber;
  departure_lng?: ApiNumber;
  rides_enabled?: boolean;
};

export type RidePaymentInfo = {
  ride_id: string;
  status: string;
  payment_status: string;
  payment_method?: string | null;
  amount: number;
  driver_net_amount?: number | null;
  payment_profile_complete?: boolean;
  /** Pagamentos do Asaas em modo de teste: Pix e cartao reais nao concluem. */
  test_mode?: boolean;
  card_profile_complete?: boolean;
  /** O que ainda falta no cadastro do passageiro para cada forma de pagamento (so isso e pedido no app). */
  missing_fields?: { pix?: string[]; credit_card?: string[] };
  methods_enabled: {
    pix?: boolean;
    credit_card?: boolean;
    direct_driver?: boolean;
  };
  pix_qr_code?: string | null;
  pix_copy_paste?: string | null;
  checkout_url?: string | null;
};

export type DriverWalletInfo = {
  accepts_needs?: string[];
  balance_available: number;
  prepaid_balance?: number;
  prepaid_recharge_minimum?: number;
  min_to_operate?: number;
  max_negative?: number;
  withdraw_minimum?: number;
  activated?: boolean;
  can_operate?: boolean;
  withdraw_hint?: string | null;
  prepaid_debt_hint?: string | null;
  total_earnings: number;
  payout_pix_key?: string | null;
  payout_pix_key_type?: string | null;
};

export type DriverWithdrawal = {
  id: string;
  amount: number | string;
  status: string;
  pix_key: string;
  created_at: string;
  fail_reason?: string | null;
};

/** Próxima corrida já aceita, na fila atrás da que está em andamento (só aparece para o motorista). */
export type NextRide = {
  id: string;
  origin_address?: string | null;
  destination_address?: string | null;
  estimated_fare?: number | string | null;
  passenger_name?: string | null;
};

/** Adicional "por fora" cobrado pelo motorista durante a viagem (parada, espera, distância a mais). */
export type RideExtra = {
  id: string;
  ride_id: string;
  amount: number;
  reason: string;
  reason_label: string;
  note?: string | null;
  status: 'pending' | 'accepted' | 'disputed' | 'canceled';
  created_at?: string | null;
};

/** Chamado de suporte (passageiro ou motorista falando com a equipe da marca). */
export type SupportMessage = {
  id: string;
  author: 'user' | 'staff';
  body: string;
  created_at: string;
};

export type SupportTicket = {
  id: string;
  category: string;
  category_label: string;
  subject: string;
  status: 'open' | 'in_progress' | 'closed';
  status_label: string;
  ride_id?: string | null;
  /** Há resposta da equipe que o usuário ainda não leu. */
  unread: boolean;
  last_message_at?: string | null;
  created_at?: string | null;
  messages?: SupportMessage[];
};

export type RideMessage = { id: string; body: string; mine: boolean; created_at: string };

export type SavedAddress = { id: string; label: string; address: string; lat: number | string; lng: number | string };

export type GeocodeResult = {
  latitude: number;
  longitude: number;
  label: string;
};

/** Como foi/vai ser pago direto ao motorista. */
export type DirectMethod = 'pix' | 'cash' | 'card_machine';
