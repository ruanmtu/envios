// Estrutura do ES Concursos: menu lateral (gaveta no celular) e menus suspensos.
document.addEventListener('click', function (ev) {
  // fecha os menus suspensos ao clicar fora
  document.querySelectorAll('details.menu-drop[open]').forEach(function (d) {
    if (!d.contains(ev.target)) { d.removeAttribute('open'); }
  });
});
// só um menu suspenso aberto por vez
document.addEventListener('toggle', function (ev) {
  var d = ev.target;
  if (d.matches && d.matches('details.menu-drop') && d.open) {
    document.querySelectorAll('details.menu-drop[open]').forEach(function (o) { if (o !== d) { o.removeAttribute('open'); } });
  }
}, true);
document.addEventListener('keydown', function (ev) {
  if (ev.key === 'Escape') {
    document.querySelectorAll('details.menu-drop[open]').forEach(function (d) { d.removeAttribute('open'); });
  }
});
// menu lateral (gaveta no celular)
(function () {
  var lat = document.getElementById('menu-lateral');
  if (!lat) return;
  var fundo = document.querySelector('[data-fechar-lateral]');
  var botao = document.querySelector('[data-abrir-lateral]');
  function abrir(sim) {
    lat.classList.toggle('aberta', sim);
    if (fundo) fundo.hidden = !sim;
    if (botao) botao.setAttribute('aria-expanded', sim ? 'true' : 'false');
    if (sim) { var a = lat.querySelector('.lateral-item.ativo') || lat.querySelector('.lateral-item'); if (a) a.focus(); }
  }
  if (botao) botao.addEventListener('click', function () { abrir(!lat.classList.contains('aberta')); });
  if (fundo) fundo.addEventListener('click', function () { abrir(false); if (botao) botao.focus(); });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && lat.classList.contains('aberta')) { abrir(false); if (botao) botao.focus(); }
  });
  lat.addEventListener('click', function (ev) { if (ev.target.closest('a[href*="#"]')) abrir(false); });
})();
