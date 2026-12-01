#!/usr/bin/env node
/*
 * Passeio de ponta a ponta (ADR 0717): entra com cada papel em cada sistema, abre todas as páginas que
 * o papel alcança e executa as ações de cada uma no navegador:
 *
 * Com E2E_ACOES (padrão admin,morador) o passeio filtra, imprime, clica e grava; nos outros papéis só abre cada
 * página e confere o acesso.
 *
 *   - abrir:     código HTTP, erro do PHP na tela, erro de JavaScript, chamada da página que falhou (4xx/5xx);
 *   - acesso:    página do menu que dá 403, página fora do menu que abre, condomínio não ligado que aparece;
 *   - filtrar:   envia cada formulário GET (filtros e buscas) e confere que a página volta sem erro;
 *   - imprimir:  abre a versão ?imprimir=1 de cada página com botão Imprimir e confere a folha;
 *   - botões:    clica em cada botão e link "#" e confere que algo acontece (abre, muda a tela, chama o servidor);
 *                botão que não faz nada é "só visual";
 *   - salvar:    preenche os campos vazios de cada formulário POST com dados fictícios e uma marca única
 *                (E2E-xxxx), envia e confere que a marca aparece na tela depois de gravar (gravou de verdade);
 *   - demonstração: tela que ainda mostra o modelo com dados inventados ("registros de demonstração").
 *
 * Só roda contra a base fictícia do tools/e2e/seed.php (o passeio grava e clica em tudo). Saída:
 * .local/e2e/<data>/relatorio.md, relatorio.json e prints das falhas.
 *
 * Variáveis: E2E_BASE_URL (http://localhost:8089), E2E_PASSWORD, E2E_PAPEIS (admin,gerente,...),
 * E2E_ACOES (admin = botões e salvar só no Administrador global; todos = em todos os papéis),
 * E2E_LIMITE (páginas por sistema, padrão 400), E2E_PAGINAS (só estas páginas, separadas por vírgula), E2E_ALLOW_REMOTE=1 para endereço que não é localhost.
 */
import { mkdirSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const require = createRequire(import.meta.url);
const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const base = (process.env.E2E_BASE_URL || 'http://localhost:8089').replace(/\/$/, '');
const password = process.env.E2E_PASSWORD || `Ajuda@${new Date().getFullYear()}`;
const limit = Number(process.env.E2E_LIMITE || 400);
const actionsFor = (process.env.E2E_ACOES || 'admin,morador').split(',');
const onlyRoles = (process.env.E2E_PAPEIS || '').split(',').filter(Boolean);
const onlySystems = (process.env.E2E_SISTEMAS || '').split(',').filter(Boolean);

if (!/localhost|127\.0\.0\.1|:\/\/app(:|\/|$)|\.test(:|\/|$)/.test(base) && !process.env.E2E_ALLOW_REMOTE) {
  console.error(`Recusado: ${base} não parece a base fictícia local. O passeio grava e clica em tudo.`);
  process.exit(1);
}

let chromium;
try {
  ({ chromium } = require('playwright'));
} catch {
  console.error('Playwright não encontrado. Rode: npm --prefix tools/e2e install');
  process.exit(1);
}

const stamp = new Date().toISOString().slice(0, 16).replace(/[:T]/g, '-');
const outDir = join(root, '.local', 'e2e', stamp + (process.env.E2E_NOME ? '-' + process.env.E2E_NOME : ''));
mkdirSync(join(outDir, 'prints'), { recursive: true });

const ROLES = [
  { key: 'admin', label: 'Administrador global', email: 'admin@connect.demo', expect: { erp: true, studio: true, helpdesk: true, app: null } },
  { key: 'gerente', label: 'Gerente', email: 'gerente@connect.demo', expect: { erp: true, studio: false, helpdesk: true, app: null } },
  { key: 'auxiliar', label: 'Auxiliar administrativo', email: 'auxiliar@connect.demo', expect: { erp: true, studio: false, helpdesk: true, app: null } },
  { key: 'financeiro', label: 'Financeiro', email: 'financeiro@connect.demo', expect: { erp: true, studio: false, helpdesk: true, app: null } },
  { key: 'operador', label: 'Operador', email: 'operador@connect.demo', expect: { erp: true, studio: false, helpdesk: true, app: null } },
  { key: 'atendente', label: 'Atendente', email: 'atendente@connect.demo', expect: { erp: true, studio: false, helpdesk: true, app: null } },
  { key: 'morador', label: 'Morador', email: 'morador@connect.demo', expect: { erp: false, studio: false, helpdesk: false, app: true } },
  { key: 'imobiliaria', label: 'Imobiliária', email: 'imobiliaria@connect.demo', expect: { erp: true, studio: false, helpdesk: false, app: null } },
].filter((r) => !onlyRoles.length || onlyRoles.includes(r.key));

const SYSTEMS = {
  erp: { label: 'ERP', prefix: '/erp', home: '/erp', login: '/erp/login' },
  studio: { label: 'Studio', prefix: '/studio', home: '/studio', login: '/studio/login' },
  helpdesk: { label: 'Help Desk (SAC)', prefix: '/helpdesk', home: '/helpdesk', login: '/helpdesk/login' },
  app: { label: 'App do morador (web)', prefix: '/app', home: '/app', login: '/app/login' },
};

// Links que o passeio nunca segue: saem da conta, apagam ou mexem na segurança da própria conta.
const SKIP_URL = /\/(sair|logout|logoff)(\/|$|\?)|excluir|delete|remover|destroy|\/ambiente\/|\/seguranca\/2fa|\/login\/2fa|\.(zip|xlsx?|csv|ofx|rem|ret|txt)(\?|$)|\/sw\.js|manifest\.webmanifest/i;
// Formulários e botões que o passeio não envia nem clica, para não estragar a base no meio do caminho.
const DANGER = /excluir|apagar|remover|delete|destroy|sair|logout|bloquear|desativar|cancelar boleto|estornar|revogar|zerar|redefinir senha|trocar senha|alterar senha|2fa|dois fatores|encerrar|desvincular|arquivar|reabrir|baixar todos/i;
const DEMO_TEXT = /registros de demonstração|Detalhe · demonstração|Interface proposta|dados de demonstração|em construção|em breve|não implementad/i;
const PHP_ERROR = /(Fatal error|Parse error|Warning:|Notice:|Deprecated:|Uncaught |Stack trace:|SQLSTATE\[)/;

// Condomínios da base fictícia: a mesma tela em cada condomínio conta uma vez só (o acesso a cada um é conferido à parte).
const SLUGS = (process.env.E2E_SLUGS || 'residencial-jardim-das-acacias,edificio-mirante-do-lago,condominio-parque-das-palmeiras').split(',');
const testedLabels = new Set();

const findings = [];
const summary = {};
function add(kind, severity, role, system, url, detail) {
  const path = url.replace(base, '');
  if (findings.some((f) => f.kind === kind && f.role === role && f.path === path && f.detail === detail)) return;
  findings.push({ kind, severity, role, system, path, detail });
  console.log(`  [${severity}] ${kind} ${role}/${system} ${path} — ${detail}`);
}

const slugify = (s) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
const token = () => 'E2E' + Math.random().toString(36).slice(2, 8).toUpperCase();

async function login(page, system, role) {
  await page.goto(base + system.login, { waitUntil: 'domcontentloaded' });
  if (!(await page.locator('input[name=email]').count())) return true; // já entrou
  await page.fill('input[name=email]', role.email);
  await page.fill('input[name=password]', password);
  await Promise.all([
    page.waitForLoadState('domcontentloaded').catch(() => {}),
    page.locator('form:has(input[name=password]) [type=submit]').first().click(),
  ]);
  await page.waitForURL((u) => !/\/login(\/|$|\?)/.test(u.pathname), { timeout: 15000 }).catch(() => {});
  await page.waitForTimeout(300);
  // Boas-vindas, termos e aceite do app do morador: aceita para seguir.
  for (let i = 0; i < 3 && /boas-vindas|termos|aceite/.test(page.url()); i++) {
    const accept = page.locator('input[type=checkbox]');
    for (let c = 0; c < (await accept.count()); c++) await accept.nth(c).check().catch(() => {});
    await page.locator('form:has(input[type=checkbox]) [type=submit], form:has(input[type=checkbox]) button:not([type=button])').first().click().catch(() => {});
    await page.waitForTimeout(600);
  }
  return !/\/login(\/|$|\?)/.test(page.url());
}

/** Instala o observador de mudanças da tela (para saber se um clique fez alguma coisa). */
async function arm(page) {
  await page.evaluate(() => {
    window.__e2eMut = 0; window.__e2ePrint = 0;
    if (!window.__e2eObs) {
      window.__e2eObs = new MutationObserver((list) => { window.__e2eMut += list.length; });
      window.__e2eObs.observe(document.documentElement, { subtree: true, childList: true, attributes: true, characterData: true });
    }
    window.__e2eMut = 0;
  }).catch(() => {});
}

function watch(page, ctx) {
  // Só o próprio sistema: endereço de fora (ícones de CDN, ViaCEP, mapas) não entra no passeio e não o deixa lento.
  if (!process.env.E2E_EXTERNOS) page.route((u) => !u.href.startsWith(base), (route) => route.abort()).catch(() => {});
  page.on('pageerror', (err) => ctx.jsErrors.push(String(err.message || err).slice(0, 200)));
  page.on('console', (msg) => { if (msg.type() === 'error' && !/favicon|Failed to load resource/.test(msg.text())) ctx.jsErrors.push(msg.text().slice(0, 200)); });
  page.on('response', (res) => {
    const req = res.request();
    const type = req.resourceType();
    if (res.status() >= 400 && ['xhr', 'fetch', 'script', 'stylesheet'].includes(type) && res.url().startsWith(base)) {
      ctx.badCalls.push(`${req.method()} ${res.url().replace(base, '')} → ${res.status()}`);
    }
    ctx.requests++;
  });
  page.on('dialog', (d) => { ctx.dialogs++; d.dismiss().catch(() => {}); });
}

/** Erro do PHP na tela. A tela de logs do Studio mostra, de propósito, os erros registrados: o texto dela não conta. */
function phpError(text, url) {
  return PHP_ERROR.test(text || '') && !/\/system-logs/.test(url);
}

async function visit(page, ctx, url) {
  ctx.jsErrors = []; ctx.badCalls = [];
  let response;
  for (let attempt = 0; ; attempt++) {
    try {
      response = await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 30000 });
      await page.waitForLoadState('networkidle', { timeout: 1500 }).catch(() => {});
      break;
    } catch (e) {
      // Link de download (?baixar=pdf, CSV...): o arquivo veio, a página não muda. Conta como aberto.
      if (/Download is starting/.test(String(e.message))) return { status: 200, text: '', finalUrl: url, denied: false, download: true };
      // Navegação interrompida por um redirecionamento do JavaScript: tenta de novo uma vez.
      if (attempt === 0) { await page.waitForTimeout(800); continue; }
      return { status: 0, error: String(e.message).split('\n')[0] };
    }
  }
  const status = response ? response.status() : 0;
  const text = await page.locator('body').innerText().catch(() => '');
  return { status, text, finalUrl: page.url(), denied: status === 403 || /Erro 403|Acesso negado|Sem permissão para (acessar|abrir)/i.test(text.slice(0, 4000)) };
}

async function links(page, prefix) {
  return page.evaluate(([b, p]) => {
    const out = new Set();
    for (const a of document.querySelectorAll('a[href]')) {
      const href = a.href.split('#')[0];
      if (!href.startsWith(b + p)) continue;
      if (a.closest('[hidden]') && !a.closest('nav, .erp-nav, aside')) continue;
      out.add(href);
    }
    return [...out];
  }, [base, prefix]);
}

async function menuLinks(page, prefix) {
  return page.evaluate(([b, p]) => [...new Set([...document.querySelectorAll('nav a[href], aside a[href], .erp-nav a[href], .sidebar a[href], [class*=menu] a[href], [class*=tabbar] a[href]')]
    .filter((a) => !a.closest('main, [role=main]') || a.closest('[class*=tabbar]'))
    .map((a) => a.href.split('#')[0]).filter((h) => h.startsWith(b + p)))], [base, prefix]);
}

async function shot(page, name) {
  const file = `${name.replace(/[^a-z0-9-]+/gi, '_').slice(0, 90)}.jpg`;
  await page.screenshot({ path: join(outDir, 'prints', file), type: 'jpeg', quality: 60, fullPage: false }).catch(() => {});
  return file;
}

/** Envia os formulários GET (filtros e buscas). */
async function probeFilters(page, ctx, role, sysKey, url) {
  const count = await page.locator('form[method=get i]:visible, form:not([method]):visible').count();
  for (let i = 0; i < Math.min(count, 3); i++) {
    await page.goto(url, { waitUntil: 'domcontentloaded' }).catch(() => {});
    const form = page.locator('form[method=get i]:visible, form:not([method]):visible').nth(i);
    if (!(await form.count())) continue;
    const isSearch = await form.evaluate((f) => !!f.querySelector('input[type=search], input[name=q], input[name=busca], input[name=s]')).catch(() => false);
    if (isSearch) await form.locator('input[type=search], input[name=q], input[name=busca], input[name=s]').first().fill('a').catch(() => {});
    ctx.jsErrors = []; ctx.badCalls = [];
    const before = page.url();
    const res = await Promise.all([
      page.waitForNavigation({ timeout: 8000 }).catch(() => null),
      form.evaluate((f) => (f.requestSubmit ? f.requestSubmit() : f.submit())).catch(() => null),
    ]).then(([r]) => r);
    await page.waitForLoadState('networkidle', { timeout: 1500 }).catch(() => {});
    const st = res ? res.status() : 200;
    const body = await page.locator('body').innerText().catch(() => '');
    if (st >= 500 || phpError(body, page.url())) add('filtro quebrado', 'alta', role.key, sysKey, url, `formulário de filtro ${i + 1} devolveu ${st}${PHP_ERROR.test(body) ? ' com erro do PHP' : ''} (${page.url().replace(base, '')})`);
    else ctx.stats.filters++;
    if (page.url() === before && !res) ctx.stats.filtersClientSide++;
  }
}

/** Abre a versão de impressão quando a página tem Imprimir. */
async function probePrint(page, ctx, role, sysKey, url) {
  const has = await page.locator('a:has-text("Imprimir"), button:has-text("Imprimir"), [data-print], a[href*="imprimir=1"]').count();
  if (!has) return;
  const target = url + (url.includes('?') ? '&' : '?') + 'imprimir=1';
  const r = await visit(page, ctx, target);
  if (r.status >= 400 || phpError(r.text, url)) add('imprimir quebrado', 'alta', role.key, sysKey, url, `?imprimir=1 devolveu ${r.status}`);
  else if ((r.text || '').trim().length < 40) add('imprimir vazio', 'media', role.key, sysKey, url, 'folha de impressão sem conteúdo');
  else ctx.stats.prints++;
}

/** Clica em cada botão que não é envio de formulário e confere se algo acontece. */
async function probeButtons(page, ctx, role, sysKey, url, chromeDone) {
  const selector = 'button:visible:not([type=submit]):not([disabled]), a[href="#"]:visible, a:not([href]):visible[role=button], [role=button]:visible:not(a[href]):not(button)';
  const labels = await page.locator(selector).evaluateAll((els) => els.map((el, i) => ({
    i,
    text: (el.innerText || el.getAttribute('aria-label') || el.title || '').trim().replace(/\s+/g, ' ').slice(0, 60),
    chrome: !!el.closest('.erp-topbar, .erp-nav, header, nav, aside, .erp-sidebar, [class*=topbar], [class*=tabbar]'),
    inForm: !!el.closest('form') && el.type === 'submit',
  }))).catch(() => []);
  let dead = 0; let tested = 0;
  for (const item of labels) {
    if (tested >= 12) break;
    if (item.chrome && chromeDone.has(sysKey)) continue;
    if (DANGER.test(item.text)) continue;
    // Botão com o mesmo texto já testado em outra tela do mesmo sistema (Fechar, Filtros, Limpar...) conta uma vez só.
    const labelKey = `${role.key}:${sysKey}:${item.text}`;
    if (item.text && testedLabels.has(labelKey)) continue;
    testedLabels.add(labelKey);
    if (page.url().split('#')[0] !== url.split('#')[0]) { await page.goto(url, { waitUntil: 'domcontentloaded' }).catch(() => {}); await page.waitForTimeout(300); }
    const el = page.locator(selector).nth(item.i);
    if (!(await el.count()) || !(await el.isVisible().catch(() => false))) continue;
    await arm(page);
    const reqBefore = ctx.requests; const dlgBefore = ctx.dialogs; const urlBefore = page.url();
    const popup = page.context().waitForEvent('page', { timeout: 500 }).catch(() => null);
    // "Escolher arquivos" abre o seletor de arquivos do sistema: conta como ação.
    const chooser = page.waitForEvent('filechooser', { timeout: 500 }).catch(() => null);
    ctx.jsErrors = [];
    // Clique interceptado (um modal aberto pelo botão anterior cobre a tela): não testado, não é "sem ação".
    const blocked = await el.click({ timeout: 2000, noWaitAfter: true }).then(() => false, () => true);
    const [newPage, fileChooser] = await Promise.all([popup, chooser, page.waitForTimeout(500)]);
    if (newPage) await newPage.close().catch(() => {});
    const mut = await page.evaluate(() => (window.__e2eMut || 0) + (window.__e2ePrint || 0)).catch(() => 1);
    const reacted = blocked || mut > 0 || ctx.requests > reqBefore || ctx.dialogs > dlgBefore || page.url() !== urlBefore || !!newPage || !!fileChooser;
    await page.keyboard.press('Escape').catch(() => {});
    tested++;
    if (ctx.jsErrors.length) add('botão com erro', 'alta', role.key, sysKey, url, `"${item.text || 'sem texto'}": ${ctx.jsErrors[0]}`);
    else if (!reacted) { dead++; add('botão sem ação', 'media', role.key, sysKey, url, `"${item.text || 'sem texto'}" não faz nada ao clicar`); }
    await page.keyboard.press('Escape').catch(() => {});
  }
  if (labels.some((l) => l.chrome)) chromeDone.add(sysKey);
  ctx.stats.buttons += tested; ctx.stats.deadButtons += dead;
}

/** Preenche e envia cada formulário POST e confere que a marca única aparece depois de gravar. */
async function probeSaves(page, ctx, role, sysKey, url) {
  const forms = await page.locator('form').evaluateAll((fs) => fs.map((f, i) => ({
    i,
    method: (f.getAttribute('method') || 'get').toLowerCase(),
    action: f.getAttribute('action') || '',
    label: (f.querySelector('[type=submit], button:not([type=button])')?.innerText || f.getAttribute('aria-label') || f.id || '').trim().replace(/\s+/g, ' ').slice(0, 50),
    fields: f.querySelectorAll('input:not([type=hidden]), select, textarea').length,
    login: !!f.querySelector('input[type=password]'),
    chrome: !!f.closest('header, nav, aside, .erp-topbar, .erp-nav, .erp-sidebar, [class*=topbar], [class*=sidebar]'),
    file: !!f.querySelector('input[type=file][required]'),
  }))).catch(() => []);
  for (const f of forms) {
    // Formulários da moldura (troca de condomínio, menu antigo/novo, avisos lidos) não são da tela: ficam de fora.
    if (f.method !== 'post' || f.login || f.chrome || f.fields === 0) continue;
    if (DANGER.test(f.label) || DANGER.test(f.action)) continue;
    await page.goto(url, { waitUntil: 'domcontentloaded' }).catch(() => {});
    await page.waitForLoadState('networkidle', { timeout: 1500 }).catch(() => {});
    const form = page.locator('form').nth(f.i);
    if (!(await form.count())) continue;
    const mark = token();
    const fill = (pass) => form.evaluate((formEl, [mark, pass]) => {
      const today = new Date(); const iso = today.toISOString().slice(0, 10);
      let textMarked = false; let n = 0;
      const set = (el, v) => {
        const proto = el.tagName === 'TEXTAREA' ? HTMLTextAreaElement.prototype : el.tagName === 'SELECT' ? HTMLSelectElement.prototype : HTMLInputElement.prototype;
        Object.getOwnPropertyDescriptor(proto, 'value').set.call(el, v);
        el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true }));
        el.dispatchEvent(new Event('blur', { bubbles: true })); el.dispatchEvent(new FocusEvent('focusout', { bubbles: true }));
        n++;
      };
      const br = today.toLocaleDateString('pt-BR');
      // A marca vai no campo de texto que mais parece o "nome" do registro; se não houver, no primeiro texto com nome.
      const texts = [...formEl.querySelectorAll('input[type=text][name], input:not([type])[name], textarea[name]')].filter((el) => !el.disabled && !el.readOnly);
      const markTarget = texts.find((el) => /nome|name|descri|titulo|title|assunto|subject|object|servi/.test(el.name.toLowerCase()) && !/cpf|cnpj|document|email|phone|telefone|cep/.test(el.name.toLowerCase())) || texts.find((el) => !/cpf|cnpj|document|email|phone|telefone|cep|cents|valor|amount|data|_on$|date|competen/.test(el.name.toLowerCase()));
      for (const el of formEl.querySelectorAll('input:not([type=hidden]):not([type=file]):not([type=submit]):not([type=button]), select, textarea')) {
        if (el.disabled || el.readOnly) continue;
        const type = (el.getAttribute('type') || el.tagName).toLowerCase();
        const name = (el.name || '').toLowerCase();
        const hint = name + ' ' + (el.placeholder || '').toLowerCase() + ' ' + (el.className || '').toLowerCase() + ' ' + (el.dataset.mask || '');
        if (type === 'checkbox' || type === 'radio') {
          if (el.required && !formEl.querySelector(`[name="${CSS.escape(el.name)}"]:checked`)) { el.checked = true; el.dispatchEvent(new Event('change', { bubbles: true })); n++; }
          continue;
        }
        if (el.tagName === 'SELECT') {
          // Condomínio: o de menor número (o 1º da base fictícia, com mais dados); o resto: a primeira opção válida.
          const valid = [...el.options].filter((o) => o.value);
          if (/condominium|condominio/.test(name) && valid.length) { const low = valid.sort((a, b) => Number(a.value) - Number(b.value))[0]; if (el.value !== low.value && pass === 1) set(el, low.value); continue; }
          if (!el.value && valid.length) set(el, valid[0].value);
          continue;
        }
        // Campo visível de um seletor de mês ou data (o valor de verdade fica num campo escondido ao lado).
        if (!el.name) {
          const cls = (el.className || '') + ' ' + (el.id || '');
          if (/month|competen/.test(cls)) set(el, el.value || br.slice(3));
          else if (/date|data|day/.test(cls)) set(el, el.value || br);
          else if (el.required && !el.value) set(el, 'Teste');
          continue;
        }
        if (el === markTarget) { if (!el.value.includes(mark)) set(el, (el.value ? el.value + ' ' : '') + mark); textMarked = true; continue; }
        if (el.value && !(type === 'text' || type === 'textarea') ) continue;
        if (el.value && el.value.length > 0 && !/nome|name|descri|titulo|title|assunto|subject|observa|notes|mensagem|message/.test(name)) continue;
        if (type === 'email' || /e-?mail/.test(name)) set(el, el.value || `e2e.${mark.toLowerCase()}@exemplo.com.br`);
        else if (type === 'date') set(el, el.value || iso);
        else if (type === 'month' || /competen/.test(name)) set(el, el.value || iso.slice(0, 7));
        else if (type === 'time') set(el, el.value || '10:00');
        else if (type === 'number') set(el, el.value || String(Math.max(Number(el.min || 1), 1)));
        else if (type === 'tel' || /telefone|phone|celular|whats/.test(name)) set(el, el.value || '(31) 99876-5432');
        else if (/cpf|document|cnpj/.test(hint)) set(el, el.value || '529.982.247-25');
        else if (/cep|zip/.test(hint)) set(el, el.value || '30130-010');
        else if (/cents|valor|amount|money|preco|price/.test(hint)) set(el, el.value || '123,45');
        else if (/data|_on$|date|vencimento/.test(name)) set(el, el.value || today.toLocaleDateString('pt-BR'));
        else if (/url|link|site/.test(name) || type === 'url') set(el, el.value || 'https://www.exemplo.com.br');
        else if (type === 'color') set(el, el.value || '#123456');
        else if (/plate|placa/.test(name)) set(el, el.value || 'QWE1R23');
        else if (type === 'password') continue;
        else if (!el.value) set(el, 'Teste ' + mark);
      }
      // Campo com formato próprio (pattern) que ficou fora do formato: tenta exemplos comuns.
      for (const el of formEl.querySelectorAll('input[pattern]')) {
        if (!el.value || el.disabled || el.readOnly) continue;
        let re; try { re = new RegExp('^(?:' + el.pattern + ')$'); } catch { continue; }
        if (re.test(el.value)) continue;
        const sample = ['123,45', '1.234,56', 'QWE1R23', '30130-010', '529.982.247-25', '11.222.333/0001-81', '(31) 99876-5432', '10:00', '11/2026', today.toLocaleDateString('pt-BR'), 'A', '1', mark].find((v) => re.test(v));
        if (sample) set(el, sample);
      }
      // Editor de texto (data-moves-editor): o texto fica num contenteditable que regrava a textarea ao enviar.
      for (const ed of formEl.querySelectorAll('[contenteditable=true]')) {
        if (ed.textContent.trim()) continue;
        ed.focus(); ed.innerHTML = '<p>Teste ' + mark + '</p>';
        ed.dispatchEvent(new InputEvent('input', { bubbles: true })); ed.dispatchEvent(new Event('blur', { bubbles: true }));
        n++;
      }
      return { n, textMarked };
    }, [mark, pass]).catch(() => ({ n: 0, textMarked: false }));
    // Duas passadas: escolher o condomínio recarrega listas (plano de contas, unidades) que a segunda passada preenche.
    const first = await fill(1);
    await page.waitForTimeout(900);
    const second = await fill(2);
    const filled = { n: first.n + second.n, textMarked: first.textMarked || second.textMarked };
    if (f.file) { add('salvar não testado', 'baixa', role.key, sysKey, url, `"${f.label}" pede arquivo obrigatório`); continue; }
    // Campos obrigatórios que o preenchimento não conseguiu deixar válidos (o navegador segura o envio).
    const invalid = await form.evaluate((el) => [...el.elements].filter((x) => x.willValidate && !x.checkValidity()).map((x) => x.name || x.id).slice(0, 6)).catch(() => []);
    ctx.jsErrors = []; ctx.badCalls = [];
    const posts = [];
    const replies = [];
    const onResp = (res) => {
      if (!['POST', 'PUT', 'PATCH'].includes(res.request().method()) || !res.url().startsWith(base)) return;
      posts.push(res.status());
      // Mensagem do servidor quando recusa (a API responde JSON com o motivo).
      if (res.status() >= 400 && process.env.E2E_DEBUG) console.log('    recusado:', res.status(), (res.request().postData() || '').slice(0, 700));
      if (res.status() >= 400) replies.push(res.text().then((t) => { try { const j = JSON.parse(t); return j.error?.message || j.message || JSON.stringify(j.errors || j).slice(0, 160); } catch { return ''; } }).catch(() => ''));
    };
    page.on('response', onResp);
    await Promise.all([
      page.waitForNavigation({ timeout: 10000 }).catch(() => null),
      form.evaluate((el) => { const b = el.querySelector('[type=submit], button:not([type=button])'); el.requestSubmit ? el.requestSubmit(b && b.form === el ? b : undefined) : el.submit(); }).catch(() => null),
    ]);
    await page.waitForLoadState('networkidle', { timeout: 1500 }).catch(() => {});
    page.off('response', onResp);
    const body = await page.locator('body').innerText().catch(() => '');
    const where = `"${f.label || 'formulário ' + (f.i + 1)}"`;
    const worst = posts.length ? Math.max(...posts) : 0;
    if (worst >= 500 || phpError(body, url)) {
      add('salvar quebrado', 'alta', role.key, sysKey, url, `${where} devolveu ${worst || 'erro'}${PHP_ERROR.test(body) ? ' com erro do PHP na tela' : ''} (${await shot(page, `salvar-${role.key}-${url.replace(base, '')}`)})`);
      continue;
    }
    if (!posts.length && invalid.length) { add('salvar não testado', 'baixa', role.key, sysKey, url, `${where}: o navegador segurou o envio pelos campos obrigatórios ${invalid.join(', ')} (o passeio não preencheu)`); continue; }
    if (!posts.length) { add('salvar sem envio', 'media', role.key, sysKey, url, `${where}: o botão não enviou nada ao servidor`); continue; }
    // Gravou: a marca voltou na tela, ou o servidor redirecionou com a mensagem de sucesso.
    let saved = (filled.textMarked && body.includes(mark)) || (posts.some((x) => x >= 200 && x < 400) && /com sucesso|foi salv|foi gravad|foi registrad|foi enviad|foi criad/i.test(body));
    if (!saved && filled.textMarked) {
      await page.goto(url, { waitUntil: 'domcontentloaded' }).catch(() => {});
      saved = (await page.locator('body').innerText().catch(() => '')).includes(mark) || (await page.content().catch(() => '')).includes(mark);
    }
    const message = (body.match(/(salv|grav|cadastr|registr|enviad|atualizad|criad|aberto|recebid)[a-zç]*[^.\n]{0,60}/i) || [''])[0];
    const serverSays = (await Promise.all(replies)).filter(Boolean)[0] || '';
    const shown = await page.locator('[role=alert]:visible, .erp-field__error:visible, .erp-alert--danger:visible, .erp-toast--danger:visible, .message.error:visible').first().innerText({ timeout: 500 }).catch(() => '');
    const error = serverSays || shown.trim().slice(0, 120);
    if (process.env.E2E_DEBUG && worst >= 400) await shot(page, `recusado-${url.replace(base, '')}`);
    if (saved) ctx.stats.saved++;
    else if (error && worst >= 400) add('salvar recusado', 'baixa', role.key, sysKey, url, `${where} ${worst}: ${error}`);
    else if (error && !message) add('salvar recusado', 'baixa', role.key, sysKey, url, `${where}: ${error}`);
    else if (!filled.textMarked) ctx.stats.savedNoMark++;
    else { ctx.stats.savedUnconfirmed++; add('salvar sem confirmação', 'baixa', role.key, sysKey, url, `${where} enviou (${worst}) mas a marca não voltou na tela${message ? ` — "${message.trim()}"` : ''}`); }
  }
}

async function runSystem(browser, role, sysKey, adminUrls) {
  const system = SYSTEMS[sysKey];
  const context = await newContext({ viewport: { width: 1360, height: 900 }, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo' });
  const page = await context.newPage();
  page.setDefaultTimeout(8000);
  const ctx = { jsErrors: [], badCalls: [], requests: 0, dialogs: 0, stats: { pages: 0, denied: 0, filters: 0, filtersClientSide: 0, prints: 0, buttons: 0, deadButtons: 0, saved: 0, savedNoMark: 0, savedUnconfirmed: 0 } };
  watch(page, ctx);
  const expected = role.expect[sysKey];
  const ok = await login(page, system, role);
  const home = await visit(page, ctx, base + system.home);
  const finalPath = (home.finalUrl || '').replace(base, '');
  const inside = ok && home.status < 400 && !home.denied && !/\/login(\/|$|\?)/.test(finalPath) && finalPath.startsWith(system.prefix);
  if (expected === false) {
    if (inside) add('acesso indevido', 'alta', role.key, sysKey, system.home, `${role.label} entrou no ${system.label}, e não deveria`);
    else console.log(`  ${role.label} bloqueado no ${system.label} (esperado)`);
    // Mesmo bloqueado na entrada, confere as páginas que o admin abriu: nenhuma pode abrir com dados.
    if (adminUrls) {
      let leaks = 0;
      for (const u of adminUrls.slice(0, 80)) {
        const r = await visit(page, ctx, u);
        const out = r.status >= 300 || r.denied || /\/login(\/|$|\?)/.test(r.finalUrl || '') || r.finalUrl.replace(base, '').split('?')[0] !== u.replace(base, '').split('?')[0];
        if (!out && r.status === 200) { leaks++; add('acesso indevido', 'alta', role.key, sysKey, u, `abriu com ${r.status} para ${role.label}`); }
      }
      if (!leaks) console.log(`  nenhuma das ${Math.min(adminUrls.length, 80)} páginas do ${system.label} abriu para ${role.label}`);
    }
    summary[`${role.key}/${sysKey}`] = { blocked: !inside, ...ctx.stats };
    await context.close();
    return [];
  }
  if (!inside) {
    if (expected) add('não entra', 'alta', role.key, sysKey, system.home, `${role.label} não conseguiu entrar no ${system.label} (${home.status} ${(home.finalUrl || '').replace(base, '')})`);
    summary[`${role.key}/${sysKey}`] = { blocked: true, ...ctx.stats };
    await context.close();
    return [];
  }
  const menu = new Set(await menuLinks(page, system.prefix));
  // E2E_PAGINAS=/erp/financeiro/lancar-despesa,/erp/cadastros/veiculos: só essas páginas (para conferir uma correção).
  const only = (process.env.E2E_PAGINAS || '').split(',').filter((x) => x.startsWith(system.prefix)).map((x) => base + x);
  const queue = only.length ? [...only] : [home.finalUrl.split('#')[0], ...menu];
  const seen = new Set();
  const from = new Map();
  const opened = [];
  const chromeDone = new Set();
  const withActions = actionsFor.includes('todos') || actionsFor.includes(role.key);
  while (queue.length && seen.size < limit) {
    const url = queue.shift();
    const key = SLUGS.reduce((u, slug) => u.replace(`/${slug}/`, '/').replace(new RegExp(`/${slug}$`), ''), url).replace(/\/p\/\d+/, '/p/N').replace(/[?&](editar|id|page|pagina)=\d+/, '?$1=N').replace(/\/\d+(\/|$)/, '/N$1').replace(/=[\d-]+(?=&|$)/g, '=N');
    if (seen.has(key) || SKIP_URL.test(url)) continue;
    seen.add(key);
    const r = await visit(page, ctx, url);
    ctx.stats.pages++;
    if (ctx.stats.pages % 10 === 0) console.log(`  … ${role.label} no ${system.label}: ${ctx.stats.pages} páginas (${url.replace(base, '')})`);
    if (r.download) continue;
    if (r.status === 0) { add('não abre', 'alta', role.key, sysKey, url, r.error); continue; }
    if (r.status >= 500 || phpError(r.text, url)) { add('erro na página', 'alta', role.key, sysKey, url, `HTTP ${r.status}${PHP_ERROR.test(r.text) ? ' — ' + (r.text.match(PHP_ERROR) || [''])[0] : ''} (${await shot(page, `erro-${role.key}-${url.replace(base, '')}`)})`); continue; }
    if (r.status === 404) { add('link quebrado', 'media', role.key, sysKey, url, 'página não encontrada (404)'); continue; }
    if (r.denied) {
      ctx.stats.denied++;
      if (menu.has(url)) add('menu mostra tela proibida', 'media', role.key, sysKey, url, `${role.label} vê no menu, mas a tela dá 403`);
      else if (from.has(url)) add('link para tela proibida', 'baixa', role.key, sysKey, url, `link em ${from.get(url).replace(base, '')}, mas a tela dá 403 para ${role.label}`);
      continue;
    }
    opened.push(url);
    if (ctx.jsErrors.length) add('erro de JavaScript', 'alta', role.key, sysKey, url, ctx.jsErrors[0]);
    for (const call of ctx.badCalls.slice(0, 2)) add('chamada falhou', call.includes('→ 5') ? 'alta' : 'media', role.key, sysKey, url, call);
    if (DEMO_TEXT.test(r.text)) add('só demonstração', 'alta', role.key, sysKey, url, `a tela mostra "${(r.text.match(DEMO_TEXT) || [''])[0]}" (dados inventados, não lê o banco)`);
    // Condomínio não ligado (o 3º da base) não pode aparecer para quem não é Administrador global.
    if (role.key !== 'admin' && sysKey === 'erp' && /Parque das Palmeiras/.test(r.text)) add('outro condomínio visível', 'alta', role.key, sysKey, url, 'mostra o Condomínio Parque das Palmeiras, que não está ligado a esta conta');
    if (!only.length) for (const l of await links(page, system.prefix)) if (!seen.has(l) && queue.length < limit * 3) { queue.push(l); if (!from.has(l)) from.set(l, url); }
    // Filtros, impressão, botões e gravação: nos papéis de E2E_ACOES. Nos outros o passeio só abre cada página e
    // confere o acesso (o que a página faz já foi conferido com o Administrador global).
    const dbg = process.env.E2E_DEBUG ? (m) => console.log(`    ${((Date.now() - started) / 1000).toFixed(1)}s ${m}`) : () => {};
    if (withActions) {
      dbg('filtros ' + url.replace(base, ''));
      await probeFilters(page, ctx, role, sysKey, url);
      dbg('imprimir');
      await page.goto(url, { waitUntil: 'domcontentloaded' }).catch(() => {});
      await probePrint(page, ctx, role, sysKey, url);
      await page.goto(url, { waitUntil: 'domcontentloaded' }).catch(() => {});
      await page.waitForLoadState('networkidle', { timeout: 1500 }).catch(() => {});
      dbg('botões');
      await probeButtons(page, ctx, role, sysKey, url, chromeDone);
      dbg('salvar');
      await probeSaves(page, ctx, role, sysKey, url);
      dbg('fim');
    }
    // A conta pode ter saído no meio (sessão derrubada por algum envio): entra de novo.
    if (/\/login(\/|$|\?)/.test(page.url())) await login(page, system, role);
  }
  summary[`${role.key}/${sysKey}`] = { menu: menu.size, ...ctx.stats };
  console.log(`  ${role.label} no ${system.label}: ${ctx.stats.pages} páginas, ${ctx.stats.denied} com 403, ${ctx.stats.saved} gravações confirmadas`);
  await context.close();
  return opened;
}

/** Isolamento: condomínio não ligado pelo endereço direto. */
async function isolation(browser, role, opened) {
  const context = await newContext();
  const page = await context.newPage();
  const ctx = { jsErrors: [], badCalls: [], requests: 0, dialogs: 0 };
  watch(page, ctx);
  await login(page, SYSTEMS.erp, role);
  const other = slugify('Condomínio Parque das Palmeiras');
  for (const u of opened.filter((x) => /\/erp\/(cadastros|condominios|financeiro|operacional)\//.test(x)).slice(0, 15)) {
    const path = u.replace(base + '/erp', '').replace(/^\/[a-z0-9-]+(?=\/(cadastros|condominios|financeiro|operacional)\/)/, '');
    const r = await visit(page, ctx, `${base}/erp/${other}${path}`);
    if (r.status === 200 && /Parque das Palmeiras/.test(r.text || '') && !r.denied) add('outro condomínio visível', 'alta', role.key, 'erp', `/erp/${other}${path}`, 'abriu o condomínio não ligado pelo endereço direto');
  }
  await context.close();
}

/** Site e Central de Ajuda, sem login. */
async function publicSite(browser, withActions) {
  const context = await newContext({ viewport: { width: 1360, height: 900 }, locale: 'pt-BR' });
  const page = await context.newPage();
  const ctx = { jsErrors: [], badCalls: [], requests: 0, dialogs: 0, stats: { pages: 0, denied: 0, filters: 0, filtersClientSide: 0, prints: 0, buttons: 0, deadButtons: 0, saved: 0, savedNoMark: 0, savedUnconfirmed: 0 } };
  watch(page, ctx);
  const role = { key: 'visitante', label: 'Visitante do site' };
  const first = await visit(page, ctx, base + '/');
  if (first.status >= 400) add('erro na página', 'alta', 'visitante', 'site', '/', `HTTP ${first.status}`);
  const banner = await page.locator('text=/cookies/i').count();
  if (!banner) add('LGPD', 'alta', 'visitante', 'site', '/', 'não aparece o aviso de cookies na primeira visita');
  const queue = [base + '/', base + '/suporte', base + '/politica-de-privacidade', base + '/termos-de-uso', base + '/solicite-sua-proposta', base + '/artigos'];
  const seen = new Set(); const chromeDone = new Set();
  while (queue.length && seen.size < 120) {
    const url = queue.shift();
    if (seen.has(url) || SKIP_URL.test(url) || /\/(erp|studio|helpdesk|app)(\/|$)/.test(url.replace(base, ''))) continue;
    seen.add(url);
    const sys = url.includes('/suporte') ? 'central-de-ajuda' : 'site';
    const r = await visit(page, ctx, url);
    ctx.stats.pages++;
    if (r.status >= 500 || PHP_ERROR.test(r.text || '')) { add('erro na página', 'alta', 'visitante', sys, url, `HTTP ${r.status}`); continue; }
    if (r.status === 404) { add('link quebrado', 'media', 'visitante', sys, url, '404'); continue; }
    if (ctx.jsErrors.length) add('erro de JavaScript', 'alta', 'visitante', sys, url, ctx.jsErrors[0]);
    for (const l of await links(page, '')) if (!seen.has(l) && l.startsWith(base)) queue.push(l);
    if (withActions) {
      await probeButtons(page, ctx, role, sys, url, chromeDone);
      if (/solicite-sua-proposta|\/suporte\/?$/.test(url)) await probeSaves(page, ctx, role, sys, url);
    }
  }
  summary['visitante/site'] = ctx.stats;
  await context.close();
}

/**
 * API dos aplicativos de celular (morador, SAC e Meu Dia), sem navegador: entra com o token de cada um, abre as
 * listas e faz o caminho de um chamado de ponta a ponta: o morador abre pelo app, a atendente vê no SAC e responde, e
 * a resposta chega ao morador.
 */
async function apiFlows() {
  const api = base + '/api/v1';
  const call = async (method, path, token, body) => {
    try {
      const res = await fetch(api + path, { method, headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...(token ? { Authorization: 'Bearer ' + token } : {}) }, body: body ? JSON.stringify(body) : undefined });
      const text = await res.text();
      let json = null; try { json = JSON.parse(text); } catch { /* não é JSON */ }
      return { status: res.status, json, text };
    } catch (e) { return { status: 0, json: null, text: String(e.message) }; }
  };
  const stats = { calls: 0, ok: 0 };
  const check = (r, role, sys, path, expect = [200]) => {
    stats.calls++;
    if (expect.includes(r.status)) { stats.ok++; return true; }
    add(r.status >= 500 || r.status === 0 ? 'API quebrada' : 'API recusou', r.status >= 500 || r.status === 0 ? 'alta' : 'media', role, sys, '/api/v1' + path, `${r.status}${r.json?.error?.message ? ' — ' + r.json.error.message : ''}`);
    return false;
  };
  const session = async (kind, email) => {
    const r = await call('POST', kind === 'resident' ? '/resident/app-sessions' : '/team/app-sessions', null, { login: email, password, device_name: 'Passeio E2E' });
    return { status: r.status, token: r.json?.data?.token || null, json: r.json };
  };

  // Morador no app de celular.
  const resident = await session('resident', 'morador@connect.demo');
  if (!resident.token) add('API quebrada', 'alta', 'morador', 'app-celular', '/api/v1/resident/app-sessions', `não entrou (${resident.status})`);
  else {
    for (const path of ['/resident/me', '/resident/summary', '/resident/charges', '/resident/notifications', '/resident/announcements', '/resident/reservations', '/resident/common-areas',
      '/resident/tickets', '/resident/deliveries', '/resident/visits', '/resident/documents', '/resident/assemblies', '/resident/accountability', '/resident/certificates', '/resident/unit/residents', '/resident/privacy']) {
      check(await call('GET', path, resident.token), 'morador', 'app-celular', path, [200, 403]);
    }
  }
  // Cada papel da equipe nos apps SAC e Meu Dia; morador e imobiliária não entram.
  const team = {};
  for (const role of ROLES) {
    const s = await session('team', role.email);
    const staff = ['admin', 'gerente', 'auxiliar', 'financeiro', 'operador', 'atendente'].includes(role.key);
    stats.calls++;
    if (staff && !s.token) { add('API recusou', 'alta', role.key, 'apps-equipe', '/api/v1/team/app-sessions', `${role.label} não entrou nos apps da equipe (${s.status})`); continue; }
    if (!staff && s.token) { add('acesso indevido', 'alta', role.key, 'apps-equipe', '/api/v1/team/app-sessions', `${role.label} entrou nos apps da equipe`); continue; }
    stats.ok++;
    if (!s.token) continue;
    team[role.key] = s.token;
    for (const path of ['/team/me', '/sac/summary', '/sac/options', '/sac/tickets?view=all', '/my-day', '/my-day/overdue']) check(await call('GET', path, s.token), role.key, 'apps-equipe', path);
  }
  // Chamado de ponta a ponta.
  const desk = team.atendente || team.admin;
  if (resident.token && desk) {
    const mark = token();
    const opened = await call('POST', '/resident/tickets', resident.token, { subject: `Lâmpada queimada no hall ${mark}`, description: 'A lâmpada do hall do bloco A está queimada desde ontem à noite.', kind: 'chamado' });
    const id = opened.json?.data?.id;
    if (!check(opened, 'morador', 'app-celular', '/resident/tickets', [201]) || !id) return stats;
    const list = await call('GET', '/sac/tickets?view=all', desk);
    const seen = (list.json?.data || []).some((t) => t.id === id);
    if (!seen) add('chamado não chegou', 'alta', 'atendente', 'apps-equipe', '/api/v1/sac/tickets', `o chamado ${opened.json.data.number} aberto pelo morador não aparece no SAC`);
    const answer = await call('POST', `/sac/tickets/${id}/answers`, desk, { message: `Olá! A equipe troca a lâmpada hoje à tarde. ${mark}-RESPOSTA` });
    check(answer, 'atendente', 'apps-equipe', `/sac/tickets/${id}/answers`, [200, 201]);
    const back = await call('GET', `/resident/tickets/${id}`, resident.token);
    if (!JSON.stringify(back.json || {}).includes(`${mark}-RESPOSTA`)) add('resposta não chegou', 'alta', 'morador', 'app-celular', `/api/v1/resident/tickets/${id}`, 'a resposta da atendente não aparece no chamado do morador');
    else { stats.flow = 'ok'; console.log(`  chamado ${opened.json.data.number}: morador abriu, SAC viu e respondeu, morador recebeu a resposta`); }
  }
  return stats;
}

/** window.print() abre a janela de impressão (que o navegador sem tela não mostra): conta como ação do botão. */
async function newContext(options = {}) {
  const context = await browser.newContext(options);
  await context.addInitScript(() => { window.print = () => { window.__e2ePrint = (window.__e2ePrint || 0) + 1; }; });
  return context;
}

const browser = await chromium.launch(process.env.E2E_CHROMIUM ? { executablePath: process.env.E2E_CHROMIUM } : {});
const started = Date.now();
const adminOpened = {};
for (const role of ROLES) {
  console.log(`== ${role.label} (${role.email})`);
  for (const sysKey of Object.keys(SYSTEMS)) {
    if (onlySystems.length && !onlySystems.includes(sysKey)) continue;
    if (role.expect[sysKey] === null) continue;
    const opened = await runSystem(browser, role, sysKey, adminOpened[sysKey]);
    if (role.key === 'admin') adminOpened[sysKey] = opened;
    if (sysKey === 'erp' && role.key !== 'admin' && role.key !== 'morador' && opened.length) await isolation(browser, role, opened);
  }
}
if (!onlySystems.length || onlySystems.includes('api')) {
  console.log('== API dos aplicativos de celular (morador, SAC e Meu Dia)');
  summary['api/apps'] = await apiFlows();
}
if (!onlySystems.length || onlySystems.includes('site')) {
  console.log('== Visitante (site e Central de Ajuda)');
  await publicSite(browser, actionsFor.includes('todos') || actionsFor.includes('admin'));
}
await browser.close();

const order = { alta: 0, media: 1, baixa: 2 };
findings.sort((a, b) => order[a.severity] - order[b.severity] || a.kind.localeCompare(b.kind) || a.path.localeCompare(b.path));
writeFileSync(join(outDir, 'relatorio.json'), JSON.stringify({ base, started: new Date(started).toISOString(), minutes: Math.round((Date.now() - started) / 60000), summary, findings }, null, 2));
const lines = [`# Passeio de ponta a ponta — ${new Date().toLocaleString('pt-BR')}`, '', `Base: ${base} · ${Math.round((Date.now() - started) / 60000)} min`, '', '## Resumo por papel e sistema', '', '| Papel/sistema | Páginas | 403 | Filtros | Impressões | Botões testados | Botões sem ação | Gravações confirmadas |', '|---|---|---|---|---|---|---|---|'];
for (const [k, s] of Object.entries(summary)) if (k === 'api/apps') lines.push(`| ${k} | ${s.calls} chamadas | — | — | — | — | — | ${s.ok} certas${s.flow ? ', chamado de ponta a ponta ok' : ''} |`); else lines.push(`| ${k}${s.blocked ? ' (bloqueado)' : ''} | ${s.pages} | ${s.denied} | ${s.filters} | ${s.prints} | ${s.buttons} | ${s.deadButtons} | ${s.saved} |`);
lines.push('', `## Achados (${findings.length})`, '', '| Gravidade | Tipo | Papel | Sistema | Página | Detalhe |', '|---|---|---|---|---|---|');
for (const f of findings) lines.push(`| ${f.severity} | ${f.kind} | ${f.role} | ${f.system} | ${f.path} | ${f.detail.replace(/\|/g, '/')} |`);
writeFileSync(join(outDir, 'relatorio.md'), lines.join('\n') + '\n');
const high = findings.filter((f) => f.severity === 'alta').length;
console.log(`\nRelatório: ${join(outDir, 'relatorio.md')}\n${findings.length} achados (${high} de gravidade alta).`);
process.exit(high ? 1 : 0);
