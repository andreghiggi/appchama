import React, { useEffect, useState } from 'react';
import * as DocumentPicker from 'expo-document-picker';
import * as ImagePicker from 'expo-image-picker';
import {
  ActivityIndicator,
  Alert,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { api } from '../../../shared/api';
import { BRAND_NAME, theme, TENANT_SLUG } from '../../../shared/theme';
import type { City } from '../../../shared/types';
import { useAuth } from '../context/AuthContext';

type Props = {
  onBack: () => void;
};

type CnhFile = {
  name: string;
  type: string;
  file?: File;
  uri?: string;
};

export default function RegisterScreen({ onBack }: Props) {
  const { login } = useAuth();
  const [cities, setCities] = useState<City[]>([]);
  const [name, setName] = useState('');
  const [phone, setPhone] = useState('');
  const [password, setPassword] = useState('');
  const [passwordConfirmation, setPasswordConfirmation] = useState('');
  const [cityId, setCityId] = useState('');
  const [cnhNumber, setCnhNumber] = useState('');
  const [cnhExpiry, setCnhExpiry] = useState('');
  const [cnhEar, setCnhEar] = useState<boolean | null>(null);
  const [vehiclePlate, setVehiclePlate] = useState('');
  const [vehicleModel, setVehicleModel] = useState('');
  const [vehicleColor, setVehicleColor] = useState('');
  const [vehicleYear, setVehicleYear] = useState(String(new Date().getFullYear()));
  const [cnhFile, setCnhFile] = useState<CnhFile | null>(null);
  const [loading, setLoading] = useState(false);
  const [loadingCities, setLoadingCities] = useState(true);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    api
      .listCities('driver')
      .then((list) => {
        setCities(list);
        if (list[0]) setCityId(list[0].id);
      })
      .finally(() => setLoadingCities(false));
  }, []);

  const MAX_CNH_BYTES = 10 * 1024 * 1024;   // limite do servidor: 10 MB

  const motivo = (e: unknown): string => {
    const msg = e instanceof Error ? e.message : String(e);
    return msg.replace(/\s+/g, ' ').slice(0, 140);
  };

  // Escolher um arquivo (imagem ou PDF) pelo seletor do Android: nao precisa de permissao de camera nem de galeria.
  const pickCnhArquivo = async () => {
    try {
      const result = await DocumentPicker.getDocumentAsync({
        type: ['image/jpeg', 'image/png', 'application/pdf'],
        copyToCacheDirectory: true,
        multiple: false,
      });
      const asset = result.canceled ? null : result.assets?.[0];
      if (!asset) return;
      if (asset.size && asset.size > MAX_CNH_BYTES) {
        setError('O arquivo tem mais de 10 MB. Escolha uma foto menor ou um PDF mais leve.');
        return;
      }
      const type = asset.mimeType || (asset.name.toLowerCase().endsWith('.pdf') ? 'application/pdf' : 'image/jpeg');
      setCnhFile({ name: asset.name, type, uri: asset.uri });
      setError(null);
    } catch (e: unknown) {
      setError(`Não foi possível anexar o arquivo (${motivo(e)}).`);
    }
  };

  // Tirar a foto da CNH pela câmera.
  const pickCnhCamera = async () => {
    try {
      const perm = await ImagePicker.requestCameraPermissionsAsync();
      if (!perm.granted) {
        setError('Permita o acesso à câmera nas configurações do celular, ou use "Escolher arquivo".');
        return;
      }
      const result = await ImagePicker.launchCameraAsync({ quality: 0.7 });
      const asset = result.canceled ? null : result.assets?.[0];
      if (!asset) return;
      const type = asset.mimeType === 'image/png' ? 'image/png' : 'image/jpeg';
      const ext = type === 'image/png' ? 'png' : 'jpg';
      setCnhFile({ name: asset.fileName || `cnh.${ext}`, type, uri: asset.uri });
      setError(null);
    } catch (e: unknown) {
      setError(`Não foi possível abrir a câmera (${motivo(e)}). Use "Escolher arquivo".`);
    }
  };

  const pickCnh = () => {
    if (Platform.OS !== 'web' || typeof document === 'undefined') {
      Alert.alert('CNH', 'Como você quer enviar?', [
        { text: 'Tirar foto', onPress: () => void pickCnhCamera() },
        { text: 'Escolher arquivo', onPress: () => void pickCnhArquivo() },
        { text: 'Cancelar', style: 'cancel' },
      ]);
      return;
    }

    const input = document.createElement('input');
    input.type = 'file';
    input.accept = 'image/jpeg,image/png,image/jpg,application/pdf';
    input.onchange = () => {
      const file = input.files?.[0];
      if (!file) return;
      setCnhFile({ name: file.name, type: file.type, file });
      setError(null);
    };
    input.click();
  };

  const submit = async () => {
    if (name.trim().length < 3) {
      setError('Informe seu nome completo.');
      return;
    }
    if (phone.trim().length < 10) {
      setError('Informe um telefone válido.');
      return;
    }
    if (password.length < 6) {
      setError('A senha deve ter pelo menos 6 caracteres.');
      return;
    }
    if (password !== passwordConfirmation) {
      setError('As senhas não conferem.');
      return;
    }
    if (!cityId) {
      setError('Selecione a cidade.');
      return;
    }
    if (!cnhNumber.trim()) {
      setError('Informe o número da CNH.');
      return;
    }
    if (!cnhExpiry.trim()) {
      setError('Informe a validade da CNH (AAAA-MM-DD).');
      return;
    }
    if (cnhEar === null) {
      setError('Responda se a sua CNH tem EAR (Exerce Atividade Remunerada).');
      return;
    }
    if (!cnhEar) {
      setError('Para dirigir no app a sua CNH precisa ter a observação EAR (Exerce Atividade Remunerada). Peça a inclusão no Detran e depois conclua o cadastro.');
      return;
    }
    if (!vehiclePlate.trim()) {
      setError('Informe a placa do veículo.');
      return;
    }
    if (!cnhFile?.file && !cnhFile?.uri) {
      setError('Envie a foto ou PDF da CNH.');
      return;
    }

    setLoading(true);
    setError(null);
    try {
      const form = new FormData();
      form.append('tenant_slug', TENANT_SLUG);
      form.append('name', name.trim());
      form.append('phone', phone.trim());
      form.append('password', password);
      form.append('password_confirmation', passwordConfirmation);
      form.append('city_id', cityId);
      form.append('cnh_number', cnhNumber.trim());
      form.append('cnh_expiry', cnhExpiry.trim());
      form.append('cnh_ear', '1');
      form.append('vehicle_plate', vehiclePlate.trim().toUpperCase());
      form.append('vehicle_model', vehicleModel.trim());
      form.append('vehicle_color', vehicleColor.trim());
      form.append('vehicle_year', vehicleYear.trim());
      if (cnhFile.file) {
        form.append('cnh_document', cnhFile.file, cnhFile.name);
      } else {
        // React Native: arquivo local enviado por uri
        form.append('cnh_document', { uri: cnhFile.uri, name: cnhFile.name, type: cnhFile.type } as unknown as Blob);
      }

      const result = await api.driverRegister(form);
      await login(result.token, result.user);
    } catch (e: unknown) {
      setError(e instanceof Error ? e.message : 'Não foi possível concluir o cadastro');
    } finally {
      setLoading(false);
    }
  };

  if (loadingCities) {
    return (
      <View style={styles.center}>
        <ActivityIndicator color={theme.amber} />
      </View>
    );
  }

  return (
    <ScrollView contentContainerStyle={styles.container}>
      <Pressable onPress={onBack} style={styles.back}>
        <Text style={styles.backText}>← Voltar</Text>
      </Pressable>
      <Text style={styles.title}>Criar conta motorista</Text>
      <Text style={styles.subtitle}>
        Preencha seus dados e envie a CNH. A equipe {BRAND_NAME} analisará e liberará seu acesso.
      </Text>

      <TextInput style={styles.input} placeholder="Nome completo" value={name} onChangeText={setName} />
      <TextInput
        style={styles.input}
        placeholder="Telefone (5511999990000)"
        value={phone}
        onChangeText={setPhone}
        keyboardType="phone-pad"
      />
      <TextInput
        style={styles.input}
        placeholder="Senha (mín. 6 caracteres)"
        value={password}
        onChangeText={setPassword}
        secureTextEntry
      />
      <TextInput
        style={styles.input}
        placeholder="Confirmar senha"
        value={passwordConfirmation}
        onChangeText={setPasswordConfirmation}
        secureTextEntry
      />

      <Text style={styles.label}>Cidade</Text>
      <View style={styles.cityRow}>
        {cities.map((city) => (
          <Pressable
            key={city.id}
            style={[styles.cityChip, cityId === city.id && styles.cityChipActive]}
            onPress={() => setCityId(city.id)}
          >
            <Text style={[styles.cityChipText, cityId === city.id && styles.cityChipTextActive]}>
              {city.name}
            </Text>
          </Pressable>
        ))}
      </View>

      <TextInput
        style={styles.input}
        placeholder="Número da CNH"
        value={cnhNumber}
        onChangeText={setCnhNumber}
      />
      <TextInput
        style={styles.input}
        placeholder="Validade CNH (AAAA-MM-DD)"
        value={cnhExpiry}
        onChangeText={setCnhExpiry}
      />
      <Text style={styles.earLabel}>Minha CNH tem EAR (Exerce Atividade Remunerada)?</Text>
      <View style={styles.earRow}>
        {[
          { v: true, t: 'Sim' },
          { v: false, t: 'Não' },
        ].map((o) => (
          <Pressable
            key={o.t}
            style={[styles.earBtn, cnhEar === o.v && styles.earBtnOn]}
            onPress={() => setCnhEar(o.v)}
          >
            <Text style={[styles.earBtnText, cnhEar === o.v && styles.earBtnTextOn]}>{o.t}</Text>
          </Pressable>
        ))}
      </View>
      {cnhEar === false ? (
        <Text style={styles.error}>
          Sem EAR na CNH não dá para dirigir de forma remunerada. Peça a inclusão no Detran e depois conclua o cadastro.
        </Text>
      ) : null}

      <TextInput
        style={styles.input}
        placeholder="Placa (ABC1D23)"
        value={vehiclePlate}
        onChangeText={setVehiclePlate}
        autoCapitalize="characters"
      />
      <TextInput style={styles.input} placeholder="Modelo do veículo" value={vehicleModel} onChangeText={setVehicleModel} />
      <TextInput style={styles.input} placeholder="Cor" value={vehicleColor} onChangeText={setVehicleColor} />
      <TextInput
        style={styles.input}
        placeholder="Ano"
        value={vehicleYear}
        onChangeText={setVehicleYear}
        keyboardType="number-pad"
      />

      <Pressable style={styles.uploadBtn} onPress={pickCnh}>
        <Text style={styles.uploadBtnText}>
          {cnhFile ? `CNH: ${cnhFile.name}` : 'Enviar foto ou PDF da CNH'}
        </Text>
      </Pressable>

      <Pressable style={styles.button} onPress={submit} disabled={loading}>
        {loading ? (
          <ActivityIndicator color={theme.ink} />
        ) : (
          <Text style={styles.buttonText}>Enviar cadastro</Text>
        )}
      </Pressable>
      {error ? <Text style={styles.error}>{error}</Text> : null}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  center: { flex: 1, backgroundColor: theme.ink, justifyContent: 'center', alignItems: 'center' },
  container: { flexGrow: 1, backgroundColor: theme.ink, padding: 24, paddingBottom: 40 },
  back: { marginBottom: 12 },
  backText: { color: theme.amber, fontWeight: '600' },
  title: { fontSize: 24, fontWeight: '700', color: '#fff', marginBottom: 8 },
  subtitle: { fontSize: 14, color: theme.mintBg, lineHeight: 20, marginBottom: 20 },
  label: { color: theme.mintBg, fontSize: 13, marginBottom: 8, fontWeight: '600' },
  input: { backgroundColor: theme.paper, borderRadius: 12, padding: 14, marginBottom: 12 },
  cityRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 12 },
  cityChip: {
    borderRadius: 999,
    borderWidth: 1,
    borderColor: theme.mintBg,
    paddingHorizontal: 12,
    paddingVertical: 8,
  },
  cityChipActive: { backgroundColor: theme.amber, borderColor: theme.amber },
  cityChipText: { color: theme.mintBg, fontSize: 13 },
  cityChipTextActive: { color: theme.ink, fontWeight: '700' },
  uploadBtn: {
    borderWidth: 1,
    borderColor: theme.amber,
    borderRadius: 12,
    padding: 14,
    marginBottom: 12,
    alignItems: 'center',
  },
  uploadBtnText: { color: theme.amber, fontWeight: '600' },
  earLabel: { color: theme.mintBg, fontSize: 13, marginBottom: 8, fontWeight: '600' },
  earRow: { flexDirection: 'row', gap: 8, marginBottom: 12 },
  earBtn: { flex: 1, borderWidth: 1, borderColor: theme.mintBg, borderRadius: 12, paddingVertical: 12, alignItems: 'center' },
  earBtnOn: { backgroundColor: theme.amber, borderColor: theme.amber },
  earBtnText: { color: theme.mintBg, fontWeight: '600' },
  earBtnTextOn: { color: theme.ink, fontWeight: '700' },
  button: { backgroundColor: theme.amber, borderRadius: 13, padding: 16, alignItems: 'center' },
  buttonText: { color: theme.ink, fontWeight: '700' },
  error: { color: '#FCA5A5', fontSize: 13, marginTop: 12, textAlign: 'center' },
});
