(function () {
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  // Confirmações
  $$('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (ev) { if (!confirm(f.getAttribute('data-confirm'))) { ev.preventDefault(); ev.stopImmediatePropagation(); } });
  });
  // Botão em estado "carregando" e proteção contra clique duplo
  $$('form').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      if (ev.defaultPrevented || (f.getAttribute('method') || '').toLowerCase() !== 'post' || f.hasAttribute('data-ajax')) return;
      var b = ev.submitter || f.querySelector('button[type=submit],button:not([type])');
      if (b && !b.hasAttribute('data-no-loading')) { setTimeout(function () { b.disabled = true; b.classList.add('loading'); }, 0); }
    });
  });
  // Alertas: botão fechar e sumiço automático das mensagens curtas de sucesso
  $$('.alert, .alerta-flash').forEach(function (a) {
    var b = document.createElement('button'); b.type = 'button'; b.className = 'alert-x'; b.innerHTML = '&times;'; b.setAttribute('aria-label', 'Fechar');
    var close = function () { a.classList.add('saindo'); setTimeout(function () { a.parentNode && a.parentNode.removeChild(a); }, 250); };
    b.onclick = close; a.appendChild(b);
    if ((a.classList.contains('sucesso') || a.classList.contains('alerta-ok')) && a.closest('.app-main') && a.textContent.length < 160) setTimeout(close, 7000);
  });
  // Tema claro/escuro
  var tb = document.getElementById('themeBtn');
  if (tb) tb.addEventListener('click', function () {
    var t = document.documentElement.getAttribute('data-tema') === 'escuro' ? 'claro' : 'escuro';
    document.documentElement.setAttribute('data-tema', t);
    try { localStorage.setItem('tema', t); } catch (e) {}
  });
  // Copiar para a área de transferência
  $$('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var txt = b.getAttribute('data-copy');
      var done = function () { var o = b.innerHTML; b.classList.add('copiado'); b.textContent = 'Copiado!'; setTimeout(function () { b.innerHTML = o; b.classList.remove('copiado'); }, 1400); };
      if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(txt).then(done); }
      else { var t = document.createElement('textarea'); t.value = txt; document.body.appendChild(t); t.select(); document.execCommand('copy'); document.body.removeChild(t); done(); }
    });
  });
  // Selecionar todos (checkbox) + barra de ações em massa
  $$('[data-check-all]').forEach(function (all) {
    var name = all.getAttribute('data-check-all');
    var bar = document.querySelector('[data-bulk-bar="' + name + '"]');
    var boxes = function () { return $$('input[type=checkbox][name="' + name + '[]"]'); };
    var sync = function () {
      var list = boxes(), n = list.filter(function (b) { return b.checked; }).length;
      all.checked = n > 0 && n === list.length; all.indeterminate = n > 0 && n < list.length;
      if (bar) { bar.classList.toggle('show', n > 0); $$('[data-count]', bar).forEach(function (c) { c.textContent = n; }); }
      list.forEach(function (b) { var tr = b.closest('tr'); if (tr) tr.classList.toggle('selected', b.checked); });
    };
    all.addEventListener('change', function () { boxes().forEach(function (b) { b.checked = all.checked; }); sync(); });
    boxes().forEach(function (b) { b.addEventListener('change', sync); });
    sync();
  });
  // Linhas de tabela clicáveis
  $$('tr[data-href]').forEach(function (tr) {
    tr.addEventListener('click', function (ev) { if (ev.target.closest('a,button,input,label,select')) return; location.href = tr.getAttribute('data-href'); });
  });
  // Atalho "/" para focar a busca
  document.addEventListener('keydown', function (ev) {
    if (ev.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) {
      var s = document.querySelector('input[type=search]'); if (s) { ev.preventDefault(); s.focus(); }
    }
    if (ev.key === 'Escape') { var sb = document.getElementById('sidebar'); if (sb) sb.classList.remove('open'); }
  });
})();
