(() => {
  const queryLang = new URLSearchParams(window.location.search).get('lang');
  let lang = queryLang === 'fr' || queryLang === 'en' ? queryLang : localStorage.getItem('nichoir-lang');
  if (lang !== 'fr' && lang !== 'en') {
    lang = (navigator.language || '').toLowerCase().startsWith('en') ? 'en' : 'fr';
  }
  localStorage.setItem('nichoir-lang', lang);
  document.documentElement.lang = lang;
  document.title = 'Nichoir WASM';
  const node = document.querySelector('[data-loading-message]');
  if (node) {
    node.textContent = lang === 'en' ? 'Loading WebAssembly module...' : 'Chargement du module WebAssembly...';
  }
})();
