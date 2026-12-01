// Envia textos, ícone, imagem de destaque e capturas da ficha da loja (não publica versão em nenhuma faixa).
// Uso: node enviar_ficha.mjs <chave-da-conta-de-servico.json>
// Capturas: coloque os PNG em ./<pasta>/telas/ (são enviados em ordem de nome).
import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { fileURLToPath } from 'node:url';

const aqui = path.dirname(fileURLToPath(import.meta.url));
const key = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
const textos = JSON.parse(fs.readFileSync(path.join(aqui, 'textos.json'), 'utf8'));
const b64 = (b) => Buffer.from(b).toString('base64url');
const now = Math.floor(Date.now() / 1000);
const head = b64(JSON.stringify({ alg: 'RS256', typ: 'JWT' }));
const claim = b64(JSON.stringify({ iss: key.client_email, scope: 'https://www.googleapis.com/auth/androidpublisher', aud: 'https://oauth2.googleapis.com/token', iat: now, exp: now + 3000 }));
const sig = crypto.createSign('RSA-SHA256').update(`${head}.${claim}`).sign(key.private_key, 'base64url');
const tok = await (await fetch('https://oauth2.googleapis.com/token', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ grant_type: 'urn:ietf:params:oauth:grant-type:jwt-bearer', assertion: `${head}.${claim}.${sig}` }) }).then((r) => r.json()));
const A = { Authorization: `Bearer ${tok.access_token}` };
const api = 'https://androidpublisher.googleapis.com/androidpublisher/v3/applications';
const up = 'https://androidpublisher.googleapis.com/upload/androidpublisher/v3/applications';

for (const [pkg, t] of Object.entries(textos)) {
  const e = await (await fetch(`${api}/${pkg}/edits`, { method: 'POST', headers: { ...A, 'Content-Type': 'application/json' }, body: '{}' })).json();
  const chama = async (etapa, url, opc) => {
    const r = await fetch(url, opc);
    const j = await r.json().catch(() => ({}));
    if (!r.ok) {
      await fetch(`${api}/${pkg}/edits/${e.id}`, { method: 'DELETE', headers: A });
      throw new Error(`${pkg} ${etapa}: ${r.status} ${j?.error?.message ?? ''}`);
    }
    return j;
  };
  const L = `${api}/${pkg}/edits/${e.id}/listings/pt-BR`;
  await chama('textos', L, { method: 'PUT', headers: { ...A, 'Content-Type': 'application/json' }, body: JSON.stringify({ language: 'pt-BR', title: t.title, shortDescription: t.shortDescription, fullDescription: t.fullDescription }) });
  const dirTelas = path.join(aqui, t.pasta, 'telas');
  const grupos = {
    icon: [path.join(aqui, 'icone-512.png')],
    featureGraphic: [path.join(aqui, t.pasta, 'destaque-1024x500.png')],
    phoneScreenshots: fs.existsSync(dirTelas) ? fs.readdirSync(dirTelas).filter((f) => f.endsWith('.png')).sort().map((f) => path.join(dirTelas, f)) : [],
  };
  for (const [tipo, arquivos] of Object.entries(grupos)) {
    if (!arquivos.length) continue;
    await chama(`limpar ${tipo}`, `${L}/${tipo}`, { method: 'DELETE', headers: A });
    for (const f of arquivos) {
      await chama(`enviar ${path.basename(f)}`, `${up}/${pkg}/edits/${e.id}/listings/pt-BR/${tipo}?uploadType=media`, { method: 'POST', headers: { ...A, 'Content-Type': 'image/png' }, body: fs.readFileSync(f) });
    }
  }
  let r = await fetch(`${api}/${pkg}/edits/${e.id}:commit`, { method: 'POST', headers: A });
  let j = await r.json();
  if (!r.ok && /changesNotSentForReview/i.test(JSON.stringify(j))) {
    r = await fetch(`${api}/${pkg}/edits/${e.id}:commit?changesNotSentForReview=true`, { method: 'POST', headers: A });
    j = await r.json();
  }
  if (!r.ok) throw new Error(`${pkg} confirmação: ${r.status} ${j?.error?.message}`);
  console.log('ficha enviada', pkg, Object.fromEntries(Object.entries(grupos).map(([k, v]) => [k, v.length])));
}
