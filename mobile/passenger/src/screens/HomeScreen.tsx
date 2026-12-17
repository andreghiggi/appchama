import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Alert,
  Keyboard,
  Linking,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  useWindowDimensions,
  View,
} from 'react-native';
import { api } from '../../../shared/api';
import {
  boundsForPoints,
  buildRoutePoints,
  reverseGeocode,
  searchAddresses,
  type GeocodeResult,
} from '../../../shared/geocode';
import { formatBrl } from '../../../shared/fare';
import { NECESSIDADES } from '../../../shared/necessidades';
import type { SavedAddress } from '../../../shared/types';
import { distanciaMetros } from '../../../shared/geo';
import { requestCurrentLocation, startLocationWatch } from '../../../shared/location';
import { regiaoPadrao } from '../../../shared/mapaPadrao';
import { MapLocateButton } from '../../../shared/MapLocateButton';
import {
  resolvePickupPoint,
} from '../../../shared/serviceArea';
import { AppMap, AppMarker, AppNearbyCars, AppRoute, type NearbyCar } from '../../../shared/SimpleMap';
import { theme } from '../../../shared/theme';
import type { City, Ride } from '../../../shared/types';
import BuscaEnderecoTela from '../components/BuscaEnderecoTela';
import { Janela, JanelaAgendar, textoAgendamento } from '../components/PedidoJanelas';
import { useAuth } from '../context/AuthContext';

const MAX_PARADAS = 5;

type Props = {
  onRideActive: (ride: Ride) => void;
};

type RideEstimate = {
  distanceKm: number;
  durationMin: number;
  fare: number;
  routeFare: number;
  stopsCount: number;
  stopFee: number;
  stopsFee: number;
  routePoints: Array<{ latitude: number; longitude: number }>;
};

const PAY_OPCOES: { id: 'app' | 'direct_pix' | 'direct_cash' | 'direct_card_machine'; rotulo: string }[] = [
  { id: 'app', rotulo: 'Pagar no app' },
  { id: 'direct_pix', rotulo: 'Pix ao motorista' },
  { id: 'direct_cash', rotulo: 'Dinheiro' },
  { id: 'direct_card_machine', rotulo: 'Maquininha' },
];

export default function HomeScreen({ onRideActive }: Props) {
  const { user } = useAuth();
  const { height: alturaTela } = useWindowDimensions();
  // O mapa ocupa todo o espaco que sobra (como no app do motorista); a alca deixa ele ainda maior.
  const [mapaExpandido, setMapaExpandido] = useState(false);
  // A busca de endereco abre numa tela propria (o teclado nao mexe no tamanho da tela do mapa).
  const [busca, setBusca] = useState<null | 'origem' | 'destino' | 'parada'>(null);
  // Paradas no caminho (na ordem em que o passageiro quer passar). Cada parada soma um adicional ao valor.
  const [stops, setStops] = useState<GeocodeResult[]>([]);
  const [region, setRegion] = useState(() => regiaoPadrao());
  const [pickupPoint, setPickupPoint] = useState<{ latitude: number; longitude: number } | null>(
    null,
  );
  const [pickupLabel, setPickupLabel] = useState<string | null>(null);
  const [destination, setDestination] = useState('');
  const [destinationPoint, setDestinationPoint] = useState<GeocodeResult | null>(null);
  const [suggestions, setSuggestions] = useState<GeocodeResult[]>([]);
  const [searching, setSearching] = useState(false);
  const [loading, setLoading] = useState(false);
  const [locating, setLocating] = useState(false);
  const [estimating, setEstimating] = useState(false);
  const [locationError, setLocationError] = useState<string | null>(null);
  const [geocodeError, setGeocodeError] = useState<string | null>(null);
  const [estimateError, setEstimateError] = useState<string | null>(null);
  const [pickupAreaHint, setPickupAreaHint] = useState<string | null>(null);
  const [areaError, setAreaError] = useState<string | null>(null);
  const [maxRadiusKm, setMaxRadiusKm] = useState(50);
  const [city, setCity] = useState<City | null>(null);
  const [operatingCities, setOperatingCities] = useState<City[]>([]);
  const [cityLocked, setCityLocked] = useState(false);
  const [fareEstimate, setFareEstimate] = useState<RideEstimate | null>(null);
  const [nearbyCars, setNearbyCars] = useState<NearbyCar[]>([]);
  const searchTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const regionTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  // Embarque: acompanha o GPS do passageiro ate ele digitar outro endereco ou mover o mapa.
  const [followGps, setFollowGpsState] = useState(false);
  const followRef = useRef(false);
  const lastGpsRef = useRef<{ latitude: number; longitude: number } | null>(null);
  const lastLabelPointRef = useRef<{ latitude: number; longitude: number } | null>(null);
  const originCustomRef = useRef(false);
  const destinationRef = useRef(false);
  const [originEditing, setOriginEditing] = useState(false);
  const [originText, setOriginText] = useState('');
  const [pickupReference, setPickupReference] = useState('');
  const [atalhos, setAtalhos] = useState<SavedAddress[]>([]);
  useEffect(() => {
    api.listSavedAddresses().then(setAtalhos).catch(() => undefined);
  }, []);
  const salvarAtalho = async (rotulo: 'Casa' | 'Trabalho') => {
    if (!destinationPoint) return;
    try {
      const antigo = atalhos.find((a) => a.label === rotulo);
      if (antigo) await api.deleteSavedAddress(antigo.id);
      await api.saveAddress(rotulo, destinationPoint.label, destinationPoint.latitude, destinationPoint.longitude);
      setAtalhos(await api.listSavedAddresses());
    } catch (e) {
      Alert.alert('Atalho', e instanceof Error ? e.message : 'Não foi possível salvar.');
    }
  };
  const [empresa, setEmpresa] = useState<{ id: string; name: string } | null>(null);
  const [cupom, setCupom] = useState('');
  const [cupomOk, setCupomOk] = useState<{ code: string; discount: number; pay: number } | null>(null);
  useEffect(() => {
    api.myCompany().then(setEmpresa).catch(() => undefined);
  }, []);
  const aplicarCupom = async () => {
    if (!fareEstimate || !city) return;
    try {
      setCupomOk(await api.validateCoupon(cupom.trim(), fareEstimate.fare, city.id));
    } catch (e) {
      setCupomOk(null);
      Alert.alert('Cupom', e instanceof Error ? e.message : 'Cupom inválido.');
    }
  };
  const [dividaCancel, setDividaCancel] = useState(0);
  const [prepago, setPrepago] = useState<{ km: number; fee: number } | null>(null);
  const [needs, setNeeds] = useState<string[]>([]);
  const [outraPessoa, setOutraPessoa] = useState(false);
  const [riderName, setRiderName] = useState('');
  const [riderPhone, setRiderPhone] = useState('');
  const [agendadaPara, setAgendadaPara] = useState<Date | null>(null);
  // O que está aberto por cima da tela: opcionais, pagamento ou a escolha de dia e hora.
  const [janela, setJanela] = useState<null | 'opcoes' | 'pagamento' | 'agendar'>(null);
  // Últimos destinos, para pedir de novo com um toque na tela inicial.
  const [recentes, setRecentes] = useState<GeocodeResult[]>([]);
  useEffect(() => {
    api
      .listRides(1)
      .then((r) => {
        const vistos = new Set<string>();
        const lista: GeocodeResult[] = [];
        for (const c of r.data ?? []) {
          const lat = Number(c.destination_lat);
          const lng = Number(c.destination_lng);
          const label = c.destination_address;
          if (!label || !lat || !lng || vistos.has(label)) continue;
          vistos.add(label);
          lista.push({ label, latitude: lat, longitude: lng });
          if (lista.length >= 3) break;
        }
        setRecentes(lista);
      })
      .catch(() => undefined);
  }, []);
  const [payPref, setPayPref] = useState<'app' | 'direct_pix' | 'direct_cash' | 'direct_card_machine' | 'company'>('app');
  const [cashChange, setCashChange] = useState('');
  const [originSuggestions, setOriginSuggestions] = useState<GeocodeResult[]>([]);
  const originTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  // O teclado devolve o texto digitado ao fechar; sem isso ele apagava o endereco recem escolhido.
  const escolhaRecenteRef = useRef(0);
  const regionRef = useRef<{ latitude: number; longitude: number; latitudeDelta?: number; longitudeDelta?: number } | null>(null);
  const setFollow = (value: boolean) => {
    followRef.current = value;
    setFollowGpsState(value);
  };

  destinationRef.current = Boolean(destinationPoint);

  const activePickup = pickupPoint ?? {
    latitude: region.latitude,
    longitude: region.longitude,
  };

  // altura minima do mapa; o formulario encolhe e ganha rolagem quando nao couber
  const alturaMinimaMapa = Math.round(alturaTela * (mapaExpandido ? 0.62 : alturaTela >= 700 ? 0.42 : 0.34));

  const routePoints = useMemo(() => {
    if (fareEstimate?.routePoints.length) return fareEstimate.routePoints;
    if (!destinationPoint) return [];
    return buildRoutePoints(activePickup, destinationPoint);
  }, [fareEstimate, destinationPoint, activePickup]);

  const mapRegion = useMemo(
    () =>
      destinationPoint ? boundsForPoints([activePickup, ...stops, destinationPoint]) : region,
    [destinationPoint, activePickup, stops, region],
  );

  const fitCoords = useMemo(
    () => (destinationPoint ? [activePickup, ...stops, destinationPoint] : undefined),
    [destinationPoint, activePickup, stops],
  );

  const resolveCityAt = async (
    coords: { latitude: number; longitude: number },
    options?: { cityId?: string; manual?: boolean },
  ): Promise<{ city: City | null; withinServiceArea: boolean }> => {
    const cityId = options?.cityId ?? (cityLocked && city ? city.id : undefined);

    try {
      const resolved = await api.nearestCity(coords.latitude, coords.longitude, cityId);
      setCity(resolved.city);
      setMaxRadiusKm(resolved.max_radius_km);

      const withinServiceArea = resolved.within_service_area !== false;

      if (!withinServiceArea) {
        setAreaError(
          `Mova o mapa para dentro de ${resolved.max_radius_km} km de ${resolved.city.name}.`,
        );
        return { city: resolved.city, withinServiceArea: false };
      }

      setAreaError(null);
      if (options?.manual) {
        setCityLocked(true);
      }
      return { city: resolved.city, withinServiceArea: true };
    } catch (e: unknown) {
      if (cityId && city) {
        return { city, withinServiceArea: false };
      }
      setCity(null);
      setAreaError(e instanceof Error ? e.message : 'Fora da área de operação.');
      return { city: null, withinServiceArea: false };
    }
  };

  const selectOperatingCity = async (selected: City) => {
    setFollow(false);
    setCityLocked(true);
    setAreaError(null);
    setPickupAreaHint(null);

    try {
      const resolved = await api.nearestCity(0, 0, selected.id, true);
      const center = resolved.departure_center;

      setCity(resolved.city);
      setMaxRadiusKm(resolved.max_radius_km);
      setRegion({
        latitude: center.latitude,
        longitude: center.longitude,
        latitudeDelta: 0.08,
        longitudeDelta: 0.08,
      });
      setPickupPoint(null);
      setPickupLabel(center.label ?? resolved.city.departure_address ?? resolved.city.name);
      setAreaError(null);
    } catch (e: unknown) {
      setCityLocked(false);
      setCity(null);
      Alert.alert(
        'Cidade indisponível',
        e instanceof Error ? e.message : 'Não foi possível carregar a área de operação.',
      );
    }
  };

  const matchCityByName = (name?: string | null): City | undefined => {
    if (!name?.trim()) return undefined;
    const normalized = name.trim().toLowerCase();
    return operatingCities.find((item) => item.name.trim().toLowerCase() === normalized);
  };

  const applyPickup = async (
    coords: { latitude: number; longitude: number },
    activeCity: City,
  ) => {
    const { pickup, usedCityCenter } = resolvePickupPoint(coords, activeCity);
    setRegion((r) => ({
      latitude: pickup.latitude,
      longitude: pickup.longitude,
      latitudeDelta: Math.min(r.latitudeDelta ?? 0.04, 0.03),
      longitudeDelta: Math.min(r.longitudeDelta ?? 0.04, 0.03),
    }));
    if (!destinationPoint) {
      setPickupPoint(null);
      const label = await reverseGeocode(pickup.latitude, pickup.longitude);
      setPickupLabel(label);
      lastLabelPointRef.current = pickup;
    }
    setPickupAreaHint(
      usedCityCenter
        ? `Sua localização está fora da área. Embarque definido em ${activeCity.name}.`
        : null,
    );
  };

  const centerOnUser = async () => {
    setLocating(true);
    setLocationError(null);
    try {
      const coords = await requestCurrentLocation();
      lastGpsRef.current = coords;
      originCustomRef.current = false;
      setFollow(true);
      setOriginEditing(false);
      const { city: activeCity, withinServiceArea } = await resolveCityAt(coords);
      if (activeCity && withinServiceArea) {
        await applyPickup(coords, activeCity);
      } else {
        setRegion((r) => ({
          latitude: coords.latitude,
          longitude: coords.longitude,
          latitudeDelta: Math.min(r.latitudeDelta ?? 0.04, 0.08),
          longitudeDelta: Math.min(r.longitudeDelta ?? 0.04, 0.08),
        }));
        if (!destinationPoint) {
          setPickupPoint(null);
          const label = await reverseGeocode(coords.latitude, coords.longitude);
          setPickupLabel(label);
        }
      }
    } catch (e: unknown) {
      setLocationError(e instanceof Error ? e.message : 'Não foi possível obter sua localização.');
    } finally {
      setLocating(false);
    }
  };

  const handleRegionChangeComplete = (next: {
    latitude: number;
    longitude: number;
    latitudeDelta?: number;
    longitudeDelta?: number;
  }) => {
    const atual = regionRef.current;
    if (
      atual &&
      distanciaMetros(next, atual) < 15 &&
      Math.abs((next.latitudeDelta ?? 0) - (atual.latitudeDelta ?? 0)) < 0.002
    ) {
      return;
    }
    regionRef.current = next;
    setRegion((prev) => ({ ...next, latitudeDelta: next.latitudeDelta ?? prev.latitudeDelta, longitudeDelta: next.longitudeDelta ?? prev.longitudeDelta }));
    if (destinationPoint) return;

    // Mapa arrastado para longe: deixa de seguir o GPS e de usar o endereco digitado.
    const gps = lastGpsRef.current;
    if (followRef.current && gps && distanciaMetros(next, gps) > 120) setFollow(false);
    if (pickupPoint && distanciaMetros(next, pickupPoint) > 80) {
      setPickupPoint(null);
      setPickupLabel(null);
      originCustomRef.current = false;
    }

    if (regionTimer.current) clearTimeout(regionTimer.current);
    regionTimer.current = setTimeout(() => {
      void resolveCityAt({ latitude: next.latitude, longitude: next.longitude });
    }, 600);
  };

  useEffect(() => {
    return () => {
      if (regionTimer.current) clearTimeout(regionTimer.current);
    };
  }, []);

  // Carrinhos dos motoristas livres perto do embarque, atualizados a cada 5 s.
  const pickupLat = Math.round(activePickup.latitude * 1000) / 1000;
  const pickupLng = Math.round(activePickup.longitude * 1000) / 1000;
  useEffect(() => {
    let vivo = true;
    const buscar = async () => {
      try {
        const { drivers } = await api.nearbyDrivers(pickupLat, pickupLng, 5);
        if (vivo) setNearbyCars(drivers);
      } catch {
        /* sem rede: mantém os carrinhos anteriores */
      }
    };
    void buscar();
    const timer = setInterval(buscar, 5000);
    return () => {
      vivo = false;
      clearInterval(timer);
    };
  }, [pickupLat, pickupLng]);

  useEffect(() => {
    (async () => {
      try {
        const cities = await api.listCities();
        setOperatingCities(cities);
      } catch {
        setOperatingCities([]);
      }
    })();
  }, []);

  useEffect(() => {
    (async () => {
      try {
        if (originCustomRef.current) return;

        // 1) GPS real do passageiro vem primeiro; o endereco do cadastro e so reserva.
        const gps = await requestCurrentLocation().catch((e: unknown) => {
          setLocationError(e instanceof Error ? e.message : 'Não foi possível obter sua localização.');
          return null;
        });
        if (gps) {
          lastGpsRef.current = gps;
          setLocationError(null);
          const { city: gpsCity, withinServiceArea: dentro } = await resolveCityAt(gps);
          if (gpsCity && dentro) {
            setFollow(true);
            await applyPickup(gps, gpsCity);
            return;
          }
          setPickupAreaHint(
            'Sua localização está fora da área de operação. Escolha a cidade ou digite o endereço de embarque.',
          );
        }

        const homeLat = user?.home_lat != null ? Number(user.home_lat) : null;
        const homeLng = user?.home_lng != null ? Number(user.home_lng) : null;

        if (homeLat != null && homeLng != null && !Number.isNaN(homeLat) && !Number.isNaN(homeLng)) {
          const { city: activeCity, withinServiceArea } = await resolveCityAt({
            latitude: homeLat,
            longitude: homeLng,
          });
          if (activeCity && withinServiceArea) {
            await applyPickup({ latitude: homeLat, longitude: homeLng }, activeCity);
            if (user?.home_address) {
              setPickupLabel(user.home_address);
            }
            return;
          }
        }

        const matchedCity = matchCityByName(user?.home_city);
        if (matchedCity) {
          await selectOperatingCity(matchedCity);
          return;
        }

        if (operatingCities.length === 1) {
          await selectOperatingCity(operatingCities[0]);
        }
      } catch {
        if (operatingCities.length === 1) {
          await selectOperatingCity(operatingCities[0]);
        }
      }
    })();
  }, [user?.home_lat, user?.home_lng, user?.home_address, user?.home_city, operatingCities.length]);

  // Segue o GPS enquanto o passageiro nao escolheu outro embarque.
  useEffect(() => {
    const stop = startLocationWatch((coords) => {
      lastGpsRef.current = coords;
      if (!followRef.current || destinationRef.current || originCustomRef.current) return;
      const anterior = lastLabelPointRef.current;
      if (anterior && distanciaMetros(anterior, coords) < 20) return;
      lastLabelPointRef.current = coords;
      setPickupPoint(null);
      setRegion((r) => ({ ...r, latitude: coords.latitude, longitude: coords.longitude }));
      void reverseGeocode(coords.latitude, coords.longitude).then((label) => {
        if (followRef.current && !destinationRef.current) setPickupLabel(label);
      });
    }, 8000);
    return stop;
  }, []);

  // Busca de endereco para o campo "De" (o passageiro pode digitar o embarque).
  useEffect(() => {
    if (originTimer.current) clearTimeout(originTimer.current);
    const q = originText.trim();
    if (!originEditing || q.length < 3) {
      setOriginSuggestions([]);
      return;
    }
    originTimer.current = setTimeout(async () => {
      try {
        const { results } = await searchAddresses(q, activePickup, city?.id);
        setOriginSuggestions(results);
      } catch {
        setOriginSuggestions([]);
      }
    }, 450);
    return () => {
      if (originTimer.current) clearTimeout(originTimer.current);
    };
  }, [originText, originEditing]);

  useEffect(() => {
    if (searchTimer.current) clearTimeout(searchTimer.current);
    const q = destination.trim();
    if (q.length < 3 || destinationPoint?.label === q) {
      setSuggestions([]);
      setGeocodeError(null);
      return;
    }

    searchTimer.current = setTimeout(async () => {
      setSearching(true);
      setGeocodeError(null);
      try {
        const { results, cityId, cityName, maxRadiusKm: radiusKm } = await searchAddresses(
          q,
          activePickup,
          city?.id,
        );
        if (radiusKm != null) setMaxRadiusKm(radiusKm);
        if (cityId && city?.id !== cityId) {
          await resolveCityAt(activePickup, { cityId });
        }
        setSuggestions(results);
        if (results.length === 0) {
          const label = cityName ?? city?.name ?? 'operação';
          const radius = radiusKm ?? maxRadiusKm;
          setGeocodeError(
            `Nenhum endereço encontrado dentro de ${radius} km de ${label}.`,
          );
        }
      } catch (e: unknown) {
        setSuggestions([]);
        setGeocodeError(e instanceof Error ? e.message : 'Falha na busca de endereços.');
      } finally {
        setSearching(false);
      }
    }, 450);

    return () => {
      if (searchTimer.current) clearTimeout(searchTimer.current);
    };
  }, [destination, pickupLat, pickupLng, destinationPoint?.label, city?.id]);

  useEffect(() => {
    if (!city || !destinationPoint) {
      setFareEstimate(null);
      setEstimateError(null);
      return;
    }

    const origin = pickupPoint ?? activePickup;

    let cancelled = false;
    setEstimating(true);
    setEstimateError(null);

    (async () => {
      try {
        const estimate = await api.estimateRide({
          city_id: city.id,
          origin_lat: origin.latitude,
          origin_lng: origin.longitude,
          destination_lat: destinationPoint.latitude,
          destination_lng: destinationPoint.longitude,
          stops: stops.map((p) => ({ lat: p.latitude, lng: p.longitude, address: p.label })),
        });

        if (cancelled) return;

        setFareEstimate({
          distanceKm: estimate.distance_km,
          durationMin: estimate.duration_min,
          fare: estimate.estimated_fare,
          routeFare: estimate.route_fare ?? estimate.estimated_fare,
          stopsCount: estimate.stops_count ?? 0,
          stopFee: estimate.stop_fee ?? 0,
          stopsFee: estimate.stops_fee ?? 0,
          routePoints: estimate.coordinates?.length
            ? estimate.coordinates
            : buildRoutePoints(origin, destinationPoint),
        });
        setEstimateError(null);
        setDividaCancel(estimate.cancel_debt ?? 0);
        setPrepago(estimate.prepaid ? { km: estimate.prepay_km ?? 100, fee: estimate.prepay_cancel_fee ?? 0 } : null);
        if (estimate.prepaid) setPayPref('app');
      } catch (e: unknown) {
        if (!cancelled) {
          setPrepago(null);
          setFareEstimate(null);
          setEstimateError(e instanceof Error ? e.message : 'Não foi possível estimar a corrida.');
        }
      } finally {
        if (!cancelled) setEstimating(false);
      }
    })();

    return () => {
      cancelled = true;
    };
  }, [city, destinationPoint, stops, pickupPoint, activePickup.latitude, activePickup.longitude]);

  const selectOrigin = async (item: GeocodeResult) => {
    escolhaRecenteRef.current = Date.now();
    Keyboard.dismiss();
    const ponto = { latitude: item.latitude, longitude: item.longitude };
    originCustomRef.current = true;
    setFollow(false);
    setOriginEditing(false);
    setOriginSuggestions([]);
    setOriginText('');
    setPickupPoint(ponto);
    setPickupLabel(item.label);
    setRegion((r) => ({ ...r, latitude: ponto.latitude, longitude: ponto.longitude, latitudeDelta: 0.02, longitudeDelta: 0.02 }));
    await resolveCityAt(ponto);
  };

  const selectDestination = async (item: GeocodeResult) => {
    escolhaRecenteRef.current = Date.now();
    Keyboard.dismiss();
    setMapaExpandido(false);
    const frozenPickup = {
      latitude: activePickup.latitude,
      longitude: activePickup.longitude,
    };
    setPickupPoint(frozenPickup);
    setDestination(item.label);
    setDestinationPoint(item);
    setSuggestions([]);

    const label = await reverseGeocode(frozenPickup.latitude, frozenPickup.longitude);
    setPickupLabel(label);
  };

  const moveStop = (index: number, delta: number) => {
    setStops((lista) => {
      const alvo = index + delta;
      if (alvo < 0 || alvo >= lista.length) return lista;
      const nova = [...lista];
      [nova[index], nova[alvo]] = [nova[alvo], nova[index]];
      return nova;
    });
  };
  const removeStop = (index: number) => setStops((lista) => lista.filter((_, i) => i !== index));

  const clearDestination = () => {
    setStops([]);
    setAgendadaPara(null);
    setMapaExpandido(false);
    setDestination('');
    setDestinationPoint(null);
    setPickupPoint(null);
    setPickupLabel(null);
    setFareEstimate(null);
    setEstimateError(null);
    setSuggestions([]);
  };

  const requestRide = async () => {
    if (areaError) {
      Alert.alert('Fora da área', areaError);
      return;
    }
    if (!destinationPoint) {
      Alert.alert('Destino', 'Selecione um endereço de destino na lista.');
      return;
    }

    if (agendadaPara && agendadaPara.getTime() < Date.now() + 30 * 60000) {
      Alert.alert('Agendamento', 'Esse horário ficou muito perto. Escolha outro horário.');
      setJanela('agendar');
      return;
    }

    setLoading(true);
    try {
      const { city: activeCity, withinServiceArea } = await resolveCityAt(activePickup);
      if (!activeCity || !withinServiceArea) {
        Alert.alert('Fora da área', areaError ?? 'Localização fora das áreas de operação.');
        return;
      }

      const originAddress =
        pickupLabel ?? (await reverseGeocode(activePickup.latitude, activePickup.longitude));
      const ride = await api.createRide({
        city_id: activeCity.id,
        origin_lat: activePickup.latitude,
        origin_lng: activePickup.longitude,
        origin_address: originAddress,
        ...(pickupReference.trim() ? { origin_reference: pickupReference.trim().slice(0, 120) } : {}),
        pay_preference: payPref,
        ...(cupomOk && payPref === 'app' ? { coupon_code: cupomOk.code } : {}),
        ...(needs.length ? { needs } : {}),
        ...(outraPessoa && riderName.trim() ? { rider_name: riderName.trim(), ...(riderPhone.replace(/\D/g, '').length >= 10 ? { rider_phone: riderPhone.replace(/\D/g, '') } : {}) } : {}),
        ...(agendadaPara ? { scheduled_for: agendadaPara.toISOString() } : {}),
        ...(payPref === 'direct_cash' && Number(cashChange.replace(',', '.')) > 0
          ? { cash_change_for: Number(cashChange.replace(',', '.')) }
          : {}),
        destination_lat: destinationPoint.latitude,
        destination_lng: destinationPoint.longitude,
        destination_address: destinationPoint.label,
        ...(stops.length
          ? { stops: stops.map((p) => ({ lat: p.latitude, lng: p.longitude, address: p.label })) }
          : {}),
      });
      if (ride.status === 'scheduled') {
        Alert.alert('Corrida agendada', `Pronto! Vamos procurar o motorista perto de ${agendadaPara ? textoAgendamento(agendadaPara) : ''}. Você recebe um aviso. Para cancelar, vá na aba Corridas.`);
        clearDestination();
      } else {
        onRideActive(ride);
      }
    } catch (e: unknown) {
      Alert.alert('Erro', e instanceof Error ? e.message : 'Não foi possível solicitar corrida');
    } finally {
      setLoading(false);
    }
  };

  const marcadas = needs.length + (outraPessoa ? 1 : 0) + (pickupReference.trim() ? 1 : 0);
  const nomePagamento = prepago
    ? 'Pagar no app (corrida longa)'
    : payPref === 'company'
      ? empresa?.name ?? 'Empresa'
      : PAY_OPCOES.find((o) => o.id === payPref)?.rotulo ?? 'Pagar no app';
  const primeiroNome = user?.name?.split(' ')[0];

  return (
    <View style={styles.container}>
      <View style={[styles.mapWrap, { minHeight: alturaMinimaMapa }]}>
        <AppMap
          style={styles.map}
          region={mapRegion}
          onRegionChangeComplete={destinationPoint ? undefined : handleRegionChangeComplete}
          pinMode={destinationPoint ? 'marker' : 'center'}
          fitToCoordinates={fitCoords}
        >
          <AppNearbyCars cars={nearbyCars} />
          {destinationPoint ? (
            <>
              <AppMarker coordinate={activePickup} title="Embarque" variant="origin" />
              {stops.map((p, i) => (
                <AppMarker key={`${p.latitude},${p.longitude},${i}`} coordinate={p} title={`Parada ${i + 1}`} variant="origin" />
              ))}
              <AppMarker
                coordinate={destinationPoint}
                title="Destino"
                variant="destination"
                etaMin={fareEstimate?.durationMin ?? null}
                label="Chegada"
              />
              <AppRoute coordinates={routePoints} />
            </>
          ) : null}
        </AppMap>
        {destinationPoint ? (
          <View style={styles.topoMapa} pointerEvents="box-none">
            <Pressable style={styles.voltarMapa} onPress={clearDestination} hitSlop={8} accessibilityRole="button" accessibilityLabel="Voltar">
              <Text style={styles.voltarMapaTexto}>←</Text>
            </Pressable>
            <View style={styles.quando}>
              <Pressable style={[styles.quandoBtn, !agendadaPara && styles.quandoBtnOn]} onPress={() => setAgendadaPara(null)} accessibilityRole="button">
                <Text style={[styles.quandoTexto, !agendadaPara && styles.quandoTextoOn]}>Agora</Text>
              </Pressable>
              <Pressable style={[styles.quandoBtn, agendadaPara && styles.quandoBtnOn]} onPress={() => setJanela('agendar')} accessibilityRole="button">
                <Text style={[styles.quandoTexto, agendadaPara && styles.quandoTextoOn]}>{agendadaPara ? textoAgendamento(agendadaPara) : 'Agendar'}</Text>
              </Pressable>
            </View>
          </View>
        ) : null}
        <MapLocateButton onPress={centerOnUser} loading={locating} />
      </View>

      {areaError ? (
        <View style={styles.areaErrorBanner}>
          <Text style={styles.areaErrorText}>{areaError}</Text>
        </View>
      ) : null}
      {pickupAreaHint ? (
        <View style={styles.locationBanner}>
          <Text style={styles.locationBannerText}>{pickupAreaHint}</Text>
        </View>
      ) : null}
      {locationError ? (
        <View style={styles.locationBanner}>
          <Text style={styles.locationBannerText}>{locationError}</Text>
          {Platform.OS !== 'web' ? (
            <Pressable style={styles.locationBtn} onPress={() => void Linking.openSettings()} hitSlop={8}>
              <Text style={styles.locationBtnText}>Ativar localização</Text>
            </Pressable>
          ) : null}
        </View>
      ) : null}

      {!destinationPoint ? (
        <View style={styles.inicio}>
          <Text style={styles.saudacao}>Olá{primeiroNome ? `, ${primeiroNome}` : ''}</Text>
          <View style={styles.campoLinha}>
            <Pressable style={styles.campoDestino} onPress={() => setBusca('destino')} accessibilityRole="button">
              <Text style={styles.campoLupa}>🔍</Text>
              <Text style={styles.campoTexto}>Para onde?</Text>
            </Pressable>
            <Pressable style={styles.campoAgendar} onPress={() => setJanela('agendar')} accessibilityRole="button" accessibilityLabel="Agendar corrida">
              <Text style={styles.campoAgendarTexto}>📅</Text>
            </Pressable>
          </View>
          {agendadaPara ? (
            <Text style={styles.avisoAgendada}>Agendando para {textoAgendamento(agendadaPara)}. Escolha o destino.</Text>
          ) : null}
          {[
            ...atalhos.slice(0, 2).map((x) => ({ icone: x.label === 'Casa' ? '🏠' : x.label === 'Trabalho' ? '💼' : '📌', titulo: x.label, ponto: { label: x.address, latitude: Number(x.lat), longitude: Number(x.lng) } })),
            ...recentes.filter((r) => !atalhos.slice(0, 2).some((x) => x.address === r.label)).map((r) => ({ icone: '🕘', titulo: r.label, ponto: r })),
          ].slice(0, 3).map((item) => (
            <Pressable key={`${item.icone}-${item.ponto.label}`} style={styles.recente} onPress={() => void selectDestination(item.ponto)}>
              <Text style={styles.recenteIcone}>{item.icone}</Text>
              <Text style={styles.recenteTexto} numberOfLines={1}>{item.titulo}</Text>
            </Pressable>
          ))}
          {/* só aparece quando o app não conseguiu descobrir a cidade sozinho */}
          {operatingCities.length > 0 && (!city || areaError) ? (
            <View style={[styles.cityPicker, { marginTop: 10, marginBottom: 0 }]}>
              <ScrollView horizontal showsHorizontalScrollIndicator={false}>
                {operatingCities.map((item) => (
                  <Pressable key={item.id} style={[styles.cityChip, city?.id === item.id && styles.cityChipActive]} onPress={() => void selectOperatingCity(item)}>
                    <Text style={[styles.cityChipText, city?.id === item.id && styles.cityChipTextActive]}>{item.name}</Text>
                  </Pressable>
                ))}
              </ScrollView>
            </View>
          ) : null}
        </View>
      ) : (
        <>
          <ScrollView style={styles.sheetScroll} contentContainerStyle={styles.sheet} keyboardShouldPersistTaps="handled">
            <View style={styles.tituloLinha}>
              <Text style={styles.tituloFolha}>Confirme a corrida</Text>
              <Pressable style={[styles.opcoesBtn, marcadas > 0 && styles.opcoesBtnOn]} onPress={() => setJanela('opcoes')} accessibilityRole="button">
                <Text style={styles.opcoesTexto}>Opcionais{marcadas > 0 ? ` (${marcadas})` : ''}</Text>
              </Pressable>
            </View>

            <View style={styles.trajeto}>
              <Pressable style={styles.trajetoLinha} onPress={() => setBusca('origem')}>
                <View style={[styles.ponto, { backgroundColor: theme.ink }]} />
                <Text style={styles.trajetoTexto} numberOfLines={1}>{pickupLabel ?? 'Ponto escolhido no mapa'}</Text>
              </Pressable>
              {stops.map((p, i) => (
                <View key={`${p.latitude},${p.longitude},${i}`} style={styles.trajetoLinha}>
                  <View style={[styles.ponto, { backgroundColor: theme.mint }]} />
                  <Text style={styles.trajetoTexto} numberOfLines={1}>{i + 1}ª parada: {p.label}</Text>
                  <View style={styles.stopActions}>
                    <Pressable disabled={i === 0} style={[styles.stopBtn, i === 0 && styles.stopBtnOff]} onPress={() => moveStop(i, -1)} hitSlop={6}>
                      <Text style={styles.stopBtnText}>▲</Text>
                    </Pressable>
                    <Pressable disabled={i === stops.length - 1} style={[styles.stopBtn, i === stops.length - 1 && styles.stopBtnOff]} onPress={() => moveStop(i, 1)} hitSlop={6}>
                      <Text style={styles.stopBtnText}>▼</Text>
                    </Pressable>
                    <Pressable style={styles.stopBtn} onPress={() => removeStop(i)} hitSlop={6}>
                      <Text style={styles.stopBtnText}>✕</Text>
                    </Pressable>
                  </View>
                </View>
              ))}
              <View style={styles.trajetoLinha}>
                <Pressable style={styles.trajetoToque} onPress={() => setBusca('destino')}>
                  <View style={[styles.ponto, { backgroundColor: theme.danger }]} />
                  <Text style={styles.trajetoTexto} numberOfLines={1}>{destination}</Text>
                </Pressable>
                {stops.length < MAX_PARADAS ? (
                  <Pressable style={styles.maisParada} onPress={() => setBusca('parada')} hitSlop={8} accessibilityRole="button" accessibilityLabel="Adicionar parada">
                    <Text style={styles.maisParadaTexto}>+ parada</Text>
                  </Pressable>
                ) : null}
              </View>
            </View>

            <View style={styles.categoria}>
              <Text style={styles.categoriaIcone}>🚗</Text>
              <View style={{ flex: 1 }}>
                <Text style={styles.categoriaNome}>Vai de 55</Text>
                {fareEstimate ? (
                  <Text style={styles.fareMeta}>{fareEstimate.distanceKm.toFixed(1).replace('.', ',')} km · ~{fareEstimate.durationMin} min</Text>
                ) : null}
                {fareEstimate && fareEstimate.stopsCount > 0 ? (
                  <Text style={styles.fareMeta}>
                    Trajeto {formatBrl(fareEstimate.routeFare)} + {fareEstimate.stopsCount === 1 ? '1 parada' : `${fareEstimate.stopsCount} paradas`} {formatBrl(fareEstimate.stopsFee)}
                  </Text>
                ) : null}
              </View>
              {estimating ? (
                <ActivityIndicator color={theme.ink} />
              ) : fareEstimate && fareEstimate.fare > 0 ? (
                <View style={{ alignItems: 'flex-end' }}>
                  <Text style={styles.fareValue}>{formatBrl(cupomOk && (payPref === 'app' || prepago) ? cupomOk.pay : fareEstimate.fare)}</Text>
                  {cupomOk && (payPref === 'app' || prepago) ? <Text style={styles.precoAntes}>{formatBrl(fareEstimate.fare)}</Text> : null}
                </View>
              ) : null}
            </View>
            {estimateError ? <Text style={styles.inlineError}>{estimateError}</Text> : null}

            {prepago ? (
              <View style={styles.avisoLonga}>
                <Text style={{ fontWeight: '800', color: theme.ink, fontSize: 13 }}>Corrida longa: pagamento antecipado</Text>
                <Text style={{ color: theme.ink, fontSize: 12, marginTop: 2 }}>
                  Acima de {prepago.km} km o pagamento é feito pelo app (Pix ou cartão) logo depois que o motorista aceitar, antes dele sair.
                  Se você cancelar antes de ele sair, devolvemos o valor inteiro. Cancelando com ele já a caminho, devolvemos menos {formatBrl(prepago.fee)}.
                </Text>
              </View>
            ) : null}

            <Pressable style={styles.pagamentoLinha} onPress={() => setJanela('pagamento')} accessibilityRole="button">
              <Text style={styles.recenteIcone}>💳</Text>
              <View style={{ flex: 1 }}>
                <Text style={styles.pagamentoNome}>{nomePagamento}</Text>
                <Text style={styles.fareMeta}>{cupomOk ? `Cupom ${cupomOk.code} aplicado` : 'Forma de pagamento'}</Text>
              </View>
              <Text style={styles.seta}>›</Text>
            </Pressable>
            {fareEstimate && fareEstimate.fare > 0 && dividaCancel > 0 && payPref !== 'company' ? (
              <Text style={[styles.fareMeta, { marginTop: 6 }]}>+ {formatBrl(dividaCancel)} de taxa de cancelamento anterior. Total: {formatBrl(fareEstimate.fare + dividaCancel)}</Text>
            ) : null}
          </ScrollView>
          <View style={styles.footer}>
            <Pressable style={styles.button} onPress={requestRide} disabled={loading || Boolean(areaError)}>
              {loading ? (
                <ActivityIndicator color={theme.ink} />
              ) : (
                <Text style={styles.buttonText}>{agendadaPara ? 'Agendar corrida' : 'Confirmar corrida'}</Text>
              )}
            </Pressable>
          </View>
        </>
      )}

      <Janela visivel={janela === 'opcoes'} titulo="Opcionais" onFechar={() => setJanela(null)}>
        <View style={styles.payRow}>
          {NECESSIDADES.map((n) => (
            <Pressable key={n.id} onPress={() => setNeeds((l) => (l.includes(n.id) ? l.filter((x) => x !== n.id) : [...l, n.id]))} style={[styles.opcaoChip, needs.includes(n.id) && styles.payChipOn]}>
              <Text style={[styles.opcaoChipTexto, needs.includes(n.id) && styles.payChipTextOn]}>{n.rotulo}</Text>
            </Pressable>
          ))}
          <Pressable onPress={() => setOutraPessoa((v) => !v)} style={[styles.opcaoChip, outraPessoa && styles.payChipOn]}>
            <Text style={[styles.opcaoChipTexto, outraPessoa && styles.payChipTextOn]}>👤 Para outra pessoa</Text>
          </Pressable>
        </View>
        {outraPessoa ? (
          <View style={{ gap: 6, marginTop: 6 }}>
            <TextInput style={styles.referenceInput} value={riderName} onChangeText={setRiderName} placeholder="Nome de quem vai viajar" placeholderTextColor="#8A93A0" maxLength={80} />
            <TextInput style={styles.referenceInput} value={riderPhone} onChangeText={setRiderPhone} placeholder="Telefone dela (opcional)" placeholderTextColor="#8A93A0" keyboardType="phone-pad" maxLength={16} />
          </View>
        ) : null}
        <Text style={styles.janelaRotulo}>Ponto de referência do embarque</Text>
        <TextInput style={[styles.referenceInput, { marginTop: 0 }]} value={pickupReference} onChangeText={setPickupReference} placeholder="Ex.: portão azul" placeholderTextColor="#8A93A0" maxLength={120} returnKeyType="done" />
        {destinationPoint ? (
          <>
            <Text style={styles.janelaRotulo}>Salvar este destino como</Text>
            <View style={[styles.payRow, { marginTop: 0 }]}>
              {(['Casa', 'Trabalho'] as const).map((r) => (
                <Pressable key={r} style={styles.opcaoChip} onPress={() => void salvarAtalho(r).then(() => Alert.alert('Salvo', `Destino salvo como ${r}.`))}>
                  <Text style={styles.opcaoChipTexto}>{r === 'Casa' ? '🏠 Casa' : '💼 Trabalho'}</Text>
                </Pressable>
              ))}
            </View>
          </>
        ) : null}
      </Janela>

      <Janela visivel={janela === 'pagamento'} titulo="Forma de pagamento" onFechar={() => setJanela(null)}>
        {prepago ? (
          <Text style={styles.fareMeta}>Esta corrida é longa e precisa ser paga pelo app.</Text>
        ) : (
          [
            ...(empresa ? [{ id: 'company' as const, rotulo: `🏢 ${empresa.name}` }] : []),
            ...PAY_OPCOES,
          ].map((o) => (
            <Pressable key={o.id} style={styles.opcaoLinha} onPress={() => setPayPref(o.id)} accessibilityRole="radio">
              <Text style={styles.opcaoLinhaTexto}>{o.rotulo}</Text>
              <View style={[styles.radio, payPref === o.id && styles.radioOn]} />
            </Pressable>
          ))
        )}
        {!prepago && payPref === 'direct_cash' ? (
          <TextInput style={styles.referenceInput} value={cashChange} onChangeText={setCashChange} placeholder="Troco para quanto? (opcional, ex.: 100)" placeholderTextColor="#8A93A0" keyboardType="numeric" maxLength={7} />
        ) : null}
        {fareEstimate && (payPref === 'app' || prepago) ? (
          <>
            <Text style={styles.janelaRotulo}>Cupom</Text>
            <View style={{ flexDirection: 'row', gap: 6 }}>
              <TextInput style={[styles.referenceInput, { flex: 1, marginTop: 0, marginBottom: 0 }]} value={cupom} onChangeText={(t) => { setCupom(t); setCupomOk(null); }} placeholder="Cupom de desconto" placeholderTextColor="#8A93A0" autoCapitalize="characters" maxLength={30} />
              <Pressable style={[styles.opcaoChip, { justifyContent: 'center' }]} onPress={aplicarCupom}><Text style={styles.opcaoChipTexto}>Aplicar</Text></Pressable>
            </View>
            {cupomOk ? <Text style={[styles.fareMeta, { marginTop: 6 }]}>🎟 Desconto de {formatBrl(cupomOk.discount)}: você paga {formatBrl(cupomOk.pay)}</Text> : null}
          </>
        ) : null}
      </Janela>

      <JanelaAgendar
        visivel={janela === 'agendar'}
        atual={agendadaPara}
        onFechar={() => setJanela(null)}
        onEscolher={(d) => {
          setAgendadaPara(d);
          setJanela(null);
          if (!destinationPoint) setBusca('destino');
        }}
      />

      {busca ? (
        <BuscaEnderecoTela
          key={busca}
          titulo={busca === 'origem' ? 'Onde você está?' : busca === 'parada' ? 'Onde é a parada?' : 'Para onde?'}
          placeholder={busca === 'origem' ? 'Digite o endereço de embarque' : busca === 'parada' ? 'Endereço da parada no caminho' : 'Rua, hospital, mercado, farmácia...'}
          near={activePickup}
          cityId={city?.id}
          partida={busca === 'destino' ? { texto: pickupLabel ?? (followGps ? 'Minha localização' : 'Ponto escolhido no mapa'), onTrocar: () => setBusca('origem') } : undefined}
          onClose={() => setBusca(null)}
          onUseGps={busca === 'origem' ? () => { setBusca(destinationPoint ? null : 'destino'); void centerOnUser(); } : undefined}
          onSelect={(item) => {
            const qual = busca;
            setBusca(null);
            if (qual === 'origem') {
              void selectOrigin(item);
              if (!destinationPoint) setBusca('destino');
            } else if (qual === 'parada') setStops((lista) => (lista.length >= MAX_PARADAS ? lista : [...lista, item]));
            else void selectDestination(item);
          }}
        />
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: theme.bg },
  mapWrap: { flex: 1, position: 'relative', overflow: 'hidden' },
  alca: { alignItems: 'center', paddingVertical: 6, backgroundColor: theme.paper },
  alcaBarra: { width: 38, height: 4, borderRadius: 2, backgroundColor: theme.line, marginBottom: 3 },
  alcaTexto: { fontSize: 11, color: theme.textSecondary, fontWeight: '600' },
  map: { flex: 1 },
  locationBanner: {
    backgroundColor: '#FEF3C7',
    paddingHorizontal: 16,
    paddingVertical: 8,
  },
  locationBannerText: { color: '#92400E', fontSize: 12, fontWeight: '600' },
  locationBtn: {
    alignSelf: 'flex-start',
    backgroundColor: '#92400E',
    borderRadius: 10,
    paddingHorizontal: 12,
    paddingVertical: 8,
    marginTop: 8,
  },
  locationBtnText: { color: '#fff', fontWeight: '700', fontSize: 12 },
  areaErrorBanner: {
    backgroundColor: '#FEE2E2',
    paddingHorizontal: 16,
    paddingVertical: 10,
  },
  areaErrorText: { color: '#991B1B', fontSize: 12, fontWeight: '600', lineHeight: 16 },
  sheetScroll: {
    flexGrow: 0,
    flexShrink: 1,
  },
  sheet: {
    backgroundColor: theme.paper,
    borderTopLeftRadius: 22,
    borderTopRightRadius: 22,
    padding: 18,
    paddingBottom: 8,
    shadowColor: '#000',
    shadowOpacity: 0.08,
    shadowRadius: 12,
    elevation: 8,
  },
  greet: { fontSize: 16, fontWeight: '700', color: theme.ink, marginBottom: 4 },
  cityPicker: { marginBottom: 10 },
  cityPickerLabel: { fontSize: 12, color: theme.textSecondary, marginBottom: 6, fontWeight: '600' },
  cityChip: {
    paddingHorizontal: 14,
    paddingVertical: 8,
    borderRadius: 999,
    backgroundColor: theme.bg,
    marginRight: 8,
    borderWidth: 1,
    borderColor: theme.line,
  },
  cityChipActive: {
    backgroundColor: theme.mintBg,
    borderColor: theme.mint,
  },
  cityChipText: { fontSize: 13, fontWeight: '600', color: theme.textSecondary },
  cityChipTextActive: { color: theme.mint },
  cityHint: { fontSize: 12, color: theme.mint, fontWeight: '600', marginBottom: 10 },
  gpsHint: { fontSize: 11, color: theme.mint, fontWeight: '600', marginTop: -4, marginBottom: 10 },
  footer: { backgroundColor: theme.paper, paddingHorizontal: 18, paddingTop: 8, paddingBottom: 14 },
  routeRow: {
    flexDirection: 'row',
    alignItems: 'center',
    marginBottom: 10,
    gap: 10,
  },
  routeBadge: {
    minWidth: 44,
    paddingHorizontal: 10,
    paddingVertical: 8,
    borderRadius: 6,
    alignItems: 'center',
  },
  routeBadgeFrom: { backgroundColor: theme.ink },
  routeBadgeTo: { backgroundColor: theme.danger },
  routeBadgeText: { color: '#fff', fontSize: 12, fontWeight: '700' },
  routeValue: {
    flex: 1,
    fontSize: 13,
    color: theme.textSecondary,
    backgroundColor: theme.bg,
    borderRadius: 10,
    paddingHorizontal: 12,
    paddingVertical: 11,
  },
  routeInputWrap: {
    flex: 1,
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: theme.bg,
    borderRadius: 10,
    paddingRight: 4,
  },
  routeFake: { flex: 1, paddingHorizontal: 12, paddingVertical: 14 },
  payRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 6 },
  payChip: { borderWidth: 1, borderColor: theme.line, borderRadius: 16, paddingHorizontal: 10, paddingVertical: 6, backgroundColor: theme.paper },
  payChipOn: { backgroundColor: theme.amber, borderColor: theme.amber },
  payChipText: { fontSize: 12, color: theme.ink },
  payChipTextOn: { fontWeight: '700' },
  referenceInput: {
    marginTop: 8,
    marginBottom: 4,
    borderWidth: 1,
    borderColor: theme.line,
    borderRadius: 10,
    paddingHorizontal: 12,
    paddingVertical: 9,
    fontSize: 13,
    color: theme.ink,
    backgroundColor: theme.paper,
  },
  routeFakeText: { fontSize: 13, color: theme.ink },
  routeInput: {
    flex: 1,
    fontSize: 13,
    color: theme.ink,
    paddingHorizontal: 12,
    paddingVertical: 11,
  },
  clearBtn: {
    marginLeft: 8,
    width: 36,
    height: 36,
    borderRadius: 18,
    backgroundColor: theme.bg,
    alignItems: 'center',
    justifyContent: 'center',
  },
  clearBtnText: { fontSize: 14, color: theme.textSecondary, fontWeight: '700' },
  inlineError: { color: theme.danger, fontSize: 12, marginBottom: 8 },
  suggestions: {
    maxHeight: 120,
    marginBottom: 8,
    borderRadius: 12,
    backgroundColor: theme.bg,
    overflow: 'hidden',
  },
  suggestionItem: {
    paddingHorizontal: 12,
    paddingVertical: 10,
    borderBottomWidth: 1,
    borderBottomColor: theme.line,
  },
  suggestionText: { fontSize: 13, color: theme.ink },
  fareBox: {
    backgroundColor: theme.mintBg,
    borderRadius: 12,
    paddingHorizontal: 12,
    paddingVertical: 8,
    marginBottom: 8,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
  },
  routeBadgeStop: { backgroundColor: theme.mint },
  stopActions: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  stopBtn: { width: 30, height: 30, borderRadius: 15, alignItems: 'center', justifyContent: 'center', backgroundColor: theme.paper },
  stopBtnOff: { opacity: 0.3 },
  stopBtnText: { fontSize: 13, fontWeight: '700', color: theme.ink },
  addStop: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingVertical: 10, paddingHorizontal: 4 },
  addStopText: { fontSize: 14, fontWeight: '700', color: '#0B6E62' },
  addStopHint: { fontSize: 12, color: theme.textSecondary },
  fareTitle: { fontSize: 12, color: '#0B6E62', fontWeight: '600' },
  fareValue: { fontSize: 22, fontWeight: '700', color: theme.ink },
  fareMeta: { fontSize: 12, color: theme.textSecondary, marginTop: 2 },
  topoMapa: { position: 'absolute', top: 12, left: 12, right: 12, flexDirection: 'row', alignItems: 'center', justifyContent: 'center' },
  voltarMapa: { position: 'absolute', left: 0, width: 42, height: 42, borderRadius: 21, backgroundColor: theme.paper, alignItems: 'center', justifyContent: 'center', elevation: 4, shadowColor: '#000', shadowOpacity: 0.15, shadowRadius: 6 },
  voltarMapaTexto: { fontSize: 22, color: theme.ink, fontWeight: '700' },
  quando: { flexDirection: 'row', backgroundColor: theme.paper, borderRadius: 999, padding: 4, elevation: 4, shadowColor: '#000', shadowOpacity: 0.15, shadowRadius: 6, maxWidth: '74%' },
  quandoBtn: { borderRadius: 999, paddingVertical: 9, paddingHorizontal: 14, flexShrink: 1 },
  quandoBtnOn: { backgroundColor: theme.ink },
  quandoTexto: { fontSize: 13, fontWeight: '600', color: theme.ink },
  quandoTextoOn: { color: '#fff' },
  inicio: { backgroundColor: theme.paper, borderTopLeftRadius: 22, borderTopRightRadius: 22, paddingHorizontal: 18, paddingTop: 16, paddingBottom: 14 },
  saudacao: { fontSize: 17, fontWeight: '700', color: theme.ink, textAlign: 'center', marginBottom: 12 },
  campoLinha: { flexDirection: 'row', gap: 10 },
  campoDestino: { flex: 1, flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: theme.bg, borderRadius: 999, paddingHorizontal: 16, paddingVertical: 15 },
  campoLupa: { fontSize: 15 },
  campoTexto: { fontSize: 16, fontWeight: '600', color: theme.ink },
  campoAgendar: { width: 52, borderRadius: 999, borderWidth: 1, borderColor: theme.line, alignItems: 'center', justifyContent: 'center', backgroundColor: theme.paper },
  campoAgendarTexto: { fontSize: 19 },
  avisoAgendada: { marginTop: 8, fontSize: 12, color: theme.textSecondary, textAlign: 'center' },
  recente: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 12, borderBottomWidth: 1, borderBottomColor: theme.line },
  recenteIcone: { fontSize: 17 },
  recenteTexto: { flex: 1, fontSize: 14, color: theme.ink },
  tituloLinha: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 },
  tituloFolha: { fontSize: 16, fontWeight: '700', color: theme.ink },
  opcoesBtn: { borderWidth: 1, borderColor: theme.line, borderRadius: 999, paddingVertical: 8, paddingHorizontal: 14, backgroundColor: theme.paper },
  opcoesBtnOn: { backgroundColor: theme.amber, borderColor: theme.amber },
  opcoesTexto: { fontSize: 13, fontWeight: '700', color: theme.ink },
  trajeto: { backgroundColor: theme.bg, borderRadius: 12, paddingHorizontal: 12, paddingVertical: 2 },
  trajetoLinha: { flexDirection: 'row', alignItems: 'center', gap: 10, minHeight: 40 },
  trajetoToque: { flex: 1, flexDirection: 'row', alignItems: 'center', gap: 10, minHeight: 40 },
  trajetoTexto: { flex: 1, fontSize: 13, color: theme.ink },
  ponto: { width: 9, height: 9, borderRadius: 5 },
  maisParada: { paddingVertical: 8 },
  maisParadaTexto: { fontSize: 12, fontWeight: '700', color: '#0B6E62' },
  categoria: { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: theme.mintBg, borderRadius: 14, padding: 12, marginTop: 10 },
  categoriaIcone: { fontSize: 26 },
  categoriaNome: { fontSize: 15, fontWeight: '700', color: theme.ink },
  precoAntes: { fontSize: 12, color: theme.textSecondary, textDecorationLine: 'line-through' },
  avisoLonga: { backgroundColor: '#FFF8DB', borderRadius: 10, padding: 10, marginTop: 8 },
  pagamentoLinha: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 12, paddingHorizontal: 4 },
  pagamentoNome: { fontSize: 14, fontWeight: '600', color: theme.ink },
  seta: { fontSize: 26, color: theme.textSecondary },
  janelaRotulo: { fontSize: 13, fontWeight: '700', color: theme.ink, marginTop: 16, marginBottom: 8 },
  opcaoChip: { borderWidth: 1, borderColor: theme.line, borderRadius: 999, paddingHorizontal: 14, paddingVertical: 10, backgroundColor: theme.paper },
  opcaoChipTexto: { fontSize: 14, color: theme.ink },
  opcaoLinha: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingVertical: 15, borderBottomWidth: 1, borderBottomColor: theme.line },
  opcaoLinhaTexto: { fontSize: 15, color: theme.ink },
  radio: { width: 22, height: 22, borderRadius: 11, borderWidth: 2, borderColor: theme.line },
  radioOn: { borderWidth: 7, borderColor: theme.ink },
  button: {
    backgroundColor: theme.amber,
    borderRadius: 13,
    padding: 14,
    alignItems: 'center',
  },
  buttonText: { color: theme.ink, fontWeight: '700', fontSize: 15 },
});
