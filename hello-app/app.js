import init, { hello_world } from '../hello-wasm/pkg/hello_wasm.js';

const APP_ID = document.documentElement.dataset.appId;
const PRODUCT_CODE = 'hello_world';
const LANG_KEY = 'nichoir-lang';
const root = document.documentElement;
const button = document.querySelector('[data-write-button]');
const status = document.querySelector('[data-status]');
const output = document.querySelector('[data-output]');
const costNode = document.querySelector('[data-product-cost]');
let currentUser = null;
let productCost = null;
let wasmReady = false;

const I18N = {
  fr: {
    hello_reservation_pending: 'Réservation de {cost} crédit{cost,plural}…',
    hello_credits_consumed: '{cost} crédit{cost,plural} consommé{cost,plural}.',
    hello_login_required: 'Connecte-toi au compte partagé pour utiliser cette app.',
    hello_insufficient_credits: 'Crédits utilisables insuffisants.',
    hello_write_denied: 'Écriture refusée : {message}',
    hello_ready: 'Prêt à écrire avec le portefeuille partagé.',
    hello_login_prompt: 'Connecte-toi pour écrire Hello World.',
    hello_init_failed: 'Initialisation impossible : {message}',
  },
  en: {
    hello_reservation_pending: 'Reserving {cost} credit{cost,plural}...',
    hello_credits_consumed: '{cost} credit{cost,plural} consumed.',
    hello_login_required: 'Sign in to the shared account to use this app.',
    hello_insufficient_credits: 'Insufficient usable credits.',
    hello_write_denied: 'Write denied: {message}',
    hello_ready: 'Ready to write with the shared wallet.',
    hello_login_prompt: 'Sign in to write Hello World.',
    hello_init_failed: 'Initialization failed: {message}',
  },
};

function normalizeLang(lang) {
  return ['fr', 'en'].includes(lang) ? lang : 'fr';
}

function currentLang() {
  const urlLang = new URLSearchParams(window.location.search).get('lang');
  if (urlLang === 'fr' || urlLang === 'en') return urlLang;
  const stored = localStorage.getItem(LANG_KEY);
  if (stored === 'fr' || stored === 'en') return stored;
  return (navigator.language || '').toLowerCase().startsWith('en') ? 'en' : 'fr';
}

function tr(key, vars = {}) {
  const lang = normalizeLang(currentLang());
  const table = I18N[lang] || I18N.fr;
  const fallback = I18N.fr[key] || key;
  let count = 1;
  if (Object.prototype.hasOwnProperty.call(vars, 'cost')) {
    count = Number(vars.cost) || 0;
  }
  return String(table[key] || fallback)
    .replace(/\{cost,plural\}/g, count === 1 ? '' : 's')
    .replace(/\{(\w+)\}/g, (_, name) => String(vars[name] ?? ''));
}

function isLocalHostname(hostname) {
  const value = String(hostname || '').replace(/^\[|\]$/g, '').toLowerCase();
  return value === 'localhost' || value === '127.0.0.1' || value === '::1';
}

function detectPhpBase() {
  const queryBase = new URLSearchParams(window.location.search).get('php_base');
  if (queryBase && isLocalHostname(window.location.hostname)) {
    try {
      const parsed = new URL(queryBase);
      if (['http:', 'https:'].includes(parsed.protocol) && isLocalHostname(parsed.hostname)) {
        return parsed.origin;
      }
    } catch (_) {
      // Use the normal local/same-origin fallback.
    }
  }
  if (isLocalHostname(window.location.hostname) && window.location.port === '8016') {
    return `${window.location.protocol}//${window.location.hostname}:8021`;
  }
  return window.location.origin;
}

const PHP_BASE = detectPhpBase();

function phpUrl(path) {
  return new URL(path, `${PHP_BASE}/`).toString();
}

class ApiError extends Error {
  constructor(code, payload = {}, statusCode = 0) {
    super(code);
    this.payload = payload;
    this.statusCode = statusCode;
  }
}

async function apiRequest(path, options = {}) {
  const response = await fetch(phpUrl(path), {
    credentials: 'include',
    ...options,
    headers: {
      'Content-Type': 'application/json',
      ...(options.headers || {}),
    },
  });
  const payload = await response.json().catch(() => ({}));
  if (!response.ok || payload.ok === false) {
    throw new ApiError(payload.error || `api_${response.status}`, payload, response.status);
  }
  return payload;
}

function setStatus(message, tone = 'info') {
  status.textContent = message;
  status.dataset.tone = tone;
}

function applyWallet(payload = {}) {
  const user = payload.user || currentUser;
  if (payload.user) currentUser = payload.user;
  const wallet = payload.credit_wallet || user?.credit_wallet || {};
  const total = payload.credits_total ?? user?.credits_total ?? wallet.total;
  const reserved = payload.credits_reserved ?? user?.credits_reserved ?? wallet.reserved;
  const available = payload.credits_available ?? user?.credits_available ?? wallet.available;
  document.querySelector('[data-wallet-total]').textContent = Number.isFinite(Number(total)) ? String(total) : '—';
  document.querySelector('[data-wallet-reserved]').textContent = Number.isFinite(Number(reserved)) ? String(reserved) : '—';
  document.querySelector('[data-wallet-available]').textContent = Number.isFinite(Number(available)) ? String(available) : '—';
}

function setButtonState() {
  button.disabled = !wasmReady || !currentUser || !Number.isFinite(productCost);
}

async function cancelAuthorization(authorization) {
  if (!authorization) return;
  try {
    const payload = await apiRequest('/api/exports/cancel', {
      method: 'POST',
      body: JSON.stringify({ app_id: APP_ID, authorization }),
    });
    applyWallet(payload);
  } catch (error) {
    console.warn('Unable to cancel Hello World reservation', error);
  }
}

async function loadCommercialState() {
  const catalog = await apiRequest('/api/apps');
  const app = (catalog.apps || []).find((candidate) => candidate.app_id === APP_ID);
  const product = (app?.products || []).find((candidate) => candidate.product_code === PRODUCT_CODE);
  if (!product) throw new Error('hello_product_not_registered');
  productCost = Number(product.credit_cost);
  costNode.textContent = String(productCost);

  try {
    const account = await apiRequest('/api/me');
    currentUser = account.user || null;
    applyWallet(account);
  } catch (error) {
    if (!(error instanceof ApiError) || error.statusCode !== 401) throw error;
    currentUser = null;
  }
  setButtonState();
}

async function writeHelloWorld() {
  let authorization = '';
  button.disabled = true;
  output.textContent = '';
  try {
    setStatus(tr('hello_reservation_pending', { cost: productCost }));
    await apiRequest('/api/exports/quote', {
      method: 'POST',
      body: JSON.stringify({ app_id: APP_ID, product_code: PRODUCT_CODE }),
    });
    const authorized = await apiRequest('/api/exports/authorize', {
      method: 'POST',
      body: JSON.stringify({ app_id: APP_ID, product_code: PRODUCT_CODE }),
    });
    authorization = authorized.authorization;
    applyWallet(authorized);

    const message = hello_world();
    if (message !== 'Hello World') throw new Error('unexpected_wasm_output');

    const consumed = await apiRequest('/api/exports/consume', {
      method: 'POST',
      body: JSON.stringify({ app_id: APP_ID, authorization }),
    });
    authorization = '';
    applyWallet(consumed);
    output.textContent = message;
    setStatus(tr('hello_credits_consumed', { cost: consumed.cost }), 'success');
  } catch (error) {
    await cancelAuthorization(authorization);
    if (error instanceof ApiError && error.statusCode === 401) {
      currentUser = null;
      setStatus(tr('hello_login_required'), 'error');
    } else if (error instanceof ApiError && error.message === 'insufficient_credits') {
      applyWallet(error.payload);
      setStatus(tr('hello_insufficient_credits'), 'error');
    } else {
      console.error(error);
      setStatus(tr('hello_write_denied', { message: error.message || error }), 'error');
    }
  } finally {
    setButtonState();
  }
}

button.addEventListener('click', writeHelloWorld);
document.querySelector('[data-account-link]').href = phpUrl('/account');

try {
  await init();
  wasmReady = true;
  root.dataset.wasmReady = 'true';
  await loadCommercialState();
  setStatus(currentUser ? tr('hello_ready') : tr('hello_login_prompt'));
} catch (error) {
  console.error(error);
  setStatus(tr('hello_init_failed', { message: error.message || error }), 'error');
}
