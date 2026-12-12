/* ES Concursos — busca no menu lateral e nomes das colunas nas tabelas (celular). */
(function () {
  // ---------- nome da coluna em cada célula (usado quando a tabela vira cartões no celular)
  document.querySelectorAll('.app-prof table.tabela').forEach(function (t) {
    var nomes = Array.prototype.map.call(t.querySelectorAll('thead th'), function (th) {
      return (th.querySelector('.sr') ? '' : th.textContent).trim();
    });
    if (!nomes.length) return;
    t.querySelectorAll('tbody tr').forEach(function (tr) {
      Array.prototype.forEach.call(tr.children, function (td, i) {
        if (i > 0 && !td.hasAttribute('data-rot') && nomes[i]) td.setAttribute('data-rot', nomes[i]);
      });
    });
  });

  // ---------- busca no menu lateral
  var campo = document.querySelector('[data-busca-menu]');
  if (!campo) return;
  var lat = document.getElementById('menu-lateral');
  var vazio = lat.querySelector('[data-busca-vazio]');
  function normal(s) { return s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim(); }
  function filtrar() {
    var q = normal(campo.value);
    var algum = false;
    lat.querySelectorAll('.lateral-nav ul').forEach(function (ul) {
      var visiveis = 0;
      ul.querySelectorAll('li').forEach(function (li) {
        var ok = !q || normal(li.textContent).indexOf(q) !== -1;
        li.hidden = !ok;
        if (ok) visiveis++;
      });
      ul.hidden = visiveis === 0;
      var grupo = ul.previousElementSibling;
      if (grupo && grupo.classList.contains('lateral-grupo')) grupo.hidden = visiveis === 0 || !!q;
      if (visiveis) algum = true;
    });
    if (vazio) vazio.hidden = algum;
    lat.classList.toggle('buscando', !!q);
  }
  campo.addEventListener('input', filtrar);
  campo.addEventListener('keydown', function (ev) {
    if (ev.key === 'Enter') {
      var primeiro = lat.querySelector('.lateral-nav li:not([hidden]) .lateral-item');
      if (primeiro) { ev.preventDefault(); window.location.href = primeiro.href; }
    } else if (ev.key === 'Escape') {
      campo.value = ''; filtrar(); campo.blur();
    }
  });
  // atalho: Ctrl+K (ou /) abre a busca do menu
  document.addEventListener('keydown', function (ev) {
    var alvo = ev.target;
    var digitando = alvo && (alvo.tagName === 'INPUT' || alvo.tagName === 'TEXTAREA' || alvo.isContentEditable);
    if ((ev.key === 'k' && (ev.ctrlKey || ev.metaKey)) || (ev.key === '/' && !digitando)) {
      ev.preventDefault(); campo.focus();
    }
  });
})();
