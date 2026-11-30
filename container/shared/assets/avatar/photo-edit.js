/*
 * Câmera no avatar (ADR 0730): troca ou remove a foto do perfil pelo menu da câmera pequena do avatar do topo.
 * Marcação gerada por Source\Support\PhotoEditor. Sem dependências: ERP, Studio, Help Desk e app web do morador.
 * Trocar: abre o Finder/Explorer e envia na hora. Remover: pergunta na modal do sistema (ErpUI no ERP,
 * ConnectDialog no resto) e envia. Com data-photo-api, envia pela API REST (multipart, CSRF no cabeçalho).
 */
(function () {
  'use strict';
  if (window.ConnectPhotoEdit) return;

  var TYPES = ['image/jpeg', 'image/png', 'image/webp'];

  var notice = function (message, tone) {
    if (window.ErpUI && window.ErpUI.toast) { window.ErpUI.toast(message, tone === 'error' ? 'danger' : tone); return; }
    if (window.ConnectNotice && window.ConnectNotice.show) { window.ConnectNotice.show(message, tone); return; }
    var box = document.createElement('div');
    box.className = 'cx-photo-edit__notice';
    box.setAttribute('role', 'alert');
    box.textContent = message;
    document.body.appendChild(box);
    window.setTimeout(function () { box.remove(); }, 5000);
  };

  var confirmRemove = function (whose) {
    var options = { title: 'Remover ' + whose + '?', message: 'No lugar dela voltam as iniciais do nome.', undo: true,
      undoText: 'Dá para colocar outra foto quando quiser, pela mesma câmera.', confirmLabel: 'Remover a foto', tone: 'danger' };
    if (window.ErpUI && window.ErpUI.confirm) return window.ErpUI.confirm(options);
    if (window.ConnectDialog && window.ConnectDialog.confirm) return window.ConnectDialog.confirm(options);
    return Promise.resolve(true);
  };

  var csrf = function (root) {
    var field = root.querySelector('input[name="csrf"]') || document.querySelector('input[name="csrf"]');
    return field ? field.value : '';
  };

  var viaApi = function (root, url, body) {
    var options = { method: 'POST', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf(root) } };
    if (body instanceof FormData) { options.body = body; } else { options.headers['Content-Type'] = 'application/json'; options.body = JSON.stringify(body || {}); }
    return fetch(url, options).then(function (response) {
      return response.json().catch(function () { return {}; }).then(function (json) {
        if (!response.ok) throw new Error((json.error && json.error.message) || 'Não foi possível salvar a foto. Tente de novo.');
        return json;
      });
    }, function () { throw new Error('Não foi possível falar com o servidor. Tente de novo.'); });
  };

  var send = function (root, form) {
    root.classList.add('is-busy');
    if (form.requestSubmit) form.requestSubmit(); else form.submit();
  };

  var setup = function (root) {
    if (root._cxPhoto) return;
    root._cxPhoto = true;
    var cam = root.querySelector('.cx-photo-edit__cam');
    var menu = root.querySelector('.cx-photo-edit__menu');
    var input = root.querySelector('[data-photo-input]');
    var form = root.querySelector('[data-photo-form]');
    var removeForm = root.querySelector('[data-photo-remove-form]');
    var api = root.getAttribute('data-photo-api');
    var whose = root.getAttribute('data-photo-whose') || 'a foto';
    if (!cam || !menu || !input || !form) return;

    var items = function () { return Array.prototype.slice.call(menu.querySelectorAll('button')); };
    var close = function (focusCam) {
      menu.hidden = true;
      cam.setAttribute('aria-expanded', 'false');
      if (focusCam) cam.focus();
    };
    var open = function () {
      menu.hidden = false;
      cam.setAttribute('aria-expanded', 'true');
      var first = items()[0];
      if (first) first.focus();
    };
    cam.addEventListener('click', function (event) {
      event.preventDefault();
      if (menu.hidden) open(); else close(false);
    });
    menu.addEventListener('keydown', function (event) {
      var list = items();
      var at = list.indexOf(document.activeElement);
      if (event.key === 'Escape') { event.preventDefault(); close(true); }
      else if (event.key === 'ArrowDown') { event.preventDefault(); (list[at + 1] || list[0]).focus(); }
      else if (event.key === 'ArrowUp') { event.preventDefault(); (list[at - 1] || list[list.length - 1]).focus(); }
    });
    document.addEventListener('click', function (event) { if (!menu.hidden && !root.contains(event.target)) close(false); });

    var pick = menu.querySelector('[data-photo-pick]');
    if (pick) pick.addEventListener('click', function () { close(false); input.click(); });

    input.addEventListener('change', function () {
      var file = input.files && input.files[0];
      if (!file) return;
      if (TYPES.indexOf(file.type) < 0) { notice('Envie uma foto em JPG, PNG ou WebP.', 'warning'); input.value = ''; return; }
      var maxMb = parseInt(root.getAttribute('data-photo-max-mb') || '3', 10) || 3;
      if (file.size > maxMb * 1024 * 1024) { notice('A foto deve ter no máximo ' + maxMb + ' MB.', 'warning'); input.value = ''; return; }
      // Prévia na hora no próprio avatar, enquanto envia.
      var avatar = root.querySelector('.cx-avatar');
      if (avatar && window.URL && URL.createObjectURL) {
        avatar.classList.add('cx-avatar--photo');
        avatar.innerHTML = '';
        var img = document.createElement('img');
        img.alt = '';
        img.src = URL.createObjectURL(file);
        avatar.appendChild(img);
      }
      if (!api) { send(root, form); return; }
      var body = new FormData();
      body.append('photo', file);
      root.classList.add('is-busy');
      viaApi(root, api, body).then(function () { notice('Foto salva.', 'success'); window.location.reload(); })
        .catch(function (error) { root.classList.remove('is-busy'); notice(error.message, 'error'); });
    });

    var remove = menu.querySelector('[data-photo-remove]');
    if (remove) remove.addEventListener('click', function () {
      close(false);
      confirmRemove(whose).then(function (yes) {
        if (!yes) return;
        if (!api) { if (removeForm) send(root, removeForm); return; }
        root.classList.add('is-busy');
        viaApi(root, root.getAttribute('data-photo-remove-api'), {}).then(function () { notice('Foto removida.', 'success'); window.location.reload(); })
          .catch(function (error) { root.classList.remove('is-busy'); notice(error.message, 'error'); });
      });
    });
  };

  var init = function (scope) { Array.prototype.forEach.call((scope || document).querySelectorAll('[data-photo-edit]'), setup); };
  window.ConnectPhotoEdit = { init: init };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { init(); }); else init();
})();
