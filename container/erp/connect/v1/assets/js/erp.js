/*
 * Connect ERP v1 — comportamentos de interface compartilhados (sem dependências).
 * Nada aqui grava dados: ações de negócio sem backend usam data-erp-pending e só avisam.
 */
(function () {
  'use strict';

  var storage = {
    get: function (key) { try { return window.localStorage.getItem(key); } catch (e) { return null; } },
    set: function (key, value) { try { window.localStorage.setItem(key, value); } catch (e) { /* modo privado */ } }
  };
  var $ = function (selector, root) { return (root || document).querySelector(selector); };
  var $$ = function (selector, root) { return Array.prototype.slice.call((root || document).querySelectorAll(selector)); };
  var mobile = window.matchMedia('(max-width: 900px)');

  /* Dica nos botões só de ícone (06/12/2026, ADR 0765) ---------------------
   * Quem nunca usou o sistema precisa saber o que cada lápis, olho ou lixeira faz: todo botão ou link que só tem
   * ícone ganha a dica (title) do próprio aria-label, inclusive os que aparecem depois (modais, listas por API). */
  var hintIconOnly = function (root) {
    var scope = root && root.querySelectorAll ? root : document;
    var targets = $$('a, button, summary', scope);
    if (scope.matches && scope.matches('a, button, summary')) targets.push(scope);
    targets.forEach(function (el) {
      if (el.hasAttribute('title') || !el.querySelector('svg')) return;
      if ((el.textContent || '').trim() !== '') return;
      var label = el.getAttribute('aria-label');
      if (label) el.setAttribute('title', label.trim());
    });
  };
  hintIconOnly(document);
  if ('MutationObserver' in window && document.body) {
    new MutationObserver(function (changes) {
      changes.forEach(function (change) {
        Array.prototype.forEach.call(change.addedNodes, function (node) { if (node.nodeType === 1) hintIconOnly(node); });
      });
    }).observe(document.body, { childList: true, subtree: true });
  }

  /* Avisos (ADR 0120) ------------------------------------------------------
   * Cartões no canto superior direito: sucesso, alerta, erro e informação, com título, mensagem e X.
   * No sucesso, a marca da Connect se apaga, vira uma bolinha e desenha o check, uma vez só.
   * Somem sozinhos (o tempo para enquanto o mouse está em cima), com o X ou com Esc. */
  var NOTICE_ICONS = {
    success: '<svg viewBox="0 0 120 120" width="30" height="30" aria-hidden="true" focusable="false"><mask id="erp-done-mask" maskUnits="userSpaceOnUse" x="0" y="0" width="120" height="120"><path fill="none" stroke="#fff" stroke-width="17" stroke-linecap="butt" stroke-linejoin="miter" stroke-miterlimit="4" stroke-dasharray="210.0 210.0" stroke-dashoffset="420.0" d="M55.5 9.0L55.9 26.6 52.0 27.4 48.2 28.7 44.7 30.6 41.4 32.8 38.5 35.5 35.9 38.6 33.8 41.9 32.2 45.6 31.0 49.4 30.4 53.3 30.3 57.3 30.8 61.2 31.7 65.1 33.2 68.8 35.1 72.3 37.5 75.4 40.3 78.3 43.1 81.1 45.9 83.9 48.7 86.7 51.6 89.6 54.4 92.4 57.2 95.2 60.0 98.0 62.9 95.1 65.7 92.3 68.6 89.4 71.4 86.6 74.3 83.7 77.1 80.9 80.0 78.0 82.8 75.1 85.2 71.8 87.1 68.2 88.5 64.5 89.4 60.5 89.7 56.5 89.5 52.5 88.7 48.5 87.5 44.7 85.7 41.0 83.4 37.7 80.7 34.7 77.6 32.1 74.2 29.9 70.5 28.2 66.7 27.1 62.7 26.4"><animate attributeName="stroke-dashoffset" begin="0.2s" dur="0.7s" fill="freeze" from="420.0" to="222.0" calcMode="spline" keyTimes="0;1" keySplines=".45 0 .55 1"/></path></mask><g transform="translate(60 60)"><g><animateTransform attributeName="transform" type="scale" begin="1.53s" dur=".4s" fill="freeze" values="1;1.1;1" keyTimes="0;.45;1" calcMode="spline" keySplines=".3 0 .4 1;.5 0 .4 1"/><g transform="translate(-60 -60)"><g mask="url(#erp-done-mask)"><path fill="currentColor" transform="translate(60 56) scale(.72) translate(-52.9 -61.7)" d="M42.6,10.8C18.9,15.6,1.1,36.6,1.1,61.7c0,14,5.5,26.7,14.5,36l37.5,37.6l37.5-37.6c9-9.3,14.5-22,14.5-36c0-27.5-21.4-50.1-48.5-51.9v20.4c0,0,0,0,0.1,0h-0.1v10.5l6.1-9.2c12.5,4,21.5,15.8,21.5,29.6c0,8.4-3.3,16-8.7,21.6l0,0l-22.5,22.5L30.6,82.7l0,0C25.3,77.1,22,69.5,22,61.1c0-16,12.1-29.2,27.6-30.9V9.8c0,0,0,0,0,0V0.3L42.6,10.8L42.6,10.8z"/><set attributeName="visibility" to="hidden" begin="0.9s" fill="freeze"/></g><circle r="7.5" fill="currentColor" visibility="hidden"><set attributeName="visibility" to="visible" begin="0.9s" fill="freeze"/><animateMotion begin="0.9s" dur="0.32s" fill="freeze" path="M68.6 27.6Q49.3 13.6 30 64" calcMode="spline" keyPoints="0;1" keyTimes="0;1" keySplines=".5 0 .9 .55"/><set attributeName="visibility" to="hidden" begin="1.27s" fill="freeze"/></circle><path fill="none" stroke="currentColor" stroke-width="15" stroke-linecap="round" stroke-linejoin="round" visibility="hidden" stroke-dasharray="91.9 91.9" stroke-dashoffset="91.4" d="M30.0 64.0L30.9 64.9 31.8 65.8 32.8 66.8 33.7 67.7 34.6 68.6 35.5 69.5 36.4 70.4 37.3 71.3 38.2 72.2 39.2 73.2 40.1 74.1 41.0 75.0 41.9 75.9 42.8 76.8 43.8 77.8 44.7 78.7 45.6 79.6 46.5 80.5 47.4 81.4 48.3 82.3 49.2 83.2 50.2 84.2 51.1 85.1 52.0 86.0 53.8 84.2 55.5 82.3 57.2 80.5 59.0 78.7 60.8 76.8 62.5 75.0 64.2 73.2 66.0 71.3 67.8 69.5 69.5 67.7 71.2 65.8 73.0 64.0 74.8 62.2 76.5 60.3 78.2 58.5 80.0 56.7 81.8 54.8 83.5 53.0 85.2 51.2 87.0 49.3 88.8 47.5 90.5 45.7 92.2 43.8 94.0 42.0"><set attributeName="visibility" to="visible" begin="1.22s" fill="freeze"/><animate attributeName="stroke-dashoffset" begin="1.22s" dur="0.36s" fill="freeze" from="91.4" to="0" calcMode="spline" keyTimes="0;1" keySplines=".3 0 .2 1"/></path></g></g></g></svg>',
    warning: '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><path d="M12 7.5v6" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"/><circle cx="12" cy="17.4" r="1.6" fill="currentColor"/></svg>',
    error: '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><path d="M7.5 7.5l9 9M16.5 7.5l-9 9" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"/></svg>',
    info: '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><circle cx="12" cy="6.8" r="1.6" fill="currentColor"/><path d="M12 10.8v7" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"/></svg>'
  };
  var NOTICE_TITLES = { success: 'Sucesso!', warning: 'Atenção!', error: 'Erro!', info: 'Informação' };
  var NOTICE_SECONDS = { success: 4.5, info: 6, warning: 8, error: 9 };
  var DONE_SECONDS = 2;
  var noticeSeq = 0;
  var STATIC_CHECK = '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><path d="M6.5 12.5l3.6 3.5 7.4-7.6" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
  var noticeTone = function (tone) {
    if (tone === 'danger' || tone === 'error') return 'error';
    if (tone === 'success' || tone === 'warning') return tone;
    return 'info';
  };
  // Os avisos ficam na camada do topo (popover): reabrir o popover depois de uma modal o põe acima dela.
  function raiseNotices() {
    var region = $('[data-erp-toasts]');
    if (!region || typeof region.showPopover !== 'function') return;
    if (!region.hasAttribute('popover')) region.setAttribute('popover', 'manual');
    try {
      if (region.matches(':popover-open')) region.hidePopover();
      region.showPopover();
    } catch (e) { /* navegador sem popover: fica o z-index 99999 */ }
  }
  function notify(message, tone, options) {
    var region = $('[data-erp-toasts]');
    if (!region || !message) return;
    raiseNotices();
    var kind = noticeTone(tone);
    var animated = kind === 'success' && !(options && options.quiet);
    var item = document.createElement('div');
    item.className = 'erp-notice erp-notice--' + kind;
    item.setAttribute('role', kind === 'error' || kind === 'warning' ? 'alert' : 'status');
    var icon = document.createElement('span');
    icon.className = 'erp-notice__icon';
    // Cada aviso de sucesso ganha a própria máscara: dois ao mesmo tempo não dividem a animação.
    icon.innerHTML = kind === 'success' && !animated ? STATIC_CHECK : NOTICE_ICONS[kind].replace(/erp-done-mask/g, 'erp-done-mask-' + (++noticeSeq));
    var body = document.createElement('div');
    body.className = 'erp-notice__body';
    var title = document.createElement('strong');
    title.textContent = (options && options.title) || NOTICE_TITLES[kind];
    var text = document.createElement('p');
    text.textContent = message;
    body.appendChild(title);
    body.appendChild(text);
    var close = document.createElement('button');
    close.type = 'button';
    close.className = 'erp-notice__close';
    close.setAttribute('aria-label', 'Fechar aviso');
    close.innerHTML = NOTICE_ICONS.error;
    item.appendChild(icon);
    item.appendChild(body);
    item.appendChild(close);

    var closed = false;
    var timer = null;
    var dismiss = function () {
      if (closed) return;
      closed = true;
      window.clearTimeout(timer);
      item.classList.add('erp-notice--leaving');
      window.setTimeout(function () { if (item.parentNode) item.parentNode.removeChild(item); }, 260);
    };
    var wait = function () {
      window.clearTimeout(timer);
      timer = window.setTimeout(dismiss, ((options && options.seconds) || NOTICE_SECONDS[kind]) * 1000);
    };
    close.addEventListener('click', dismiss);
    item.addEventListener('mouseenter', function () { window.clearTimeout(timer); });
    item.addEventListener('mouseleave', wait);
    item._erpDismiss = dismiss;
    // Mais de três avisos ao mesmo tempo: o mais antigo sai.
    var open = $$('.erp-notice:not(.erp-notice--leaving)', region);
    if (open.length >= 3 && open[0]._erpDismiss) open[0]._erpDismiss();
    region.appendChild(item);

    var svg = $('svg', icon);
    if (animated && svg && svg.pauseAnimations && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      svg.pauseAnimations();
      svg.setCurrentTime(DONE_SECONDS);
    }
    wait();
  }
  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape') return;
    var open = $$('[data-erp-toasts] .erp-notice:not(.erp-notice--leaving)');
    if (open.length && open[open.length - 1]._erpDismiss) open[open.length - 1]._erpDismiss();
  });
  function toast(message, tone, options) { notify(message, tone, options); }
  function done(message) { notify(message, 'success'); }
  // Mensagens do servidor (flash depois de salvar, de excluir ou de um erro) viram avisos no canto.
  // Sem JavaScript, a faixa no topo da página continua aparecendo.
  // Vale também para páginas que imprimem o flash no próprio conteúdo (Message::render marca com data-notice).
  $$('.erp-flash .message, .erp-main .message[data-notice]').forEach(function (flash) {
    var box = flash.parentNode;
    var kind = ['success', 'warning', 'error', 'info'].filter(function (name) { return flash.classList.contains(name); })[0] || 'info';
    var flashText = flash.textContent.replace(/\s+/g, ' ').trim();
    box.removeChild(flash);
    if (box.classList.contains('erp-flash') && !box.textContent.trim() && box.parentNode) box.parentNode.removeChild(box);
    notify(flashText, kind);
  });
  window.ErpUI = { toast: toast, done: done };

  /* Modais do sistema no lugar de alert, confirm e prompt do navegador (ADR 0316) ---------
   * Toda pergunta e todo recado do ERP abrem uma modal no visual do sistema, que diz o que está
   * acontecendo, o que vai acontecer e se dá para desfazer. Nada aqui chama window.alert/confirm/prompt.
   *   ErpUI.confirm({ title, message, undo: true|false, undoText, confirmLabel, cancelLabel, tone }) → Promise<boolean>
   *   ErpUI.alert({ title, message, tone }) → Promise
   *   ErpUI.copy(label, value) → mostra o texto selecionado para copiar, quando a área de transferência falha.
   * Os avisos do canto (flash e toast) ficam acima das modais (popover na camada do topo, z-index 99999). */
  var ASK_ICONS = {
    danger: NOTICE_ICONS.warning,
    warning: NOTICE_ICONS.warning,
    primary: NOTICE_ICONS.info,
    info: NOTICE_ICONS.info,
    success: STATIC_CHECK
  };
  var UNDO_ICONS = {
    yes: '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M9 14 4 9l5-5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    no: '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><rect x="5" y="11" width="14" height="10" rx="2" fill="none" stroke="currentColor" stroke-width="2.2"/><path d="M8 11V7a4 4 0 0 1 8 0v4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>'
  };
  var askSeq = 0;
  var openAsk = function (options) {
    var o = options || {};
    var tone = ['danger', 'warning', 'primary', 'info', 'success'].indexOf(o.tone) >= 0 ? o.tone : 'primary';
    var id = 'erp-ask-' + (++askSeq);
    var dialog = document.createElement('dialog');
    dialog.className = 'erp-modal erp-ask erp-ask--' + tone;
    dialog.setAttribute('aria-labelledby', id + '-title');
    dialog.setAttribute('aria-describedby', id + '-text');
    var head = document.createElement('div');
    head.className = 'erp-ask__head';
    var badge = document.createElement('span');
    badge.className = 'erp-ask__icon';
    badge.innerHTML = ASK_ICONS[tone];
    var title = document.createElement('h2');
    title.id = id + '-title';
    title.textContent = o.title || 'Confirme';
    head.appendChild(badge);
    head.appendChild(title);
    var body = document.createElement('div');
    body.className = 'erp-ask__body';
    body.id = id + '-text';
    String(o.message || '').split(/\n+/).forEach(function (line) {
      if (!line.trim()) return;
      var p = document.createElement('p');
      p.textContent = line.trim();
      body.appendChild(p);
    });
    if (o.field) body.appendChild(o.field);
    if (o.undo === true || o.undo === false) {
      var undo = document.createElement('div');
      undo.className = 'erp-ask__undo erp-ask__undo--' + (o.undo ? 'yes' : 'no');
      undo.innerHTML = UNDO_ICONS[o.undo ? 'yes' : 'no'];
      var undoText = document.createElement('span');
      var strong = document.createElement('strong');
      strong.textContent = o.undo ? 'Dá para desfazer.' : 'Não dá para desfazer.';
      undoText.appendChild(strong);
      if (o.undoText) undoText.appendChild(document.createTextNode(' ' + o.undoText));
      undo.appendChild(undoText);
      body.appendChild(undo);
    }
    var foot = document.createElement('div');
    foot.className = 'erp-modal__foot';
    var cancel = null;
    if (o.cancelLabel !== false) {
      cancel = document.createElement('button');
      cancel.type = 'button';
      cancel.className = 'erp-btn';
      cancel.textContent = o.cancelLabel || 'Voltar';
      foot.appendChild(cancel);
    }
    var ok = document.createElement('button');
    ok.type = 'button';
    ok.className = 'erp-btn ' + (tone === 'danger' ? 'erp-btn--danger' : 'erp-btn--primary');
    ok.textContent = o.confirmLabel || 'Confirmar';
    foot.appendChild(ok);
    dialog.appendChild(head);
    dialog.appendChild(body);
    dialog.appendChild(foot);
    document.body.appendChild(dialog);

    var back = document.activeElement;
    return new Promise(function (resolve) {
      var answer = false;
      var finish = function (value) { answer = value; if (dialog.open) dialog.close(); };
      ok.addEventListener('click', function () { finish(true); });
      if (cancel) cancel.addEventListener('click', function () { finish(false); });
      dialog.addEventListener('click', function (event) { if (event.target === dialog && cancel) finish(false); });
      dialog.addEventListener('close', function () {
        if (dialog.parentNode) dialog.parentNode.removeChild(dialog);
        if (back && typeof back.focus === 'function' && document.contains(back)) back.focus();
        resolve(answer);
      });
      if (typeof dialog.showModal === 'function') dialog.showModal(); else dialog.setAttribute('open', '');
      raiseNotices();
      // Ação que não dá para desfazer começa com o foco em Voltar: um Enter distraído não confirma.
      var first = o.focus || (tone === 'danger' && cancel ? cancel : ok);
      first.focus();
    });
  };
  // "Cancelar o boleto 12? A conta continua em aberto." → título "Cancelar o boleto 12?" e o resto como explicação.
  var splitQuestion = function (question) {
    var text = String(question || '').trim();
    var at = text.indexOf('? ');
    return at > 0 ? { title: text.slice(0, at + 1), message: text.slice(at + 2) } : { title: text, message: '' };
  };
  var confirmDialog = function (options) {
    var o = typeof options === 'string' ? splitQuestion(options) : (options || {});
    return openAsk(o);
  };
  var alertDialog = function (message, options) {
    var o = typeof message === 'string' ? Object.assign({ message: message }, options || {}) : (message || {});
    return openAsk({ title: o.title || 'Atenção', message: o.message, tone: o.tone || 'warning', confirmLabel: o.confirmLabel || 'Entendi', cancelLabel: false }).then(function () {});
  };
  var copyDialog = function (label, value) {
    var field = document.createElement('input');
    field.type = 'text';
    field.readOnly = true;
    field.className = 'erp-input erp-ask__copy';
    field.value = value;
    field.setAttribute('aria-label', label);
    field.addEventListener('focus', function () { field.select(); });
    return openAsk({ title: 'Copiar ' + label, message: 'O navegador não deixou copiar sozinho. O texto já está selecionado: use Ctrl+C (no Mac, Cmd+C) e depois Fechar.',
      tone: 'info', field: field, focus: field, confirmLabel: 'Fechar', cancelLabel: false }).then(function () {});
  };
  // Lê data-confirm (ou data-erp-confirm) e os complementos data-confirm-title, -undo ("sim"/"nao"), -undo-text, -action e -tone.
  var askFrom = function (element, attribute) {
    var question = element.getAttribute(attribute);
    if (!question) return Promise.resolve(true);
    var o = splitQuestion(question);
    var read = function (name) { return element.getAttribute('data-confirm-' + name); };
    var undo = read('undo');
    if (read('title')) { o.message = question; o.title = read('title'); }
    if (undo === 'sim' || undo === 'nao') o.undo = undo === 'sim';
    if (read('undo-text')) o.undoText = read('undo-text');
    o.confirmLabel = read('action') || (element.tagName === 'BUTTON' && element.textContent.trim()) || 'Confirmar';
    o.tone = read('tone') || (o.undo === false ? 'danger' : 'primary');
    return openAsk(o);
  };
  window.ErpUI.confirm = confirmDialog;
  window.ErpUI.alert = alertDialog;
  window.ErpUI.copy = copyDialog;
  window.ErpUI.ask = askFrom;

  /* Menu lateral: mantém a rolagem entre páginas (ADR 0636) --------------- */
  function keepNavPosition(nav, key, activeSelector) {
    var session = {
      get: function () { try { return window.sessionStorage.getItem(key); } catch (e) { return null; } },
      set: function (value) { try { window.sessionStorage.setItem(key, value); } catch (e) { /* modo privado */ } }
    };
    var saved = parseInt(session.get() || '', 10);
    if (!isNaN(saved) && saved > 0) nav.scrollTop = saved;
    var active = $(activeSelector, nav);
    if (active) {
      var box = nav.getBoundingClientRect();
      var item = active.getBoundingClientRect();
      if (item.top < box.top || item.bottom > box.bottom) {
        nav.scrollTop += (item.top - box.top) - (box.height - item.height) / 2;
      }
    }
    var save = function () { session.set(String(Math.round(nav.scrollTop))); };
    nav.addEventListener('click', function (event) { if (event.target.closest && event.target.closest('a')) save(); });
    window.addEventListener('pagehide', save);
  }

  /* Meu Dia: andar pelos dias (setas e faixa) sem voltar ao topo (pedido do Djalma, 06/12/2026, ADR 0771) */
  (function keepDayScroll() {
    var strip = $('.md-week');
    if (!strip) return;
    var key = 'erp.myday.scroll';
    try {
      var saved = parseInt(window.sessionStorage.getItem(key) || '', 10);
      window.sessionStorage.removeItem(key);
      if (!isNaN(saved) && saved > 0) {
        if ('scrollRestoration' in window.history) window.history.scrollRestoration = 'manual';
        window.scrollTo(0, saved);
        window.addEventListener('load', function () { window.scrollTo(0, saved); });
      }
    } catch (e) { /* modo privado: volta ao topo como antes */ }
    strip.addEventListener('click', function (event) {
      if (!event.target.closest || !event.target.closest('a')) return;
      try { window.sessionStorage.setItem(key, String(Math.round(window.scrollY))); } catch (e) { /* modo privado */ }
    });
  })();

  /* Sidebar: recolher (desktop) e gaveta (celular) ------------------------- */
  var shell = $('[data-erp-shell]');
  if (shell) {
    var collapse = $('[data-erp-collapse]');
    var openButton = $('[data-erp-nav-open]');
    var setCollapsed = function (value) {
      shell.classList.toggle('is-collapsed', value);
      if (collapse) {
        collapse.setAttribute('aria-expanded', String(!value));
        collapse.setAttribute('aria-label', value ? 'Expandir menu' : 'Recolher menu');
      }
      storage.set('erp.sidebar.collapsed', value ? '1' : '0');
    };
    if (storage.get('erp.sidebar.collapsed') === '1' && !mobile.matches) setCollapsed(true);
    if (collapse) collapse.addEventListener('click', function () { setCollapsed(!shell.classList.contains('is-collapsed')); });

    var sidebar = $('#erp-sidebar');
    var setOpen = function (value) {
      shell.classList.toggle('is-nav-open', value);
      if (openButton) openButton.setAttribute('aria-expanded', String(value));
      if (sidebar) {
        if (value) { sidebar.removeAttribute('inert'); var first = $('a, button', sidebar); if (first) first.focus(); }
        else if (mobile.matches) { sidebar.setAttribute('inert', ''); }
      }
      if (!value && openButton && mobile.matches) openButton.focus();
    };
    var syncBreakpoint = function () {
      shell.classList.remove('is-nav-open');
      if (!sidebar) return;
      if (mobile.matches) { sidebar.setAttribute('inert', ''); shell.classList.remove('is-collapsed'); }
      else { sidebar.removeAttribute('inert'); if (storage.get('erp.sidebar.collapsed') === '1') shell.classList.add('is-collapsed'); }
    };
    syncBreakpoint();
    if (mobile.addEventListener) mobile.addEventListener('change', syncBreakpoint);
    if (openButton) openButton.addEventListener('click', function () { setOpen(true); });
    $$('[data-erp-nav-close]').forEach(function (el) { el.addEventListener('click', function () { setOpen(false); }); });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && shell.classList.contains('is-nav-open')) setOpen(false);
    });
    // Recolhida, abrir um grupo expande a sidebar para mostrar o submenu.
    $$('.erp-nav__group > summary').forEach(function (summary) {
      summary.addEventListener('click', function () { if (shell.classList.contains('is-collapsed')) setCollapsed(false); });
    });
    // Acordeão: abrir um grupo do menu fecha os outros.
    var groups = $$('.erp-nav__group');
    groups.forEach(function (group) {
      group.addEventListener('toggle', function () {
        if (!group.open) return;
        groups.forEach(function (other) { if (other !== group && other.open) other.open = false; });
      });
    });
    // Posição do menu (ADR 0636): a página recarrega a cada clique, então guarda a rolagem do menu
    // na aba (sessionStorage) e devolve na próxima página; o item ativo sempre fica à vista.
    var nav = $('.erp-nav', sidebar || document);
    if (nav) keepNavPosition(nav, 'erp.sidebar.scroll', '.erp-nav__link[aria-current="page"], .erp-nav__sub a[aria-current="page"]');
  }

  /* Dropdowns (<details>): fecham ao clicar fora ou com Escape ----------- */
  var dropdowns = $$('[data-erp-dropdown]');
  document.addEventListener('click', function (event) {
    dropdowns.forEach(function (d) { if (d.open && !d.contains(event.target)) d.open = false; });
  });
  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape') return;
    dropdowns.forEach(function (d) { if (d.open) { d.open = false; var s = $('summary', d); if (s) s.focus(); } });
  });

  /* Busca em ícone na navbar --------------------------------------------- */
  var navSearch = $('[data-erp-navsearch]');
  var navToggle = navSearch && $('[data-erp-navsearch-toggle]', navSearch);
  var navPanel = navSearch && $('.erp-navsearch__panel', navSearch);
  var setNavSearch = function (open) {
    if (!navPanel) return;
    navPanel.hidden = !open;
    navToggle.setAttribute('aria-expanded', String(open));
    if (open) { var input = $('[data-erp-search]', navPanel); if (input) input.focus(); }
  };
  if (navToggle) {
    navToggle.addEventListener('click', function () { setNavSearch(navPanel.hidden); });
    document.addEventListener('click', function (event) { if (!navSearch.contains(event.target)) setNavSearch(false); });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && !navPanel.hidden) { setNavSearch(false); navToggle.focus(); }
    });
  }

  /* Campo de tags para escolher vários itens (ADR 0775) ----------------------
   * Um <fieldset data-erp-tags> com caixas de marcar vira um campo onde se digita o nome, escolhe na lista
   * (setas e Enter, ou clique) e o item entra como etiqueta; o × ou o Backspace no campo vazio tira. As caixas
   * continuam no HTML e são a fonte da verdade (sem JavaScript, elas aparecem e funcionam): o componente só
   * marca e desmarca e dispara "change". Busca sem acento e sem maiúscula. Feito para condomínios, serve para
   * qualquer lista de caixas. Atributos: data-erp-tags-placeholder e data-erp-tags-empty. */
  var tagFold = function (text) { return String(text).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
  var tagEscape = function (text) { return String(text).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
  $$('[data-erp-tags]').forEach(function (fieldset, index) {
    var items = $$('input[type="checkbox"]', fieldset).map(function (box) {
      var label = box.closest('label');
      var name = (label ? label.textContent : box.value).trim();
      return { box: box, name: name, key: tagFold(name) };
    });
    if (items.length === 0) return;
    var base = 'erp-tags-' + index;
    var legend = $('legend', fieldset);
    var wrap = document.createElement('div');
    wrap.className = 'erp-tags';
    wrap.innerHTML = '<ul class="erp-tags__chips" aria-label="Escolhidos"></ul><input type="text" class="erp-tags__input" role="combobox" autocomplete="off" aria-autocomplete="list" aria-expanded="false">'
      + '<ul class="erp-tags__list" role="listbox" hidden></ul>';
    var chips = $('.erp-tags__chips', wrap);
    var input = $('.erp-tags__input', wrap);
    var list = $('.erp-tags__list', wrap);
    list.id = base + '-list';
    input.id = base + '-input';
    input.setAttribute('aria-controls', list.id);
    input.placeholder = fieldset.getAttribute('data-erp-tags-placeholder') || 'Digite para procurar…';
    if (legend) { legend.id = legend.id || base + '-legend'; input.setAttribute('aria-labelledby', legend.id); }
    fieldset.appendChild(wrap);
    fieldset.classList.add('erp-tags-on');
    var shown = [];
    var active = 0;

    var close = function () { list.hidden = true; input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant'); };
    var setActive = function (i) {
      active = Math.max(0, Math.min(i, shown.length - 1));
      $$('[role="option"]', list).forEach(function (li, j) { li.classList.toggle('is-active', j === active); li.setAttribute('aria-selected', j === active ? 'true' : 'false'); });
      var current = shown[active];
      if (current) { input.setAttribute('aria-activedescendant', base + '-opt-' + active); var node = $('#' + base + '-opt-' + active); if (node) node.scrollIntoView({ block: 'nearest' }); }
    };
    var open = function () {
      var term = tagFold(input.value.trim());
      shown = items.filter(function (it) { return !it.box.checked && !it.box.disabled && (term === '' || it.key.indexOf(term) !== -1); });
      list.innerHTML = '';
      if (shown.length === 0) {
        if (term === '') { close(); return; }
        list.innerHTML = '<li class="erp-tags__empty">' + tagEscape(fieldset.getAttribute('data-erp-tags-empty') || 'Nada encontrado.') + '</li>';
      }
      shown.forEach(function (it, j) {
        var li = document.createElement('li');
        li.id = base + '-opt-' + j;
        li.setAttribute('role', 'option');
        var at = term === '' ? -1 : it.key.indexOf(term);
        li.innerHTML = at < 0 ? tagEscape(it.name)
          : tagEscape(it.name.slice(0, at)) + '<mark>' + tagEscape(it.name.slice(at, at + term.length)) + '</mark>' + tagEscape(it.name.slice(at + term.length));
        li.addEventListener('mousedown', function (event) { event.preventDefault(); choose(it); });
        list.appendChild(li);
      });
      list.hidden = false;
      input.setAttribute('aria-expanded', 'true');
      setActive(0);
    };
    var render = function () {
      chips.innerHTML = '';
      items.filter(function (it) { return it.box.checked; }).forEach(function (it) {
        var li = document.createElement('li');
        li.className = 'erp-chip';
        li.appendChild(document.createTextNode(it.name));
        if (!it.box.disabled) {
          var remove = document.createElement('button');
          remove.type = 'button';
          remove.setAttribute('aria-label', 'Tirar ' + it.name);
          remove.innerHTML = '<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>';
          remove.addEventListener('click', function () { toggle(it, false); input.focus(); });
          li.appendChild(remove);
        }
        chips.appendChild(li);
      });
      chips.hidden = chips.children.length === 0;
    };
    var toggle = function (it, on) {
      it.box.checked = on;
      it.box.dispatchEvent(new Event('change', { bubbles: true }));
      render();
    };
    var choose = function (it) { toggle(it, true); input.value = ''; open(); };

    input.addEventListener('input', open);
    input.addEventListener('focus', open);
    input.addEventListener('blur', close);
    input.addEventListener('keydown', function (event) {
      if (event.key === 'ArrowDown') { event.preventDefault(); if (list.hidden) open(); else setActive(active + 1); }
      else if (event.key === 'ArrowUp') { event.preventDefault(); setActive(active - 1); }
      else if (event.key === 'Enter') { if (!list.hidden && shown[active]) { event.preventDefault(); choose(shown[active]); } else if (input.value.trim() !== '') { event.preventDefault(); } }
      else if (event.key === 'Escape') { if (!list.hidden) { event.preventDefault(); close(); } }
      else if (event.key === 'Backspace' && input.value === '') {
        var last = items.filter(function (it) { return it.box.checked && !it.box.disabled; }).pop();
        if (last) toggle(last, false);
      }
    });
    wrap.addEventListener('mousedown', function (event) { if (event.target === wrap || event.target === chips) { event.preventDefault(); input.focus(); } });
    items.forEach(function (it) { it.box.addEventListener('change', render); });
    fieldset._erpTags = { refresh: render, focus: function () { input.focus(); } };
    render();
  });

  /* Seletor de condomínio (ADR 0741): o <select> nativo continua no HTML (sem JavaScript, o botão Trocar
     envia). Com JavaScript vira um botão que abre uma lista com campo de busca: filtra pelo nome enquanto
     digita (sem acento e sem maiúscula), setas movem, Enter escolhe, Esc fecha. Escolher já envia; o
     servidor valida o escopo. Pensado para 50+ condomínios. */
  $$('[data-erp-condo-switch]').forEach(function (form, formIndex) {
    var select = $('select', form);
    if (!select || select.disabled) return;
    var label = $('label', form);
    var fold = function (text) { return String(text).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
    var base = 'erp-condo-picker-' + formIndex;
    var options = Array.prototype.map.call(select.options, function (option, i) {
      return { value: option.value, text: option.textContent.trim(), key: fold(option.textContent), id: base + '-opt-' + i };
    });
    var countReal = options.filter(function (o) { return o.value !== '0'; }).length;

    var button = document.createElement('button');
    button.type = 'button';
    button.id = base + '-button';
    button.className = 'erp-condo-switch__button';
    button.setAttribute('aria-haspopup', 'listbox');
    button.setAttribute('aria-expanded', 'false');
    button.setAttribute('aria-controls', base + '-panel');
    button.innerHTML = '<span class="erp-condo-switch__value"></span><svg class="erp-condo-switch__caret" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    var valueNode = $('.erp-condo-switch__value', button);
    var current = select.options[select.selectedIndex];
    valueNode.textContent = current ? current.textContent.trim() : '';
    if (label) { label.id = base + '-label'; label.htmlFor = button.id; button.setAttribute('aria-labelledby', label.id + ' ' + button.id); }

    var panel = document.createElement('div');
    panel.id = base + '-panel';
    panel.className = 'erp-condo-picker';
    panel.hidden = true;
    panel.innerHTML =
      '<div class="erp-condo-picker__search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7" fill="none" stroke="currentColor" stroke-width="2"/><path d="m20 20-3.5-3.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>' +
      '<input type="search" autocomplete="off" spellcheck="false" placeholder="Pesquisar condomínio" role="combobox" aria-autocomplete="list" aria-expanded="true" aria-label="Pesquisar condomínio" aria-controls="' + base + '-list"></div>' +
      '<ul class="erp-condo-picker__list" id="' + base + '-list" role="listbox" aria-label="Condomínios"></ul>' +
      '<p class="erp-condo-picker__status" role="status" aria-live="polite"></p>';
    var input = $('input', panel);
    var list = $('ul', panel);
    var status = $('.erp-condo-picker__status', panel);

    select.hidden = true;
    select.setAttribute('aria-hidden', 'true');
    select.tabIndex = -1;
    form.classList.add('has-picker');
    select.insertAdjacentElement('afterend', button);
    button.insertAdjacentElement('afterend', panel);

    var visible = [];
    var active = -1;
    var setActive = function (index) {
      $$('[role="option"]', list).forEach(function (li) { li.classList.remove('is-active'); });
      active = index;
      if (index < 0 || !visible[index]) { input.removeAttribute('aria-activedescendant'); return; }
      var li = document.getElementById(visible[index].id);
      li.classList.add('is-active');
      input.setAttribute('aria-activedescendant', li.id);
      li.scrollIntoView({ block: 'nearest' });
    };
    var render = function () {
      var typed = input.value.trim();
      var term = fold(typed);
      visible = options.filter(function (o) { return term === '' || o.key.indexOf(term) !== -1; });
      list.innerHTML = '';
      visible.forEach(function (o) {
        var li = document.createElement('li');
        li.id = o.id;
        li.setAttribute('role', 'option');
        li.setAttribute('data-value', o.value);
        li.setAttribute('aria-selected', o.value === select.value ? 'true' : 'false');
        if (o.value === '0') li.className = 'is-all';
        li.textContent = o.text;
        list.appendChild(li);
      });
      if (!visible.length) {
        status.textContent = 'Nenhum condomínio encontrado para “' + typed + '”.';
      } else if (term === '') {
        status.textContent = countReal + (countReal === 1 ? ' condomínio' : ' condomínios') + ' no seu acesso';
      } else {
        var found = visible.filter(function (o) { return o.value !== '0'; }).length;
        status.textContent = found + (found === 1 ? ' encontrado' : ' encontrados');
      }
      var pick = term === '' ? visible.findIndex(function (o) { return o.value === select.value; }) : 0;
      setActive(visible.length ? Math.max(pick, 0) : -1);
    };
    var open = function () {
      panel.hidden = false;
      button.setAttribute('aria-expanded', 'true');
      form.classList.add('is-open');
      input.value = '';
      render();
      input.focus();
    };
    var close = function (focusButton) {
      if (panel.hidden) return;
      panel.hidden = true;
      button.setAttribute('aria-expanded', 'false');
      form.classList.remove('is-open');
      if (focusButton) button.focus();
    };
    var choose = function (value) {
      close(true);
      if (value === select.value) return;
      select.value = value;
      valueNode.textContent = (options.find(function (o) { return o.value === value; }) || {}).text || '';
      form.classList.add('is-busy');
      form.submit();
    };

    button.addEventListener('click', function () { if (panel.hidden) open(); else close(true); });
    button.addEventListener('keydown', function (event) {
      if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && panel.hidden) { event.preventDefault(); open(); }
    });
    input.addEventListener('input', render);
    input.addEventListener('keydown', function (event) {
      var last = visible.length - 1;
      if (event.key === 'ArrowDown') { event.preventDefault(); if (last >= 0) setActive(active >= last ? 0 : active + 1); }
      else if (event.key === 'ArrowUp') { event.preventDefault(); if (last >= 0) setActive(active <= 0 ? last : active - 1); }
      else if (event.key === 'PageDown') { event.preventDefault(); if (last >= 0) setActive(Math.min(last, active + 8)); }
      else if (event.key === 'PageUp') { event.preventDefault(); if (last >= 0) setActive(Math.max(0, active - 8)); }
      else if (event.key === 'Enter') { event.preventDefault(); if (visible[active]) choose(visible[active].value); }
      else if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); if (input.value !== '') { input.value = ''; render(); } else close(true); }
      else if (event.key === 'Tab') { close(false); }
    });
    list.addEventListener('mousedown', function (event) { event.preventDefault(); });
    list.addEventListener('click', function (event) {
      var li = event.target.closest('[role="option"]');
      if (li) choose(li.getAttribute('data-value'));
    });
    list.addEventListener('mousemove', function (event) {
      var li = event.target.closest('[role="option"]');
      if (!li || li.classList.contains('is-active')) return;
      setActive(visible.findIndex(function (o) { return o.id === li.id; }));
    });
    document.addEventListener('click', function (event) { if (!form.contains(event.target)) close(false); });
  });

  /* Pesquisa de páginas ---------------------------------------------------- */
  var searchInput = $('[data-erp-search]');
  var searchResults = $('#erp-search-results');
  var indexNode = $('#erp-search-index');
  if (searchInput && searchResults && indexNode) {
    var index = [];
    try { index = JSON.parse(indexNode.textContent || '[]'); } catch (e) { index = []; }
    var normalize = function (text) { return String(text).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
    var focused = -1;
    var render = function () {
      var term = normalize(searchInput.value.trim());
      searchResults.innerHTML = '';
      focused = -1;
      if (term.length < 2) { searchResults.hidden = true; searchInput.setAttribute('aria-expanded', 'false'); return; }
      var hits = index.filter(function (item) { return normalize(item.n + ' ' + item.g).indexOf(term) !== -1; }).slice(0, 12);
      if (!hits.length) {
        var empty = document.createElement('p');
        empty.className = 'erp-field__hint';
        empty.style.padding = '8px 10px';
        empty.textContent = 'Nenhuma página encontrada.';
        searchResults.appendChild(empty);
      }
      hits.forEach(function (item) {
        var link = document.createElement('a');
        link.href = item.u;
        link.setAttribute('role', 'option');
        link.textContent = item.n;
        var group = document.createElement('small');
        group.textContent = item.g;
        link.appendChild(group);
        searchResults.appendChild(link);
      });
      searchResults.hidden = false;
      searchInput.setAttribute('aria-expanded', 'true');
    };
    searchInput.addEventListener('input', render);
    searchInput.addEventListener('keydown', function (event) {
      var links = $$('a', searchResults);
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        if (!links.length) return;
        focused = (focused + (event.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length;
        links.forEach(function (l, i) { l.classList.toggle('is-focused', i === focused); });
      } else if (event.key === 'Enter' && links[focused > -1 ? focused : 0]) {
        event.preventDefault();
        window.location.href = links[focused > -1 ? focused : 0].href;
      } else if (event.key === 'Escape') {
        searchInput.value = ''; render();
      }
    });
    document.addEventListener('click', function (event) { if (!searchInput.parentNode.contains(event.target)) { searchResults.hidden = true; searchInput.setAttribute('aria-expanded', 'false'); } });
    document.addEventListener('keydown', function (event) {
      if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') { event.preventDefault(); if (navToggle) setNavSearch(true); else searchInput.focus(); }
    });
  }

  /* Modais (<dialog>) ------------------------------------------------------ */
  $$('[data-erp-modal-open]').forEach(function (trigger) {
    trigger.addEventListener('click', function () {
      var dialog = document.getElementById(trigger.getAttribute('data-erp-modal-open'));
      if (dialog && typeof dialog.showModal === 'function') { dialog.showModal(); dialog._erpTrigger = trigger; }
    });
  });
  $$('dialog.erp-modal').forEach(function (dialog) {
    dialog.addEventListener('click', function (event) { if (event.target === dialog) dialog.close(); });
    dialog.addEventListener('close', function () { if (dialog._erpTrigger) dialog._erpTrigger.focus(); });
    $$('[data-erp-modal-close]', dialog).forEach(function (b) { b.addEventListener('click', function () { dialog.close(); }); });
  });

  /* Conversor de kg para m³ do gás em Tarifas (ADR 0787): valor por kg × peso por m³ → campo Valor. */
  $$('[data-erp-kg-converter]').forEach(function (box) {
    var form = box.closest('form');
    var kindField = form && form.querySelector('[name="kind"]');
    var price = form && form.querySelector('[name="price_cents"]');
    var num = function (el) { var t = (el.value || '').trim().replace(/\./g, '').replace(',', '.'); var n = parseFloat(t); return isFinite(n) && n > 0 ? n : null; };
    var result = $('[data-kg-result]', box);
    var calc = function () {
      var a = num($('[data-kg-price]', box)), b = num($('[data-kg-weight]', box));
      var v = a !== null && b !== null ? a * b : null;
      result.value = v === null ? '' : 'R$ ' + v.toFixed(5).replace(/0+$/, '').replace(/\.$/, '').replace('.', ',');
      return v;
    };
    var sync = function () { box.hidden = !kindField || kindField.value !== 'gas'; };
    if (kindField) kindField.addEventListener('change', sync);
    sync();
    $$('[data-kg-price], [data-kg-weight]', box).forEach(function (el) {
      el.addEventListener('input', calc);
      el.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); $('[data-kg-apply]', box).click(); } });
    });
    $('[data-kg-apply]', box).addEventListener('click', function () {
      var v = calc();
      if (v === null) { $('[data-kg-price]', box).focus(); return; }
      if (price) {
        price.value = (Math.round(v * 100) / 100).toFixed(2).replace('.', ',');
        price.dispatchEvent(new Event('input', { bubbles: true }));
      }
      $('#kg-converter', box).close();
    });
  });

  /* Abas ------------------------------------------------------------------- */
  $$('[role="tablist"]').forEach(function (list) {
    var tabs = $$('[role="tab"]', list);
    var select = function (tab) {
      tabs.forEach(function (t) {
        var on = t === tab;
        t.setAttribute('aria-selected', String(on));
        t.tabIndex = on ? 0 : -1;
        var panel = document.getElementById(t.getAttribute('aria-controls'));
        if (panel) panel.hidden = !on;
      });
    };
    tabs.forEach(function (tab, i) {
      tab.addEventListener('click', function () { select(tab); });
      tab.addEventListener('keydown', function (event) {
        if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') return;
        var next = tabs[(i + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length];
        select(next); next.focus();
      });
    });
  });

  /* Tabelas de demonstração: ordenar e paginar no cliente ------------------ */
  $$('[data-erp-table]').forEach(function (wrap) {
    var table = $('table', wrap);
    var body = table && table.tBodies[0];
    if (!body) return;
    var rows = Array.prototype.slice.call(body.rows);
    var perPage = parseInt(wrap.getAttribute('data-per-page') || '8', 10);
    var page = 1;
    var pager = wrap.parentNode.querySelector('[data-erp-pager]');
    var draw = function () {
      var pages = Math.max(1, Math.ceil(rows.length / perPage));
      page = Math.min(page, pages);
      rows.forEach(function (row, i) { row.hidden = i < (page - 1) * perPage || i >= page * perPage; body.appendChild(row); });
      if (!pager) return;
      var info = $('[data-erp-pager-info]', pager);
      if (info) info.textContent = rows.length ? 'Mostrando ' + ((page - 1) * perPage + 1) + '–' + Math.min(page * perPage, rows.length) + ' de ' + rows.length : 'Nenhum registro';
      var holder = $('[data-erp-pager-pages]', pager);
      if (!holder) return;
      holder.innerHTML = '';
      var add = function (label, target, disabled, current, aria) {
        var b = document.createElement('button');
        b.type = 'button'; b.textContent = label; b.disabled = disabled;
        if (aria) b.setAttribute('aria-label', aria);
        if (current) b.setAttribute('aria-current', 'page');
        b.addEventListener('click', function () { page = target; draw(); });
        holder.appendChild(b);
      };
      add('‹', page - 1, page === 1, false, 'Página anterior');
      for (var p = 1; p <= pages; p++) add(String(p), p, false, p === page, 'Página ' + p);
      add('›', page + 1, page === pages, false, 'Próxima página');
    };
    $$('[data-erp-sort]', table).forEach(function (button, column) {
      var index = parseInt(button.getAttribute('data-erp-sort'), 10);
      button.addEventListener('click', function () {
        var dir = button.getAttribute('data-dir') === 'asc' ? 'desc' : 'asc';
        $$('[data-erp-sort]', table).forEach(function (b) { b.removeAttribute('data-dir'); b.closest('th').removeAttribute('aria-sort'); });
        button.setAttribute('data-dir', dir);
        button.closest('th').setAttribute('aria-sort', dir === 'asc' ? 'ascending' : 'descending');
        rows.sort(function (a, b) {
          var x = a.cells[index].getAttribute('data-sort') || a.cells[index].textContent.trim();
          var y = b.cells[index].getAttribute('data-sort') || b.cells[index].textContent.trim();
          var nx = parseFloat(x), ny = parseFloat(y);
          var cmp = !isNaN(nx) && !isNaN(ny) ? nx - ny : x.localeCompare(y, 'pt-BR');
          return dir === 'asc' ? cmp : -cmp;
        });
        page = 1; draw();
      });
    });
    // Filtros: texto livre e selects da mesma área (data-erp-list) agem sobre as linhas.
    var scope = wrap.closest('[data-erp-list]') || wrap.parentNode;
    var textFilter = scope.querySelector('[data-erp-table-filter]');
    var selectFilters = $$('[data-erp-select-filter]', scope);
    if (textFilter || selectFilters.length) {
      var all = rows.slice();
      var apply = function () {
        var term = textFilter ? textFilter.value.trim().toLowerCase() : '';
        var picks = selectFilters.map(function (s) { return s.value; }).filter(Boolean);
        all.forEach(function (row) { row.hidden = true; });
        rows = all.filter(function (row) {
          if (term && row.textContent.toLowerCase().indexOf(term) === -1) return false;
          var cells = Array.prototype.map.call(row.cells, function (c) { return c.textContent.trim(); });
          return picks.every(function (p) { return cells.indexOf(p) !== -1; });
        });
        page = 1; draw();
      };
      if (textFilter) textFilter.addEventListener('input', apply);
      selectFilters.forEach(function (s) { s.addEventListener('change', apply); });
      var reset = scope.querySelector('[data-erp-filter-reset]');
      if (reset) reset.addEventListener('click', function () { window.setTimeout(apply, 0); });
    }
    draw();
  });

  /* Máscaras de digitação (telefone, CEP, CPF/CNPJ, e-mail) e CEP automático --------------
   * Vale para qualquer formulário do ERP: o tipo vem de data-mask ou é deduzido do campo
   * (type="tel", nome *zip_code/cep, placeholders de CPF/CNPJ). O servidor valida de novo. */
  var onlyDigits = function (value) { return String(value || '').replace(/\D+/g, ''); };
  var fit = function (digits, pattern) {
    var out = '', i = 0;
    for (var p = 0; p < pattern.length && i < digits.length; p++) {
      out += pattern[p] === '9' ? digits[i++] : pattern[p];
    }
    return out;
  };
  var masks = {
    phone: function (v) { var d = onlyDigits(v).slice(0, 11); return d.length > 10 ? fit(d, '(99) 99999-9999') : fit(d, '(99) 9999-9999'); },
    cep: function (v) { return fit(onlyDigits(v).slice(0, 8), '99999-999'); },
    cpf: function (v) { return fit(onlyDigits(v).slice(0, 11), '999.999.999-99'); },
    cnpj: function (v) { return fit(onlyDigits(v).slice(0, 14), '99.999.999/9999-99'); },
    document: function (v) { var d = onlyDigits(v).slice(0, 14); return d.length > 11 ? fit(d, '99.999.999/9999-99') : fit(d, '999.999.999-99'); }
  };
  var maskOf = function (field) {
    var explicit = field.getAttribute('data-mask');
    if (explicit) return explicit;
    var name = field.name || '', ph = field.getAttribute('placeholder') || '';
    if (field.type === 'tel') return 'phone';
    if (/(^|_)(zip_code|cep)$/.test(name)) return 'cep';
    if (ph === '000.000.000-00') return 'cpf';
    if (ph === '00.000.000/0000-00') return 'cnpj';
    if (ph === 'CPF ou CNPJ') return 'document';
    return null;
  };
  var applyMask = function (field) {
    var kind = maskOf(field);
    if (!kind || !masks[kind] || field.value === '') return;
    var next = masks[kind](field.value);
    if (next !== field.value) field.value = next;
  };

  /* CEP automático: consulta o ViaCEP (só o CEP sai do navegador) e preenche o endereço do mesmo formulário. */
  var cepCache = {};
  var lookupCep = function (field) {
    var cep = onlyDigits(field.value), form = field.form;
    if (!form || field.getAttribute('data-cep-last') === cep || !window.fetch) return;
    field.setAttribute('data-cep-last', cep);
    var holder = field.closest('.erp-field');
    var status = holder && $('.erp-field__error', holder);
    var say = function (text) { if (status) status.textContent = text; };
    var pick = function (names) {
      for (var i = 0; i < names.length; i++) {
        var el = form.querySelector('[name="' + names[i] + '"]');
        if (el) return el;
      }
      return null;
    };
    var put = function (names, value) {
      var el = pick(names);
      if (!el || !value) return;
      el.value = value;
      el.dispatchEvent(new Event('change', { bubbles: true }));
    };
    var fill = function (data) {
      if (!data || data.erro) { say('CEP não encontrado. Preencha o endereço manualmente.'); return; }
      say('');
      put(['street', 'address', 'logradouro'], data.logradouro);
      put(['district', 'neighborhood', 'bairro'], data.bairro);
      put(['city', 'cidade'], data.localidade);
      put(['state', 'uf'], data.uf);
      var number = pick(['number', 'numero']);
      if (number && !number.value) number.focus();
    };
    if (cepCache[cep]) { fill(cepCache[cep]); return; }
    say('Buscando o endereço…');
    field.setAttribute('aria-busy', 'true');
    fetch('https://viacep.com.br/ws/' + cep + '/json/', { credentials: 'omit', referrerPolicy: 'no-referrer' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (data) { cepCache[cep] = data; fill(data); })
      .catch(function () { say('Não foi possível buscar o CEP agora. Preencha o endereço manualmente.'); })
      .then(function () { field.removeAttribute('aria-busy'); });
  };

  /* CNPJ automático (ADR 0151): no campo com data-erp-cnpj-lookup, ao completar os 14 dígitos
   * consulta a BrasilAPI (dados públicos da Receita; só o CNPJ sai do navegador) e preenche os
   * campos ainda vazios do formulário. Nada é sobrescrito; o servidor valida tudo de novo. */
  var cnpjCache = {};
  var smallWords = { de: 1, da: 1, do: 1, das: 1, dos: 1, e: 1 };
  var titleCase = function (text) {
    return String(text || '').toLowerCase().replace(/\s+/g, ' ').trim().split(' ').map(function (word, i) {
      return i > 0 && smallWords[word] ? word : word.charAt(0).toUpperCase() + word.slice(1);
    }).join(' ');
  };
  var lookupCnpj = function (field) {
    var cnpj = onlyDigits(field.value), form = field.form;
    if (!form || cnpj.length !== 14 || field.getAttribute('data-cnpj-last') === cnpj || !window.fetch) return;
    field.setAttribute('data-cnpj-last', cnpj);
    var holder = field.closest('.erp-field');
    var status = holder && $('.erp-field__error', holder);
    var say = function (text) { if (status) status.textContent = text; };
    var filled = 0;
    var put = function (name, value) {
      var el = form.querySelector('[name="' + name + '"]');
      if (!el || !value || String(el.value || '').trim() !== '') return;
      el.value = value;
      applyMask(el);
      // O CEP veio junto com o endereço: não precisa consultar o ViaCEP de novo.
      if (name === 'zip_code') el.setAttribute('data-cep-last', onlyDigits(value));
      el.dispatchEvent(new Event('change', { bubbles: true }));
      filled++;
    };
    var fill = function (data) {
      if (!data || !data.razao_social) { say('CNPJ não encontrado na Receita. Preencha os dados manualmente.'); return; }
      // ADR 0312: data-cnpj-map diz qual campo do formulário recebe cada dado ({"legal_name": "razao_social", ...}).
      var map = null;
      try { map = JSON.parse(field.getAttribute('data-cnpj-map') || 'null'); } catch (e) { map = null; }
      if (map) {
        var values = { razao_social: String(data.razao_social).trim(), nome_fantasia: titleCase(data.nome_fantasia || ''), fantasia_ou_razao: titleCase(data.nome_fantasia || data.razao_social),
          email: data.email ? String(data.email).trim().toLowerCase() : '', phone: data.ddd_telefone_1 ? onlyDigits(data.ddd_telefone_1) : '' };
        Object.keys(map).forEach(function (name) { put(name, values[map[name]] || ''); });
        var mapped = String(data.descricao_situacao_cadastral || '').toUpperCase();
        say((filled > 0 ? 'Dados da Receita preenchidos nos campos vazios. Confira antes de salvar.' : 'Os campos já estavam preenchidos; nada foi alterado.')
          + (mapped && mapped !== 'ATIVA' ? ' Atenção: na Receita o CNPJ está ' + mapped.toLowerCase() + '.' : ''));
        return;
      }
      put('name', titleCase(data.nome_fantasia || data.razao_social));
      put('legal_name', String(data.razao_social).trim());
      put('zip_code', data.cep ? String(data.cep) : '');
      put('street', titleCase([data.descricao_tipo_de_logradouro, data.logradouro].filter(Boolean).join(' ')));
      put('number', data.numero && String(data.numero).toUpperCase() !== 'S/N' ? String(data.numero) : '');
      put('complement', titleCase(data.complemento));
      put('district', titleCase(data.bairro));
      put('city', titleCase(data.municipio));
      put('state', data.uf ? String(data.uf).toUpperCase() : '');
      put('phone', data.ddd_telefone_1 ? onlyDigits(data.ddd_telefone_1) : '');
      put('email', data.email ? String(data.email).trim().toLowerCase() : '');
      var situation = String(data.descricao_situacao_cadastral || '').toUpperCase();
      say((filled > 0 ? 'Dados da Receita preenchidos nos campos vazios. Confira antes de salvar.' : 'Os campos já estavam preenchidos; nada foi alterado.')
        + (situation && situation !== 'ATIVA' ? ' Atenção: na Receita o CNPJ está ' + situation.toLowerCase() + '.' : ''));
    };
    if (cnpjCache[cnpj]) { fill(cnpjCache[cnpj]); return; }
    say('Buscando os dados do CNPJ…');
    field.setAttribute('aria-busy', 'true');
    fetch('https://brasilapi.com.br/api/cnpj/v1/' + cnpj, { credentials: 'omit', referrerPolicy: 'no-referrer' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (data) { if (data) cnpjCache[cnpj] = data; fill(data); })
      .catch(function () { say('Não foi possível buscar o CNPJ agora. Preencha os dados manualmente.'); })
      .then(function () { field.removeAttribute('aria-busy'); });
  };

  $$('form input').forEach(function (field) { applyMask(field); });
  document.addEventListener('input', function (event) {
    var field = event.target;
    if (field.tagName !== 'INPUT') return;
    applyMask(field);
    if (maskOf(field) === 'cep' && onlyDigits(field.value).length === 8) lookupCep(field);
    if (field.hasAttribute('data-erp-cnpj-lookup') && onlyDigits(field.value).length === 14) lookupCnpj(field);
  });
  document.addEventListener('change', function (event) {
    var field = event.target;
    if (field.tagName === 'INPUT' && field.type === 'email') field.value = field.value.trim().toLowerCase();
  });

  /* Seletor de mês e ano (ADR 0152) ------------------------------------------
     input[type="month"] (o Safari não tem calendário de mês) e campos data-erp-month viram um campo
     "nov/2026" com um calendário só de meses. O campo original continua com o nome e o valor AAAA-MM. */
  var MONTH_NAMES = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
  var MONTH_FULL = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
  var monthLabel = function (value) {
    var m = /^(\d{4})-(\d{2})$/.exec(value || '');
    return m && +m[2] >= 1 && +m[2] <= 12 ? MONTH_NAMES[+m[2] - 1] + '/' + m[1] : '';
  };
  var monthParse = function (text) {
    var t = String(text || '').trim().toLowerCase(), m;
    if (t === '') return '';
    if ((m = /^(\d{4})-(\d{1,2})$/.exec(t)) && +m[2] >= 1 && +m[2] <= 12) return m[1] + '-' + ('0' + (+m[2])).slice(-2);
    if ((m = /^(\d{1,2})\s*[\/.\-]\s*(\d{4})$/.exec(t)) && +m[1] >= 1 && +m[1] <= 12) return m[2] + '-' + ('0' + (+m[1])).slice(-2);
    if ((m = /^([a-zç]{3})[a-zç]*\.?\s*(?:\/|de)?\s*(\d{4})$/.exec(t)) && MONTH_NAMES.indexOf(m[1]) >= 0) return m[2] + '-' + ('0' + (MONTH_NAMES.indexOf(m[1]) + 1)).slice(-2);
    return null;
  };
  var thisMonth = function () { var d = new Date(); return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2); };
  var closeMonthPanels = function (except) {
    $$('.erp-month.is-open').forEach(function (box) { if (box !== except) { box.classList.remove('is-open'); $('.erp-month__toggle', box).setAttribute('aria-expanded', 'false'); } });
  };
  var enhanceMonth = function (real) {
    if (real.hasAttribute('data-erp-month-ready')) return;
    real.setAttribute('data-erp-month-ready', '');
    var id = real.id || ('erp-month-' + Math.random().toString(36).slice(2, 8));
    var box = document.createElement('div');
    box.className = 'erp-month';
    real.parentNode.insertBefore(box, real);
    var display = document.createElement('input');
    display.type = 'text';
    display.className = real.className + ' erp-month__display';
    display.id = id;
    display.placeholder = 'mês/ano';
    display.autocomplete = 'off';
    display.maxLength = 20;
    display.value = monthLabel(real.value) || real.value;
    ['required', 'disabled', 'aria-invalid', 'aria-describedby'].forEach(function (attr) { if (real.hasAttribute(attr)) display.setAttribute(attr, real.getAttribute(attr)); });
    var minMonth = real.getAttribute('min') || '', maxMonth = real.getAttribute('max') || '';
    real.id = id + '-valor';
    real.removeAttribute('required');
    real.type = 'hidden';
    var panelId = id + '-meses';
    var toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'erp-month__toggle';
    toggle.setAttribute('aria-label', 'Abrir calendário de meses');
    toggle.setAttribute('aria-haspopup', 'dialog');
    toggle.setAttribute('aria-expanded', 'false');
    toggle.setAttribute('aria-controls', panelId);
    toggle.disabled = real.disabled;
    toggle.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>';
    var panel = document.createElement('div');
    panel.className = 'erp-month__panel';
    panel.id = panelId;
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-label', 'Escolha o mês');
    box.appendChild(display);
    box.appendChild(toggle);
    box.appendChild(real);
    box.appendChild(panel);
    var year = (/^(\d{4})/.exec(real.value || '') || [null, String(new Date().getFullYear())])[1] * 1;
    var commit = function (value) {
      var changed = real.value !== value;
      real.value = value;
      display.value = monthLabel(value);
      display.setCustomValidity('');
      display.setAttribute('aria-invalid', 'false');
      var holder = box.closest('.erp-field');
      var error = holder && $('.erp-field__error', holder);
      if (error) error.textContent = '';
      if (changed) {
        real.dispatchEvent(new Event('input', { bubbles: true }));
        real.dispatchEvent(new Event('change', { bubbles: true }));
      }
    };
    var render = function () {
      var selected = real.value, now = thisMonth(), html = '<div class="erp-month__head"><button type="button" class="erp-month__nav" data-step="-1" aria-label="Ano anterior">‹</button><strong aria-live="polite">' + year + '</strong><button type="button" class="erp-month__nav" data-step="1" aria-label="Próximo ano">›</button></div><div class="erp-month__grid">';
      MONTH_NAMES.forEach(function (name, i) {
        var value = year + '-' + ('0' + (i + 1)).slice(-2);
        var off = (minMonth !== '' && value < minMonth) || (maxMonth !== '' && value > maxMonth);
        html += '<button type="button" class="erp-month__cell' + (value === selected ? ' is-selected' : '') + (value === now ? ' is-today' : '') + '" data-value="' + value + '" aria-label="' + MONTH_FULL[i] + ' de ' + year + '"' + (value === selected ? ' aria-pressed="true"' : '') + (off ? ' disabled' : '') + '>' + name + '</button>';
      });
      html += '</div><div class="erp-month__foot"><button type="button" class="erp-btn erp-btn--sm erp-btn--ghost" data-value="">Limpar</button><button type="button" class="erp-btn erp-btn--sm" data-value="' + now + '"' + ((minMonth !== '' && now < minMonth) || (maxMonth !== '' && now > maxMonth) ? ' disabled' : '') + '>Este mês</button></div>';
      panel.innerHTML = html;
    };
    var open = function (keepFocus) {
      if (real.disabled) return;
      closeMonthPanels(box);
      year = (/^(\d{4})/.exec(real.value || '') || [null, String(new Date().getFullYear())])[1] * 1;
      render();
      box.classList.add('is-open');
      toggle.setAttribute('aria-expanded', 'true');
      var focus = $('.is-selected', panel) || $('.is-today', panel) || $('.erp-month__cell', panel);
      if (focus && !keepFocus) focus.focus();
    };
    var close = function (focusDisplay) {
      box.classList.remove('is-open');
      toggle.setAttribute('aria-expanded', 'false');
      if (focusDisplay) display.focus();
    };
    toggle.addEventListener('click', function () { if (box.classList.contains('is-open')) close(true); else open(false); });
    display.addEventListener('click', function () { if (!box.classList.contains('is-open')) open(true); });
    display.addEventListener('keydown', function (event) {
      if (event.key === 'ArrowDown') { event.preventDefault(); open(false); }
      if (event.key === 'Escape' && box.classList.contains('is-open')) { event.preventDefault(); close(false); }
    });
    display.addEventListener('change', function () {
      var value = monthParse(display.value);
      if (value === null || (value !== '' && ((minMonth !== '' && value < minMonth) || (maxMonth !== '' && value > maxMonth)))) {
        display.setCustomValidity('Escolha o mês e o ano, ex.: ' + monthLabel(thisMonth()) + '.');
        real.value = '';
        return;
      }
      commit(value);
    });
    panel.addEventListener('click', function (event) {
      var nav = event.target.closest('[data-step]');
      if (nav) { year += parseInt(nav.getAttribute('data-step'), 10); render(); $('[data-step="' + nav.getAttribute('data-step') + '"]', panel).focus(); return; }
      var pick = event.target.closest('[data-value]');
      if (pick) { commit(pick.getAttribute('data-value')); close(true); }
    });
    panel.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') { event.preventDefault(); close(true); return; }
      var cell = event.target.closest('.erp-month__cell');
      if (!cell) return;
      var cells = $$('.erp-month__cell', panel), i = cells.indexOf(cell), move = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -3, ArrowDown: 3 }[event.key];
      if (move === undefined) return;
      event.preventDefault();
      var next = i + move;
      if (next < 0 || next > 11) { year += next < 0 ? -1 : 1; render(); cells = $$('.erp-month__cell', panel); next = (next + 12) % 12; }
      cells[next].focus();
    });
  };
  $$('input[type="month"], input[data-erp-month]').forEach(enhanceMonth);
  document.addEventListener('click', function (event) { if (event.target.isConnected && !event.target.closest('.erp-month')) closeMonthPanels(null); });

  /* Opções de cadastros ligados (ADR 0152): a lista mostra só o que combina com o condomínio e com
     os campos de 'ref_match' do formulário (ex.: contas de despesa num lançamento de despesa). */
  $$('select[data-erp-ref-filter]').forEach(function (select) {
    var form = select.form;
    if (!form) return;
    var condo = form.querySelector('[name="condominium_id"]');
    var matchFields = {};
    $$('option', select).forEach(function (option) {
      Array.prototype.forEach.call(option.attributes, function (attr) {
        if (attr.name.indexOf('data-match-') === 0) matchFields[attr.name.slice(11).replace(/-/g, '_')] = true;
      });
    });
    var sources = Object.keys(matchFields).map(function (name) { return form.querySelector('[name="' + name + '"]'); }).filter(Boolean);
    if (condo && condo.tagName === 'SELECT') sources.push(condo);
    // Condomínio fixo (campo escondido, condomínio da barra superior): filtra uma vez, sem esperar mudança (ADR 0310).
    if (sources.length === 0 && !(condo && condo.value !== '')) return;
    var apply = function () {
      var condoValue = condo ? condo.value : '';
      $$('option', select).forEach(function (option) {
        if (option.value === '') return;
        var ok = !(condoValue !== '' && option.hasAttribute('data-condominium') && option.getAttribute('data-condominium') !== condoValue);
        Object.keys(matchFields).forEach(function (name) {
          var source = form.querySelector('[name="' + name + '"]');
          var attr = 'data-match-' + name.replace(/_/g, '-');
          if (ok && source && source.value !== '' && option.hasAttribute(attr) && option.getAttribute(attr) !== source.value) ok = false;
        });
        option.hidden = !ok;
        option.disabled = !ok;
        if (!ok && option.selected) select.value = '';
      });
      $$('optgroup', select).forEach(function (group) { group.hidden = $$('option', group).every(function (o) { return o.hidden; }); });
    };
    sources.forEach(function (source) { source.addEventListener('change', apply); });
    apply();
  });

  /* Validação de formulários no cliente (o servidor valida de novo) -------- */
  $$('form[data-erp-validate]').forEach(function (form) {
    form.setAttribute('novalidate', '');
    form.addEventListener('submit', function (event) {
      var firstInvalid = null;
      $$('input, select, textarea', form).forEach(function (field) {
        var holder = field.closest('.erp-field');
        var error = holder && $('.erp-field__error', holder);
        var ok = field.checkValidity();
        field.setAttribute('aria-invalid', String(!ok));
        if (error) { error.textContent = ok ? '' : (field.validationMessage || 'Campo inválido.'); }
        if (!ok && !firstInvalid) firstInvalid = field;
      });
      if (firstInvalid) { event.preventDefault(); firstInvalid.focus(); toast('Revise os campos destacados.', 'warning'); return; }
      if (form.hasAttribute('data-erp-pending')) { event.preventDefault(); toast(form.getAttribute('data-erp-pending'), 'warning'); }
    });
  });

  /* Resumo ao vivo dos formulários de lançamento ------------------------- */
  $$('[data-erp-summary]').forEach(function (summary) {
    var form = document.getElementById(summary.getAttribute('data-erp-summary'));
    if (!form) return;
    var sync = function () {
      $$('[data-erp-summary-for]', summary).forEach(function (dd) {
        var field = document.getElementById(dd.getAttribute('data-erp-summary-for'));
        var value = field ? (field.type === 'checkbox' ? (field.checked ? 'Sim' : 'Não') : field.value) : '';
        dd.textContent = value || '—';
      });
    };
    form.addEventListener('input', sync);
    form.addEventListener('change', sync);
    form.addEventListener('reset', function () { window.setTimeout(sync, 0); });
  });

  /* Ações que dependem de backend ainda não implementado ------------------- */
  document.addEventListener('click', function (event) {
    var trigger = event.target.closest('button[data-erp-pending], a[data-erp-pending]');
    if (!trigger || trigger.closest('form[data-erp-validate]') && trigger.type === 'submit') return;
    event.preventDefault();
    toast(trigger.getAttribute('data-erp-pending') || 'Operação pendente: o backend deste módulo ainda não foi implementado.', 'warning');
  });

  /* Formulários que pedem confirmação antes de enviar (ex.: fechar e reabrir a competência, AP-030) */
  $$('form[data-erp-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (!form.checkValidity()) return;
      // Botão com data-erp-no-confirm envia sem perguntar (ex.: "Gerar PDF para conferir" ao lado de "Gerar e enviar").
      var skip = event.submitter && event.submitter.hasAttribute('data-erp-no-confirm');
      if (form._erpConfirmed || skip) { form._erpConfirmed = false; } else {
        // Pergunta na modal do sistema; com o sim, envia de novo pelo mesmo botão (mantém name/value do submit).
        event.preventDefault();
        var submitter = event.submitter || $('[type="submit"]', form);
        if (submitter && !form.hasAttribute('data-confirm-action')) form.setAttribute('data-confirm-action', (submitter.textContent || submitter.value || '').trim());
        askFrom(form, 'data-erp-confirm').then(function (yes) {
          if (!yes) return;
          form._erpConfirmed = true;
          if (form.requestSubmit) form.requestSubmit(submitter && submitter.form === form ? submitter : undefined); else form.submit();
        });
        return;
      }
      var button = $('[type="submit"]', form);
      if (button) { button.classList.add('is-loading'); button.setAttribute('aria-busy', 'true'); window.setTimeout(function () { button.disabled = true; }, 0); }
    });
  });

  /* Telas que falam com a API REST (faturas, boletos, retornos): JSON com o CSRF no cabeçalho. */
  var esc = function (text) { var d = document.createElement('div'); d.textContent = text == null ? '' : String(text); return d.innerHTML; };
  var brl = function (cents) { return 'R$ ' + (cents / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
  var busy = function (button, on) { if (!button) return; button.disabled = on; button.classList.toggle('is-loading', on); if (on) button.setAttribute('aria-busy', 'true'); else button.removeAttribute('aria-busy'); };
  var reload = function () { window.setTimeout(function () { window.location.reload(); }, 700); };
  var apiClient = function (root) {
    var csrf = function () { return (($('[name="csrf"]', root) || {}).value || ''); };
    return function (method, url, body) {
      var options = { method: method, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf() } };
      if (body !== undefined) { options.headers['Content-Type'] = 'application/json'; options.body = JSON.stringify(body); }
      return fetch(url, options).then(function (response) {
        return response.json().catch(function () { return {}; }).then(function (json) {
          if (!response.ok) { var error = new Error((json.error && json.error.message) || 'Não foi possível concluir. Tente de novo.'); error.fields = json.error && json.error.fields; error.problems = json.error && json.error.problems; throw error; }
          return json;
        });
      }, function () { throw new Error('Não foi possível falar com o servidor. Tente de novo.'); });
    };
  };
  var openDialog = function (dialog) { if (dialog && typeof dialog.showModal === 'function') dialog.showModal(); };
  /* Erro do formulário na tela ([data-form-error], anunciado): mensagem vazia limpa. Devolve false se o formulário não tem a área. */
  var formError = function (form, message, focus) {
    var box = form && $('[data-form-error]', form);
    if (!box) return false;
    box.innerHTML = message ? '<div class="erp-alert erp-alert--danger" role="alert"><div>' + esc(message) + '</div></div>' : '';
    if (message && focus && typeof focus.focus === 'function') focus.focus();
    return true;
  };
  /* Primeiro campo inválido do formulário (validação do navegador), com a mensagem na área de erro. */
  var formValid = function (form) {
    var bad = $$('input, select, textarea', form).filter(function (el) { return !el.disabled && el.willValidate && !el.checkValidity(); })[0];
    if (!bad) { formError(form, ''); return true; }
    var label = bad.id ? $('label[for="' + bad.id + '"]', form) : null;
    formError(form, (label ? label.textContent.replace(/\s+/g, ' ').trim() + ': ' : '') + bad.validationMessage, bad);
    bad.setAttribute('aria-invalid', 'true');
    bad.addEventListener('input', function clear() { bad.removeAttribute('aria-invalid'); bad.removeEventListener('input', clear); });
    return false;
  };
  /* Envio multipart com progresso (Disco Virtual, ADR 0049 e 0052): CSRF no cabeçalho; resolve com o JSON. */
  var sendMultipart = function (url, csrfToken, body, onProgress) {
    return new Promise(function (resolve, reject) {
      var xhr = new XMLHttpRequest();
      xhr.open('POST', url);
      xhr.withCredentials = true;
      xhr.setRequestHeader('Accept', 'application/json');
      xhr.setRequestHeader('X-CSRF-Token', csrfToken);
      xhr.upload.addEventListener('progress', function (e) { if (e.lengthComputable && onProgress) onProgress(Math.round(e.loaded / e.total * 100)); });
      xhr.onerror = function () { reject(new Error('Não foi possível falar com o servidor. Tente de novo.')); };
      xhr.onload = function () {
        var json = {};
        try { json = JSON.parse(xhr.responseText || '{}'); } catch (e) { json = {}; }
        if (xhr.status >= 200 && xhr.status < 300) { resolve(json); return; }
        reject(new Error((json.error && json.error.message) || (xhr.status === 413 ? 'O arquivo passa do limite do servidor.' : 'Não foi possível enviar. Tente de novo.')));
      };
      xhr.send(body);
    });
  };
  var fileProblem = function (input, file) {
    var allowed = (input.getAttribute('accept') || '').split(',');
    var max = parseInt(input.getAttribute('data-max-bytes'), 10) || 20971520;
    if (allowed.indexOf('.' + (file.name.split('.').pop() || '').toLowerCase()) < 0) return 'Tipo de arquivo não aceito. Envie PDF, imagem, DOCX, XLSX, ODT, ODS, CSV, TXT ou XML.';
    if (file.size < 1 || file.size > max) return 'O arquivo está vazio ou passa de 20 MB.';
    return '';
  };
  /* Contas bancárias ativas do condomínio escolhido num <select>. */
  var loadBankAccounts = function (call, url, condoId, select) {
    select.innerHTML = '<option value="">' + (condoId ? 'Carregando…' : 'Escolha o condomínio') + '</option>';
    if (!condoId) return;
    call('GET', url + '?status=active&condominium_id=' + condoId)
      .then(function (json) {
        var list = json.data || [];
        select.innerHTML = '<option value="">' + (list.length ? 'Escolha' : 'Nenhuma conta bancária ativa') + '</option>' + list.map(function (account) {
          return '<option value="' + account.id + '"' + (account.is_main && list.length > 1 ? ' selected' : '') + '>' + esc(account.name + ' · ' + account.bank_code + ' · ' + account.account_number) + '</option>';
        }).join('');
        if (list.length === 1) select.value = String(list[0].id);
      })
      .catch(function (error) { select.innerHTML = '<option value="">Contas indisponíveis</option>'; toast(error.message, 'danger'); });
  };

  /* AP-032: gerar os boletos de toda a fatura emitida, em lotes, até não sobrar unidade sem boleto. */
  $$('[data-erp-invoices]').forEach(function (root) {
    var dialog = $('#invoice-boletos', root);
    var form = dialog && $('[data-invoice-boletos-form]', dialog);
    if (!form) return;
    var call = apiClient(root);
    var accounts = $('[data-invoice-boletos-accounts]', form);
    var progress = $('[data-invoice-boletos-progress]', form);
    var invoiceId = null;
    $$('[data-invoice-boletos]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        invoiceId = button.getAttribute('data-invoice-boletos');
        $('[data-invoice-boletos-label]', form).textContent = 'Fatura ' + button.getAttribute('data-label') + '.';
        progress.innerHTML = '';
        loadBankAccounts(call, root.getAttribute('data-accounts-api'), parseInt(button.getAttribute('data-condominium') || '0', 10), accounts);
        openDialog(dialog);
      });
    });
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!form.reportValidity() || !invoiceId) return;
      var button = $('[type="submit"]', form);
      var totals = { registered: 0, pending: 0, rejected: 0 };
      var refused = [];
      busy(button, true);
      var show = function (remaining, done) {
        progress.innerHTML = '<p><strong>' + totals.registered + '</strong> registrado(s) · ' + totals.pending + ' aguardando banco · ' + totals.rejected + ' recusado(s)' +
          (done ? '' : ' · faltam ' + remaining + '…') + '</p>' +
          (refused.length ? '<ul class="erp-muted">' + refused.map(function (r) { return '<li>' + esc(r.unit_label) + ': ' + esc(r.error || 'recusado') + '</li>'; }).join('') + '</ul>' : '');
      };
      var step = function () {
        call('POST', root.getAttribute('data-api') + '/' + invoiceId + '/bank-charges', { bank_account_id: parseInt(accounts.value, 10), limit: 20 })
          .then(function (json) {
            var d = json.data || {};
            ['registered', 'pending', 'rejected'].forEach(function (k) { totals[k] += (d.counts && d.counts[k]) || 0; });
            (d.processed || []).forEach(function (r) { if (r.status === 'rejected') refused.push(r); });
            if ((d.processed || []).length && d.remaining > 0) { show(d.remaining, false); step(); return; }
            show(0, true);
            busy(button, false);
            toast(totals.registered + totals.pending ? 'Boletos gerados: ' + (totals.registered + totals.pending) + '.' : 'Nenhuma unidade sem boleto nesta fatura.', totals.rejected ? 'warning' : 'success');
          })
          .catch(function (error) { busy(button, false); show(0, true); toast(error.message, 'danger'); });
      };
      step();
    });
  });

  /* CN-025 (ADR 0792): marcar as unidades conferidas na Prévia e emitir os boletos de uma vez, um por unidade. */
  $$('[data-erp-billing-issue]').forEach(function (root) {
    var call = apiClient(root);
    var dialog = $('#billing-issue', root);
    var form = dialog && $('[data-billing-issue-form]', dialog);
    var open = $('[data-billing-issue-open]', root);
    var all = $('[data-billing-issue-all]', root);
    if (!form || !open) return;
    var accounts = $('[data-billing-issue-accounts]', form);
    var progress = $('[data-billing-issue-progress]', form);
    var boxes = $$('[data-billing-issue-unit]', root).filter(function (b) { return !b.disabled; });
    var chosen = function () { return boxes.filter(function (b) { return b.checked; }).map(function (b) { return parseInt(b.value, 10); }); };
    var sync = function () {
      var n = chosen().length;
      $('[data-billing-issue-count]', open).textContent = String(n);
      open.disabled = n === 0;
      if (all) { all.checked = n > 0 && n === boxes.length; all.indeterminate = n > 0 && n < boxes.length; all.disabled = boxes.length === 0; }
    };
    boxes.forEach(function (b) { b.addEventListener('change', sync); });
    if (all) all.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = all.checked; }); sync(); });
    sync();
    open.addEventListener('click', function () {
      progress.innerHTML = '';
      $('[data-billing-issue-label]', form).textContent = chosen().length + ' unidade(s) marcada(s).';
      loadBankAccounts(call, root.getAttribute('data-accounts-api'), parseInt(root.getAttribute('data-condominium') || '0', 10), accounts);
      openDialog(dialog);
    });
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!form.reportValidity()) return;
      var button = $('[type="submit"]', form);
      var units = chosen();
      var totals = { registered: 0, pending: 0, rejected: 0 };
      var refused = [];
      var skipped = 0;
      busy(button, true);
      var show = function (remaining, done) {
        progress.innerHTML = '<p><strong>' + totals.registered + '</strong> registrado(s) · ' + totals.pending + ' aguardando banco · ' + totals.rejected + ' recusado(s)' +
          (done ? '' : ' · faltam ' + remaining + '…') + (done && skipped ? ' · ' + skipped + ' com boleto recusado antes (emita pela tela Boletos)' : '') + '</p>' +
          (refused.length ? '<ul class="erp-muted">' + refused.map(function (r) { return '<li>' + esc(r.unit_label) + ': ' + esc(r.error || 'recusado') + '</li>'; }).join('') + '</ul>' : '');
      };
      var step = function () {
        call('POST', root.getAttribute('data-api'), { condominium_id: parseInt(root.getAttribute('data-condominium'), 10), competence: root.getAttribute('data-competence'),
          unit_ids: units, bank_account_id: parseInt(accounts.value, 10), limit: 20 })
          .then(function (json) {
            var d = json.data || {};
            ['registered', 'pending', 'rejected'].forEach(function (k) { totals[k] += (d.counts && d.counts[k]) || 0; });
            (d.processed || []).forEach(function (r) { if (r.status === 'rejected') refused.push(r); });
            skipped = d.skipped_rejected || 0;
            if ((d.processed || []).length && d.remaining > 0) { show(d.remaining, false); step(); return; }
            show(0, true);
            busy(button, false);
            toast(totals.registered + totals.pending ? 'Boletos emitidos: ' + (totals.registered + totals.pending) + '.' : 'As unidades marcadas já têm boleto.', totals.rejected ? 'warning' : 'success');
          })
          .catch(function (error) { busy(button, false); show(0, true); toast(error.message, 'danger'); });
      };
      step();
    });
  });

  /* CN-025 (ADR 0801): Enviar aos moradores — boletos por e-mail e pelo WhatsApp do Talk, no ritmo, com andamento por unidade. */
  $$('[data-erp-charge-dispatch]').forEach(function (root) {
    var call = apiClient(root);
    var api = root.getAttribute('data-api');
    var condominium = parseInt(root.getAttribute('data-condominium') || '0', 10);
    var competence = root.getAttribute('data-competence');
    var canManage = root.getAttribute('data-can-manage') === '1';
    var body = $('[data-dispatch-body]', root);
    var start = $('[data-dispatch-start]', root);
    var timer = null;
    var tone = { sent: 'success', delivered: 'success', read: 'success', failed: 'danger', claimed: 'info', queued: 'info', skipped: 'plain', cancelled: 'plain', pending: 'plain' };
    var badge = function (status, label) { return '<span class="erp-badge erp-badge--' + (tone[status] || 'plain') + '">' + esc(label) + '</span>'; };
    var hour = function (h) { return String(h).padStart(2, '0') + 'h'; };
    var schedule = function (running) { if (timer) clearTimeout(timer); timer = running ? setTimeout(load, 15000) : null; };
    var renderItems = function (d) {
      var rows = (d.items || []).map(function (i) {
        var note = i.last_error || i.email_note || i.skip_reason || '';
        return '<tr><th scope="row" class="erp-nowrap">' + esc(i.unit_label) + '</th><td class="is-num erp-nowrap">' + brl(i.amount_cents) + '</td>' +
          '<td>' + badge(i.email_status, i.email_label) + '</td>' +
          '<td>' + badge(i.whatsapp_status, i.whatsapp_label) + (i.whatsapp_to ? ' <span class="erp-muted">' + esc(i.whatsapp_to) + '</span>' : '') + '</td>' +
          '<td class="erp-muted">' + esc(note) + '</td>' +
          '<td>' + (canManage && i.can_retry ? '<button type="button" class="erp-btn erp-btn--sm" data-dispatch-retry="' + i.id + '">Reenviar</button>' : '') + '</td></tr>';
      }).join('');
      return '<div class="erp-table-wrap" role="region" aria-label="Situação de cada unidade" tabindex="0"><table class="erp-table erp-report-table"><thead><tr><th scope="col">Unidade</th><th scope="col" class="is-num">Valor</th>' +
        '<th scope="col">E-mail</th><th scope="col">WhatsApp</th><th scope="col">Observação</th><th scope="col"><span class="erp-sr-only">Ações</span></th></tr></thead><tbody>' +
        (rows || '<tr><td colspan="6">Nenhuma unidade neste envio.</td></tr>') + '</tbody></table></div>';
    };
    var renderDispatch = function (d) {
      var c = d.counts || {};
      var actions = !canManage ? '' : (d.status === 'running' ? '<button type="button" class="erp-btn erp-btn--sm" data-dispatch-action="pause">Pausar</button>' : '') +
        (d.status === 'paused' ? '<button type="button" class="erp-btn erp-btn--sm erp-btn--primary" data-dispatch-action="resume">Retomar</button>' : '') +
        (d.status === 'running' || d.status === 'paused' ? ' <button type="button" class="erp-btn erp-btn--sm" data-dispatch-action="cancel">Cancelar o que falta</button>' : '');
      var done = (c.processed || 0) + (c.cancelled || 0);
      return '<div class="erp-dispatch" data-dispatch-id="' + d.id + '"><p><strong>Envio de ' + esc(d.created_at.slice(8, 10) + '/' + d.created_at.slice(5, 7) + ' às ' + d.created_at.slice(11, 16)) + '</strong>' +
        (d.created_by ? ' por ' + esc(d.created_by) : '') + ' · ' + badge(d.status === 'finished' ? 'sent' : (d.status === 'running' ? 'claimed' : 'plain'), d.status_label) +
        ' · ' + done + ' de ' + (c.total || 0) + ' unidade(s) · WhatsApp enviado ' + (c.whatsapp_sent || 0) + (c.whatsapp_failed ? ' · ' + c.whatsapp_failed + ' com falha' : '') + '</p>' +
        '<progress max="' + (c.total || 1) + '" value="' + done + '" style="width:100%">' + done + ' de ' + (c.total || 0) + '</progress>' +
        (actions ? '<p>' + actions + '</p>' : '') + renderItems(d) + '</div>';
    };
    var render = function (o, detail) {
      var e = o.eligible || {};
      var p = o.pace || {};
      var open = (o.dispatches || []).some(function (d) { return d.status === 'running' || d.status === 'paused'; });
      if (start) { start.hidden = !canManage || open || !e.charges; start.disabled = false; }
      body.innerHTML = '<p class="erp-muted">Ritmo: ' + (p.batch || 2) + ' unidade(s) a cada ' + (p.every_seconds || 60) + ' segundos, das ' + hour(p.from_hour || 8) + ' às ' + hour(p.to_hour || 20) +
        ' (Configurações › Administrativo, grupo Connect Talk). WhatsApp só para o responsável pelo pagamento com o telefone marcado "É WhatsApp"; e-mail só para quem autorizou a cobrança por e-mail.</p>' +
        (e.charges ? '<p><strong>' + e.charges + ' boleto(s) prontos para enviar</strong>: ' + e.with_email + ' com e-mail, ' + e.with_whatsapp + ' com WhatsApp' +
          (e.without_contact ? ', <strong>' + e.without_contact + ' sem nenhum dos dois</strong> (complete o cadastro em Pessoas)' : '') + '.</p>'
          : (o.dispatches || []).length ? '' : '<p>Nenhum boleto registrado e em aberto de ' + esc(competence.slice(5) + '/' + competence.slice(0, 4)) + ' para enviar. Emita os boletos acima primeiro.</p>') +
        (detail ? renderDispatch(detail) : '') +
        ((o.dispatches || []).length > 1 ? '<p class="erp-muted">Envios anteriores desta competência: ' + o.dispatches.slice(1).map(function (d) { return '#' + d.id + ' ' + esc(d.status_label); }).join(', ') + '.</p>' : '');
      schedule(detail && detail.status === 'running');
    };
    var load = function () {
      call('GET', api + '?' + new URLSearchParams({ condominium_id: String(condominium), competence: competence }).toString()).then(function (json) {
        var o = json.data || {};
        var latest = (o.dispatches || [])[0];
        if (!latest) { render(o, null); return; }
        return call('GET', api + '/' + latest.id).then(function (d) { render(o, d.data); });
      }).catch(function (error) { body.innerHTML = '<div class="erp-alert erp-alert--danger" role="alert"><div>' + esc(error.message) + '</div></div>'; });
    };
    if (start) start.addEventListener('click', function () {
      window.ErpUI.confirm({ title: 'Enviar os boletos aos moradores?', message: 'Cada unidade recebe o boleto por e-mail e pelo WhatsApp, aos poucos. Dá para pausar ou cancelar o que ainda não saiu.',
        confirmLabel: 'Enviar aos moradores', tone: 'primary' }).then(function (yes) {
        if (!yes) return;
        busy(start, true);
        call('POST', api, { condominium_id: condominium, competence: competence }).then(function () { busy(start, false); toast('Envio começou. O Talk manda aos poucos.', 'success'); load(); })
          .catch(function (error) { busy(start, false); toast(error.message, 'danger'); });
      });
    });
    body.addEventListener('click', function (event) {
      var action = event.target.closest('[data-dispatch-action]');
      var retry = event.target.closest('[data-dispatch-retry]');
      var box = event.target.closest('[data-dispatch-id]');
      if (action && box) {
        var name = action.getAttribute('data-dispatch-action');
        var go = function () {
          busy(action, true);
          call('POST', api + '/' + box.getAttribute('data-dispatch-id') + '/' + name, {}).then(load).catch(function (error) { busy(action, false); toast(error.message, 'danger'); });
        };
        if (name !== 'cancel') { go(); return; }
        window.ErpUI.confirm({ title: 'Cancelar o que falta?', message: 'As unidades que ainda não receberam ficam sem o envio. O que já saiu não volta.', confirmLabel: 'Cancelar o que falta', tone: 'danger' })
          .then(function (yes) { if (yes) go(); });
      } else if (retry) {
        busy(retry, true);
        call('POST', api + '/items/' + retry.getAttribute('data-dispatch-retry') + '/retry', {}).then(function () { toast('A unidade voltou para a fila.', 'success'); load(); })
          .catch(function (error) { busy(retry, false); toast(error.message, 'danger'); });
      }
    });
    load();
  });

  /* AP-032: faturas da cobrança pela API /api/v1/invoices (ADR 0033) ------------------ */
  $$('[data-erp-invoices]').forEach(function (root) {
    var api = root.getAttribute('data-api');
    var canManage = root.getAttribute('data-can-manage') === '1';
    var call = apiClient(root);

    /* Itens da fatura: valor por unidade e situação da conta a receber; em preparação, ajuste do valor. */
    var itemsDialog = $('#invoice-items', root);
    var itemsBody = itemsDialog && $('[data-invoice-items]', itemsDialog);
    var renderItems = function (invoice) {
      var editable = canManage && invoice.status === 'draft';
      var rows = (invoice.items || []).map(function (item) {
        var state = item.entry_id ? (item.paid_on ? 'Paga' : 'A receber') : (invoice.status === 'issued' ? '—' : 'Ainda não emitida');
        var amount = editable
          ? '<form class="erp-invoice-item" data-item="' + item.id + '"><label class="erp-sr-only" for="inv-item-' + item.id + '">Valor da unidade ' + esc(item.unit_label) + '</label>' +
            '<input class="erp-input erp-input--sm" id="inv-item-' + item.id + '" name="amount" inputmode="decimal" data-erp-money value="' + esc((item.amount_cents / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2 })) + '" required>' +
            '<button type="submit" class="erp-btn erp-btn--sm">Salvar</button></form>'
          : brl(item.amount_cents);
        return '<tr><td><strong>' + esc(item.unit_label) + '</strong></td><td class="is-num">' + amount + '</td><td>' + esc(state) + '</td></tr>';
      }).join('');
      itemsBody.innerHTML =
        '<p><strong>' + esc(invoice.type_name) + '</strong> · ' + esc(invoice.condominium_name) + ' · ' + esc(invoice.competence.slice(5) + '/' + invoice.competence.slice(0, 4)) +
        ' · ' + esc(invoice.status_label) + ' · total <strong data-invoice-total>' + brl(invoice.amount_cents) + '</strong></p>' +
        (editable ? '<p class="erp-muted">Ajuste o valor de uma unidade e salve. O total da fatura é recalculado.</p>' : '') +
        '<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Unidade</th><th class="is-num">Valor</th><th>Conta a receber</th></tr></thead><tbody>' +
        (rows || '<tr><td colspan="3">Nenhuma unidade ativa na fatura.</td></tr>') + '</tbody></table></div>';
      $$('form[data-item]', itemsBody).forEach(function (form) {
        form.addEventListener('submit', function (event) {
          event.preventDefault();
          var button = $('[type="submit"]', form);
          busy(button, true);
          call('PATCH', api + '/' + invoice.id + '/items/' + form.getAttribute('data-item'), { amount_cents: $('[name="amount"]', form).value.trim() })
            .then(function (json) { busy(button, false); toast('Valor da unidade atualizado.', 'success'); renderItems(json.data); itemsDialog._changed = true; })
            .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
        });
      });
    };
    if (itemsDialog) itemsDialog.addEventListener('close', function () { if (itemsDialog._changed) { itemsDialog._changed = false; window.location.reload(); } });
    $$('[data-invoice-open]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        if (!itemsDialog) return;
        itemsBody.innerHTML = '<p class="erp-muted">Carregando…</p>';
        if (typeof itemsDialog.showModal === 'function') itemsDialog.showModal();
        call('GET', api + '/' + button.getAttribute('data-invoice-open'))
          .then(function (json) { renderItems(json.data); })
          .catch(function (error) { itemsBody.innerHTML = '<div class="erp-alert erp-alert--danger" role="alert">' + esc(error.message) + '</div>'; });
      });
    });

    /* Emitir: cada item vira uma conta a receber da unidade (tudo ou nada). */
    $$('[data-invoice-issue]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        ErpUI.confirm({ title: 'Emitir a fatura ' + button.getAttribute('data-label') + '?', tone: 'danger',
          message: 'Cada unidade passa a ter uma conta a receber com o valor da fatura.\nDepois de emitida, os valores não podem mais ser ajustados.',
          undo: false, undoText: 'Para corrigir, cancele a fatura com um motivo e faça outra.', confirmLabel: 'Emitir fatura' }).then(function (yes) {
          if (!yes) return;
          busy(button, true);
          call('POST', api + '/' + button.getAttribute('data-invoice-issue') + '/issue', {})
            .then(function () { toast('Fatura emitida. As contas a receber das unidades foram geradas.', 'success'); reload(); })
            .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
        });
      });
    });

    /* Cancelar com motivo (5 a 255 caracteres). */
    var cancelDialog = $('#invoice-cancel', root);
    var cancelForm = cancelDialog && $('[data-invoice-cancel-form]', cancelDialog);
    $$('[data-invoice-cancel]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        if (!cancelDialog) return;
        cancelForm.reset();
        cancelForm.setAttribute('data-id', button.getAttribute('data-invoice-cancel'));
        $('[data-invoice-cancel-label]', cancelDialog).textContent = 'Fatura ' + button.getAttribute('data-label') + '.';
        if (typeof cancelDialog.showModal === 'function') cancelDialog.showModal();
      });
    });
    if (cancelForm) cancelForm.addEventListener('submit', function (event) {
      event.preventDefault();
      var reason = $('[name="reason"]', cancelForm).value.replace(/\s+/g, ' ').trim();
      if (reason.length < 5) { toast('Explique o motivo do cancelamento (pelo menos 5 caracteres).', 'warning'); return; }
      var button = $('[type="submit"]', cancelForm);
      busy(button, true);
      call('POST', api + '/' + cancelForm.getAttribute('data-id') + '/cancel', { reason: reason })
        .then(function () { cancelDialog.close(); toast('Fatura cancelada.', 'success'); reload(); })
        .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
    });

    /* Preparar: tipos de fatura ativos do padrão e do condomínio escolhido. */
    var prepareForm = $('[data-invoice-prepare-form]', root);
    if (prepareForm) {
      var condo = $('[name="condominium_id"]', prepareForm);
      var types = $('[data-invoice-types]', prepareForm);
      var method = $('[name="method"]', prepareForm);
      var amountLabel = $('[data-invoice-amount-label]', prepareForm);
      /* Vencimento segue a competência no dia padrão (Configurações › Financeiro, AP-157). */
      var competenceInput = $('[name="competence"]', prepareForm);
      var dueInput = $('[data-default-due-day]', prepareForm);
      if (competenceInput && dueInput) {
        competenceInput.addEventListener('change', function () {
          var day = ('0' + Math.min(28, Math.max(1, parseInt(dueInput.getAttribute('data-default-due-day') || '10', 10)))).slice(-2);
          if (/^\d{4}-\d{2}$/.test(competenceInput.value)) dueInput.value = competenceInput.value + '-' + day;
        });
      }
      var loadTypes = function () {
        var id = parseInt(condo.value || '0', 10);
        types.innerHTML = '<option value="">' + (id ? 'Carregando…' : 'Escolha o condomínio') + '</option>';
        if (!id) return;
        call('GET', root.getAttribute('data-types-api') + '?status=active&condominium_id=' + id)
          .then(function (json) {
            var list = json.data || [];
            types.innerHTML = '<option value="">' + (list.length ? 'Escolha' : 'Nenhum tipo de fatura ativo') + '</option>' + list.map(function (type) {
              var amount = parseInt(type.default_amount_cents || '0', 10);
              return '<option value="' + type.id + '">' + esc(type.name) + (amount > 0 ? ' (' + brl(amount) + ')' : '') + '</option>';
            }).join('');
          })
          .catch(function (error) { types.innerHTML = '<option value="">Tipos indisponíveis</option>'; toast(error.message, 'danger'); });
      };
      condo.addEventListener('change', loadTypes);
      $$('[data-erp-modal-open="invoice-prepare"]').forEach(function (b) { b.addEventListener('click', function () { if (types.options.length <= 1) loadTypes(); }); });
      /* Formas de rateio e participantes (ADR 0640). A lista de unidades aparece para escolher unidades ou informar
       * valores/percentuais do personalizado; o servidor confere de novo que tudo soma. */
      var participants = $('[name="participants"]', prepareForm);
      var blocksInput = $('[name="blocks"]', prepareForm);
      var blocksField = $('[data-invoice-blocks]', prepareForm);
      var unitsBox = $('[data-invoice-units]', prepareForm);
      var methodHelp = $('[data-invoice-method-help]', prepareForm);
      var unitsFor = null;
      var helps = {
        fixed: 'Cada unidade paga o mesmo valor informado.',
        equal: 'O total é dividido em partes iguais entre as unidades que participam; o centavo que sobra vai para as primeiras.',
        fraction: 'O total é dividido pela fração ideal de cada unidade (cadastro da unidade).',
        percent: 'O total é dividido pelo percentual definido de cada unidade (cadastro da unidade). Os percentuais precisam somar 100%.',
        parking: 'O total é dividido pelo número de vagas de garagem de cada unidade; a unidade sem vaga não paga.',
        custom: 'Informe o valor de cada unidade, ou o total acima e o percentual de cada uma (somando 100%).'
      };
      var chosenBlocks = function () {
        return blocksInput.value.split(',').map(function (b) { return b.trim().toLowerCase(); }).filter(Boolean);
      };
      /* Unidade que entra na fatura: escolhida uma a uma, ou (todas/blocos) não isenta e do bloco escolhido. */
      var inInvoice = function (row) {
        if (participants.value === 'units') return $('[data-unit-pick]', row).checked;
        if (row.getAttribute('data-exempt') === '1') return false;
        return participants.value !== 'blocks' || chosenBlocks().indexOf(row.getAttribute('data-block').toLowerCase()) !== -1;
      };
      var refresh = function () {
        var custom = method.value === 'custom';
        var picking = participants.value === 'units';
        amountLabel.textContent = method.value === 'fixed' ? 'Valor por unidade (R$)' : (custom ? 'Total a ratear pelos percentuais (R$)' : 'Valor total a ratear (R$)');
        methodHelp.textContent = helps[method.value] || '';
        blocksField.hidden = participants.value !== 'blocks';
        blocksInput.required = participants.value === 'blocks';
        unitsBox.hidden = !(custom || picking);
        if (!unitsBox.hidden) loadUnits();
        $$('[data-col="pick"]', unitsBox).forEach(function (cell) { cell.hidden = !picking; });
        $$('[data-col="custom"]', unitsBox).forEach(function (cell) { cell.hidden = !custom; });
        $$('tr[data-unit]', unitsBox).forEach(function (row) { row.classList.toggle('erp-muted', !picking && !inInvoice(row)); });
      };
      var loadUnits = function () {
        var id = parseInt(condo.value || '0', 10);
        if (!id || unitsFor === id) return;
        unitsFor = id;
        unitsBox.innerHTML = '<p class="erp-muted">Carregando as unidades…</p>';
        call('GET', root.getAttribute('data-units-api') + '?condominium_id=' + id + '&per_page=500')
          .then(function (json) {
            var list = (json.data || []).filter(function (u) { return (u.status || 'active') === 'active'; });
            if (!list.length) { unitsBox.innerHTML = '<p class="erp-muted">O condomínio não tem unidades ativas.</p>'; return; }
            unitsBox.innerHTML = '<div class="erp-table-wrap" role="region" aria-label="Unidades da fatura" tabindex="0"><table class="erp-table"><thead><tr>' +
              '<th data-col="pick">Participa</th><th>Unidade</th><th>Bloco</th><th class="is-num" data-col="custom">Valor (R$)</th><th class="is-num" data-col="custom">Percentual (%)</th></tr></thead><tbody>' +
              list.map(function (u) {
                var label = esc(u.label || ('#' + u.id));
                var exempt = parseInt(u.apportionment_exempt || '0', 10) ? '1' : '0';
                return '<tr data-unit="' + u.id + '" data-block="' + esc(u.block || '') + '" data-exempt="' + exempt + '">' +
                  '<td data-col="pick"><input type="checkbox" aria-label="Unidade ' + label + ' participa" data-unit-pick></td>' +
                  '<td>' + label + (exempt === '1' ? ' <small class="erp-muted">isenta de rateio</small>' : '') + '</td><td>' + esc(u.block || '—') + '</td>' +
                  '<td class="is-num" data-col="custom"><input class="erp-input" inputmode="decimal" aria-label="Valor da unidade ' + label + '" data-unit-amount></td>' +
                  '<td class="is-num" data-col="custom"><input class="erp-input" inputmode="decimal" aria-label="Percentual da unidade ' + label + '" data-unit-percent></td></tr>';
              }).join('') + '</tbody></table></div>';
            $$('[data-unit-pick]', unitsBox).forEach(function (box) { box.addEventListener('change', refresh); });
            refresh();
          })
          .catch(function (error) { unitsFor = null; unitsBox.innerHTML = '<p class="erp-muted">Unidades indisponíveis.</p>'; toast(error.message, 'danger'); });
      };
      method.addEventListener('change', refresh);
      participants.addEventListener('change', refresh);
      blocksInput.addEventListener('input', refresh);
      condo.addEventListener('change', function () { unitsFor = null; if (!unitsBox.hidden) loadUnits(); });
      refresh();
      prepareForm.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!prepareForm.reportValidity()) return;
        var body = {};
        ['condominium_id', 'invoice_type_id', 'competence', 'due_on', 'method', 'participants', 'amount_cents', 'notes'].forEach(function (name) { var field = $('[name="' + name + '"]', prepareForm); if (field && field.value.trim() !== '') body[name] = field.value.trim(); });
        if (participants.value === 'blocks') body.blocks = blocksInput.value.trim();
        var rows = $$('tr[data-unit]', unitsBox).filter(inInvoice);
        if (participants.value === 'units') {
          body.unit_ids = rows.map(function (row) { return parseInt(row.getAttribute('data-unit'), 10); });
          if (!body.unit_ids.length) { toast('Marque as unidades que participam da fatura.', 'danger'); return; }
        }
        if (method.value === 'custom') {
          var amounts = {};
          var percents = {};
          rows.forEach(function (row) {
            var id = row.getAttribute('data-unit');
            var amount = $('[data-unit-amount]', row).value.trim();
            var percent = $('[data-unit-percent]', row).value.trim();
            if (amount !== '') amounts[id] = amount;
            if (percent !== '') percents[id] = percent;
          });
          if (Object.keys(amounts).length) body.unit_amounts = amounts;
          if (Object.keys(percents).length) body.unit_percents = percents;
        }
        var button = $('[type="submit"]', prepareForm);
        busy(button, true);
        call('POST', api, body)
          .then(function (json) { toast('Fatura preparada com ' + ((json.data && json.data.units_count) || 0) + ' unidade(s). Confira os valores e emita.', 'success'); reload(); })
          .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
      });
    }
  });

  /* Dar baixa na linha e estornar a baixa na ficha (teste do manual 8.6 e 9.9, 01/12/2026): ADR 0191 e 0192. ------- */
  $$('[data-erp-entry-actions]').forEach(function (root) {
    var call = apiClient(root);
    var firstProblem = function (error) {
      var list = Array.isArray(error.problems) ? error.problems : (error.problems && typeof error.problems === 'object' ? Object.values(error.problems) : []);
      var first = list[0];
      return first && first.message ? first.message : error.message;
    };
    var today = function () { var d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };
    $$('[data-entry-settle]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        var account = parseInt(button.getAttribute('data-account') || '0', 10);
        if (!account) {
          ErpUI.alert({ title: 'Falta a conta bancária', message: 'Este lançamento não tem conta bancária. Abra a ficha, escolha a conta e preencha "Pago em".', confirmLabel: 'Abrir a ficha' })
            .then(function () { window.location.href = button.getAttribute('data-href'); });
          return;
        }
        var field = document.createElement('div');
        var dateLabel = document.createElement('label');
        dateLabel.className = 'erp-field';
        dateLabel.innerHTML = '<span class="erp-field__label">Data do pagamento</span>';
        var date = document.createElement('input');
        date.type = 'date'; date.className = 'erp-input'; date.value = today(); date.max = today(); date.required = true;
        dateLabel.appendChild(date);
        field.appendChild(dateLabel);
        /* ADR 0749: comprovante do banco junto com a baixa (opcional); sai na prestação de contas logo depois da conta. */
        var proof = null;
        if (root.getAttribute('data-attach-api')) {
          var proofLabel = document.createElement('label');
          proofLabel.className = 'erp-field';
          proofLabel.innerHTML = '<span class="erp-field__label">Comprovante de pagamento (opcional)</span>';
          proof = document.createElement('input');
          proof.type = 'file'; proof.className = 'erp-input'; proof.accept = '.pdf,.jpg,.jpeg,.png,.webp';
          proof.setAttribute('data-cx-upload', 'off');
          proofLabel.appendChild(proof);
          var proofHint = document.createElement('span');
          proofHint.className = 'erp-field__hint';
          proofHint.textContent = 'PDF ou foto, até 20 MB. Sai na prestação de contas logo depois da conta.';
          proofLabel.appendChild(proofHint);
          field.appendChild(proofLabel);
        }
        ErpUI.confirm({ title: 'Dar baixa em ' + (button.getAttribute('data-label') || 'esta conta') + '?', tone: 'primary', field: field, focus: date,
          message: button.getAttribute('data-amount') + ', na conta bancária do lançamento. A conta sai desta lista e vai para os pagos.',
          undo: true, undoText: 'Na ficha do lançamento há o botão Estornar a baixa.', confirmLabel: 'Dar baixa' }).then(function (yes) {
          if (!yes) return;
          busy(button, true);
          call('POST', root.getAttribute('data-settle-api'), { condominium_id: parseInt(button.getAttribute('data-condominium'), 10), bank_account_id: account,
            paid_on: date.value || today(), entry_ids: [parseInt(button.getAttribute('data-entry-settle'), 10)] })
            .then(function () {
              var file = proof && proof.files && proof.files[0];
              if (!file) { toast('Baixa feita.', 'success'); reload(); return; }
              if (file.size < 1 || file.size > 20971520) { toast('Baixa feita, mas o comprovante está vazio ou passa de 20 MB. Anexe na ficha.', 'warning'); reload(); return; }
              var body = new FormData();
              body.append('kind', 'comprovante');
              body.append('file', file);
              var token = (($('[name="csrf"]', root) || {}).value || '');
              return sendMultipart(root.getAttribute('data-attach-api').replace('__ID__', button.getAttribute('data-entry-settle')), token, body)
                .then(function () { toast('Baixa feita e comprovante anexado.', 'success'); reload(); })
                .catch(function (error) { toast('Baixa feita, mas o comprovante não foi anexado: ' + error.message + ' Anexe na ficha.', 'warning'); reload(); });
            })
            .catch(function (error) { busy(button, false); toast(firstProblem(error), 'danger'); });
        });
      });
    });
    $$('[data-entry-unsettle]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        var field = document.createElement('label');
        field.className = 'erp-field';
        field.innerHTML = '<span class="erp-field__label">Motivo do estorno</span>';
        var reason = document.createElement('input');
        reason.type = 'text'; reason.className = 'erp-input'; reason.minLength = 5; reason.maxLength = 255; reason.required = true;
        reason.placeholder = 'Ex.: baixa lançada na conta errada';
        field.appendChild(reason);
        ErpUI.confirm({ title: 'Estornar a baixa desta conta?', tone: 'warning', field: field, focus: reason,
          message: 'A conta volta para em aberto. O motivo fica no histórico.', undo: true, undoText: 'Depois é só dar baixa de novo.', confirmLabel: 'Estornar a baixa' }).then(function (yes) {
          if (!yes) return;
          busy(button, true);
          call('POST', root.getAttribute('data-unsettle-api'), { condominium_id: parseInt(button.getAttribute('data-condominium'), 10),
            entry_ids: [parseInt(button.getAttribute('data-entry-unsettle'), 10)], reason: reason.value.trim() })
            .then(function () { toast('Baixa estornada: a conta voltou para em aberto.', 'success'); reload(); })
            .catch(function (error) { busy(button, false); toast(firstProblem(error), 'danger'); });
        });
      });
    });
  });

  /* AP-035: boletos pela API /api/v1/bank-charges (ADR 0035, 0038 e 0156) ------- */
  $$('[data-erp-bank-charges]').forEach(function (root) {
    var api = root.getAttribute('data-api');
    var call = apiClient(root);

    $$('[data-charge-copy]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        var line = button.getAttribute('data-charge-copy');
        var label = button.getAttribute('data-copy-label') || 'a linha digitável';
        var done = function () { toast('Copiado: ' + label + '.', 'success', { quiet: true }); };
        if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(line).then(done, function () { ErpUI.copy(label, line); });
        else ErpUI.copy(label, line);
      });
    });

    /* Pix no balcão (ADR 0768): abre o QR Code e o copia e cola do boleto, gerados no servidor. */
    var pixDialog = $('[data-charge-pix-dialog]', root);
    if (pixDialog) {
      var pixCode = $('[data-pix-code]', pixDialog);
      var pixQr = $('[data-pix-qr]', pixDialog);
      var pixText = function (selector, text) { $(selector, pixDialog).textContent = text; };
      var money = function (cents) { return (cents / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }); };
      var day = function (iso) { var p = String(iso || '').split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : ''; };
      var pixMessage = function (text) { pixQr.textContent = ''; var p = document.createElement('p'); p.className = 'erp-muted'; p.textContent = text; pixQr.appendChild(p); };
      $('[data-pix-copy]', pixDialog).addEventListener('click', function () {
        var code = pixCode.value;
        if (!code) return;
        var done = function () { toast('Copiado: o Pix copia e cola.', 'success', { quiet: true }); };
        if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(code).then(done, function () { ErpUI.copy('o Pix copia e cola', code); });
        else ErpUI.copy('o Pix copia e cola', code);
      });
      $$('[data-charge-pix]', root).forEach(function (button) {
        button.addEventListener('click', function () {
          pixCode.value = '';
          pixMessage('Carregando o QR Code…');
          pixText('[data-pix-who]', ''); pixText('[data-pix-amount]', ''); pixText('[data-pix-due]', '');
          $('[data-pix-test]', pixDialog).hidden = true;
          pixDialog._erpTrigger = button;
          openDialog(pixDialog);
          call('GET', api + '/' + button.getAttribute('data-charge-pix') + '/pix').then(function (json) {
            var d = json.data || {};
            pixCode.value = d.pix_copy_paste || '';
            if (d.qr_svg) pixQr.innerHTML = d.qr_svg; else pixMessage('Não deu para desenhar o QR Code aqui. Use o copia e cola.');
            pixText('[data-pix-who]', [d.payer_name, d.unit_label ? 'Unidade ' + d.unit_label : '', 'Boleto ' + (d.our_number || '')].filter(Boolean).join(' · '));
            pixText('[data-pix-amount]', money(d.amount_cents || 0));
            pixText('[data-pix-due]', d.due_on ? 'vence em ' + day(d.due_on) : '');
            $('[data-pix-test]', pixDialog).hidden = !d.test;
          }).catch(function (error) { pixMessage(error.message); });
        });
      });
    }

    /* Consultar no banco: o título pendente pode ter sido registrado (ou recusado). */
    $$('[data-charge-refresh]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        busy(button, true);
        call('POST', api + '/' + button.getAttribute('data-charge-refresh') + '/refresh', {})
          .then(function (json) { toast('Situação no banco: ' + ((json.data && json.data.status_label) || 'atualizada') + '.', 'success'); reload(); })
          .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
      });
    });

    /* Ambiente de teste do Inter e da Cora: simula o pagamento no banco e consulta; a baixa passa pela conciliação. */
    $$('[data-charge-simulate]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        ErpUI.confirm({ title: 'Simular o pagamento do boleto ' + button.getAttribute('data-label') + '?', tone: 'warning',
          message: 'É só no ambiente de testes do banco: nenhum dinheiro de verdade se move.\nO banco marca o boleto como pago e a conta a receber é baixada como paga no ERP.',
          undo: false, undoText: 'A baixa fica registrada como se o morador tivesse pago.', confirmLabel: 'Simular pagamento' }).then(function (yes) {
          if (!yes) return;
          busy(button, true);
          call('POST', api + '/' + button.getAttribute('data-charge-simulate') + '/simulate-payment', { method: button.getAttribute('data-method') || 'BOLETO' })
            .then(function (json) { toast('Situação depois da simulação: ' + ((json.data && json.data.status_label) || 'atualizada') + '.', 'success'); reload(); })
            .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
        });
      });
    });

    $$('[data-charge-cancel]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        ErpUI.confirm({ title: 'Cancelar o boleto ' + button.getAttribute('data-label') + ' no banco?', tone: 'danger',
          message: 'O ERP pede ao banco o cancelamento (baixa) do boleto. Depois disso, o boleto e o Pix dele deixam de poder ser pagos.\nA conta a receber da unidade continua em aberto: dá para emitir um boleto novo para ela.',
          undo: false, undoText: 'O banco não reativa um boleto cancelado.', confirmLabel: 'Cancelar boleto', cancelLabel: 'Manter boleto' }).then(function (yes) {
          if (!yes) return;
          busy(button, true);
          call('POST', api + '/' + button.getAttribute('data-charge-cancel') + '/cancel', {})
            .then(function () { toast('Boleto cancelado.', 'success'); reload(); })
            .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
        });
      });
    });

    /* Emitir de novo só esta unidade (teste do manual 10.10): boleto cancelado ou recusado, mesma conta a receber e conta bancária. */
    $$('[data-charge-reissue]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        ErpUI.confirm({ title: 'Emitir um boleto novo para ' + (button.getAttribute('data-label') || 'esta conta') + '?', tone: 'warning',
          message: 'Sai um boleto novo só para esta conta a receber, na mesma conta bancária. As outras unidades não mudam.',
          undo: true, confirmLabel: 'Emitir de novo' }).then(function (yes) {
          if (!yes) return;
          busy(button, true);
          call('POST', api, { entry_id: parseInt(button.getAttribute('data-charge-reissue'), 10), bank_account_id: parseInt(button.getAttribute('data-account'), 10) })
            .then(function (json) { var c = json.data || {}; toast('Boleto ' + (c.our_number || '') + ': ' + (c.status_label || 'emitido') + '.', c.status === 'rejected' ? 'warning' : 'success'); reload(); })
            .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
        });
      });
    });

    /* Emitir: conta a receber válida e em aberto do condomínio, mais a conta bancária. */
    var form = $('[data-charge-issue-form]', root);
    if (!form) return;
    var condo = $('[name="condominium_id"]', form);
    var accounts = $('[data-charge-accounts]', form);
    var entries = $('[data-charge-entries]', form);
    var search = $('[data-charge-search]', form);
    var timer = null;
    var loadEntries = function () {
      var id = parseInt(condo.value || '0', 10);
      entries.innerHTML = '<option value="">' + (id ? 'Carregando…' : 'Escolha o condomínio') + '</option>';
      if (!id) return;
      var q = search.value.trim();
      // Teste do manual 10.10: a unidade primeiro. ADR 0792: a conta da fatura já vem com a água, o gás e o rateio
      // somados (um boleto só por unidade); o que vai junto não aparece sozinho.
      call('GET', root.getAttribute('data-issuable-api') + '?condominium_id=' + id + (q ? '&q=' + encodeURIComponent(q) : ''))
        .then(function (json) {
          var list = json.data || [];
          entries.innerHTML = '<option value="">' + (list.length ? 'Escolha' : 'Nenhuma conta a receber em aberto') + '</option>' + list.map(function (entry) {
            var due = entry.due_on ? entry.due_on.slice(8, 10) + '/' + entry.due_on.slice(5, 7) + '/' + entry.due_on.slice(0, 4) : '';
            var unit = entry.unit_label ? 'Unidade ' + entry.unit_label + ' · ' : '';
            var extra = (entry.bundled || []).length ? ' + ' + entry.bundled.map(function (b) { return (b.description || '').split(' ')[0]; }).join(' + ') : '';
            return '<option value="' + entry.id + '">' + esc(unit + entry.description + extra + ' · vence ' + due + ' · ' + brl(entry.amount_cents || 0)) + '</option>';
          }).join('');
        })
        .catch(function (error) { entries.innerHTML = '<option value="">Contas a receber indisponíveis</option>'; toast(error.message, 'danger'); });
    };
    var loadAll = function () { loadBankAccounts(call, root.getAttribute('data-accounts-api'), parseInt(condo.value || '0', 10), accounts); loadEntries(); };
    condo.addEventListener('change', loadAll);
    search.addEventListener('input', function () { window.clearTimeout(timer); timer = window.setTimeout(loadEntries, 350); });
    search.addEventListener('keydown', function (event) { if (event.key === 'Enter') { event.preventDefault(); window.clearTimeout(timer); loadEntries(); } });
    $$('[data-erp-modal-open="charge-issue"]').forEach(function (b) { b.addEventListener('click', function () { if (accounts.options.length <= 1) loadAll(); }); });
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!form.reportValidity()) return;
      var button = $('[type="submit"]', form);
      busy(button, true);
      call('POST', api, { entry_id: parseInt(entries.value, 10), bank_account_id: parseInt(accounts.value, 10) })
        .then(function (json) {
          var charge = json.data || {};
          toast(charge.status === 'registered' ? 'Boleto ' + charge.our_number + ' registrado no banco.' : 'Boleto ' + (charge.our_number || '') + ': ' + (charge.status_label || 'aguardando banco') + '.', charge.status === 'rejected' ? 'warning' : 'success');
          reload();
        })
        .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
    });
  });

  /* AP-036: importar o arquivo de retorno pela API /api/v1/bank-returns (texto até 2 MB). */
  $$('[data-erp-bank-return]').forEach(function (root) {
    var call = apiClient(root);
    var form = $('[data-bank-return-form]', root);
    var result = $('[data-bank-return-result]', root);
    if (!form) return;
    var condo = $('[name="condominium_id"]', form);
    var accounts = $('[data-return-accounts]', form);
    var fileInput = $('[name="file"]', form);
    var kinds = { paid: 'Pagamento', registered: 'Registro', rejected: 'Recusa', cancelled: 'Baixa pelo banco' };
    var tones = { applied: 'success', duplicate: 'plain', divergence: 'warning', unknown_charge: 'danger' };
    var load = function () { loadBankAccounts(call, root.getAttribute('data-accounts-api'), parseInt(condo.value || '0', 10), accounts); };
    condo.addEventListener('change', load);
    load();
    var render = function (data) {
      var file = data.file || {};
      var events = data.events || [];
      $('[data-bank-return-summary]', result).innerHTML = (data.duplicate_file ? '<strong>Este arquivo já tinha sido importado</strong>; nada foi processado de novo. ' : '') +
        esc(file.filename) + ' · ' + (file.events_count || 0) + ' ocorrência(s) · ' + (file.applied_count || 0) + ' aplicada(s) · ' + (file.divergence_count || 0) + ' divergência(s) · total ' + brl(file.total_cents || 0);
      $('[data-bank-return-events]', result).innerHTML = events.length
        ? '<div class="erp-table-wrap"><table class="erp-table"><thead><tr><th>Nosso número</th><th>Ocorrência</th><th>Data</th><th class="is-num">Valor</th><th>Resultado</th></tr></thead><tbody>' +
          events.map(function (e) {
            var day = e.occurred_on ? e.occurred_on.slice(8, 10) + '/' + e.occurred_on.slice(5, 7) + '/' + e.occurred_on.slice(0, 4) : '—';
            return '<tr><td><strong>' + esc(e.our_number) + '</strong></td><td>' + esc(kinds[e.kind] || e.kind) + '</td><td>' + esc(day) + '</td><td class="is-num">' + (e.amount_cents == null ? '—' : brl(e.amount_cents)) + '</td>' +
              '<td><span class="erp-badge erp-badge--' + (tones[e.outcome] || 'plain') + '">' + esc(e.outcome_label) + '</span>' + (e.note ? '<small class="erp-muted">' + esc(e.note) + '</small>' : '') + '</td></tr>';
          }).join('') + '</tbody></table></div>'
        : '<p class="erp-muted">Nenhuma ocorrência nova no arquivo (as repetidas de outros arquivos são ignoradas).</p>';
      result.hidden = false;
      result.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!form.reportValidity()) return;
      var file = fileInput.files && fileInput.files[0];
      if (!file) return;
      if (file.size > 2000000) { toast('O arquivo passa de 2 MB.', 'warning'); return; }
      var button = $('[type="submit"]', form);
      busy(button, true);
      var reader = new FileReader();
      reader.onerror = function () { busy(button, false); toast('Não foi possível ler o arquivo.', 'danger'); };
      reader.onload = function () {
        call('POST', root.getAttribute('data-api'), { bank_account_id: parseInt(accounts.value, 10), filename: file.name, content: String(reader.result || '') })
          .then(function (json) {
            busy(button, false);
            var data = json.data || json;
            render(data);
            var divergences = (data.file && data.file.divergence_count) || 0;
            toast(data.duplicate_file ? 'Arquivo já importado antes.' : (divergences ? 'Retorno importado com ' + divergences + ' divergência(s) para revisar.' : 'Retorno importado.'), divergences || data.duplicate_file ? 'warning' : 'success');
            form.reset();
            load();
          })
          .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
      };
      reader.readAsText(file);
    });
  });

  /* AP-171 (ADR 0158): credencial do Banco Inter pela tela. Os arquivos vão em base64 dentro do JSON; o servidor
     abre o ZIP em memória, testa e só então grava. O endereço do webhook aparece uma vez no resultado. */
  $$('[data-erp-bank-credentials]').forEach(function (root) {
    var call = apiClient(root);
    var api = root.getAttribute('data-api');
    var form = $('[data-bank-credential-form]', root);
    var result = $('[data-bank-credential-result]', root);
    var show = function (tone, html) { if (!result) return; result.className = 'erp-alert erp-alert--' + tone; result.innerHTML = '<div>' + html + '</div>'; result.hidden = false; };
    var readB64 = function (file) {
      return new Promise(function (resolve, reject) {
        var reader = new FileReader();
        reader.onerror = function () { reject(new Error('Não foi possível ler ' + file.name + '.')); };
        reader.onload = function () { var text = String(reader.result || ''); resolve({ name: file.name, content: text.slice(text.indexOf(',') + 1) }); };
        reader.readAsDataURL(file);
      });
    };
    $$('[data-bank-credential-test]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        busy(button, true);
        call('POST', api + '/' + button.getAttribute('data-bank-credential-test') + '/test', {})
          .then(function (json) { busy(button, false); var d = json.data || {}; toast(d.message || 'Teste concluído.', d.connected ? 'success' : 'warning'); })
          .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
      });
    });
    $$('[data-bank-credential-remove]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        ErpUI.confirm({ title: 'Remover a credencial do banco da conta ' + button.getAttribute('data-label') + '?', tone: 'danger',
          message: 'O certificado e a chave guardados no cofre são apagados, e a conta volta para o banco de testes interno.\nOs boletos já emitidos continuam no banco.',
          undo: true, undoText: 'Para voltar, cadastre a credencial de novo nesta tela.', confirmLabel: 'Remover credencial' }).then(function (yes) {
          if (!yes) return;
          busy(button, true);
          call('DELETE', api + '/' + button.getAttribute('data-bank-credential-remove'))
            .then(function () { toast('Credencial removida.', 'success'); reload(); })
            .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
        });
      });
    });
    if (!form) return;
    /* Cora (ADR 0322) não usa client secret: o campo some e deixa de ser obrigatório. Sicoob (ADR 0633): o secret
       vira o access token do sandbox, pede o número do cliente e o certificado fica opcional. */
    var accountSelect = $('[data-bank-credential-account]', form);
    var secretField = $('[data-bank-credential-secret]', form);
    var numberField = $('[data-bank-credential-client-number]', form);
    var filesField = $('[data-bank-credential-files]', form);
    var flag = function (name, fallback) { var opt = accountSelect && accountSelect.options[accountSelect.selectedIndex]; return opt ? opt.getAttribute(name) === '1' : fallback; };
    var needsSecret = function () { var opt = accountSelect && accountSelect.options[accountSelect.selectedIndex]; return !opt || opt.getAttribute('data-needs-secret') !== '0'; };
    var needsNumber = function () { return flag('data-needs-client-number', false); };
    var needsCertificate = function () { var opt = accountSelect && accountSelect.options[accountSelect.selectedIndex]; return !opt || opt.getAttribute('data-needs-certificate') !== '0'; };
    var syncSecret = function () {
      if (secretField) {
        var need = needsSecret();
        secretField.hidden = !need;
        $('[name="client_secret"]', form).required = need;
        var label = $('[data-bank-credential-secret-label]', form);
        if (label) label.textContent = needsNumber() ? 'Access token do sandbox' : 'Client secret';
      }
      if (numberField) { numberField.hidden = !needsNumber(); $('[name="client_number"]', form).required = needsNumber(); }
      if (filesField) { $('[name="files"]', form).required = needsCertificate(); }
    };
    if (accountSelect) { accountSelect.addEventListener('change', syncSecret); syncSecret(); }
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!form.reportValidity()) return;
      var input = $('[name="files"]', form);
      var files = Array.prototype.slice.call(input.files || []);
      if ((!files.length && needsCertificate()) || files.length > 4) { toast('Escolha o ZIP do banco ou os arquivos .crt e .key.', 'warning'); return; }
      if (files.some(function (f) { return f.size > 250000; })) { toast('Arquivo grande demais para um pacote de certificado.', 'warning'); return; }
      var button = $('[type="submit"]', form);
      busy(button, true);
      if (result) result.hidden = true;
      Promise.all(files.map(readB64)).then(function (encoded) {
        return call('POST', api + '/' + $('[name="bank_account_id"]', form).value, {
          client_id: $('[name="client_id"]', form).value.trim(),
          client_secret: needsSecret() ? $('[name="client_secret"]', form).value : '',
          client_number: needsNumber() ? $('[name="client_number"]', form).value.trim() : '',
          files: encoded,
          save_anyway: $('[name="save_anyway"]', form).checked
        });
      }).then(function (json) {
        busy(button, false);
        var d = json.data || {};
        $('[name="client_secret"]', form).value = '';
        input.value = '';
        show(d.connected ? 'success' : 'warning', '<strong>' + esc(d.message) + '</strong> ' + (d.certificate_expires_on ? 'Certificado vence em ' + esc(d.certificate_expires_on.split('-').reverse().join('/')) + '.' : 'Sem certificado (sandbox).') +
          '<br>Endereço do aviso de pagamento (webhook), mostrado só agora. Guarde para quando o servidor tiver endereço público e não compartilhe:<br><code data-bank-webhook-url>' + esc(d.webhook_url) + '</code> ' +
          '<button type="button" class="erp-btn erp-btn--sm" data-bank-webhook-copy>Copiar</button>');
        var copy = $('[data-bank-webhook-copy]', result);
        if (copy) copy.addEventListener('click', function () { if (navigator.clipboard) navigator.clipboard.writeText(d.webhook_url).then(function () { toast('Endereço copiado.', 'success'); }); });
      }).catch(function (error) {
        busy(button, false);
        $('[name="client_secret"]', form).value = '';
        show('danger', esc(error.message));
      });
    });
  });

  /* AP-171 (ADR 0623): tokens de acesso do Connect Talk. O token em claro volta UMA vez, na resposta do POST, e só
     fica nesta caixa até a página recarregar. Escopo de escrita marcado pede confirmação. */
  /* ADR 0643: endereço do Connect Talk (ErpSettings talk.url, padrão da Connect). */
  $$('[data-erp-talk-link]').forEach(function (root) {
    var call = apiClient(root);
    var form = $('[data-talk-link-form]', root);
    if (!form) return;
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!form.reportValidity()) return;
      var button = $('[type="submit"]', form);
      busy(button, true);
      call('POST', root.getAttribute('data-api'), { key: 'talk.url', value: $('[name="value"]', form).value.trim() })
        .then(function () { toast('Endereço do Talk salvo.', 'success'); reload(); })
        .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
    });
  });

  $$('[data-erp-integration-tokens]').forEach(function (root) {
    var call = apiClient(root);
    var api = root.getAttribute('data-api');
    var form = $('[data-integration-token-form]', root);
    var result = $('[data-integration-token-result]', root);
    $$('[data-integration-token-revoke]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        ErpUI.confirm({ title: 'Revogar o token ' + button.getAttribute('data-label') + '?', tone: 'danger',
          message: 'O sistema que usa este token para de entrar na API na hora.\nPara voltar, crie outro token e troque no Connect Talk.',
          undo: false, confirmLabel: 'Revogar token' }).then(function (yes) {
          if (!yes) return;
          busy(button, true);
          call('POST', api + '/' + button.getAttribute('data-integration-token-revoke') + '/revoke', {})
            .then(function () { toast('Token revogado.', 'success'); reload(); })
            .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
        });
      });
    });
    if (!form) return;
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!form.reportValidity()) return;
      var scopes = $$('[name="scopes"]', form).filter(function (c) { return c.checked; }).map(function (c) { return c.value; });
      if (!scopes.length) { toast('Escolha pelo menos um escopo.', 'warning'); return; }
      var writes = $$('[name="scopes"][data-write-scope]', form).some(function (c) { return c.checked; });
      var go = writes ? ErpUI.confirm({ title: 'Criar token com escrita?', tone: 'warning',
        message: 'Com escrita, o sistema que tiver o token pode abrir, responder, transferir e encerrar chamados no Help Desk.',
        undo: true, undoText: 'Dá para revogar o token a qualquer momento nesta tela.', confirmLabel: 'Criar com escrita' }) : Promise.resolve(true);
      go.then(function (yes) {
        if (!yes) return;
        var button = $('[type="submit"]', form);
        busy(button, true);
        if (result) result.hidden = true;
        call('POST', api, {
          name: $('[name="name"]', form).value.trim(),
          user_id: parseInt($('[name="user_id"]', form).value, 10),
          expires_in_days: parseInt($('[name="expires_in_days"]', form).value, 10),
          allowed_ips: $('[name="allowed_ips"]', form).value.trim(),
          scopes: scopes
        }).then(function (json) {
          busy(button, false);
          var d = json.data || {};
          result.className = 'erp-alert erp-alert--success';
          result.innerHTML = '<div><strong>Token criado.</strong> Copie agora: ele não aparece de novo. Cole no .env do Connect Talk como <code>ERP_API_TOKEN</code>.<br>' +
            '<code data-integration-token-value>' + esc(d.token) + '</code> <button type="button" class="erp-btn erp-btn--sm" data-integration-token-copy>Copiar</button>' +
            '<br>Depois de copiar, recarregue a página para ver o token na lista.</div>';
          result.hidden = false;
          var copy = $('[data-integration-token-copy]', result);
          if (copy) copy.addEventListener('click', function () { if (navigator.clipboard) navigator.clipboard.writeText(d.token).then(function () { toast('Token copiado.', 'success'); }); });
        }).catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
      });
    });
  });

  /* AP-038: fila de divergências do retorno; "revisada" grava uma nota (5 a 255 caracteres). */
  $$('[data-erp-bank-divergences]').forEach(function (root) {
    var call = apiClient(root);
    var dialog = $('#divergence-resolve', root);
    var form = dialog && $('[data-divergence-resolve-form]', dialog);
    $$('[data-divergence-resolve]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        if (!form) return;
        form.reset();
        form.setAttribute('data-id', button.getAttribute('data-divergence-resolve'));
        $('[data-divergence-label]', dialog).textContent = 'Nosso número ' + button.getAttribute('data-label') + '.';
        openDialog(dialog);
      });
    });
    if (form) form.addEventListener('submit', function (event) {
      event.preventDefault();
      var note = $('[name="note"]', form).value.replace(/\s+/g, ' ').trim();
      if (note.length < 5) { toast('Descreva o que foi feito (pelo menos 5 caracteres).', 'warning'); return; }
      var button = $('[type="submit"]', form);
      busy(button, true);
      call('POST', root.getAttribute('data-api') + '/' + form.getAttribute('data-id') + '/resolve', { note: note })
        .then(function () { dialog.close(); toast('Divergência marcada como revisada.', 'success'); reload(); })
        .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
    });
  });

  /* AP-033: inadimplência e acordos pela API /api/v1/agreements (ADR 0039) ------------ */
  $$('[data-erp-agreements]').forEach(function (root) {
    var api = root.getAttribute('data-api');
    var call = apiClient(root);
    var day = function (iso) { return iso ? iso.slice(8, 10) + '/' + iso.slice(5, 7) + '/' + iso.slice(0, 4) : '—'; };
    var parseCents = function (text) {
      var clean = String(text || '').trim().replace(/\./g, '').replace(',', '.');
      if (clean === '') return 0;
      var value = Math.round(parseFloat(clean) * 100);
      return isFinite(value) && value >= 0 ? value : NaN;
    };

    /* Ver: contas renegociadas e parcelas, com a situação de cada uma. */
    var detail = $('#agreement-detail', root);
    var detailBody = detail && $('[data-agreement-detail]', detail);
    var table = function (title, items, numbered) {
      if (!items.length) return '';
      return '<h3 class="erp-agreement-subtitle">' + esc(title) + '</h3><div class="erp-table-wrap"><table class="erp-table"><thead><tr>' + (numbered ? '<th>Parcela</th>' : '<th>Conta</th>') +
        '<th>Vencimento</th><th class="is-num">Valor</th><th>Situação</th></tr></thead><tbody>' + items.map(function (item) {
          var state = item.paid_on ? 'Paga em ' + day(item.paid_on) : (item.status === 'active' ? 'Em aberto' : (numbered ? 'Cancelada' : 'Renegociada'));
          return '<tr><td>' + (numbered ? item.number + 'ª' : esc(item.description)) + '</td><td>' + day(item.due_on) + '</td><td class="is-num">' + brl(item.amount_cents) + '</td><td>' + esc(state) + '</td></tr>';
        }).join('') + '</tbody></table></div>';
    };
    $$('[data-agreement-open]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        if (!detail) return;
        detailBody.innerHTML = '<p class="erp-muted">Carregando…</p>';
        openDialog(detail);
        call('GET', api + '/' + button.getAttribute('data-agreement-open'))
          .then(function (json) {
            var a = json.data || {};
            detailBody.innerHTML = '<p><strong>Acordo nº ' + a.id + '</strong> · ' + esc(a.unit_label) + ' · ' + esc(a.condominium_name) + '</p>' +
              '<p class="erp-muted">Dívida ' + brl(a.original_cents) + ' + encargos ' + brl(a.fees_cents) + ' − desconto ' + brl(a.discount_cents) + ' = <strong>' + brl(a.total_cents) + '</strong> em ' + a.installments + ' parcela(s). Pago: ' + brl(a.paid_cents || 0) + '.' +
              (a.cancel_reason ? ' Cancelado: ' + esc(a.cancel_reason) + '.' : '') + (a.notes ? ' ' + esc(a.notes) : '') + '</p>' +
              table('Parcelas', a.parcels || [], true) + table('Contas renegociadas', a.originals || [], false);
          })
          .catch(function (error) { detailBody.innerHTML = '<div class="erp-alert erp-alert--danger" role="alert">' + esc(error.message) + '</div>'; });
      });
    });

    /* Cancelar com motivo: as contas originais voltam a valer. */
    var cancelDialog = $('#agreement-cancel', root);
    var cancelForm = cancelDialog && $('[data-agreement-cancel-form]', cancelDialog);
    $$('[data-agreement-cancel]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        if (!cancelForm) return;
        cancelForm.reset();
        cancelForm.setAttribute('data-id', button.getAttribute('data-agreement-cancel'));
        $('[data-agreement-cancel-label]', cancelDialog).textContent = 'Acordo ' + button.getAttribute('data-label') + '.';
        openDialog(cancelDialog);
      });
    });
    if (cancelForm) cancelForm.addEventListener('submit', function (event) {
      event.preventDefault();
      var reason = $('[name="reason"]', cancelForm).value.replace(/\s+/g, ' ').trim();
      if (reason.length < 5) { toast('Explique o motivo do cancelamento (pelo menos 5 caracteres).', 'warning'); return; }
      var button = $('[type="submit"]', cancelForm);
      busy(button, true);
      call('POST', api + '/' + cancelForm.getAttribute('data-id') + '/cancel', { reason: reason })
        .then(function () { cancelDialog.close(); toast('Acordo cancelado. As contas originais voltaram a valer.', 'success'); reload(); })
        .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
    });

    /* Quebra (ADR 0040): só quando a regra do condomínio indica; ação explícita com motivo. */
    var breachDialog = $('#agreement-breach', root);
    var breachForm = breachDialog && $('[data-agreement-breach-form]', breachDialog);
    $$('[data-agreement-breach]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        if (!breachForm) return;
        breachForm.reset();
        breachForm.setAttribute('data-id', button.getAttribute('data-agreement-breach'));
        $('[data-agreement-breach-label]', breachDialog).textContent = 'Acordo ' + button.getAttribute('data-label') + '.';
        openDialog(breachDialog);
      });
    });
    if (breachForm) breachForm.addEventListener('submit', function (event) {
      event.preventDefault();
      var reason = $('[name="reason"]', breachForm).value.replace(/\s+/g, ' ').trim();
      if (reason.length < 5) { toast('Explique o motivo da quebra (pelo menos 5 caracteres).', 'warning'); return; }
      var button = $('[type="submit"]', breachForm);
      busy(button, true);
      call('POST', api + '/' + breachForm.getAttribute('data-id') + '/breach', { reason: reason })
        .then(function () { breachDialog.close(); toast('Acordo marcado como quebrado.', 'success'); reload(); })
        .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
    });

    /* Fazer acordo: contas vencidas da unidade, conta do plano (receita analítica), parcelas e encargos. */
    var createDialog = $('#agreement-create', root);
    var form = createDialog && $('[data-agreement-form]', createDialog);
    if (!form) return;
    var chart = $('[data-agreement-chart]', form);
    var entriesBox = $('[data-agreement-entries]', form);
    var summary = $('[data-agreement-summary]', form);
    var current = null;
    var accounts = null;
    var loadChart = function (page, acc) {
      return call('GET', root.getAttribute('data-chart-api') + '?type=receita&status=active&page=' + page).then(function (json) {
        acc = acc.concat(json.data || []);
        var pages = (json.meta && json.meta.pages) || 1;
        return page < pages && page < 20 ? loadChart(page + 1, acc) : acc;
      });
    };
    var fillChart = function () {
      var list = (accounts || []).filter(function (a) { return a.kind === 'analitica' && (!a.condominium_id || a.condominium_id === current.condominium_id); });
      chart.innerHTML = '<option value="">' + (list.length ? 'Escolha' : 'Nenhuma conta de receita analítica') + '</option>' + list.map(function (a) {
        return '<option value="' + a.id + '">' + esc(a.code + ' ' + a.name) + '</option>';
      }).join('');
    };
    var update = function () {
      var debt = $$('[name="entry_ids"]:checked', form).reduce(function (sum, box) { return sum + parseInt(box.getAttribute('data-amount'), 10); }, 0);
      var fees = parseCents($('[name="fees_cents"]', form).value);
      var discount = parseCents($('[name="discount_cents"]', form).value);
      var n = parseInt($('[name="installments"]', form).value || '0', 10);
      if (isNaN(fees) || isNaN(discount)) { summary.textContent = 'Confira os valores de encargos e desconto.'; return; }
      var total = debt + fees - discount;
      var each = n > 0 ? Math.floor(total / n) : 0;
      summary.innerHTML = '<div>Dívida <strong>' + brl(debt) + '</strong> + encargos ' + brl(fees) + ' − desconto ' + brl(discount) + ' = <strong>' + brl(total) + '</strong>' +
        (n > 0 && total > 0 ? ' em ' + n + 'x de ' + brl(each) + (total - each * n ? ' (a 1ª com ' + brl(each + total - each * n) + ')' : '') : '') + '</div>';
    };
    var feesInput = $('[name="fees_cents"]', form);
    var feesHint = $('[data-agreement-fees-hint]', form);
    var feesTouched = false;
    var suggestTimer = null;
    var toBrl = function (cents) { return (cents / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    var suggest = function () {
      var ids = $$('[name="entry_ids"]:checked', form).map(function (box) { return box.value; });
      if (!current || !ids.length) { feesHint.textContent = 'Escolha as contas para calcular os encargos.'; return; }
      feesHint.textContent = 'Calculando os encargos…';
      var noIndex = $('[name="without_correction"]', form);
      call('GET', api + '/suggestion?unit_id=' + current.unit_id + '&entry_ids=' + ids.join(',') + (noIndex && noIndex.checked ? '&without_correction=1' : ''))
        .then(function (json) {
          var s = json.data || {};
          if (!feesTouched) feesInput.value = toBrl(s.fees_cents || 0);
          feesHint.textContent = 'Sugerido ' + brl(s.fees_cents || 0) + ': correção ' + brl(s.correction_cents || 0) + ' + multa ' + brl(s.fine_cents || 0) + ' + juros ' + brl(s.interest_cents || 0) +
            ((s.missing_index || []).length ? ' (sem IPCA de ' + s.missing_index.join(', ') + ')' : '') + (feesTouched ? '. Você alterou o valor.' : '');
          update();
        })
        .catch(function (error) { feesHint.textContent = 'Sem sugestão: ' + error.message; });
    };
    feesInput.addEventListener('input', function () { feesTouched = true; });
    form.addEventListener('input', update);
    form.addEventListener('change', function (event) {
      update();
      if (event.target && event.target.name === 'without_correction') feesTouched = false;
      if (event.target && (event.target.name === 'entry_ids' || event.target.name === 'without_correction')) { window.clearTimeout(suggestTimer); suggestTimer = window.setTimeout(suggest, 250); }
    });
    $$('[data-agreement-unit]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        current = JSON.parse(button.getAttribute('data-agreement-unit'));
        form.reset();
        $('[data-agreement-unit-label]', form).textContent = current.label;
        entriesBox.innerHTML = current.entries.map(function (entry) {
          return '<label class="erp-check"><input type="checkbox" name="entry_ids" value="' + entry.id + '" data-amount="' + entry.amount_cents + '" checked> ' +
            esc(entry.description) + ' · venceu ' + day(entry.due_on) + ' (' + entry.days_late + ' dias) · <strong>' + brl(entry.amount_cents) + '</strong></label>';
        }).join('');
        var next = new Date(); next.setDate(next.getDate() + 10);
        $('[name="first_due_on"]', form).value = next.toISOString().slice(0, 10);
        feesTouched = false;
        update();
        openDialog(createDialog);
        suggest();
        if (accounts) { fillChart(); return; }
        chart.innerHTML = '<option value="">Carregando…</option>';
        loadChart(1, []).then(function (list) { accounts = list; fillChart(); })
          .catch(function (error) { chart.innerHTML = '<option value="">Plano de contas indisponível</option>'; toast(error.message, 'danger'); });
      });
    });
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!form.reportValidity() || !current) return;
      var ids = $$('[name="entry_ids"]:checked', form).map(function (box) { return parseInt(box.value, 10); });
      if (!ids.length) { toast('Escolha pelo menos uma conta vencida.', 'warning'); return; }
      var body = { unit_id: current.unit_id, entry_ids: ids, installments: parseInt($('[name="installments"]', form).value, 10),
        first_due_on: $('[name="first_due_on"]', form).value, chart_account_id: parseInt(chart.value, 10) };
      ['fees_cents', 'discount_cents', 'notes'].forEach(function (name) { var v = $('[name="' + name + '"]', form).value.trim(); if (v !== '') body[name] = v; });
      var button = $('[type="submit"]', form);
      busy(button, true);
      call('POST', api, body)
        .then(function (json) { createDialog.close(); toast('Acordo nº ' + ((json.data && json.data.id) || '') + ' feito com ' + body.installments + ' parcela(s).', 'success'); reload(); })
        .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
    });
  });

  /* AP-165: regra de cobrança e índices pela API /api/v1/billing-rules e /price-indexes (ADR 0040). */
  $$('[data-erp-billing]').forEach(function (root) {
    var call = apiClient(root);
    var ruleForm = $('[data-billing-rule-form]', root);
    var bp = function (value) { return Math.round(parseFloat(String(value).replace(',', '.')) * 100); };
    if (ruleForm) ruleForm.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!ruleForm.reportValidity()) return;
      var condo = parseInt(ruleForm.getAttribute('data-condominium') || '0', 10);
      var body = { condominium_id: condo > 0 ? condo : null, fine_bp: bp($('[name="fine_pct"]', ruleForm).value), monthly_interest_bp: bp($('[name="interest_pct"]', ruleForm).value),
        price_index: $('[name="price_index"]', ruleForm).value, breach_days_late: parseInt($('[name="breach_days_late"]', ruleForm).value, 10),
        breach_open_installments: parseInt($('[name="breach_open_installments"]', ruleForm).value, 10),
        merge_owner_units: !!($('[name="merge_owner_units"]', ruleForm) || {}).checked };
      ErpUI.confirm(condo > 0
        ? { title: 'Salvar a regra própria deste condomínio?', message: 'Ela passa a valer nos encargos calculados a partir de agora. Os encargos já calculados não mudam.', undo: true, undoText: 'Dá para alterar a regra de novo quando quiser.', confirmLabel: 'Salvar regra' }
        : { title: 'Salvar o padrão da Connect?', message: 'Ele vale para todos os condomínios que não têm regra própria, nos encargos calculados a partir de agora.', undo: true, undoText: 'Dá para alterar o padrão de novo quando quiser.', confirmLabel: 'Salvar padrão' }
      ).then(function (yes) {
        if (!yes) return;
        var button = $('[type="submit"]', ruleForm);
        busy(button, true);
        call('PUT', root.getAttribute('data-rules-api'), body)
          .then(function () { toast('Regra de cobrança salva.', 'success'); reload(); })
          .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
      });
    });
    var indexForm = $('[data-index-form]', root);
    if (indexForm) indexForm.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!indexForm.reportValidity()) return;
      var button = $('[type="submit"]', indexForm);
      busy(button, true);
      call('POST', root.getAttribute('data-indexes-api'), { code: 'IPCA', competence: $('[name="competence"]', indexForm).value, rate_percent: $('[name="rate_percent"]', indexForm).value.trim() })
        .then(function () { toast('Mês do IPCA lançado.', 'success'); reload(); })
        .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
    });
    var importForm = $('[data-index-import]', root);
    if (importForm) importForm.addEventListener('submit', function (event) {
      event.preventDefault();
      var file = ($('[name="file"]', importForm).files || [])[0];
      if (!file) return;
      if (file.size > 200000) { toast('Arquivo grande demais para uma tabela de índices.', 'warning'); return; }
      var button = $('[type="submit"]', importForm);
      busy(button, true);
      var reader = new FileReader();
      reader.onerror = function () { busy(button, false); toast('Não foi possível ler o arquivo.', 'danger'); };
      reader.onload = function () {
        call('POST', root.getAttribute('data-indexes-api') + '/import', { code: 'IPCA', content: String(reader.result || '') })
          .then(function () { toast('Índices importados.', 'success'); reload(); })
          .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
      };
      reader.readAsText(file);
    });
  });

  /* Configurações (ADR 0144): parâmetros (POST /api/v1/settings e /reset), saldo inicial por centro de custo e previsão orçamentária. */
  $$('[data-erp-settings]').forEach(function (root) {
    var call = apiClient(root);
    var condo = parseInt(root.getAttribute('data-condominium') || '0', 10);
    var condominium = condo > 0 ? condo : null;
    $$('[data-setting-form]', root).forEach(function (form) {
      var key = form.getAttribute('data-key');
      var save = function (path, body, message, button) {
        busy(button, true);
        call('POST', root.getAttribute('data-api') + path, body)
          .then(function () { toast(message, 'success'); reload(); })
          .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
      };
      form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!form.reportValidity()) return;
        var go = function () { save('', { condominium_id: condominium, key: key, value: $('[name="value"]', form).value.trim() }, 'Configuração salva.', $('[type="submit"]', form)); };
        if (condominium) { go(); return; }
        ErpUI.confirm({ title: 'Salvar no padrão da Connect?', message: 'O valor vale para todos os condomínios que não têm valor próprio neste parâmetro.',
          undo: true, undoText: 'Dá para mudar o valor de novo ou voltar ao padrão.', confirmLabel: 'Salvar padrão' }).then(function (yes) { if (yes) go(); });
      });
      var reset = $('[data-setting-reset]', form);
      if (reset) reset.addEventListener('click', function () {
        ErpUI.confirm({ title: 'Voltar este parâmetro ao padrão?', message: 'O valor salvo aqui é apagado e passa a valer o padrão do sistema.',
          undo: true, undoText: 'Dá para salvar outro valor depois.', confirmLabel: 'Voltar ao padrão' }).then(function (yes) {
          if (yes) save('/reset', { condominium_id: condominium, key: key }, 'Parâmetro de volta ao padrão.', reset);
        });
      });
    });
    var opening = $('[data-opening-form]', root);
    if (opening) opening.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!formValid(opening)) return;
      var button = $('[type="submit"]', opening);
      busy(button, true);
      call('POST', root.getAttribute('data-openings-api'), { condominium_id: condominium, cost_center_id: parseInt($('[name="cost_center_id"]', opening).value, 10),
        opened_on: $('[name="opened_on"]', opening).value, amount_cents: $('[name="amount_cents"]', opening).value.trim(), notes: $('[name="notes"]', opening).value.trim() })
        .then(function () { toast('Saldo inicial salvo.', 'success'); reload(); })
        .catch(function (error) { busy(button, false); if (!formError(opening, error.message)) toast(error.message, 'danger'); });
    });
    var chartOpening = $('[data-chart-opening-form]', root);
    if (chartOpening) chartOpening.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!formValid(chartOpening)) return;
      var button = $('[type="submit"]', chartOpening);
      busy(button, true);
      call('POST', root.getAttribute('data-chart-openings-api'), { condominium_id: condominium, chart_account_id: parseInt($('[name="chart_account_id"]', chartOpening).value, 10),
        opened_on: $('[name="opened_on"]', chartOpening).value, amount_cents: $('[name="amount_cents"]', chartOpening).value.trim(), notes: $('[name="notes"]', chartOpening).value.trim() })
        .then(function () { toast('Saldo inicial salvo.', 'success'); reload(); })
        .catch(function (error) { busy(button, false); if (!formError(chartOpening, error.message)) toast(error.message, 'danger'); });
    });
    var budget = $('[data-budget-form]', root);
    if (budget) {
      var monthInputs = $$('[name="month"]', budget);
      var fill = $('[data-budget-fill]', budget);
      if (fill) fill.addEventListener('click', function () { monthInputs.slice(1).forEach(function (input) { input.value = monthInputs[0].value; }); });
      $$('[data-budget-edit]', root).forEach(function (button) {
        button.addEventListener('click', function () {
          var values = [];
          try { values = JSON.parse(button.getAttribute('data-months') || '[]'); } catch (e) { values = []; }
          $('[name="chart_account_id"]', budget).value = button.getAttribute('data-budget-edit');
          monthInputs.forEach(function (input, i) { input.value = values[i] || ''; });
          budget.scrollIntoView({ behavior: 'smooth', block: 'start' });
          $('[name="chart_account_id"]', budget).focus();
        });
      });
      budget.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!formValid(budget)) return;
        var button = $('[type="submit"]', budget);
        busy(button, true);
        call('POST', root.getAttribute('data-budget-api'), { condominium_id: condominium, year: parseInt(root.getAttribute('data-year'), 10),
          chart_account_id: parseInt($('[name="chart_account_id"]', budget).value, 10), months: monthInputs.map(function (input) { return input.value.trim(); }) })
          .then(function () { toast('Previsão salva.', 'success'); reload(); })
          .catch(function (error) { busy(button, false); if (!formError(budget, error.message)) toast(error.message, 'danger'); });
      });
    }
  });

  /* Assembleias (ADR 0145): criar com a pauta, convocar, abrir, presença, votação por item, encerrar e cancelar pela API /api/v1/assemblies. */
  $$('[data-erp-assemblies]').forEach(function (root) {
    var call = apiClient(root);
    var condo = parseInt(root.getAttribute('data-condominium') || '0', 10);
    var post = function (api, body, message, button, form) {
      busy(button, true);
      return call('POST', api, body)
        .then(function () { toast(message, 'success'); reload(); })
        .catch(function (error) { busy(button, false); if (!formError(form, error.message)) toast(error.message, 'danger'); });
    };
    /* Erro ao convocar (ADR 0780): o erro aparece no cartão, com o botão Editar ali mesmo. */
    var editBox = $('[data-assembly-edit-box]', root);
    var actionError = $('[data-assembly-action-error]', root);
    var openEdit = function () {
      if (!editBox) return;
      editBox.open = true;
      editBox.scrollIntoView({ behavior: 'smooth', block: 'start' });
      var first = $('[name="first_call_at"]', editBox);
      if (first) first.focus();
    };
    $$('[data-assembly-edit-open]', root).forEach(function (button) { button.addEventListener('click', openEdit); });
    $$('[data-assembly-action]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        askFrom(button, 'data-confirm').then(function (yes) {
          if (!yes) return;
          if (actionError) actionError.hidden = true;
          busy(button, true);
          call('POST', button.getAttribute('data-api'), {})
            .then(function () { toast(button.getAttribute('data-done') || 'Feito.', 'success'); reload(); })
            .catch(function (error) {
              busy(button, false);
              if (actionError && editBox) {
                $('[data-assembly-action-message]', actionError).textContent = error.message;
                actionError.hidden = false;
                actionError.focus();
              } else {
                toast(error.message, 'danger');
              }
            });
        });
      });
    });
    /* Edital e texto da ata no editor (ADR 0735). */
    var notice = $('[data-assembly-notice]', root);
    if (notice) notice.addEventListener('submit', function (event) {
      event.preventDefault();
      post(notice.getAttribute('data-api'), { body: $('[name="body"]', notice).value }, 'Edital salvo.', $('[type="submit"]', notice), notice);
    });
    var minutes = $('[data-assembly-minutes]', root);
    if (minutes) minutes.addEventListener('submit', function (event) {
      event.preventDefault();
      post(minutes.getAttribute('data-api'), { notes: $('[name="notes"]', minutes).value }, 'Texto da ata salvo.', $('[type="submit"]', minutes), minutes);
    });
    var cancel = $('[data-assembly-cancel]', root);
    if (cancel) cancel.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!formValid(cancel)) return;
      post(cancel.getAttribute('data-api'), { reason: $('[name="reason"]', cancel).value.trim() }, 'Assembleia cancelada.', $('[type="submit"]', cancel), cancel);
    });
    /* Nova assembleia e Editar (ADR 0780): o mesmo formulário; a edição chega com a pauta em data-items. */
    $$('[data-assembly-form]', root).forEach(function (create) {
      var editing = create.getAttribute('data-mode') === 'edit';
      var prefix = editing ? 'as-edit-item-' : 'as-item-';
      var list = $('[data-agenda-list]', create);
      var template = $('[data-agenda-template]', create);
      var add = $('[data-agenda-add]', create);
      var max = parseInt(add.getAttribute('data-max') || '20', 10);
      var renumber = function () {
        var items = $$('[data-agenda-item]', list);
        items.forEach(function (item, i) {
          $$('input, select', item).forEach(function (field) {
            var id = prefix + (i + 1) + '-' + field.name;
            var box = field.closest('.erp-field');
            var label = box && $('label', box);
            field.id = id;
            if (label) label.setAttribute('for', id);
          });
          var drop = $('[data-agenda-remove]', item);
          drop.setAttribute('aria-label', 'Remover o item ' + (i + 1));
          drop.disabled = items.length === 1;
        });
        add.disabled = items.length >= max;
      };
      var addItem = function (values) {
        list.appendChild(template.content.cloneNode(true));
        var item = list.lastElementChild;
        if (values) {
          $('[name="item_title"]', item).value = values.title || '';
          $('[name="item_description"]', item).value = values.description || '';
          $('[name="vote_basis"]', item).value = values.vote_basis || 'fraction';
          $('[name="quorum"]', item).value = values.quorum || 'simple';
        }
        $('[data-agenda-remove]', item).addEventListener('click', function () { list.removeChild(item); renumber(); });
        renumber();
        return item;
      };
      var saved = [];
      try { saved = JSON.parse(create.getAttribute('data-items') || '[]') || []; } catch (e) { saved = []; }
      if (saved.length) saved.forEach(function (values) { addItem(values); }); else addItem();
      add.addEventListener('click', function () { $('[name="item_title"]', addItem()).focus(); });
      // ADR 0780: segunda chamada 15 minutos depois na virtual, 30 na presencial e na híbrida; urgência com o motivo.
      var modeField = $('[name="mode"]', create);
      var secondHint = $('[data-second-hint]', create);
      var syncSecondHint = function () {
        if (secondHint) secondHint.textContent = 'Opcional. Pelo menos ' + (modeField.value === 'virtual' ? '15' : '30') + ' minutos depois da primeira.';
      };
      modeField.addEventListener('change', syncSecondHint);
      syncSecondHint();
      var urgentToggle = $('[data-urgent-toggle]', create);
      var urgentBox = $('[data-urgent-box]', create);
      if (urgentToggle && urgentBox) urgentToggle.addEventListener('change', function () {
        urgentBox.hidden = !urgentToggle.checked;
        $('textarea', urgentBox).required = urgentToggle.checked;
        if (urgentToggle.checked) $('[name="kind"]', create).value = 'extraordinaria';
      });
      create.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!formValid(create)) return;
        var items = $$('[data-agenda-item]', list).map(function (item) {
          var description = $('[name="item_description"]', item).value.trim();
          return { title: $('[name="item_title"]', item).value.trim(), description: description === '' ? null : description,
            vote_basis: $('[name="vote_basis"]', item).value, quorum: $('[name="quorum"]', item).value };
        });
        var second = $('[name="second_call_at"]', create).value;
        var button = $('[type="submit"]', create);
        var body = { kind: $('[name="kind"]', create).value, mode: modeField.value,
          title: $('[name="title"]', create).value.trim(), location: $('[name="location"]', create).value.trim(),
          first_call_at: $('[name="first_call_at"]', create).value, second_call_at: second === '' ? null : second,
          urgent: !!(urgentToggle && urgentToggle.checked), urgent_reason: urgentToggle && urgentToggle.checked ? $('[name="urgent_reason"]', create).value.trim() : null, items: items };
        if (!editing) body.condominium_id = condo;
        busy(button, true);
        call('POST', create.getAttribute('data-api'), body)
          .then(function (result) {
            var data = (result && result.data) || {};
            if (editing) {
              toast(data.rectified ? 'Mudanças salvas e edital retificado publicado.' : data.notice_stale ? 'Mudanças salvas. O edital foi ajustado à mão: confira o texto.' : 'Mudanças salvas.', 'success');
              reload();
              return;
            }
            toast('Rascunho criado.', 'success');
            window.setTimeout(function () { window.location.href = window.location.pathname + (data.id ? '?assembleia=' + data.id : ''); }, 700);
          })
          .catch(function (error) { busy(button, false); if (!formError(create, error.message)) toast(error.message, 'danger'); });
      });
    });
    var checkin = $('[data-assembly-checkin]', root);
    if (checkin) {
      var proxy = $('[data-assembly-proxy]', checkin);
      var doc = $('[data-assembly-proxy-doc]', checkin);
      if (proxy && doc) proxy.addEventListener('change', function () {
        doc.hidden = !proxy.checked;
        $('select', doc).required = proxy.checked;
      });
      checkin.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!formValid(checkin)) return;
        var isProxy = !!(proxy && proxy.checked);
        post(checkin.getAttribute('data-api'), { unit_id: parseInt($('[name="unit_id"]', checkin).value, 10), attendee_name: $('[name="attendee_name"]', checkin).value.trim(),
          is_proxy: isProxy, proxy_document_id: isProxy ? parseInt($('[name="proxy_document_id"]', checkin).value, 10) : null }, 'Presença registrada.', $('[type="submit"]', checkin), checkin);
      });
    }
    var vote = $('[data-assembly-vote]', root);
    if (vote) vote.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!formValid(vote)) return;
      var choice = $('[name="choice"]:checked', vote);
      post(vote.getAttribute('data-api'), { unit_id: parseInt($('[name="unit_id"]', vote).value, 10), choice: choice ? choice.value : null }, 'Voto registrado.', $('[type="submit"]', vote), vote);
    });
    /* Lista de presença online (ADR 0826): a equipe adiciona cada participante; importar o CSV do Google Meet é opcional. */
    var online = $('[data-assembly-online-add]', root);
    if (online) {
      var who = $('[data-assembly-online-who]', online);
      var others = $$('[data-assembly-online-other]', online);
      var toggle = function () {
        var other = (who.value || '').indexOf('u:') === 0;
        others.forEach(function (field) { field.hidden = !other; });
        $('[name="name"]', online).required = other;
      };
      who.addEventListener('change', toggle);
      toggle();
      online.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!formValid(online)) return;
        var value = who.value || '';
        var field = function (name) { var el = $('[name="' + name + '"]', online); return el ? el.value.trim() : ''; };
        post(online.getAttribute('data-api'), { resident_id: value.indexOf('r:') === 0 ? parseInt(value.slice(2), 10) : null,
          unit_id: value.indexOf('u:') === 0 ? parseInt(value.slice(2), 10) : null, name: field('name'), document: field('document'),
          date: field('date'), time: field('time'), duration: field('duration'), voted: field('voted') }, 'Participante adicionado.', $('[type="submit"]', online), online);
      });
    }
    var meet = $('[data-assembly-meet-import]', root);
    if (meet) meet.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!formValid(meet)) return;
      var input = $('[name="file"]', meet);
      var file = input && input.files && input.files[0];
      if (!file) return;
      if (file.size > 1048576) { formError(meet, 'Arquivo grande demais: envie só o relatório de presença do Meet (até 1 MB).'); return; }
      var send = function () {
        var reader = new FileReader();
        reader.onload = function () {
          var button = $('[type="submit"]', meet);
          busy(button, true);
          call('POST', meet.getAttribute('data-api'), { content: String(reader.result || '') })
            .then(function (data) {
              var r = (data && data.data) || data || {};
              toast((r.participants || 0) + ' participante(s) do Meet: ' + (r.linked || 0) + ' ligado(s) a uma unidade' + (r.unlinked ? ', ' + r.unlinked + ' para conferir.' : '.'), 'success');
              reload();
            })
            .catch(function (error) { busy(button, false); if (!formError(meet, error.message)) toast(error.message, 'danger'); });
        };
        reader.onerror = function () { formError(meet, 'Não deu para ler o arquivo. Baixe de novo em CSV e tente outra vez.'); };
        reader.readAsText(file);
      };
      if (meet.getAttribute('data-replace') === '1') {
        askFrom(meet, 'data-replace-confirm').then(function (yes) { if (yes) send(); });
      } else {
        send();
      }
    });
    var autosave = function (selector, body, done) {
      $$(selector, root).forEach(function (select) {
        select.addEventListener('change', function () {
          select.disabled = true;
          call('POST', select.getAttribute('data-api'), body(select.value || ''))
            .then(function () { toast(done(select.value || ''), 'success'); reload(); })
            .catch(function (error) { select.disabled = false; toast(error.message, 'danger'); });
        });
      });
    };
    autosave('[data-assembly-online-link]', function (value) {
      return { resident_id: value.indexOf('r:') === 0 ? parseInt(value.slice(2), 10) : null, unit_id: value.indexOf('u:') === 0 ? parseInt(value.slice(2), 10) : null };
    }, function (value) { return value ? 'Participante ligado.' : 'Participante sem unidade.'; });
    autosave('[data-assembly-online-vote]', function (value) { return { voted: value }; }, function () { return 'Votação salva.'; });
  });

  /* AP-136 Registros de Entregas (ADR 0146): baixa da retirada pela API POST /api/v1/delivery-pickups. */
  $$('[data-erp-deliveries]').forEach(function (root) {
    var call = apiClient(root);
    var dialog = $('#delivery-pickup', root);
    var form = dialog && $('[data-pickup-form]', dialog);
    if (!form) return;
    var deliveryId = 0;
    $$('[data-pickup-open]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        form.reset();
        formError(form, '');
        busy($('[type="submit"]', form), false);
        deliveryId = parseInt(button.getAttribute('data-id'), 10);
        $('[name="picked_up_on"]', form).min = button.getAttribute('data-received') || '';
        $('[data-pickup-label]', form).textContent = button.getAttribute('data-label');
        openDialog(dialog);
        $('[name="picked_up_by"]', form).focus();
      });
    });
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!formValid(form)) return;
      var button = $('[type="submit"]', form);
      busy(button, true);
      call('POST', root.getAttribute('data-api'), { delivery_id: deliveryId, picked_up_by: $('[name="picked_up_by"]', form).value.trim(), picked_up_on: $('[name="picked_up_on"]', form).value })
        .then(function () { dialog.close(); toast('Retirada registrada.', 'success'); reload(); })
        .catch(function (error) { busy(button, false); if (!formError(form, error.message)) toast(error.message, 'danger'); });
    });
  });

  /* Acessos (ADR 0147): imobiliárias parceiras, convites de moradores e portal do morador pela API de AccessAdmin. */
  $$('[data-erp-access], [data-erp-api-forms]').forEach(function (root) {
    var call = apiClient(root);
    var condo = parseInt(root.getAttribute('data-condominium') || '0', 10);
    $$('[data-access-post]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        askFrom(button, 'data-confirm').then(function (yes) {
          if (!yes) return;
          var body = {};
          try { body = JSON.parse(button.getAttribute('data-body') || '{}'); } catch (e) { body = {}; }
          busy(button, true);
          call('POST', button.getAttribute('data-api'), body)
            .then(function () { toast(button.getAttribute('data-done') || 'Feito.', 'success'); reload(); })
            .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
        });
      });
    });
    $$('[data-access-form]', root).forEach(function (form) {
      var counter = $('[data-access-count]', form);
      var boxes = $$('input[type="checkbox"][name$="[]"]', form);
      var toggleAll = $('[data-access-check="toggle"]', form);
      var usable = boxes.filter(function (b) { return !b.disabled; });
      var count = function () {
        var marked = boxes.filter(function (b) { return b.checked; }).length;
        if (counter) counter.textContent = '(' + marked + ' marcados)';
        if (toggleAll) { toggleAll.checked = usable.length > 0 && marked === usable.length; toggleAll.indeterminate = marked > 0 && marked < usable.length; }
      };
      boxes.forEach(function (b) { b.addEventListener('change', count); });
      /* Marcar / desmarcar todos de uma vez (ADR 0769): só as caixas liberadas (morador sem e-mail fica de fora). */
      var setAll = function (on) { usable.forEach(function (b) { b.checked = on; }); count(); };
      $$('[data-access-check]', form).forEach(function (control) {
        var mode = control.getAttribute('data-access-check');
        if (mode === 'toggle') control.addEventListener('change', function () { setAll(control.checked); });
        else control.addEventListener('click', function () { setAll(mode === 'all'); });
      });
      /* Morador cadastrado pela modal "Novo morador" volta marcado depois do recarregamento (ADR 0769). */
      try {
        var fresh = window.sessionStorage && sessionStorage.getItem('erp-access-new-resident');
        if (fresh && usable.length) {
          usable.forEach(function (b) { if (b.value === fresh) { b.checked = true; var row = b.closest('tr'); if (row && row.scrollIntoView) row.scrollIntoView({ block: 'nearest' }); } });
          sessionStorage.removeItem('erp-access-new-resident');
        }
      } catch (e) { /* sem sessionStorage: só não marca */ }
      count(); // já começa certo quando a tela vem com caixas marcadas (ex.: condomínio da barra superior)
      form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!formValid(form)) return;
        var ints = (form.getAttribute('data-int') || '').split(' ').filter(Boolean);
        var body = {};
        $$('input, select, textarea', form).forEach(function (field) {
          if (!field.name || field.disabled) return;
          if (/\[\]$/.test(field.name)) {
            var key = field.name.slice(0, -2);
            body[key] = body[key] || [];
            if (field.checked) body[key].push(parseInt(field.value, 10));
            return;
          }
          if (field.type === 'checkbox') { body[field.name] = field.checked; return; }
          var value = field.value.trim();
          body[field.name] = ints.indexOf(field.name) >= 0 ? parseInt(value, 10) : value;
        });
        if (form.hasAttribute('data-condo-field')) body.condominium_id = condo;
        if (body.resident_ids && body.resident_ids.length === 0) { formError(form, 'Marque pelo menos um morador.'); return; }
        var button = $('[type="submit"]', form);
        busy(button, true);
        call('POST', form.getAttribute('data-api'), body)
          .then(function (result) {
            var skipped = result && result.data && result.data.skipped;
            if (form.hasAttribute('data-remember-new') && result && result.data && result.data.id) {
              try { sessionStorage.setItem('erp-access-new-resident', String(result.data.id)); } catch (e) { /* segue sem marcar */ }
            }
            /* ADR 0822: conta criada, mas o e-mail de senha não saiu (SMTP fora do ar, modo de teste): não dizer que foi. */
            var unsent = result && result.data && result.data.link_sent === false;
            if (unsent) toast('Conta criada, mas o e-mail para criar a senha não saiu. Use "Reenviar boas-vindas" na lista ou confira o e-mail em Studio › Configurações.', 'warning');
            else toast(form.getAttribute('data-done') || 'Salvo.', 'success');
            if (skipped && skipped.length) toast(skipped.length + ' morador(es) ficaram de fora (sem e-mail, não encontrado ou limite do dia).', 'warning');
            if (unsent) window.setTimeout(function () { window.location.reload(); }, 7000); else reload();
          })
          .catch(function (error) {
            busy(button, false);
            var message = error.message;
            /* Erro de campo do cadastro (422 com fields): diz qual campo, com o rótulo da tela. */
            if (error.fields && typeof error.fields === 'object') {
              message = Object.keys(error.fields).map(function (name) {
                var field = $('[name="' + name + '"]', form);
                var label = field && field.id ? $('label[for="' + field.id + '"]', form) : null;
                return (label ? label.textContent.trim() : name) + ': ' + error.fields[name];
              }).join(' · ') || message;
            }
            if (!formError(form, message)) toast(message, 'danger');
          });
      });
    });
    /* Permissões do ERP (ADR 0150): caixa do papel e exceção do usuário gravam na hora e voltam se a API recusar. */
    var bodyOf = function (el) { try { return JSON.parse(el.getAttribute('data-body') || '{}'); } catch (e) { return {}; } };
    $$('[data-api-toggle]', root).forEach(function (input) {
      input.addEventListener('change', function () {
        var on = input.checked;
        var body = bodyOf(input);
        body.allowed = on;
        input.disabled = true;
        call('POST', input.getAttribute('data-api'), body)
          .then(function () { input.disabled = false; toast(on ? 'Permissão liberada para o papel.' : 'Permissão tirada do papel.', 'success'); })
          .catch(function (error) { input.disabled = false; input.checked = !on; toast(error.message, 'danger'); });
      });
    });
    $$('[data-api-select]', root).forEach(function (select) {
      var previous = select.value;
      select.addEventListener('change', function () {
        var body = bodyOf(select);
        body.effect = select.value;
        select.disabled = true;
        call('POST', select.getAttribute('data-api'), body)
          .then(function () { select.disabled = false; previous = select.value; toast('Exceção gravada.', 'success'); })
          .catch(function (error) { select.disabled = false; select.value = previous; toast(error.message, 'danger'); });
      });
    });
    var portal = $('[data-portal-api]', root);
    /* Ligar todas / Desligar todas (ADR 0769): uma chamada, depois a tela recarrega com a matriz nova. */
    if (portal) $$('[data-portal-all]', portal).forEach(function (button) {
      button.addEventListener('click', function () {
        var on = button.getAttribute('data-portal-all') === '1';
        var go = button.hasAttribute('data-confirm') ? askFrom(button, 'data-confirm') : Promise.resolve(true);
        go.then(function (yes) {
          if (!yes) return;
          busy(button, true);
          call('POST', portal.getAttribute('data-portal-api') + '/all', { condominium_id: condo, enabled: on })
            .then(function () { toast(on ? 'Todas as funções ligadas no portal.' : 'Todas as funções desligadas no portal.', 'success'); reload(); })
            .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
        });
      });
    });
    if (portal) $$('[data-portal-feature]', portal).forEach(function (input) {
      input.addEventListener('change', function () {
        var on = input.checked;
        var state = input.parentNode && $('[data-portal-state]', input.parentNode);
        input.disabled = true;
        call('POST', portal.getAttribute('data-portal-api'), { condominium_id: condo, feature: input.getAttribute('data-portal-feature'), enabled: on })
          .then(function () { input.disabled = false; if (state) state.textContent = on ? 'Ligado' : 'Desligado'; toast(on ? 'Função ligada no portal.' : 'Função desligada no portal.', 'success'); })
          .catch(function (error) { input.disabled = false; input.checked = !on; toast(error.message, 'danger'); });
      });
    });
  });

  /* Cadastros: campo que só vale para um valor de outro campo (ADR 0149, 'only_if'), como a conta corrente da aplicação. */
  $$('[data-only-if]').forEach(function (wrap) {
    var rule = (wrap.getAttribute('data-only-if') || '').split('=');
    var other = document.getElementById(rule[0]);
    if (!other) return;
    var accepted = (rule[1] || '').split('|'); // ADR 0686: lista de valores, ex.: f-role=sindico|subsindico
    var sync = function () {
      var on = accepted.indexOf(other.value) !== -1;
      wrap.hidden = !on;
      // Caixa (bool) é desmarcada; o "0" escondido que acompanha a caixa fica como está (ADR 0688).
      if (!on) $$('select, input', wrap).forEach(function (field) {
        if (field.type === 'checkbox') {
          if (field.checked) { field.checked = false; field.dispatchEvent(new Event('change')); }
        } else if (field.type !== 'hidden') {
          field.value = '';
        }
      });
    };
    other.addEventListener('change', sync);
    sync();
  });

  /* Cadastros: campo escondido com a caixa marcada (ADR 0688, 'hide_if'), como banco, agência e conta da caixinha,
     que vêm da conta corrente ligada. Escondido, o navegador deixa de exigir; o servidor preenche. */
  $$('[data-hide-if]').forEach(function (wrap) {
    var box = document.getElementById(wrap.getAttribute('data-hide-if') || '');
    if (!box) return;
    var fields = $$('input, select', wrap).filter(function (field) { return field.type !== 'hidden'; });
    fields.forEach(function (field) { field.setAttribute('data-was-required', field.required ? '1' : '0'); });
    var sync = function () {
      wrap.hidden = box.checked;
      fields.forEach(function (field) { field.required = !box.checked && field.getAttribute('data-was-required') === '1'; });
    };
    box.addEventListener('change', sync);
    sync();
  });

  /* Importação de lançamentos patrimoniais (ADR 0171 e 0149): prévia com o erro de cada linha e aplicação tudo ou nada. */
  $$('[data-patrimonial-import]').forEach(function (card) {
    var form = $('[data-import-form]', card);
    var preview = $('[data-import-preview]', card);
    var scope = card.closest('[data-erp-api-forms]') || document;
    var call = apiClient(scope);
    var csrf = function () { return (($('[name="csrf"]', scope) || {}).value || ''); };
    var condo = scope.getAttribute ? scope.getAttribute('data-condominium') : '';
    var fileInput = $('[name="file"]', form);
    var show = function (data) {
      var rows = data.preview || [];
      var summary = data.summary || {};
      var html = '<p><strong>' + esc(data.original_name || 'Arquivo') + '</strong> · ' + (summary.rows || 0) + ' linha(s) · ' + (summary.ok || 0) + ' certa(s) · ' + (summary.errors || 0) + ' com erro · ' + brl(summary.amount_cents || 0) + '</p>';
      html += '<div class="erp-table-wrap" role="region" aria-label="Prévia da importação" tabindex="0"><table class="erp-table"><thead><tr><th scope="col">Linha</th><th scope="col">Descrição</th><th scope="col" class="is-num">Valor</th><th scope="col">Situação</th></tr></thead><tbody>';
      rows.forEach(function (row) {
        var d = row.data || {};
        html += '<tr><td>' + esc(row.line) + '</td><td>' + esc(d.description || '') + '</td><td class="is-num erp-nowrap">' + (d.amount_cents ? brl(d.amount_cents) : '—') + '</td><td>' +
          (row.status === 'ok' ? '<span class="erp-badge erp-badge--success">Certa</span>' : '<span class="erp-badge erp-badge--danger">Erro</span> ' + esc((row.errors || []).join(' '))) + '</td></tr>';
      });
      html += '</tbody></table></div><div class="erp-form__actions">' +
        (data.error_count > 0 ? '<p class="erp-field__hint">Corrija as linhas com erro na planilha e envie de novo. Nada foi gravado.</p>' : '<button type="button" class="erp-btn erp-btn--primary" data-import-apply>Gravar ' + (summary.ok || 0) + ' lançamento(s)</button>') +
        '<button type="button" class="erp-btn" data-import-reset>Enviar outro arquivo</button></div>';
      preview.innerHTML = html;
      preview.hidden = false;
      form.hidden = true;
      var apply = $('[data-import-apply]', preview);
      if (apply) apply.addEventListener('click', function () {
        busy(apply, true);
        call('POST', card.getAttribute('data-preview-api') + '/' + data.id + '/apply', {})
          .then(function () { toast('Importação gravada.', 'success'); reload(); })
          .catch(function (error) { busy(apply, false); toast(error.message, 'danger'); });
      });
      $('[data-import-reset]', preview).addEventListener('click', function () { preview.hidden = true; preview.innerHTML = ''; form.hidden = false; form.reset(); fileInput.focus(); });
    };
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!formValid(form)) return;
      var file = fileInput.files[0];
      var ext = (file.name.split('.').pop() || '').toLowerCase();
      if (['csv', 'xlsx'].indexOf(ext) < 0) { formError(form, 'Envie um arquivo CSV ou XLSX.', fileInput); return; }
      if (file.size < 1 || file.size > 2000000) { formError(form, 'O arquivo está vazio ou passa de 2 MB.', fileInput); return; }
      var body = new FormData();
      body.append('condominium_id', condo);
      body.append('file', file);
      var button = $('[type="submit"]', form);
      busy(button, true);
      sendMultipart(card.getAttribute('data-preview-api'), csrf(), body, function () {})
        .then(function (json) { busy(button, false); formError(form, ''); show(json.data || {}); })
        .catch(function (error) { busy(button, false); formError(form, error.message, fileInput); });
    });
  });

  /* AP-123/124/125/130: documentos da unidade pela API /api/v1/unit-documents (ADR 0044 e 0046). */
  /* Base única de relatório (ADR 0636): todo "Imprimir" abre a mesma tela com ?imprimir=1, como folha A4. */
  function erpReportUrl(on) {
    var url = new URL(window.location.href);
    if (on) { url.searchParams.set('imprimir', '1'); } else { url.searchParams.delete('imprimir'); }
    url.hash = '';
    return url.toString();
  }
  $$('[data-erp-print]').forEach(function (button) {
    button.addEventListener('click', function () {
      var tab = window.open(erpReportUrl(true), '_blank');
      if (!tab) { window.location.href = erpReportUrl(true); }
    });
  });
  if (document.body.classList.contains('erp-report-mode')) {
    $$('[data-erp-report-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });
    $$('[data-erp-report-close]').forEach(function (b) {
      b.addEventListener('click', function () {
        if (window.opener && !window.opener.closed) { window.close(); }
        window.location.href = erpReportUrl(false);
      });
    });
    /* Os filtros da tela viram a linha de parâmetros do relatório (De, Até, Unidade...). Lê depois do carregamento
       e aceita campo sem name com rótulo, porque o seletor de datas troca o mês por um campo de texto (ADR 0628). */
    var reportParams = document.querySelector('[data-erp-report-params]');
    var readReportParams = function () {
      var seenParams = {};
      $$('.erp-report-sheet form.erp-filters').forEach(function (form) {
        Array.prototype.forEach.call(form.querySelectorAll('input, select'), function (field) {
          var type = (field.getAttribute('type') || '').toLowerCase();
          if (type === 'hidden' || type === 'submit' || type === 'button' || field.disabled) { return; }
          if ((type === 'checkbox' || type === 'radio') && !field.checked) { return; }
          var label = field.id ? form.querySelector('label[for="' + field.id + '"]') : null;
          if (!field.name && !label) { return; }
          var value = '';
          if (field.tagName === 'SELECT') {
            var option = field.options[field.selectedIndex];
            value = option && option.value !== '' ? option.text.trim() : '';
          } else if (type === 'month' && /^\d{4}-\d{2}$/.test(field.value)) {
            value = field.value.slice(5, 7) + '/' + field.value.slice(0, 4);
          } else if (type === 'date' && /^\d{4}-\d{2}-\d{2}$/.test(field.value)) {
            value = field.value.slice(8, 10) + '/' + field.value.slice(5, 7) + '/' + field.value.slice(0, 4);
          } else if (type === 'checkbox' || type === 'radio') {
            var wrap = field.closest('label');
            value = wrap ? wrap.textContent.trim() : 'Sim';
          } else {
            value = String(field.value || '').trim();
          }
          if (value === '') { return; }
          var name = label ? label.textContent.trim() : (field.getAttribute('aria-label') || field.name);
          var fieldset = field.closest('fieldset');
          var legend = (type === 'checkbox' || type === 'radio') && fieldset ? fieldset.querySelector('legend') : null;
          if (legend) { name = legend.textContent.trim(); }
          if (seenParams[name + '|' + value]) { return; }
          seenParams[name + '|' + value] = true;
          var item = document.createElement('div');
          var dt = document.createElement('dt');
          var dd = document.createElement('dd');
          dt.textContent = name;
          dd.textContent = value;
          item.appendChild(dt);
          item.appendChild(dd);
          reportParams.appendChild(item);
        });
      });
      if (reportParams.children.length) { reportParams.hidden = false; }
    };
    if (reportParams) {
      if (document.readyState === 'complete') { readReportParams(); } else { window.addEventListener('load', readReportParams); }
    }
    /* ADR 0768: na folha de impressão/PDF tudo fica à esquerda; só dinheiro ("R$ ...") vai à direita, com o cabeçalho
       da coluna junto. Marca as células com .is-money (o CSS da .erp-report-sheet alinha); a tela não muda. */
    var reportMoney = /^[−-]?\s*R\$\s/;
    $$('.erp-report-sheet table').forEach(function (table) {
      var columns = {};
      Array.prototype.forEach.call(table.querySelectorAll('tbody tr, tfoot tr'), function (row) {
        var col = 0;
        Array.prototype.forEach.call(row.cells, function (cell) {
          var span = cell.colSpan || 1;
          var text = cell.textContent.replace(/\s+/g, ' ').trim();
          if (span === 1 && text !== '' && text !== '—') {
            var money = reportMoney.test(text);
            if (money) { cell.classList.add('is-money'); }
            if (!columns[col]) { columns[col] = { money: 0, other: 0 }; }
            columns[col][money ? 'money' : 'other'] += 1;
          }
          col += span;
        });
      });
      /* Cabeçalho da coluna de dinheiro à direita, e o "—" (sem valor) nela também, para a coluna ficar reta. */
      Array.prototype.forEach.call(table.querySelectorAll('thead tr, tbody tr, tfoot tr'), function (row) {
        var col = 0;
        var head = row.parentNode && row.parentNode.tagName === 'THEAD';
        Array.prototype.forEach.call(row.cells, function (cell) {
          var span = cell.colSpan || 1;
          var info = columns[col];
          var empty = cell.textContent.trim() === '—';
          if (span === 1 && info && info.money > 0 && info.other === 0 && (head || empty)) { cell.classList.add('is-money'); }
          col += span;
        });
      });
    });
  }
  $$('[data-erp-unit-documents]').forEach(function (root) {
    var api = root.getAttribute('data-api');
    var call = apiClient(root);
    var routes = {};
    try { routes = JSON.parse(root.getAttribute('data-kind-routes') || '{}'); } catch (e) { routes = {}; }
    var open = function (kind, id) { window.location.href = (routes[kind] || root.getAttribute('data-route')) + '?documento=' + encodeURIComponent(id); };
    var form = $('[data-unit-document-form]', root);
    if (form && $('[name="unit_id"]', form)) form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!form.reportValidity()) return;
      var body = { kind: root.getAttribute('data-kind'), unit_id: parseInt($('[name="unit_id"]', form).value, 10), as_of: $('[name="as_of"]', form).value };
      // ADR 0779: Quitação de Inquilino = declaração do inquilino; a unidade vem do inquilino escolhido.
      var tenantOf = $('[name="quittance_of"]:checked', form);
      if (tenantOf && tenantOf.value === 'tenant') {
        var picked = $('[name="tenant_id"]', form).selectedOptions[0];
        body = { kind: 'tenant_quittance', tenant_id: parseInt(picked.value, 10), unit_id: parseInt(picked.getAttribute('data-unit'), 10), as_of: body.as_of };
        var since = $('[name="since"]', form).value;
        if (since) body.since = since;
      }
      var until = body.kind === 'tenant_quittance' ? null : $('[name="until_competence"]', form);
      var purpose = $('[name="purpose"]', form);
      if (until) body.until_competence = until.value;
      if (purpose) body.purpose = purpose.value.replace(/\s+/g, ' ').trim();
      var receiptBoxes = $$('[name="entry_ids"]', form);
      if (form.hasAttribute('data-receipt-form')) {
        body.entry_ids = receiptBoxes.filter(function (box) { return box.checked; }).map(function (box) { return parseInt(box.value, 10); });
        if (body.entry_ids.length < 1 || body.entry_ids.length > 60) { formError(form, 'Marque de 1 a 60 contas pagas para o recibo.', receiptBoxes[0]); return; }
      }
      formError(form, '');
      var button = $('[type="submit"]', form);
      busy(button, true);
      call('POST', api, body)
        .then(function (json) { toast(body.entry_ids ? 'Recibo emitido.' : 'Documento emitido.', 'success'); open(json.data.kind, json.data.id); })
        .catch(function (error) { busy(button, false); if (!formError(form, error.message)) toast(error.message, 'danger'); });
    });
    var quittanceOf = form && $('[data-quittance-of]', form);
    if (quittanceOf) {
      var tenantSelect = $('[name="tenant_id"]', form);
      var sinceInput = $('[name="since"]', form);
      var syncOf = function () {
        var tenant = ($('[name="quittance_of"]:checked', form) || {}).value === 'tenant';
        $$('[data-quittance-tenant]', form).forEach(function (el) { el.hidden = !tenant; });
        $$('[data-quittance-unit]', form).forEach(function (el) { el.hidden = tenant; });
        tenantSelect.required = tenant;
        $('[name="unit_id"]', form).required = !tenant;
        var month = $('[name="until_competence"]', form);
        if (month) month.required = !tenant;
      };
      $$('[name="quittance_of"]', form).forEach(function (radio) { radio.addEventListener('change', syncOf); });
      tenantSelect.addEventListener('change', function () {
        var picked = tenantSelect.selectedOptions[0];
        sinceInput.value = picked ? (picked.getAttribute('data-since') || '') : '';
        sinceInput.min = sinceInput.value;
      });
      syncOf();
    }
    if (form && form.hasAttribute('data-receipt-form')) {
      var boxes = $$('[name="entry_ids"]', form);
      var all = $('[data-receipt-all]', form);
      var total = $('[data-receipt-total]', form);
      var sum = function () {
        var marked = boxes.filter(function (box) { return box.checked; });
        var cents = marked.reduce(function (acc, box) { return acc + (parseInt(box.getAttribute('data-cents'), 10) || 0); }, 0);
        if (total) total.textContent = marked.length === 0 ? 'Nenhuma conta marcada.' : marked.length + ' conta(s) marcada(s), total ' + brl(cents) + (marked.length > 60 ? '. O recibo cobre até 60.' : '.');
        if (all) { all.checked = marked.length === boxes.length; all.indeterminate = marked.length > 0 && marked.length < boxes.length; }
      };
      boxes.forEach(function (box) { box.addEventListener('change', sum); });
      if (all) all.addEventListener('change', function () { boxes.forEach(function (box) { box.checked = all.checked; }); sum(); });
      sum();
    }
    var verify = $('[data-unit-document-verify]', root);
    if (verify) verify.addEventListener('submit', function (event) {
      event.preventDefault();
      var code = $('[name="code"]', verify).value.replace(/[\s-]+/g, '').toUpperCase();
      if (!/^[A-HJ-NP-Z2-9]{16}$/.test(code)) { toast('O código tem 16 letras e números (sem 0, 1, I, L e O).', 'warning'); return; }
      var button = $('[type="submit"]', verify);
      busy(button, true);
      call('GET', api + '/verify/' + code)
        .then(function (json) {
          var d = json.data || {};
          toast(d.status === 'cancelled' ? 'Documento encontrado, mas está cancelado.' : 'Documento autêntico.', d.status === 'cancelled' ? 'warning' : 'success');
          open(d.kind, d.id);
        })
        .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
    });
    var cancelDialog = $('#unit-document-cancel', root);
    var cancelForm = cancelDialog && $('[data-unit-document-cancel-form]', cancelDialog);
    $$('[data-unit-document-cancel]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        if (!cancelForm) return;
        cancelForm.reset();
        cancelForm.setAttribute('data-id', button.getAttribute('data-unit-document-cancel'));
        $('[data-unit-document-cancel-label]', cancelDialog).textContent = button.getAttribute('data-label') + '.';
        openDialog(cancelDialog);
      });
    });
    if (cancelForm) cancelForm.addEventListener('submit', function (event) {
      event.preventDefault();
      var reason = $('[name="reason"]', cancelForm).value.replace(/\s+/g, ' ').trim();
      if (reason.length < 5) { toast('Explique o motivo do cancelamento (pelo menos 5 caracteres).', 'warning'); return; }
      var button = $('[type="submit"]', cancelForm);
      busy(button, true);
      call('POST', api + '/' + cancelForm.getAttribute('data-id') + '/cancel', { reason: reason })
        .then(function () { cancelDialog.close(); toast('Documento cancelado.', 'success'); reload(); })
        .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
    });
  });

  /* AP-042: leituras do mês em lote e faturamento pela API /api/v1/meter-readings (ADR 0045 e 0047). */
  $$('[data-erp-meter-readings]').forEach(function (root) {
    var api = root.getAttribute('data-api');
    var call = apiClient(root);
    var competence = root.getAttribute('data-competence');
    var kind = root.getAttribute('data-kind');
    var unit = kind === 'energia' ? 'kWh' : 'm³';
    var form = $('[data-meter-readings-form]', root);
    var inputs = form ? $$('[name="reading"]', form) : [];
    var changes = $('[data-meter-changes]', root);
    var parse = function (text) { var t = String(text || '').trim(); return /^\d{1,9}([.,]\d{1,3})?$/.test(t) ? parseFloat(t.replace(',', '.')) : NaN; };
    var fmt = function (n) { return n.toLocaleString('pt-BR', { minimumFractionDigits: 3, maximumFractionDigits: 3 }); };
    var changed = function () { return inputs.filter(function (input) { return input.value.trim() !== '' && input.value.trim() !== input.getAttribute('data-original'); }); };
    var mark = function (input, tone, text) {
      var state = $('[data-meter-state]', input.closest('tr'));
      state.innerHTML = '<span class="erp-badge erp-badge--' + tone + '">' + esc(text) + '</span>';
    };
    var preview = function (input) {
      var row = input.closest('tr');
      var previous = parseFloat(row.getAttribute('data-previous'));
      var value = parse(input.value);
      var cell = $('[data-meter-consumption]', row);
      input.classList.remove('is-invalid');
      if (input.value.trim() === '') { cell.textContent = '—'; return; }
      if (isNaN(value)) { input.classList.add('is-invalid'); cell.textContent = 'número inválido'; return; }
      if (value < previous) { input.classList.add('is-invalid'); cell.textContent = 'menor que a anterior'; return; }
      cell.textContent = fmt(Math.round((value - previous) * 1000) / 1000) + ' ' + unit;
    };
    var count = function () { if (changes) { var n = changed().length; changes.textContent = n ? n + ' leitura(s) para salvar.' : 'Nenhuma leitura alterada.'; } };
    inputs.forEach(function (input) {
      input.addEventListener('input', function () { preview(input); count(); });
      input.addEventListener('keydown', function (event) {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        var next = inputs[inputs.indexOf(input) + 1];
        if (next) next.focus(); else $('[type="submit"]', form).focus();
      });
    });
    if (form) form.addEventListener('submit', function (event) {
      event.preventDefault();
      var list = changed();
      if (!list.length) { toast('Nenhuma leitura alterada.', 'info'); return; }
      var bad = list.filter(function (input) { var row = input.closest('tr'); var v = parse(input.value); return isNaN(v) || v < parseFloat(row.getAttribute('data-previous')); });
      if (bad.length) { bad[0].focus(); toast('Corrija as leituras marcadas antes de salvar.', 'warning'); return; }
      var readOn = $('[name="read_on"]', form);
      if (readOn && !readOn.reportValidity()) return;
      var button = $('[type="submit"]', form);
      busy(button, true);
      var ok = 0, failed = 0;
      var next = function (i) {
        if (i >= list.length) {
          busy(button, false);
          if (failed) toast(ok + ' salva(s); ' + failed + ' com erro. Veja as linhas marcadas.', ok ? 'warning' : 'danger');
          else { toast(ok + ' leitura(s) salva(s).', 'success'); reload(); }
          return;
        }
        var input = list[i];
        call('POST', api, { meter_id: parseInt(input.getAttribute('data-meter-id'), 10), competence: competence, reading: input.value.trim(), read_on: readOn ? readOn.value : undefined })
          .then(function () { ok++; input.setAttribute('data-original', input.value.trim()); mark(input, 'info', 'Salva'); })
          .catch(function (error) { failed++; input.classList.add('is-invalid'); mark(input, 'danger', error.message); })
          .then(function () { count(); next(i + 1); });
      };
      next(0);
    });

    var billButton = $('[data-meter-bill]', root);
    var billDialog = $('#meter-bill', root);
    var billForm = billDialog && $('[data-meter-bill-form]', billDialog);
    var chart = billForm && $('[data-meter-chart]', billForm);
    var condo = parseInt(root.getAttribute('data-condominium') || '0', 10);
    var loadChart = function (page, acc) {
      return call('GET', root.getAttribute('data-chart-api') + '?type=receita&status=active&page=' + page).then(function (json) {
        acc = acc.concat(json.data || []);
        var pages = (json.meta && json.meta.pages) || 1;
        return page < pages && page < 20 ? loadChart(page + 1, acc) : acc;
      });
    };
    /* ADR 0787: no boleto da fatura, o vencimento é o da fatura. */
    var bundle = billForm && $('[data-meter-bundle]', billForm);
    var syncDue = function () {
      var option = bundle && bundle.options[bundle.selectedIndex];
      var dueField = billForm && $('[name="due_on"]', billForm);
      if (option && option.getAttribute('data-due') && dueField) dueField.value = option.getAttribute('data-due');
    };
    if (bundle) bundle.addEventListener('change', syncDue);
    if (billButton && billForm) billButton.addEventListener('click', function () {
      if (changed().length) { toast('Salve as leituras alteradas antes de faturar.', 'warning'); return; }
      billForm.reset();
      var due = new Date(); due.setDate(due.getDate() + 10);
      $('[name="due_on"]', billForm).value = due.toISOString().slice(0, 10);
      syncDue();
      openDialog(billDialog);
      chart.innerHTML = '<option value="">Carregando…</option>';
      loadChart(1, []).then(function (list) {
        list = list.filter(function (a) { return a.kind === 'analitica' && (!a.condominium_id || a.condominium_id === condo); });
        chart.innerHTML = '<option value="">' + (list.length ? 'Escolha' : 'Nenhuma conta de receita analítica') + '</option>' + list.map(function (a) { return '<option value="' + a.id + '">' + esc(a.code + ' ' + a.name) + '</option>'; }).join('');
      }).catch(function (error) { chart.innerHTML = '<option value="">Plano de contas indisponível</option>'; toast(error.message, 'danger'); });
    });
    if (billForm) billForm.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!billForm.reportValidity()) return;
      var button = $('[type="submit"]', billForm);
      busy(button, true);
      var split = $('[data-meter-split]', billForm);
      call('POST', api + '/bill', { condominium_id: condo, competence: competence, kind: kind, chart_account_id: parseInt(chart.value, 10), due_on: $('[name="due_on"]', billForm).value,
        bundle_invoice_type_id: bundle ? bundle.value : '0', split_total_cents: split && split.value.trim() ? split.value.trim() : null })
        .then(function (json) {
          var d = json.data || {};
          billDialog.close();
          toast((d.created || []).length + ' conta(s) a receber gerada(s)' + (d.skipped ? '; ' + d.skipped + ' leitura(s) sem valor ou já cobrada(s)' : '') + '.', 'success');
          reload();
        })
        .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
    });
  });

  /* AP-122: Disco Virtual pela API /api/v1/documents (ADR 0047, 0049 e 0782): envio multipart com progresso numa
     janela, quem vê no app com chavinhas ("Todos os moradores" desliga as outras) e ações só com ícone. */
  $$('[data-erp-virtual-disk]').forEach(function (root) {
    var api = root.getAttribute('data-api');
    var call = apiClient(root);
    var csrf = function () { return (($('[name="csrf"]', root) || {}).value || ''); };
    var picked = function (scope) { return $$('[name="visible_to"]:checked', scope).map(function (box) { return box.value; }); };
    /* "Todos os moradores" vale por todos: ligado, as outras chaves ficam desligadas e travadas. */
    var linkAll = function (scope) {
      var all = $('[data-disk-audience-all]', scope);
      if (!all) return function () {};
      var sync = function () {
        $$('[name="visible_to"]', scope).forEach(function (box) {
          if (box === all) return;
          if (all.checked) box.checked = false;
          box.disabled = all.checked;
        });
      };
      all.addEventListener('change', sync);
      return sync;
    };
    var uploadDialog = $('#disk-upload', root);
    var form = $('[data-disk-upload]', root);
    var opener = $('[data-disk-upload-open]', root);
    if (opener && uploadDialog) opener.addEventListener('click', function () { openDialog(uploadDialog); });
    if (form) {
      var syncUpload = linkAll(form);
      syncUpload();
      var input = $('[name="file"]', form);
      /* Área de arrastar, lista e progresso: componente padrão de envio (ADR 0628). */
      var chosen = function () { return window.ConnectUpload ? window.ConnectUpload.files(input)[0] : (input.files || [])[0]; };
      form.addEventListener('submit', function (event) {
        event.preventDefault();
        var condo = $('[name="condominium_id"]', form);
        if (!condo.value) { condo.focus(); toast('Escolha o condomínio.', 'warning'); return; }
        var file = chosen();
        if (!file) { toast('Escolha o arquivo.', 'warning'); return; }
        var problem = fileProblem(input, file);
        if (problem) { toast(problem, 'warning'); return; }
        var body = new FormData();
        body.append('condominium_id', condo.value);
        body.append('folder', $('[name="folder"]', form).value);
        body.append('title', $('[name="title"]', form).value.replace(/\s+/g, ' ').trim());
        body.append('visible_to', picked(form).join(','));
        body.append('file', file);
        var button = $('[type="submit"]', form);
        var upload = window.ConnectUpload;
        busy(button, true);
        var retry = function () { form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', { cancelable: true })); };
        if (upload) { upload.progress(input, file, 0); }
        sendMultipart(api, csrf(), body, function (pct) { if (upload) { upload.progress(input, file, pct); } })
          .then(function () { if (upload) { upload.done(input, file); } toast('Arquivo enviado.', 'success'); reload(); })
          .catch(function (error) { busy(button, false); if (upload) { upload.fail(input, file, error.message, retry); } toast(error.message, 'danger'); });
      });
    }
    /* Quem vê no app (ADR 0782): a janela abre com as chaves do arquivo. */
    var whoDialog = $('#disk-audience', root);
    var whoForm = whoDialog && $('[data-disk-audience-form]', whoDialog);
    var syncWho = whoForm ? linkAll(whoForm) : function () {};
    $$('[data-disk-audience]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        if (!whoForm) return;
        var current = (button.getAttribute('data-visible') || '').split(',');
        $$('[name="visible_to"]', whoForm).forEach(function (box) { box.disabled = false; box.checked = current.indexOf(box.value) !== -1; });
        syncWho();
        whoForm.setAttribute('data-id', button.getAttribute('data-disk-audience'));
        $('[data-disk-audience-label]', whoDialog).textContent = button.getAttribute('data-label');
        openDialog(whoDialog);
      });
    });
    if (whoForm) whoForm.addEventListener('submit', function (event) {
      event.preventDefault();
      var button = $('[type="submit"]', whoForm);
      var chosenWho = picked(whoForm);
      busy(button, true);
      call('POST', api + '/' + whoForm.getAttribute('data-id') + '/audience', { visible_to: chosenWho })
        .then(function () { whoDialog.close(); toast(chosenWho.length ? 'Quem vê no app foi salvo.' : 'Arquivo só para a equipe.', 'success'); reload(); })
        .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
    });
    var dialog = $('#disk-delete', root);
    var deleteForm = dialog && $('[data-disk-delete-form]', dialog);
    $$('[data-disk-delete]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        if (!deleteForm) return;
        deleteForm.setAttribute('data-id', button.getAttribute('data-disk-delete'));
        $('[data-disk-delete-label]', dialog).textContent = button.getAttribute('data-label');
        openDialog(dialog);
      });
    });
    if (deleteForm) deleteForm.addEventListener('submit', function (event) {
      event.preventDefault();
      var button = $('[type="submit"]', deleteForm);
      busy(button, true);
      call('DELETE', api + '/' + deleteForm.getAttribute('data-id'))
        .then(function () { dialog.close(); toast('Arquivo excluído.', 'success'); reload(); })
        .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
    });
  });

  /* AP-126 a 129: anexo do Disco Virtual nos cadastros (ADR 0050 e 0052): escolher ou enviar sem sair do formulário. */
  $$('[data-erp-attachment]').forEach(function (box) {
    var form = box.closest('form');
    var api = box.getAttribute('data-api');
    var call = apiClient(form);
    var csrf = function () { return (($('[name="csrf"]', form) || {}).value || ''); };
    var hidden = $('[data-attachment-value]', box.parentNode);
    var label = $('[data-attachment-label]', box);
    var download = $('[data-attachment-download]', box);
    var clear = $('[data-attachment-clear]', box);
    var dialog = document.getElementById(box.getAttribute('data-dialog'));
    if (!dialog) return;
    var results = $('[data-attachment-results]', dialog);
    var q = $('[data-attachment-q]', dialog);
    var folder = $('[data-attachment-folder]', dialog);
    var condoField = $('[name="condominium_id"]', form);
    var condo = function () { return condoField ? condoField.value : ''; };
    var condoName = function () { return condoField && condoField.selectedIndex > 0 ? condoField.options[condoField.selectedIndex].text : ''; };
    var size = function (b) { return b < 1024 ? b + ' B' : (b < 1048576 ? (b / 1024).toFixed(1).replace('.', ',') + ' KB' : (b / 1048576).toFixed(1).replace('.', ',') + ' MB'); };
    var choose = function (file) {
      hidden.value = file ? String(file.id) : '';
      label.innerHTML = file ? '<strong>' + esc(file.title) + '</strong> <span class="erp-muted">' + esc(file.original_name) + '</span>' : '<span class="erp-muted">Nenhum arquivo anexado</span>';
      download.hidden = !file;
      download.setAttribute('href', file ? api + '/' + file.id + '/download' : '#');
      if (clear) clear.hidden = !file;
      box.classList.remove('is-invalid');
      hidden.dispatchEvent(new Event('change', { bubbles: true }));
    };
    var timer = null;
    var load = function () {
      results.innerHTML = '<p class="erp-muted">Carregando…</p>';
      var params = '?condominium_id=' + encodeURIComponent(condo()) + (folder.value ? '&folder=' + encodeURIComponent(folder.value) : '') + (q.value.trim() ? '&q=' + encodeURIComponent(q.value.trim()) : '');
      call('GET', api + params).then(function (json) {
        var list = json.data || [];
        if (!list.length) { results.innerHTML = '<p class="erp-muted">Nenhum arquivo encontrado' + (q.value.trim() ? ' com essa busca' : ' neste condomínio') + '.</p>'; return; }
        results.innerHTML = '<ul class="erp-attachment__list">' + list.map(function (f, i) {
          return '<li><div><strong>' + esc(f.title) + '</strong><br><span class="erp-muted">' + esc(f.folder_label) + ' · ' + esc(f.original_name) + ' · ' + size(f.size_bytes) + '</span></div>' +
            '<button type="button" class="erp-btn erp-btn--sm" data-attachment-use="' + i + '"' + (String(f.id) === hidden.value ? ' aria-pressed="true"' : '') + '>' + (String(f.id) === hidden.value ? 'Anexado' : 'Usar este') + '</button></li>';
        }).join('') + '</ul>' + ((json.pages || 0) > 1 ? '<p class="erp-muted">Mostrando os ' + list.length + ' mais recentes. Use a busca para achar outros.</p>' : '');
        $$('[data-attachment-use]', results).forEach(function (button) {
          button.addEventListener('click', function () { choose(list[parseInt(button.getAttribute('data-attachment-use'), 10)]); dialog.close(); toast('Arquivo anexado. Salve o cadastro para gravar.', 'success'); });
        });
      }).catch(function (error) { results.innerHTML = '<div class="erp-alert erp-alert--danger" role="alert">' + esc(error.message) + '</div>'; });
    };
    $$('[data-attachment-open]', box).forEach(function (button) {
      button.addEventListener('click', function () {
        if (!condo()) { if (condoField) condoField.focus(); toast('Escolha o condomínio do cadastro antes de anexar.', 'warning'); return; }
        $('[data-attachment-condo]', dialog).textContent = 'Arquivos do Disco Virtual de ' + (condoName() || 'condomínio escolhido') + '.';
        openDialog(dialog);
        load();
        var upload = $('[data-attachment-up-file]', dialog);
        if (button.getAttribute('data-attachment-open') === 'upload' && upload) upload.focus(); else q.focus();
      });
    });
    q.addEventListener('input', function () { window.clearTimeout(timer); timer = window.setTimeout(load, 300); });
    q.addEventListener('keydown', function (event) { if (event.key === 'Enter') { event.preventDefault(); window.clearTimeout(timer); load(); } });
    folder.addEventListener('change', load);
    if (clear) clear.addEventListener('click', function () { choose(null); });
    if (condoField) condoField.addEventListener('change', function () {
      if (hidden.value) { choose(null); toast('O anexo foi removido porque o condomínio mudou.', 'info'); }
    });
    var send = $('[data-attachment-send]', dialog);
    if (send) send.addEventListener('click', function () {
      var input = $('[data-attachment-up-file]', dialog);
      var file = (input.files || [])[0];
      if (!file) { input.focus(); toast('Escolha o arquivo.', 'warning'); return; }
      var problem = fileProblem(input, file);
      if (problem) { toast(problem, 'warning'); return; }
      var body = new FormData();
      body.append('condominium_id', condo());
      body.append('folder', $('[data-attachment-up-folder]', dialog).value);
      body.append('title', $('[data-attachment-up-title]', dialog).value.replace(/\s+/g, ' ').trim());
      body.append('file', file);
      /* Progresso e falha no cartão do arquivo (componente padrão de envio, ADR 0628). */
      var cu = window.ConnectUpload;
      busy(send, true);
      if (cu) { cu.progress(input, file, 0); }
      sendMultipart(api, csrf(), body, function (pct) { if (cu) { cu.progress(input, file, pct); } })
        .then(function (json) {
          busy(send, false); if (cu) { cu.clear(input); } else { input.value = ''; }
          choose(json.data); dialog.close();
          toast('Arquivo enviado ao Disco Virtual e anexado. Salve o cadastro para gravar.', 'success');
        })
        .catch(function (error) { busy(send, false); if (cu) { cu.fail(input, file, error.message, function () { send.click(); }); } toast(error.message, 'danger'); });
    });
  });

  /* AP-021: gerar os lançamentos do mês a partir dos fixos (API REST, ADR 0027) -- */
  $$('form[data-erp-generate-recurring]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      var button = $('[type="submit"]', form);
      var competence = (($('[name="competence"]', form) || {}).value || '').trim();
      if (!/^\d{4}-(0[1-9]|1[0-2])$/.test(competence)) { toast('Escolha o mês da competência.', 'warning'); return; }
      var label = competence.slice(5) + '/' + competence.slice(0, 4);
      ErpUI.confirm({ title: 'Gerar os lançamentos de ' + label + '?', message: 'O ERP cria os lançamentos do mês a partir dos lançamentos fixos ativos. Os que já foram gerados não se repetem.', undo: true, undoText: 'Um lançamento gerado por engano pode ser excluído (com motivo) na lista de lançamentos.', confirmLabel: 'Gerar lançamentos' }).then(function (yes) {
        if (!yes) return;
        var body = { competence: competence };
        var condominium = parseInt(form.getAttribute('data-condominium') || '0', 10);
        if (condominium > 0) body.condominium_id = condominium;
        var busy = function (on) { if (!button) return; button.disabled = on; button.classList.toggle('is-loading', on); if (on) button.setAttribute('aria-busy', 'true'); else button.removeAttribute('aria-busy'); };
        busy(true);
        fetch(form.getAttribute('data-erp-generate-recurring'), {
          method: 'POST', credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': (($('[name="csrf"]', form) || {}).value || '') },
          body: JSON.stringify(body)
        }).then(function (response) {
          return response.json().catch(function () { return {}; }).then(function (json) { return { ok: response.ok, json: json }; });
        }).then(function (res) {
          busy(false);
          if (!res.ok) { toast((res.json.error && res.json.error.message) || 'Não foi possível gerar os lançamentos.', 'danger'); return; }
          var data = res.json.data || {};
          var created = (data.created || []).length, skipped = (data.skipped || []).length, failed = Object.keys(data.failed || {}).length;
          var parts = [created === 1 ? '1 lançamento gerado' : created + ' lançamentos gerados'];
          if (skipped) parts.push(skipped === 1 ? '1 já existia' : skipped + ' já existiam');
          if (failed) parts.push(failed === 1 ? '1 com erro (revise o lançamento fixo)' : failed + ' com erro (revise os lançamentos fixos)');
          toast(label + ': ' + parts.join(', ') + '.', failed ? 'warning' : 'success');
        }).catch(function () { busy(false); toast('Não foi possível falar com o servidor. Tente de novo.', 'danger'); });
      });
    });
  });

  /* CN-004: artigos da Central de Ajuda sugeridos pelo assunto do chamado (ADR 0153). ----- */
  $$('[data-erp-help-suggest]').forEach(function (box) {
    var input = document.getElementById(box.getAttribute('data-for'));
    if (!input) return;
    var call = apiClient(box);
    var timer = null;
    var last = '';
    var render = function (items) {
      if (!items.length) { box.hidden = true; box.innerHTML = ''; return; }
      box.innerHTML = '<p class="erp-help-suggest__title">Talvez a Central de Ajuda já resolva:</p><ul>'
        + items.map(function (item) {
          return '<li><a href="' + esc(item.url) + '" target="_blank" rel="noopener"><strong>' + esc(item.title) + '</strong>'
            + (item.summary ? '<small>' + esc(item.summary) + '</small>' : '') + '</a></li>';
        }).join('') + '</ul><p class="erp-help-suggest__hint">Se não resolver, siga com o chamado normalmente.</p>';
      box.hidden = false;
    };
    input.addEventListener('input', function () {
      clearTimeout(timer);
      timer = setTimeout(function () {
        var q = input.value.trim();
        if (q.length < 4) { render([]); last = ''; return; }
        if (q === last) return;
        last = q;
        call('GET', box.getAttribute('data-api') + '?limit=4&q=' + encodeURIComponent(q))
          .then(function (json) { if (last === q) render(json.data || []); })
          .catch(function () { render([]); });
      }, 400);
    });
  });

  /* AP-112: ocorrência abre chamado no Help Desk (ADR 0051 e 0070). ------------- */
  $$('[data-erp-occurrence-ticket]').forEach(function (box) {
    var button = $('[data-ticket-open]', box);
    if (!button) return;
    var call = apiClient(box);
    button.addEventListener('click', function () {
      busy(button, true);
      call('POST', box.getAttribute('data-api')).then(function (json) {
        var data = json.data || {};
        var href = (box.getAttribute('data-href') || '').replace('__ID__', encodeURIComponent(String(data.ticket_id)));
        $('[data-ticket-state]', box).innerHTML = '<p class="erp-occurrence-ticket__status"><span class="erp-badge erp-badge--success">Chamado aberto</span> <strong>' + esc(data.protocol || ('nº ' + data.ticket_id)) + '</strong></p>'
          + '<a class="erp-btn erp-btn--block" href="' + esc(href) + '">Acompanhar o chamado</a>';
        var status = document.querySelector('form [name="status"]');
        if (status && status.value === 'active') status.value = 'running';
        toast('Chamado ' + (data.protocol || '') + ' aberto no Help Desk.', 'success');
        var done = $('[data-ticket-result]', box);
        if (done) done.innerHTML = '';
      }).catch(function (error) {
        busy(button, false);
        var result = $('[data-ticket-result]', box);
        if (result) result.innerHTML = '<div class="erp-alert erp-alert--warning" role="alert"><div>' + esc(error.message) + '</div></div>';
        else toast(error.message, 'danger');
      });
    });
  });

  /* Continuações do Operacional (ADR 0053 e 0070): chamar a lista de espera e gerar a próxima manutenção. */
  $$('[data-erp-record-action]').forEach(function (box) {
    var button = $('[data-record-action-run]', box);
    var result = $('[data-record-action-result]', box);
    if (!button || !result) return;
    var call = apiClient(box);
    var kind = box.getAttribute('data-kind');
    var route = box.getAttribute('data-route') || '';
    button.addEventListener('click', function () {
      busy(button, true);
      call('POST', box.getAttribute('data-api')).then(function (json) {
        var data = json.data || {};
        var day = function (iso) { var p = String(iso || '').slice(0, 10).split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : ''; };
        var message = kind === 'waitlist'
          ? 'Chamado da lista de espera: ' + (data.resident_name || '') + '. Combine a reserva com o morador.'
          : 'Próxima manutenção criada para ' + day(data.planned_on) + '.';
        var link = kind === 'waitlist' ? route : route + '/' + encodeURIComponent(String(data.id));
        result.innerHTML = '<div class="erp-alert erp-alert--success" role="status"><div>' + esc(message) + ' <a href="' + esc(link) + '">' + (kind === 'waitlist' ? 'Ver a lista de espera' : 'Abrir a nova manutenção') + '</a></div></div>';
        button.hidden = true;
        toast(message, 'success');
      }).catch(function (error) { busy(button, false); result.innerHTML = '<div class="erp-alert erp-alert--warning" role="alert"><div>' + esc(error.message) + '</div></div>'; });
    });
  });

  /* Boas-vindas pelo e-mail ou pelo WhatsApp (ADR 0710). O WhatsApp abre no clique: a janela nasce vazia antes da
     resposta (senão o navegador bloqueia) e recebe o endereço wa.me com o texto pronto que a API devolveu. */
  var whatsappPost = function (call, api, body, button) {
    var win = body && body.channel === 'email' ? null : window.open('', '_blank');
    if (win) { try { win.opener = null; } catch (e) { /* janela de outra origem */ } }
    busy(button, true);
    return call('POST', api, body || {}).then(function (json) {
      busy(button, false);
      var data = json.data || {};
      if (data.whatsapp_url) {
        if (win) win.location.href = data.whatsapp_url; else window.location.href = data.whatsapp_url;
      } else if (win) { win.close(); }
      return data;
    }, function (error) { busy(button, false); if (win) win.close(); throw error; });
  };
  var welcomeMessage = function (channel, data) {
    return channel === 'whatsapp' ? 'WhatsApp aberto para ' + (data.phone || 'a pessoa') + ' com o texto pronto. Confira e aperte enviar.'
      : 'Boas-vindas enviadas por e-mail. Chegam em poucos minutos.';
  };
  var welcomeAlert = function (box, message, ok) {
    if (box) box.innerHTML = '<div class="erp-alert erp-alert--' + (ok ? 'success' : 'warning') + '" role="' + (ok ? 'status' : 'alert') + '"><div>' + esc(message) + '</div></div>';
  };
  var welcomeBadge = function (badge, data) {
    if (!badge || !data.label) return;
    badge.textContent = data.label;
    badge.className = 'erp-badge erp-badge--' + (data.state === 'active' ? 'success' : data.state === 'pending' ? 'warning' : 'plain');
  };
  $$('[data-erp-welcome]').forEach(function (box) {
    var call = apiClient(box);
    var result = $('[data-welcome-result]', box);
    $$('[data-welcome-send]', box).forEach(function (button) {
      button.addEventListener('click', function () {
        var channel = button.getAttribute('data-welcome-send');
        whatsappPost(call, box.getAttribute('data-api'), { channel: channel }, button).then(function (data) {
          welcomeBadge($('[data-welcome-badge]', box), data);
          welcomeAlert(result, welcomeMessage(channel, data), true);
          toast(welcomeMessage(channel, data), 'success');
        }).catch(function (error) { welcomeAlert(result, error.message, false); });
      });
    });
  });
  $$('[data-erp-welcome-list]').forEach(function (root) {
    var call = apiClient(root);
    var dialog = $('#welcome-dialog', root);
    if (!dialog) return;
    var current = null;
    var result = $('[data-welcome-result]', dialog);
    $$('[data-welcome-open]', root).forEach(function (opener) {
      opener.addEventListener('click', function () {
        current = opener;
        var missing = opener.getAttribute('data-missing') || '';
        var waMissing = opener.getAttribute('data-wa-missing') || '';
        $('[data-welcome-name]', dialog).textContent = opener.getAttribute('data-name') || '';
        $('[data-welcome-status]', dialog).textContent = opener.getAttribute('data-label') || '';
        var note = $('[data-welcome-note]', dialog);
        note.textContent = missing || waMissing;
        note.hidden = !(missing || waMissing);
        $('[data-welcome-send="email"]', dialog).disabled = !!missing;
        $('[data-welcome-send="whatsapp"]', dialog).disabled = !!waMissing;
        result.innerHTML = '';
        openDialog(dialog);
      });
    });
    $$('[data-welcome-send]', dialog).forEach(function (button) {
      button.addEventListener('click', function () {
        if (!current) return;
        var channel = button.getAttribute('data-welcome-send');
        var row = current.closest('tr');
        whatsappPost(call, root.getAttribute('data-api') + '/' + encodeURIComponent(current.getAttribute('data-id')), { channel: channel }, button).then(function (data) {
          welcomeBadge(row && $('[data-welcome-badge]', row), data);
          current.setAttribute('data-label', data.label || '');
          $('[data-welcome-status]', dialog).textContent = data.label || '';
          welcomeAlert(result, welcomeMessage(channel, data), true);
          toast(welcomeMessage(channel, data), 'success');
        }).catch(function (error) { welcomeAlert(result, error.message, false); });
      });
    });
  });
  /* Link de senha da equipe pelo WhatsApp (ADR 0710), na ficha de Usuários do Sistema. */
  $$('[data-whatsapp-post]').forEach(function (button) {
    var call = apiClient(button.closest('[data-erp-access]') || document);
    button.addEventListener('click', function () {
      whatsappPost(call, button.getAttribute('data-api'), {}, button).then(function (data) {
        toast('WhatsApp aberto para ' + (data.phone || 'a pessoa') + ' com o link de senha. Confira e aperte enviar.', 'success');
      }).catch(function (error) { toast(error.message, 'danger'); });
    });
  });

  /* Proprietários e inquilinos (AP-005, ADR 0162): busca de pessoa já cadastrada e vínculo com várias
     unidades de uma vez, por GET /api/v1/people/search e POST /api/v1/people/{id}/links. */
  $$('[data-erp-person-link]').forEach(function (root) {
    var call = apiClient(root);
    var form = $('[data-person-form]', root);
    var q = $('[data-person-q]', root);
    var results = $('[data-person-results]', root);
    var status = $('[data-person-status]', root);
    var chosen = $('[data-person-chosen]', root);
    var count = $('[data-person-count]', root);
    var result = $('[data-person-result]', root);
    var roleLabels = { owner: 'Proprietário', tenant: 'Inquilino' };
    var person = root.hasAttribute('data-person-id') ? { id: parseInt(root.getAttribute('data-person-id'), 10), name: root.getAttribute('data-person-name') || '', links: [] } : null;
    var found = [];
    var searched = '';
    var timer = null;
    var seq = 0;
    var linkChips = function (links) {
      if (!links || !links.length) return '<p class="erp-field__hint">Sem unidades vinculadas nos seus condomínios.</p>';
      return '<div class="erp-chips">' + links.map(function (l) {
        return '<span class="erp-chip erp-chip--static">' + esc((roleLabels[l.role] || l.role) + ' · ' + l.condominium_name + ' · ' + l.unit_label) + '</span>';
      }).join('') + '</div>';
    };
    var updateCount = function () {
      var n = $$('input[name="unit_ids"]:checked', form).length;
      if (count) count.textContent = n ? '(' + n + ' marcada' + (n > 1 ? 's' : '') + ')' : '(nenhuma marcada)';
    };
    var choose = function (p) {
      person = p;
      if (results) results.innerHTML = '';
      if (chosen) chosen.innerHTML = '<p><strong>' + esc(p.name) + '</strong>' + (p.document_masked ? ' · ' + esc(p.document_masked) : '') + '</p>' + linkChips(p.links);
      var linked = {};
      (p.links || []).forEach(function (l) { linked[l.unit_id] = true; });
      $$('input[name="unit_ids"]', form).forEach(function (box) { box.checked = false; box.disabled = !!linked[box.value]; box.closest('[data-person-unit]').classList.toggle('is-linked', !!linked[box.value]); });
      if (result) result.innerHTML = '';
      formError(form, '');
      updateCount();
      form.hidden = false;
      if (q) q.closest('.erp-field').hidden = true;
    };
    var render = function (list) {
      found = list;
      if (!results) return;
      if (!list.length) { results.innerHTML = ''; status.textContent = 'Ninguém encontrado. Pessoas de outros condomínios só aparecem pelo CPF/CNPJ completo. Se for alguém novo, preencha o formulário ao lado.'; return; }
      status.textContent = list.length + ' pessoa(s) encontrada(s). Escolha uma para vincular a unidades.';
      results.innerHTML = list.map(function (p, i) {
        var where = (p.links || []).map(function (l) { return l.condominium_name + ' ' + l.unit_label; });
        return '<li><div class="erp-person-link__who"><strong>' + esc(p.name) + '</strong><small>' + esc([p.person_type, p.document_masked].filter(Boolean).join(' · ')) +
          (where.length ? ' · ' + esc(where.slice(0, 3).join(', ') + (where.length > 3 ? ' e mais ' + (where.length - 3) : '')) : ' · sem unidade nos seus condomínios') +
          '</small></div><button type="button" class="erp-btn erp-btn--sm" data-person-pick="' + i + '">Escolher</button></li>';
      }).join('');
    };
    if (q) {
      q.addEventListener('input', function () {
        window.clearTimeout(timer);
        var text = q.value.trim();
        if (text.length < 3) { if (results) results.innerHTML = ''; status.textContent = 'Digite pelo menos 3 caracteres.'; return; }
        timer = window.setTimeout(function () {
          var mine = ++seq;
          searched = text;
          status.textContent = 'Buscando…';
          call('GET', root.getAttribute('data-search') + '?q=' + encodeURIComponent(text) + '&role=any&limit=20').then(function (json) {
            if (mine === seq) render(json.data || []);
          }).catch(function (error) { if (mine === seq) { results.innerHTML = ''; status.textContent = error.message; } });
        }, 300);
      });
    }
    if (results) {
      results.addEventListener('click', function (event) {
        var pick = event.target.closest('[data-person-pick]');
        if (pick) choose(found[parseInt(pick.getAttribute('data-person-pick'), 10)]);
      });
    }
    var clear = $('[data-person-clear]', root);
    if (clear) clear.addEventListener('click', function () {
      person = null; form.hidden = true;
      if (q) { q.closest('.erp-field').hidden = false; q.value = ''; q.focus(); }
      status.textContent = 'Não achou? Preencha o formulário ao lado para cadastrar uma pessoa nova.';
    });
    var filter = $('[data-person-unit-filter]', root);
    if (filter) filter.addEventListener('input', function () {
      var text = filter.value.trim().toLowerCase();
      $$('[data-person-condo]', root).forEach(function (group) {
        var condoMatch = group.querySelector('strong').textContent.toLowerCase().indexOf(text) !== -1;
        var any = false;
        $$('[data-person-unit]', group).forEach(function (label) {
          var show = !text || condoMatch || label.textContent.toLowerCase().indexOf(text) !== -1;
          label.hidden = !show; any = any || show;
        });
        group.hidden = !any;
      });
    });
    form.addEventListener('change', updateCount);
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!person) return;
      var ids = $$('input[name="unit_ids"]:checked', form).map(function (box) { return parseInt(box.value, 10); });
      if (!ids.length) { formError(form, 'Marque pelo menos uma unidade.'); return; }
      formError(form, '');
      var body = { unit_ids: ids, role: $('[name="role"]', form).value };
      var start = $('[name="starts_at"]', form).value;
      if (start) body.starts_at = start;
      // Pessoa de fora do seu escopo (links vazio) só é vinculada com o CPF/CNPJ digitado na busca (ADR 0162).
      var typed = searched.replace(/\D+/g, '');
      if (!(person.links || []).length && (typed.length === 11 || typed.length === 14)) body.document = typed;
      var button = $('[data-person-submit]', form);
      busy(button, true);
      call('POST', root.getAttribute('data-links').replace('{id}', encodeURIComponent(String(person.id))), body).then(function (json) {
        var data = json.data || {};
        var created = (data.created || []).length, existing = (data.existing || []).length;
        var message = created + ' vínculo(s) criado(s)' + (existing ? '; ' + existing + ' já existia(m)' : '') + '.';
        result.innerHTML = '<div class="erp-alert erp-alert--success" role="status"><div>' + esc(message) + ' <a href="' + esc(window.location.pathname.replace(/\/(novo|\d+)$/, '')) + '">Ver a lista</a></div></div>';
        $$('input[name="unit_ids"]:checked', form).forEach(function (box) { box.checked = false; box.disabled = true; box.closest('[data-person-unit]').classList.add('is-linked'); });
        updateCount();
        toast(message, 'success');
      }).catch(function (error) { formError(form, error.message); }).then(function () { busy(button, false); });
    });
    if (person) choose(person);
  });

  /* Lançamentos avulsos (AP-026 a AP-029, ADR 0057 e 0073): desconto, multa e cobrança extra,
     transferência e cancelamento com motivo, pela API REST. O erro fica no formulário. */
  $$('[data-erp-shortcuts]').forEach(function (root) {
    var call = apiClient(root);
    var cents = function (text) { var v = String(text || '').trim(); if (!/^\d{1,3}(\.?\d{3})*(,\d{1,2})?$/.test(v)) return null; var p = v.replace(/\./g, '').split(','); return parseInt(p[0], 10) * 100 + parseInt(((p[1] || '') + '00').slice(0, 2), 10); };
    var send = function (form, url, body, done) {
      var button = $('[type="submit"]', form);
      busy(button, true);
      call('POST', url, body).then(function (json) { done(json.data || {}); }).catch(function (error) { busy(button, false); formError(form, error.message); });
    };
    var value = function (form, name) { var el = $('[name="' + name + '"]', form); return el ? el.value.replace(/\s+/g, ' ').trim() : ''; };

    var discountDialog = $('#discount-dialog', root);
    var discountForm = discountDialog && $('[data-discount-form]', discountDialog);
    if (discountForm) {
      var amountInput = $('[name="amount_cents"]', discountForm);
      var after = $('[data-discount-after]', discountForm);
      var current = 0;
      var preview = function () {
        var c = cents(amountInput.value);
        after.textContent = c === null ? 'Menor que o valor da conta.' : (c >= current ? 'O desconto precisa ser menor que o valor da conta.' : 'A conta fica em ' + brl(current - c) + '.');
      };
      amountInput.addEventListener('input', preview);
      $$('[data-discount-open]', root).forEach(function (button) {
        button.addEventListener('click', function () {
          discountForm.reset();
          formError(discountForm, '');
          current = parseInt(button.getAttribute('data-amount'), 10) || 0;
          discountForm.setAttribute('data-id', button.getAttribute('data-discount-open'));
          $('[data-discount-label]', discountForm).textContent = button.getAttribute('data-label');
          $('[data-discount-current]', discountForm).textContent = brl(current);
          preview();
          busy($('[type="submit"]', discountForm), false);
          openDialog(discountDialog);
        });
      });
      discountForm.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!formValid(discountForm)) return;
        var c = cents(amountInput.value);
        if (c === null || c >= current) { formError(discountForm, 'O desconto precisa ser maior que zero e menor que ' + brl(current) + '. Para perdoar a conta inteira, cancele o lançamento.', amountInput); return; }
        var id = discountForm.getAttribute('data-id');
        send(discountForm, discountForm.getAttribute('data-api').replace('__ID__', encodeURIComponent(id)), { amount_cents: amountInput.value.trim(), reason: value(discountForm, 'reason') }, function (data) {
          discountDialog.close();
          var row = $('[data-discount-row="' + id + '"]', root);
          var cell = row && $('[data-discount-amount]', row);
          if (cell) cell.innerHTML = '<strong>' + esc(brl(data.after_cents)) + '</strong><br><span class="erp-muted">era ' + esc(brl(data.before_cents)) + '</span>';
          var open = row && $('[data-discount-open]', row);
          if (open) open.setAttribute('data-amount', String(data.after_cents));
          toast('Desconto de ' + brl(data.discount_cents) + ' lançado. A conta ficou em ' + brl(data.after_cents) + '.', 'success');
          if (open) open.focus();
        });
      });
    }

    var chargeForm = $('[data-charge-form]', root);
    if (chargeForm) {
      var method = $('[data-charge-method]', chargeForm);
      var amountLabel = $('[data-charge-amount-label]', chargeForm);
      if (method && amountLabel) method.addEventListener('change', function () { amountLabel.textContent = method.value === 'fixed' ? 'Valor por unidade (R$)' : 'Valor total a ratear (R$)'; });
      /* Origem da multa (ADR 0080): só as ocorrências do condomínio ou da unidade escolhida e as reservas dela. */
      var originSelect = $('[data-fine-origin]', chargeForm);
      var fineUnit = $('[name="unit_id"]', chargeForm);
      if (originSelect && fineUnit) {
        var filterOrigins = function () {
          $$('option[data-unit]', originSelect).forEach(function (option) {
            var unit = option.getAttribute('data-unit');
            var fits = option.value.indexOf('occurrence:') === 0 ? (unit === '' || unit === fineUnit.value) : unit === fineUnit.value;
            option.hidden = !fits;
            option.disabled = !fits;
            if (!fits && option.selected) originSelect.value = '';
          });
        };
        fineUnit.addEventListener('change', filterOrigins);
        filterOrigins();
      }
      var unitBoxes = $$('[name="unit_ids"]', chargeForm);
      var allUnits = $('[data-charge-units-all]', chargeForm);
      var count = $('[data-charge-units-count]', chargeForm);
      var recount = function () {
        var marked = unitBoxes.filter(function (b) { return b.checked; }).length;
        if (count) count.textContent = '(' + marked + ' de ' + unitBoxes.length + ')';
        if (allUnits) { allUnits.checked = marked === unitBoxes.length; allUnits.indeterminate = marked > 0 && marked < unitBoxes.length; }
      };
      unitBoxes.forEach(function (b) { b.addEventListener('change', recount); });
      if (allUnits) allUnits.addEventListener('change', function () { unitBoxes.forEach(function (b) { b.checked = allUnits.checked; }); recount(); });
      chargeForm.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!formValid(chargeForm)) return;
        var kind = chargeForm.getAttribute('data-charge-kind');
        var units = kind === 'fine' ? [parseInt(value(chargeForm, 'unit_id'), 10)] : unitBoxes.filter(function (b) { return b.checked; }).map(function (b) { return parseInt(b.value, 10); });
        if (units.length === 0 || isNaN(units[0])) { formError(chargeForm, 'Escolha ao menos uma unidade.', unitBoxes[0] || $('[name="unit_id"]', chargeForm)); return; }
        var body = { condominium_id: parseInt(chargeForm.getAttribute('data-condominium'), 10), kind: kind, description: value(chargeForm, 'description'),
          chart_account_id: parseInt(value(chargeForm, 'chart_account_id'), 10), competence: value(chargeForm, 'competence'), due_on: value(chargeForm, 'due_on'),
          method: method ? method.value : 'fixed', amount_cents: value(chargeForm, 'amount_cents'), unit_ids: units };
        if (kind === 'fine') {
          body.reason = value(chargeForm, 'reason');
          var origin = value(chargeForm, 'origin').split(':');
          if (origin[0] === 'occurrence') body.occurrence_id = parseInt(origin[1], 10);
          if (origin[0] === 'reservation') body.reservation_id = parseInt(origin[1], 10);
        }
        send(chargeForm, chargeForm.getAttribute('data-api'), body, function (data) {
          toast((kind === 'fine' ? 'Multa' : 'Cobrança') + ' lançada: ' + (data.units_count || units.length) + ' conta(s), total ' + brl(data.total_cents || 0) + '.', 'success');
          window.setTimeout(function () { window.location.href = root.getAttribute('data-route') + '?cobranca=' + encodeURIComponent(data.id); }, 600);
        });
      });
    }

    var transferForm = $('[data-transfer-form]', root);
    if (transferForm) transferForm.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!formValid(transferForm)) return;
      var from = value(transferForm, 'from_bank_account_id');
      if (from === value(transferForm, 'to_bank_account_id')) { formError(transferForm, 'Escolha duas contas bancárias diferentes.', $('[name="to_bank_account_id"]', transferForm)); return; }
      send(transferForm, transferForm.getAttribute('data-api'), { condominium_id: parseInt(transferForm.getAttribute('data-condominium'), 10),
        from_bank_account_id: parseInt(from, 10), to_bank_account_id: parseInt(value(transferForm, 'to_bank_account_id'), 10),
        amount_cents: value(transferForm, 'amount_cents'), transferred_on: value(transferForm, 'transferred_on'), description: value(transferForm, 'description') }, function (data) {
        toast('Transferência de ' + brl(data.amount_cents || 0) + ' registrada.', 'success');
        reload();
      });
    });

    var cancelDialog = $('#shortcut-cancel', root);
    var cancelForm = cancelDialog && $('[data-cancel-form]', cancelDialog);
    if (cancelForm) {
      $$('[data-cancel-open]', root).forEach(function (button) {
        button.addEventListener('click', function () {
          cancelForm.reset();
          formError(cancelForm, '');
          busy($('[type="submit"]', cancelForm), false);
          cancelForm.setAttribute('data-api', button.getAttribute('data-api'));
          $('[data-cancel-label]', cancelForm).textContent = button.getAttribute('data-label');
          openDialog(cancelDialog);
        });
      });
      cancelForm.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!formValid(cancelForm)) return;
        send(cancelForm, cancelForm.getAttribute('data-api'), { reason: value(cancelForm, 'reason') }, function () {
          cancelDialog.close();
          toast('Cancelado. O registro continua na lista, com o motivo.', 'success');
          reload();
        });
      });
    }
  });

  /* Importações (AP-140, AP-142 a AP-146 e AP-044; ADR 0058 e 0074): enviar o arquivo (multipart),
     mostrar a prévia linha a linha, aplicar e resolver as linhas pendentes do extrato. */
  $$('[data-erp-imports]').forEach(function (root) {
    var call = apiClient(root);
    var csrf = function () { return (($('[name="csrf"]', root) || {}).value || ''); };
    var kind = root.getAttribute('data-kind');
    var route = root.getAttribute('data-route');
    var applyApi = function (id) { return root.getAttribute('data-apply-api').replace('__ID__', encodeURIComponent(id)); };
    var day = function (iso) { var p = String(iso || '').slice(0, 10).split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : ''; };
    var month = function (c) { var p = String(c || '').split('-'); return p.length === 2 ? p[1] + '/' + p[0] : String(c || ''); };
    var num = function (n, digits) { return Number(n || 0).toLocaleString('pt-BR', { minimumFractionDigits: digits, maximumFractionDigits: digits }); };
    var signed = function (cents) { return (cents < 0 ? '− ' : '') + brl(Math.abs(cents)); };
    var content = function (row) {
      var d = row.data || {};
      if (row.line === null) return 'Arquivo inteiro';
      if (kind === 'ofx') return day(d.posted_on) + ' · ' + (d.memo || 'sem histórico') + ' · ' + signed(d.amount_cents || 0);
      if (kind === 'nfe') return [d.number ? 'duplicata ' + d.number : '', d.description || '', d.amount_cents != null ? brl(d.amount_cents) : '', d.due_on ? 'vence ' + day(d.due_on) : ''].filter(Boolean).join(' · ');
      if (kind === 'fractions') return (d.unit || '') + (d.ideal_fraction != null ? ' · ' + num(d.ideal_fraction * 100, 4) + '%' : '');
      if (kind === 'readings') return (d.meter || '') + (d.unit_label ? ' (' + d.unit_label + ')' : '') + ' · ' + month(d.competence) + (d.reading != null ? ' · leitura ' + num(d.reading, 3) : '') + (d.consumption != null ? ' · consumo ' + num(d.consumption, 3) : '');
      var amount = d.amount_cents != null ? 'R$ ' + d.amount_cents : (d.amount ? 'R$ ' + d.amount : '');
      return [d.description || '', amount, d.competence ? 'comp. ' + month(d.competence) : '', d.due_on ? 'vence ' + day(d.due_on) : '', d.paid_on ? 'pago ' + day(d.paid_on) : ''].filter(Boolean).join(' · ');
    };
    var statusBadge = function (status) {
      var map = { ok: ['Pronta', 'success'], error: ['Com erro', 'danger'], already: ['Já importada', 'plain'], replace: ['Substitui a atual', 'warning'] };
      var s = map[status] || [status, 'plain'];
      return '<span class="erp-badge erp-badge--' + s[1] + '">' + esc(s[0]) + '</span>';
    };

    var form = $('[data-import-form]', root);
    var preview = $('[data-import-preview]', root);
    var applyButton = preview && $('[data-import-apply]', preview);
    var current = null;
    var runApply = function (button, id, label) {
      ErpUI.confirm({ title: 'Aplicar a importação ' + (label ? '"' + label + '"' : 'nº ' + id) + '?', tone: 'danger', message: 'O arquivo é validado de novo e tudo é gravado de uma vez: se uma linha tiver erro, nada é gravado.', undo: false, undoText: 'Os registros gravados precisam ser corrigidos ou excluídos um a um.', confirmLabel: 'Aplicar importação' }).then(function (yes) {
        if (!yes) return;
        busy(button, true);
        call('POST', applyApi(id)).then(function (json) {
          toast('Importação aplicada.', 'success');
          window.setTimeout(function () { window.location.href = route + '?importacao=' + encodeURIComponent((json.data || {}).id || id); }, 600);
        }).catch(function (error) {
          busy(button, false);
          var box = preview && !preview.hidden ? $('[data-import-preview-alert]', preview) : null;
          if (box) { box.innerHTML = '<div class="erp-alert erp-alert--danger" role="alert"><div>' + esc(error.message) + '</div></div>'; } else { toast(error.message, 'danger'); }
        });
      });
    };
    $$('[data-import-apply]', root).forEach(function (button) {
      if (preview && preview.contains(button)) return;
      button.addEventListener('click', function () { runApply(button, button.getAttribute('data-import-apply'), button.getAttribute('data-label')); });
    });
    if (applyButton) applyButton.addEventListener('click', function () { if (current) runApply(applyButton, current.id, current.original_name); });

    if (form && preview) {
      var fileInput = $('[name="file"]', form);
      var progress = $('[data-import-progress]', form);
      var bar = $('[data-import-progress-bar]', form);
      var onlyErrors = $('[data-import-only-errors]', preview);
      var renderRows = function () {
        var rows = (current && current.preview) || [];
        var filter = onlyErrors && onlyErrors.checked;
        $('[data-import-preview-rows]', preview).innerHTML = rows.filter(function (r) { return !filter || r.status === 'error'; }).map(function (r) {
          return '<tr' + (r.status === 'error' ? ' class="is-error"' : '') + '><td class="is-num">' + (r.line === null ? '—' : esc(r.line)) + '</td><td>' + statusBadge(r.status) + '</td><td>' + esc(content(r)) + '</td><td>'
            + ((r.errors || []).length ? '<ul class="erp-import-errors">' + r.errors.map(function (e) { return '<li>' + esc(e) + '</li>'; }).join('') + '</ul>' : '<span class="erp-muted">—</span>') + '</td></tr>';
        }).join('') || '<tr><td colspan="4" class="erp-muted">Nenhuma linha.</td></tr>';
      };
      if (onlyErrors) onlyErrors.addEventListener('change', renderRows);
      var showPreview = function (data) {
        current = data;
        var s = data.summary || {};
        var parts = [data.rows_count + ' linha(s)', data.error_count + ' com erro'];
        if (s.total_cents != null) parts.push('total ' + brl(s.total_cents));
        if (s.fraction_sum != null) parts.push('soma das frações ' + num(s.fraction_sum * 100, 4) + '%');
        if (s.consumption != null) parts.push('consumo ' + num(s.consumption, 3));
        if (kind === 'ofx') { parts.push('entradas ' + brl(s.credits_cents || 0), 'saídas ' + brl(s.debits_cents || 0)); if (s.already) parts.push(s.already + ' já importada(s)'); }
        if (data.skipped_bank_lines) parts.push(data.skipped_bank_lines + ' lançamento(s) do banco ignorado(s) por data ou valor ilegível');
        if (s.replace) parts.push(s.replace + ' substitui(em) leitura lançada');
        if (kind === 'nfe' && s.access_key) {
          parts.unshift('NF-e ' + (s.number || '') + (s.series ? '/' + s.series : '') + ' de ' + (s.issuer || 'emitente') + (s.issuer_document ? ' (' + s.issuer_document + ')' : '') + (s.issued_on ? ', emitida em ' + day(s.issued_on) : ''));
          if (s.net_cents != null) parts.push('valor líquido ' + brl(s.net_cents));
          if (s.installments != null) parts.push(s.installments + ' duplicata(s)');
        }
        $('[data-import-preview-summary]', preview).textContent = data.original_name + ' · ' + parts.join(' · ') + '.';
        var alertBox = $('[data-import-preview-alert]', preview);
        var check = s.balance_check;
        var balance = check && check.matches === false ? ' O saldo do banco (' + signed(check.bank_cents) + ') não confere com o do sistema (' + signed(check.system_cents) + '): diferença de ' + signed(check.difference_cents) + '.' : '';
        alertBox.innerHTML = data.error_count > 0
          ? '<div class="erp-alert erp-alert--danger" role="alert"><div><strong>' + data.error_count + ' linha(s) com erro.</strong> Corrija o arquivo e envie de novo: nada é gravado enquanto houver erro.' + esc(balance) + '</div></div>'
          : '<div class="erp-alert erp-alert--success" role="status"><div><strong>Todas as linhas estão certas.</strong> Confira e aplique.' + esc(balance) + '</div></div>';
        $('[data-import-preview-filter]', preview).hidden = data.error_count === 0;
        if (onlyErrors) onlyErrors.checked = data.error_count > 0;
        applyButton.hidden = data.error_count > 0 || data.status === 'applied';
        busy(applyButton, false);
        renderRows();
        form.hidden = true;
        if (fetchForm) fetchForm.hidden = true;
        preview.hidden = false;
        preview.focus();
      };
      // ADR 0318: extrato buscado direto no banco (Inter), com a mesma prévia do OFX.
      var fetchForm = $('[data-statement-fetch]', root);
      if (fetchForm) {
        fetchForm.addEventListener('submit', function (event) {
          event.preventDefault();
          if (!formValid(fetchForm)) return;
          var from = $('[name="from"]', fetchForm).value;
          var to = $('[name="to"]', fetchForm).value;
          if (from > to) { formError(fetchForm, 'O início do período precisa ser antes do fim.', $('[name="from"]', fetchForm)); return; }
          var fetchButton = $('[type="submit"]', fetchForm);
          busy(fetchButton, true);
          call('POST', root.getAttribute('data-statement-api'), { condominium_id: parseInt(fetchForm.getAttribute('data-condominium'), 10),
            bank_account_id: parseInt($('[name="bank_account_id"]', fetchForm).value, 10), from: from, to: to })
            .then(function (json) { busy(fetchButton, false); formError(fetchForm, ''); showPreview(json.data || {}); })
            .catch(function (error) { busy(fetchButton, false); formError(fetchForm, error.message); });
        });
      }
      form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!formValid(form)) return;
        var file = fileInput.files[0];
        var ext = (file.name.split('.').pop() || '').toLowerCase();
        if ((fileInput.getAttribute('accept') || '').split(',').indexOf('.' + ext) < 0) { formError(form, 'Envie um arquivo ' + fileInput.getAttribute('accept').replace(/\./g, '').toUpperCase().split(',').join(' ou ') + '.', fileInput); return; }
        var maxBytes = parseInt(fileInput.getAttribute('data-max-bytes'), 10) || 2000000;
        if (file.size < 1 || file.size > maxBytes) { formError(form, 'O arquivo está vazio ou passa de ' + Math.round(maxBytes / 1000000) + ' MB.', fileInput); return; }
        var body = new FormData();
        body.append('kind', kind);
        body.append('condominium_id', form.getAttribute('data-condominium'));
        var bank = $('[name="bank_account_id"]', form);
        if (bank) body.append('bank_account_id', bank.value);
        var expense = $('[name="chart_account_id"]', form);
        if (expense) body.append('chart_account_id', expense.value);
        var dueOn = $('[name="due_on"]', form);
        if (dueOn && dueOn.value) body.append('due_on', dueOn.value);
        body.append('file', file);
        var button = $('[type="submit"]', form);
        busy(button, true);
        progress.hidden = false;
        sendMultipart(root.getAttribute('data-preview-api'), csrf(), body, function (pct) { bar.style.width = pct + '%'; progress.setAttribute('aria-valuenow', String(pct)); })
          .then(function (json) { busy(button, false); progress.hidden = true; formError(form, ''); showPreview(json.data || {}); })
          .catch(function (error) { busy(button, false); progress.hidden = true; formError(form, error.message, fileInput); });
      });
      var reset = $('[data-import-reset]', preview);
      if (reset) reset.addEventListener('click', function () { current = null; preview.hidden = true; form.hidden = false; if (fetchForm) fetchForm.hidden = false; form.reset(); bar.style.width = '0%'; fileInput.focus(); });
    }

    var lineForm = $('[data-line-form]', root);
    if (lineForm) {
      var panel = $('#conciliar', root);
      if (panel && window.location.hash === '#conciliar') panel.focus();
      lineForm.addEventListener('submit', function (event) {
        event.preventDefault();
        var choice = $('[name="choice"]:checked', lineForm);
        if (!choice) { formError(lineForm, 'Escolha o lançamento que confere com a linha ou "Ignorar esta linha".', $('[name="choice"]', lineForm)); return; }
        if (!formValid(lineForm)) return;
        var body = choice.value === 'ignore' ? { action: 'ignore', note: $('[name="note"]', lineForm).value.trim() } : { action: 'match', entry_id: parseInt(choice.value, 10), note: $('[name="note"]', lineForm).value.trim() };
        var button = $('[type="submit"]', lineForm);
        busy(button, true);
        call('POST', lineForm.getAttribute('data-api'), body).then(function () {
          toast(body.action === 'match' ? 'Linha conciliada com o lançamento.' : 'Linha ignorada.', 'success');
          window.setTimeout(function () { window.location.href = route; }, 600);
        }).catch(function (error) { busy(button, false); formError(lineForm, error.message); });
      });
    }
  });

  /* Comunicação (AP-111, AP-137 e AP-138; ADR 0059 e 0075): comunicado geral, aviso de cobrança,
     agendar e cancelar o que ainda não saiu. Tudo pela API, que coloca um aviso por unidade na fila. */
  $$('[data-erp-communication]').forEach(function (root) {
    var call = apiClient(root);
    var route = root.getAttribute('data-route');
    var value = function (form, name) { var el = $('[name="' + name + '"]', form); return el ? el.value.trim() : ''; };
    var sendAt = function (form) {
      var later = $('[name="when"][value="later"]', form);
      return later && later.checked ? value(form, 'send_at') : '';
    };
    var whenSetup = function (form) {
      var box = $('[data-comm-send-at]', form);
      var input = box && $('[name="send_at"]', box);
      if (!box) return;
      $$('[name="when"]', form).forEach(function (radio) {
        radio.addEventListener('change', function () {
          var later = $('[name="when"][value="later"]', form).checked;
          box.hidden = !later;
          if (later) { input.setAttribute('required', ''); input.focus(); } else { input.removeAttribute('required'); input.removeAttribute('aria-invalid'); }
        });
      });
    };
    var post = function (form, url, body, done) {
      var button = $('[type="submit"]', form);
      busy(button, true);
      call('POST', url, body).then(function (json) { done(json.data || {}); }).catch(function (error) { busy(button, false); formError(form, error.message); });
    };
    var stamp = function (text) { var p = String(text || '').replace('T', ' ').slice(0, 16).split(' '); return (p[0] || '').split('-').reverse().join('/') + (p[1] ? ' ' + p[1] : ''); };
    var deliveryMode = root.getAttribute('data-delivery-mode') || 'log';
    var sentMessage = function (data, what) {
      var text = data.scheduled ? what + ' agendado para ' + stamp(data.send_at) + '.' : what + ' na fila para ' + (data.units_count || 0) + ' unidade(s).';
      // Teste do Djalma (09/11, item 10): fora de produção, dizer que nenhum e-mail sai para o morador.
      if (deliveryMode === 'log') text += ' Modo só registro: nenhum e-mail sai.';
      if (deliveryMode === 'sandbox') text += ' Modo de teste: só a caixa de teste recebe.';
      return text;
    };

    $$('[data-comm-count]', root).forEach(function (field) {
      var out = document.getElementById(field.getAttribute('data-comm-count'));
      var max = parseInt(field.getAttribute('maxlength') || field.getAttribute('data-max-length'), 10);
      var update = function () {
        // Com o Moves Editor (ADR 0610) conta o texto visível, sem a formatação.
        var rich = window.MovesEditors ? window.MovesEditors.textLength(field.id) : null;
        out.textContent = (rich === null ? field.value.length : rich).toLocaleString('pt-BR') + ' de ' + max.toLocaleString('pt-BR');
      };
      field.addEventListener('input', update);
      update();
    });

    /* Comunicado no modelo dos prints (ADR 0735): grupos, "fica no app até", anexos e vários condomínios. */
    var csrfToken = function () { return (($('[name="csrf"]', root) || {}).value || ''); };
    var checkedValues = function (form, name) { return $$('[name="' + name + '"]', form).filter(function (b) { return b.checked; }).map(function (b) { return b.value; }); };
    var commonFields = function (form) {
      var only = $('[name="print_attachments_only"]', form);
      return { subject: value(form, 'subject'), body: value(form, 'body'), groups: checkedValues(form, 'groups'),
        visible_until: value(form, 'visible_until') || null, print_attachments_only: !!(only && only.checked) };
    };
    var chosenFiles = function (form) {
      var input = $('[name="files"]', form);
      if (!input) return [];
      return window.ConnectUpload ? window.ConnectUpload.files(input) : Array.prototype.slice.call(input.files || []);
    };
    var filesProblem = function (form) {
      var input = $('[name="files"]', form);
      var files = chosenFiles(form);
      for (var i = 0; i < files.length; i++) { var problem = fileProblem(input, files[i]); if (problem) return problem.replace('20 MB', '10 MB'); }
      return '';
    };
    var attachUrl = root.getAttribute('data-attach-api') || '';
    /* Envia os anexos, um por vez, para cada comunicado criado. */
    var uploadAll = function (form, ids) {
      var input = $('[name="files"]', form);
      var files = chosenFiles(form);
      var cu = window.ConnectUpload;
      var chain = Promise.resolve();
      ids.forEach(function (id) {
        files.forEach(function (file) {
          chain = chain.then(function () {
            var body = new FormData();
            body.append('file', file);
            if (cu) cu.progress(input, file, 0);
            return sendMultipart(attachUrl.replace('__ID__', id), csrfToken(), body, function (pct) { if (cu) cu.progress(input, file, pct); })
              .then(function () { if (cu) cu.done(input, file); });
          });
        });
      });
      return chain;
    };
    $$('[data-comm-detach]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        var form = button.closest('form');
        ErpUI.confirm({ title: 'Tirar o anexo "' + button.getAttribute('data-label') + '"?', tone: 'danger', message: 'O arquivo continua no Disco Virtual, na pasta Comunicados.', confirmLabel: 'Tirar o anexo' }).then(function (yes) {
          if (!yes) return;
          busy(button, true);
          call('DELETE', form.getAttribute('data-api') + '/attachments/' + button.getAttribute('data-comm-detach'))
            .then(function () { toast('Anexo retirado.', 'success'); var item = button.closest('li'); if (item && item.parentNode) item.parentNode.removeChild(item); })
            .catch(function (error) { busy(button, false); toast(error.message, 'danger'); });
        });
      });
    });

    var announceForm = $('[data-announce-form]', root);
    if (announceForm) {
      whenSetup(announceForm);
      var unitsBox = $('[data-comm-units]', announceForm);
      var boxes = $$('[name="unit_ids"]', announceForm);
      var unitsCount = $('[data-comm-units-count]', announceForm);
      var audienceBox = $('[data-comm-audience]', announceForm);
      // Enviar para (ADR 0775): "Escolher condomínios" (campo de tags) ou "Todos os condomínios" (o servidor resolve pelo escopo).
      var target = $('[data-comm-target]', announceForm);
      var condosBox = $('[data-comm-condos]', announceForm);
      var allBox = $('[data-comm-all]', announceForm);
      var targetHint = $('[data-comm-target-hint]', announceForm);
      var condoBoxes = $$('[name="condominium_ids"]', announceForm);
      var condosCount = $('[data-comm-condos-count]', announceForm);
      var context = parseInt(announceForm.getAttribute('data-condominium'), 10);
      var toAll = function () { var r = $('[name="comm_target"]:checked', announceForm); return !!r && r.value === 'all'; };
      var pickedCondos = function () { return condoBoxes.filter(function (b) { return b.checked; }).map(function (b) { return parseInt(b.value, 10); }); };
      // Escolher unidades só vale com um condomínio só, o da barra (as unidades da lista são dele).
      var onlyContext = function () { if (!target) return true; var p = pickedCondos(); return !toAll() && p.length === 1 && p[0] === context; };
      var recount = function () { unitsCount.textContent = '(' + boxes.filter(function (b) { return b.checked; }).length + ' de ' + boxes.length + ')'; };
      var syncTarget = function () {
        if (!target) return;
        var all = toAll();
        var n = pickedCondos().length;
        condosBox.hidden = all;
        allBox.hidden = !all;
        if (targetHint) targetHint.hidden = all;
        if (condosCount) condosCount.textContent = !all && n > 1 ? '(' + n + ' condomínios)' : '';
        var single = onlyContext();
        audienceBox.hidden = !single;
        if (!single) { $('[name="audience"][value="all"]', announceForm).checked = true; unitsBox.hidden = true; }
      };
      boxes.forEach(function (b) { b.addEventListener('change', recount); });
      condoBoxes.forEach(function (b) { b.addEventListener('change', syncTarget); });
      $$('[name="comm_target"]', announceForm).forEach(function (r) { r.addEventListener('change', syncTarget); });
      syncTarget();
      $$('[name="audience"]', announceForm).forEach(function (radio) {
        radio.addEventListener('change', function () { unitsBox.hidden = $('[name="audience"]:checked', announceForm).value !== 'units'; });
      });
      announceForm.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!formValid(announceForm)) return;
        var all = target ? toAll() : false;
        var condos = all ? [] : (target ? pickedCondos() : [context]);
        if (!all && condos.length === 0) { formError(announceForm, 'Escolha ao menos um condomínio.', condoBoxes[0]); if (condosBox._erpTags) condosBox._erpTags.focus(); return; }
        var audience = onlyContext() ? $('[name="audience"]:checked', announceForm).value : 'all';
        var units = boxes.filter(function (b) { return b.checked; }).map(function (b) { return parseInt(b.value, 10); });
        if (audience === 'units' && units.length === 0) { formError(announceForm, 'Escolha ao menos uma unidade.', boxes[0]); return; }
        var problem = filesProblem(announceForm);
        if (problem) { formError(announceForm, problem, $('[name="files"]', announceForm)); return; }
        var body = commonFields(announceForm);
        if (all) body.all_condominiums = true; else body.condominium_ids = condos;
        body.audience = audience;
        body.unit_ids = audience === 'units' ? units : null;
        body.send_at = sendAt(announceForm);
        var emailBox = $('[name="send_email"]', announceForm);
        body.send_email = !!(emailBox && emailBox.checked);
        var when = body.send_at ? 'publicado em ' + stamp(body.send_at) : 'publicado agora';
        var where = all ? 'todos os ' + condoBoxes.length + ' condomínios do seu acesso' : condos.length > 1 ? condos.length + ' condomínios' : (audience === 'units' ? units.length : boxes.length) + ' unidade(s)';
        ErpUI.confirm({ title: 'Publicar o comunicado "' + body.subject + '"?', tone: 'primary', message: 'Vai para ' + where + ', ' + when + '. Aparece no app e no portal' + (body.send_email ? ' e também vai por e-mail para quem aceita comunicado.' : '; não vai por e-mail.'), undo: true, undoText: 'Depois dá para editar o texto ou cancelar o que ainda não saiu.', confirmLabel: body.send_at ? 'Agendar comunicado' : 'Publicar agora' }).then(function (yes) {
          if (!yes) return;
          post(announceForm, announceForm.getAttribute('data-api'), body, function (data) {
            var ids = data.batch ? data.batch.map(function (b) { return b.id; }) : [data.id];
            uploadAll(announceForm, ids).then(function () {
              var skipped = data.skipped && data.skipped.length ? ' Ficaram de fora, sem unidade ativa: ' + data.skipped.join(', ') + '.' : '';
              toast((ids.length > 1 ? 'Comunicado publicado em ' + ids.length + ' condomínios.' : sentMessage(data, 'Comunicado')) + skipped, skipped ? 'warning' : 'success');
              window.setTimeout(function () { window.location.href = route + '?comunicado=' + encodeURIComponent(data.id); }, 600);
            }).catch(function (error) {
              toast('O comunicado foi salvo, mas um anexo não subiu: ' + error.message + ' Abra o comunicado e envie de novo em Editar.', 'danger');
              window.setTimeout(function () { window.location.href = route + '?comunicado=' + encodeURIComponent(data.id); }, 2500);
            });
          });
        });
      });
    }

    var editForm = $('[data-announce-edit]', root);
    if (editForm) {
      editForm.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!formValid(editForm)) return;
        var problem = filesProblem(editForm);
        if (problem) { formError(editForm, problem, $('[name="files"]', editForm)); return; }
        var body = commonFields(editForm);
        var at = $('[name="send_at"]', editForm);
        if (at) body.send_at = at.value;
        post(editForm, editForm.getAttribute('data-api'), body, function (data) {
          uploadAll(editForm, [data.id]).then(function () {
            toast('Comunicado salvo. Ninguém é avisado de novo.', 'success');
            window.setTimeout(function () { window.location.href = editForm.getAttribute('data-detail'); }, 600);
          }).catch(function (error) { busy($('[type="submit"]', editForm), false); formError(editForm, 'O texto foi salvo, mas um anexo não subiu: ' + error.message); });
        });
      });
    }

    var collectionForm = $('[data-collection-form]', root);
    if (collectionForm && $('[type="submit"]', collectionForm)) {
      whenSetup(collectionForm);
      var unitBoxes = $$('[name="unit_ids"]', collectionForm);
      var all = $('[data-collection-all]', collectionForm);
      var minDays = $('[name="min_days_late"]', collectionForm);
      var counter = $('[data-collection-count]', collectionForm);
      unitBoxes.forEach(function (b) { if (b.disabled) b.setAttribute('data-reminded', ''); });
      var eligible = function () {
        var min = parseInt(minDays.value, 10) || 1;
        return unitBoxes.filter(function (b) { return !b.hasAttribute('data-reminded') && parseInt(b.closest('tr').getAttribute('data-days'), 10) >= min; });
      };
      var refresh = function () {
        var ok = eligible();
        unitBoxes.forEach(function (b) {
          if (b.hasAttribute('data-reminded')) return;
          var inside = ok.indexOf(b) >= 0;
          if (!inside) b.checked = false;
          b.disabled = !inside;
          b.closest('tr').classList.toggle('erp-muted', !inside);
        });
        var marked = ok.filter(function (b) { return b.checked; }).length;
        if (all) { all.checked = ok.length > 0 && marked === ok.length; all.indeterminate = marked > 0 && marked < ok.length; }
        counter.textContent = marked + ' de ' + ok.length + ' unidade(s) no aviso.';
      };
      unitBoxes.forEach(function (b) { b.addEventListener('change', refresh); });
      if (all) all.addEventListener('change', function () { var on = all.checked; eligible().forEach(function (b) { b.checked = on; }); refresh(); });
      minDays.addEventListener('input', function () { eligible().forEach(function (b) { if (b.disabled) b.checked = true; }); refresh(); });
      refresh();
      collectionForm.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!formValid(collectionForm)) return;
        var ok = eligible();
        var marked = ok.filter(function (b) { return b.checked; }).map(function (b) { return parseInt(b.value, 10); });
        if (marked.length === 0) { formError(collectionForm, 'Nenhuma unidade marcada para o aviso.', ok[0] || minDays); return; }
        var body = { condominium_id: parseInt(collectionForm.getAttribute('data-condominium'), 10), as_of: collectionForm.getAttribute('data-as-of'),
          min_days_late: parseInt(minDays.value, 10), unit_ids: marked.length === ok.length ? null : marked, send_at: sendAt(collectionForm) };
        ErpUI.confirm({ title: 'Enviar o aviso de débitos para ' + marked.length + ' unidade(s)?', tone: body.send_at ? 'primary' : 'danger', message: 'Só recebe quem autorizou a cobrança por e-mail.', undo: !!body.send_at, undoText: body.send_at ? 'Enquanto não sair, dá para cancelar o envio na tela do comunicado.' : 'Depois de enviado, o e-mail não volta.', confirmLabel: body.send_at ? 'Agendar aviso' : 'Enviar aviso' }).then(function (yes) {
          if (!yes) return;
          post(collectionForm, collectionForm.getAttribute('data-api'), body, function (data) {
            toast(sentMessage(data, 'Aviso de cobrança') + (data.skipped_recent ? ' ' + data.skipped_recent + ' unidade(s) já avisada(s) ficaram de fora.' : ''), 'success');
            window.setTimeout(function () { window.location.href = route + '?comunicado=' + encodeURIComponent(data.id); }, 900);
          });
        });
      });
    }

    var cancelDialog = $('#shortcut-cancel', root);
    var cancelForm = cancelDialog && $('[data-cancel-form]', cancelDialog);
    if (cancelForm) {
      $$('[data-cancel-open]', root).forEach(function (button) {
        button.addEventListener('click', function () {
          cancelForm.reset();
          formError(cancelForm, '');
          busy($('[type="submit"]', cancelForm), false);
          cancelForm.setAttribute('data-api', button.getAttribute('data-api'));
          $('[data-cancel-label]', cancelForm).textContent = button.getAttribute('data-label');
          openDialog(cancelDialog);
        });
      });
      cancelForm.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!formValid(cancelForm)) return;
        post(cancelForm, cancelForm.getAttribute('data-api'), { reason: value(cancelForm, 'reason').replace(/\s+/g, ' ') }, function (data) {
          cancelDialog.close();
          toast('Envio cancelado: ' + (data.stopped || 0) + ' aviso(s) parado(s) na fila.', 'success');
          reload();
        });
      });
    }
  });

  /* Cobrança (AP-117 e AP-039; ADR 0080 e 0076): registrar contato, abrir caso judicial e lançar o
     andamento, pela API. O caso só acompanha: nada vai a advogado ou tribunal. */
  $$('[data-erp-collections]').forEach(function (root) {
    var call = apiClient(root);
    var route = root.getAttribute('data-route');
    var value = function (form, name) { var el = $('[name="' + name + '"]', form); return el ? el.value.trim() : ''; };
    var post = function (form, url, body, done) {
      var button = $('[type="submit"]', form);
      busy(button, true);
      call('POST', url, body).then(function (json) { done(json.data || {}); }).catch(function (error) { busy(button, false); formError(form, error.message); });
    };
    var panel = $('#atender', root) || $('#abrir-caso', root);
    if (panel && (window.location.hash === '#atender' || window.location.hash === '#abrir-caso')) panel.focus();

    var contactForm = $('[data-contact-form]', root);
    if (contactForm) {
      var outcome = $('[data-contact-outcome]', contactForm);
      var promiseFields = $$('[data-contact-promise]', contactForm);
      var promiseOn = $('[name="promise_on"]', contactForm);
      outcome.addEventListener('change', function () {
        var promise = outcome.value === 'promise';
        promiseFields.forEach(function (f) { f.hidden = !promise; });
        if (promise) promiseOn.setAttribute('required', ''); else { promiseOn.removeAttribute('required'); promiseOn.removeAttribute('aria-invalid'); }
      });
      contactForm.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!formValid(contactForm)) return;
        var promise = outcome.value === 'promise';
        var unit = contactForm.getAttribute('data-unit');
        post(contactForm, contactForm.getAttribute('data-api'), { unit_id: parseInt(unit, 10), channel: value(contactForm, 'channel'), outcome: outcome.value,
          contact_name: value(contactForm, 'contact_name'), note: value(contactForm, 'note'), promise_on: promise ? value(contactForm, 'promise_on') : '',
          promise_cents: promise ? value(contactForm, 'promise_cents') : '', next_action_on: value(contactForm, 'next_action_on') }, function (contact) {
          /* Sem recarregar (ADR 0315): o contato entra no topo do histórico e na linha da fila. */
          var label = function (name) { var el = $('[name="' + name + '"]', contactForm); return el && el.selectedIndex > 0 ? el.options[el.selectedIndex].text : ''; };
          var day = function (iso) { var p = String(iso || '').slice(0, 10).split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : ''; };
          var channel = label('channel');
          var title = (contact.outcome_label || label('outcome')) + (contact.promise_on ? ' para ' + day(contact.promise_on) + (contact.promise_cents != null ? ' (' + brl(contact.promise_cents) + ')' : '') : '');
          var list = $('[data-contact-history]', root);
          var template = $('[data-contact-template]', root);
          if (list && template) {
            var item = template.content.firstElementChild.cloneNode(true);
            $('[data-slot="title"]', item).textContent = title;
            $('[data-slot="meta"]', item).textContent = channel + (contact.contact_name ? ' · ' + contact.contact_name : '') + ' · em aberto ' + brl(contact.open_cents || 0) + (contact.next_action_on ? ' · próxima ação ' + day(contact.next_action_on) : '');
            $('[data-slot="note"]', item).textContent = contact.note || '';
            $('[data-slot="at"]', item).textContent = day(contact.created_at) + ' ' + String(contact.created_at || '').slice(11, 16);
            list.insertBefore(item, list.firstChild);
            var empty = $('[data-contact-empty]', root);
            if (empty) empty.hidden = true;
          }
          var last = $('[data-row-last]', root);
          if (last) last.innerHTML = '';
          if (last) { last.appendChild(document.createTextNode(day(contact.created_at) + ' · ' + channel)); last.appendChild(document.createElement('br')); var muted = document.createElement('span'); muted.className = 'erp-muted'; muted.textContent = (contact.outcome_label || '') + (contact.promise_on ? ' para ' + day(contact.promise_on) : ''); last.appendChild(muted); }
          var next = $('[data-row-next]', root);
          if (next) { next.innerHTML = ''; var span = document.createElement('span'); if (contact.next_action_on) span.textContent = day(contact.next_action_on); else { span.className = 'erp-muted'; span.textContent = '—'; } next.appendChild(span); }
          contactForm.reset();
          promiseFields.forEach(function (f) { f.hidden = true; });
          promiseOn.removeAttribute('required');
          busy($('[type="submit"]', contactForm), false);
          toast('Contato registrado.', 'success');
        });
      });
    }

    var openForm = $('[data-case-open-form]', root);
    if (openForm) {
      var entryBoxes = $$('[name="entry_ids"]', openForm);
      var total = $('[data-case-total]', openForm);
      var sum = function () {
        var marked = entryBoxes.filter(function (b) { return b.checked; });
        total.textContent = '(' + marked.length + ' de ' + entryBoxes.length + ' · ' + brl(marked.reduce(function (t, b) { return t + (parseInt(b.getAttribute('data-amount'), 10) || 0); }, 0)) + ')';
      };
      entryBoxes.forEach(function (b) { b.addEventListener('change', sum); });
      sum();
      openForm.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!formValid(openForm)) return;
        var entries = entryBoxes.filter(function (b) { return b.checked; }).map(function (b) { return parseInt(b.value, 10); });
        if (entries.length === 0) { formError(openForm, 'Escolha ao menos uma conta vencida.', entryBoxes[0]); return; }
        ErpUI.confirm({ title: 'Abrir o caso judicial com ' + entries.length + ' conta(s)?', message: 'É só acompanhamento: nada é enviado a ninguém e nenhum encargo é criado.', undo: true, undoText: 'Dá para encerrar o caso depois, com um motivo.', confirmLabel: 'Abrir caso' }).then(function (yes) {
          if (!yes) return;
          var lawyer = value(openForm, 'lawyer_id');
          post(openForm, openForm.getAttribute('data-api'), { unit_id: parseInt(openForm.getAttribute('data-unit'), 10), entry_ids: entries, lawyer_id: lawyer === '' ? null : parseInt(lawyer, 10),
            case_number: value(openForm, 'case_number'), court: value(openForm, 'court').replace(/\s+/g, ' '), opened_on: value(openForm, 'opened_on'), note: value(openForm, 'note') }, function (data) {
            toast('Caso judicial nº ' + data.id + ' aberto.', 'success');
            window.setTimeout(function () { window.location.href = route + '?caso=' + encodeURIComponent(data.id); }, 600);
          });
        });
      });
    }

    var eventForm = $('[data-case-event-form]', root);
    if (eventForm) {
      var status = $('[data-case-status]', eventForm);
      var closeHint = $('[data-case-close-hint]', eventForm);
      var noteLabel = $('[data-case-note-label]', eventForm);
      status.addEventListener('change', function () {
        var closing = status.value === 'closed';
        closeHint.hidden = !closing;
        noteLabel.textContent = closing ? 'Motivo do encerramento' : 'Nota';
      });
      eventForm.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!formValid(eventForm)) return;
        var send = function () {
          var lawyer = value(eventForm, 'lawyer_id');
          post(eventForm, eventForm.getAttribute('data-api'), { happened_on: value(eventForm, 'happened_on'), to_status: status.value, note: value(eventForm, 'note'),
            lawyer_id: lawyer === '' ? null : parseInt(lawyer, 10), case_number: value(eventForm, 'case_number'), court: value(eventForm, 'court').replace(/\s+/g, ' ') }, function () {
            toast(status.value === 'closed' ? 'Caso encerrado.' : 'Andamento registrado.', 'success');
            reload();
          });
        };
        if (status.value !== 'closed') { send(); return; }
        ErpUI.confirm({ title: 'Encerrar o caso?', tone: 'danger', message: 'O caso fica encerrado e não recebe mais andamentos.', undo: false, undoText: 'Encerrado é definitivo: para continuar, abra um caso novo.', confirmLabel: 'Encerrar caso' })
          .then(function (yes) { if (yes) send(); });
      });
    }
  });

  /* Filtros GET que se aplicam ao escolher (ex.: unidade do painel AP-003). -- */
  /* Pelo teclado as setas trocam a opção sem abrir a lista: aí não envia, e o botão do formulário aplica (WCAG 3.2.2). */
  $$('select[data-erp-autosubmit]').forEach(function (select) {
    var byKey = false;
    select.addEventListener('keydown', function (event) { byKey = event.key !== 'Enter'; if (event.key === 'Enter' && select.value !== '' && select.form) { event.preventDefault(); select.form.requestSubmit ? select.form.requestSubmit() : select.form.submit(); } });
    select.addEventListener('pointerdown', function () { byKey = false; });
    select.addEventListener('change', function () { if (byKey || select.value === '' || !select.form) return; select.form.requestSubmit ? select.form.requestSubmit() : select.form.submit(); });
  });

  /* Campos da mesma linha alinhados (pedido do Djalma, 09/11) -------------------
     O CSS alinha os campos pelo topo e dá a mesma altura a inputs e selects. Quando um rótulo
     quebra em duas linhas, os controles da mesma linha ficariam em alturas diferentes: aqui os
     rótulos de cada linha ganham a altura do maior. Recalcula quando o formulário muda de tamanho
     (abrir um modal, mostrar um campo, redimensionar a janela). */
  var alignFieldLabels = function (grid) {
    var labels = [];
    var rows = {};
    Array.prototype.forEach.call(grid.children, function (field) {
      if (!field.classList || !field.classList.contains('erp-field')) return;
      var label = field.querySelector(':scope > label, :scope > .erp-field__label');
      if (!label) return;
      label.style.minHeight = '';
      labels.push(label);
    });
    labels.forEach(function (label) {
      if (!label.offsetParent) return;
      var top = Math.round(label.parentNode.getBoundingClientRect().top);
      (rows[top] = rows[top] || []).push(label);
    });
    Object.keys(rows).forEach(function (top) {
      var row = rows[top];
      if (row.length < 2) return;
      var max = Math.max.apply(null, row.map(function (l) { return l.getBoundingClientRect().height; }));
      row.forEach(function (l) { if (l.getBoundingClientRect().height < max - 0.5) l.style.minHeight = max + 'px'; });
    });
  };
  var formGrids = $$('.erp-form__grid');
  if (formGrids.length && 'ResizeObserver' in window) {
    var gridObserver = new ResizeObserver(function (entries) { entries.forEach(function (entry) { alignFieldLabels(entry.target); }); });
    formGrids.forEach(function (grid) { gridObserver.observe(grid); });
  } else {
    formGrids.forEach(alignFieldLabels);
  }

  /* Botões de envio mostram carregamento (formulários reais) --------------- */
  $$('form[data-erp-loading]').forEach(function (form) {
    form.addEventListener('submit', function () { var b = $('[type="submit"]', form); if (b) { b.classList.add('is-loading'); b.setAttribute('aria-busy', 'true'); } });
  });

  /* Cadastro rápido de unidades (ADR 0140): pré-visualiza e cria pela API /api/v1/unit-batches. */
  $$('[data-erp-unit-batch]').forEach(function (root) {
    var api = root.getAttribute('data-api');
    var call = apiClient(root);
    var form = $('[data-unit-batch-form]', root);
    var panel = $('[data-unit-batch-preview]', root);
    if (!form || !panel) return;
    var rows = $('[data-unit-batch-rows]', panel);
    var summary = $('[data-unit-batch-summary]', panel);
    var create = $('[data-unit-batch-create]', panel);
    var createLabel = $('[data-unit-batch-create-label]', panel);
    var last = null;
    var body = function () {
      var out = {};
      ['condominium_id', 'blocks', 'floor_from', 'floor_to', 'units_per_floor', 'digits', 'first_position', 'skip_floors', 'skip_numbers', 'extra_numbers', 'type', 'private_area'].forEach(function (name) {
        var field = form.elements[name];
        if (field) out[name] = String(field.value || '').trim();
      });
      return out;
    };
    var mark = function (fields) {
      $$('.is-invalid', form).forEach(function (el) { el.classList.remove('is-invalid'); });
      var first = null;
      Object.keys(fields || {}).forEach(function (name) { var el = form.elements[name]; if (el) { el.classList.add('is-invalid'); first = first || el; } });
      return first;
    };
    form.addEventListener('input', function () { if (last) { last = null; panel.hidden = true; } });
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      var button = $('[type="submit"]', form);
      busy(button, true);
      formError(form, '');
      call('POST', api + '/preview', body()).then(function (json) {
        var d = json.data;
        last = body();
        mark({});
        rows.innerHTML = d.units.map(function (u) {
          return '<tr><th scope="row" class="erp-nowrap">' + esc(u.label) + '</th><td>' + esc(u.block || '—') + '</td><td>' + esc(u.floor || '—') + '</td><td>' +
            (u.exists ? '<span class="erp-badge erp-badge--plain">Já existe</span>' : '<span class="erp-badge erp-badge--info">Nova</span>') + '</td></tr>';
        }).join('');
        summary.textContent = d.total + ' unidade(s) na sequência: ' + d.new + ' nova(s)' + (d.existing ? ', ' + d.existing + ' já cadastrada(s) (ficam como estão).' : '.');
        createLabel.textContent = d.new ? 'Criar ' + d.new + ' unidade(s)' : 'Nada a criar';
        create.disabled = !d.new;
        panel.hidden = false;
        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }).catch(function (error) {
        var first = mark(error.fields);
        formError(form, error.message, first);
        panel.hidden = true;
        last = null;
      }).then(function () { busy(button, false); });
    });
    create.addEventListener('click', function () {
      if (!last) return;
      busy(create, true);
      call('POST', api, last).then(function (json) {
        var d = json.data;
        toast(d.created + ' unidade(s) criada(s)' + (d.skipped ? '; ' + d.skipped + ' já existia(m).' : '.'), 'success');
        window.setTimeout(function () { window.location.href = root.getAttribute('data-measures'); }, 900);
      }).catch(function (error) {
        busy(create, false);
        toast(error.message, 'danger');
      });
    });
  });

  /* Configuração das unidades em massa (ADR 0311): marca na lista, escolhe no modal e grava pela API /api/v1/units/bulk-settings.
   * Só vão os campos alterados; "Manter como está" fica de fora. */
  $$('dialog[data-erp-unit-bulk]').forEach(function (dialog) {
    var api = dialog.getAttribute('data-erp-unit-bulk');
    var form = $('[data-unit-bulk-form]', dialog);
    var call = apiClient(dialog);
    var items = $$('[data-unit-bulk-item]');
    var all = $('[data-unit-bulk-all]');
    var open = $('[data-unit-bulk-open]');
    var label = $('[data-unit-bulk-selected]');
    var count = $('[data-unit-bulk-count]', dialog);
    var agencies = $('[data-unit-bulk-agencies]', dialog);
    var loaded = false;
    var marked = function () { return items.filter(function (i) { return i.checked; }).map(function (i) { return parseInt(i.value, 10); }); };
    var refresh = function () {
      var n = marked().length;
      if (open) open.disabled = n === 0;
      if (label) label.textContent = n ? n + ' unidade(s) marcada(s).' : 'Marque as unidades para configurar em massa.';
      if (count) count.textContent = n + ' unidade(s) marcada(s) nesta página.';
      if (all) { all.checked = n > 0 && n === items.length; all.indeterminate = n > 0 && n < items.length; }
    };
    items.forEach(function (i) { i.addEventListener('change', refresh); });
    if (all) all.addEventListener('change', function () { items.forEach(function (i) { i.checked = all.checked; }); refresh(); });
    if (open) open.addEventListener('click', function () {
      if (loaded || !agencies) return;
      loaded = true;
      call('GET', api).then(function (json) {
        (json.data.agencies || []).forEach(function (a) { var o = document.createElement('option'); o.value = String(a.id); o.textContent = a.name; agencies.appendChild(o); });
      }).catch(function () { loaded = false; });
    });
    $$('input[name$="__clear"]', form).forEach(function (box) {
      var input = form.elements[box.name.replace(/__clear$/, '')];
      box.addEventListener('change', function () { if (input) { input.disabled = box.checked; if (box.checked) input.value = ''; } });
    });
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      var settings = {};
      $$('select, input', form).forEach(function (el) {
        if (!el.name || el.name === 'csrf' || el.type === 'checkbox' || el.type === 'hidden') return;
        var clear = form.elements[el.name + '__clear'];
        if (clear && clear.checked) { settings[el.name] = null; return; }
        var value = String(el.value || '').trim();
        if (value === '') return;
        settings[el.name] = el.name === 'partner_agency_id' && value === 'none' ? null : value;
      });
      if (!Object.keys(settings).length) { formError(form, 'Escolha pelo menos uma configuração para alterar.'); return; }
      var ids = marked();
      if (!ids.length) { formError(form, 'Marque pelo menos uma unidade na lista.'); return; }
      var button = $('[data-unit-bulk-save]', form);
      busy(button, true);
      formError(form, '');
      call('POST', api, { condominium_id: parseInt(dialog.getAttribute('data-condominium'), 10), unit_ids: ids, settings: settings }).then(function (json) {
        var d = json.data;
        toast(d.updated + ' unidade(s) alterada(s)' + (d.unchanged ? '; ' + d.unchanged + ' já estava(m) assim.' : '.'), 'success');
        dialog.close();
        reload();
      }).catch(function (error) {
        var first = error.fields ? Object.keys(error.fields).map(function (k) { return form.elements[k]; }).filter(Boolean)[0] : null;
        formError(form, error.message, first);
      }).then(function () { busy(button, false); });
    });
    refresh();
  });

  /* Termo de entrada/saída (ADR 0311): clicar numa palavra-chave insere no ponto do cursor do texto. */
  $$('form[data-erp-move-term]').forEach(function (form) {
    var area = form.elements.body;
    if (!area) return;
    $$('[data-move-term-keyword]', form).forEach(function (button) {
      button.addEventListener('click', function () {
        var word = button.getAttribute('data-move-term-keyword');
        var start = area.selectionStart != null ? area.selectionStart : area.value.length;
        var end = area.selectionEnd != null ? area.selectionEnd : start;
        area.value = area.value.slice(0, start) + word + area.value.slice(end);
        area.focus();
        area.selectionStart = area.selectionEnd = start + word.length;
      });
    });
  });

  /* Inquilino e proprietário da unidade (ADR 0311, modelos 4/5/6): busca ou cadastro rápido, datas e faturas;
   * grava por POST /api/v1/units/{id}/occupant-change, que confere tudo de novo. */
  $$('[data-erp-unit-occupants]').forEach(function (root) {
    var dialog = $('#unit-occupant-dialog', root);
    var form = dialog && $('[data-unit-occupant-form]', dialog);
    if (!form) return;
    var call = apiClient(root);
    var search = $('[data-unit-occupant-search]', form);
    var results = $('[data-unit-occupant-results]', form);
    var chosen = $('[data-unit-occupant-chosen]', form);
    var pick = $('[data-unit-occupant-pick]', form);
    var quick = $('[data-unit-occupant-quick]', form);
    var history = $('[data-unit-occupant-history]', form);
    var dates = $('[data-unit-occupant-dates]', form);
    var exit = $('[data-unit-occupant-exit]', form);
    var found = [];
    var timer = null;
    var seq = 0;
    var mode = 'pick';
    var setMode = function (next) {
      mode = next;
      quick.hidden = next !== 'quick';
      search.closest('.erp-inline-field').hidden = next === 'quick';
      results.hidden = next === 'quick';
      if (next === 'quick') { form.elements.person_id.value = ''; chosen.hidden = true; form.elements.person_name.focus(); }
    };
    var syncDates = function () { dates.hidden = !history.checked; };
    $$('[data-unit-occupant-open]', root).forEach(function (button) {
      button.addEventListener('click', function () {
        var role = button.getAttribute('data-unit-occupant-open');
        var label = button.getAttribute('data-label');
        form.reset();
        form.elements.role.value = role;
        form.elements.person_id.value = '';
        $('[data-unit-occupant-legend]', form).textContent = 'Novo ' + label;
        $$('[data-unit-occupant-role]', form).forEach(function (el) { el.textContent = label; });
        exit.hidden = button.getAttribute('data-has-current') !== '1';
        results.innerHTML = '';
        chosen.hidden = true;
        formError(form, '');
        setMode('pick');
        syncDates();
        dialog._erpTrigger = button;
        openDialog(dialog);
        search.focus();
      });
    });
    history.addEventListener('change', syncDates);
    $('[data-unit-occupant-new]', form).addEventListener('click', function () { setMode('quick'); });
    $('[data-unit-occupant-back]', form).addEventListener('click', function () { setMode('pick'); search.focus(); });
    search.addEventListener('input', function () {
      window.clearTimeout(timer);
      var q = search.value.trim();
      if (q.length < 3) { results.innerHTML = ''; return; }
      timer = window.setTimeout(function () {
        var mine = ++seq;
        call('GET', root.getAttribute('data-search') + '?q=' + encodeURIComponent(q) + '&limit=10').then(function (json) {
          if (mine !== seq) return;
          found = json.data || [];
          results.innerHTML = found.length ? found.map(function (p, i) {
            return '<li><button type="button" class="erp-unit-occupants__option" role="option" data-occupant-pick="' + i + '"><strong>' + esc(p.name) + '</strong> <span class="erp-muted">' + esc(p.document_masked || 'sem documento') + '</span></button></li>';
          }).join('') : '<li class="erp-muted">Ninguém encontrado. Use "Nova pessoa" para cadastrar.</li>';
        }).catch(function (error) { if (mine === seq) results.innerHTML = '<li class="erp-muted">' + esc(error.message) + '</li>'; });
      }, 300);
    });
    results.addEventListener('click', function (event) {
      var b = event.target.closest('[data-occupant-pick]');
      if (!b) return;
      var p = found[parseInt(b.getAttribute('data-occupant-pick'), 10)];
      form.elements.person_id.value = String(p.id);
      chosen.textContent = 'Escolhida: ' + p.name + (p.document_masked ? ' (' + p.document_masked + ')' : '');
      chosen.hidden = false;
      results.innerHTML = '';
    });
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      var body = { role: form.elements.role.value, history: history.checked, invoices: (form.querySelector('input[name="invoices"]:checked') || {}).value || 'none' };
      if (mode === 'quick') {
        body.person = { name: form.elements.person_name.value.trim(), document: form.elements.person_document.value.trim(), email: form.elements.person_email.value.trim(), phone: form.elements.person_phone.value.trim() };
      } else if (form.elements.person_id.value) {
        body.person_id = parseInt(form.elements.person_id.value, 10);
      } else {
        formError(form, 'Escolha a pessoa na busca ou cadastre uma nova.', search);
        return;
      }
      if (history.checked) {
        body.entry_on = form.elements.entry_on.value;
        body.exit_on = exit.hidden ? form.elements.entry_on.value : form.elements.exit_on.value;
      }
      var button = $('[data-unit-occupant-save]', form);
      busy(button, true);
      formError(form, '');
      call('POST', root.getAttribute('data-api'), body).then(function (json) {
        var d = json.data;
        var extra = d.invoices === 'not_payer' ? ' As faturas não mudam: quem paga é outra pessoa.' : (d.moved ? ' ' + d.moved + ' fatura(s) passaram para a pessoa nova.' : '');
        toast('Alteração gravada.' + extra + (d.with_boleto ? ' ' + d.with_boleto + ' com boleto gerado continuam como estavam.' : ''), 'success');
        dialog.close();
        reload();
      }).catch(function (error) {
        var fields = error.fields || {};
        var map = { 'person.name': 'person_name', 'person.document': 'person_document', 'person.email': 'person_email', 'person.phone': 'person_phone' };
        var first = Object.keys(fields).map(function (k) { return form.elements[map[k] || k]; }).filter(function (el) { return el && el.focus; })[0];
        formError(form, error.message, first);
      }).then(function () { busy(button, false); });
    });
  });

  /* Unidades do lançamento novo (ADR 0313; janela "Selecionar unidades" do ADR 0833). O campo mostra o resumo e abre
     a janela; lá ficam só as unidades do condomínio escolhido, com busca e "Selecionar todas" (vale para as que a busca
     mostra). Confirmar grava a primeira em unit_id e as outras em extra_unit_ids[]; Cancelar ou Esc desfaz as marcações.
     Com duas ou mais aparece "Forma de divisão". O servidor confere tudo de novo. */
  $$('[data-entry-units]').forEach(function (box) {
    var form = box.closest('form');
    var dialog = $('dialog', box);
    if (!form || !dialog) return;
    var condo = form.querySelector('[name="condominium_id"]');
    var hidden = $('[data-entry-units-hidden]', box);
    var summary = $('[data-entry-units-summary]', box);
    var count = $('[data-entry-units-count]', box);
    var field = $('.erp-unit-picker__field', box);
    var openers = $$('[data-entry-units-open]', box);
    var mode = form.querySelector('[data-entry-units-mode]');
    var rows = $$('[data-entry-unit-row]', dialog);
    var all = $('[data-entry-units-all]', dialog);
    var allLabel = $('[data-entry-units-all-label]', dialog);
    var search = $('[data-entry-units-search]', dialog);
    var empty = $('[data-entry-units-empty]', dialog);
    var none = $('[data-entry-units-none]', dialog);
    var picked = $('[data-entry-units-picked]', dialog);
    var max = parseInt(box.getAttribute('data-max'), 10) || 100;
    var snapshot = [];
    var confirmed = false;
    var boxOf = function (row) { return $('[data-entry-unit]', row); };
    var inCondo = function (row) { var v = condo ? condo.value : ''; return v !== '' && row.getAttribute('data-condominium') === v; };
    var visible = function () { return rows.filter(function (row) { return !row.hidden; }); };
    var checked = function () { return rows.filter(function (row) { return inCondo(row) && boxOf(row).checked; }); };
    var refreshDialog = function () {
      var term = search ? search.value.trim().toLowerCase() : '';
      var condoRows = 0;
      rows.forEach(function (row) {
        var ok = inCondo(row);
        if (!ok) boxOf(row).checked = false;
        if (ok) condoRows++;
        row.hidden = !ok || (term !== '' && row.getAttribute('data-search').indexOf(term) < 0);
        row.classList.toggle('is-checked', boxOf(row).checked);
      });
      var shown = visible();
      var on = shown.filter(function (row) { return boxOf(row).checked; }).length;
      if (empty) empty.hidden = condoRows > 0;
      if (none) none.hidden = condoRows === 0 || shown.length > 0;
      if (all) {
        all.disabled = shown.length === 0;
        all.checked = shown.length > 0 && on === shown.length;
        all.indeterminate = on > 0 && on < shown.length;
      }
      if (allLabel) allLabel.textContent = term === '' ? 'Selecionar todas (' + shown.length + ')' : 'Selecionar as ' + shown.length + ' encontradas';
      var n = checked().length;
      if (picked) picked.textContent = n === 0 ? 'Nenhuma marcada' : (n === 1 ? '1 unidade marcada' : n + ' unidades marcadas');
    };
    var write = function () {
      var has = !condo || condo.value !== '';
      var list = checked();
      var ids = list.map(function (row) { return boxOf(row).value; });
      var labels = list.map(function (row) { return boxOf(row).getAttribute('data-label'); });
      while (hidden.firstChild) hidden.removeChild(hidden.firstChild);
      var add = function (name, value) { var input = document.createElement('input'); input.type = 'hidden'; input.name = name; input.value = value; hidden.appendChild(input); };
      add('unit_id', ids.length ? ids[0] : '');
      ids.slice(1).forEach(function (id) { add('extra_unit_ids[]', id); });
      summary.textContent = !has ? 'Escolha o condomínio primeiro' : (labels.length === 0 ? summary.getAttribute('data-empty')
        : (labels.length <= 3 ? labels.join(', ') : labels.slice(0, 3).join(', ') + ' e mais ' + (labels.length - 3)));
      field.classList.toggle('is-empty', labels.length === 0);
      if (count) { count.textContent = String(labels.length); count.hidden = labels.length < 2; }
      if (mode) mode.hidden = labels.length < 2;
    };
    var syncCondo = function () {
      openers.forEach(function (b) { b.disabled = !!condo && condo.value === ''; });
      refreshDialog();
      write();
    };
    openers.forEach(function (b) {
      b.addEventListener('click', function () {
        snapshot = rows.map(function (row) { return boxOf(row).checked; });
        confirmed = false;
        if (search) search.value = '';
        refreshDialog();
        if (typeof dialog.showModal === 'function') dialog.showModal(); else dialog.setAttribute('open', '');
        (search || all || dialog).focus();
      });
    });
    dialog.addEventListener('close', function () {
      if (!confirmed) rows.forEach(function (row, i) { boxOf(row).checked = !!snapshot[i]; });
      refreshDialog();
      field.focus();
    });
    $$('[data-entry-units-cancel]', dialog).forEach(function (b) { b.addEventListener('click', function () { dialog.close(); }); });
    var confirmButton = $('[data-entry-units-confirm]', dialog);
    if (confirmButton) confirmButton.addEventListener('click', function () {
      if (checked().length > max) { toast('Escolha até ' + max + ' unidades por cadastro. Para o condomínio inteiro, use a fatura.', 'danger'); return; }
      confirmed = true;
      write();
      dialog.close();
    });
    if (all) all.addEventListener('change', function () { visible().forEach(function (row) { boxOf(row).checked = all.checked; }); refreshDialog(); });
    rows.forEach(function (row) {
      boxOf(row).addEventListener('change', refreshDialog);
      row.addEventListener('click', function (event) {
        if (event.target.closest('input, label, a, button')) return;
        boxOf(row).checked = !boxOf(row).checked;
        refreshDialog();
      });
    });
    if (search) {
      search.addEventListener('input', refreshDialog);
      // Enter na busca não envia o formulário da conta (a janela fica dentro dele).
      search.addEventListener('keydown', function (event) { if (event.key === 'Enter') event.preventDefault(); });
    }
    if (condo) condo.addEventListener('change', syncCondo);
    syncCondo();
  });

  /* Nova Receita (AP-025, ADR 0313): rateio, valor de cada unidade, fundo de reserva e repetição, por
     POST /api/v1/revenues. Parte escondida fica desabilitada (não valida nem vai no envio). */
  $$('[data-revenue-form]').forEach(function (form) {
    var root = form.closest('[data-erp-shortcuts]') || form;
    var call = apiClient(root);
    var value = function (name) { var el = $('[name="' + name + '"]', form); return el && !el.disabled ? el.value.replace(/\s+/g, ' ').trim() : ''; };
    var apportion = $('[data-revenue-apportion]', form);
    var split = $('[data-revenue-split]', form);
    var method = $('[data-revenue-method]', form);
    var amountField = $('[data-revenue-amount]', form);
    var amountLabel = $('[data-revenue-amount-label]', form);
    var amountInput = $('[name="amount_cents"]', form);
    var rows = $$('[data-revenue-unit]', form);
    var boxes = rows.map(function (row) { return $('[name="unit_ids"]', row); });
    var all = $('[data-revenue-all]', form);
    var count = $('[data-revenue-count]', form);
    var reserve = $('[data-revenue-reserve]', form);
    var repeat = $('[data-revenue-repeat]', form);
    var toggle = function (selector, on) {
      $$(selector, form).forEach(function (el) {
        el.hidden = !on;
        $$('input, select', el).forEach(function (input) { input.disabled = !on; });
      });
    };
    var refresh = function () {
      var mode = apportion ? apportion.value : 'none';
      var custom = mode !== 'none' && method && method.value === 'custom';
      split.hidden = mode === 'none';
      split.disabled = mode === 'none';
      $$('[data-revenue-split-only]', form).forEach(function (el) { el.disabled = mode === 'none'; });
      rows.forEach(function (row, i) {
        var show = mode === 'chosen' || row.getAttribute('data-exempt') !== '1';
        row.hidden = !show;
        if (mode === 'all') boxes[i].checked = show;
        boxes[i].disabled = mode !== 'chosen';
        var input = $('[data-unit-amount]', row);
        if (input) { input.disabled = !custom || !boxes[i].checked || !show; input.required = !input.disabled; }
      });
      if (all) { all.disabled = mode !== 'chosen'; all.checked = boxes.every(function (b) { return b.checked || b.closest('tr').hidden; }); }
      $$('[data-revenue-value-col]', form).forEach(function (cell) { cell.hidden = !custom; });
      amountField.hidden = custom;
      amountInput.disabled = custom;
      amountLabel.textContent = mode === 'none' || (method && method.value === 'fixed') ? (mode === 'none' ? 'Valor (R$) *' : 'Valor por unidade (R$) *') : 'Valor total a ratear (R$) *';
      if (count) {
        var marked = boxes.filter(function (b, i) { return b.checked && !rows[i].hidden; }).length;
        count.textContent = marked + ' unidade(s) na receita.';
      }
      toggle('[data-revenue-reserve-field]', mode !== 'none' && reserve && reserve.checked);
      toggle('[data-revenue-repeat-field]', repeat && repeat.checked);
    };
    [apportion, method, reserve, repeat].forEach(function (el) { if (el) el.addEventListener('change', refresh); });
    boxes.forEach(function (b) { b.addEventListener('change', refresh); });
    if (all) all.addEventListener('change', function () { boxes.forEach(function (b, i) { if (!rows[i].hidden) b.checked = all.checked; }); refresh(); });
    refresh();
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!formValid(form)) return;
      var mode = apportion ? apportion.value : 'none';
      var body = { condominium_id: parseInt(form.getAttribute('data-condominium'), 10), apportion: mode, description: value('description'),
        chart_account_id: parseInt(value('chart_account_id'), 10), competence: value('competence'), due_on: value('due_on'),
        amount_cents: value('amount_cents'), document_number: value('document_number'), repeat: repeat && repeat.checked ? parseInt(value('repeat'), 10) : 1 };
      if (value('cost_center_id') !== '') body.cost_center_id = parseInt(value('cost_center_id'), 10);
      if (value('related_account_id') !== '') body.related_account_id = parseInt(value('related_account_id'), 10);
      var label = $('[name="repeat_label"]', form);
      body.repeat_label = !!(label && !label.disabled && label.checked);
      ['repeat_start', 'repeat_total'].forEach(function (name) {
        var field = $('[name="' + name + '"]', form);
        if (field && !field.disabled && field.value.trim() !== '') body[name] = parseInt(field.value, 10);
      });
      if (mode !== 'none') {
        body.method = method.value;
        body.payer = value('payer') || 'responsible';
        if (value('invoice_type_id') !== '') body.invoice_type_id = parseInt(value('invoice_type_id'), 10);
        var units = boxes.filter(function (b, i) { return b.checked && !rows[i].hidden; }).map(function (b) { return parseInt(b.value, 10); });
        if (units.length === 0) { formError(form, 'Escolha ao menos uma unidade.', boxes[0]); return; }
        if (mode === 'chosen') body.unit_ids = units;
        if (method.value === 'custom') {
          body.unit_amounts = {};
          units.forEach(function (id) { var input = $('[data-unit-amount="' + id + '"]', form); body.unit_amounts[id] = input ? input.value.trim() : ''; });
        }
        if (reserve && reserve.checked) { body.reserve_percent = value('reserve_percent'); body.reserve_account_id = parseInt(value('reserve_account_id'), 10); }
      }
      var button = $('[type="submit"]', form);
      /* Anexos (modelo 8, ADR 0323): depois de lançar, cada arquivo vai uma vez para todas as contas geradas
         (POST /api/v1/entry-attachments). Falha num anexo não desfaz a receita: o aviso diz qual ficou de fora. */
      var filesInput = $('[data-revenue-files]', form);
      var files = filesInput && filesInput.files ? Array.prototype.slice.call(filesInput.files) : [];
      if (files.length > 5) { formError(form, 'Escolha até 5 anexos.', filesInput); return; }
      var big = files.filter(function (f) { return f.size < 1 || f.size > 20 * 1024 * 1024; })[0];
      if (big) { formError(form, 'O anexo ' + big.name + ' está vazio ou passa de 20 MB.', filesInput); return; }
      busy(button, true);
      call('POST', form.getAttribute('data-api'), body).then(function (json) {
        var data = json.data || {};
        var entries = data.entries || [];
        var kind = ($('[data-revenue-files-kind]', form) || {}).value || 'outro';
        var token = (($('[name="csrf"]', root) || {}).value || '');
        var failed = [];
        var chain = files.reduce(function (promise, file) {
          return promise.then(function () {
            if (!entries.length) return null;
            var upload = new FormData();
            upload.append('entry_ids', entries.join(','));
            upload.append('kind', kind);
            upload.append('file', file);
            /* Um anexo por vez, com o progresso no cartão do arquivo (ADR 0628). */
            var cu = window.ConnectUpload;
            if (cu) { cu.progress(filesInput, file, 0); }
            return sendMultipart(form.getAttribute('data-attach-api'), token, upload, function (pct) { if (cu) { cu.progress(filesInput, file, pct); } })
              .then(function () { if (cu) { cu.done(filesInput, file); } })
              .catch(function (error) { if (cu) { cu.fail(filesInput, file, 'Falha no envio: ' + error.message + ' Anexe na ficha do lançamento.'); } failed.push(file.name + ' (' + error.message + ')'); });
          });
        }, Promise.resolve());
        return chain.then(function () {
          toast('Receita lançada: ' + entries.length + ' conta(s) a receber' + ((data.months || 1) > 1 ? ', em ' + data.months + ' meses' : '')
            + (files.length ? ', com ' + (files.length - failed.length) + ' anexo(s)' : '') + '.', 'success');
          if (failed.length) { toast('Anexo não enviado: ' + failed.join('; ') + '. Anexe na ficha do lançamento.', 'warning', { persist: true }); return; }
          window.setTimeout(function () { window.location.href = root.getAttribute('data-route'); }, 700);
        });
      }).catch(function (error) { busy(button, false); formError(form, error.message); });
    });
  });

  /* Atalhos da lista de lançamentos (ADR 0313, modelo 7): marca lançamentos, copia para outra competência
     (POST /api/v1/entries/copy) ou exclui = cancela com motivo (POST /api/v1/entries/cancel). Tudo ou nada no servidor. */
  $$('[data-entry-shortcuts]').forEach(function (bar) {
    var condominium = parseInt(bar.getAttribute('data-condominium') || '0', 10);
    if (!condominium) return;
    var call = apiClient(bar);
    var picks = $$('[data-entry-pick]');
    var all = $('[data-entry-pick-all]');
    var label = $('[data-entry-picked]', bar);
    var chosen = function () { return picks.filter(function (b) { return b.checked; }).map(function (b) { return parseInt(b.value, 10); }); };
    var refresh = function () {
      var n = chosen().length;
      if (label) label.textContent = n === 0 ? 'Marque lançamentos na lista para copiar ou excluir.' : n + ' lançamento(s) marcado(s).';
      $$('[data-entry-needs-pick]', bar).forEach(function (b) { b.disabled = n === 0; });
      $$('[data-entry-pick-count]').forEach(function (p) { p.textContent = n + ' lançamento(s) marcado(s) nesta página.'; });
      if (all) { all.checked = n > 0 && n === picks.length; all.indeterminate = n > 0 && n < picks.length; }
    };
    picks.forEach(function (b) { b.addEventListener('change', refresh); });
    if (all) all.addEventListener('change', function () { picks.forEach(function (b) { b.checked = all.checked; }); refresh(); });
    refresh();
    var wire = function (selector, build, done) {
      var form = $(selector);
      if (!form) return;
      form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!formValid(form)) return;
        var ids = chosen();
        if (ids.length === 0) { formError(form, 'Marque ao menos um lançamento.'); return; }
        var button = $('[type="submit"]', form);
        busy(button, true);
        call('POST', form.getAttribute('data-api'), build(form, ids)).then(function (json) {
          var dialog = form.closest('dialog');
          if (dialog) dialog.close();
          toast(done(json.data || {}), 'success');
          reload();
        }).catch(function (error) { busy(button, false); formError(form, error.message); });
      });
    };
    wire('[data-entry-copy-form]', function (form, ids) { return { condominium_id: condominium, entry_ids: ids, competence: $('[name="competence"]', form).value }; },
      function (data) { return (data.count || 0) + ' lançamento(s) copiado(s) para ' + String(data.competence || '').split('-').reverse().join('/') + '.'; });
    wire('[data-entry-cancel-form]', function (form, ids) { return { condominium_id: condominium, entry_ids: ids, reason: $('[name="reason"]', form).value.replace(/\s+/g, ' ').trim() }; },
      function (data) { return (data.count || 0) + ' lançamento(s) excluído(s) (cancelados, com o motivo no histórico).'; });
  });

  /* Fração ideal e área em grade (AP-167, ADR 0140): divide e grava pela API /api/v1/unit-measures. */
  $$('[data-erp-unit-measures]').forEach(function (root) {
    var api = root.getAttribute('data-api');
    var condominium = parseInt(root.getAttribute('data-condominium') || '0', 10);
    var call = apiClient(root);
    var form = $('[data-unit-measures-form]', root);
    if (!form) return;
    var changes = $('[data-unit-measures-changes]', root);
    var inputs = $$('input[name="ideal_fraction"], input[name="private_area"]', form);
    var toNumber = function (text) {
      var t = String(text || '').trim().replace(/\s/g, '');
      if (t === '') return null;
      var percent = /%$/.test(t);
      t = t.replace(/%$/, '');
      if (t.indexOf(',') >= 0) t = t.replace(/\./g, '').replace(',', '.');
      if (!/^\d+(\.\d+)?$/.test(t)) return NaN;
      var n = parseFloat(t);
      return percent ? n / 100 : n;
    };
    var pct = function (n) { return (n * 100).toLocaleString('pt-BR', { minimumFractionDigits: 4, maximumFractionDigits: 4 }) + '%'; };
    var dec = function (n, d) { return n.toLocaleString('pt-BR', { minimumFractionDigits: d, maximumFractionDigits: d, useGrouping: false }); };
    var changed = function () { return inputs.filter(function (input) { return input.value.trim() !== input.getAttribute('data-original'); }); };
    var refresh = function () {
      var sum = 0, area = 0;
      $$('[data-unit-row]', form).forEach(function (row) {
        var fractionInput = $('input[name="ideal_fraction"]', row);
        var areaInput = $('input[name="private_area"]', row);
        var f = toNumber(fractionInput.value);
        var a = toNumber(areaInput.value);
        fractionInput.classList.toggle('is-invalid', f !== null && (isNaN(f) || f <= 0 || f > 1));
        areaInput.classList.toggle('is-invalid', a !== null && isNaN(a));
        $('[data-unit-percent]', row).textContent = f === null || isNaN(f) ? '—' : pct(f);
        if (f !== null && !isNaN(f)) sum += f;
        if (a !== null && !isNaN(a)) area += a;
      });
      $('[data-unit-fraction-total]', form).textContent = dec(sum, 6);
      $('[data-unit-percent-total]', form).textContent = pct(sum);
      $('[data-unit-area-total]', form).textContent = area.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      var n = changed().length;
      if (changes) changes.textContent = (n ? n + ' campo(s) alterado(s). ' : 'Nenhuma alteração. ') + 'Soma: ' + pct(sum) + (Math.abs(sum - 1) <= 0.0001 ? ' (fecha 100%)' : '');
    };
    inputs.forEach(function (input) {
      input.addEventListener('input', refresh);
      input.addEventListener('keydown', function (event) {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        var row = input.closest('tr').nextElementSibling;
        var next = row && $('input[name="' + input.name + '"]', row);
        if (next) next.focus(); else $('[type="submit"]', form).focus();
      });
    });
    $$('[data-unit-measures-distribute]', form).forEach(function (button) {
      button.addEventListener('click', function () {
        var units = $$('[data-unit-row]', form).map(function (row) { return { id: parseInt(row.getAttribute('data-unit-row'), 10), private_area: $('input[name="private_area"]', row).value.trim() }; });
        busy(button, true);
        formError(form, '');
        call('POST', api + '/distribute', { mode: button.getAttribute('data-unit-measures-distribute'), units: units }).then(function (json) {
          var fractions = json.data.fractions || {};
          $$('[data-unit-row]', form).forEach(function (row) {
            var value = fractions[row.getAttribute('data-unit-row')];
            if (value != null) $('input[name="ideal_fraction"]', row).value = dec(parseFloat(value), 6);
          });
          refresh();
          toast('Frações preenchidas na grade. Confira e salve.', 'info');
        }).catch(function (error) { formError(form, error.message); }).then(function () { busy(button, false); });
      });
    });
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      var list = changed();
      if (!list.length) { toast('Nenhuma alteração.', 'info'); return; }
      var bad = $$('.is-invalid', form);
      if (bad.length) { bad[0].focus(); toast('Corrija os campos marcados antes de salvar.', 'warning'); return; }
      var byUnit = {};
      list.forEach(function (input) {
        var id = input.closest('tr').getAttribute('data-unit-row');
        byUnit[id] = byUnit[id] || { id: parseInt(id, 10) };
        byUnit[id][input.name] = input.value.trim();
      });
      var button = $('[type="submit"]', form);
      busy(button, true);
      formError(form, '');
      call('PUT', api, { condominium_id: condominium, units: Object.keys(byUnit).map(function (k) { return byUnit[k]; }) }).then(function (json) {
        toast(json.data.updated + ' unidade(s) atualizada(s).', 'success');
        reload();
      }).catch(function (error) {
        busy(button, false);
        var fields = error.fields || {};
        var messages = Object.keys(fields).map(function (k) { return fields[k]; });
        formError(form, messages.length > 1 ? messages.slice(0, 5).join(' ') : error.message);
      });
    });
    refresh();
  });

  // Atendimento do chamado como no Help Desk (ADR 0307): resposta ou nota interna, cronômetro do tempo dedicado,
  // respostas rápidas e "selecionar todos" da fila.
  $$('[data-erp-ticket-composer]').forEach(function (form) {
    var internal = $('[data-erp-ticket-internal]', form), time = $('[data-erp-ticket-time]', form), clock = $('[data-erp-ticket-timer]', form);
    var label = $('[data-erp-ticket-label]', form), text = $('textarea', form), toggle = $('[data-erp-ticket-timer-toggle]', form);
    var seconds = 0, running = true;
    var show = function () {
      var h = Math.floor(seconds / 3600), m = Math.floor(seconds % 3600 / 60), s = seconds % 60;
      clock.textContent = [h, m, s].map(function (n) { return (n < 10 ? '0' : '') + n; }).join(':');
      time.value = String(seconds);
    };
    window.setInterval(function () { if (running && !document.hidden) { seconds += 1; show(); } }, 1000);
    toggle.addEventListener('click', function () {
      running = !running;
      toggle.textContent = running ? 'Pausar' : 'Continuar';
      toggle.setAttribute('aria-label', running ? 'Pausar cronômetro' : 'Continuar cronômetro');
      clock.parentNode.classList.toggle('is-paused', !running);
    });
    $('[data-erp-ticket-timer-reset]', form).addEventListener('click', function () { seconds = 0; show(); });
    $$('[data-erp-ticket-mode]', form).forEach(function (button) {
      button.addEventListener('click', function () {
        var isInternal = button.getAttribute('data-erp-ticket-mode') === '1';
        internal.value = isInternal ? '1' : '0';
        form.classList.toggle('is-internal', isInternal);
        label.textContent = isInternal ? 'Nota interna (só a equipe vê)' : 'Resposta para quem pediu';
        $$('[data-erp-ticket-mode]', form).forEach(function (other) {
          other.classList.toggle('is-active', other === button);
          other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
        });
      });
    });
    var template = $('[data-erp-ticket-template]', form);
    if (template) {
      template.addEventListener('change', function () {
        if (!template.value) return;
        // Moves Editor (ADR 0610): a resposta rápida entra na posição do cursor; sem o editor, no fim do texto.
        if (!(window.MovesEditors && window.MovesEditors.insert(text.id, template.value))) { text.value = (text.value ? text.value + '\n\n' : '') + template.value; text.focus(); }
        template.value = '';
      });
    }
    form.addEventListener('submit', function () { time.value = String(seconds); });
  });
  $$('[data-erp-ticket-all]').forEach(function (all) {
    all.addEventListener('change', function () {
      $$('input[name="ticket_ids[]"]').forEach(function (box) { box.checked = all.checked; });
    });
  });
  // Fila de chamados (ADR 0622): o lote sem nenhum chamado marcado avisa, como no Help Desk, e o modal
  // "Abrir chamado" reabre sozinho quando o envio volta com erro de preenchimento.
  $$('#tk-bulk').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if ($$('input[name="ticket_ids[]"]:checked').length) return;
      event.preventDefault();
      ErpUI.alert({ title: 'Nenhum chamado marcado', message: 'Marque ao menos um chamado na lista e tente de novo. Nada foi alterado.', tone: 'info' });
    });
  });
  /* Abrir chamado (ADR 0823): chavinha "Sou eu" esconde nome, e-mail e telefone; a pessoa escolhida na sugestão
     preenche o telefone e deixa no condomínio e na unidade só os dela (um só = já escolhido). Editar o nome volta tudo. */
  $$('[data-tk-open]').forEach(function (grid) {
    var me = $('[data-tk-me]', grid), name = $('#tk-rname', grid), email = $('#tk-remail', grid), phone = $('#tk-rphone', grid);
    var condo = $('[data-tk-condo]', grid), unit = $('[data-tk-unit]', grid), places = $('[data-tk-places]', grid);
    var person = null;
    var formatPhone = function (digits) {
      var d = String(digits || '').replace(/\D/g, '');
      if (d.length === 11) return '(' + d.slice(0, 2) + ') ' + d.slice(2, 7) + '-' + d.slice(7);
      if (d.length === 10) return '(' + d.slice(0, 2) + ') ' + d.slice(2, 6) + '-' + d.slice(6);
      return d;
    };
    var condoIds = function () {
      var ids = [];
      (person && person.places || []).forEach(function (p) { var id = String(p.condominium_id); if (ids.indexOf(id) < 0) ids.push(id); });
      return ids;
    };
    var applyUnits = function () {
      if (!unit) return;
      var c = condo ? condo.value : '';
      var mine = (person && person.places || []).filter(function (p) { return String(p.condominium_id) === c && p.unit_id; })
        .map(function (p) { return String(p.unit_id); });
      $$('option', unit).forEach(function (option) {
        if (option.value === '') return;
        var ok = (c === '' || option.getAttribute('data-condominium') === c) && (mine.length === 0 || mine.indexOf(option.value) >= 0);
        option.hidden = !ok;
        option.disabled = !ok;
        if (!ok && option.selected) unit.value = '';
      });
      $$('optgroup', unit).forEach(function (group) { group.hidden = $$('option', group).every(function (o) { return o.hidden; }); });
      if (mine.length === 1) unit.value = mine[0];
    };
    var applyCondos = function () {
      if (!condo) return;
      var ids = condoIds();
      $$('option', condo).forEach(function (option) {
        var ok = ids.length === 0 || option.value === '' || ids.indexOf(option.value) >= 0;
        option.hidden = !ok;
        option.disabled = !ok;
      });
      if (ids.length === 1) condo.value = ids[0];
      else if (ids.length > 1 && ids.indexOf(condo.value) < 0) condo.value = '';
      if (places) {
        places.hidden = ids.length < 2;
        places.textContent = ids.length > 1 ? person.name + ' está em ' + ids.length + ' condomínios. Escolha qual é o chamado.' : '';
      }
      applyUnits();
    };
    var forget = function () { if (person === null) return; person = null; applyCondos(); };
    var toggle = function () {
      var self = me && me.checked;
      $$('[data-tk-requester]', grid).forEach(function (field) { field.hidden = self; });
      if (self) forget();
    };
    grid.addEventListener('cx-suggest:choose', function (event) {
      var it = event.detail || {};
      if (event.target !== name && event.target !== email) return;
      person = { name: it.name || '', places: Array.isArray(it.places) ? it.places : [] };
      if (email && event.target === name && !it.email) email.value = '';
      if (phone && it.phone) phone.value = formatPhone(it.phone);
      applyCondos();
      if (condo && condo.value === '' && condoIds().length > 1) condo.focus();
    });
    if (name) name.addEventListener('input', function () { if (person && name.value !== person.name) forget(); });
    if (condo) condo.addEventListener('change', applyUnits);
    if (me) me.addEventListener('change', toggle);
    toggle();
    applyUnits();
  });
  $$('dialog.erp-modal[data-erp-modal-auto]').forEach(function (dialog) {
    if (typeof dialog.showModal === 'function' && !dialog.open) dialog.showModal();
  });

  /* Máscara de dinheiro R$ 0.000,00 (revisão de 15/11, ADR 0310) ------------------
   * Todo campo com data-erp-money: os dígitos entram pelos centavos (digitar 1 2 5 0 0 0 dá 1.250,00) e o
   * "R$" fica do lado de fora do valor, então o que vai ao servidor continua sendo 1.250,00, como antes.
   * data-erp-money="signed" aceita o sinal de menos (saldos de abertura). Vazio continua vazio. */
  var maskMoney = function (input) {
    var raw = String(input.value || '');
    var negative = input.getAttribute('data-erp-money') === 'signed' && /^\s*-/.test(raw);
    var digits = raw.replace(/\D/g, '').replace(/^0+(?=\d)/, '');
    if (digits === '') { input.value = negative ? '-' : ''; return; }
    while (digits.length < 3) digits = '0' + digits;
    var whole = digits.slice(0, -2).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    input.value = (negative ? '-' : '') + whole + ',' + digits.slice(-2);
  };
  var moneyReady = function (input) {
    if (input.getAttribute('data-erp-money-ready')) return;
    input.setAttribute('data-erp-money-ready', '1');
    // Valor que já veio preenchido (1250 ou 1.250,5) é lido como número, não pelos centavos.
    var start = String(input.value || '').replace(/R\$|\s/g, '');
    if (start !== '' && start !== '-') {
      var n = parseFloat((start.indexOf(',') >= 0 ? start.replace(/\./g, '').replace(',', '.') : start.replace(/\.(?=\d{3}(\D|$))/g, '')));
      if (!isNaN(n)) { input.value = (n < 0 ? '-' : '') + Math.abs(n).toFixed(2).replace('.', ''); maskMoney(input); }
    }
    if (!input.parentNode || input.parentNode.classList.contains('erp-money')) return;
    var wrap = document.createElement('span');
    wrap.className = 'erp-money' + (input.classList.contains('erp-input--sm') ? ' erp-money--sm' : '');
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
  };
  $$('input[data-erp-money]').forEach(moneyReady);
  document.addEventListener('input', function (event) {
    var input = event.target;
    if (input && input.matches && input.matches('input[data-erp-money]')) maskMoney(input);
  });

  /* "Sobre esta tela" (ADR 0309) ------------------------------------------
   * Sempre nasce fechada, em todas as telas (ADR 0625): quem tem dúvida abre pelo título. O X fecha e não volta mais naquela tela, neste navegador. */
  $$('[data-erp-intro]').forEach(function (box) {
    var key = 'erp.intro.' + box.getAttribute('data-erp-intro');
    if (storage.get(key) === 'dismissed') { box.hidden = true; return; }
    var close = $('[data-erp-intro-close]', box);
    if (close) {
      close.addEventListener('click', function () { storage.set(key, 'dismissed'); box.hidden = true; });
    }
  });
  /* Síndico e conselho (ADR 0686): mandato de 1 ou 2 anos com o fim calculado (início + anos − 1 dia), sugestões de
   * moradores do prédio e de síndicos profissionais ao digitar o nome, e o quadro "Escolher a pessoa". Os dados vêm de
   * GET /api/v1/board-members/candidates; o servidor confere o vínculo, o condomínio e o limite de 2 anos ao gravar. */
  (function () {
    var years = document.getElementById('f-term_years');
    var starts = document.getElementById('f-term_starts_on');
    var ends = document.getElementById('f-term_ends_on');
    if (years && starts && ends) {
      var calcEnd = function () {
        var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(starts.value || '');
        var n = parseInt(years.value, 10);
        if (!m || !(n > 0)) return;
        var y = parseInt(m[1], 10) + n, mo = parseInt(m[2], 10) - 1, d = parseInt(m[3], 10);
        var last = new Date(Date.UTC(y, mo + 1, 0)).getUTCDate();
        var end = new Date(Date.UTC(y, mo, Math.min(d, last)));
        end.setUTCDate(end.getUTCDate() - 1);
        ends.value = end.toISOString().slice(0, 10);
        ends.dispatchEvent(new Event('change', { bubbles: true }));
      };
      years.addEventListener('change', calcEnd);
      starts.addEventListener('change', calcEnd);
      starts.addEventListener('input', calcEnd);
    }

    var root = $('[data-erp-board-picker]');
    var form = root && $('form.erp-form[method="post"]');
    if (!root || !form) return;
    var condo = form.elements.condominium_id;
    var role = form.elements.role;
    var nameInput = document.getElementById('f-name');
    var call = apiClient(form);
    var search = $('[data-board-picker-search]', root);
    var list = $('[data-board-picker-list]', root);
    var status = $('[data-board-picker-status]', root);
    var newBox = $('[data-board-picker-new]', root);
    var tabs = $$('[data-board-picker-tab]', root);
    var panel = $('[role="tabpanel"]', root);
    var data = { residents: [], professionals: [], residents_allowed: true };
    var tab = 'residents';
    var loadedFor = null;
    var seq = 0;
    var COUNCIL = ['fiscal', 'consultivo', 'suplente'];
    var council = function () { return role && COUNCIL.indexOf(role.value) !== -1; };
    var norm = function (t) { return String(t || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
    var digits = function (t) { return String(t || '').replace(/\D+/g, ''); };
    var matches = function (p, q) {
      if (!q) return true;
      var hay = norm([p.name, p.unit_label, p.contact_name, p.relationship_label].join(' '));
      var qd = digits(q);
      return hay.indexOf(norm(q)) !== -1 || (qd.length >= 3 && digits(p.document).indexOf(qd) !== -1);
    };
    var who = function (p, kind) {
      return kind === 'residents' ? [p.unit_label ? 'Unidade ' + p.unit_label : '', p.relationship_label].filter(Boolean).join(' · ')
        : [p.contact_name, p.document_formatted].filter(Boolean).join(' · ');
    };
    var linked = function () {
      var r = form.elements.resident_id, pm = form.elements.professional_manager_id;
      return { residents: r ? r.value : '', professionals: pm ? pm.value : '' };
    };
    var setField = function (name, value) {
      var el = form.elements[name];
      if (!el || el.disabled) return;
      el.value = value == null ? '' : String(value);
      el.dispatchEvent(new Event('input', { bubbles: true }));
      el.dispatchEvent(new Event('change', { bubbles: true }));
    };
    var showLinked = function (name, label) {
      var box = $('[data-erp-ref-linked="f-' + name + '"]', form);
      if (!box) return;
      $('[data-erp-ref-linked-name]', box).textContent = label || 'Nenhum';
      var unlink = $('[data-erp-ref-unlink]', box);
      if (unlink) unlink.hidden = !label;
    };
    var choose = function (p, kind) {
      setField('name', p.name);
      if (p.document_formatted) setField('document', p.document_formatted);
      if (p.email) setField('email', p.email);
      if (p.phone) setField('phone', p.phone);
      if (kind === 'residents') {
        setField('resident_id', p.id); setField('professional_manager_id', '');
        showLinked('resident_id', p.name + (p.unit_label ? ' (unidade ' + p.unit_label + ')' : ''));
        showLinked('professional_manager_id', '');
        if (p.unit_id) { setField('unit_id', p.unit_id); setField('unit_label', ''); } else { setField('unit_id', ''); setField('unit_label', p.unit_label || ''); }
      } else {
        setField('professional_manager_id', p.id); setField('resident_id', '');
        showLinked('professional_manager_id', p.name); showLinked('resident_id', '');
        setField('unit_id', ''); setField('unit_label', '');
      }
      render();
      status.textContent = 'Formulário preenchido com ' + p.name + '. Confira e salve.';
    };
    var render = function () {
      var professionalsOn = !council();
      if (!professionalsOn && tab === 'professionals') tab = 'residents';
      tabs.forEach(function (t) {
        var k = t.getAttribute('data-board-picker-tab');
        t.hidden = k === 'professionals' && !professionalsOn;
        t.setAttribute('aria-selected', k === tab ? 'true' : 'false');
        if (k === tab) panel.setAttribute('aria-labelledby', t.id);
      });
      newBox.hidden = tab !== 'professionals';
      if (!condo || !condo.value) { list.innerHTML = ''; status.textContent = 'Escolha o condomínio no formulário para ver os moradores.'; return; }
      if (loadedFor !== condo.value) return;
      var people = (data[tab] || []).filter(function (p) { return matches(p, search.value.trim()); });
      var current = linked()[tab];
      list.innerHTML = people.slice(0, 200).map(function (p, i) {
        var on = current !== '' && String(p.id) === current;
        return '<li><button type="button" class="erp-board-picker__option' + (on ? ' is-selected' : '') + '" data-board-pick="' + esc(tab) + ':' + esc(p.id) + '"' + (on ? ' aria-current="true"' : '') + '><strong>' + esc(p.name) + '</strong>' +
          (who(p, tab) ? '<small>' + esc(who(p, tab)) + '</small>' : '') + (on ? '<span class="erp-badge erp-badge--success">Escolhido</span>' : '') + '</button></li>';
      }).join('');
      var total = (data[tab] || []).length;
      if (tab === 'residents' && !data.residents_allowed) status.textContent = 'Sem acesso aos moradores deste condomínio.';
      else if (total === 0) status.textContent = tab === 'residents' ? 'Nenhum morador ativo cadastrado neste condomínio.' : 'Nenhum síndico profissional cadastrado ainda.';
      else if (people.length === 0) status.textContent = 'Ninguém encontrado com essa busca.';
      else status.textContent = people.length + (people.length === 1 ? ' pessoa' : ' pessoas') + (people.length > 200 ? ' (mostrando 200; refine a busca)' : '');
    };
    var load = function (force) {
      if (!condo || !condo.value) { render(); return; }
      if (!force && loadedFor === condo.value) { render(); return; }
      var mine = ++seq;
      status.textContent = 'Carregando…';
      list.innerHTML = '';
      call('GET', root.getAttribute('data-api') + '?condominium_id=' + encodeURIComponent(condo.value)).then(function (json) {
        if (mine !== seq) return;
        data = json.data || data;
        loadedFor = condo.value;
        render();
      }).catch(function (error) { if (mine === seq) status.textContent = error.message; });
    };
    var pick = function (code) {
      var parts = String(code).split(':');
      var p = (data[parts[0]] || []).filter(function (x) { return String(x.id) === parts[1]; })[0];
      if (p) choose(p, parts[0]);
    };
    tabs.forEach(function (t) {
      t.addEventListener('click', function () { tab = t.getAttribute('data-board-picker-tab'); render(); });
    });
    search.addEventListener('input', render);
    list.addEventListener('click', function (event) {
      var b = event.target.closest('[data-board-pick]');
      if (b) pick(b.getAttribute('data-board-pick'));
    });
    $('[data-board-picker-reload]', root).addEventListener('click', function () { load(true); });
    if (condo) condo.addEventListener('change', function () {
      // Trocou o prédio: o morador escolhido era do outro.
      if (form.elements.resident_id && form.elements.resident_id.value) { setField('resident_id', ''); showLinked('resident_id', ''); }
      load(false);
    });
    if (role) role.addEventListener('change', function () {
      if (council() && form.elements.professional_manager_id && form.elements.professional_manager_id.value) { setField('professional_manager_id', ''); showLinked('professional_manager_id', ''); }
      if (council()) tab = 'residents';
      render();
    });
    $$('[data-erp-ref-unlink]', form).forEach(function (button) {
      button.addEventListener('click', function () {
        var name = button.getAttribute('data-erp-ref-unlink').replace(/^f-/, '');
        setField(name, ''); showLinked(name, ''); render();
      });
    });

    // Sugestões ao digitar o nome: moradores do prédio e, para síndico e subsíndico, os síndicos profissionais. Mesmo
    // componente de todo o sistema (connect-suggest.js, ADR 0687), com a lista do prédio já carregada.
    if (nameInput && !nameInput.disabled && window.ConnectSuggest) {
      nameInput.addEventListener('focus', function () { load(false); });
      window.ConnectSuggest.enhance(nameInput, {
        min: 2,
        local: function (q) {
          if (loadedFor !== (condo && condo.value)) return [];
          // No campo do nome, só pelo nome (ou CPF/CNPJ): "Ca" não traz todo mundo da "Casa 5".
          var qd = digits(q);
          var byName = function (p) { return norm(p.name).indexOf(norm(q)) !== -1 || (qd.length >= 3 && digits(p.document).indexOf(qd) !== -1); };
          var out = [];
          (data.residents || []).forEach(function (p) { if (byName(p)) out.push({ name: p.name, context: ['Morador', who(p, 'residents')].filter(Boolean).join(' · '), kind: 'residents', person: p }); });
          if (!council()) (data.professionals || []).forEach(function (p) { if (byName(p)) out.push({ name: p.name, context: who(p, 'professionals'), tag: 'Síndico profissional', kind: 'professionals', person: p }); });
          return out;
        },
        choose: function (item) { choose(item.person, item.kind); }
      });
    }
    load(false);
  })();
  // Menu que flutua por cima de tudo (ADR 0698): um <details data-erp-float> com a lista [data-erp-float-menu] abre em
  // position: fixed junto do botão, fora do corte de tabelas com rolagem (sem criar barra de rolagem). Um aberto por vez;
  // fecha com clique fora, Esc ou ao mudar o tamanho da janela. Sem JavaScript, a lista continua abrindo no lugar.
  (function () {
    var opened = function () { return Array.prototype.slice.call(document.querySelectorAll('details[data-erp-float][open]')); };
    function place(d) {
      var list = d.querySelector('[data-erp-float-menu]');
      var summary = d.querySelector('summary');
      if (!list || !summary) return;
      var r = summary.getBoundingClientRect();
      list.style.position = 'fixed';
      list.style.transform = 'none';
      var w = list.offsetWidth, h = list.offsetHeight;
      var left = Math.min(Math.max(8, r.left + r.width / 2 - w / 2), window.innerWidth - w - 8);
      var top = r.bottom + 4;
      if (top + h > window.innerHeight - 8) top = Math.max(8, r.top - h - 4);
      list.style.left = left + 'px';
      list.style.top = top + 'px';
    }
    document.addEventListener('toggle', function (e) {
      var d = e.target;
      if (!d || !d.matches || !d.matches('details[data-erp-float]') || !d.open) return;
      opened().forEach(function (o) { if (o !== d) o.open = false; });
      place(d);
    }, true);
    window.addEventListener('scroll', function () { opened().forEach(place); }, true);
    window.addEventListener('resize', function () { opened().forEach(function (o) { o.open = false; }); });
    document.addEventListener('click', function (e) {
      opened().forEach(function (o) { if (!o.contains(e.target)) o.open = false; });
    });
    document.addEventListener('keydown', function (e) {
      if (e.key !== 'Escape') return;
      opened().forEach(function (o) { o.open = false; var s = o.querySelector('summary'); if (s) s.focus(); });
    });
  })();
})();
