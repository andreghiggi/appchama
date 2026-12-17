import { Alert } from 'react-native';
import ContaScreen from '../shared/ContaScreen';
import React, { useEffect, useState } from 'react';
import { ActivityIndicator, Image, ImageSourcePropType, Platform, View } from 'react-native';
import { NavigationContainer } from '@react-navigation/native';
import { createBottomTabNavigator } from '@react-navigation/bottom-tabs';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { StatusBar } from 'expo-status-bar';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { TelaSegura } from '../shared/TelaSegura';
import AvisoAtualizacao from '../shared/AvisoAtualizacao';
import TermsGate from '../shared/TermsGate';
import GpsObrigatorio from '../shared/GpsObrigatorio';
import { AuthProvider, useAuth } from './src/context/AuthContext';
import LoginScreen from './src/screens/LoginScreen';
import HomeScreen from './src/screens/HomeScreen';
import RideScreen from './src/screens/RideScreen';
import HistoryScreen from './src/screens/HistoryScreen';
import TripSummaryScreen from './src/screens/TripSummaryScreen';
import PaymentScreen from './src/screens/PaymentScreen';
import RatingScreen from './src/screens/RatingScreen';
import SuporteScreen from '../shared/SuporteScreen';
import { api } from '../shared/api';
import type { Ride } from '../shared/types';
import { theme } from '../shared/theme';
import { useActiveRideRecovery } from '../shared/useActiveRide';
import { registrarPush } from '../shared/push';

const Tab = createBottomTabNavigator();
const queryClient = new QueryClient();

// Imagens (e não fonte de ícones): a fonte não carrega no app instalado e o menu ficava sem desenho.
const ICONES_ABAS: Record<string, ImageSourcePropType> = {
  'Início': require('./assets/abas/inicio.png'),
  Corridas: require('./assets/abas/corridas.png'),
  Ajuda: require('./assets/abas/ajuda.png'),
  Conta: require('./assets/abas/conta.png'),
};

function confirmarSaida(sair: () => void | Promise<void>) {
  if (Platform.OS === 'web') { void sair(); return; }
  Alert.alert('Sair do app?', 'Você vai precisar entrar de novo para pedir uma corrida.', [
    { text: 'Voltar', style: 'cancel' },
    { text: 'Sair', style: 'destructive', onPress: () => void sair() },
  ]);
}

function MainApp() {
  const { user, loading, logout } = useAuth();

  // Registra o aparelho para receber notificações (nova corrida, motorista chegou, cancelamento...).
  useEffect(() => {
    if (user) void registrarPush();
  }, [user?.id]);
  const [activeRide, setActiveRide] = useState<Ride | null>(null);
  const [paymentRide, setPaymentRide] = useState<Ride | null>(null);
  const [summaryRide, setSummaryRide] = useState<Ride | null>(null);
  const [ratingRide, setRatingRide] = useState<Ride | null>(null);

  const { restoredRide, restoring } = useActiveRideRecovery(Boolean(user));

  // Bolinha na aba "Ajuda" quando a equipe respondeu um chamado.
  const [ajudaNova, setAjudaNova] = useState(0);
  useEffect(() => {
    if (!user) return;
    let vivo = true;
    const ver = () =>
      api
        .listSupportTickets()
        .then((r) => vivo && setAjudaNova(r.unread))
        .catch(() => undefined);
    void ver();
    const t = setInterval(ver, 60000);
    return () => {
      vivo = false;
      clearInterval(t);
    };
  }, [user?.id]);

  useEffect(() => {
    if (!restoredRide) return;
    if (restoredRide.status === 'awaiting_payment') {
      setPaymentRide((current) => current ?? restoredRide);
      return;
    }
    setActiveRide((current) => current ?? restoredRide);
  }, [restoredRide]);

  useEffect(() => {
    if (Platform.OS !== 'web' || typeof document === 'undefined') return;
    document.documentElement.style.height = '100%';
    document.body.style.height = '100%';
    const root = document.getElementById('root');
    if (root) root.style.height = '100%';
  }, []);

  if (loading) {
    return (
      <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center' }}>
        <ActivityIndicator size="large" color={theme.amber} />
      </View>
    );
  }

  if (!user) {
    return (
      <TelaSegura>
        <LoginScreen />
      </TelaSegura>
    );
  }

  if (restoring) {
    return (
      <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center' }}>
        <ActivityIndicator size="large" color={theme.amber} />
      </View>
    );
  }

  if (ratingRide) {
    return (
      <TelaSegura>
        <RatingScreen ride={ratingRide} onDone={() => setRatingRide(null)} />
      </TelaSegura>
    );
  }

  if (paymentRide) {
    return (
      <TelaSegura>
        <PaymentScreen
          ride={paymentRide}
          onCanceled={() => {
            setPaymentRide(null);
            setActiveRide(null);
          }}
          onPaid={(ride) => {
            setPaymentRide(null);
            // corrida longa paga antes de sair: volta para acompanhar a viagem
            if (ride.prepaid && ride.status !== 'completed') {
              setActiveRide((atual) => atual ?? ride);
            } else {
              setSummaryRide(ride);
            }
          }}
        />
      </TelaSegura>
    );
  }

  if (summaryRide) {
    return (
      <TelaSegura>
        <TripSummaryScreen
          ride={summaryRide}
          onConfirm={() => {
            setRatingRide(summaryRide);
            setSummaryRide(null);
          }}
        />
      </TelaSegura>
    );
  }

  if (activeRide) {
    return (
      <TelaSegura>
        <RideScreen
          ride={activeRide}
          onFinish={() => setActiveRide(null)}
          onCompleted={(ride) => {
            setActiveRide(null);
            if (ride.status === 'awaiting_payment') {
              setPaymentRide(ride);
            } else {
              setSummaryRide(ride);
            }
          }}
          onPay={(ride) => setPaymentRide(ride)}
          onAwaitingPayment={(ride) => {
            setActiveRide(null);
            setPaymentRide(ride);
          }}
        />
      </TelaSegura>
    );
  }

  return (
    <Tab.Navigator
      screenOptions={({ route }) => ({
        tabBarIcon: ({ color }) => <Image source={ICONES_ABAS[route.name]} style={{ width: 24, height: 24, tintColor: color }} />,
        headerStyle: { backgroundColor: theme.ink },
        headerTintColor: '#fff',
        tabBarActiveTintColor: theme.ink,
        // com o teclado aberto o menu some, para sobrar espaço para a lista e os campos
        tabBarHideOnKeyboard: true,
      })}
    >
      <Tab.Screen name="Início" options={{ title: `Olá, ${user.name.split(' ')[0]}`, tabBarLabel: 'Início' }}>
        {() => <HomeScreen onRideActive={setActiveRide} />}
      </Tab.Screen>
      <Tab.Screen name="Corridas" component={HistoryScreen} />
      <Tab.Screen name="Ajuda" options={{ title: 'Ajuda e suporte', tabBarLabel: 'Ajuda', tabBarBadge: ajudaNova > 0 ? ajudaNova : undefined }}>
        {() => <SuporteScreen papel="passenger" onContaExcluida={logout} />}
      </Tab.Screen>
      <Tab.Screen name="Conta" options={{ title: 'Minha conta', tabBarLabel: 'Conta' }}>
        {() => <ContaScreen nome={user.name} detalhe={user.phone ?? user.email} onSair={() => confirmarSaida(logout)} onContaExcluida={logout} />}
      </Tab.Screen>
    </Tab.Navigator>
  );
}

function Termos({ children }: { children: React.ReactNode }) {
  const { user, logout } = useAuth();
  return (
    <TermsGate logado={Boolean(user)} userId={user?.id} onLogout={logout}>
      {children}
    </TermsGate>
  );
}

export default function App() {
  return (
    <QueryClientProvider client={queryClient}>
      <SafeAreaProvider>
        <AuthProvider>
          <NavigationContainer>
            <StatusBar style="light" />
            <GpsObrigatorio>
              <Termos>
                <MainApp />
              </Termos>
            </GpsObrigatorio>
            <AvisoAtualizacao app="passenger" />
          </NavigationContainer>
        </AuthProvider>
      </SafeAreaProvider>
    </QueryClientProvider>
  );
}
