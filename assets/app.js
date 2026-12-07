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
  $$('.alert').forEach(function (a) {
    var b = document.createElement('button'); b.type = 'button'; b.className = 'alert-x'; b.innerHTML = '&times;'; b.setAttribute('aria-label', 'Fechar');
    var close = function () { a.classList.add('saindo'); setTimeout(function () { a.parentNode && a.parentNode.removeChild(a); }, 250); };
    b.onclick = close; a.appendChild(b);
    if (a.classList.contains('sucesso') && a.closest('.main') && a.textContent.length < 160) setTimeout(close, 7000);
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

// ===== v1.4: interações gerais =====
(function () {
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var reduz = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  document.documentElement.classList.add('js');

  // Notificações flutuantes (toasts) para avisos de sucesso
  var box = document.getElementById('toasts');
  if (box) $$('.alert.as-toast').forEach(function (a, i) {
    a.parentNode.removeChild(a); a.classList.add('toast'); box.appendChild(a);
    var bar = document.createElement('span'); bar.className = 'toast-bar'; a.appendChild(bar);
    setTimeout(function () { a.classList.add('in'); }, 60 + i * 120);
    var t = setTimeout(fechar, 5200 + i * 400);
    function fechar() { a.classList.remove('in'); a.classList.add('saindo'); setTimeout(function () { a.parentNode && a.parentNode.removeChild(a); }, 300); }
    a.addEventListener('mouseenter', function () { clearTimeout(t); a.classList.add('pausa'); });
    a.addEventListener('mouseleave', function () { a.classList.remove('pausa'); t = setTimeout(fechar, 2000); });
  });

  // "Como usar esta página"
  $$('.help-toggle').forEach(function (b) {
    var id = b.getAttribute('data-help'), p = document.getElementById(id); if (!p) return;
    var abrir = function (on, anim) { p.hidden = !on; b.setAttribute('aria-expanded', on); b.classList.toggle('on', on); if (on && anim) { p.classList.remove('abrindo'); void p.offsetWidth; p.classList.add('abrindo'); } };
    var visto = null; try { visto = localStorage.getItem(id); } catch (e) {}
    abrir(visto === null ? false : visto === '1', false);
    b.addEventListener('click', function () { var on = p.hidden; abrir(on, true); try { localStorage.setItem(id, on ? '1' : '0'); } catch (e) {} });
  });

  // Números que sobem animados
  if (!reduz) $$('.stat .n, [data-countup]').forEach(function (el) {
    var node = el.firstChild; if (!node || node.nodeType !== 3) return;
    var txt = node.nodeValue.trim(); if (!/^[\d.]+%?$/.test(txt)) return;
    var pct = txt.slice(-1) === '%', alvo = parseInt(txt.replace(/\D/g, ''), 10); if (!alvo || alvo < 2) return;
    var t0 = null, dur = Math.min(1200, 500 + alvo * 4);
    function f(ts) { if (!t0) t0 = ts; var k = Math.min(1, (ts - t0) / dur), v = Math.round(alvo * (1 - Math.pow(1 - k, 3)));
      node.nodeValue = v.toLocaleString('pt-BR') + (pct ? '%' : ''); if (k < 1) requestAnimationFrame(f); }
    requestAnimationFrame(f);
  });

  // Elementos aparecem suavemente ao rolar
  if (!reduz && 'IntersectionObserver' in window) {
    var alvos = $$('.main .card, .main .stat, .main .tpl-card, .main .ucard, .main .faq, .main .guide-step');
    var io = new IntersectionObserver(function (ents) {
      ents.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('visto'); io.unobserve(en.target); } });
    }, { rootMargin: '0px 0px -30px 0px' });
    alvos.forEach(function (el, i) { el.classList.add('revela'); el.style.setProperty('--rd', Math.min(i, 8) * 45 + 'ms'); io.observe(el); });
  }

  // Barra de carregamento ao trocar de página
  var lb = document.getElementById('loadbar');
  function carregando() { if (lb) { lb.classList.remove('fim'); lb.classList.add('ativo'); } }
  document.addEventListener('click', function (ev) {
    var a = ev.target.closest('a[href]'); if (!a || ev.defaultPrevented || ev.ctrlKey || ev.metaKey || ev.shiftKey || a.target === '_blank') return;
    var h = a.getAttribute('href'); if (!h || h.charAt(0) === '#' || /^(https?:)?\/\//.test(h) && a.host !== location.host || /exportar|logout/.test(h)) return;
    carregando();
  });
  document.addEventListener('submit', function (ev) { if (!ev.defaultPrevented && !ev.target.hasAttribute('data-ajax')) carregando(); });
  window.addEventListener('pageshow', function () { if (lb) { lb.classList.remove('ativo'); lb.classList.add('fim'); } });

  // Menu "Criar"
  var q = document.getElementById('quick'), qb = document.getElementById('quickBtn');
  if (q && qb) {
    qb.addEventListener('click', function (ev) { ev.stopPropagation(); var on = !q.classList.contains('open'); q.classList.toggle('open', on); qb.setAttribute('aria-expanded', on); });
    document.addEventListener('click', function (ev) { if (!q.contains(ev.target)) { q.classList.remove('open'); qb.setAttribute('aria-expanded', 'false'); } });
    document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') q.classList.remove('open'); });
  }

  // Efeito de toque nos botões
  if (!reduz) document.addEventListener('pointerdown', function (ev) {
    var b = ev.target.closest('.btn'); if (!b || b.disabled) return;
    var r = b.getBoundingClientRect(), s = document.createElement('span'), d = Math.max(r.width, r.height);
    s.className = 'ripple'; s.style.width = s.style.height = d + 'px';
    s.style.left = (ev.clientX - r.left - d / 2) + 'px'; s.style.top = (ev.clientY - r.top - d / 2) + 'px';
    b.appendChild(s); setTimeout(function () { s.parentNode && s.parentNode.removeChild(s); }, 600);
  });

  // Acordeões (Ajuda e afins): só um aberto por grupo
  $$('[data-accordion] details').forEach(function (d) {
    d.addEventListener('toggle', function () { if (d.open) $$('details', d.closest('[data-accordion]')).forEach(function (o) { if (o !== d) o.open = false; }); });
  });
})();
