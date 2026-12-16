import { API_URL, TENANT_SLUG } from './theme';
import type { BrandConfig } from './brand';
import type { Ride, User, City, GeocodeResult, RidePaymentInfo, DriverWalletInfo, DriverWithdrawal, SupportTicket, RideExtra, NextRide, DirectMethod, RideMessage, SavedAddress } from './types';

let authToken: string | null = null;

export function setToken(token: string | null) {
  authToken = token;
}

async function request<T>(path: string, options: RequestInit = {}): Promise<T> {
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'Content-Type': 'application/json',
    'X-Tenant-Slug': TENANT_SLUG,
    ...(options.headers as Record<string, string>),
  };

  if (authToken) {
    headers.Authorization = `Bearer ${authToken}`;
  }

  const response = await fetch(`${API_URL}${path}`, {
    ...options,
    headers,
  });

  if (!response.ok) {
    const body = await response.json().catch(() => ({})) as {
      message?: string;
      errors?: Record<string, string[]>;
    };
    const firstError = body.errors ? Object.values(body.errors).flat()[0] : undefined;
    throw new Error(firstError || body.message || `Erro ${response.status}`);
  }

  return response.json();
}

export const api = {
  /** Termos de uso: o usuário logado já aceitou a versão atual? (traz o texto para ler) */
  termsStatus: () => request<{ accepted: boolean; version: string; text: string; name: string }>('/terms-status'),
  /** Aceite em duas etapas: "li e concordo" (agree + horário) e o próprio nome digitado. */
  acceptTerms: (payload: { version: string; step1_at: string; signed_name: string }) =>
    request<{ accepted: boolean }>('/terms-accept', { method: 'POST', body: JSON.stringify({ agree: true, ...payload }) }),

  deleteAccount: () => request<{ message: string }>('/account', { method: 'DELETE', body: JSON.stringify({ confirm: 'EXCLUIR' }) }),

  sendOtp: (phone: string, intent?: 'register' | 'login', role?: 'passenger' | 'driver') =>
    request<{ message: string; debug_code?: string; user_exists?: boolean }>('/auth/otp/send', {
      method: 'POST',
      body: JSON.stringify({ phone, tenant_slug: TENANT_SLUG, intent, role }),
    }),

  verifyOtp: (
    phone: string,
    code: string,
    options?: {
      name?: string;
      email?: string;
      cpf?: string;
      role?: string;
      home_address?: string;
      home_address_number?: string;
      home_postal_code?: string;
      home_city?: string;
      home_state?: string;
      home_lat?: number;
      home_lng?: number;
    },
  ) =>
    request<{ token: string; user: User; has_password?: boolean }>('/auth/otp/verify', {
      method: 'POST',
      body: JSON.stringify({
        phone,
        code,
        tenant_slug: TENANT_SLUG,
        ...options,
      }),
    }),

  passengerLogin: (phone: string, password: string) =>
    request<{ token: string; user: User }>('/auth/passenger/login', {
      method: 'POST',
      body: JSON.stringify({ phone, password, tenant_slug: TENANT_SLUG }),
    }),

  /** Esqueci a senha: código do SMS + senha nova. Já devolve a sessão aberta. */
  resetPassword: (phone: string, code: string, role: 'passenger' | 'driver', password: string, confirmation: string) =>
    request<{ token: string; user: User }>('/auth/password/reset', {
      method: 'POST',
      body: JSON.stringify({ phone, code, role, password, password_confirmation: confirmation, tenant_slug: TENANT_SLUG }),
    }),

  setPassword: (password: string, confirmation: string) =>
    request<{ message: string }>('/auth/password', {
      method: 'PUT',
      body: JSON.stringify({ password, password_confirmation: confirmation }),
    }),

  updateProfile: (payload: {
    name?: string;
    cpf?: string;
    email?: string;
    home_address?: string;
    home_address_number?: string;
    home_postal_code?: string;
    home_city?: string;
    home_state?: string;
    home_lat?: number;
    home_lng?: number;
    emergency_name?: string | null;
    emergency_phone?: string | null;
  }) =>
    request<User>('/profile', {
      method: 'PUT',
      body: JSON.stringify(payload),
    }),

  reverseGeocodePublic: (lat: number, lng: number) => {
    const params = new URLSearchParams({
      lat: String(lat),
      lng: String(lng),
    });
    return request<{
      label: string;
      postal_code?: string | null;
      city?: string | null;
      state?: string | null;
      address?: string | null;
    }>(`/geocode/reverse?${params}`);
  },

  driverLogin: (phone: string, registrationCode: string) =>
    request<{ token: string; user: User }>('/auth/driver/login', {
      method: 'POST',
      body: JSON.stringify({
        phone,
        registration_code: registrationCode,
        tenant_slug: TENANT_SLUG,
      }),
    }),

  driverLoginWithPassword: (phone: string, password: string) =>
    request<{ token: string; user: User }>('/auth/driver/login', {
      method: 'POST',
      body: JSON.stringify({
        phone,
        password,
        tenant_slug: TENANT_SLUG,
      }),
    }),

  driverRegister: async (formData: FormData) => {
    const headers: Record<string, string> = { Accept: 'application/json' };
    if (authToken) headers.Authorization = `Bearer ${authToken}`;
    const response = await fetch(`${API_URL}/auth/driver/register`, {
      method: 'POST',
      headers,
      body: formData,
    });
    if (!response.ok) {
      const body = await response.json().catch(() => ({})) as {
        message?: string;
        errors?: Record<string, string[]>;
      };
      const firstError = body.errors
        ? Object.values(body.errors).flat()[0]
        : undefined;
      throw new Error(firstError ?? body.message ?? `Erro ${response.status}`);
    }
    return response.json() as Promise<{ token: string; user: User; message?: string }>;
  },

  me: () => request<User>('/me'),

  createRide: (payload: Record<string, unknown>) =>
    request<Ride>('/rides', { method: 'POST', body: JSON.stringify(payload) }),

  getRide: (id: string) => request<Ride>(`/rides/${id}`),

  /** Carrinhos livres perto do ponto (anônimos) para o mapa do passageiro. */
  nearbyDrivers: (lat: number, lng: number, radiusKm = 5) =>
    request<{ drivers: { id: string; latitude: number; longitude: number }[] }>(
      `/drivers/nearby?lat=${lat}&lng=${lng}&radius_km=${radiusKm}`,
    ),

  registerDevice: (token: string, platform: string, canais = 1) =>
    request<{ registrado: boolean }>('/devices', { method: 'POST', body: JSON.stringify({ token, platform, canais }) }),

  unregisterDevice: (token: string) =>
    request<{ removido: boolean }>('/devices', { method: 'DELETE', body: JSON.stringify({ token }) }),

  getActiveRide: () => request<{ ride: Ride | null; next_ride?: NextRide | null }>('/rides/active'),

  listRides: (page = 1) =>
    request<{ data: Ride[]; current_page?: number; last_page?: number }>(`/rides?page=${page}`),

  // ---- adicional "por fora" (parada / espera)
  listRideExtras: (rideId: string) => request<{ data: RideExtra[] }>(`/rides/${rideId}/extras`),

  createRideExtra: (rideId: string, amount: number, reason: string, note?: string) =>
    request<RideExtra>(`/rides/${rideId}/extras`, { method: 'POST', body: JSON.stringify({ amount, reason, ...(note ? { note } : {}) }) }),

  acceptRideExtra: (rideId: string, id: string) => request<RideExtra>(`/rides/${rideId}/extras/${id}/accept`, { method: 'POST' }),

  disputeRideExtra: (rideId: string, id: string) => request<RideExtra>(`/rides/${rideId}/extras/${id}/dispute`, { method: 'POST' }),

  cancelRideExtra: (rideId: string, id: string) => request<RideExtra>(`/rides/${rideId}/extras/${id}/cancel`, { method: 'POST' }),

  // ---- suporte
  listSupportTickets: () =>
    request<{ data: SupportTicket[]; categories: Record<string, string>; unread: number }>('/support/tickets'),

  openSupportTicket: (category: string, body: string, rideId?: string | null) =>
    request<SupportTicket>('/support/tickets', {
      method: 'POST',
      body: JSON.stringify({ category, body, ...(rideId ? { ride_id: rideId } : {}) }),
    }),

  getSupportTicket: (id: string) => request<SupportTicket>(`/support/tickets/${id}`),

  replySupportTicket: (id: string, body: string) =>
    request<SupportTicket>(`/support/tickets/${id}/messages`, { method: 'POST', body: JSON.stringify({ body }) }),

  closeSupportTicket: (id: string) => request<SupportTicket>(`/support/tickets/${id}/close`, { method: 'POST' }),

  /** Sem argumento: cidades com corridas (passageiro). 'driver': cidades abertas ao cadastro de motorista. */
  listCities: (forRole?: 'driver') => request<City[]>(forRole === 'driver' ? '/cities?for=driver' : '/cities'),

  brandConfig: () => request<{ data: BrandConfig }>('/brand-config'),

  nearestCity: (lat: number, lng: number, cityId?: string, select = false) => {
    const params = new URLSearchParams({
      lat: String(lat),
      lng: String(lng),
    });
    if (cityId) params.set('city_id', cityId);
    if (select) params.set('select', '1');
    return request<{
      city: City;
      distance_km: number;
      max_radius_km: number;
      within_service_area?: boolean;
      departure_center: { latitude: number; longitude: number; label: string | null };
    }>(`/cities/nearest?${params}`);
  },

  appVersion: (app: 'passenger' | 'driver', platform: 'android' | 'ios' = 'android') =>
    request<{ latest: number; minimum: number }>(`/app-version?app=${app}&platform=${platform}`),

  searchGeocode: (q: string, lat: number, lng: number, cityId?: string) => {
    const params = new URLSearchParams({
      q,
      lat: String(lat),
      lng: String(lng),
    });
    if (cityId) params.set('city_id', cityId);
    return request<{
      results: GeocodeResult[];
      max_radius_km?: number;
      city_id?: string;
      city_name?: string;
    }>(`/geocode/search?${params}`);
  },

  reverseGeocode: (lat: number, lng: number) => {
    const params = new URLSearchParams({
      lat: String(lat),
      lng: String(lng),
    });
    return request<{ label: string }>(`/geocode/reverse?${params}`);
  },

  estimateRide: (payload: {
    city_id: string;
    origin_lat: number;
    origin_lng: number;
    destination_lat: number;
    destination_lng: number;
    stops?: Array<{ lat: number; lng: number; address?: string | null }>;
  }) =>
    request<{
      distance_km: number;
      duration_min: number;
      estimated_fare: number;
      route_fare?: number;
      stops_count?: number;
      stop_fee?: number;
      stops_fee?: number;
      prepaid?: boolean;
      prepay_km?: number;
      prepay_cancel_fee?: number;
      cancel_debt?: number;
      cancel_fee_amount?: number;
      cancel_fee_grace_min?: number;
      polyline: string | null;
      coordinates: Array<{ latitude: number; longitude: number }>;
    }>('/rides/estimate?' + new URLSearchParams({
      city_id: payload.city_id,
      origin_lat: String(payload.origin_lat),
      origin_lng: String(payload.origin_lng),
      destination_lat: String(payload.destination_lat),
      destination_lng: String(payload.destination_lng),
      ...(payload.stops?.length ? { stops: JSON.stringify(payload.stops) } : {}),
    })),

  /** Motorista: "cheguei na parada" (n começa em 0). */
  arriveStop: (id: string, n: number) => request<Ride>(`/rides/${id}/stops/${n}/arrive`, { method: 'POST' }),
  /** Motorista: "seguir para a próxima" (sai da parada n). */
  departStop: (id: string, n: number) => request<Ride>(`/rides/${id}/stops/${n}/depart`, { method: 'POST' }),

  cancelRide: (id: string, reason?: string) =>
    request(`/rides/${id}/cancel`, {
      method: 'POST',
      body: JSON.stringify({ reason }),
    }),

  rateRide: (id: string, score: number, comment?: string) =>
    request(`/rides/${id}/rate`, {
      method: 'POST',
      body: JSON.stringify({ score, comment }),
    }),

  acceptRide: (id: string) => request<Ride>(`/rides/${id}/accept`, { method: 'POST' }),
  declineRide: (id: string) => request(`/rides/${id}/decline`, { method: 'POST' }),
  enRoute: (id: string) => request<Ride>(`/rides/${id}/en-route`, { method: 'POST' }),
  arriveRide: (id: string) => request<Ride>(`/rides/${id}/arrive`, { method: 'POST' }),
  startRide: (id: string) => request<Ride>(`/rides/${id}/start`, { method: 'POST' }),
  completeRide: (id: string) => request<Ride>(`/rides/${id}/complete`, { method: 'POST' }),

  getRidePayment: (id: string) => request<RidePaymentInfo>(`/rides/${id}/payment`),

  payRide: (
    id: string,
    method: 'pix' | 'credit_card',
    options?: { success_url?: string; cancel_url?: string },
  ) =>
    request<RidePaymentInfo>(`/rides/${id}/pay`, {
      method: 'POST',
      body: JSON.stringify({
        method,
        success_url: options?.success_url,
        cancel_url: options?.cancel_url,
      }),
    }),

  /** Desfaz a forma de pagamento escolhida (cartão/Pix pendente ou "pagar ao motorista") para escolher outra. */
  cancelRidePayment: (id: string) => request<RidePaymentInfo>(`/rides/${id}/payment/cancel`, { method: 'POST' }),

  choosePaymentMethod: (id: string, method: 'direct_driver', directMethod?: DirectMethod, changeFor?: number) =>
    request<RidePaymentInfo>(`/rides/${id}/payment-method`, {
      method: 'POST',
      body: JSON.stringify({ method, ...(directMethod ? { direct_method: directMethod } : {}), ...(changeFor ? { change_for: changeFor } : {}) }),
    }),
  confirmDirectPayment: (id: string, directMethod?: DirectMethod) =>
    request<Ride>(`/rides/${id}/confirm-direct-payment`, { method: 'POST', body: JSON.stringify(directMethod ? { direct_method: directMethod } : {}) }),
  /** Pix direto: QR com o valor exato, na chave do motorista (sem passar pelo Asaas). */
  getRideMessages: (id: string) => request<{ data: RideMessage[] }>(`/rides/${id}/messages`).then((r) => r.data),
  sendRideMessage: (id: string, body: string) =>
    request<RideMessage>(`/rides/${id}/messages`, { method: 'POST', body: JSON.stringify({ body }) }),
  shareRide: (id: string) => request<{ url: string }>(`/rides/${id}/share`, { method: 'POST' }),
  sendSos: (id: string, lat?: number, lng?: number) =>
    request<{ id: string; url: string; emergency_name?: string | null; emergency_phone?: string | null }>(`/rides/${id}/sos`, {
      method: 'POST',
      body: JSON.stringify({ lat, lng }),
    }),
  receiptLink: (id: string) => request<{ url: string }>(`/rides/${id}/receipt-link`, { method: 'POST' }),
  listSavedAddresses: () => request<{ data: SavedAddress[] }>('/saved-addresses').then((r) => r.data),
  saveAddress: (label: string, address: string, lat: number, lng: number) =>
    request<SavedAddress>('/saved-addresses', { method: 'POST', body: JSON.stringify({ label, address, lat, lng }) }),
  deleteSavedAddress: (id: string) => request<unknown>(`/saved-addresses/${id}`, { method: 'DELETE' }),
  setDriverPref: (rideId: string, kind: 'favorite' | 'blocked' | 'none') =>
    request<{ kind: string }>(`/rides/${rideId}/driver-pref`, { method: 'POST', body: JSON.stringify({ kind }) }),
  blockFromRide: (rideId: string) => request<{ blocked: boolean }>(`/rides/${rideId}/block`, { method: 'POST' }),
  earningsChart: (days = 14) =>
    request<{ days: { date: string; rides: number; net: number; km?: number }[]; total: number; km?: number; rides?: number; per_km?: number }>(`/drivers/earnings-chart?days=${days}`),
  setAcceptedNeeds: (needs: string[]) =>
    request<{ accepts_needs: string[] }>('/drivers/accepted-needs', { method: 'PUT', body: JSON.stringify({ needs }) }),
  validateCoupon: (code: string, fare: number, cityId?: string) =>
    request<{ code: string; discount: number; pay: number; description?: string | null }>('/coupons/validate', { method: 'POST', body: JSON.stringify({ code, fare, city_id: cityId }) }),
  getReferral: () => request<{ code: string; discount: number; already_referred: boolean }>('/referral'),
  redeemReferral: (code: string) => request<{ coupon: string; discount: number }>('/referral/redeem', { method: 'POST', body: JSON.stringify({ code }) }),
  myCoupons: () => request<{ data: { code: string; description?: string | null; discount: number }[] }>('/coupons/mine').then((r) => r.data),
  myCompany: () => request<{ company: { id: string; name: string; monthly_limit: number | null; used: number } | null }>('/me/company').then((r) => r.company),
  getDirectPix: (id: string) => request<{ amount: number; copy_paste: string; qr_matrix: number[][] }>(`/rides/${id}/direct-pix`),
  getWithdrawalQuote: () =>
    request<{ minimum: number; free_per_week: number; used_this_week: number; free_left: number; fee: number }>('/drivers/withdrawals/quote'),
  setCardMachine: (pixKey: string, pixKeyType: string, hasCardMachine: boolean) =>
    request<{ message: string }>('/drivers/payout-account', { method: 'PUT', body: JSON.stringify({ pix_key: pixKey, pix_key_type: pixKeyType, has_card_machine: hasCardMachine }) }),

  getDriverWallet: () => request<DriverWalletInfo>('/drivers/wallet'),

  /** Gera o Pix de recarga do crédito de comissão (mínimo R$ 20). */
  rechargeWallet: (amount: number, cpf?: string) =>
    request<{ recharge: { id: string; amount: number | string; status: string }; pix_qr_code: string | null; pix_copy_paste: string | null }>(
      '/drivers/wallet/recharges',
      { method: 'POST', body: JSON.stringify(cpf ? { amount, cpf } : { amount }) },
    ),

  updatePayoutAccount: (pixKey: string, pixKeyType: string) =>
    request('/drivers/payout-account', {
      method: 'PUT',
      body: JSON.stringify({ pix_key: pixKey, pix_key_type: pixKeyType }),
    }),

  requestWithdrawal: (amount: number) =>
    request<DriverWithdrawal>('/drivers/withdrawals', {
      method: 'POST',
      body: JSON.stringify({ amount }),
    }),

  listWithdrawals: () => request<{ data: DriverWithdrawal[] }>('/drivers/withdrawals'),

  updateLocation: (lat: number, lng: number) =>
    request('/drivers/location', {
      method: 'POST',
      body: JSON.stringify({ lat, lng }),
    }),

  goOnline: (lat?: number, lng?: number) =>
    request('/drivers/online', {
      method: 'POST',
      body: JSON.stringify(lat != null && lng != null ? { lat, lng } : {}),
    }),
  goOffline: () => request('/drivers/offline', { method: 'POST' }),

  driverDashboard: () =>
    request<{
      online: boolean;
      subscription_status: string;
      rides_today: number;
      earnings_today: number;
      balance_available: number;
      total_earnings: number;
      rating_avg: number;
    }>('/drivers/dashboard'),

  getPendingOffer: () =>
    request<{ ride: Ride | null; expires_in: number | null }>('/drivers/offers'),

  confirmRegistrationCode: (code: string) =>
    request<{ message: string; driver: User['driver'] }>('/drivers/registration-code/confirm', {
      method: 'POST',
      body: JSON.stringify({ code }),
    }),
};
