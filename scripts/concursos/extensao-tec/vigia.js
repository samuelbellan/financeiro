// Roda o vigia sozinho quando a página de dados do TEC abre com #vigia-tec (o .bat e o botão do app abrem assim).
// O script vem do receptor local (python receptor_tec.py --raiz ...), que o .bat liga antes de abrir o Chrome.
(async () => {
  if (location.hash !== '#vigia-tec') return;
  const RECEPTOR = 'http://127.0.0.1:8765';
  document.title = 'TEC: vigia';
  document.body.textContent = 'Esperando o receptor do TEC…';
  for (let t = 0; t < 30; t++) {
    try {
      const r = await fetch(RECEPTOR + '/vigiar.js', { cache: 'no-store' });
      if (r.ok) {
        document.body.textContent = '';
        (0, eval)(await r.text());
        return;
      }
    } catch (e) { /* receptor ainda subindo */ }
    await new Promise(r => setTimeout(r, 1000));
  }
  document.body.textContent = 'O receptor do TEC não respondeu em ' + RECEPTOR + '. Rode o "TEC - cadernos novos.bat" de novo.';
})();
