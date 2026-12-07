// Página local com o QR de cada app aberto pelo tools/apps/expo-go-todos.sh (ADR 0789).
// Abre no Mac (para ler o QR com o celular) ou no próprio celular (botão "Abrir no Expo Go" de cada app),
// para trocar de app no Expo Go sem voltar ao Mac. Também confere quando o Metro de cada app está ligado
// e, um app por vez, prepara o pacote JavaScript (o disco do Mac é lento: seis ao mesmo tempo travam tudo).
// Só para o laboratório: mostra apenas os endereços exp:// dos apps, nada do ERP.
//
// Uso: EXPO_GO_APPS='sac|Connect SAC|8082|8091;ponto|Connect Ponto|8086|8095' \
//        node tools/apps/expo-go-pagina.mjs <porta-da-pagina> <ip-do-mac> [ios|android|nao]
import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const pagePort = Number(process.argv[2] || 8089);
const ip = process.argv[3] || '127.0.0.1';
const warmPlatform = ['ios', 'android'].includes(process.argv[4]) ? process.argv[4] : null;
const apps = String(process.env.EXPO_GO_APPS || '')
  .split(';')
  .filter(Boolean)
  .map((item) => {
    const [id, name, metro, bridge] = item.split('|');
    return { id, name, metro: Number(metro), bridge: Number(bridge), url: `exp://${ip}:${metro}`, state: 'ligando', detail: '' };
  });
if (apps.length === 0) {
  console.error('Nenhum app em EXPO_GO_APPS.');
  process.exit(1);
}

// ---------------------------------------------------------------- QR Code
// Usa o gerador que já vem com o Expo (toqr, dependência do @expo/cli) em node_modules dos apps.
let toQR = null;
for (const app of apps) {
  const dir = path.join(root, 'apps', app.id);
  for (const from of [path.join(dir, 'package.json'), path.join(dir, 'node_modules/expo/node_modules/@expo/cli/package.json')]) {
    try {
      toQR = createRequire(from)('toqr').toQR;
      if (typeof toQR === 'function') break;
      toQR = null;
    } catch {}
  }
  if (toQR) break;
}
const qrMatrix = (text) => {
  const data = toQR(text);
  const n = Math.sqrt(data.length) | 0;
  return Array.from({ length: n }, (_, r) => Array.from({ length: n }, (_, c) => data[r * n + c] === 1));
};
const qrSvg = (text) => {
  if (!toQR) return '';
  const m = qrMatrix(text);
  const n = m.length + 8;
  let d = '';
  m.forEach((row, r) => row.forEach((dark, c) => { if (dark) d += `M${c + 4} ${r + 4}h1v1h-1z`; }));
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${n} ${n}" shape-rendering="crispEdges" role="img"><rect width="${n}" height="${n}" fill="#fff"/><path d="${d}" fill="#1d1d1f"/></svg>`;
};
// QR em texto para o Terminal: meio bloco "▀" com a cor de cima na letra e a de baixo no fundo, em preto e
// branco fixos, para ler igual no Terminal claro ou escuro.
const qrText = (text) => {
  if (!toQR) return '';
  const m = qrMatrix(text);
  const n = m.length;
  const at = (r, c) => r >= 0 && r < n && c >= 0 && c < n && m[r][c];
  const lines = [];
  for (let r = -2; r < n + 2; r += 2) {
    let line = '';
    for (let c = -2; c < n + 2; c += 1) {
      line += `\x1b[${at(r, c) ? 30 : 97};${at(r + 1, c) ? 40 : 107}m▀`;
    }
    lines.push(`${line}\x1b[0m`);
  }
  return lines.join('\n');
};

// ---------------------------------------------------------------- Situação de cada app
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const get = (port, pathname, headers = {}, timeoutMs = 5000) =>
  new Promise((resolve, reject) => {
    const req = http.get({ host: '127.0.0.1', port, path: pathname, headers }, (res) => {
      const chunks = [];
      res.on('data', (chunk) => chunks.push(chunk));
      res.on('end', () => resolve({ status: res.statusCode || 0, body: Buffer.concat(chunks).toString('utf8') }));
      res.on('error', reject);
    });
    req.setTimeout(timeoutMs, () => req.destroy(new Error('tempo esgotado')));
    req.on('error', reject);
  });
const metroRunning = async (app) => {
  try {
    const res = await get(app.metro, '/status');
    return res.body.includes('packager-status:running');
  } catch {
    return false;
  }
};
const say = (text) => console.log(`[página] ${text}`);

// Pede o manifesto como o Expo Go pede e baixa o pacote JavaScript uma vez: a primeira abertura no
// celular fica rápida. Um app por vez, na ordem da lista.
const warm = async (app) => {
  const manifest = await get(app.metro, '/', { 'expo-platform': warmPlatform, accept: 'application/expo+json,application/json' }, 120000);
  let bundle = null;
  try {
    const json = JSON.parse(manifest.body);
    bundle = (json.launchAsset && json.launchAsset.url) || json.bundleUrl || null;
  } catch {}
  if (!bundle) throw new Error('o Metro não devolveu o manifesto do app');
  const target = new URL(bundle);
  const res = await get(app.metro, target.pathname + target.search, {}, 20 * 60 * 1000);
  if (res.status !== 200) throw new Error(`o pacote voltou com erro ${res.status} (veja o log do app)`);
  return res.body.length;
};

const watch = async () => {
  for (const app of apps) {
    while (!(await metroRunning(app))) await sleep(2000);
    if (!warmPlatform) {
      app.state = 'pronto';
      say(`${app.name} pronto: ${app.url}`);
      continue;
    }
    app.state = 'preparando';
    const started = Date.now();
    try {
      const size = await warm(app);
      const secs = Math.round((Date.now() - started) / 1000);
      app.state = 'pronto';
      app.detail = `preparado em ${secs} s`;
      say(`${app.name} pronto (${(size / 1048576).toFixed(1)} MB preparados em ${secs} s): ${app.url}`);
    } catch (error) {
      app.state = 'pronto';
      app.detail = 'abre, mas a primeira vez demora';
      say(`${app.name}: não deu para preparar antes (${error.message}). Abre normalmente, só demora mais na primeira vez.`);
    }
  }
  say('Todos os apps prontos. Troque de app pela página ou pelos Recentes do Expo Go.');
  // Depois do preparo, segue olhando se algum Metro caiu.
  for (;;) {
    await sleep(5000);
    for (const app of apps) {
      const up = await metroRunning(app);
      if (!up && app.state !== 'parado') { app.state = 'parado'; app.detail = 'o Metro deste app parou; veja o log'; say(`${app.name}: o Metro parou.`); }
      if (up && app.state === 'parado') { app.state = 'pronto'; app.detail = ''; }
    }
  }
};

// ---------------------------------------------------------------- Página
const esc = (s) => String(s).replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
const page = () => `<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Apps da Connect no Expo Go</title>
<style>
  :root { color-scheme: light; --ouro: #b08d3c; --texto: #1d1d1f; --cinza: #6e6e73; --fundo: #f5f5f7; }
  * { box-sizing: border-box; }
  body { margin: 0; font: 15px/1.45 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: var(--texto); background: var(--fundo); }
  header { padding: 20px 24px 8px; }
  h1 { margin: 0 0 4px; font-size: 22px; }
  header p { margin: 0; color: var(--cinza); }
  main { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 16px; padding: 16px 24px 32px; }
  .app { background: #fff; border-radius: 16px; padding: 16px; box-shadow: 0 1px 3px rgba(0,0,0,.08); display: flex; flex-direction: column; gap: 10px; }
  .app h2 { margin: 0; font-size: 17px; }
  .qr { background: #fff; border-radius: 10px; }
  .qr svg { width: 100%; height: auto; display: block; }
  .estado { font-size: 13px; color: var(--cinza); display: flex; align-items: center; gap: 6px; }
  .ponto { width: 9px; height: 9px; border-radius: 50%; background: #c7c7cc; flex: none; }
  .pronto .ponto { background: #34c759; }
  .preparando .ponto { background: var(--ouro); }
  .parado .ponto { background: #ff3b30; }
  .abrir { display: block; text-align: center; padding: 11px; border-radius: 10px; background: var(--ouro); color: #fff; text-decoration: none; font-weight: 600; }
  code { font-size: 12px; color: var(--cinza); word-break: break-all; }
  @media (max-width: 600px) { .qr { display: none; } main { grid-template-columns: 1fr; padding: 12px; } header { padding: 16px 12px 0; } }
</style>
</head>
<body>
<header>
  <h1>Apps da Connect no Expo Go</h1>
  <p>No Mac: leia o QR com a câmera do celular. No celular: toque em Abrir no Expo Go. Para trocar de app, volte a esta página ou use os Recentes do Expo Go.</p>
</header>
<main>
${apps.map((app) => `  <section class="app ${esc(app.state)}" id="app-${esc(app.id)}">
    <h2>${esc(app.name)}</h2>
    <div class="qr">${qrSvg(app.url)}</div>
    <div class="estado"><span class="ponto"></span><span class="texto">${esc(app.state)}</span></div>
    <a class="abrir" href="${esc(app.url)}">Abrir no Expo Go</a>
    <code>${esc(app.url)}</code>
  </section>`).join('\n')}
</main>
<script>
  const label = { ligando: 'Ligando o Metro…', preparando: 'Preparando o app (a primeira vez demora)…', pronto: 'Pronto', parado: 'Parado' };
  async function refresh() {
    try {
      const list = await (await fetch('/estado.json', { cache: 'no-store' })).json();
      for (const app of list) {
        const el = document.getElementById('app-' + app.id);
        if (!el) continue;
        el.className = 'app ' + app.state;
        el.querySelector('.texto').textContent = (label[app.state] || app.state) + (app.detail ? ' · ' + app.detail : '');
      }
    } catch (e) {
      document.querySelectorAll('.texto').forEach((t) => { t.textContent = 'O comando foi encerrado no Mac'; });
    }
  }
  refresh();
  setInterval(refresh, 3000);
</script>
</body>
</html>`;

const isMain = process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url);
if (isMain) {
  const server = http.createServer((req, res) => {
    const pathname = new URL(req.url || '/', 'http://pagina').pathname;
    if (req.method !== 'GET' && req.method !== 'HEAD') {
      res.writeHead(405).end();
    } else if (pathname === '/') {
      res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' }).end(page());
    } else if (pathname === '/estado.json') {
      res.writeHead(200, { 'Content-Type': 'application/json; charset=utf-8', 'Cache-Control': 'no-store' })
        .end(JSON.stringify(apps.map(({ id, name, url, state, detail }) => ({ id, name, url, state, detail }))));
    } else {
      res.writeHead(404, { 'Content-Type': 'text/plain; charset=utf-8' }).end('Não encontrado');
    }
  });
  server.on('error', (error) => {
    console.error(error && error.code === 'EADDRINUSE'
      ? `A porta ${pagePort} da página já está em uso por outro programa. Rode com PAGINA_PORTA=8189.`
      : `A página não abriu: ${error && error.message}`);
    process.exit(1);
  });
  server.listen(pagePort, '0.0.0.0', () => {
    const url = `http://${ip}:${pagePort}`;
    console.log(`\nPágina com os QR dos apps: ${url}   (no Mac também: http://localhost:${pagePort})`);
    if (toQR) {
      console.log('Para abrir a página no celular, leia este QR com a câmera:\n');
      console.log(qrText(url));
    } else {
      console.log('(Sem o gerador de QR do Expo em node_modules: a página mostra só os botões.)');
    }
    console.log('');
    watch();
  });
}
