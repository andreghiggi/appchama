// Preenche nome, subtítulo, descrição, palavras-chave, texto promocional, categorias e textos do TestFlight.
// Não envia nada para revisão. Uso: node enviar_textos.mjs <AuthKey.p8> <KeyID> <IssuerID>
import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { fileURLToPath } from 'node:url';

const [p8, kid, iss] = process.argv.slice(2);
const aqui = path.dirname(fileURLToPath(import.meta.url));
const play = JSON.parse(fs.readFileSync(path.join(aqui, '..', 'loja', 'textos.json'), 'utf8'));
const b64 = (b) => Buffer.from(b).toString('base64url');
const token = () => {
  const n = Math.floor(Date.now() / 1000);
  const h = b64(JSON.stringify({ alg: 'ES256', kid, typ: 'JWT' }));
  const c = b64(JSON.stringify({ iss, iat: n, exp: n + 900, aud: 'appstoreconnect-v1' }));
  return `${h}.${c}.${crypto.sign('sha256', Buffer.from(`${h}.${c}`), { key: fs.readFileSync(p8, 'utf8'), dsaEncoding: 'ieee-p1363' }).toString('base64url')}`;
};
async function asc(caminho, metodo = 'GET', data) {
  const r = await fetch(`https://api.appstoreconnect.apple.com/v1${caminho}`, { method: metodo, headers: { Authorization: `Bearer ${token()}`, 'Content-Type': 'application/json' }, body: data ? JSON.stringify({ data }) : undefined });
  const j = r.status === 204 ? {} : await r.json().catch(() => ({}));
  if (!r.ok) throw new Error(`${metodo} ${caminho}: ${r.status} ${j.errors?.map((e) => `${e.detail || e.title} ${e.source?.pointer ?? ''}`).join(' | ') ?? ''}`);
  return j;
}
const tenta = async (nome, f) => { try { await f(); console.log('  ok  ', nome); } catch (e) { console.log('  FALHOU', nome, '->', e.message.slice(0, 300)); } };

const SITE = 'https://vaide55.com.br/';
const APPS = {
  '6841072442': {
    pacote: 'com.vaide55.passageiro', subtitulo: 'Viu passar? Só chamar!',
    chaves: 'corrida,motorista,carro,transporte,Encantado,Muçum,Roca Sales,Guaporé,viagem,chamar',
    promo: 'Peça sua corrida em Encantado e região. Veja o valor antes, acompanhe o motorista no mapa e pague por Pix, cartão ou direto.',
    teste: 'Teste o pedido de corrida em Encantado e região: entrar, escolher o destino, ver o valor, acompanhar o motorista e pagar. Veja também Ajuda e a exclusão de conta.',
  },
  '6841072050': {
    pacote: 'com.vaide55.motorista', subtitulo: 'Para quem dirige',
    chaves: 'motorista,corrida,ganhos,dirigir,transporte,Encantado,Muçum,Roca Sales,Guaporé',
    promo: 'Receba corridas perto de você, veja o valor antes de aceitar e acompanhe seus ganhos.',
    teste: 'Teste o app do motorista: entrar, ficar online, receber e concluir uma corrida, carteira e Ajuda. Confira a localização com a tela bloqueada.',
  },
};

for (const [id, a] of Object.entries(APPS)) {
  console.log('==', a.pacote);
  const infos = (await asc(`/apps/${id}/appInfos`)).data;
  const info = infos.find((i) => i.attributes.state !== 'READY_FOR_DISTRIBUTION') ?? infos[0];
  await tenta('categorias (Viagens e Navegação)', () => asc(`/appInfos/${info.id}`, 'PATCH', { type: 'appInfos', id: info.id, relationships: { primaryCategory: { data: { type: 'appCategories', id: 'TRAVEL' } }, secondaryCategory: { data: { type: 'appCategories', id: 'NAVIGATION' } } } }));
  for (const l of (await asc(`/appInfos/${info.id}/appInfoLocalizations`)).data.filter((x) => x.attributes.locale === 'pt-BR')) {
    await tenta('subtítulo e endereço de privacidade', () => asc(`/appInfoLocalizations/${l.id}`, 'PATCH', { type: 'appInfoLocalizations', id: l.id, attributes: { subtitle: a.subtitulo, privacyPolicyUrl: `${SITE}privacidade/` } }));
  }
  const versao = (await asc(`/apps/${id}/appStoreVersions?filter[platform]=IOS`)).data[0];
  const descricao = play[a.pacote].fullDescription.replace('vaide55.com.br/excluir-conta', 'vaide55.com.br/excluir-conta/');
  for (const l of (await asc(`/appStoreVersions/${versao.id}/appStoreVersionLocalizations`)).data.filter((x) => x.attributes.locale === 'pt-BR')) {
    await tenta(`descrição, palavras-chave e promoção (versão ${versao.attributes.versionString})`, () => asc(`/appStoreVersionLocalizations/${l.id}`, 'PATCH', { type: 'appStoreVersionLocalizations', id: l.id, attributes: { description: descricao, keywords: a.chaves, promotionalText: a.promo, supportUrl: SITE, marketingUrl: SITE } }));
  }
  const beta = (await asc(`/apps/${id}/betaAppLocalizations`)).data.find((x) => x.attributes.locale === 'pt-BR');
  await tenta('textos do TestFlight', () => beta
    ? asc(`/betaAppLocalizations/${beta.id}`, 'PATCH', { type: 'betaAppLocalizations', id: beta.id, attributes: { description: a.teste } })
    : asc('/betaAppLocalizations', 'POST', { type: 'betaAppLocalizations', attributes: { locale: 'pt-BR', description: a.teste }, relationships: { app: { data: { type: 'apps', id } } } }));
}
