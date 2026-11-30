// Cria o grupo interno do TestFlight (com todas as compilações) e coloca o titular da conta como testador.
// Uso: node liberar_teste.mjs <AuthKey.p8> <KeyID> <IssuerID>
import fs from 'node:fs';
import crypto from 'node:crypto';

const [p8, kid, iss] = process.argv.slice(2);
const b64 = (b) => Buffer.from(b).toString('base64url');
const n = Math.floor(Date.now() / 1000);
const h = b64(JSON.stringify({ alg: 'ES256', kid, typ: 'JWT' }));
const c = b64(JSON.stringify({ iss, iat: n, exp: n + 900, aud: 'appstoreconnect-v1' }));
const s = crypto.sign('sha256', Buffer.from(`${h}.${c}`), { key: fs.readFileSync(p8, 'utf8'), dsaEncoding: 'ieee-p1363' }).toString('base64url');
async function asc(caminho, metodo = 'GET', data) {
  const r = await fetch(`https://api.appstoreconnect.apple.com/v1${caminho}`, { method: metodo, headers: { Authorization: `Bearer ${h}.${c}.${s}`, 'Content-Type': 'application/json' }, body: data ? JSON.stringify({ data }) : undefined });
  const j = r.status === 204 ? {} : await r.json().catch(() => ({}));
  if (!r.ok) throw new Error(`${metodo} ${caminho}: ${r.status} ${j.errors?.map((e) => e.detail || e.title).join(' | ') ?? ''}`);
  return j;
}
const titular = (await asc('/users?limit=50')).data.find((u) => u.attributes.roles.includes('ACCOUNT_HOLDER'));
for (const app of ['6841072442', '6841072050']) {
  let g = (await asc(`/betaGroups?filter[app]=${app}`)).data.find((x) => x.attributes.isInternalGroup);
  g ??= (await asc('/betaGroups', 'POST', { type: 'betaGroups', attributes: { name: 'Equipe Vai de 55', isInternalGroup: true, hasAccessToAllBuilds: true }, relationships: { app: { data: { type: 'apps', id: app } } } })).data;
  try {
    await asc('/betaTesters', 'POST', { type: 'betaTesters', attributes: { email: titular.attributes.username, firstName: titular.attributes.firstName, lastName: titular.attributes.lastName }, relationships: { betaGroups: { data: [{ type: 'betaGroups', id: g.id }] } } });
    console.log(app, 'titular adicionado ao grupo interno');
  } catch (e) {
    console.log(app, 'testador:', e.message.replace(titular.attributes.username, '(titular)').slice(0, 250));
  }
  const t = await asc(`/betaGroups/${g.id}/betaTesters`);
  console.log(app, 'testadores no grupo:', t.data.map((x) => `${x.attributes.firstName} ${x.attributes.state ?? ''}`).join(', ') || 'nenhum');
}
