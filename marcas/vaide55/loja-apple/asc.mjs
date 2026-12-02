// Consulta e prepara o App Store Connect com a chave de API (o arquivo .p8 fica fora do repositório).
// Uso: node asc.mjs <AuthKey.p8> <KeyID> <IssuerID> [--registrar]
import fs from 'node:fs';
import crypto from 'node:crypto';

const [p8, kid, iss, ...opcoes] = process.argv.slice(2);
if (!p8 || !kid || !iss) throw new Error('uso: node asc.mjs <AuthKey.p8> <KeyID> <IssuerID> [--registrar]');
const b64 = (b) => Buffer.from(b).toString('base64url');
const agora = Math.floor(Date.now() / 1000);
const cabeca = b64(JSON.stringify({ alg: 'ES256', kid, typ: 'JWT' }));
const corpo = b64(JSON.stringify({ iss, iat: agora, exp: agora + 900, aud: 'appstoreconnect-v1' }));
const assinatura = crypto.sign('sha256', Buffer.from(`${cabeca}.${corpo}`), { key: fs.readFileSync(p8, 'utf8'), dsaEncoding: 'ieee-p1363' }).toString('base64url');
const H = { Authorization: `Bearer ${cabeca}.${corpo}.${assinatura}`, 'Content-Type': 'application/json' };

async function asc(caminho, metodo = 'GET', dados) {
  const r = await fetch(`https://api.appstoreconnect.apple.com/v1${caminho}`, { method: metodo, headers: H, body: dados ? JSON.stringify(dados) : undefined });
  const j = await r.json().catch(() => ({}));
  if (!r.ok) throw new Error(`${metodo} ${caminho}: ${r.status} ${j.errors?.map((e) => e.detail || e.title).join(' | ') ?? ''}`);
  return j;
}

const apps = { 'com.vaide55.passageiro': 'Vai de 55 Passageiro', 'com.vaide55.motorista': 'Vai de 55 Motorista' };
const ids = (await asc('/bundleIds?limit=200')).data;
console.log('identificadores na conta:', ids.map((b) => b.attributes.identifier).join(', ') || '(nenhum)');
const lista = (await asc('/apps?limit=200')).data;
console.log('apps na conta:', lista.map((a) => `${a.attributes.name} (${a.attributes.bundleId})`).join(', ') || '(nenhum)');

for (const [identificador, nome] of Object.entries(apps)) {
  let b = ids.find((x) => x.attributes.identifier === identificador);
  if (!b && opcoes.includes('--registrar')) {
    b = (await asc('/bundleIds', 'POST', { data: { type: 'bundleIds', attributes: { identifier: identificador, name: nome, platform: 'IOS' } } })).data;
    console.log('registrado', identificador);
  }
  if (b && opcoes.includes('--registrar')) {
    const caps = (await asc(`/bundleIds/${b.id}/bundleIdCapabilities`)).data.map((c) => c.attributes.capabilityType);
    if (!caps.includes('PUSH_NOTIFICATIONS')) {
      await asc('/bundleIdCapabilities', 'POST', { data: { type: 'bundleIdCapabilities', attributes: { capabilityType: 'PUSH_NOTIFICATIONS' }, relationships: { bundleId: { data: { type: 'bundleIds', id: b.id } } } } });
      console.log('notificações ligadas em', identificador);
    }
  }
  console.log(identificador, b ? 'OK' : 'não registrado', '| app criado:', lista.some((a) => a.attributes.bundleId === identificador) ? 'sim' : 'não');
}
