#!/usr/bin/env node
/*
 * Prints do webmail (E-mail Connect, ADR 0720) para a Central de Ajuda.
 *
 * Os blocos ```tela com "sistema: webmail" são tirados aqui, de um webmail LOCAL com caixa fictícia:
 *   bash tools/webmail/teste-local.sh        (em outro terminal; sobe em http://127.0.0.1:8099)
 *   node tools/help/webmail.mjs [--only id1,artigo2] [--strict]
 * Nenhuma caixa real é aberta: o endereço precisa ser 127.0.0.1 ou localhost.
 * Variáveis: HELP_WEBMAIL_URL (padrão http://127.0.0.1:8099), HELP_SCREENS_FILE (JSON do `php tools/help.php screens`).
 *
 * No bloco: "rota:" é o endereço dentro do webmail (ex.: /?_task=addressbook); "sessao: nenhuma" tira o print sem
 * entrar; "tamanho: celular" usa a tela de um iPhone; "antes:" aceita clicar, preencher, esperar e ir, como no apps.mjs.
 */
import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const require = createRequire(import.meta.url);
const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const out = join(root, 'container/web/support/v1/assets/kb');
const base = (process.env.HELP_WEBMAIL_URL || 'http://127.0.0.1:8099').replace(/\/$/, '');
const args = process.argv.slice(2);
const only = (args.find((a, i) => args[i - 1] === '--only') || (args.find((a) => a.startsWith('--only=')) || '').slice(7) || '');
const strict = args.includes('--strict');

if (!['127.0.0.1', 'localhost'].includes(new URL(base).hostname)) {
  console.error('PARE: os prints do webmail saem só do webmail local com caixa fictícia (bash tools/webmail/teste-local.sh).');
  process.exit(1);
}

let chromium;
try {
  ({ chromium } = require('playwright'));
} catch {
  console.error('Playwright não encontrado. Rode: npm --prefix tools/help install && npx --prefix tools/help playwright install chromium');
  process.exit(1);
}

const all = JSON.parse(process.env.HELP_SCREENS_FILE ? readFileSync(process.env.HELP_SCREENS_FILE, 'utf8') : execFileSync('php', ['tools/help.php', 'screens'], { cwd: root, encoding: 'utf8' }));
const screens = all
  .filter((s) => s.options?.sistema === 'webmail')
  .filter((s) => !only || only.split(',').some((key) => key === s.id || key === s.article));
if (!screens.length) {
  console.log('Nenhum print do webmail para gerar.');
  process.exit(0);
}
mkdirSync(out, { recursive: true });

async function login(page) {
  await page.goto(base + '/', { waitUntil: 'networkidle' });
  await page.fill('#rcmloginuser', 'djalma.martins');
  await page.fill('#rcmloginpwd', 'teste123');
  await Promise.all([page.waitForLoadState('networkidle'), page.click('#rcmloginsubmit')]);
  await page.waitForTimeout(1200);
}

async function run(page, step) {
  const [verb, ...rest] = step.split(' ');
  const value = rest.join(' ');
  if (verb === 'clicar') await page.locator(value).first().click();
  else if (verb === 'esperar') await page.waitForTimeout(Math.min(Number(value) || 500, 5000));
  else if (verb === 'preencher') {
    const [selector, text] = value.split('=>').map((s) => s.trim());
    await page.locator(selector).first().fill(text ?? '');
  } else if (verb === 'ir') await page.goto(base + value, { waitUntil: 'networkidle' });
  else throw new Error(`ação desconhecida "${verb}"`);
}

const browser = await chromium.launch({ args: ['--lang=pt-BR'] });
const missing = [];
let written = 0;
for (const screen of screens) {
  const phone = screen.options.tamanho === 'celular';
  const context = await browser.newContext({ viewport: phone ? { width: 390, height: 844 } : { width: 1440, height: 860 }, deviceScaleFactor: 2, isMobile: phone, hasTouch: phone, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo' });
  const page = await context.newPage();
  const file = join(out, `${screen.id}.jpg`);
  try {
    if (screen.options.sessao !== 'nenhuma') await login(page);
    if (screen.route) await page.goto(base + screen.route, { waitUntil: 'networkidle' });
    else if (screen.options.sessao === 'nenhuma') await page.goto(base + '/', { waitUntil: 'networkidle' });
    for (const step of screen.before) await run(page, step);
    await page.waitForTimeout(900);
    await page.addStyleTag({ content: '*{caret-color:transparent!important}' });

    const boxes = [];
    for (const mark of screen.marks) {
      const locator = page.locator(mark.selector).first();
      if (!(await locator.count()) || !(await locator.isVisible())) {
        missing.push(`${screen.id} #${mark.n}: ${mark.selector}`);
        continue;
      }
      const box = await locator.boundingBox();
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
await browser.close();

console.log(`${screens.length} prints do webmail conferidos, ${written} atualizados.`);
if (missing.length) {
  console.error(`${missing.length} problema(s):`);
  for (const item of missing) console.error(`  - ${item}`);
  if (strict) process.exit(1);
}
