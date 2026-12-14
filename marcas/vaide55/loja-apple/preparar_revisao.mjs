// Direitos autorais, categorias à parte (enviar_textos), classificação etária, contato da revisão,
// preço grátis, países (Brasil) e contato na Google Play. Não envia nada para revisão.
// Uso: DEMO_CODIGO=<código fixo do passageiro de demonstração> node preparar_revisao.mjs <AuthKey.p8> <KeyID> <IssuerID> <chave-google.json>
import fs from 'node:fs';
import crypto from 'node:crypto';

const [p8, kid, iss, chaveGoogle] = process.argv.slice(2);
if (!process.env.DEMO_CODIGO) throw new Error('defina DEMO_CODIGO (não é gravado em arquivo)');
const CONTATO = { nome: 'Wanderley', sobrenome: 'Ribeiro Jr', email: 'wanderleyjr.2929@gmail.com', telefone: '+55 51 99205-3162' };
const SITE = 'https://vaide55.com.br/';
const APPS = [
  { id: '6841072442', pacote: 'com.vaide55.passageiro', demo: { demoAccountRequired: true, demoAccountName: '51900000001', demoAccountPassword: process.env.DEMO_CODIGO },
    notas: 'Ride-hailing app for Encantado region, southern Brazil. Rides are real-world transportation services, paid outside Apple In-App Purchase (Pix, card or cash to the driver).\nSign in: tap "Já tenho conta", type the demo phone (user name), tap "Primeiro acesso ou esqueci a senha" and enter the demo code (password).\nAccount deletion: tab "Ajuda" > "Excluir minha conta".\nTo see prices, set the location near Encantado, RS (-29.2369, -51.8697).' },
  { id: '6841072050', pacote: 'com.vaide55.motorista', demo: null,
    notas: 'App for approved drivers. Sign in with the demo phone and password.\nBackground location: only while the driver is ONLINE (switch on the main screen), to receive nearby ride requests and show the passenger the driver\'s position. It stops when the driver goes offline or signs out. An in-app disclosure is shown before the system prompt.\nAccount deletion: "Ajuda e suporte" > "Excluir minha conta".' },
];
const b64 = (b) => Buffer.from(b).toString('base64url');
const token = () => {
  const n = Math.floor(Date.now() / 1000);
  const h = b64(JSON.stringify({ alg: 'ES256', kid, typ: 'JWT' }));
  const c = b64(JSON.stringify({ iss, iat: n, exp: n + 900, aud: 'appstoreconnect-v1' }));
  return `${h}.${c}.${crypto.sign('sha256', Buffer.from(`${h}.${c}`), { key: fs.readFileSync(p8, 'utf8'), dsaEncoding: 'ieee-p1363' }).toString('base64url')}`;
};
async function asc(caminho, metodo = 'GET', corpo) {
  const url = caminho.startsWith('http') ? caminho : `https://api.appstoreconnect.apple.com/v1${caminho}`;
  const r = await fetch(url, { method: metodo, headers: { Authorization: `Bearer ${token()}`, 'Content-Type': 'application/json' }, body: corpo ? JSON.stringify(corpo) : undefined });
  const j = r.status === 204 ? {} : await r.json().catch(() => ({}));
  if (!r.ok) throw new Error(`${metodo} ${caminho}: ${r.status} ${j.errors?.map((e) => `${e.detail || e.title} ${e.source?.pointer ?? ''}`).join(' | ') ?? ''}`);
  return j;
}
const tenta = async (nome, f) => { try { await f(); console.log('  ok  ', nome); } catch (e) { console.log('  FALHOU', nome, '->', e.message.slice(0, 600)); } };

const k = JSON.parse(fs.readFileSync(chaveGoogle, 'utf8'));
const n = Math.floor(Date.now() / 1000);
const h = b64(JSON.stringify({ alg: 'RS256', typ: 'JWT' }));
const c = b64(JSON.stringify({ iss: k.client_email, scope: 'https://www.googleapis.com/auth/androidpublisher', aud: 'https://oauth2.googleapis.com/token', iat: n, exp: n + 3000 }));
const sig = crypto.createSign('RSA-SHA256').update(`${h}.${c}`).sign(k.private_key, 'base64url');
const google = await (await fetch('https://oauth2.googleapis.com/token', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ grant_type: 'urn:ietf:params:oauth:grant-type:jwt-bearer', assertion: `${h}.${c}.${sig}` }) })).json();

for (const app of APPS) {
  console.log('==', app.pacote);
  const versao = (await asc(`/apps/${app.id}/appStoreVersions?filter[platform]=IOS`)).data[0];
  await tenta('direitos autorais', () => asc(`/appStoreVersions/${versao.id}`, 'PATCH', { data: { type: 'appStoreVersions', id: versao.id, attributes: { copyright: '2026 Vai de 55', releaseType: 'MANUAL' } } }));

  await tenta('classificação etária', async () => {
    const info = (await asc(`/apps/${app.id}/appInfos`)).data[0];
    const d = (await asc(`/appInfos/${info.id}/ageRatingDeclaration`)).data;
    const NIVEL = ['alcoholTobaccoOrDrugUseOrReferences', 'contests', 'gamblingSimulated', 'horrorOrFearThemes', 'matureOrSuggestiveThemes', 'medicalOrTreatmentInformation', 'profanityOrCrudeHumor', 'sexualContentGraphicAndNudity', 'sexualContentOrNudity', 'violenceCartoonOrFantasy', 'violenceRealistic', 'violenceRealisticProlongedGraphicOrSadistic', 'gunsOrOtherWeapons'];
    const SIMNAO = ['gambling', 'unrestrictedWebAccess', 'advertising', 'lootBox', 'messagingAndChat', 'parentalControls', 'ageAssurance', 'userGeneratedContent', 'healthOrWellnessTopics', 'socialMedia'];
    const attrs = {};
    for (const q of NIVEL) if (q in d.attributes) attrs[q] = 'NONE';
    for (const q of SIMNAO) if (q in d.attributes || q === 'socialMedia') attrs[q] = false;
    await asc(`/ageRatingDeclarations/${d.id}`, 'PATCH', { data: { type: 'ageRatingDeclarations', id: d.id, attributes: attrs } });
  });

  await tenta('contato e notas para a revisão', async () => {
    const attributes = { contactFirstName: CONTATO.nome, contactLastName: CONTATO.sobrenome, contactPhone: CONTATO.telefone, contactEmail: CONTATO.email, notes: app.notas, ...(app.demo ?? { demoAccountRequired: false }) };
    const atual = (await asc(`/appStoreVersions/${versao.id}/appStoreReviewDetail`).catch(() => ({}))).data;
    if (atual) await asc(`/appStoreReviewDetails/${atual.id}`, 'PATCH', { data: { type: 'appStoreReviewDetails', id: atual.id, attributes } });
    else await asc('/appStoreReviewDetails', 'POST', { data: { type: 'appStoreReviewDetails', attributes, relationships: { appStoreVersion: { data: { type: 'appStoreVersions', id: versao.id } } } } });
  });

  await tenta('preço grátis', async () => {
    const pontos = (await asc(`/apps/${app.id}/appPricePoints?filter[territory]=BRA&limit=5`)).data;
    const gratis = pontos.find((p) => Number(p.attributes.customerPrice) === 0);
    if (!gratis) throw new Error('não achei o preço zero');
    await asc('/appPriceSchedules', 'POST', {
      data: { type: 'appPriceSchedules', relationships: { app: { data: { type: 'apps', id: app.id } }, baseTerritory: { data: { type: 'territories', id: 'BRA' } }, manualPrices: { data: [{ type: 'appPrices', id: '${p}' }] } } },
      included: [{ type: 'appPrices', id: '${p}', attributes: { startDate: null }, relationships: { appPricePoint: { data: { type: 'appPricePoints', id: gratis.id } } } }],
    });
  });

  await tenta('disponível só no Brasil', async () => {
    const ja = await asc(`/apps/${app.id}/appAvailabilityV2`).catch(() => null);
    if (ja?.data) return console.log('       (disponibilidade já definida)');
    const territorios = (await asc('/territories?limit=200')).data;
    await asc('https://api.appstoreconnect.apple.com/v2/appAvailabilities', 'POST', {
      data: { type: 'appAvailabilities', attributes: { availableInNewTerritories: false }, relationships: { app: { data: { type: 'apps', id: app.id } }, territoryAvailabilities: { data: territorios.map((t) => ({ type: 'territoryAvailabilities', id: `\${${t.id}}` })) } } },
      included: territorios.map((t) => ({ type: 'territoryAvailabilities', id: `\${${t.id}}`, attributes: { available: t.id === 'BRA' }, relationships: { territory: { data: { type: 'territories', id: t.id } } } })),
    });
  });

  await tenta('Google Play: contato do app', async () => {
    const A = { Authorization: `Bearer ${google.access_token}`, 'Content-Type': 'application/json' };
    const api = `https://androidpublisher.googleapis.com/androidpublisher/v3/applications/${app.pacote}`;
    const e = await (await fetch(`${api}/edits`, { method: 'POST', headers: A, body: '{}' })).json();
    let r = await fetch(`${api}/edits/${e.id}/details`, { method: 'PATCH', headers: A, body: JSON.stringify({ contactEmail: CONTATO.email, contactPhone: '+5551992053162', contactWebsite: SITE, defaultLanguage: 'pt-BR' }) });
    if (!r.ok) throw new Error((await r.json()).error?.message);
    r = await fetch(`${api}/edits/${e.id}:commit`, { method: 'POST', headers: A });
    if (!r.ok) throw new Error((await r.json()).error?.message);
  });
}
