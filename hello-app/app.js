import init, { hello_world } from '../hello-wasm/pkg/hello_wasm.js';

const APP_ID = document.documentElement.dataset.appId;
const PRODUCT_CODE = 'hello_world';
const root = document.documentElement;
const button = document.querySelector('[data-write-button]');
const status = document.querySelector('[data-status]');
const output = document.querySelector('[data-output]');
const costNode = document.querySelector('[data-product-cost]');
let currentUser = null;
let productCost = null;
let wasmReady = false;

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
    setStatus(`Réservation de ${productCost} crédit${productCost === 1 ? '' : 's'}…`);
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
    setStatus(`${consumed.cost} crédit${consumed.cost === 1 ? '' : 's'} consommé${consumed.cost === 1 ? '' : 's'}.`, 'success');
  } catch (error) {
    await cancelAuthorization(authorization);
    if (error instanceof ApiError && error.statusCode === 401) {
      currentUser = null;
      setStatus('Connecte-toi au compte partagé pour utiliser cette app.', 'error');
    } else if (error instanceof ApiError && error.message === 'insufficient_credits') {
      applyWallet(error.payload);
      setStatus('Crédits utilisables insuffisants.', 'error');
    } else {
      console.error(error);
      setStatus(`Écriture refusée : ${error.message || error}`, 'error');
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
  setStatus(currentUser ? 'Prêt à écrire avec le portefeuille partagé.' : 'Connecte-toi pour écrire Hello World.');
} catch (error) {
  console.error(error);
  setStatus(`Initialisation impossible : ${error.message || error}`, 'error');
}
