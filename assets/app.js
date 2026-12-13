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

// ===== Contador do limite de 24h corridas =====
(function () {
  var nodes = document.querySelectorAll('[data-lim]'); if (!nodes.length) return;
  var reduz = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  var nf = function (n) { return Number(n).toLocaleString('pt-BR'); };
  var dois = function (n) { return (n < 10 ? '0' : '') + n; };
  function relogio(s) {
    s = Math.max(0, Math.ceil(s)); var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), x = s % 60;
    return '<span class="cd"><b>' + dois(h) + '</b><i>h</i><b>' + dois(m) + '</b><i>min</i><b>' + dois(x) + '</b><i>s</i></span>';
  }
  function toast(el, msg) {
    var a = document.createElement('div'); a.className = 'lim-pop'; a.innerHTML = msg; el.appendChild(a);
    setTimeout(function () { a.classList.add('in'); }, 30);
    setTimeout(function () { a.classList.remove('in'); setTimeout(function () { a.parentNode && a.parentNode.removeChild(a); }, 400); }, 6000);
  }
  function lotes(min) {
    var out = [];
    min.forEach(function (m) {
      var u = out[out.length - 1];
      if (u && m[0] - u.fim <= 1800) { u.fim = m[0]; u.qtd += m[1]; u.hFim = m[2]; u.dFim = m[3]; }
      else out.push({ ini: m[0], fim: m[0], qtd: m[1], hIni: m[2], hFim: m[2], dia: m[3], dFim: m[3] });
    });
    return out;
  }
  Array.prototype.forEach.call(nodes, function (el) {
    var d; try { d = JSON.parse(el.getAttribute('data-lim')); } catch (e) { return; }
    var t0 = Date.now(), disp = d.disp, mostrado = reduz ? disp : 0, min = d.min.slice();
    var q = function (k) { return el.querySelector('[data-l="' + k + '"]'); };
    var ring = el.querySelector('.lr-fg'), nDisp = q('disp'), nNext = q('next'), nLine = q('line'), nList = q('list');
    var ls = [];
    function pintarRing() { var p = Math.min(100, disp / d.limite * 100); ring.setAttribute('stroke-dasharray', p.toFixed(2) + ' 100'); el.classList.toggle('lim-zero', disp <= 0); el.classList.toggle('lim-cheio', disp >= d.limite); }
    function animarNumero() {
      var de = mostrado, ate = disp, ini = null; if (de === ate) { nDisp.textContent = nf(ate); return; }
      function f(ts) { if (!ini) ini = ts; var k = Math.min(1, (ts - ini) / 900), v = Math.round(de + (ate - de) * (1 - Math.pow(1 - k, 3)));
        nDisp.textContent = nf(v); if (k < 1) requestAnimationFrame(f); else mostrado = ate; }
      requestAnimationFrame(f); el.classList.remove('lim-pulso'); void el.offsetWidth; el.classList.add('lim-pulso');
    }
    function montar() {
      ls = lotes(min);
      var maxQ = ls.reduce(function (a, l) { return Math.max(a, l.qtd); }, 1);
      Array.prototype.slice.call(nLine.querySelectorAll('.ll-b')).forEach(function (b) { nLine.removeChild(b); });
      ls.forEach(function (l) {
        var b = document.createElement('span'); b.className = 'll-b';
        b.style.left = Math.min(99.4, l.ini / 864) + '%'; b.style.width = Math.max(0.6, (l.fim - l.ini + 60) / 864) + '%';
        b.style.height = (30 + 70 * l.qtd / maxQ) + '%';
        b.setAttribute('title', '+' + nf(l.qtd) + ' vagas ' + l.dia + ' às ' + l.hIni); nLine.appendChild(b);
      });
      nList.innerHTML = ls.slice(0, 5).map(function (l, i) {
        var faixa = l.hIni === l.hFim ? l.hIni : l.hIni + '–' + l.hFim;
        return '<li class="' + (i === 0 ? 'prox' : '') + '"><span class="lh">' + l.dia + ' <strong>' + faixa + '</strong></span>' +
          '<span class="lb"><i style="width:' + Math.max(4, l.qtd / d.limite * 100) + '%"></i></span><span class="lq">+' + nf(l.qtd) + '</span></li>';
      }).join('') + (ls.length > 5 ? '<li class="mais">e mais ' + (ls.length - 5) + ' liberações nas próximas horas</li>' : '');
      nList.hidden = !ls.length;
      nLine.hidden = !ls.length;
    }
    function tick() {
      var dec = (Date.now() - t0) / 1000, ganhou = 0;
      while (min.length && min[0][0] <= dec) { ganhou += min[0][1]; min.shift(); }
      if (ganhou) { disp = Math.min(d.limite, disp + ganhou); montar(); pintarRing(); animarNumero(); toast(el, '<strong>+' + nf(ganhou) + ' vaga(s) liberada(s)!</strong> Agora você tem ' + nf(disp) + ' disponíveis.'); }
      var l = ls[0];
      if (!l) {
        nNext.innerHTML = '<div class="ln-ok"><span class="ln-ico">✓</span><div><strong>Limite completo disponível</strong><p>Você pode alcançar até <b>' + nf(d.limite) + '</b> pessoas agora.</p></div></div>';
        return;
      }
      var falta = l.ini - dec, ultimo = ls[ls.length - 1];
      var faixa = l.hIni === l.hFim ? 'às <b>' + l.hIni + '</b>' : 'entre <b>' + l.hIni + '</b> e <b>' + l.hFim + '</b>';
      nNext.innerHTML = '<span class="ln-t">' + (disp <= 0 ? 'Limite atingido · próxima liberação em' : 'Próxima liberação em') + '</span>' + relogio(falta) +
        '<p class="ln-s"><span class="ln-mais">+' + nf(l.qtd) + ' vagas</span> ' + l.dia + ' ' + faixa + '</p>' +
        (ls.length > 1 || ultimo !== l ? '<p class="ln-f">Tudo liberado ' + ultimo.dFim + ' às ' + ultimo.hFim + '</p>' : '');
      // marcador do "agora" anda na linha do tempo
      nLine.style.setProperty('--pos', Math.min(100, dec / 864) + '%');
    }
    montar(); pintarRing(); animarNumero(); tick();
    setInterval(tick, 1000);
  });
})();
