#!/usr/bin/env node
/*
 * Prints dos apps de celular para a Central de Ajuda (ADR 0714).
 *
 * Os blocos ```tela com "app: <nome>" (morador, portaria, ponto, leituras, meu-dia, sac) são tirados aqui, não no
 * shots.mjs: o app é exportado para a web pelo Expo (tools/help/apps.sh faz isso), servido por um servidor local e
 * aberto no Chromium em tamanho de celular. Nenhum servidor do Connect é chamado: toda chamada para /api/v1 é
 * respondida pelos dados fictícios de tools/help/apps/<app>.mjs (prédios e pessoas de Minas Gerais, inventados).
 *
 * Uso: node tools/help/apps.mjs [--only id1,artigo2] [--strict]
 * Variáveis: HELP_APPS_DIST (padrão .local/help/apps; uma pasta por app com o export da web),
 * HELP_SCREENS_FILE (JSON do `php tools/help.php screens`, quando o PHP não está à mão).
 *
 * No bloco: "rota:" é o caminho dentro do app (ex.: /chamados/12); "antes:" aceita clicar, preencher, rolar e
 * esperar, como no shots.mjs; marcações usam seletores do Playwright (text=..., [aria-label="..."]).
 */
import { execFileSync } from 'node:child_process';
import { createServer } from 'node:http';
import { existsSync, mkdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, extname, join, normalize } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const require = createRequire(import.meta.url);
const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const out = join(root, 'container/web/support/v1/assets/kb');
const dist = process.env.HELP_APPS_DIST || join(root, '.local/help/apps');
const args = process.argv.slice(2);
const only = (args.find((a, i) => args[i - 1] === '--only') || (args.find((a) => a.startsWith('--only=')) || '').slice(7) || '');
const strict = args.includes('--strict');

let chromium;
try {
  ({ chromium } = require('playwright'));
} catch {
  console.error('Playwright não encontrado. Rode: npm --prefix tools/help install && npx --prefix tools/help playwright install chromium');
  process.exit(1);
}

const all = JSON.parse(process.env.HELP_SCREENS_FILE ? readFileSync(process.env.HELP_SCREENS_FILE, 'utf8') : execFileSync('php', ['tools/help.php', 'screens'], { cwd: root, encoding: 'utf8' }));
const screens = all
  .filter((s) => s.options?.app && s.options?.sistema !== 'webmail')
  .filter((s) => !only || only.split(',').some((key) => key === s.id || key === s.article || key === s.options.app));
if (!screens.length) {
  console.log('Nenhum print de app para gerar.');
  process.exit(0);
}
mkdirSync(out, { recursive: true });

const types = { '.html': 'text/html; charset=utf-8', '.js': 'text/javascript', '.css': 'text/css', '.json': 'application/json', '.png': 'image/png', '.jpg': 'image/jpeg', '.svg': 'image/svg+xml', '.ttf': 'font/ttf', '.woff': 'font/woff', '.woff2': 'font/woff2', '.ico': 'image/x-icon', '.mp4': 'video/mp4' };

/** Servidor estático do export, com volta para o index.html (as rotas do expo-router são do lado do navegador). */
function serve(folder) {
  return new Promise((resolve) => {
    const server = createServer((req, res) => {
      const path = decodeURIComponent(new URL(req.url, 'http://x').pathname);
      let file = normalize(join(folder, path));
      if (!file.startsWith(folder)) { res.writeHead(403).end(); return; }
      const candidates = [file, file + '.html', join(file, 'index.html'), join(folder, 'index.html')];
      file = candidates.find((f) => existsSync(f) && statSync(f).isFile());
      res.writeHead(200, { 'Content-Type': types[extname(file)] || 'application/octet-stream' });
      res.end(readFileSync(file));
    });
    server.listen(0, '127.0.0.1', () => resolve(server));
  });
}

function locate(page, selector) {
  return page.locator(selector).first();
}

async function run(page, step) {
  const [verb, ...rest] = step.split(' ');
  const value = rest.join(' ');
  if (verb === 'clicar') await locate(page, value).click();
  else if (verb === 'esperar') await page.waitForTimeout(Math.min(Number(value) || 500, 5000));
  else if (verb === 'rolar') await locate(page, value).scrollIntoViewIfNeeded();
  else if (verb === 'preencher') {
    const [selector, text] = value.split('=>').map((s) => s.trim());
    await locate(page, selector).fill(text ?? '');
  } else if (verb === 'ir') await go(page, value);
  else throw new Error(`ação desconhecida "${verb}"`);
}

/** Troca de tela sem recarregar (o token do app fica na memória, na web). */
async function go(page, path) {
  await page.evaluate((p) => {
    window.history.pushState({}, '', p);
    window.dispatchEvent(new PopStateEvent('popstate', { state: {} }));
  }, path);
  await page.waitForTimeout(900);
}

const browser = await chromium.launch({ args: ['--lang=pt-BR'] });
const missing = [];
let written = 0;
const byApp = new Map();
for (const screen of screens) {
  if (!byApp.has(screen.options.app)) byApp.set(screen.options.app, []);
  byApp.get(screen.options.app).push(screen);
}

for (const [app, list] of byApp) {
  const folder = join(dist, app);
  if (!existsSync(join(folder, 'index.html'))) {
    console.error(`Falta o export do app ${app} em ${folder} (rode bash tools/help/apps.sh).`);
    missing.push(`${app}: sem export`);
    continue;
  }
  const fixtures = (await import(pathToFileURL(join(root, 'tools/help/apps', `${app}.mjs`)).href)).default;
  const server = await serve(folder);
  const base = `http://127.0.0.1:${server.address().port}`;

  for (const screen of list) {
    // Tablet da portaria: "tamanho: tablet" (deitado); o padrão é um iPhone em pé.
    const tablet = screen.options.tamanho === 'tablet';
    const viewport = tablet ? { width: 1180, height: 820 } : { width: 390, height: 844 };
    const context = await browser.newContext({ viewport, deviceScaleFactor: 2, isMobile: !tablet, hasTouch: true, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo', geolocation: { latitude: -19.9386, longitude: -43.9343 }, permissions: ['geolocation'] });
    // Hora fixa: os prints não mudam a cada dia (29/11/2026, 9h12 em Belo Horizonte; o fixture pode trocar em "now").
    await context.addInitScript((now) => {
      const fixed = new Date(now).getTime();
      const RealDate = Date;
      const start = RealDate.now();
      // eslint-disable-next-line no-global-assign
      Date = class extends RealDate {
        constructor(...a) { super(...(a.length ? a : [fixed + (RealDate.now() - start)])); }
        static now() { return fixed + (RealDate.now() - start); }
      };
      try { localStorage.clear(); } catch { /* sem storage */ }
    }, fixtures.now || '2026-11-29T09:12:00-03:00');
    const state = { ...(fixtures.state ? structuredClone(fixtures.state) : {}), screen: screen.id, options: screen.options };
    await context.route(/\/api\/v1\//, async (route) => {
      const request = route.request();
      const url = new URL(request.url());
      const path = url.pathname.replace(/^.*\/api\/v1/, '');
      const key = `${request.method()} ${path}`;
      const handler = fixtures.routes.find(([pattern]) => (pattern instanceof RegExp ? pattern.test(key) : pattern === key));
      if (!handler) {
        console.warn(`  sem dado fictício para ${key} (${screen.id})`);
        await route.fulfill({ status: 404, contentType: 'application/json', body: JSON.stringify({ error: { code: 'not_found', message: 'Não encontrado.' } }) });
        return;
      }
      let body = handler[1];
      if (typeof body === 'function') body = await body({ url, path, key, state, body: request.postData() });
      const status = body?.__status || 200;
      if (body?.__status) delete body.__status;
      await route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body?.__raw ? body.__raw : { data: body }) });
    });
    // Fotos e anexos do app (miniaturas): imagem cinza neutra, sem buscar nada fora.
    await context.route(/\/(?:storage|media|photos?)\//, (route) => route.fulfill({ status: 200, contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="200"><rect width="200" height="200" fill="#d8e2dd"/></svg>' }));
    const page = await context.newPage();
    const file = join(out, `${screen.id}.jpg`);
    try {
      await page.goto(base + (fixtures.start || '/'), { waitUntil: 'networkidle' });
      await page.waitForTimeout(2600); // abertura animada
      if (screen.options.sessao !== 'nenhuma' && fixtures.login) await fixtures.login(page, state);
      if (screen.route && screen.route !== (fixtures.start || '/')) await go(page, screen.route);
      for (const step of screen.before) await run(page, step);
      await page.waitForTimeout(700);
      await page.addStyleTag({ content: '*{caret-color:transparent!important}' });

      const boxes = [];
      for (const mark of screen.marks) {
        const locator = locate(page, mark.selector);
        if (!(await locator.count()) || !(await locator.isVisible())) {
          missing.push(`${screen.id} #${mark.n}: ${mark.selector}`);
          continue;
        }
        // Texto dentro de um botão ou linha tocável: a marcação abraça o botão inteiro.
        const box = await locator.evaluate((el) => {
          const target = el.closest('[role="button"],[role="link"],[role="tab"],[role="switch"],[role="radio"],[role="checkbox"],[tabindex="0"],button,a,input,textarea') || el;
          const r = target.getBoundingClientRect();
          return { x: r.left, y: r.top, width: r.width, height: r.height };
        });
        if (box && box.width > 0) boxes.push({ n: mark.n, ...box });
      }
      await page.evaluate((boxes) => {
        const layer = document.createElement('div');
        layer.style.cssText = 'position:fixed;left:0;top:0;width:0;height:0;pointer-events:none;z-index:2147483646';
        for (const b of boxes) {
          const pad = 4;
          const ring = document.createElement('div');
          ring.style.cssText = `position:absolute;left:${b.x - pad}px;top:${b.y - pad}px;width:${b.width + pad * 2}px;height:${b.height + pad * 2}px;border:3px solid #c5a131;border-radius:12px;box-shadow:0 0 0 4px rgba(197,161,49,.28)`;
          const badge = document.createElement('div');
          badge.textContent = String(b.n);
          badge.style.cssText = `position:absolute;left:${Math.min(window.innerWidth - 30, b.x + b.width - 8)}px;top:${Math.max(2, b.y - pad - 12)}px;width:26px;height:26px;border-radius:50%;background:#0d2e27;color:#f4d77a;border:2px solid #c5a131;font:800 13px/22px Inter,system-ui,sans-serif;text-align:center;box-shadow:0 3px 8px rgba(0,0,0,.25)`;
          layer.append(ring, badge);
        }
        document.body.append(layer);
      }, boxes);
      const buffer = await page.screenshot({ type: 'jpeg', quality: 78 });
      if (!existsSync(file) || !readFileSync(file).equals(buffer)) {
        writeFileSync(file, buffer);
        written++;
        console.log(`print ${screen.id} (${screen.article})`);
      }
    } catch (error) {
      missing.push(`${screen.id}: ${error.message.split('\n')[0]}`);
    } finally {
      await context.close();
    }
  }
  server.close();
}
await browser.close();

console.log(`${screens.length} prints de app conferidos, ${written} atualizados.`);
if (missing.length) {
  console.error(`${missing.length} problema(s):`);
  for (const item of missing) console.error(`  - ${item}`);
  if (strict) process.exit(1);
}
