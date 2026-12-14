import React from 'react';
import { View } from 'react-native';

// Desenha o QR Code a partir da matriz (true/1 = quadrado escuro), sem depender de biblioteca de imagem.
export default function QrGrade({ matriz, tamanho = 220 }: { matriz: number[][]; tamanho?: number }) {
  const n = matriz.length;
  if (!n) return null;
  const celula = Math.floor(tamanho / n);
  return (
    <View style={{ backgroundColor: '#fff', padding: 8, borderRadius: 8, alignSelf: 'center' }}>
      {matriz.map((linha, y) => (
        <View key={y} style={{ flexDirection: 'row' }}>
          {linha.map((v, x) => (
            <View key={x} style={{ width: celula, height: celula, backgroundColor: v ? '#000' : '#fff' }} />
          ))}
        </View>
      ))}
    </View>
  );
}
