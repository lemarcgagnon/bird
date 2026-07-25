import init, {
  default_params_json,
  render_app_html,
  scene_meshes_json,
  export_house_stl,
  export_house_obj,
  export_door_stl,
  export_wall_mount_receiver_stl,
  export_panels_zip,
  mesh_report_json,
  plan_preview_svg,
} from '../wasm/pkg/wasm.js?v=20260716-movable-view-controls-v2';
import * as THREE from './vendor/three.module.min.js';

const APP_BUILD_ID = '20260716-movable-view-controls-v2';
const root = document.getElementById('app');
const LANG_KEY = 'nichoir-lang';
const THEME_KEY = 'nichoir-theme';
const EXPORT_APP_ID = document.documentElement.dataset.appId || 'nichoir';
const STL_DEBUG_ENABLED = new URLSearchParams(window.location.search).has('debug_stl');

function isLocalHostname(hostname) {
  const normalized = String(hostname || '').replace(/^\[|\]$/g, '').toLowerCase();
  return normalized === 'localhost' || normalized === '127.0.0.1' || normalized === '::1';
}

function detectPhpBase() {
  if (window.NICHOIR_PHP_BASE) return window.NICHOIR_PHP_BASE;
  const queryBase = new URLSearchParams(window.location.search).get('php_base');
  if (queryBase && isLocalHostname(window.location.hostname)) {
    try {
      const parsed = new URL(queryBase);
      if (['http:', 'https:'].includes(parsed.protocol) && isLocalHostname(parsed.hostname)) {
        return parsed.origin;
      }
    } catch (_) {
      // Fall through to same-origin links when the local dev base is malformed.
    }
  }
  if (isLocalHostname(window.location.hostname) && window.location.port === '8016') {
    return `${window.location.protocol}//${window.location.hostname}:8021`;
  }
  return window.location.origin;
}

const PHP_BASE = detectPhpBase();
localStorage.removeItem('nichoir-auth-token');
const MESH_REPORT_STORAGE_KEY = 'nichoir-last-mesh-report';
const VIEWER_CONTROLS_POSITION_KEY = 'nichoir-viewer-controls-position';
const MAX_DECO_FILE_BYTES = 2 * 1024 * 1024;
const MAX_DECO_STL_FILE_BYTES = 100 * 1024 * 1024;
const MAX_DECO_STL_TRIANGLES = 1000000;
const MAX_DECO_STL_UPLOAD_PREVIEW_TRIANGLES = 250000;
const MAX_DECO_STL_SCENE_PREVIEW_TRIANGLES = 60000;
const MAX_DECO_STL_INTERACTION_PREVIEW_TRIANGLES = 12000;
const MAX_EXPORT_BINARY_BYTES = 100 * 1024 * 1024;
const MAX_EXPORT_ZIP_BYTES = 50 * 1024 * 1024;
const DECO_SIZE_MIN_MM = 5;
const DECO_SIZE_MAX_MM = 400;
const DECO_TARGET_KEYS = ['front', 'back', 'left', 'right', 'roofL', 'roofR'];
const DECO_ACCEPT = '.svg,image/*,.stl';
const DECO_RASTER_EXTENSIONS = {
  png: 'png',
  jpg: 'jpg',
  jpeg: 'jpg',
  gif: 'gif',
  webp: 'webp',
  bmp: 'png',
  ico: 'png',
  tif: 'png',
  tiff: 'png',
  avif: 'png',
};
const DECO_RASTER_MIME_TYPES = {
  'image/png': 'png',
  'image/jpeg': 'jpg',
  'image/gif': 'gif',
  'image/webp': 'webp',
};
let decorLibraryItemsById = new Map();
const DECO_PREVIEW_MIME_TYPES = {
  svg: 'image/png',
  png: 'image/png',
  jpg: 'image/jpeg',
  jpeg: 'image/jpeg',
  gif: 'image/gif',
  webp: 'image/webp',
};
const CLIENT_LOG_LIMIT = 10;
const CLIENT_LOG_WINDOW_MS = 60 * 1000;
const FORBIDDEN_SVG_TAGS = [
  'script',
  'foreignObject',
  'iframe',
  'object',
  'embed',
  'audio',
  'video',
];
const EXPORT_COSTS = {
  svg: 1,
  png: 1,
  pdf: 2,
  stl: 3,
  zip: 5,
  house_stl: 3,
  door_stl: 3,
  female_wall_receiver_stl: 3,
  panels_zip: 5,
  plan_svg: 1,
  plan_png: 1,
  explosion_png: 1,
  plan_pdf: 2,
  calculations_pdf: 2,
};
const EXPORT_PRODUCTS = {
  house_stl: { exportType: 'stl' },
  door_stl: { exportType: 'stl' },
  female_wall_receiver_stl: { exportType: 'stl' },
  panels_zip: { exportType: 'zip' },
  plan_svg: { exportType: 'svg' },
  plan_png: { exportType: 'png' },
  explosion_png: { exportType: 'png' },
  plan_pdf: { exportType: 'pdf' },
  calculations_pdf: { exportType: 'pdf' },
};
let exportCatalogLoaded = false;

function exportProduct(productCode) {
  return EXPORT_PRODUCTS[productCode] || { exportType: productCode };
}

function exportTypeForProduct(productCode) {
  return exportProduct(productCode).exportType || productCode;
}

function fallbackExportCost(productCode) {
  return EXPORT_COSTS[productCode] ?? EXPORT_COSTS[exportTypeForProduct(productCode)] ?? 0;
}

async function refreshExportCatalog() {
  try {
    const payload = await apiRequest('/api/apps');
    const app = (payload.apps || []).find((item) => item.app_id === EXPORT_APP_ID);
    if (!app) throw new Error('export_app_not_registered');
    (app.products || []).forEach((product) => {
      const cost = Number(product.credit_cost);
      if (product.product_code && Number.isFinite(cost) && cost >= 0) {
        EXPORT_COSTS[product.product_code] = cost;
      }
    });
    exportCatalogLoaded = true;
    applyExportCostLabels();
  } catch (err) {
    console.warn('export catalog refresh failed; UI fallbacks remain active', err);
  }
}

const ICON_PATHS = {
  account: '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.8-4 14.2-4 16 0"/>',
  arrowRight: '<path d="M5 12h14M13 6l6 6-6 6"/>',
  calculator: '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8 7h8M8 11h2M12 11h2M16 11h.01M8 15h2M12 15h2M16 15h.01"/>',
  close: '<path d="M6 6l12 12M18 6 6 18"/>',
  coin: '<circle cx="12" cy="12" r="8"/><path d="M12 7v10M9 10.5c.8-.7 5-.9 5 1.2 0 2.4-5 1.1-5 3.1 0 1.8 3.6 1.8 5 .8"/>',
  cube: '<path d="M12 3 4 7v10l8 4 8-4V7z"/><path d="M4 7l8 4 8-4M12 11v10"/>',
  dimensions: '<rect x="4" y="5" width="16" height="14" rx="1.5"/><path d="M8 5v14M4 9h16"/>',
  door: '<path d="M8 4h9v16H8z"/><path d="M14 12h.01"/>',
  download: '<path d="M12 3v12"/><path d="M7 10l5 5 5-5"/><path d="M5 21h14"/>',
  external: '<path d="M14 4h6v6"/><path d="M10 14 20 4"/><path d="M20 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1h5"/>',
  eye: '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/>',
  file: '<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h6"/>',
  fit: '<path d="M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5"/>',
  home: '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 10v10h14V10"/><path d="M9 20v-6h6v6"/>',
  image: '<path d="M4 5h16v14H4z"/><path d="m4 16 5-5 4 4 2-2 5 5"/><circle cx="15" cy="9" r="1.5"/>',
  library: '<path d="M5 4h12a2 2 0 0 1 2 2v14H7a2 2 0 0 1-2-2z"/><path d="M5 6a2 2 0 0 1 2-2h12"/><path d="M9 8h6M9 12h6"/>',
  logout: '<path d="M12 3v9"/><path d="M7 7a7 7 0 1 0 10 0"/>',
  moon: '<path d="M20 14.5A7.5 7.5 0 0 1 9.5 4 8.5 8.5 0 1 0 20 14.5z"/>',
  move: '<path d="M12 3v18M3 12h18"/><path d="M8 7l4-4 4 4M8 17l4 4 4-4M7 8l-4 4 4 4M17 8l4 4-4 4"/>',
  panels: '<path d="M5 5h14v4H5zM5 10h14v4H5zM5 15h14v4H5z"/>',
  report: '<path d="M7 3h10v18H7z"/><path d="M10 8h4M10 12h4M10 16h3"/>',
  reset: '<path d="M4 11a8 8 0 1 1 2.3 5.7"/><path d="M4 17v-6h6"/>',
  roof: '<path d="M3 13 12 4l9 9"/><path d="M6 13v7h12v-7"/>',
  rotate: '<path d="M20 7v5h-5"/><path d="M4 17v-5h5"/><path d="M18.5 12A6.5 6.5 0 0 0 6.8 7.8L4 12"/><path d="M5.5 12A6.5 6.5 0 0 0 17.2 16.2L20 12"/>',
  scissors: '<path d="M4 7a2 2 0 1 0 4 0 2 2 0 0 0-4 0zM4 17a2 2 0 1 0 4 0 2 2 0 0 0-4 0z"/><path d="M8 8l12 8M8 16l12-8"/>',
  sparkles: '<path d="M12 3l1.5 5.5L19 10l-5.5 1.5L12 17l-1.5-5.5L5 10l5.5-1.5z"/><path d="M5 16l.7 2.3L8 19l-2.3.7L5 22l-.7-2.3L2 19l2.3-.7z"/>',
  sun: '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4 12H2M22 12h-2M5 5l1.5 1.5M17.5 17.5 19 19M19 5l-1.5 1.5M6.5 17.5 5 19"/>',
  upload: '<path d="M12 21V9"/><path d="M7 14l5-5 5 5"/><path d="M5 21h14"/>',
  wall: '<path d="M4 5h16v14H4z"/><path d="M4 10h16M4 15h16M9 5v5M15 10v5M9 15v4"/>',
  zoomIn: '<circle cx="10" cy="10" r="6"/><path d="M14.5 14.5 21 21M10 7v6M7 10h6"/>',
  zoomOut: '<circle cx="10" cy="10" r="6"/><path d="M14.5 14.5 21 21M7 10h6"/>',
};

const GLYPH_ICON_NAMES = {
  '⌂': 'home',
  '◫': 'dimensions',
  '✦': 'sparkles',
  '∑': 'calculator',
  '✂': 'scissors',
  '◎': 'account',
  '▲': 'roof',
  '▣': 'door',
  '⇩': 'download',
  '▤': 'panels',
  '▧': 'file',
  '◼': 'cube',
  '◌': 'report',
  '▥': 'wall',
  '✣': 'sparkles',
  '◈': 'cube',
  '≡': 'report',
  '◩': 'cube',
  '⌃': 'roof',
  '¤': 'coin',
  '↗': 'external',
  '↻': 'reset',
  '⏻': 'logout',
  '⟲': 'reset',
  '×': 'close',
};

function debugStlLog(message, details = {}) {
  if (!STL_DEBUG_ENABLED) return;
  console.log(`[nichoir stl] ${message}`, details);
}

const I18N = {
  fr: {
    loading_title: 'Nichoir WASM',
    loading_message: 'Chargement du module WebAssembly...',
    theme_light: 'Clair',
    theme_dark: 'Sombre',
    theme_to_light: 'Passer au mode clair',
    theme_to_dark: 'Passer au mode sombre',
    account_loading: 'Chargement...',
    account_connected: 'Connecte',
    account_session_expired: 'Session expiree',
    account_disconnected: 'Non connecte',
    activation_unavailable: 'Activation indisponible. SMTP doit etre configure dans Admin.',
    activation_failed: 'Activation refusee. Verifie le code sur le site.',
    too_many_requests: 'Trop de tentatives. Attends quelques minutes.',
    invalid_credentials: 'Connexion refusee. Verifie le mot de passe ou active le compte sur le site.',
    no_ticket: 'Aucun ticket.',
    open: 'Ouvrir',
    close: 'Fermer',
    reopen: 'Reouvrir',
    no_message: 'Aucun message.',
    support: 'Support',
    client: 'Client',
    tickets_error: 'Tickets: {error}',
    ticket_error: 'Ticket: {error}',
    invalid_session: 'Session invalide: {error}',
    account_error: 'Compte: {error}',
    account_logged_out: 'Compte deconnecte.',
    authorizing_export: 'Autorisation serveur pour {filename}...',
    login_required_download: 'Connexion requise avant ce telechargement. Ouvre Compte et connecte-toi.',
    insufficient_credits: 'Credits insuffisants pour ce telechargement.',
    credit_unit_one: 'credit',
    credit_unit_many: 'credits',
    unit_mb: 'Mo',
    unit_kb: 'Ko',
    unit_b: 'o',
    export_gate_eyebrow: 'Telechargement premium',
    export_gate_guest_title: 'Connecte ton compte pour recuperer ce fichier',
    export_gate_guest_body: 'Garde ton modele, active ton compte, puis choisis un pack de credits quand tu veux exporter STL, PDF, images ou ZIP panneaux.',
    export_gate_guest_marketing: 'Les credits sont debites seulement au telechargement. Tu peux comparer les packs avant de payer.',
    export_gate_credit_title: 'Credits insuffisants',
    export_gate_credit_body: 'Ce telechargement demande {cost}. Ton solde actuel est {credits}. Choisis un pack de credits pour continuer.',
    export_gate_credit_marketing: 'Un pack garde tes prochains exports prets pour les STL, plans PDF et ZIP panneaux.',
    export_gate_bonus_title: 'Activer le bonus gratuit?',
    export_gate_bonus_body: 'Il te reste {credits}. Ce telechargement coute {cost}. Nichoir peut ajouter {bonus} bonus pour finaliser ce fichier.',
    export_gate_bonus_note: 'Le bonus s applique seulement a ce telechargement; le journal credits garde le mouvement.',
    export_gate_buy_credits: 'Acheter des credits',
    export_gate_sign_in: 'Se connecter',
    export_gate_activate_bonus: 'Activer le bonus et telecharger',
    export_gate_cancel: 'Annuler',
    export_gate_close: 'Fermer',
    authorization_denied: 'Autorisation refusee: {code}',
    remaining_credits: 'Credits restants: {count}.',
    file_created_bytes: 'Fichier cree: {filename} ({size} octets). Cout: {cost} credits.{suffix}',
    file_created_chars: 'Fichier cree: {filename} ({size} caracteres). Cout: {cost} credits.{suffix}',
    file_created_simple_bytes: 'Fichier cree: {filename} ({size} octets)',
    file_created_simple_chars: 'Fichier cree: {filename} ({size} caracteres)',
    export_error: 'Erreur export: {error}',
    calculations_title: 'NICHOIR - Calculs',
    generated_at: 'Genere le {date}',
    calculations_section: 'CALCULS',
    pieces_section: 'PIECES',
    quantity_short: 'qte',
    plan_piece_title: 'NICHOIR - Piece {index}: {name}',
    identification: 'IDENTIFICATION',
    name: 'Nom',
    quantity: 'Quantite',
    dimensions: 'Dimensions',
    piece_cuts: 'Coupes / angles de cette piece',
    default_piece_cut: 'coupe droite / aucun angle special',
    model_angles: 'ANGLES ET COUPES DU MODELE',
    cut_plan_params: 'PARAMETRES DU PLAN DE COUPE',
    fabrication_note: 'NOTE FABRICATION',
    fabrication_note_body: 'Verifier le sens de pose, les chants biseautes et la crete avant coupe finale.',
    cut_plan_title: 'NICHOIR - Plan de coupe',
    no_piece_found: 'Aucune piece trouvee dans la table de calcul.',
    front_façade: 'Facade avant',
    back_façade: 'Facade arriere',
    left_side: 'Cote gauche',
    right_side: 'Cote droit',
    left_roof: 'Toit gauche',
    right_roof: 'Toit droit',
    indicative_diagram: 'Schema indicatif de la piece. Voir dimensions exactes et coupes a droite.',
    cuts_and_angles: 'Coupes et angles',
    model_angles_short: 'Angles du modele',
    pdf_image_error: 'Impossible de convertir le plan SVG en image PDF',
    piece_card_title: 'Piece {index}: {name}',
    piece_default: 'piece',
    plan_pdf_empty: 'PDF plan impossible: aucun plan SVG genere.',
    exploded_assembly: 'Assemblage eclate',
    file_created_named: 'Fichier cree: {filename}',
    plan_png_empty: 'PNG plan impossible: aucun plan SVG genere.',
    mesh_report_invalid: 'Rapport mesh impossible: reponse WASM invalide.',
    mesh_report_created: 'Rapport cree: maison {triangles} triangles, {degenerate} degeneres, ZIP {bytes} octets',
    mesh_report_error: 'Erreur rapport mesh: {error}',
    ticket_created: 'Ticket cree.',
    ticket_denied: 'Ticket refuse: {error}',
    ticket_reply_sent: 'Reponse ticket envoyee.',
    ticket_reply_denied: 'Reponse refusee: {error}',
    ticket_reopened: 'Ticket rouvert.',
    ticket_closed: 'Ticket ferme.',
    ticket_status_denied: 'Statut ticket refuse: {error}',
    pricing_info: 'Credits: le serveur PHP confirme le cout reel avant chaque telechargement premium.',
    decor_load_supported: 'Decor: charge un SVG, STL ou une image prise en charge par ton navigateur.',
    deco_drop_placeholder: 'Fichiers acceptes : .svg, image/*, .stl',
    decor_too_large: 'Decor: image trop lourde. Limite actuelle: 2 Mo.',
    decor_stl_limit: 'Decor: STL au-dela de la limite de securite locale ({size} Mo ou {triangles} triangles).',
    decor_stl_too_large: 'Decor: STL volumineux. Apercu optimise localement; le maillage complet reste reserve a l export.',
    decor_processing: 'Decor: conversion en heightmap...',
    decor_stl_processing: 'Decor: chargement du STL...',
    decor_svg_heightmap: 'Decor: SVG rasterise en heightmap et envoye au WASM.',
    decor_image_heightmap: 'Decor: image convertie en heightmap et envoyee au WASM.',
    decor_stl_loaded: 'Decor: STL charge et attache au panneau cible dans le mesh local.',
    decor_stl_loaded_adaptive: 'Decor: STL lourd charge. Apercu optimise a {preview} triangles sur {triangles}; export complet conserve.',
    decor_stl_validation_deferred: 'Decor: apercu optimise actif. Le maillage complet sera valide et utilise pour l export.',
    decor_stl_export_ready: 'Decor pret pour impression: {triangles} triangles integres au nichoir.',
    decor_stl_export_omitted: 'Le decor STL ne peut pas etre integre proprement au nichoir avec ces reglages.',
    decor_remove_current: 'Supprimer ce decor',
    decor_heightmap_failed: 'Decor: conversion heightmap impossible ({error}).',
    decor_stl_failed: 'Decor: STL impossible a charger ({error}).',
    decor_read_failed: 'Decor: impossible de lire le fichier.',
    decor_upload_first: 'Decor: charge un fichier avant d activer le relief.',
    decor_preview_empty: 'Apercu apres chargement',
    decor_stl_preview: 'STL importe',
    decor_stl_preview_count: 'apercu {count}',
    decor_preview_alt: 'Apercu du decor charge',
    image_preview: 'Apercu de {title}',
    png_unavailable: 'PNG indisponible',
    decor_preview_controls: 'Glisser pour tourner · molette pour zoomer',
    decor_library_title: 'Librairie de decors',
    decor_library_body: 'Telecharge un fichier de la librairie avec credits, puis importe le STL telecharge dans la zone ci-dessus.',
    decor_library_open: 'Ouvrir librairie',
    decor_library_refresh: 'Actualiser',
    decor_library_download: 'Telecharger',
    decor_library_preview: 'Apercu detaille',
    decor_library_preview_title: 'Apercu sous plusieurs angles',
    decor_library_preview_loading: 'Chargement de l apercu...',
    decor_library_preview_close: 'Fermer',
    decor_library_view_iso: 'Iso',
    decor_library_view_front: 'Face',
    decor_library_view_top: 'Haut',
    decor_library_view_side: 'Cote',
    decor_library_rotate: 'Tourner',
    decor_library_horizon: 'Horizon',
    decor_library_move: 'Deplacer',
    decor_library_zoom_in: '+',
    decor_library_zoom_out: '-',
    decor_library_fit: 'Fit',
    decor_library_reset: 'Reset',
    decor_library_empty: 'Aucun decor actif dans la librairie.',
    decor_library_loading: 'Chargement de la librairie...',
    decor_library_error: 'Librairie: {error}',
    decor_library_error_preview: 'Librairie: impossible de generer l apercu.',
    decor_library_ready: 'Librairie: {count} fichier(s) disponible(s).',
    decor_library_started: 'Telechargement lance. Importe ensuite le fichier depuis ton ordinateur.',
    decor_library_insufficient: 'Credits insuffisants pour ce decor.',
    export_house_empty: 'Export maison vide: le modele n a genere aucun triangle.',
    export_door_empty: 'Pas de porte STL: choisis une porte et active "Creer le panneau de porte".',
    export_wall_mount_empty: 'Pas de STL fixation murale: active "Fixation murale" dans Dimensions.',
    export_panels_empty: 'Export panneaux vide: aucune piece n a ete generee.',
    export_plan_empty: 'Export plan impossible: aucun SVG genere.',
    export_obj_empty: 'Export OBJ vide: le modele n a genere aucun triangle.',
    app_unavailable: 'Application indisponible. Recharge la page.',
    viewer_unavailable: 'Apercu 3D indisponible sur ce navigateur.',
    exploded_mesh_missing: 'Image eclatee impossible: aucun mesh genere.',
    ticket_state_open: 'ouvert',
    ticket_state_closed: 'ferme',
    ticket_priority_normal: 'normal',
    ticket_priority_urgent: 'urgent',
    plan_none: 'aucun',
    subscription_active: 'actif',
    subscription_canceled: 'annule',
    subscription_cancelled: 'annule',
    subscription_past_due: 'paiement en retard',
    subscription_unpaid: 'impaye',
    subscription_trialing: 'essai',
    subscription_incomplete: 'incomplet',
    subscription_suspended: 'suspendu',
    file_house_stl: 'nichoir_maison.stl',
    file_door_stl: 'nichoir_porte.stl',
    file_wall_mount_stl: 'nichoir_kit_fixation_murale_universelle.stl',
    file_panels_zip: 'nichoir_panneaux.zip',
    file_plan_svg: 'nichoir_plan.svg',
    file_plan_png: 'nichoir_plan_de_coupe.png',
    file_explosion_png: 'nichoir_assemblage_eclate.png',
    file_plan_pdf: 'nichoir_plan_de_coupe.pdf',
    file_debug_obj: 'nichoir_maison_debug.obj',
    file_calcs_pdf: 'nichoir_calculs.pdf',
    file_mesh_report_json: 'nichoir_mesh_report.json',
  },
  en: {
    loading_title: 'Nichoir WASM',
    loading_message: 'Loading WebAssembly module...',
    theme_light: 'Light',
    theme_dark: 'Dark',
    theme_to_light: 'Switch to light mode',
    theme_to_dark: 'Switch to dark mode',
    account_loading: 'Loading...',
    account_connected: 'Connected',
    account_session_expired: 'Session expired',
    account_disconnected: 'Signed out',
    activation_unavailable: 'Activation unavailable. SMTP must be configured in Admin.',
    activation_failed: 'Activation denied. Verify the code on the site.',
    too_many_requests: 'Too many attempts. Wait a few minutes.',
    invalid_credentials: 'Login denied. Check the password or activate the account on the site.',
    no_ticket: 'No tickets.',
    open: 'Open',
    close: 'Close',
    reopen: 'Reopen',
    no_message: 'No messages.',
    support: 'Support',
    client: 'Client',
    tickets_error: 'Tickets: {error}',
    ticket_error: 'Ticket: {error}',
    invalid_session: 'Invalid session: {error}',
    account_error: 'Account: {error}',
    account_logged_out: 'Account signed out.',
    authorizing_export: 'Server authorization for {filename}...',
    login_required_download: 'Login required before this download. Open Account and sign in.',
    insufficient_credits: 'Insufficient credits for this download.',
    credit_unit_one: 'credit',
    credit_unit_many: 'credits',
    unit_mb: 'MB',
    unit_kb: 'KB',
    unit_b: 'B',
    export_gate_eyebrow: 'Premium download',
    export_gate_guest_title: 'Connect your account to get this file',
    export_gate_guest_body: 'Keep your model, activate your account, then choose a credit pack when you are ready to export STL, PDF, images, or panel ZIPs.',
    export_gate_guest_marketing: 'Credits are debited only when you download. You can compare packs before paying.',
    export_gate_credit_title: 'Not enough credits',
    export_gate_credit_body: 'This download requires {cost}. Your current balance is {credits}. Choose a credit pack to continue.',
    export_gate_credit_marketing: 'A pack keeps your next STL, PDF plan, and panel ZIP exports ready.',
    export_gate_bonus_title: 'Activate the free bonus?',
    export_gate_bonus_body: 'You have {credits} left. This download costs {cost}. Nichoir can add {bonus} as a bonus to complete this file.',
    export_gate_bonus_note: 'The bonus applies only to this download; the credit ledger records the movement.',
    export_gate_buy_credits: 'Buy credits',
    export_gate_sign_in: 'Sign in',
    export_gate_activate_bonus: 'Activate bonus and download',
    export_gate_cancel: 'Cancel',
    export_gate_close: 'Close',
    authorization_denied: 'Authorization denied: {code}',
    remaining_credits: 'Credits left: {count}.',
    file_created_bytes: 'File created: {filename} ({size} bytes). Cost: {cost} credits.{suffix}',
    file_created_chars: 'File created: {filename} ({size} characters). Cost: {cost} credits.{suffix}',
    file_created_simple_bytes: 'File created: {filename} ({size} bytes)',
    file_created_simple_chars: 'File created: {filename} ({size} characters)',
    export_error: 'Export error: {error}',
    calculations_title: 'NICHOIR - Calculations',
    generated_at: 'Generated on {date}',
    calculations_section: 'CALCULATIONS',
    pieces_section: 'PIECES',
    quantity_short: 'qty',
    plan_piece_title: 'NICHOIR - Piece {index}: {name}',
    identification: 'IDENTIFICATION',
    name: 'Name',
    quantity: 'Quantity',
    dimensions: 'Dimensions',
    piece_cuts: 'Cuts / angles for this piece',
    default_piece_cut: 'straight cut / no special angle',
    model_angles: 'MODEL ANGLES AND CUTS',
    cut_plan_params: 'CUT PLAN PARAMETERS',
    fabrication_note: 'FABRICATION NOTE',
    fabrication_note_body: 'Verify orientation, beveled edges, and ridge direction before final cutting.',
    cut_plan_title: 'NICHOIR - Cut plan',
    no_piece_found: 'No piece found in the calculation table.',
    front_façade: 'Front facade',
    back_façade: 'Back facade',
    left_side: 'Left side',
    right_side: 'Right side',
    left_roof: 'Left roof',
    right_roof: 'Right roof',
    indicative_diagram: 'Indicative piece diagram. See exact dimensions and cuts on the right.',
    cuts_and_angles: 'Cuts and angles',
    model_angles_short: 'Model angles',
    pdf_image_error: 'Unable to convert SVG plan into a PDF image',
    piece_card_title: 'Piece {index}: {name}',
    piece_default: 'piece',
    plan_pdf_empty: 'Plan PDF unavailable: no SVG plan was generated.',
    exploded_assembly: 'Exploded assembly',
    file_created_named: 'File created: {filename}',
    plan_png_empty: 'Plan PNG unavailable: no SVG plan was generated.',
    mesh_report_invalid: 'Mesh report unavailable: invalid WASM response.',
    mesh_report_created: 'Report created: house {triangles} triangles, {degenerate} degenerate, ZIP {bytes} bytes',
    mesh_report_error: 'Mesh report error: {error}',
    ticket_created: 'Ticket created.',
    ticket_denied: 'Ticket denied: {error}',
    ticket_reply_sent: 'Ticket reply sent.',
    ticket_reply_denied: 'Reply denied: {error}',
    ticket_reopened: 'Ticket reopened.',
    ticket_closed: 'Ticket closed.',
    ticket_status_denied: 'Ticket status denied: {error}',
    pricing_info: 'Credits: the PHP server confirms the real cost before each premium download.',
    decor_load_supported: 'Decor: load an SVG, STL, or image supported by your browser.',
    deco_drop_placeholder: 'Accepted files: .svg, image/*, .stl',
    decor_too_large: 'Decor: image file too large. Current limit: 2 MB.',
    decor_stl_limit: 'Decor: STL exceeds the local safety limit ({size} MB or {triangles} triangles).',
    decor_stl_too_large: 'Decor: large STL. The local preview is optimized while the full mesh is kept for export.',
    decor_processing: 'Decor: converting to heightmap...',
    decor_stl_processing: 'Decor: loading STL...',
    decor_svg_heightmap: 'Decor: SVG rasterized to a heightmap and sent to WASM.',
    decor_image_heightmap: 'Decor: image converted to heightmap and sent to WASM.',
    decor_stl_loaded: 'Decor: STL loaded and attached to the selected panel in the local mesh.',
    decor_stl_loaded_adaptive: 'Decor: large STL loaded. Optimized preview uses {preview} of {triangles} triangles; full export preserved.',
    decor_stl_validation_deferred: 'Decor: optimized preview active. The full mesh will be validated and used for export.',
    decor_stl_export_ready: 'Decor ready to print: {triangles} triangles integrated into the birdhouse.',
    decor_stl_export_omitted: 'The STL decor cannot be integrated cleanly into the birdhouse with these settings.',
    decor_remove_current: 'Remove this decor',
    decor_heightmap_failed: 'Decor: heightmap conversion failed ({error}).',
    decor_stl_failed: 'Decor: unable to load STL ({error}).',
    decor_read_failed: 'Decor: unable to read the file.',
    decor_upload_first: 'Decor: load a file before enabling relief.',
    decor_preview_empty: 'Preview after upload',
    decor_stl_preview: 'Imported STL',
    decor_stl_preview_count: 'preview {count}',
    decor_preview_alt: 'Uploaded decoration preview',
    image_preview: 'Preview of {title}',
    png_unavailable: 'PNG unavailable',
    decor_preview_controls: 'Drag to rotate · wheel to zoom',
    decor_library_title: 'Decor library',
    decor_library_body: 'Download a library file with credits, then import the downloaded STL in the drop zone above.',
    decor_library_open: 'Open library',
    decor_library_refresh: 'Refresh',
    decor_library_download: 'Download',
    decor_library_preview: 'Detailed preview',
    decor_library_preview_title: 'Multi-angle preview',
    decor_library_preview_loading: 'Loading preview...',
    decor_library_preview_close: 'Close',
    decor_library_view_iso: 'Iso',
    decor_library_view_front: 'Front',
    decor_library_view_top: 'Top',
    decor_library_view_side: 'Side',
    decor_library_rotate: 'Rotate',
    decor_library_horizon: 'Horizon',
    decor_library_move: 'Move',
    decor_library_zoom_in: '+',
    decor_library_zoom_out: '-',
    decor_library_fit: 'Fit',
    decor_library_reset: 'Reset',
    decor_library_empty: 'No active decor file is in the library.',
    decor_library_loading: 'Loading library...',
    decor_library_error: 'Library: {error}',
    decor_library_error_preview: 'Library: unable to generate preview.',
    decor_library_ready: 'Library: {count} file(s) available.',
    decor_library_started: 'Download started. Then import the file from your computer.',
    decor_library_insufficient: 'Not enough credits for this decor.',
    export_house_empty: 'House export is empty: the model generated no triangles.',
    export_door_empty: 'No STL door: choose a door and enable "Create door panel".',
    export_wall_mount_empty: 'No wall mount STL: enable "Wall mount" in Dimensions.',
    export_panels_empty: 'Panel export is empty: no part was generated.',
    export_plan_empty: 'Plan export unavailable: no SVG was generated.',
    export_obj_empty: 'OBJ export is empty: the model generated no triangles.',
    app_unavailable: 'Application unavailable. Reload the page.',
    viewer_unavailable: '3D preview unavailable in this browser.',
    exploded_mesh_missing: 'Exploded image unavailable: no mesh was generated.',
    ticket_state_open: 'open',
    ticket_state_closed: 'closed',
    ticket_priority_normal: 'normal',
    ticket_priority_urgent: 'urgent',
    plan_none: 'none',
    subscription_active: 'active',
    subscription_canceled: 'canceled',
    subscription_cancelled: 'cancelled',
    subscription_past_due: 'past due',
    subscription_unpaid: 'unpaid',
    subscription_trialing: 'trial',
    subscription_incomplete: 'incomplete',
    subscription_suspended: 'suspended',
    file_house_stl: 'nichoir_house.stl',
    file_door_stl: 'nichoir_door.stl',
    file_wall_mount_stl: 'nichoir_universal_wall_mount_kit.stl',
    file_panels_zip: 'nichoir_panels.zip',
    file_plan_svg: 'nichoir_cut_plan.svg',
    file_plan_png: 'nichoir_cut_plan.png',
    file_explosion_png: 'nichoir_exploded_view.png',
    file_plan_pdf: 'nichoir_cut_plan.pdf',
    file_debug_obj: 'nichoir_house_debug.obj',
    file_calcs_pdf: 'nichoir_calculations.pdf',
    file_mesh_report_json: 'nichoir_mesh_report.json',
  },
};

function warnI18nParity() {
  const baseKeys = Object.keys(I18N.fr || {});
  Object.entries(I18N).forEach(([lang, table]) => {
    const missing = baseKeys.filter((key) => !Object.prototype.hasOwnProperty.call(table, key));
    if (missing.length) {
      console.warn(`Missing ${lang} i18n keys: ${missing.join(', ')}`);
    }
  });
}

warnI18nParity();

let params = null;
let frameId = null;
let decoViewRefreshFrame = null;
let stlInteractionRenderTimer = null;
let stlInteractionPreviewActive = false;
let viewerControlsPanelCleanup = null;
let viewerControlsPosition = loadViewerControlsPosition();
let activeTab = 'dim';
let viewerState = null;
let fitViewerOnNextRender = true;
let decoUploadPreviewController = null;
let decoUploadPreviewCache = null;
let stlPreviewWorker = null;
let stlPreviewWorkerRequestId = 0;
const stlPreviewWorkerRequests = new Map();
let lastMeshReportSnapshot = null;
let lastAccountFocus = null;
let accountState = {
  user: null,
  loading: false,
  error: '',
};
let adminSession = {
  checked: false,
  admin: false,
};
let accountTickets = [];
let accountTicketDetail = null;
let selectedAccountTicketId = null;
let clientLogTimestamps = [];
let modalWasOpen = false;
let theme = localStorage.getItem(THEME_KEY)
  || (window.matchMedia?.('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');

class ApiError extends Error {
  constructor(message, payload = {}, status = 0) {
    super(message);
    this.name = 'ApiError';
    this.payload = payload;
    this.status = status;
  }
}

function normalizeLang(lang) {
  return ['fr', 'en'].includes(lang) ? lang : 'fr';
}

function detectInitialLanguage() {
  const urlLang = new URLSearchParams(window.location.search).get('lang');
  if (urlLang === 'fr' || urlLang === 'en') return urlLang;
  const stored = localStorage.getItem(LANG_KEY);
  if (stored === 'fr' || stored === 'en') return stored;
  return navigator.language?.toLowerCase().startsWith('en') ? 'en' : 'fr';
}

function currentLang() {
  return normalizeLang(params?.lang || localStorage.getItem(LANG_KEY) || 'fr');
}

function locale() {
  return currentLang() === 'en' ? 'en-CA' : 'fr-CA';
}

function tr(key, vars = {}) {
  const lang = currentLang();
  const table = I18N[lang] || I18N.fr;
  const fallback = I18N.fr[key] || key;
  return String(table[key] || fallback).replace(/\{(\w+)\}/g, (_, name) => String(vars[name] ?? ''));
}

function formatNumber(value, options = {}) {
  return new Intl.NumberFormat(locale(), options).format(value);
}

function formatDateTime(value = new Date()) {
  const date = value instanceof Date ? value : new Date(value);
  return date.toLocaleString(locale());
}

function formatDisplayDate(value) {
  if (!value) return '-';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return String(value);
  return formatDateTime(date);
}

function formatCountText(value) {
  return formatNumber(value, { maximumFractionDigits: 0 });
}

function formatFileSize(bytes) {
  const value = Number(bytes || 0);
  if (value >= 1048576) return `${formatNumber(value / 1048576, { maximumFractionDigits: 1 })} ${tr('unit_mb')}`;
  if (value >= 1024) return `${formatCountText(value / 1024)} ${tr('unit_kb')}`;
  return `${formatCountText(value)} ${tr('unit_b')}`;
}

function formatCreditText(value) {
  const count = Number(value) || 0;
  const unit = Math.abs(count) === 1 ? tr('credit_unit_one') : tr('credit_unit_many');
  return `${formatCountText(count)} ${unit}`;
}

function applyExportCostLabels() {
  root.querySelectorAll('[data-product-code] [data-credit-cost]').forEach((label) => {
    const button = label.closest('[data-product-code]');
    const productCode = button?.dataset.productCode || '';
    const cost = EXPORT_COSTS[productCode];
    label.textContent = exportCatalogLoaded && Number.isFinite(Number(cost))
      ? formatCreditText(Number(cost))
      : '';
    label.hidden = !label.textContent;
  });
}

function setDocumentLanguage() {
  document.documentElement.lang = currentLang();
  document.title = tr('loading_title');
}

function exportFilename(key) {
  return tr(`file_${key}`);
}

function uiIcon(name, className = 'ui-icon') {
  const path = ICON_PATHS[name] || ICON_PATHS.cube;
  return `<svg class="${className}" viewBox="0 0 24 24" aria-hidden="true" focusable="false">${path}</svg>`;
}

function setGlyphIcon(node, iconName) {
  if (!node || !iconName) return;
  node.dataset.icon = iconName;
  node.innerHTML = uiIcon(iconName);
}

function iconLabel(iconName, label, glyphClass = 'button-glyph', labelClass = 'button-label') {
  return `<span class="${glyphClass}" aria-hidden="true">${uiIcon(iconName)}</span><span class="${labelClass}">${escapeHtml(label)}</span>`;
}

function enhanceGlyphIcons(scope = root) {
  scope.querySelectorAll('.tab-glyph, .section-glyph, .group-glyph, .button-glyph, .chip-glyph, .header-link-glyph, .deco-drop-icon').forEach((node) => {
    const iconName = node.dataset.icon || GLYPH_ICON_NAMES[node.textContent.trim()];
    setGlyphIcon(node, iconName);
  });
}

function enhanceAppIcons(scope = root) {
  enhanceGlyphIcons(scope);
  const title = scope.querySelector('.panel h1');
  if (title && !title.dataset.iconEnhanced) {
    title.dataset.iconEnhanced = '1';
    title.innerHTML = `${uiIcon('home', 'brand-icon')}<span>NICHOIR</span>`;
  }
}

function applyTheme() {
  const isDark = theme === 'dark';
  document.body.classList.toggle('dark', isDark);
  document.body.dataset.theme = theme;
  document.querySelectorAll('[data-action="theme-toggle"]').forEach((button) => {
    const label = isDark ? tr('theme_dark') : tr('theme_light');
    const icon = isDark ? 'moon' : 'sun';
    const labelNode = button.querySelector('[data-theme-label]');
    const iconNode = button.querySelector('[data-theme-icon]');
    if (labelNode) {
      labelNode.textContent = label;
    } else {
      button.textContent = label;
    }
    if (iconNode) {
      setGlyphIcon(iconNode, icon);
    }
    button.setAttribute('aria-pressed', String(isDark));
    button.setAttribute('aria-label', isDark ? tr('theme_to_light') : tr('theme_to_dark'));
  });
}

function jumpToPlanDownloads() {
  activeTab = 'plan';
  updateTabs();
  renderPlanPreview();

  const planPanel = root.querySelector('[data-panel="plan"]');
  const target = planPanel?.querySelector('.download-section-heading') || planPanel;
  target?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function toggleTheme() {
  theme = theme === 'dark' ? 'light' : 'dark';
  localStorage.setItem(THEME_KEY, theme);
  applyTheme();
  updateDecoUploadUi();
  renderViewer();
}

function initialCameraState() {
  return {
    theta: 0.7,
    phi: 0.95,
    dist: Math.max(260, Math.min(1800, Math.max(params?.W || 160, params?.H || 220, params?.D || 160) * 2.8)),
    target: new THREE.Vector3(0, 0, 0),
  };
}

let cameraState = {
  theta: 0.7,
  phi: 0.95,
  dist: 620,
  target: new THREE.Vector3(0, 0, 0),
};

function resetCameraView() {
  cameraState = initialCameraState();
  fitViewerOnNextRender = true;
  renderViewer();
}

function download(bytesOrText, filename, type) {
  const blob = new Blob([bytesOrText], { type });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  setTimeout(() => {
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  }, 500);
}

function toDownloadBytes(raw) {
  if (raw instanceof Uint8Array) return raw.slice();
  if (raw instanceof ArrayBuffer) return new Uint8Array(raw);
  if (ArrayBuffer.isView(raw)) return new Uint8Array(raw.buffer, raw.byteOffset, raw.byteLength).slice();
  if (Array.isArray(raw)) return new Uint8Array(raw);
  return null;
}

function stableJsonStringify(value) {
  if (value === null || typeof value !== 'object') return JSON.stringify(value);
  if (Array.isArray(value)) return `[${value.map((item) => stableJsonStringify(item)).join(',')}]`;
  return `{${Object.keys(value)
    .filter((key) => value[key] !== undefined)
    .sort()
    .map((key) => `${JSON.stringify(key)}:${stableJsonStringify(value[key])}`)
    .join(',')}}`;
}

function stringifyParamsForPreview(sourceParams = params) {
  return JSON.stringify(sourceParams, function replaceHeavyStlSource(key, value) {
    if (key === 'sourceData' && this?.sourceType === 'stl') {
      if (stlInteractionPreviewActive && this.sourceInteractionPreviewData) {
        return this.sourceInteractionPreviewData;
      }
      if (this.sourcePreviewData) return this.sourcePreviewData;
    }
    return value;
  });
}

function stringifyParamsForShell(sourceParams = params) {
  return JSON.stringify(sourceParams, function omitStlGeometryFromShell(key, value) {
    if (key === 'sourceData' && this?.sourceType === 'stl') return 'AA==';
    return value;
  });
}

function exportFingerprintPayload(productCode, sourceParams) {
  const exportType = exportTypeForProduct(productCode);
  const payload = JSON.parse(JSON.stringify(sourceParams || {}));
  delete payload.lang;
  delete payload.unit;
  delete payload.mode;
  delete payload.explode;
  delete payload.decorActive;

  if (exportType === 'stl') {
    delete payload.thicknessPreset;
    delete payload.panelPreset;
    delete payload.panelW;
    delete payload.panelH;
    delete payload.kerf;
  }

  if (payload.decos && typeof payload.decos === 'object') {
    Object.keys(payload.decos).forEach((key) => {
      const deco = payload.decos[key];
      if (!deco || typeof deco !== 'object') return;
      delete deco.sourceName;
      delete deco.sourceBytes;
      if (deco.sourceType === 'stl' && deco.sourceHash) delete deco.sourceData;
      if (!deco.enabled) {
        payload.decos[key] = { enabled: false };
        return;
      }
    });
  }

  return {
    app_id: EXPORT_APP_ID,
    export_type: exportType,
    model: payload,
  };
}

async function sha256Hex(text) {
  if (!window.crypto?.subtle || !window.TextEncoder) return '';
  const digest = await window.crypto.subtle.digest('SHA-256', new TextEncoder().encode(text));
  return Array.from(new Uint8Array(digest))
    .map((byte) => byte.toString(16).padStart(2, '0'))
    .join('');
}

async function exportFingerprint(productCode, sourceParams) {
  try {
    return await sha256Hex(stableJsonStringify(exportFingerprintPayload(productCode, sourceParams)));
  } catch (err) {
    console.warn('export fingerprint failed', err);
    return '';
  }
}

function bytesToBase64(bytes) {
  let binary = '';
  const chunk = 0x8000;
  for (let i = 0; i < bytes.length; i += chunk) {
    binary += String.fromCharCode(...bytes.subarray(i, i + chunk));
  }
  return btoa(binary);
}

function bytesToBase64Async(bytes) {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.addEventListener('load', () => resolve(dataUrlBytes(String(reader.result || ''))));
    reader.addEventListener('error', () => reject(reader.error || new Error('stl_base64_failed')));
    reader.readAsDataURL(new Blob([bytes], { type: 'model/stl' }));
  });
}

async function paramsJsonWithFullStlSources(sourceParams = params) {
  const exactParams = JSON.parse(JSON.stringify(sourceParams || {}));
  const sourceDecos = sourceParams?.decos || {};
  const exactDecos = exactParams.decos || {};
  await Promise.all(Object.keys(exactDecos).map(async (key) => {
    const sourceDeco = sourceDecos[key];
    const exactDeco = exactDecos[key];
    if (sourceDeco?.sourceType !== 'stl' || !sourceDeco.sourceFullBytes || !exactDeco) return;
    exactDeco.sourceData = await bytesToBase64Async(sourceDeco.sourceFullBytes);
  }));
  return JSON.stringify(exactParams);
}

function dataUrlBytes(dataUrl) {
  const comma = dataUrl.indexOf(',');
  return comma >= 0 ? dataUrl.slice(comma + 1) : '';
}

function readLeU32(bytes, offset) {
  if (!bytes || bytes.byteLength < offset + 4) return null;
  return new DataView(bytes.buffer, bytes.byteOffset + offset, 4).getUint32(0, true);
}

function stlByteDiagnostics(bytes) {
  const byteLength = bytes?.byteLength || 0;
  const binaryTriangleCount = readLeU32(bytes, 80);
  const expectedBinaryBytes = binaryTriangleCount === null ? null : 84 + binaryTriangleCount * 50;
  const binaryShapeMatches = expectedBinaryBytes !== null && expectedBinaryBytes <= byteLength;
  return {
    byteLength,
    firstBytes: Array.from((bytes || []).slice(0, 16)),
    formatGuess: binaryShapeMatches ? 'binary' : 'ascii-or-unknown',
    binaryTriangleCount: binaryShapeMatches ? binaryTriangleCount : null,
    expectedBinaryBytes: binaryShapeMatches ? expectedBinaryBytes : null,
    extraBytes: binaryShapeMatches ? byteLength - expectedBinaryBytes : null,
    wasmTriangleLimit: null,
    overTriangleLimit: null,
  };
}

function decoFileKind(file) {
  if (!file) return null;
  const name = String(file.name || '').toLowerCase();
  const mime = String(file.type || '').toLowerCase();
  if (name.endsWith('.stl') || mime.includes('stl') || mime === 'model/stl') {
    return { sourceType: 'stl', isSvg: false, isStl: true };
  }
  if (mime.includes('svg') || name.endsWith('.svg')) {
    return { sourceType: 'svg', isSvg: true, isStl: false };
  }
  if (mime.startsWith('image/')) {
    return { sourceType: DECO_RASTER_MIME_TYPES[mime] || 'png', isSvg: false, isStl: false };
  }
  const mimeType = DECO_RASTER_MIME_TYPES[mime];
  if (mimeType) return { sourceType: mimeType, isSvg: false, isStl: false };
  const ext = name.match(/\.([a-z0-9]+)$/)?.[1] || '';
  const extType = DECO_RASTER_EXTENSIONS[ext];
  return extType ? { sourceType: extType, isSvg: false, isStl: false } : null;
}

function decoHasSource(deco) {
  return Boolean(deco && deco.sourceData && deco.sourceType);
}

function decoHasHeightmapSource(deco) {
  return decoHasSource(deco) && deco.sourceType !== 'stl';
}

function decoRasterSize(deco) {
  return Math.max(64, Math.min(512, Number(deco?.resolution || 64) * 4));
}

function compactFileName(name) {
  const value = String(name || '').trim();
  return value.length > 90 ? `${value.slice(0, 72)}...${value.slice(-12)}` : value;
}

function resetDecoSource(deco) {
  deco.sourceType = '';
  deco.sourceText = '';
  deco.sourceData = '';
  deco.sourceName = '';
  deco.sourceBytes = 0;
  delete deco.sourceHash;
  delete deco.sourceTriangleCount;
  delete deco.sourcePreviewData;
  delete deco.sourceInteractionPreviewData;
  delete deco.sourceFullBytes;
  deco.enabled = false;
  deco.mode = 'heightmap';
}

function setImportedStlRuntimeData(deco, runtime = {}) {
  Object.defineProperties(deco, {
    sourceTriangleCount: {
      configurable: true,
      writable: true,
      enumerable: false,
      value: Number(runtime.triangleCount || 0),
    },
    sourcePreviewData: {
      configurable: true,
      writable: true,
      enumerable: false,
      value: String(runtime.previewSourceData || ''),
    },
    sourceInteractionPreviewData: {
      configurable: true,
      writable: true,
      enumerable: false,
      value: String(runtime.interactionPreviewSourceData || runtime.previewSourceData || ''),
    },
    sourceFullBytes: {
      configurable: true,
      writable: true,
      enumerable: false,
      value: runtime.fullBytes || deco.sourceFullBytes || null,
    },
  });
  if (runtime.sourceHash) deco.sourceHash = String(runtime.sourceHash);
}

function decoUsesAdaptiveStlPreview(deco) {
  return deco?.sourceType === 'stl'
    && Number(deco.sourceTriangleCount || 0) > MAX_DECO_STL_SCENE_PREVIEW_TRIANGLES;
}

function hasAdaptiveStlPreview() {
  return Object.values(params?.decos || {}).some((deco) => decoUsesAdaptiveStlPreview(deco));
}

function applyDecoHeightmapSource(deco, source) {
  deco.sourceType = source.sourceType;
  deco.sourceText = source.sourceText || '';
  deco.sourceData = source.sourceData || '';
  deco.sourceName = compactFileName(source.sourceName || '');
  deco.sourceBytes = Number(source.sourceBytes || 0);
  deco.mode = 'heightmap';
  deco.enabled = true;
  deco.clipToPanel = true;
}

function importedStlMetricsFromGeometry(geometry) {
  if (!geometry) return null;
  geometry.computeBoundingBox();
  const box = geometry.boundingBox;
  if (!box || box.isEmpty()) return null;
  return importedStlMetricsFromBounds(
    [box.min.x, box.min.y, box.min.z],
    [box.max.x, box.max.y, box.max.z]
  );
}

function importedStlMetricsFromBounds(min, max) {
  if (!Array.isArray(min) || !Array.isArray(max) || min.length < 3 || max.length < 3) return null;
  const dimensions = [max[0] - min[0], max[1] - min[1], max[2] - min[2]];
  if (!dimensions.every((value) => Number.isFinite(value) && value >= 0)) return null;
  let depthAxis = 2;
  dimensions.forEach((value, axis) => {
    if (value < dimensions[depthAxis]) depthAxis = axis;
  });
  const panelAxes = [0, 1, 2].filter((axis) => axis !== depthAxis);
  const width = Math.max(dimensions[panelAxes[0]], 0.001);
  const height = Math.max(dimensions[panelAxes[1]], 0.001);
  return {
    width,
    height,
    depth: Math.max(dimensions[depthAxis], 0),
    depthAxis,
  };
}

function importedStlPreviewFrame(metrics) {
  const depthAxis = Number(metrics?.depthAxis);
  if (depthAxis === 0) {
    return {
      direction: new THREE.Vector3(1, 0.06, 0.08).normalize(),
      up: new THREE.Vector3(0, 0, 1),
    };
  }
  if (depthAxis === 1) {
    return {
      direction: new THREE.Vector3(0.08, 1, 0.06).normalize(),
      up: new THREE.Vector3(0, 0, 1),
    };
  }
  return {
    direction: new THREE.Vector3(0.08, 0.06, 1).normalize(),
    up: new THREE.Vector3(0, 1, 0),
  };
}

function decorTargetSurfaceSize(target = params?.decorActive) {
  const width = Math.max(1, Number(params?.W ?? params?.w ?? 160));
  const height = Math.max(1, Number(params?.H ?? params?.h ?? 220));
  const depth = Math.max(1, Number(params?.D ?? params?.d ?? 160));
  const thickness = Math.max(0, Number(params?.T ?? params?.t ?? 12));
  const overhang = Math.max(0, Number(params?.overhang ?? 30));
  const taper = Number(params?.taperX ?? params?.taper_x ?? 0) || 0;
  const slope = Math.max(5, Math.min(85, Number(params?.slope ?? 45))) * Math.PI / 180;
  const wallHeight = Math.max(1, params?.floor === 'pose' ? height - thickness : height);
  if (target === 'left' || target === 'right') {
    return {
      width: Math.max(1, depth - (2 * thickness)),
      height: Math.hypot(wallHeight, taper),
    };
  }
  if (target === 'roofL' || target === 'roofR') {
    return {
      width: depth + (2 * overhang),
      height: (width / 2 + overhang) / Math.max(Math.cos(slope), 0.08),
    };
  }
  return {
    width: width + Math.max(0, 2 * taper),
    height: wallHeight + ((width / 2) * Math.tan(slope)),
  };
}

function autoPlaceImportedStl(deco, metrics) {
  if (!deco || !metrics) return false;
  const surface = decorTargetSurfaceSize();
  const maxWidth = Math.min(DECO_SIZE_MAX_MM, Math.max(DECO_SIZE_MIN_MM, surface.width * 0.58));
  const maxHeight = Math.min(DECO_SIZE_MAX_MM, Math.max(DECO_SIZE_MIN_MM, surface.height * 0.42));
  const scale = Math.min(maxWidth / metrics.width, maxHeight / metrics.height);
  if (!Number.isFinite(scale) || scale <= 0) return false;
  const roundTenth = (value) => Math.round(value * 10) / 10;
  deco.w = roundTenth(Math.max(DECO_SIZE_MIN_MM, Math.min(DECO_SIZE_MAX_MM, metrics.width * scale)));
  deco.h = roundTenth(Math.max(DECO_SIZE_MIN_MM, Math.min(DECO_SIZE_MAX_MM, metrics.height * scale)));
  const depthLimit = Math.min(20, Math.max(2, Math.min(surface.width, surface.height) * 0.06));
  const scaledDepth = metrics.depth > 0.001 ? metrics.depth * scale : 2;
  deco.depth = roundTenth(Math.max(0.8, Math.min(depthLimit, scaledDepth)));
  deco.posX = 50;
  deco.posY = 50;
  deco.rotation = 0;
  deco.resolution = 256;
  deco.lockProportions = true;
  deco.clipToPanel = false;
  return true;
}

function applyDecoStlSource(deco, source) {
  deco.sourceType = 'stl';
  deco.sourceText = '';
  deco.sourceData = source.sourceData || '';
  deco.sourceName = compactFileName(source.sourceName || '');
  deco.sourceBytes = Number(source.sourceBytes || 0);
  setImportedStlRuntimeData(deco, source);
  deco.mode = 'stl';
  deco.enabled = true;
  autoPlaceImportedStl(deco, source.metrics);
  debugStlLog('state updated from imported STL', {
    target: params?.decorActive,
    sourceName: deco.sourceName,
    sourceBytes: deco.sourceBytes,
    sourceDataChars: deco.sourceData.length,
    mode: deco.mode,
    enabled: deco.enabled,
    w: deco.w,
    h: deco.h,
    depth: deco.depth,
    posX: deco.posX,
    posY: deco.posY,
    rotation: deco.rotation,
    clipToPanel: deco.clipToPanel,
    lockProportions: deco.lockProportions,
  });
}

async function loadDecoFile(file) {
  const kind = decoFileKind(file);
  debugStlLog('file selected for decor import', {
    name: file?.name || '',
    type: file?.type || '',
    size: file?.size || 0,
    detected: kind,
    target: params?.decorActive,
  });
  if (!kind) {
    setDecoStatus(tr('decor_load_supported'), 'warn');
    debugStlLog('file rejected: unsupported decor type', {
      name: file?.name || '',
      type: file?.type || '',
    });
    return false;
  }
  const sourceLimit = kind.isStl ? MAX_DECO_STL_FILE_BYTES : MAX_DECO_FILE_BYTES;
  if (file.size > sourceLimit) {
    setDecoStatus(kind.isStl
      ? tr('decor_stl_limit', {
        size: Math.round(MAX_DECO_STL_FILE_BYTES / (1024 * 1024)),
        triangles: MAX_DECO_STL_TRIANGLES.toLocaleString(locale()),
      })
      : tr('decor_too_large'), 'warn');
    debugStlLog('file rejected: too large', {
      name: file.name,
      size: file.size,
      sizeLimit: sourceLimit,
      isStl: kind.isStl,
    });
    return false;
  }
  setDecoStatus(kind.isStl ? tr('decor_stl_processing') : tr('decor_processing'), 'info');
  const deco = activeDeco();
  try {
    if (kind.isStl) {
      const preview = await buildUploadedStlPreviewAsync(await file.arrayBuffer());
      const {
        geometry,
        metrics,
        triangleCount,
        previewTriangleCount,
        previewSourceData,
        interactionPreviewSourceData,
        fullBytes,
        sourceHash,
      } = preview;
      const diagnostics = stlByteDiagnostics(fullBytes);
      debugStlLog('stl bytes read', {
        name: file.name,
        ...diagnostics,
        triangleCount,
        metrics,
      });
      const sourceData = previewSourceData;
      disposeDecoUploadPreview(true);
      decoUploadPreviewCache = {
        sourceData,
        geometry,
        triangleCount,
        previewTriangleCount,
        metrics,
      };
      applyDecoStlSource(deco, {
        sourceData,
        previewSourceData,
        interactionPreviewSourceData,
        fullBytes,
        sourceHash,
        sourceName: file.name,
        sourceBytes: file.size,
        triangleCount,
        metrics,
      });
      fitViewerOnNextRender = true;
      lastMeshReportSnapshot = null;
      localStorage.removeItem(MESH_REPORT_STORAGE_KEY);
      setDecoStatus(tr(triangleCount > previewTriangleCount
        ? 'decor_stl_loaded_adaptive'
        : 'decor_stl_loaded', {
        preview: previewTriangleCount.toLocaleString(locale()),
        triangles: triangleCount.toLocaleString(locale()),
      }), 'ok');
    } else if (kind.isSvg) {
      const svgText = assertSafeSvgText(await file.text());
      const sourceData = await rasterizeSvgToPngBase64(svgText, decoRasterSize(deco));
      applyDecoHeightmapSource(deco, {
        sourceType: 'svg',
        sourceText: svgText,
        sourceData,
        sourceName: file.name,
        sourceBytes: file.size,
      });
      setDecoStatus(tr('decor_svg_heightmap'), 'ok');
    } else {
      const sourceData = await rasterizeImageFileToPngBase64(file);
      applyDecoHeightmapSource(deco, {
        sourceType: 'png',
        sourceData,
        sourceName: file.name,
        sourceBytes: file.size,
      });
      setDecoStatus(tr('decor_image_heightmap'), 'ok');
    }
    render({ coarseStl: kind.isStl });
    if (kind.isStl) {
      reportActiveStlExportStatus('after decor import');
    }
    debugStlLog('render requested after decor import', {
      target: params?.decorActive,
      sourceType: activeDeco()?.sourceType,
      enabled: activeDeco()?.enabled,
    });
    return true;
  } catch (err) {
    console.error(err);
    debugStlLog('decor import failed', {
      name: file?.name || '',
      isStl: kind.isStl,
      error: err?.message || String(err),
    });
    const triangleLimit = kind.isStl && err?.message === 'stl_triangle_limit';
    setDecoStatus(triangleLimit
      ? tr('decor_stl_limit', {
        size: Math.round(MAX_DECO_STL_FILE_BYTES / (1024 * 1024)),
        triangles: MAX_DECO_STL_TRIANGLES.toLocaleString(locale()),
      })
      : tr(kind.isStl ? 'decor_stl_failed' : 'decor_heightmap_failed', { error: err?.message || err }), triangleLimit ? 'warn' : 'error');
    return false;
  }
}

function phpUrl(path = '/') {
  const url = new URL(path, PHP_BASE);
  if (!url.pathname.startsWith('/api/')) {
    url.searchParams.set('lang', currentLang());
  }
  return url.toString();
}

function clientLogAllowed() {
  const now = Date.now();
  clientLogTimestamps = clientLogTimestamps.filter((timestamp) => now - timestamp < CLIENT_LOG_WINDOW_MS);
  if (clientLogTimestamps.length >= CLIENT_LOG_LIMIT) return false;
  clientLogTimestamps.push(now);
  return true;
}

function shortClientText(value, fallback = '') {
  const text = String(value || fallback);
  return text.length > 500 ? `${text.slice(0, 500)}...` : text;
}

function clientErrorContext(error) {
  return {
    name: shortClientText(error?.name || 'Error', 'Error'),
    message: shortClientText(error?.message || error, 'Client error'),
    stack: shortClientText(error?.stack || ''),
    app_version: APP_BUILD_ID,
    screen: activeTab,
    browser: shortClientText(navigator.userAgent || ''),
    url: shortClientText(window.location.pathname || ''),
  };
}

function sendClientLog(level, eventCode, message, context = {}) {
  if (!clientLogAllowed()) return;
  const headers = { 'Content-Type': 'application/json' };
  fetch(phpUrl('/api/client-log'), {
    method: 'POST',
    headers,
    credentials: 'include',
    body: JSON.stringify({
      level,
      event_code: eventCode,
      message: shortClientText(message, 'Client log'),
      context,
    }),
    keepalive: true,
  }).catch(() => {});
}

function clientRuntimeEventCode(event) {
  const source = `${event?.message || ''} ${event?.filename || ''}`.toLowerCase();
  return source.includes('wasm') || source.includes('webassembly') ? 'wasm_runtime_error' : 'client_runtime_error';
}

window.addEventListener('error', (event) => {
  const error = event.error || new Error(event.message || 'Client runtime error');
  sendClientLog('error', clientRuntimeEventCode(event), error.message || event.message, {
    ...clientErrorContext(error),
    filename: shortClientText(event.filename || ''),
    line: Number.isFinite(event.lineno) ? event.lineno : null,
    column: Number.isFinite(event.colno) ? event.colno : null,
  });
});

window.addEventListener('unhandledrejection', (event) => {
  const reason = event.reason instanceof Error ? event.reason : new Error(String(event.reason || 'Unhandled rejection'));
  sendClientLog('error', 'client_unhandled_rejection', reason.message, clientErrorContext(reason));
});

function rasterizeSvgToPngBase64(svgText, size = 256) {
  return new Promise((resolve, reject) => {
    const blob = new Blob([svgText], { type: 'image/svg+xml' });
    const url = URL.createObjectURL(blob);
    const img = new Image();
    img.onload = () => {
      try {
        const canvas = document.createElement('canvas');
        canvas.width = size;
        canvas.height = size;
        const ctx = canvas.getContext('2d');
        ctx.clearRect(0, 0, size, size);
        ctx.fillStyle = 'black';
        ctx.fillRect(0, 0, size, size);
        const iw = img.naturalWidth || size;
        const ih = img.naturalHeight || size;
        const scale = Math.min(size / iw, size / ih);
        const w = iw * scale;
        const h = ih * scale;
        ctx.drawImage(img, (size - w) / 2, (size - h) / 2, w, h);
        const png = canvas.toDataURL('image/png');
        URL.revokeObjectURL(url);
        resolve(dataUrlBytes(png));
      } catch (err) {
        URL.revokeObjectURL(url);
        reject(err);
      }
    };
    img.onerror = () => {
      URL.revokeObjectURL(url);
      reject(new Error('SVG rasterization failed'));
    };
    img.src = url;
  });
}

function rasterizeImageFileToPngBase64(file, maxSide = 1024) {
  return new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file);
    const img = new Image();
    img.onload = () => {
      try {
        const iw = img.naturalWidth || img.width || 0;
        const ih = img.naturalHeight || img.height || 0;
        if (iw < 2 || ih < 2) throw new Error('image_too_small');
        const scale = Math.min(1, maxSide / iw, maxSide / ih);
        const w = Math.max(2, Math.round(iw * scale));
        const h = Math.max(2, Math.round(ih * scale));
        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext('2d');
        ctx.clearRect(0, 0, w, h);
        ctx.fillStyle = 'black';
        ctx.fillRect(0, 0, w, h);
        ctx.drawImage(img, 0, 0, w, h);
        const png = canvas.toDataURL('image/png');
        URL.revokeObjectURL(url);
        resolve(dataUrlBytes(png));
      } catch (err) {
        URL.revokeObjectURL(url);
        reject(err);
      }
    };
    img.onerror = () => {
      URL.revokeObjectURL(url);
      reject(new Error('image_decode_failed'));
    };
    img.src = url;
  });
}

function assertSafeSvgText(svgText) {
  const raw = String(svgText || '');
  if (!raw.trim()) throw new Error('svg_empty');
  if (raw.length > MAX_DECO_FILE_BYTES) throw new Error('svg_too_large');
  const lowered = raw.toLowerCase();
  if (/<!doctype|<!entity|<\?xml-stylesheet/i.test(raw)) throw new Error('svg_external_markup');
  if (/@import|url\s*\(/i.test(raw)) throw new Error('svg_external_style');
  if (/\s(?:href|xlink:href)\s*=\s*["']?\s*(?:https?:|data:|javascript:|file:)/i.test(raw)) {
    throw new Error('svg_external_reference');
  }
  if (/\son[a-z0-9_-]+\s*=/i.test(raw)) throw new Error('svg_inline_event');
  const forbiddenTag = FORBIDDEN_SVG_TAGS.find((tag) => lowered.includes(`<${tag.toLowerCase()}`));
  if (forbiddenTag) throw new Error(`svg_forbidden_${forbiddenTag.toLowerCase()}`);

  const parser = new DOMParser();
  const doc = parser.parseFromString(raw, 'image/svg+xml');
  if (doc.querySelector('parsererror')) throw new Error('svg_invalid');
  const svg = doc.documentElement;
  if (!svg || svg.tagName.toLowerCase() !== 'svg') throw new Error('svg_root_missing');
  if (FORBIDDEN_SVG_TAGS.some((tag) => svg.querySelector(tag))) throw new Error('svg_forbidden_tag');
  if (Array.from(svg.querySelectorAll('*')).some((node) => Array.from(node.attributes || []).some((attr) => {
    const name = attr.name.toLowerCase();
    const value = attr.value.trim().toLowerCase();
    return name.startsWith('on')
      || ((name === 'href' || name === 'xlink:href') && /^(https?:|data:|javascript:|file:)/.test(value));
  }))) {
    throw new Error('svg_unsafe_attribute');
  }
  return new XMLSerializer().serializeToString(svg);
}

function setExportStatus(message, tone = 'info') {
  let status = root.querySelector('#export-status');
  const activePanel = root.querySelector('.control-section.active');
  const activeModal = root.querySelector('.account-modal.is-open');
  const buttons = activeModal?.querySelector('.download-groups')
    || activePanel?.querySelector('.download-groups')
    || activePanel?.querySelector('.buttons')
    || root.querySelector('[data-action="export-house"]')?.closest('.buttons');
  if (!status && buttons) {
    status = document.createElement('div');
    status.id = 'export-status';
    status.setAttribute('role', 'status');
    status.setAttribute('aria-live', 'polite');
    buttons.after(status);
  }
  if (!status) return;
  status.setAttribute('role', tone === 'error' ? 'alert' : 'status');
  status.setAttribute('aria-live', tone === 'error' ? 'assertive' : 'polite');
  status.className = `export-status ${tone}`;
  status.textContent = message;
}

function setDecoStatus(message, tone = 'info') {
  const status = root.querySelector('[data-deco-status]');
  if (status) {
    status.dataset.tone = tone;
    status.textContent = message;
  }
  setExportStatus(message, tone);
}

function diagnosticParamsSnapshot(source) {
  const copy = JSON.parse(JSON.stringify(source || {}));
  if (!copy.decos || typeof copy.decos !== 'object') return copy;
  Object.values(copy.decos).forEach((deco) => {
    if (!deco || typeof deco !== 'object') return;
    if (deco.sourceData) {
      deco.sourceData = `[omitted ${String(deco.sourceType || 'source')}]`;
    }
    if (deco.sourceText && String(deco.sourceText).length > 8000) {
      deco.sourceText = `${String(deco.sourceText).slice(0, 8000)}...`;
    }
  });
  return copy;
}

async function apiRequest(path, options = {}) {
  const headers = {
    'Content-Type': 'application/json',
    ...(options.headers || {}),
  };

  const response = await fetch(phpUrl(path), {
    credentials: 'include',
    ...options,
    headers,
  });
  const payload = await response.json().catch(() => ({}));
  if (!response.ok || payload.ok === false) {
    throw new ApiError(payload.error || `api_${response.status}`, payload, response.status);
  }
  return payload;
}

const DECO_LIBRARY_ALL_TRIANGLES = 0;
const DECO_LIBRARY_EDGE_VERTEX_LIMIT = 180000;
const DECO_LIBRARY_DEFAULT_VIEW = 'iso';
const DECO_LIBRARY_VIEW_UP = new THREE.Vector3(0, 1, 0);
const DECO_LIBRARY_ROTATE_DAMPING = 0.18;
const DECO_LIBRARY_ROTATE_SPEED = 0.0048;
const DECO_LIBRARY_PAN_SPEED = 0.95;
const DECO_LIBRARY_MAX_VERTICAL_DOT = 0.965;
const DECO_LIBRARY_VIEW_DIRECTIONS = {
  iso: new THREE.Vector3(0.7, -0.95, 1.45).normalize(),
  front: new THREE.Vector3(0, -0.02, 1).normalize(),
  top: new THREE.Vector3(0, 1, 0.02).normalize(),
  side: new THREE.Vector3(1, -0.02, 0).normalize(),
};

function decorLibraryTriangleReadStep(triangleCount, maxTriangles) {
  const limit = Number(maxTriangles);
  if (!Number.isFinite(limit) || limit <= 0 || limit >= triangleCount) return 1;
  return Math.max(1, Math.ceil(triangleCount / Math.max(1, limit)));
}

function parseDecorLibraryBinaryStl(bytes, maxTriangles = DECO_LIBRARY_ALL_TRIANGLES) {
  if (bytes.byteLength < 84) return [];
  const view = new DataView(bytes);
  const triCount = view.getUint32(80, true);
  const expected = 84 + (triCount * 50);
  if (triCount <= 0 || expected > bytes.byteLength) return [];
  const step = decorLibraryTriangleReadStep(triCount, maxTriangles);
  const triangles = [];
  for (let i = 0; i < triCount; i += step) {
    const base = 84 + (i * 50) + 12;
    const tri = [];
    for (let v = 0; v < 3; v += 1) {
      const offset = base + (v * 12);
      tri.push([
        view.getFloat32(offset, true),
        view.getFloat32(offset + 4, true),
        view.getFloat32(offset + 8, true),
      ]);
    }
    triangles.push(tri);
  }
  return triangles;
}

function parseDecorLibraryAsciiStl(bytes, maxTriangles = DECO_LIBRARY_ALL_TRIANGLES) {
  const text = new TextDecoder('utf-8', { fatal: false }).decode(bytes);
  const matches = [...text.matchAll(/vertex\s+([-+0-9.eE]+)\s+([-+0-9.eE]+)\s+([-+0-9.eE]+)/gi)];
  const triCount = Math.floor(matches.length / 3);
  if (triCount <= 0) return [];
  const step = decorLibraryTriangleReadStep(triCount, maxTriangles);
  const triangles = [];
  for (let i = 0; i < triCount; i += step) {
    const tri = [];
    for (let v = 0; v < 3; v += 1) {
      const row = matches[(i * 3) + v];
      if (!row) break;
      tri.push([Number(row[1]) || 0, Number(row[2]) || 0, Number(row[3]) || 0]);
    }
    if (tri.length === 3) triangles.push(tri);
  }
  return triangles;
}

function parseDecorLibraryStlBytes(bytes, maxTriangles = DECO_LIBRARY_ALL_TRIANGLES) {
  const buffer = bytes instanceof ArrayBuffer ? bytes : bytes.buffer;
  const binary = parseDecorLibraryBinaryStl(buffer, maxTriangles);
  if (binary.length) return binary;
  return parseDecorLibraryAsciiStl(buffer, maxTriangles);
}

function buildLibraryPreviewGeometry(triangles = []) {
  const positions = [];
  triangles.forEach((tri) => {
    if (!Array.isArray(tri) || tri.length < 3) return;
    tri.slice(0, 3).forEach((point) => {
      if (!Array.isArray(point) || point.length < 3) return;
      positions.push(Number(point[0]) || 0, Number(point[1]) || 0, Number(point[2]) || 0);
    });
  });
  if (positions.length < 9) return null;
  const geometry = new THREE.BufferGeometry();
  geometry.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3));
  geometry.computeVertexNormals();
  return geometry;
}

function createStlBoundsTracker() {
  return {
    min: [Infinity, Infinity, Infinity],
    max: [-Infinity, -Infinity, -Infinity],
    extremeTriangles: [-1, -1, -1, -1, -1, -1],
  };
}

function updateStlBoundsTracker(bounds, x, y, z, triangleIndex) {
  [x, y, z].forEach((value, axis) => {
    if (!Number.isFinite(value)) throw new Error('stl_non_finite');
    if (value < bounds.min[axis]) {
      bounds.min[axis] = value;
      bounds.extremeTriangles[axis] = triangleIndex;
    }
    if (value > bounds.max[axis]) {
      bounds.max[axis] = value;
      bounds.extremeTriangles[axis + 3] = triangleIndex;
    }
  });
}

function stlPreviewTriangleIndices(triangleCount, maxTriangles, requiredIndices = []) {
  const count = Math.min(triangleCount, Math.max(1, Number(maxTriangles) || triangleCount));
  const indices = new Int32Array(count);
  for (let i = 0; i < count; i += 1) {
    indices[i] = Math.min(triangleCount - 1, Math.floor((i * triangleCount) / count));
  }
  let replaceAt = indices.length - 1;
  requiredIndices.forEach((index) => {
    if (replaceAt < 0 || index < 0 || index >= triangleCount) return;
    indices[replaceAt] = index;
    replaceAt -= 1;
  });
  indices.sort();
  const unique = [];
  let previous = -1;
  indices.forEach((index) => {
    if (index === previous) return;
    unique.push(index);
    previous = index;
  });
  return unique;
}

function geometryFromStlPreviewPositions(positions, normals = null) {
  if (!(positions instanceof Float32Array) || positions.length < 9) return null;
  const geometry = new THREE.BufferGeometry();
  geometry.setAttribute('position', new THREE.BufferAttribute(positions, 3));
  if (normals instanceof Float32Array && normals.length === positions.length) {
    geometry.setAttribute('normal', new THREE.BufferAttribute(normals, 3));
  } else {
    geometry.computeVertexNormals();
  }
  return geometry;
}

function parseUploadedBinaryStlPreview(bytes, maxPreviewTriangles) {
  if (bytes.byteLength < 84) return null;
  const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
  const triangleCount = view.getUint32(80, true);
  const expectedBytes = 84 + (triangleCount * 50);
  if (triangleCount <= 0 || expectedBytes > bytes.byteLength) return null;
  if (triangleCount > MAX_DECO_STL_TRIANGLES) throw new Error('stl_triangle_limit');

  const bounds = createStlBoundsTracker();
  for (let triangleIndex = 0; triangleIndex < triangleCount; triangleIndex += 1) {
    const base = 84 + (triangleIndex * 50) + 12;
    for (let vertex = 0; vertex < 3; vertex += 1) {
      const offset = base + (vertex * 12);
      updateStlBoundsTracker(
        bounds,
        view.getFloat32(offset, true),
        view.getFloat32(offset + 4, true),
        view.getFloat32(offset + 8, true),
        triangleIndex
      );
    }
  }

  const indices = stlPreviewTriangleIndices(
    triangleCount,
    maxPreviewTriangles,
    bounds.extremeTriangles
  );
  const positions = new Float32Array(indices.length * 9);
  indices.forEach((triangleIndex, previewIndex) => {
    const base = 84 + (triangleIndex * 50) + 12;
    for (let coordinate = 0; coordinate < 9; coordinate += 1) {
      positions[(previewIndex * 9) + coordinate] = view.getFloat32(base + (coordinate * 4), true);
    }
  });
  return { triangleCount, positions, bounds };
}

function asciiStlVertexRegex() {
  return /vertex\s+([-+0-9.eE]+)\s+([-+0-9.eE]+)\s+([-+0-9.eE]+)/gi;
}

function parseUploadedAsciiStlPreview(bytes, maxPreviewTriangles) {
  const text = new TextDecoder('utf-8', { fatal: false }).decode(bytes);
  const bounds = createStlBoundsTracker();
  const regex = asciiStlVertexRegex();
  const triangle = new Float64Array(9);
  let coordinate = 0;
  let triangleCount = 0;
  let match;
  while ((match = regex.exec(text)) !== null) {
    triangle[coordinate] = Number(match[1]);
    triangle[coordinate + 1] = Number(match[2]);
    triangle[coordinate + 2] = Number(match[3]);
    coordinate += 3;
    if (coordinate < 9) continue;
    for (let vertex = 0; vertex < 3; vertex += 1) {
      const offset = vertex * 3;
      updateStlBoundsTracker(
        bounds,
        triangle[offset],
        triangle[offset + 1],
        triangle[offset + 2],
        triangleCount
      );
    }
    triangleCount += 1;
    coordinate = 0;
  }
  if (triangleCount <= 0) return null;
  if (triangleCount > MAX_DECO_STL_TRIANGLES) throw new Error('stl_triangle_limit');

  const indices = stlPreviewTriangleIndices(
    triangleCount,
    maxPreviewTriangles,
    bounds.extremeTriangles
  );
  const positions = new Float32Array(indices.length * 9);
  regex.lastIndex = 0;
  coordinate = 0;
  triangleCount = 0;
  let selectedSlot = 0;
  while ((match = regex.exec(text)) !== null) {
    triangle[coordinate] = Number(match[1]);
    triangle[coordinate + 1] = Number(match[2]);
    triangle[coordinate + 2] = Number(match[3]);
    coordinate += 3;
    if (coordinate < 9) continue;
    if (triangleCount === indices[selectedSlot]) {
      positions.set(triangle, selectedSlot * 9);
      selectedSlot += 1;
    }
    triangleCount += 1;
    coordinate = 0;
  }
  return { triangleCount, positions, bounds };
}

function binaryStlFromPreviewPositions(positions, maxTriangles) {
  const sourceTriangleCount = Math.floor((positions?.length || 0) / 9);
  if (sourceTriangleCount <= 0) return new Uint8Array();
  const indices = stlPreviewTriangleIndices(sourceTriangleCount, maxTriangles);
  const buffer = new ArrayBuffer(84 + (indices.length * 50));
  const bytes = new Uint8Array(buffer);
  const view = new DataView(buffer);
  new TextEncoder().encodeInto('Nichoir optimized local STL preview', bytes.subarray(0, 80));
  view.setUint32(80, indices.length, true);
  indices.forEach((sourceIndex, outputIndex) => {
    const base = 84 + (outputIndex * 50);
    for (let coordinate = 0; coordinate < 9; coordinate += 1) {
      view.setFloat32(base + 12 + (coordinate * 4), positions[(sourceIndex * 9) + coordinate], true);
    }
  });
  return bytes;
}

function buildUploadedStlPreview(bytes, maxPreviewTriangles = MAX_DECO_STL_UPLOAD_PREVIEW_TRIANGLES) {
  const source = bytes instanceof Uint8Array ? bytes : new Uint8Array(bytes);
  const parsed = parseUploadedBinaryStlPreview(source, maxPreviewTriangles)
    || parseUploadedAsciiStlPreview(source, maxPreviewTriangles);
  if (!parsed) throw new Error('stl_geometry_invalid');
  const metrics = importedStlMetricsFromBounds(parsed.bounds.min, parsed.bounds.max);
  const geometry = geometryFromStlPreviewPositions(parsed.positions);
  if (!geometry || !metrics) {
    geometry?.dispose?.();
    throw new Error('stl_geometry_invalid');
  }
  const previewBytes = binaryStlFromPreviewPositions(
    parsed.positions,
    MAX_DECO_STL_SCENE_PREVIEW_TRIANGLES
  );
  const interactionPreviewBytes = binaryStlFromPreviewPositions(
    parsed.positions,
    MAX_DECO_STL_INTERACTION_PREVIEW_TRIANGLES
  );
  return {
    geometry,
    metrics,
    triangleCount: parsed.triangleCount,
    previewTriangleCount: Math.floor(parsed.positions.length / 9),
    previewSourceData: bytesToBase64(previewBytes),
    interactionPreviewSourceData: bytesToBase64(interactionPreviewBytes),
  };
}

function rejectStlPreviewWorkerRequests(error) {
  stlPreviewWorkerRequests.forEach(({ reject }) => reject(error));
  stlPreviewWorkerRequests.clear();
}

function ensureStlPreviewWorker() {
  if (stlPreviewWorker) return stlPreviewWorker;
  if (typeof Worker !== 'function') return null;
  stlPreviewWorker = new Worker(
    new URL(`./stl-preview-worker.js?v=${APP_BUILD_ID}`, import.meta.url)
  );
  stlPreviewWorker.addEventListener('message', (event) => {
    const request = stlPreviewWorkerRequests.get(event.data?.id);
    if (!request) return;
    stlPreviewWorkerRequests.delete(event.data.id);
    if (!event.data.ok) {
      request.reject(new Error(event.data.error || 'stl_worker_failed'));
      return;
    }
    request.resolve(event.data);
  });
  stlPreviewWorker.addEventListener('error', (event) => {
    rejectStlPreviewWorkerRequests(new Error(event.message || 'stl_worker_failed'));
    stlPreviewWorker?.terminate();
    stlPreviewWorker = null;
  });
  return stlPreviewWorker;
}

async function sha256ArrayBufferHex(buffer) {
  if (!window.crypto?.subtle) return '';
  const digest = await window.crypto.subtle.digest('SHA-256', buffer);
  return Array.from(new Uint8Array(digest))
    .map((byte) => byte.toString(16).padStart(2, '0'))
    .join('');
}

async function buildUploadedStlPreviewAsync(buffer) {
  if (!(buffer instanceof ArrayBuffer) || !buffer.byteLength) throw new Error('stl_empty');
  const worker = ensureStlPreviewWorker();
  if (!worker) {
    const fullBytes = new Uint8Array(buffer);
    const preview = buildUploadedStlPreview(fullBytes);
    return {
      ...preview,
      fullBytes,
      sourceHash: await sha256ArrayBufferHex(buffer),
    };
  }

  const id = ++stlPreviewWorkerRequestId;
  const resultPromise = new Promise((resolve, reject) => {
    stlPreviewWorkerRequests.set(id, { resolve, reject });
  });
  worker.postMessage({
    id,
    buffer,
    maxTriangles: MAX_DECO_STL_TRIANGLES,
    uploadPreviewTriangles: MAX_DECO_STL_UPLOAD_PREVIEW_TRIANGLES,
    scenePreviewTriangles: MAX_DECO_STL_SCENE_PREVIEW_TRIANGLES,
    interactionPreviewTriangles: MAX_DECO_STL_INTERACTION_PREVIEW_TRIANGLES,
  }, [buffer]);
  const result = await resultPromise;
  const positions = new Float32Array(result.positionsBuffer);
  const normals = new Float32Array(result.normalsBuffer);
  const geometry = geometryFromStlPreviewPositions(positions, normals);
  const metrics = importedStlMetricsFromBounds(result.min, result.max);
  if (!geometry || !metrics) {
    geometry?.dispose?.();
    throw new Error('stl_geometry_invalid');
  }
  return {
    geometry,
    metrics,
    triangleCount: Number(result.triangleCount || 0),
    previewTriangleCount: Number(result.previewTriangleCount || 0),
    previewSourceData: bytesToBase64(new Uint8Array(result.previewBuffer)),
    interactionPreviewSourceData: bytesToBase64(new Uint8Array(result.interactionPreviewBuffer)),
    fullBytes: new Uint8Array(result.fullBuffer),
    sourceHash: String(result.sourceHash || ''),
  };
}

function decorLibraryButton(label, title, onClick, iconName = '') {
  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'tool-button';
  button.innerHTML = iconName ? iconLabel(iconName, label) : escapeHtml(label);
  button.title = title;
  button.setAttribute('aria-label', title);
  button.addEventListener('click', onClick);
  return button;
}

function createDecorLibraryViewerToolbar(controller) {
  const toolbar = document.createElement('div');
  toolbar.className = 'deco-library-viewer-toolbar';
  toolbar.setAttribute('aria-label', tr('decor_library_preview_title'));

  const viewGroup = document.createElement('div');
  viewGroup.className = 'deco-library-viewer-toolbar-group';
  const viewButtons = new Map();
  [
    ['iso', tr('decor_library_view_iso')],
    ['front', tr('decor_library_view_front')],
    ['top', tr('decor_library_view_top')],
    ['side', tr('decor_library_view_side')],
  ].forEach(([view, label]) => {
    const viewIcons = { iso: 'cube', front: 'door', top: 'panels', side: 'dimensions' };
    const button = decorLibraryButton(label, label, () => controller.setView(view), viewIcons[view]);
    viewButtons.set(view, button);
    viewGroup.appendChild(button);
  });

  const modeGroup = document.createElement('div');
  modeGroup.className = 'deco-library-viewer-toolbar-group';
  const modeButtons = new Map();
  [
    ['rotate', tr('decor_library_rotate')],
    ['horizon', tr('decor_library_horizon')],
    ['pan', tr('decor_library_move')],
  ].forEach(([mode, label]) => {
    const modeIcons = { rotate: 'rotate', horizon: 'fit', pan: 'move' };
    const button = decorLibraryButton(label, label, () => controller.setMode(mode), modeIcons[mode]);
    modeButtons.set(mode, button);
    modeGroup.appendChild(button);
  });

  const zoomGroup = document.createElement('div');
  zoomGroup.className = 'deco-library-viewer-toolbar-group';
  zoomGroup.appendChild(decorLibraryButton(tr('decor_library_zoom_in'), tr('decor_library_zoom_in'), () => controller.zoom(0.84), 'zoomIn'));
  zoomGroup.appendChild(decorLibraryButton(tr('decor_library_zoom_out'), tr('decor_library_zoom_out'), () => controller.zoom(1.16), 'zoomOut'));

  const actionGroup = document.createElement('div');
  actionGroup.className = 'deco-library-viewer-toolbar-group';
  actionGroup.appendChild(decorLibraryButton(tr('decor_library_fit'), tr('decor_library_fit'), () => controller.fit(), 'fit'));
  actionGroup.appendChild(decorLibraryButton(tr('decor_library_reset'), tr('decor_library_reset'), () => controller.reset(), 'reset'));

  toolbar.append(viewGroup, modeGroup, zoomGroup, actionGroup);
  controller.onStateChange((state) => {
    viewButtons.forEach((button, view) => button.setAttribute('aria-pressed', state.view === view ? 'true' : 'false'));
    modeButtons.forEach((button, mode) => button.setAttribute('aria-pressed', state.mode === mode ? 'true' : 'false'));
  });
  controller.emitState();
  return toolbar;
}

function decorViewerFitDistance(camera, width, height, radius, padding = 1.28) {
  const verticalFov = THREE.MathUtils.degToRad(camera.fov);
  const horizontalFov = 2 * Math.atan(Math.tan(verticalFov / 2) * Math.max(width / Math.max(height, 1), 0.1));
  const limitingFov = Math.max(THREE.MathUtils.degToRad(8), Math.min(verticalFov, horizontalFov));
  return (Math.max(radius, 0.001) / Math.sin(limitingFov / 2)) * padding;
}

function renderDecorLibraryStlGeometry(target, geometry, options = {}) {
  if (!geometry) {
    target.textContent = tr('decor_library_error_preview');
    target.classList.add('deco-library-stl-error');
    return null;
  }
  target.textContent = '';
  target.classList.remove('deco-library-stl-error');
  target.classList.toggle('has-viewer-controls', Boolean(options.controls));
  const width = Math.max(options.minWidth || 64, target.clientWidth || options.width || 72);
  const height = Math.max(options.minHeight || 64, target.clientHeight || options.height || 72);
  const scene = new THREE.Scene();
  scene.background = new THREE.Color(options.background || '#eef1f4');
  const camera = new THREE.PerspectiveCamera(42, width / height, 0.1, 100000);
  const viewerUp = options.cameraUp?.clone?.().normalize?.() || DECO_LIBRARY_VIEW_UP.clone();
  const defaultCameraDirection = options.initialCameraDirection?.clone?.().normalize?.()
    || DECO_LIBRARY_VIEW_DIRECTIONS[DECO_LIBRARY_DEFAULT_VIEW].clone();
  camera.up.copy(viewerUp);
  const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: false });
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
  renderer.setSize(width, height);
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.toneMapping = THREE.ACESFilmicToneMapping;
  renderer.toneMappingExposure = 0.98;
  renderer.shadowMap.enabled = true;
  renderer.shadowMap.type = THREE.PCFSoftShadowMap;
  renderer.domElement.tabIndex = 0;
  renderer.domElement.setAttribute('aria-label', tr('decor_library_preview_title'));
  renderer.domElement.setAttribute('title', `${tr('decor_library_rotate')} / ${tr('decor_library_move')}`);
  let canvasHost = target;
  let shell = null;
  if (options.controls) {
    shell = document.createElement('div');
    shell.className = 'deco-library-viewer-shell';
    canvasHost = document.createElement('div');
    canvasHost.className = 'deco-library-viewer-stage';
    shell.appendChild(canvasHost);
    target.appendChild(shell);
  }
  canvasHost.appendChild(renderer.domElement);

  scene.add(new THREE.HemisphereLight(0xffffff, 0x344054, 1.05));
  const key = new THREE.DirectionalLight(0xffffff, 1.8);
  key.position.set(3, 4, 5);
  key.castShadow = true;
  key.shadow.mapSize.set(1024, 1024);
  scene.add(key);
  const fill = new THREE.DirectionalLight(0x9fc5ff, 0.55);
  fill.position.set(-4, 2, -3);
  scene.add(fill);
  const rim = new THREE.DirectionalLight(0xffc783, 0.4);
  rim.position.set(2, -2, -4);
  scene.add(rim);

  const material = new THREE.MeshStandardMaterial({
    color: options.color || 0xc87522,
    roughness: 0.4,
    metalness: 0.02,
    emissive: options.emissive || 0x1f0b02,
    emissiveIntensity: 0.045,
    side: THREE.DoubleSide,
  });
  const mesh = new THREE.Mesh(geometry, material);
  mesh.castShadow = true;
  mesh.receiveShadow = true;
  const group = new THREE.Group();
  group.add(mesh);
  const ownedResources = [material];
  const vertexCount = geometry.getAttribute('position')?.count || 0;
  if (options.showEdges !== false && vertexCount <= DECO_LIBRARY_EDGE_VERTEX_LIMIT) {
    const edgeGeometry = new THREE.EdgesGeometry(geometry, 28);
    const edgeMaterial = new THREE.LineBasicMaterial({ color: 0x4b2b12, transparent: true, opacity: 0.28 });
    const edges = new THREE.LineSegments(
      edgeGeometry,
      edgeMaterial
    );
    group.add(edges);
    ownedResources.push(edgeGeometry, edgeMaterial);
  }
  scene.add(group);

  const box = new THREE.Box3().setFromObject(group);
  const center = box.getCenter(new THREE.Vector3());
  const size = box.getSize(new THREE.Vector3());
  const radius = Math.max(size.length() / 2, 0.5);
  group.position.sub(center);
  const baseDistance = decorViewerFitDistance(camera, width, height, radius, options.fitPadding || 1.28);
  const minDistance = radius * 0.55;
  const maxDistance = radius * 18;

  const gridSize = Math.max(radius * 3.2, 10);
  const groundY = -(size.y / 2) - Math.max(radius * 0.025, 0.02);
  const grid = new THREE.GridHelper(gridSize, 16, 0x8492a6, 0xb6c0cc);
  grid.position.y = groundY;
  grid.material.transparent = true;
  grid.material.opacity = 0.3;
  scene.add(grid);
  ownedResources.push(grid.geometry, grid.material);

  const shadowGeometry = new THREE.PlaneGeometry(gridSize, gridSize);
  const shadowMaterial = new THREE.ShadowMaterial({ color: 0x1f2937, opacity: 0.2 });
  const shadowPlane = new THREE.Mesh(shadowGeometry, shadowMaterial);
  shadowPlane.rotation.x = -Math.PI / 2;
  shadowPlane.position.y = groundY - 0.002;
  shadowPlane.receiveShadow = true;
  scene.add(shadowPlane);
  ownedResources.push(shadowGeometry, shadowMaterial);

  const shadowExtent = radius * 2.2;
  key.shadow.camera.left = -shadowExtent;
  key.shadow.camera.right = shadowExtent;
  key.shadow.camera.top = shadowExtent;
  key.shadow.camera.bottom = -shadowExtent;
  key.shadow.camera.near = 0.01;
  key.shadow.camera.far = radius * 12;
  key.shadow.camera.updateProjectionMatrix();
  let targetDistance = baseDistance;
  let renderedDistance = baseDistance;
  let activeView = options.initialCameraDirection ? 'source' : DECO_LIBRARY_DEFAULT_VIEW;
  let interactionMode = 'rotate';
  const targetCameraDir = defaultCameraDirection.clone();
  const renderedCameraDir = targetCameraDir.clone();
  const targetPanOffset = new THREE.Vector3();
  const renderedPanOffset = new THREE.Vector3();
  const stateListeners = new Set();
  let animationFrame = 0;
  const emitState = () => stateListeners.forEach((listener) => listener({ view: activeView, mode: interactionMode }));
  const renderNow = () => {
    camera.up.copy(viewerUp);
    camera.position.copy(renderedCameraDir).multiplyScalar(renderedDistance).add(renderedPanOffset);
    camera.lookAt(renderedPanOffset);
    renderer.render(scene, camera);
  };
  const settleRenderTargets = () => {
    renderedCameraDir.copy(targetCameraDir);
    renderedPanOffset.copy(targetPanOffset);
    renderedDistance = targetDistance;
  };
  const animateRender = () => {
    animationFrame = 0;
    renderedCameraDir.lerp(targetCameraDir, DECO_LIBRARY_ROTATE_DAMPING).normalize();
    renderedPanOffset.lerp(targetPanOffset, DECO_LIBRARY_ROTATE_DAMPING);
    renderedDistance += (targetDistance - renderedDistance) * DECO_LIBRARY_ROTATE_DAMPING;
    renderNow();
    const settled =
      renderedCameraDir.angleTo(targetCameraDir) < 0.001 &&
      renderedPanOffset.distanceToSquared(targetPanOffset) < Math.max(radius * radius * 0.000001, 0.000001) &&
      Math.abs(renderedDistance - targetDistance) < Math.max(radius * 0.001, 0.001);
    if (!settled) {
      animationFrame = window.requestAnimationFrame(animateRender);
    } else {
      settleRenderTargets();
      renderNow();
    }
  };
  const render = (immediate = false) => {
    if (immediate) {
      if (animationFrame) {
        window.cancelAnimationFrame(animationFrame);
        animationFrame = 0;
      }
      settleRenderTargets();
      renderNow();
      return;
    }
    if (!animationFrame) animationFrame = window.requestAnimationFrame(animateRender);
  };
  const orbitCamera = (dx, dy) => {
    const yaw = -dx * DECO_LIBRARY_ROTATE_SPEED;
    if (yaw) targetCameraDir.applyAxisAngle(viewerUp, yaw).normalize();
    if (interactionMode !== 'horizon') {
      const right = new THREE.Vector3().crossVectors(viewerUp, targetCameraDir);
      if (right.lengthSq() < 0.000001) right.set(1, 0, 0);
      right.normalize();
      const candidate = targetCameraDir.clone().applyAxisAngle(right, -dy * DECO_LIBRARY_ROTATE_SPEED).normalize();
      if (Math.abs(candidate.dot(viewerUp)) < DECO_LIBRARY_MAX_VERTICAL_DOT) targetCameraDir.copy(candidate);
    }
  };
  camera.near = Math.max(baseDistance / 1000, 0.01);
  camera.far = baseDistance + (radius * 20);
  camera.updateProjectionMatrix();
  let dragging = false;
  let lastX = 0;
  let lastY = 0;
  renderer.domElement.addEventListener('pointerdown', (event) => {
    event.preventDefault();
    dragging = true;
    lastX = event.clientX;
    lastY = event.clientY;
    renderer.domElement.setPointerCapture(event.pointerId);
    canvasHost.classList.add('is-dragging');
  });
  renderer.domElement.addEventListener('pointermove', (event) => {
    if (!dragging) return;
    const dx = event.clientX - lastX;
    const dy = event.clientY - lastY;
    lastX = event.clientX;
    lastY = event.clientY;
    if (interactionMode === 'pan') {
      camera.updateMatrixWorld();
      const right = new THREE.Vector3().setFromMatrixColumn(camera.matrixWorld, 0);
      const up = new THREE.Vector3().setFromMatrixColumn(camera.matrixWorld, 1);
      const panScale = targetDistance / Math.max(width, height) * DECO_LIBRARY_PAN_SPEED;
      targetPanOffset.addScaledVector(right, -dx * panScale);
      targetPanOffset.addScaledVector(up, dy * panScale);
    } else {
      orbitCamera(dx, dy);
      activeView = 'custom';
    }
    render();
    emitState();
  });
  const finishDrag = (event) => {
    dragging = false;
    canvasHost.classList.remove('is-dragging');
    try {
      renderer.domElement.releasePointerCapture(event.pointerId);
    } catch (_) {
      // Pointer capture can already be released by the browser.
    }
  };
  renderer.domElement.addEventListener('pointerup', finishDrag);
  renderer.domElement.addEventListener('pointercancel', finishDrag);
  renderer.domElement.addEventListener('wheel', (event) => {
    event.preventDefault();
    targetDistance = Math.min(maxDistance, Math.max(minDistance, targetDistance * (event.deltaY > 0 ? 1.08 : 0.92)));
    render();
  }, { passive: false });
  renderer.domElement.addEventListener('keydown', (event) => {
    const step = event.shiftKey ? 36 : 14;
    if (event.key === 'ArrowLeft') orbitCamera(-step, 0);
    else if (event.key === 'ArrowRight') orbitCamera(step, 0);
    else if (event.key === 'ArrowUp') orbitCamera(0, -step);
    else if (event.key === 'ArrowDown') orbitCamera(0, step);
    else if (event.key === '+' || event.key === '=') targetDistance = Math.max(minDistance, targetDistance * 0.9);
    else if (event.key === '-' || event.key === '_') targetDistance = Math.min(maxDistance, targetDistance * 1.1);
    else if (event.key === 'Home') {
      event.preventDefault();
      reset();
      return;
    }
    else return;
    event.preventDefault();
    activeView = 'custom';
    render();
    emitState();
  });
  const setMode = (mode) => {
    interactionMode = mode === 'pan' || mode === 'horizon' ? mode : 'rotate';
    canvasHost.classList.toggle('is-pan-mode', interactionMode === 'pan');
    canvasHost.classList.toggle('is-horizon-mode', interactionMode === 'horizon');
    emitState();
  };
  const setView = (name) => {
    const nextView = DECO_LIBRARY_VIEW_DIRECTIONS[name] ? name : DECO_LIBRARY_DEFAULT_VIEW;
    activeView = nextView;
    targetCameraDir.copy(DECO_LIBRARY_VIEW_DIRECTIONS[nextView]);
    targetDistance = baseDistance;
    targetPanOffset.set(0, 0, 0);
    group.rotation.set(0, 0, 0);
    render();
    emitState();
  };
  const fit = () => {
    targetDistance = baseDistance;
    targetPanOffset.set(0, 0, 0);
    render();
  };
  const reset = () => {
    group.rotation.set(0, 0, 0);
    activeView = options.initialCameraDirection ? 'source' : DECO_LIBRARY_DEFAULT_VIEW;
    targetCameraDir.copy(defaultCameraDirection);
    targetDistance = baseDistance;
    targetPanOffset.set(0, 0, 0);
    setMode('rotate');
    render();
    emitState();
  };
  const controller = {
    render,
    setMode,
    setView,
    fit,
    reset,
    zoom(factor) {
      const value = Number(factor);
      targetDistance = Math.min(maxDistance, Math.max(minDistance, targetDistance * (Number.isFinite(value) ? value : 1)));
      render();
    },
    onStateChange(listener) {
      if (typeof listener === 'function') stateListeners.add(listener);
    },
    emitState,
    dispose() {
      if (animationFrame) window.cancelAnimationFrame(animationFrame);
      stateListeners.clear();
      ownedResources.forEach((resource) => resource?.dispose?.());
      renderer.dispose();
      renderer.domElement.remove();
    },
  };
  if (shell && options.controls) {
    shell.insertBefore(createDecorLibraryViewerToolbar(controller), canvasHost);
  }
  setMode(options.mode || 'rotate');
  render(true);
  return controller;
}

function renderDecorLibraryItems(items = []) {
  if (!items.length) {
    return `<p class="control-note">${escapeHtml(tr('decor_library_empty'))}</p>`;
  }
  return items.map((item) => `
    <article class="deco-library-item">
      <img src="${escapeHtml(phpUrl(item.thumbnail_url || `/api/library/thumbnail?item_id=${item.id}`))}" alt="${escapeHtml(tr('image_preview', { title: item.title || item.original_filename || '' }))}" loading="lazy" data-deco-library-thumbnail="${escapeHtml(item.id)}">
      <div class="deco-library-copy">
        <strong>${escapeHtml(item.title || item.original_filename || '')}</strong>
        ${item.description ? `<span>${escapeHtml(item.description)}</span>` : ''}
        <small>${escapeHtml(item.original_filename || '')} · ${formatFileSize(item.file_size_bytes)} · ${formatCreditText(item.cost)}</small>
      </div>
      <div class="deco-library-item-actions">
        ${String(item.media_type || item.file_ext || '').toLowerCase() === 'stl'
          ? `<button class="tool-button" type="button" data-library-preview="${escapeHtml(item.id)}">${iconLabel('eye', tr('decor_library_preview'))}</button>`
          : ''}
        <button class="tool-button primary-action" type="button" data-library-download="${escapeHtml(item.id)}">${iconLabel('download', tr('decor_library_download'))}</button>
      </div>
    </article>
  `).join('');
}

function attachDecorLibraryThumbnailFallbacks(container) {
  container.querySelectorAll('[data-deco-library-thumbnail]').forEach((img) => {
    img.addEventListener('error', () => {
      const itemId = Number(img.dataset.decoLibraryThumbnail || 0);
      const fallback = document.createElement('div');
      fallback.className = 'deco-library-thumbnail-fallback';
      fallback.textContent = tr('png_unavailable');
      img.replaceWith(fallback);
      debugStlLog('decor library thumbnail failed in WASM panel', { itemId, src: img.currentSrc || img.src });
    }, { once: true });
  });
}

function ensureDecorLibraryPreviewModal(panel) {
  let modal = root.querySelector('[data-deco-library-preview-modal]');
  if (modal) return modal;
  modal = document.createElement('div');
  modal.className = 'deco-library-preview-modal';
  modal.hidden = true;
  modal.dataset.decoLibraryPreviewModal = '1';
  modal.innerHTML = `
    <div class="deco-library-preview-dialog" role="dialog" aria-modal="true" aria-labelledby="deco-library-preview-title">
      <div class="deco-library-preview-head">
        <div>
          <h3 id="deco-library-preview-title">${escapeHtml(tr('decor_library_preview_title'))}</h3>
          <p data-deco-library-preview-meta></p>
        </div>
        <button class="tool-button" type="button" data-deco-library-preview-close>${iconLabel('close', tr('decor_library_preview_close'))}</button>
      </div>
      <div class="deco-library-preview-stage" data-deco-library-preview-stage></div>
      <div class="deco-library-preview-actions">
        <button class="tool-button" type="button" data-deco-library-preview-close>${iconLabel('close', tr('decor_library_preview_close'))}</button>
        <button class="tool-button primary-action" type="button" data-deco-library-preview-download>${iconLabel('download', tr('decor_library_download'))}</button>
      </div>
      <p class="deco-status" data-deco-library-preview-status></p>
    </div>
  `;
  const close = () => {
    modal.hidden = true;
    modal.dataset.itemId = '';
    modal.querySelector('[data-deco-library-preview-stage]')?.replaceChildren();
    const status = modal.querySelector('[data-deco-library-preview-status]');
    if (status) status.textContent = '';
    if (modal._previousFocus && document.contains(modal._previousFocus)) modal._previousFocus.focus();
    modal._previousFocus = null;
  };
  modal.addEventListener('click', (event) => {
    if (event.target === modal || event.target.closest('[data-deco-library-preview-close]')) {
      close();
    }
  });
  modal.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      event.preventDefault();
      close();
      return;
    }
    if (event.key !== 'Tab') return;
    const focusable = Array.from(modal.querySelectorAll('button, [href], [tabindex]:not([tabindex="-1"])'))
      .filter((item) => !item.disabled && !item.hidden);
    if (!focusable.length) return;
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  });
  modal.querySelector('[data-deco-library-preview-download]')?.addEventListener('click', async (event) => {
    const itemId = Number(modal.dataset.itemId || 0);
    if (!itemId) return;
    const status = modal.querySelector('[data-deco-library-preview-status]');
    event.currentTarget.disabled = true;
    try {
      const payload = await authorizeLibraryDownload(itemId);
      if (status) status.textContent = tr('decor_library_started');
      const panelStatus = panel.querySelector('[data-deco-library-status]');
      if (panelStatus) panelStatus.textContent = tr('decor_library_started');
      debugStlLog('decor library download authorized from preview modal', {
        itemId: payload.item_id,
        cost: payload.cost,
        admin: Boolean(payload.admin),
      });
      window.location.href = phpUrl(payload.download_url);
    } catch (err) {
      const message = err?.status === 402
        ? tr('decor_library_insufficient')
        : tr('decor_library_error', { error: err?.message || err });
      if (status) status.textContent = message;
      debugStlLog('decor library download failed from preview modal', {
        itemId,
        status: err?.status || 0,
        error: err?.message || String(err),
      });
    } finally {
      event.currentTarget.disabled = false;
    }
  });
  root.appendChild(modal);
  return modal;
}

function renderDecorLibraryImageViews(stage, item, status) {
  const views = [
    ['iso', tr('decor_library_view_iso')],
    ['front', tr('decor_library_view_front')],
    ['top', tr('decor_library_view_top')],
    ['side', tr('decor_library_view_side')],
  ];
  const shell = document.createElement('div');
  shell.className = 'deco-library-image-viewer';
  const toolbar = document.createElement('div');
  toolbar.className = 'deco-library-viewer-toolbar deco-library-image-toolbar';
  toolbar.setAttribute('role', 'toolbar');
  toolbar.setAttribute('aria-label', tr('decor_library_preview_title'));
  const imageStage = document.createElement('div');
  imageStage.className = 'deco-library-image-stage';
  const image = document.createElement('img');
  image.className = 'deco-library-preview-image';
  imageStage.appendChild(image);
  const buttons = new Map();

  const viewUrl = (view) => phpUrl(
    item.preview_views?.[view]
      || `/api/library/thumbnail?item_id=${encodeURIComponent(item.id)}&view=${encodeURIComponent(view)}`
  );
  const setView = (view, label) => {
    buttons.forEach((button, name) => button.setAttribute('aria-pressed', name === view ? 'true' : 'false'));
    image.classList.add('is-loading');
    image.alt = `${tr('decor_library_preview_title')} ${item.title || item.original_filename || ''} · ${label}`;
    image.src = viewUrl(view);
    if (status) status.textContent = label;
  };
  views.forEach(([view, label]) => {
    const iconName = { iso: 'cube', front: 'door', top: 'panels', side: 'dimensions' }[view];
    const button = decorLibraryButton(label, label, () => setView(view, label), iconName);
    button.setAttribute('aria-pressed', 'false');
    buttons.set(view, button);
    toolbar.appendChild(button);
  });
  image.addEventListener('load', () => image.classList.remove('is-loading'));
  image.addEventListener('error', () => {
    stage.textContent = tr('decor_library_error_preview');
    stage.classList.add('deco-library-stl-error');
    if (status) status.textContent = tr('decor_library_error_preview');
    debugStlLog('decor library PNG view failed', { itemId: item.id, src: image.currentSrc || image.src });
  });
  shell.append(toolbar, imageStage);
  stage.replaceChildren(shell);
  setView('iso', tr('decor_library_view_iso'));
}

async function openDecorLibraryPreviewModal(panel, itemId) {
  const item = decorLibraryItemsById.get(Number(itemId));
  if (!item) return;
  const modal = ensureDecorLibraryPreviewModal(panel);
  const stage = modal.querySelector('[data-deco-library-preview-stage]');
  const status = modal.querySelector('[data-deco-library-preview-status]');
  const meta = modal.querySelector('[data-deco-library-preview-meta]');
  const title = modal.querySelector('#deco-library-preview-title');
  modal._previousFocus = document.activeElement;
  modal.dataset.itemId = String(item.id);
  modal.hidden = false;
  modal.querySelector('[data-deco-library-preview-close]')?.focus();
  if (title) title.textContent = item.title || item.original_filename || tr('decor_library_preview_title');
  if (meta) {
    meta.textContent = `${item.original_filename || ''} · ${formatFileSize(item.file_size_bytes)} · ${formatCreditText(item.cost)}`;
  }
  if (stage) {
    stage.classList.remove('deco-library-stl-error');
    stage.replaceChildren();
    stage.textContent = tr('decor_library_preview_loading');
  }
  if (status) status.textContent = '';
  debugStlLog('decor library preview modal opened', { itemId: item.id });
  if (stage) {
    renderDecorLibraryImageViews(stage, item, status);
  }
  debugStlLog('decor library preview modal rendered', {
    itemId: item.id,
    source: 'multi_angle_png',
  });
}

async function loadDecorLibraryPanel() {
  const panel = root.querySelector('[data-deco-library-panel]');
  if (!panel) return;
  const list = panel.querySelector('[data-deco-library-list]');
  const status = panel.querySelector('[data-deco-library-status]');
  if (!list || !status) return;
  status.textContent = tr('decor_library_loading');
  list.innerHTML = '';
  try {
    const payload = await apiRequest('/api/library');
    const items = Array.isArray(payload.items) ? payload.items : [];
    decorLibraryItemsById = new Map(items.map((item) => [Number(item.id), item]));
    list.innerHTML = renderDecorLibraryItems(items);
    attachDecorLibraryThumbnailFallbacks(list);
    status.textContent = items.length ? tr('decor_library_ready', { count: items.length }) : tr('decor_library_empty');
    debugStlLog('decor library loaded in WASM panel', {
      count: items.length,
      items: items.map((item) => ({ id: item.id, name: item.original_filename, cost: item.cost })),
    });
  } catch (err) {
    list.innerHTML = '';
    status.textContent = tr('decor_library_error', { error: err?.message || err });
    debugStlLog('decor library load failed in WASM panel', { error: err?.message || String(err) });
  }
}

async function authorizeLibraryDownload(itemId) {
  const payload = await apiRequest('/api/library/authorize', {
    method: 'POST',
    body: JSON.stringify({ item_id: Number(itemId || 0) }),
  });
  if (!payload.download_url) throw new Error('library_download_url_missing');
  if (payload.user) {
    accountState = { user: payload.user, loading: false, error: '' };
    updateAccountDom();
  } else applyWalletPayload(payload);
  return payload;
}

function attachDecorLibraryPanel() {
  const panel = root.querySelector('[data-deco-library-panel]');
  if (!panel) return;
  ensureDecorLibraryPreviewModal(panel);
  const openLink = panel.querySelector('[data-deco-library-open]');
  if (openLink) {
    openLink.setAttribute('href', phpUrl('/library'));
    openLink.innerHTML = iconLabel('library', tr('decor_library_open'));
  }
  const refreshButton = panel.querySelector('[data-deco-library-refresh]');
  if (refreshButton) {
    refreshButton.innerHTML = iconLabel('reset', tr('decor_library_refresh'));
  }
  refreshButton?.addEventListener('click', () => {
    loadDecorLibraryPanel();
  });
  panel.querySelector('[data-deco-library-list]')?.addEventListener('click', async (event) => {
    const previewButton = event.target.closest('[data-library-preview]');
    if (previewButton) {
      openDecorLibraryPreviewModal(panel, previewButton.dataset.libraryPreview);
      return;
    }
    const button = event.target.closest('[data-library-download]');
    if (!button) return;
    const status = panel.querySelector('[data-deco-library-status]');
    button.disabled = true;
    try {
      const payload = await authorizeLibraryDownload(button.dataset.libraryDownload);
      if (status) status.textContent = tr('decor_library_started');
      debugStlLog('decor library download authorized from WASM panel', {
        itemId: payload.item_id,
        cost: payload.cost,
        admin: Boolean(payload.admin),
      });
      window.location.href = phpUrl(payload.download_url);
    } catch (err) {
      if (status) {
        status.textContent = err?.status === 402
          ? tr('decor_library_insufficient')
          : tr('decor_library_error', { error: err?.message || err });
      }
      debugStlLog('decor library download failed from WASM panel', {
        itemId: button.dataset.libraryDownload,
        status: err?.status || 0,
        error: err?.message || String(err),
      });
    } finally {
      button.disabled = false;
    }
  });
  loadDecorLibraryPanel();
}

function applyAdminVisibility() {
  root.querySelectorAll('[data-admin-only]').forEach((el) => {
    el.hidden = !adminSession.admin;
  });
}

async function refreshAdminSession({ silent = true } = {}) {
  try {
    const payload = await apiRequest('/api/admin/session');
    adminSession = {
      checked: true,
      admin: Boolean(payload.admin),
    };
  } catch (err) {
    if (!silent) console.warn('admin session check failed', err);
    adminSession = {
      checked: true,
      admin: false,
    };
  }
  applyAdminVisibility();
  return adminSession.admin;
}

async function hasAdminExportAccess() {
  if (adminSession.admin) return true;
  if (!adminSession.checked) {
    return refreshAdminSession({ silent: true });
  }
  return false;
}

function buildMeshReportSnapshot({ allowHeavy = false } = {}) {
  if (!allowHeavy && hasAdaptiveStlPreview()) return null;
  const payload = parseResponse(mesh_report_json(JSON.stringify(params)));
  if (!payload) return null;
  return {
    saved_at: new Date().toISOString(),
    app_version: APP_BUILD_ID,
    lang: currentLang(),
    params: diagnosticParamsSnapshot(params),
    report: payload,
  };
}

function saveMeshReportToBrowser(options = {}) {
  try {
    const snapshot = buildMeshReportSnapshot(options);
    if (!snapshot) {
      if (hasAdaptiveStlPreview()) {
        lastMeshReportSnapshot = null;
        localStorage.removeItem(MESH_REPORT_STORAGE_KEY);
      }
      return null;
    }
    localStorage.setItem(MESH_REPORT_STORAGE_KEY, JSON.stringify(snapshot));
    lastMeshReportSnapshot = snapshot;
    return snapshot;
  } catch (err) {
    console.warn('mesh report save failed', err);
    return null;
  }
}

async function buildFullMeshReportSnapshot() {
  const payload = parseResponse(mesh_report_json(await paramsJsonWithFullStlSources(params)));
  if (!payload) return null;
  const snapshot = {
    saved_at: new Date().toISOString(),
    app_version: APP_BUILD_ID,
    lang: currentLang(),
    params: diagnosticParamsSnapshot(params),
    report: payload,
  };
  localStorage.setItem(MESH_REPORT_STORAGE_KEY, JSON.stringify(snapshot));
  lastMeshReportSnapshot = snapshot;
  return snapshot;
}

function reportActiveStlExportStatus(reason = '') {
  const target = params?.decorActive;
  const deco = activeDeco();
  if (!target || deco?.sourceType !== 'stl' || !deco.enabled) return null;
  if (decoUsesAdaptiveStlPreview(deco)) {
    debugStlLog('strict export report deferred for heavy local STL', {
      reason,
      target,
      triangleCount: deco.sourceTriangleCount,
    });
    setDecoStatus(tr('decor_stl_validation_deferred'), 'info');
    return null;
  }
  try {
    const payload = lastMeshReportSnapshot?.report
      || parseResponse(mesh_report_json(JSON.stringify(params)));
    const expectedPartName = `deco_${target}`;
    const decorations = Array.isArray(payload?.decorations) ? payload.decorations : [];
    const part = decorations.find((item) => item?.name === expectedPartName) || null;
    debugStlLog('strict export report for active STL decor', {
      reason,
      target,
      expectedPartName,
      integratedDecorPresent: Boolean(part),
      exportPart: part,
      integratedDecorations: decorations.map((item) => ({
        name: item.name,
        triangles: item.triangles,
        open_edges: item.open_edges,
        non_manifold_edges: item.non_manifold_edges,
        watertight: item.watertight,
        warnings: item.warnings,
      })),
    });
    if (!part || !part.watertight || Number(part.triangles || 0) <= 0) {
      setDecoStatus(tr('decor_stl_export_omitted'), 'warn');
      addDecoClearActionToStatus();
    } else {
      setDecoStatus(tr('decor_stl_export_ready', { triangles: Number(part.triangles).toLocaleString(locale()) }), 'ok');
    }
    return part;
  } catch (err) {
    debugStlLog('strict export report failed for active STL decor', {
      reason,
      target,
      error: err?.message || String(err),
    });
    return null;
  }
}

function addDecoClearActionToStatus() {
  const status = root.querySelector('[data-deco-status]') || root.querySelector('.deco-status');
  if (!status || status.querySelector('[data-action="clear-active-deco-warning"]')) return;

  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'tool-button';
  button.dataset.action = 'clear-active-deco-warning';
  button.textContent = tr('decor_remove_current');
  button.addEventListener('click', () => {
    const deco = activeDeco();
    resetDecoSource(deco);
    render();
  });
  status.appendChild(document.createTextNode(' '));
  status.appendChild(button);
}

function exportGateContent(kind, context = {}) {
  const filename = context.filename || '';
  const cost = Number.isFinite(Number(context.cost)) ? formatCreditText(Number(context.cost)) : '';
  const credits = Number.isFinite(Number(context.credits)) ? formatCreditText(Number(context.credits)) : formatCreditText(0);
  const bonus = Number.isFinite(Number(context.bonus)) ? formatCreditText(Number(context.bonus)) : formatCreditText(0);

  if (kind === 'bonus') {
    return {
      title: tr('export_gate_bonus_title'),
      body: tr('export_gate_bonus_body', { credits, cost, bonus }),
      note: tr('export_gate_bonus_note'),
      primaryAction: 'bonus',
      primaryLabel: tr('export_gate_activate_bonus'),
      secondaryAction: 'cancel',
      secondaryLabel: tr('export_gate_cancel'),
      filename,
    };
  }

  if (kind === 'credits') {
    return {
      title: tr('export_gate_credit_title'),
      body: tr('export_gate_credit_body', { credits, cost }),
      note: tr('export_gate_credit_marketing'),
      primaryAction: 'buy',
      primaryLabel: tr('export_gate_buy_credits'),
      secondaryAction: 'cancel',
      secondaryLabel: tr('export_gate_close'),
      filename,
    };
  }

  return {
    title: tr('export_gate_guest_title'),
    body: tr('export_gate_guest_body'),
    note: tr('export_gate_guest_marketing'),
    primaryAction: 'buy',
    primaryLabel: tr('export_gate_buy_credits'),
    secondaryAction: 'signin',
    secondaryLabel: tr('export_gate_sign_in'),
    filename,
  };
}

function openExportGateModal(kind, context = {}) {
  const content = exportGateContent(kind, context);
  const previousFocus = document.activeElement;
  root.querySelector('.export-gate-modal')?.remove();
  const actionIcon = (action) => ({
    bonus: 'download',
    buy: 'external',
    signin: 'account',
    cancel: 'close',
  }[action] || 'arrowRight');

  return new Promise((resolve) => {
    const modal = document.createElement('div');
    modal.className = 'export-gate-modal';
    modal.innerHTML = `
      <div class="export-gate-backdrop" data-export-gate-action="cancel"></div>
      <section class="export-gate-sheet" role="dialog" aria-modal="true" aria-labelledby="export-gate-title" tabindex="-1">
        <header>
          <p class="eyebrow">${escapeHtml(tr('export_gate_eyebrow'))}</p>
          <h2 id="export-gate-title">${escapeHtml(content.title)}</h2>
          ${content.filename ? `<p class="export-gate-file">${escapeHtml(content.filename)}</p>` : ''}
        </header>
        <p>${escapeHtml(content.body)}</p>
        <p class="export-gate-note">${escapeHtml(content.note)}</p>
        <div class="export-gate-actions">
          <button class="primary-action" type="button" data-export-gate-action="${escapeHtml(content.primaryAction)}">${iconLabel(actionIcon(content.primaryAction), content.primaryLabel)}</button>
          <button type="button" data-export-gate-action="${escapeHtml(content.secondaryAction)}">${iconLabel(actionIcon(content.secondaryAction), content.secondaryLabel)}</button>
        </div>
      </section>
    `;

    const close = (action) => {
      modal.remove();
      if (previousFocus && document.contains(previousFocus)) previousFocus.focus();
      resolve(action);
    };

    modal.addEventListener('click', (event) => {
      const button = event.target.closest('[data-export-gate-action]');
      if (!button) return;
      const action = button.dataset.exportGateAction;
      if (action === 'buy') {
        close(action);
        window.location.href = phpUrl('/pricing');
        return;
      }
      if (action === 'signin') {
        close(action);
        loginAccount();
        return;
      }
      close(action);
    });

    modal.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        event.preventDefault();
        close('cancel');
        return;
      }
      if (event.key !== 'Tab') return;
      const focusable = Array.from(modal.querySelectorAll('button, [href], [tabindex]:not([tabindex="-1"])'))
        .filter((el) => !el.disabled && el.offsetParent !== null);
      if (!focusable.length) return;
      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    });

    root.append(modal);
    modal.querySelector('.export-gate-sheet')?.focus({ preventScroll: true });
  });
}

function setAccountText(selector, value) {
  root.querySelectorAll(selector).forEach((el) => {
    el.textContent = value;
  });
}

function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, (char) => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;',
  }[char]));
}

function accountStatusLabel() {
  if (accountState.loading) return tr('account_loading');
  if (accountState.user) return tr('account_connected');
  return tr('account_disconnected');
}

function readableApiError(error) {
  const code = error?.message || String(error);
  return {
    activation_unavailable: tr('activation_unavailable'),
    activation_failed: tr('activation_failed'),
    too_many_requests: tr('too_many_requests'),
    invalid_credentials: tr('invalid_credentials'),
    unauthorized: tr('login_required_download'),
    insufficient_credits: tr('insufficient_credits'),
    account_suspended: tr('subscription_suspended'),
  }[code] || code;
}

function ticketStatusLabel(status) {
  return {
    open: tr('ticket_state_open'),
    closed: tr('ticket_state_closed'),
  }[status] || status || '';
}

function ticketPriorityLabel(priority) {
  return {
    normal: tr('ticket_priority_normal'),
    urgent: tr('ticket_priority_urgent'),
  }[priority] || priority || '';
}

function authorRoleLabel(role) {
  return role === 'admin' ? tr('support') : tr('client');
}

function subscriptionStatusLabel(status) {
  if (!status || status === 'none') return tr('plan_none');
  return tr(`subscription_${String(status).toLowerCase()}`);
}

function applyWalletPayload(payload) {
  if (!accountState.user || !payload) return;
  const wallet = payload.credit_wallet || {};
  const total = Number(payload.credits_total ?? wallet.total);
  const reserved = Number(payload.credits_reserved ?? wallet.reserved);
  const available = Number(payload.credits_available ?? payload.credits_usable ?? wallet.available ?? wallet.usable);
  accountState.user = {
    ...accountState.user,
    ...(Number.isFinite(total) ? { credits: total, credits_total: total } : {}),
    ...(Number.isFinite(reserved) ? { credits_reserved: reserved } : {}),
    ...(Number.isFinite(available) ? { credits_available: available, credits_usable: available } : {}),
  };
  updateAccountDom();
}

function updateAccountDom() {
  const user = accountState.user;
  const total = user ? Number(user.credits_total ?? user.credits ?? 0) : 0;
  const reserved = user ? Number(user.credits_reserved ?? 0) : 0;
  const available = user ? Number(user.credits_available ?? user.credits_usable ?? total) : 0;
  setAccountText('[data-account-total]', String(total));
  setAccountText('[data-account-reserved]', String(reserved));
  setAccountText('[data-account-available]', String(available));
  setAccountText('[data-account-state]', accountStatusLabel());
  setAccountText('[data-account-email-label]', user?.email || '-');
  setAccountText('[data-account-plan]', subscriptionStatusLabel(user?.subscription_status));
  setAccountText('[data-account-error]', accountState.error || '');
  root.querySelectorAll('[data-account-authed]').forEach((el) => {
    el.hidden = !user;
  });
  root.querySelectorAll('[data-account-guest]').forEach((el) => {
    el.hidden = Boolean(user);
  });
  if (!user) {
    accountTickets = [];
    accountTicketDetail = null;
    selectedAccountTicketId = null;
    renderAccountTickets();
    renderAccountTicketDetail(null);
  }
}

function accountUsableCredits() {
  const user = accountState.user;
  if (!user) return 0;
  return Number(user.credits_available ?? user.credits_usable ?? user.credits_total ?? user.credits ?? 0);
}

function renderAccountTickets() {
  const list = root.querySelector('[data-account-ticket-list]');
  if (!list) return;
  if (!accountTickets.length) {
    list.innerHTML = `<p class="control-note">${escapeHtml(tr('no_ticket'))}</p>`;
    return;
  }
  list.innerHTML = accountTickets.slice(0, 8).map((ticket) => `
    <div class="ticket-mini-row">
      <div class="ticket-mini-title">
        <strong>#${escapeHtml(ticket.id)} ${escapeHtml(ticket.subject)}</strong>
        <span>${escapeHtml(ticketStatusLabel(ticket.status))} · ${escapeHtml(ticketPriorityLabel(ticket.priority || 'normal'))} · ${escapeHtml(formatDisplayDate(ticket.updated_at || ticket.created_at))}</span>
      </div>
      <button type="button" data-account-ticket-open="${escapeHtml(ticket.id)}">${escapeHtml(tr('open'))}</button>
    </div>
  `).join('');
}

function renderAccountTicketDetail(payload) {
  const box = root.querySelector('[data-account-ticket-detail]');
  if (!box) return;
  if (!payload?.ticket) {
    box.hidden = true;
    accountTicketDetail = null;
    return;
  }
  accountTicketDetail = payload;
  box.hidden = false;
  const ticket = payload.ticket;
  const title = root.querySelector('[data-account-ticket-title]');
  if (title) title.textContent = `#${ticket.id} ${ticket.subject} · ${ticketStatusLabel(ticket.status)}`;
  const toggle = root.querySelector('[data-action="account-ticket-toggle"]');
  if (toggle) toggle.textContent = ticket.status === 'open' ? tr('close') : tr('reopen');
  const reply = root.querySelector('[data-account-ticket-reply-form]');
  if (reply) reply.hidden = ticket.status !== 'open';
  const thread = root.querySelector('[data-account-ticket-thread]');
  if (!thread) return;
  thread.innerHTML = (payload.messages || []).length
    ? payload.messages.map((message) => `
      <article class="ticket-mini-message ${escapeHtml(message.author_role || 'client')}">
        <header><strong>${escapeHtml(authorRoleLabel(message.author_role))}</strong><span>${escapeHtml(formatDisplayDate(message.created_at))}</span></header>
        <p>${escapeHtml(message.body).replace(/\n/g, '<br>')}</p>
      </article>
    `).join('')
    : `<p class="control-note">${escapeHtml(tr('no_message'))}</p>`;
}

async function loadAccountTickets({ openFirst = false } = {}) {
  if (!accountState.user) {
    accountTickets = [];
    renderAccountTickets();
    renderAccountTicketDetail(null);
    return;
  }
  try {
    const payload = await apiRequest('/api/tickets');
    accountTickets = payload.tickets || [];
    renderAccountTickets();
    if ((!selectedAccountTicketId && openFirst) || !accountTickets.some((ticket) => Number(ticket.id) === Number(selectedAccountTicketId))) {
      selectedAccountTicketId = accountTickets[0]?.id || null;
    }
    if (selectedAccountTicketId) await loadAccountTicketDetail(selectedAccountTicketId);
    else renderAccountTicketDetail(null);
  } catch (err) {
    accountState.error = tr('tickets_error', { error: err?.message || err });
    updateAccountDom();
  }
}

async function loadAccountTicketDetail(ticketId) {
  if (!ticketId) return;
  selectedAccountTicketId = ticketId;
  const payload = await apiRequest(`/api/tickets/${ticketId}`);
  renderAccountTicketDetail(payload);
}

async function refreshAccountState({ silent = false } = {}) {
  accountState.loading = true;
  if (!silent) accountState.error = '';
  updateAccountDom();
  try {
    const payload = await apiRequest('/api/me');
    accountState = { user: payload.user || null, loading: false, error: '' };
    updateAccountDom();
    await loadAccountTickets();
    return accountState.user;
  } catch (err) {
    accountState = {
      user: null,
      loading: false,
      error: silent || err?.message === 'unauthorized' ? '' : tr('invalid_session', { error: err?.message || err }),
    };
    updateAccountDom();
    return null;
  }
}

async function loginAccount() {
  window.location.href = phpUrl('/account');
}

async function logoutAccount() {
  try {
    await apiRequest('/api/auth/logout', { method: 'POST' });
  } catch (err) {
    console.warn('logout failed', err);
  }
  accountState = { user: null, loading: false, error: '' };
  updateAccountDom();
  setExportStatus(tr('account_logged_out'), 'info');
}

function exportAuthorizationBody(productCode, exportFingerprintValue = '') {
  const body = {
    app_id: EXPORT_APP_ID,
    product_code: productCode,
    export_type: exportTypeForProduct(productCode),
  };
  if (/^[a-f0-9]{64}$/.test(String(exportFingerprintValue || ''))) {
    body.export_fingerprint = exportFingerprintValue;
  }
  return body;
}

async function authorizeExport(productCode, filename, exportFingerprintValue = '') {
  if (!accountState.user && !(await hasAdminExportAccess())) {
    throw new Error('connexion_requise');
  }
  setExportStatus(tr('authorizing_export', { filename }), 'info');
  const payload = await apiRequest('/api/exports/authorize', {
    method: 'POST',
    body: JSON.stringify(exportAuthorizationBody(productCode, exportFingerprintValue)),
  });
  applyWalletPayload(payload);
  return payload;
}

async function quoteExport(productCode, exportFingerprintValue = '') {
  if (!accountState.user && !(await hasAdminExportAccess())) {
    throw new Error('connexion_requise');
  }
  return apiRequest('/api/exports/quote', {
    method: 'POST',
    body: JSON.stringify(exportAuthorizationBody(productCode, exportFingerprintValue)),
  });
}

async function consumeExport(authorization) {
  if (!authorization) return null;
  const payload = await apiRequest('/api/exports/consume', {
    method: 'POST',
    body: JSON.stringify({ app_id: EXPORT_APP_ID, authorization }),
  });
  if (payload.user) {
    accountState = { user: payload.user, loading: false, error: '' };
    updateAccountDom();
  } else if (payload.admin) {
    return payload;
  } else {
    applyWalletPayload(payload);
  }
  return payload;
}

async function cancelExport(authorization) {
  if (!authorization) return null;
  const payload = await apiRequest('/api/exports/cancel', {
    method: 'POST',
    body: JSON.stringify({ app_id: EXPORT_APP_ID, authorization }),
  });
  if (payload.user) {
    accountState = { user: payload.user, loading: false, error: '' };
    updateAccountDom();
  } else applyWalletPayload(payload);
  return payload;
}

async function cancelExportQuietly(authorization) {
  if (!authorization) return;
  try {
    await cancelExport(authorization);
  } catch (err) {
    console.warn('export reservation cancellation failed', err);
    await refreshAccountState({ silent: true });
  }
}

function exportDeniedMessage(err) {
  const code = err?.message || String(err);
  if (code === 'connexion_requise' || code === 'unauthorized') {
    return tr('login_required_download');
  }
  if (code === 'insufficient_credits') {
    return tr('insufficient_credits');
  }
  return tr('authorization_denied', { code });
}

async function authorizeExportWithPrompt(productCode, filename, exportFingerprintValue = '') {
  const exportType = exportTypeForProduct(productCode);
  if (await hasAdminExportAccess()) {
    return authorizeExport(productCode, filename, exportFingerprintValue);
  }

  if (!accountState.user) {
    await openExportGateModal('guest', { filename, exportType });
    return null;
  }

  let quote = null;
  try {
    quote = await quoteExport(productCode, exportFingerprintValue);
  } catch (err) {
    const code = err?.message || String(err);
    if (code === 'connexion_requise' || code === 'unauthorized') {
      await openExportGateModal('guest', { filename, exportType });
      return null;
    }
    if (code === 'insufficient_credits') {
      await openExportGateModal('credits', {
        filename,
        exportType,
        credits: Number(err?.payload?.credits_available ?? err?.payload?.credits ?? accountUsableCredits()),
        cost: Number(err?.payload?.cost ?? fallbackExportCost(productCode)),
      });
      return null;
    }
    throw err;
  }

  const bonus = Number(quote?.bonus_credits || 0);
  if (bonus > 0) {
    const cost = Number(quote?.cost ?? fallbackExportCost(productCode));
    const action = await openExportGateModal('bonus', {
      filename,
      exportType,
      credits: Number(quote?.credits ?? Math.max(0, cost - bonus)),
      cost,
      bonus,
    });
    if (action !== 'bonus') {
      return null;
    }
  }

  try {
    return await authorizeExport(productCode, filename, exportFingerprintValue);
  } catch (err) {
    const code = err?.message || String(err);
    if (code === 'insufficient_credits') {
      await openExportGateModal('credits', {
        filename,
        exportType,
        credits: Number(err?.payload?.credits_available ?? err?.payload?.credits ?? accountUsableCredits()),
        cost: Number(err?.payload?.cost ?? quote?.cost ?? fallbackExportCost(productCode)),
      });
      return null;
    }
    throw err;
  }
}

async function exportBinaryAuthorized(filename, type, productCode, producer, emptyMessage, options = {}) {
  let auth = null;
  try {
    const exportFingerprintValue = options.exportFingerprint ? await options.exportFingerprint : '';
    auth = await authorizeExportWithPrompt(productCode, filename, exportFingerprintValue);
    if (!auth) return false;
    const bytes = toDownloadBytes(await producer());
    if (!bytes || !bytes.byteLength) {
      await cancelExportQuietly(auth.authorization);
      auth = null;
      setExportStatus(emptyMessage, 'warn');
      return false;
    }
    const binaryLimit = productCode === 'panels_zip' ? MAX_EXPORT_ZIP_BYTES : MAX_EXPORT_BINARY_BYTES;
    if (bytes.byteLength > binaryLimit) throw new Error('export_size_limit');
    const authorizedCost = auth.cost ?? fallbackExportCost(productCode) ?? '?';
    const consumed = await consumeExport(auth.authorization);
    auth = null;
    download(bytes, filename, type);
    const credits = consumed?.user?.credits_available ?? consumed?.user?.credits_usable ?? accountUsableCredits();
    const suffix = Number.isFinite(credits) ? ` ${tr('remaining_credits', { count: formatCountText(credits) })}` : '';
    setExportStatus(tr('file_created_bytes', {
      filename,
      size: formatCountText(bytes.byteLength),
      cost: consumed?.cost ?? authorizedCost,
      suffix,
    }), 'ok');
    return true;
  } catch (err) {
    if (auth?.authorization) await cancelExportQuietly(auth.authorization);
    console.error(err);
    setExportStatus(exportDeniedMessage(err), 'error');
    return false;
  }
}

async function exportTextAuthorized(filename, type, productCode, producer, emptyMessage, options = {}) {
  let auth = null;
  try {
    const exportFingerprintValue = options.exportFingerprint ? await options.exportFingerprint : '';
    auth = await authorizeExportWithPrompt(productCode, filename, exportFingerprintValue);
    if (!auth) return false;
    const text = await producer();
    if (!text || !String(text).length) {
      await cancelExportQuietly(auth.authorization);
      auth = null;
      setExportStatus(emptyMessage, 'warn');
      return false;
    }
    const authorizedCost = auth.cost ?? fallbackExportCost(productCode) ?? '?';
    const consumed = await consumeExport(auth.authorization);
    auth = null;
    download(String(text), filename, type);
    const credits = consumed?.user?.credits_available ?? consumed?.user?.credits_usable ?? accountUsableCredits();
    const suffix = Number.isFinite(credits) ? ` ${tr('remaining_credits', { count: formatCountText(credits) })}` : '';
    setExportStatus(tr('file_created_chars', {
      filename,
      size: formatCountText(String(text).length),
      cost: consumed?.cost ?? authorizedCost,
      suffix,
    }), 'ok');
    return true;
  } catch (err) {
    if (auth?.authorization) await cancelExportQuietly(auth.authorization);
    console.error(err);
    setExportStatus(exportDeniedMessage(err), 'error');
    return false;
  }
}

function exportBinary(filename, type, producer, emptyMessage) {
  try {
    const bytes = toDownloadBytes(producer());
    if (!bytes || !bytes.byteLength) {
      setExportStatus(emptyMessage, 'warn');
      return;
    }
    download(bytes, filename, type);
    setExportStatus(tr('file_created_simple_bytes', { filename, size: formatCountText(bytes.byteLength) }), 'ok');
  } catch (err) {
    console.error(err);
    setExportStatus(tr('export_error', { error: err?.message || err }), 'error');
  }
}

function cleanPdfText(value) {
  return String(value || '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[°]/g, ' deg')
    .replace(/[×]/g, ' x ')
    .replace(/[’‘]/g, "'")
    .replace(/[“”]/g, '"')
    .replace(/[^\x20-\x7E]/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();
}

function escapePdfString(value) {
  return cleanPdfText(value).replace(/[\\()]/g, '\\$&');
}

function wrapPdfLine(line, max = 86) {
  const words = cleanPdfText(line).split(' ').filter(Boolean);
  const wrapped = [];
  let current = '';
  words.forEach((word) => {
    const next = current ? `${current} ${word}` : word;
    if (next.length > max && current) {
      wrapped.push(current);
      current = word;
    } else {
      current = next;
    }
  });
  if (current) wrapped.push(current);
  return wrapped.length ? wrapped : [''];
}

function collectCalculationLines() {
  const panel = root.querySelector('[data-panel="calcs"]');
  const lines = [
    tr('calculations_title'),
    tr('generated_at', { date: formatDateTime(new Date()) }),
    '',
    tr('calculations_section'),
  ];
  panel?.querySelectorAll('.stat-row').forEach((row) => {
    const label = row.querySelector('span')?.textContent || '';
    const value = row.querySelector('strong')?.textContent || '';
    lines.push(`${label}: ${value}`);
  });
  lines.push('', tr('pieces_section'));
  panel?.querySelectorAll('.cut-row').forEach((row) => {
    const name = row.querySelector('span')?.textContent || '';
    const qty = row.querySelector('strong')?.textContent || '';
    const dims = row.querySelector('small')?.textContent || '';
    const note = row.querySelector('em')?.textContent || '';
    lines.push(`${name} | ${tr('quantity_short')} ${qty} | ${dims}${note ? ` | ${note}` : ''}`);
  });
  return lines.flatMap((line) => wrapPdfLine(line));
}

function buildSimplePdf(lines) {
  const pageWidth = 595;
  const pageHeight = 842;
  const marginX = 46;
  const topY = 796;
  const lineHeight = 14;
  const bottomY = 46;
  const pages = [];
  let pageLines = [];
  let y = topY;

  lines.forEach((line) => {
    if (y < bottomY) {
      pages.push(pageLines);
      pageLines = [];
      y = topY;
    }
    pageLines.push(line);
    y -= lineHeight;
  });
  if (pageLines.length) pages.push(pageLines);

  const objects = [
    '',
    '',
    '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
  ];
  const pageObjectNumbers = [];

  pages.forEach((page) => {
    const contentLines = [];
    let cursorY = topY;
    page.forEach((line, index) => {
      const size = index === 0 && pageObjectNumbers.length === 0 ? 16 : 10;
      const leading = index === 0 && pageObjectNumbers.length === 0 ? 20 : lineHeight;
      contentLines.push(`BT /F1 ${size} Tf 1 0 0 1 ${marginX} ${cursorY} Tm (${escapePdfString(line)}) Tj ET`);
      cursorY -= leading;
    });
    const stream = contentLines.join('\n');
    const contentObj = objects.length + 1;
    objects.push(`<< /Length ${stream.length} >>\nstream\n${stream}\nendstream`);
    const pageObj = objects.length + 1;
    objects.push(`<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${pageWidth} ${pageHeight}] /Resources << /Font << /F1 3 0 R >> >> /Contents ${contentObj} 0 R >>`);
    pageObjectNumbers.push(pageObj);
  });

  objects[0] = '<< /Type /Catalog /Pages 2 0 R >>';
  objects[1] = `<< /Type /Pages /Kids [${pageObjectNumbers.map((num) => `${num} 0 R`).join(' ')}] /Count ${pageObjectNumbers.length} >>`;

  let pdf = '%PDF-1.4\n';
  const offsets = [0];
  objects.forEach((body, index) => {
    offsets.push(pdf.length);
    pdf += `${index + 1} 0 obj\n${body}\nendobj\n`;
  });
  const xrefOffset = pdf.length;
  pdf += `xref\n0 ${objects.length + 1}\n0000000000 65535 f \n`;
  offsets.slice(1).forEach((offset) => {
    pdf += `${String(offset).padStart(10, '0')} 00000 n \n`;
  });
  pdf += `trailer\n<< /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${xrefOffset}\n%%EOF`;
  return pdf;
}

function buildCalculationsPdfDownload() {
  return buildSimplePdf(collectCalculationLines());
}

function bytesToHex(bytes) {
  let hex = '';
  for (let i = 0; i < bytes.length; i += 1) {
    hex += bytes[i].toString(16).padStart(2, '0');
  }
  return `${hex}>`;
}

function dataUrlToBytes(dataUrl) {
  const base64 = dataUrlBytes(dataUrl);
  const binary = atob(base64);
  const bytes = new Uint8Array(binary.length);
  for (let i = 0; i < binary.length; i += 1) bytes[i] = binary.charCodeAt(i);
  return bytes;
}

function renderSvgToImage(svgText, options = {}) {
  const {
    maxWidth = 1500,
    mime = 'image/jpeg',
    quality = 0.92,
    background = '#fffaf1',
  } = options;
  return new Promise((resolve, reject) => {
    const blob = new Blob([svgText], { type: 'image/svg+xml' });
    const url = URL.createObjectURL(blob);
    const img = new Image();
    img.onload = () => {
      try {
        const sourceW = img.naturalWidth || 1200;
        const sourceH = img.naturalHeight || 800;
        const scale = Math.min(1, maxWidth / sourceW);
        const width = Math.max(320, Math.round(sourceW * scale));
        const height = Math.max(240, Math.round(sourceH * scale));
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = background;
        ctx.fillRect(0, 0, width, height);
        ctx.drawImage(img, 0, 0, width, height);
        const dataUrl = canvas.toDataURL(mime, quality);
        URL.revokeObjectURL(url);
        resolve({ bytes: dataUrlToBytes(dataUrl), width, height });
      } catch (err) {
        URL.revokeObjectURL(url);
        reject(err);
      }
    };
    img.onerror = () => {
      URL.revokeObjectURL(url);
      reject(new Error(tr('pdf_image_error')));
    };
    img.src = url;
  });
}

function renderSvgToJpeg(svgText, maxWidth = 1500) {
  return renderSvgToImage(svgText, { maxWidth, mime: 'image/jpeg', quality: 0.92 });
}

function renderSvgToPng(svgText, maxWidth = 1800) {
  return renderSvgToImage(svgText, { maxWidth, mime: 'image/png', quality: 1 });
}

function buildPlanPdf(pages, imagePages = []) {
  const pageWidth = 595;
  const pageHeight = 842;
  const marginX = 42;
  const topY = 796;
  const lineHeight = 13;
  const objects = [
    '',
    '',
    '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
  ];
  const pageObjectNumbers = [];

  const addTextPage = (currentLines) => {
    const content = [];
    let cursorY = topY;
    currentLines.forEach((line, index) => {
      const size = index === 0 && pageObjectNumbers.length === 0 ? 16 : 9;
      const leading = index === 0 && pageObjectNumbers.length === 0 ? 20 : lineHeight;
      content.push(`BT /F1 ${size} Tf 1 0 0 1 ${marginX} ${cursorY} Tm (${escapePdfString(line)}) Tj ET`);
      cursorY -= leading;
    });
    const stream = content.join('\n');
    const contentObj = objects.length + 1;
    objects.push(`<< /Length ${stream.length} >>\nstream\n${stream}\nendstream`);
    const pageObj = objects.length + 1;
    objects.push(`<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${pageWidth} ${pageHeight}] /Resources << /Font << /F1 3 0 R >> >> /Contents ${contentObj} 0 R >>`);
    pageObjectNumbers.push(pageObj);
  };

  pages.forEach((pageLines) => addTextPage(pageLines));

  const addImagePage = (title, image) => {
    if (!image?.bytes?.length) return;
    const imageObj = objects.length + 1;
    const hex = bytesToHex(image.bytes);
    objects.push(`<< /Type /XObject /Subtype /Image /Width ${image.width} /Height ${image.height} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter [/ASCIIHexDecode /DCTDecode] /Length ${hex.length} >>\nstream\n${hex}\nendstream`);
    const maxW = pageWidth - 60;
    const maxH = pageHeight - 90;
    const scale = Math.min(maxW / image.width, maxH / image.height);
    const drawW = image.width * scale;
    const drawH = image.height * scale;
    const drawX = (pageWidth - drawW) / 2;
    const drawY = (pageHeight - drawH) / 2 - 12;
    const stream = [
      `BT /F1 14 Tf 1 0 0 1 ${marginX} 806 Tm (${escapePdfString(title)}) Tj ET`,
      `q ${drawW.toFixed(2)} 0 0 ${drawH.toFixed(2)} ${drawX.toFixed(2)} ${drawY.toFixed(2)} cm /PlanImage Do Q`,
    ].join('\n');
    const contentObj = objects.length + 1;
    objects.push(`<< /Length ${stream.length} >>\nstream\n${stream}\nendstream`);
    const pageObj = objects.length + 1;
    objects.push(`<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${pageWidth} ${pageHeight}] /Resources << /Font << /F1 3 0 R >> /XObject << /PlanImage ${imageObj} 0 R >> >> /Contents ${contentObj} 0 R >>`);
    pageObjectNumbers.push(pageObj);
  };

  imagePages.forEach(({ title, image }) => addImagePage(title, image));

  objects[0] = '<< /Type /Catalog /Pages 2 0 R >>';
  objects[1] = `<< /Type /Pages /Kids [${pageObjectNumbers.map((num) => `${num} 0 R`).join(' ')}] /Count ${pageObjectNumbers.length} >>`;

  let pdf = '%PDF-1.4\n';
  const offsets = [0];
  objects.forEach((body, index) => {
    offsets.push(pdf.length);
    pdf += `${index + 1} 0 obj\n${body}\nendobj\n`;
  });
  const xrefOffset = pdf.length;
  pdf += `xref\n0 ${objects.length + 1}\n0000000000 65535 f \n`;
  offsets.slice(1).forEach((offset) => {
    pdf += `${String(offset).padStart(10, '0')} 00000 n \n`;
  });
  pdf += `trailer\n<< /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${xrefOffset}\n%%EOF`;
  return pdf;
}

function collectPlanPdfPages() {
  const planPanel = root.querySelector('[data-panel="plan"]');
  const calcPanel = root.querySelector('[data-panel="calcs"]');
  const generatedAt = formatDateTime(new Date());
  const planStats = [];
  planPanel?.querySelectorAll('.stat-row').forEach((row) => {
    const label = row.querySelector('span')?.textContent || '';
    const value = row.querySelector('strong')?.textContent || '';
    planStats.push(`${label}: ${value}`);
  });
  const angleLines = [];
  calcPanel?.querySelectorAll('.stat-row').forEach((row) => {
    const label = row.querySelector('span')?.textContent || '';
    const value = row.querySelector('strong')?.textContent || '';
    if (/pente|angle|retrait|coupe|biseau|lame|trait|slope|inset|cut|bevel|kerf/i.test(label)) {
      angleLines.push(`${label}: ${value}`);
    }
  });
  const pages = [];
  calcPanel?.querySelectorAll('.cut-row').forEach((row, index) => {
    const name = row.querySelector('span')?.textContent || '';
    const qty = row.querySelector('strong')?.textContent || '';
    const dims = row.querySelector('small')?.textContent || '';
    const note = row.querySelector('em')?.textContent || '';
    const page = [
      tr('plan_piece_title', { index: index + 1, name }),
      tr('generated_at', { date: generatedAt }),
      '',
      tr('identification'),
      `${tr('name')}: ${name}`,
      `${tr('quantity')}: ${qty}`,
      `${tr('dimensions')}: ${dims}`,
      `${tr('piece_cuts')}: ${note || tr('default_piece_cut')}`,
      '',
      tr('model_angles'),
      ...angleLines,
      '',
      tr('cut_plan_params'),
      ...planStats,
      '',
      tr('fabrication_note'),
      tr('fabrication_note_body'),
    ];
    pages.push(page.flatMap((line) => wrapPdfLine(line)));
  });
  if (!pages.length) {
    pages.push([
      tr('cut_plan_title'),
      tr('generated_at', { date: generatedAt }),
      '',
      tr('no_piece_found'),
    ]);
  }
  return pages;
}

function collectPlanPieces() {
  const calcPanel = root.querySelector('[data-panel="calcs"]');
  const pieces = [];
  Array.from(calcPanel?.querySelectorAll('.cut-row') || []).forEach((row) => {
    const rawName = row.querySelector('span')?.textContent || '';
    const rawQty = Number.parseInt(row.querySelector('strong')?.textContent || '1', 10);
    const qty = Number.isFinite(rawQty) && rawQty > 0 ? rawQty : 1;
    const dims = row.querySelector('small')?.textContent || '';
    const note = row.querySelector('em')?.textContent || '';
    const normalized = cleanPdfText(rawName).toLowerCase();
    let names = [rawName];
    if ((normalized === 'facade' || normalized === 'façade') && qty >= 2) names = [tr('front_façade'), tr('back_façade')];
    else if ((normalized === 'cote' || normalized === 'côté' || normalized === 'side') && qty >= 2) names = [tr('left_side'), tr('right_side')];
    else if ((normalized === 'toit' || normalized === 'roof') && qty >= 2) names = [tr('left_roof'), tr('right_roof')];
    else if (qty > 1) names = Array.from({ length: qty }, (_, i) => `${rawName} ${i + 1}`);
    names.forEach((name) => {
      pieces.push({
        index: pieces.length,
        name,
        qty: '1',
        dims,
        note,
        sourceName: rawName,
      });
    });
  });
  return pieces.map((piece, index) => ({ ...piece, index }));
}

function collectAngleLines() {
  const calcPanel = root.querySelector('[data-panel="calcs"]');
  return Array.from(calcPanel?.querySelectorAll('.stat-row') || [])
    .map((row) => ({
      label: row.querySelector('span')?.textContent || '',
      value: row.querySelector('strong')?.textContent || '',
    }))
    .filter((item) => /pente|angle|retrait|coupe|biseau|lame|trait|slope|inset|cut|bevel|kerf/i.test(item.label))
    .map((item) => `${item.label}: ${item.value}`);
}

function drawWrappedCanvasText(ctx, text, x, y, maxWidth, lineHeight) {
  const words = cleanPdfText(text).split(' ').filter(Boolean);
  let line = '';
  words.forEach((word) => {
    const test = line ? `${line} ${word}` : word;
    if (ctx.measureText(test).width > maxWidth && line) {
      ctx.fillText(line, x, y);
      y += lineHeight;
      line = word;
    } else {
      line = test;
    }
  });
  if (line) {
    ctx.fillText(line, x, y);
    y += lineHeight;
  }
  return y;
}

function renderPieceCard(piece, angleLines, mime = 'image/jpeg') {
  const canvas = document.createElement('canvas');
  canvas.width = 1700;
  canvas.height = 1100;
  const ctx = canvas.getContext('2d');
  ctx.fillStyle = '#fffaf1';
  ctx.fillRect(0, 0, canvas.width, canvas.height);
  ctx.strokeStyle = '#b56f18';
  ctx.lineWidth = 5;
  ctx.strokeRect(36, 36, canvas.width - 72, canvas.height - 72);

  ctx.fillStyle = '#24211d';
  ctx.font = 'bold 44px monospace';
  ctx.fillText(cleanPdfText(tr('piece_card_title', { index: piece.index + 1, name: piece.name })), 70, 105);
  ctx.font = '24px monospace';
  ctx.fillStyle = '#6d6255';
  ctx.fillText(`${cleanPdfText(tr('quantity'))}: ${cleanPdfText(piece.qty)}`, 70, 150);
  ctx.fillText(`${cleanPdfText(tr('dimensions'))}: ${cleanPdfText(piece.dims)}`, 70, 190);

  const shapeX = 90;
  const shapeY = 280;
  const shapeW = 760;
  const shapeH = 500;
  const normalizedName = cleanPdfText(piece.name).toLowerCase();
  ctx.fillStyle = '#d4a574';
  ctx.strokeStyle = '#7b4308';
  ctx.lineWidth = 4;
  if (/facade|façade/.test(normalizedName)) {
    ctx.beginPath();
    ctx.moveTo(shapeX, shapeY + shapeH);
    ctx.lineTo(shapeX + shapeW, shapeY + shapeH);
    ctx.lineTo(shapeX + shapeW, shapeY + shapeH * 0.35);
    ctx.lineTo(shapeX + shapeW / 2, shapeY);
    ctx.lineTo(shapeX, shapeY + shapeH * 0.35);
    ctx.closePath();
    ctx.fill();
    ctx.stroke();
    if (/avant|front/.test(normalizedName) && params.door !== 'none') {
      const holeX = shapeX + shapeW * (Number(params.doorPX || 50) / 100);
      const holeY = shapeY + shapeH * (1 - Number(params.doorPY || 50) / 100);
      const holeW = Math.max(42, Math.min(shapeW * 0.42, Number(params.doorW || 38) * 4.2));
      const holeH = Math.max(42, Math.min(shapeH * 0.48, Number(params.doorH || 38) * 4.2));
      ctx.save();
      ctx.fillStyle = '#fffaf1';
      ctx.strokeStyle = '#24211d';
      ctx.lineWidth = 5;
      if (params.door === 'round') {
        ctx.beginPath();
        ctx.ellipse(holeX, holeY, holeW / 2, holeH / 2, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      } else if (params.door === 'pentagon') {
        ctx.beginPath();
        ctx.moveTo(holeX - holeW / 2, holeY + holeH / 2);
        ctx.lineTo(holeX + holeW / 2, holeY + holeH / 2);
        ctx.lineTo(holeX + holeW / 2, holeY - holeH * 0.12);
        ctx.lineTo(holeX, holeY - holeH / 2);
        ctx.lineTo(holeX - holeW / 2, holeY - holeH * 0.12);
        ctx.closePath();
        ctx.fill();
        ctx.stroke();
      } else {
        ctx.fillRect(holeX - holeW / 2, holeY - holeH / 2, holeW, holeH);
        ctx.strokeRect(holeX - holeW / 2, holeY - holeH / 2, holeW, holeH);
      }
      if (params.perch) {
        const perchY = holeY + holeH / 2 + Math.max(28, Number(params.perchOff || 15) * 2.2);
        ctx.beginPath();
        ctx.ellipse(holeX, perchY, 28, 16, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
      }
      ctx.restore();
    }
  } else if (/perchoir|perch/.test(normalizedName)) {
    ctx.beginPath();
    ctx.roundRect(shapeX, shapeY + shapeH * 0.38, shapeW, shapeH * 0.24, 80);
    ctx.fill();
    ctx.stroke();
  } else {
    ctx.fillRect(shapeX, shapeY, shapeW, shapeH);
    ctx.strokeRect(shapeX, shapeY, shapeW, shapeH);
  }

  ctx.strokeStyle = '#24211d';
  ctx.lineWidth = 2;
  ctx.beginPath();
  ctx.moveTo(shapeX, shapeY + shapeH + 40);
  ctx.lineTo(shapeX + shapeW, shapeY + shapeH + 40);
  ctx.moveTo(shapeX, shapeY + shapeH + 30);
  ctx.lineTo(shapeX, shapeY + shapeH + 50);
  ctx.moveTo(shapeX + shapeW, shapeY + shapeH + 30);
  ctx.lineTo(shapeX + shapeW, shapeY + shapeH + 50);
  ctx.stroke();

  ctx.fillStyle = '#24211d';
  ctx.font = '24px monospace';
  ctx.fillText(cleanPdfText(piece.dims), shapeX + 10, shapeY + shapeH + 76);
  ctx.font = '18px monospace';
  ctx.fillStyle = '#6d6255';
  ctx.fillText(cleanPdfText(tr('indicative_diagram')), shapeX, shapeY + shapeH + 112);

  const textX = 960;
  const textWidth = 620;
  let y = 280;
  ctx.fillStyle = '#24211d';
  ctx.font = 'bold 26px monospace';
  ctx.fillText(cleanPdfText(tr('cuts_and_angles')), textX, y);
  y += 42;
  ctx.font = '23px monospace';
  y = drawWrappedCanvasText(ctx, piece.note || tr('default_piece_cut'), textX, y, textWidth, 32);
  y += 24;
  ctx.font = 'bold 24px monospace';
  ctx.fillText(cleanPdfText(tr('model_angles_short')), textX, y);
  y += 36;
  ctx.font = '19px monospace';
  angleLines.slice(0, 10).forEach((line) => {
    y = drawWrappedCanvasText(ctx, line, textX, y, textWidth, 26);
  });

  return {
    bytes: dataUrlToBytes(canvas.toDataURL(mime, mime === 'image/jpeg' ? 0.92 : 1)),
    width: canvas.width,
    height: canvas.height,
  };
}

function renderExplosionImage(mime = 'image/png') {
  const exportParams = { ...params, explode: Math.max(Number(params.explode || 0), 72), mode: 'solid' };
  const payload = parseResponse(scene_meshes_json(stringifyParamsForPreview(exportParams)));
  if (!payload?.meshes?.length) throw new Error(tr('exploded_mesh_missing'));

  const width = 1600;
  const height = 1100;
  const scene = new THREE.Scene();
  scene.background = new THREE.Color('#fffaf1');
  const camera = new THREE.PerspectiveCamera(38, width / height, 1, 6000);
  const renderer = new THREE.WebGLRenderer({ antialias: true, preserveDrawingBuffer: true });
  renderer.setPixelRatio(1);
  renderer.setSize(width, height);
  scene.add(new THREE.AmbientLight(0xffffff, 0.55));
  const key = new THREE.DirectionalLight(0xfff4df, 1.0);
  key.position.set(360, 520, 340);
  scene.add(key);
  const fill = new THREE.DirectionalLight(0xdcecff, 0.45);
  fill.position.set(-320, 220, -360);
  scene.add(fill);

  const group = new THREE.Group();
  const disposables = [];
  const labelPoints = [];
  payload.meshes.forEach((m) => {
    if (!m.vertices || m.vertices.length < 9) return;
    const geo = new THREE.BufferGeometry();
    geo.setAttribute('position', new THREE.Float32BufferAttribute(m.vertices, 3));
    geo.computeVertexNormals();
    const mat = new THREE.MeshPhongMaterial({
      color: new THREE.Color(m.color || '#d4a574'),
      side: THREE.DoubleSide,
      shininess: 18,
      specular: 0x222222,
    });
    const mesh = new THREE.Mesh(geo, mat);
    group.add(mesh);
    const edges = new THREE.EdgesGeometry(geo, 18);
    const line = new THREE.LineSegments(edges, new THREE.LineBasicMaterial({ color: 0x6b4320 }));
    group.add(line);
    const meshBox = new THREE.Box3().setFromObject(mesh);
    labelPoints.push({
      name: m.name || m.key || tr('piece_default'),
      point: meshBox.getCenter(new THREE.Vector3()),
    });
    disposables.push(geo, mat, edges, line.material);
  });
  scene.add(group);
  const box = new THREE.Box3().setFromObject(group);
  const center = box.getCenter(new THREE.Vector3());
  const size = box.getSize(new THREE.Vector3());
  group.position.sub(center);
  const maxSize = Math.max(size.x, size.y, size.z, 1);
  camera.position.set(maxSize * 1.1, maxSize * 0.85, maxSize * 1.55);
  camera.lookAt(0, 0, 0);
  camera.updateMatrixWorld(true);
  renderer.render(scene, camera);
  const canvas = document.createElement('canvas');
  canvas.width = width;
  canvas.height = height;
  const ctx = canvas.getContext('2d');
  ctx.drawImage(renderer.domElement, 0, 0);
  ctx.font = 'bold 30px monospace';
  ctx.textBaseline = 'middle';
  labelPoints.forEach((item) => {
    const p = item.point.clone().add(group.position).project(camera);
    const x = (p.x * 0.5 + 0.5) * width;
    const y = (-p.y * 0.5 + 0.5) * height;
    if (!Number.isFinite(x) || !Number.isFinite(y)) return;
    const label = cleanPdfText(item.name);
    const metrics = ctx.measureText(label);
    const padX = 10;
    const boxW = metrics.width + padX * 2;
    const boxH = 38;
    const bx = Math.max(8, Math.min(width - boxW - 8, x - boxW / 2));
    const by = Math.max(8, Math.min(height - boxH - 8, y - 24));
    ctx.fillStyle = 'rgba(255, 250, 241, 0.86)';
    ctx.strokeStyle = '#b56f18';
    ctx.lineWidth = 2;
    ctx.fillRect(bx, by, boxW, boxH);
    ctx.strokeRect(bx, by, boxW, boxH);
    ctx.fillStyle = '#24211d';
    ctx.fillText(label, bx + padX, by + boxH / 2);
  });
  const dataUrl = canvas.toDataURL(mime, mime === 'image/jpeg' ? 0.92 : 1);
  disposables.forEach((item) => item.dispose && item.dispose());
  renderer.dispose();
  return { bytes: dataUrlToBytes(dataUrl), width, height };
}

async function buildPlanPdfDownload() {
  const payload = parseResponse(plan_preview_svg(stringifyParamsForShell(params)));
  if (!payload?.svg) return '';
  const planImage = await renderSvgToJpeg(payload.svg);
  const angleLines = collectAngleLines();
  const pieceImages = collectPlanPieces().map((piece) => ({
    title: tr('piece_card_title', { index: piece.index + 1, name: piece.name }),
    image: renderPieceCard(piece, angleLines, 'image/jpeg'),
  }));
  const explosionImage = renderExplosionImage('image/jpeg');
  return buildPlanPdf([], [
    ...pieceImages,
    { title: tr('exploded_assembly'), image: explosionImage },
    { title: tr('cut_plan_title'), image: planImage },
  ]);
}

async function buildPlanPngDownload() {
  const payload = parseResponse(plan_preview_svg(stringifyParamsForShell(params)));
  if (!payload?.svg) return null;
  return (await renderSvgToPng(payload.svg)).bytes;
}

function buildExplosionPngDownload() {
  return renderExplosionImage('image/png').bytes;
}

function exportText(filename, type, producer, emptyMessage) {
  try {
    const text = producer();
    if (!text || !String(text).length) {
      setExportStatus(emptyMessage, 'warn');
      return;
    }
    download(String(text), filename, type);
    setExportStatus(tr('file_created_simple_chars', { filename, size: formatCountText(String(text).length) }), 'ok');
  } catch (err) {
    console.error(err);
    setExportStatus(tr('export_error', { error: err?.message || err }), 'error');
  }
}

function parseResponse(raw) {
  try {
    const obj = typeof raw === 'string' ? JSON.parse(raw) : raw;
    return obj && obj.ok ? obj.payload : null;
  } catch {
    return null;
  }
}

function captureUiState() {
  const scroller = root.querySelector('.tab-scroll');
  const accountModal = root.querySelector('[data-account-modal]');
  const active = document.activeElement;
  const focus = active && active.dataset ? {
    param: active.dataset.param || null,
    paramNumber: active.dataset.paramNumber || null,
    decoParam: active.dataset.decoParam || null,
    decoNumber: active.dataset.decoNumber || null,
    choice: active.dataset.choice || null,
    decoQuality: active.dataset.decoQuality || null,
    bool: active.dataset.bool || null,
    decoBool: active.dataset.decoBool || null,
    decoTarget: active.hasAttribute('data-deco-target'),
    panelPreset: active.hasAttribute('data-panel-preset'),
  } : null;
  return {
    scrollTop: scroller ? scroller.scrollTop : 0,
    modalOpen: Boolean(accountModal && !accountModal.hidden),
    focus,
  };
}

function restoreUiState(state) {
  if (!state) return;
  const scroller = root.querySelector('.tab-scroll');
  if (scroller) scroller.scrollTop = state.scrollTop || 0;
  if (!state.focus) return;

  let selector = null;
  if (state.focus.param) selector = `[data-param="${state.focus.param}"]`;
  if (state.focus.paramNumber) selector = `[data-param-number="${state.focus.paramNumber}"]`;
  if (state.focus.decoParam) selector = `[data-deco-param="${state.focus.decoParam}"]`;
  if (state.focus.decoNumber) selector = `[data-deco-number="${state.focus.decoNumber}"]`;
  if (state.focus.choice) selector = `[data-choice="${state.focus.choice}"]`;
  if (state.focus.decoQuality) selector = `[data-deco-quality="${state.focus.decoQuality}"]`;
  if (state.focus.bool) selector = `[data-bool="${state.focus.bool}"]`;
  if (state.focus.decoBool) selector = `[data-deco-bool="${state.focus.decoBool}"]`;
  if (state.focus.decoTarget) selector = '[data-deco-target]';
  if (state.focus.panelPreset) selector = '[data-panel-preset]';
  const target = selector ? root.querySelector(selector) : null;
  if (target && typeof target.focus === 'function') {
    target.focus({ preventScroll: true });
  }
}

function loadViewerControlsPosition() {
  try {
    const value = JSON.parse(localStorage.getItem(VIEWER_CONTROLS_POSITION_KEY) || 'null');
    if (Number.isFinite(value?.x) && Number.isFinite(value?.y)) {
      return { x: Number(value.x), y: Number(value.y) };
    }
  } catch (_) {
    // Invalid persisted UI state falls back to the default top-right position.
  }
  return null;
}

function persistViewerControlsPosition() {
  try {
    if (viewerControlsPosition) {
      localStorage.setItem(VIEWER_CONTROLS_POSITION_KEY, JSON.stringify(viewerControlsPosition));
    } else {
      localStorage.removeItem(VIEWER_CONTROLS_POSITION_KEY);
    }
  } catch (_) {
    // Moving the palette still works when browser storage is unavailable.
  }
}

function placeViewerControls(panel, workspace, x, y, persist = false) {
  if (!panel || !workspace) return;
  const margin = 8;
  const maxX = Math.max(margin, workspace.clientWidth - panel.offsetWidth - margin);
  const maxY = Math.max(margin, workspace.clientHeight - panel.offsetHeight - margin);
  const nextX = Math.round(Math.max(margin, Math.min(maxX, Number(x) || 0)));
  const nextY = Math.round(Math.max(margin, Math.min(maxY, Number(y) || 0)));
  panel.style.left = `${nextX}px`;
  panel.style.top = `${nextY}px`;
  panel.style.right = 'auto';
  viewerControlsPosition = { x: nextX, y: nextY };
  if (persist) persistViewerControlsPosition();
}

function resetViewerControlsPosition(panel) {
  viewerControlsPosition = null;
  persistViewerControlsPosition();
  panel.style.removeProperty('left');
  panel.style.removeProperty('top');
  panel.style.removeProperty('right');
}

function bindMovableViewerControls() {
  viewerControlsPanelCleanup?.();
  viewerControlsPanelCleanup = null;
  const workspace = root.querySelector('.workspace');
  const panel = root.querySelector('[data-viewer-controls]');
  const handle = panel?.querySelector('[data-viewer-controls-handle]');
  if (!workspace || !panel || !handle) return;

  const constrainStoredPosition = () => {
    if (viewerControlsPosition) {
      placeViewerControls(panel, workspace, viewerControlsPosition.x, viewerControlsPosition.y);
    }
  };
  constrainStoredPosition();

  let pointerId = null;
  let startPointerX = 0;
  let startPointerY = 0;
  let startPanelX = 0;
  let startPanelY = 0;

  const onPointerDown = (event) => {
    if (event.pointerType === 'mouse' && event.button !== 0) return;
    const workspaceRect = workspace.getBoundingClientRect();
    const panelRect = panel.getBoundingClientRect();
    pointerId = event.pointerId;
    startPointerX = event.clientX;
    startPointerY = event.clientY;
    startPanelX = panelRect.left - workspaceRect.left;
    startPanelY = panelRect.top - workspaceRect.top;
    placeViewerControls(panel, workspace, startPanelX, startPanelY);
    handle.setPointerCapture?.(pointerId);
    panel.classList.add('is-dragging');
    event.preventDefault();
  };
  const onPointerMove = (event) => {
    if (pointerId !== event.pointerId) return;
    placeViewerControls(
      panel,
      workspace,
      startPanelX + event.clientX - startPointerX,
      startPanelY + event.clientY - startPointerY
    );
    event.preventDefault();
  };
  const finishPointerMove = (event) => {
    if (pointerId !== event.pointerId) return;
    if (handle.hasPointerCapture?.(pointerId)) handle.releasePointerCapture(pointerId);
    pointerId = null;
    panel.classList.remove('is-dragging');
    persistViewerControlsPosition();
  };
  const onKeyDown = (event) => {
    if (event.key === 'Home') {
      event.preventDefault();
      resetViewerControlsPosition(panel);
      return;
    }
    const directions = {
      ArrowLeft: [-1, 0],
      ArrowRight: [1, 0],
      ArrowUp: [0, -1],
      ArrowDown: [0, 1],
    };
    const direction = directions[event.key];
    if (!direction) return;
    event.preventDefault();
    const workspaceRect = workspace.getBoundingClientRect();
    const panelRect = panel.getBoundingClientRect();
    const currentX = panelRect.left - workspaceRect.left;
    const currentY = panelRect.top - workspaceRect.top;
    const step = event.shiftKey ? 1 : 12;
    placeViewerControls(
      panel,
      workspace,
      currentX + (direction[0] * step),
      currentY + (direction[1] * step),
      true
    );
  };

  handle.addEventListener('pointerdown', onPointerDown);
  handle.addEventListener('pointermove', onPointerMove);
  handle.addEventListener('pointerup', finishPointerMove);
  handle.addEventListener('pointercancel', finishPointerMove);
  handle.addEventListener('keydown', onKeyDown);
  const resizeObserver = typeof ResizeObserver === 'function'
    ? new ResizeObserver(constrainStoredPosition)
    : null;
  resizeObserver?.observe(workspace);
  resizeObserver?.observe(panel);
  if (!resizeObserver) window.addEventListener('resize', constrainStoredPosition);

  viewerControlsPanelCleanup = () => {
    resizeObserver?.disconnect();
    if (!resizeObserver) window.removeEventListener('resize', constrainStoredPosition);
    handle.removeEventListener('pointerdown', onPointerDown);
    handle.removeEventListener('pointermove', onPointerMove);
    handle.removeEventListener('pointerup', finishPointerMove);
    handle.removeEventListener('pointercancel', finishPointerMove);
    handle.removeEventListener('keydown', onKeyDown);
  };
}

function syncRangeControl(key, value) {
  const control = root.querySelector(`[data-param="${key}"]`)?.closest('.range-control')
    || root.querySelector(`[data-param-number="${key}"]`)?.closest('.range-control');
  if (!control) return;
  const range = control.querySelector(`[data-param="${key}"]`);
  const number = control.querySelector(`[data-param-number="${key}"]`);
  if (range) range.value = String(value);
  if (number) number.value = String(value);
}

function valueToParam(input) {
  const scale = Number(input.dataset.paramScale || 1);
  return Number(input.value) * (Number.isFinite(scale) ? scale : 1);
}

function decoValueToParam(input) {
  const scale = Number(input.dataset.decoScale || 1);
  return Number(input.value) * (Number.isFinite(scale) ? scale : 1);
}

function ensureDecos() {
  if (!params.panelPreset) params.panelPreset = 'auto';
  if (!params.thicknessPreset) params.thicknessPreset = '12';
  if (!params.decos || typeof params.decos !== 'object') params.decos = {};
  DECO_TARGET_KEYS.forEach((key) => {
    if (!params.decos[key]) {
      params.decos[key] = {
        enabled: false,
        sourceType: '',
        sourceText: '',
        sourceData: '',
        sourceName: '',
        sourceBytes: 0,
        mode: 'heightmap',
        w: 60,
        h: 60,
        posX: 50,
        posY: 50,
        rotation: 0,
        depth: 2,
        bevel: 0,
        smooth: 25,
        threshold: 2,
        invert: false,
        resolution: 64,
        removeBg: false,
        clipToPanel: true,
        lockProportions: false,
      };
    }
    if (params.decos[key].smooth === undefined) params.decos[key].smooth = 25;
    if (params.decos[key].threshold === undefined) params.decos[key].threshold = 2;
    if (params.decos[key].removeBg === undefined) params.decos[key].removeBg = false;
    if (params.decos[key].clipToPanel === undefined) params.decos[key].clipToPanel = true;
    if (params.decos[key].lockProportions === undefined) params.decos[key].lockProportions = false;
    if (params.decos[key].sourceName === undefined) params.decos[key].sourceName = '';
    if (params.decos[key].sourceBytes === undefined) params.decos[key].sourceBytes = 0;
    if (params.decos[key].sourceType === 'stl') {
      params.decos[key].mode = 'stl';
    }
    if (!params.decos[key].sourceData && params.decos[key].sourceType !== 'svg') {
      params.decos[key].mode = 'heightmap';
    }
  });
  if (!params.decorActive || !params.decos[params.decorActive]) params.decorActive = 'front';
}

function activeDeco() {
  ensureDecos();
  return params.decos[params.decorActive];
}

function syncDecoControl(key, value) {
  const control = root.querySelector(`[data-deco-param="${key}"]`)?.closest('.range-control')
    || root.querySelector(`[data-deco-number="${key}"]`)?.closest('.range-control');
  if (!control) return;
  const range = control.querySelector(`[data-deco-param="${key}"]`);
  const number = control.querySelector(`[data-deco-number="${key}"]`);
  if (range) range.value = String(value);
  if (number) number.value = String(value);
}

function syncDecoControlToParam(key, value) {
  const control = root.querySelector(`[data-deco-param="${key}"]`)?.closest('.range-control')
    || root.querySelector(`[data-deco-number="${key}"]`)?.closest('.range-control');
  if (!control) return;
  const input = control.querySelector(`[data-deco-param="${key}"]`)
    || control.querySelector(`[data-deco-number="${key}"]`);
  const scale = Number(input?.dataset?.decoScale || 1);
  const displayValue = Number(value) / (Number.isFinite(scale) && scale > 0 ? scale : 1);
  syncDecoControl(key, displayValue);
}

function applyDecoDimensionValue(deco, key, nextValue) {
  if (!deco || !['w', 'h'].includes(key) || !Number.isFinite(nextValue)) return [key];
  if (!deco.lockProportions) {
    deco[key] = Math.max(DECO_SIZE_MIN_MM, Math.min(DECO_SIZE_MAX_MM, nextValue));
    return [key];
  }

  const otherKey = key === 'w' ? 'h' : 'w';
  const current = Number(deco[key]);
  const other = Number(deco[otherKey]);
  if (!Number.isFinite(current) || current <= 0 || !Number.isFinite(other) || other <= 0) {
    deco[key] = Math.max(DECO_SIZE_MIN_MM, Math.min(DECO_SIZE_MAX_MM, nextValue));
    return [key];
  }

  let factor = nextValue / current;
  if (!Number.isFinite(factor) || factor <= 0) factor = 1;
  const minFactor = Math.max(DECO_SIZE_MIN_MM / current, DECO_SIZE_MIN_MM / other);
  const maxFactor = Math.min(DECO_SIZE_MAX_MM / current, DECO_SIZE_MAX_MM / other);
  factor = Math.max(minFactor, Math.min(maxFactor, factor));
  deco[key] = current * factor;
  deco[otherKey] = other * factor;
  return [key, otherKey];
}

function setDecoNumericParam(deco, key, value) {
  if (['w', 'h'].includes(key)) {
    return applyDecoDimensionValue(deco, key, value);
  }
  deco[key] = value;
  return [key];
}

function normalizeDependentParams(changedKey) {
  if (changedKey === 'slope' && Math.abs(Number(params.slope) - 45) > 0.001) {
    params.ridge = 'miter';
  }
}

function refreshGeneratedViews() {
  if (hasAdaptiveStlPreview()) {
    stlInteractionPreviewActive = true;
    if (stlInteractionRenderTimer !== null) clearTimeout(stlInteractionRenderTimer);
    stlInteractionRenderTimer = setTimeout(() => {
      stlInteractionRenderTimer = null;
      stlInteractionPreviewActive = false;
      renderViewer();
    }, 180);
  }
  if (decoViewRefreshFrame !== null) return;
  decoViewRefreshFrame = requestAnimationFrame(() => {
    decoViewRefreshFrame = null;
    renderViewer();
  });
}

async function refreshDecoRasterIfNeeded(deco) {
  if (!deco || deco.sourceType !== 'svg' || !deco.sourceText) return;
  const size = decoRasterSize(deco);
  deco.sourceText = assertSafeSvgText(deco.sourceText);
  deco.sourceData = await rasterizeSvgToPngBase64(deco.sourceText, size);
}

function decoPreviewSrc(deco) {
  if (!decoHasHeightmapSource(deco)) return '';
  const mime = DECO_PREVIEW_MIME_TYPES[deco.sourceType] || 'image/png';
  return `data:${mime};base64,${deco.sourceData}`;
}

function disposeDecoUploadPreview(clearCache = false) {
  decoUploadPreviewController?.dispose?.();
  decoUploadPreviewController = null;
  if (clearCache && decoUploadPreviewCache) {
    decoUploadPreviewCache.geometry?.dispose?.();
    decoUploadPreviewCache = null;
  }
}

function decoUploadPreviewGeometry(deco) {
  if (!deco?.sourceData || deco.sourceType !== 'stl') return null;
  if (decoUploadPreviewCache?.sourceData === deco.sourceData) return decoUploadPreviewCache.geometry;
  disposeDecoUploadPreview(true);
  const bytes = dataUrlToBytes(`data:model/stl;base64,${deco.sourceData}`);
  const preview = buildUploadedStlPreview(bytes);
  const {
    geometry,
    triangleCount,
    previewTriangleCount,
    metrics,
    previewSourceData,
    interactionPreviewSourceData,
  } = preview;
  setImportedStlRuntimeData(deco, {
    triangleCount,
    previewSourceData,
    interactionPreviewSourceData,
  });
  decoUploadPreviewCache = {
    sourceData: deco.sourceData,
    geometry,
    triangleCount,
    previewTriangleCount,
    metrics,
  };
  return geometry;
}

function updateDecoUploadUi() {
  const deco = activeDeco();
  const hasSource = decoHasSource(deco);
  const preview = root.querySelector('[data-deco-preview]');
  const dropzone = root.querySelector('[data-deco-dropzone]');
  const fileName = root.querySelector('[data-deco-file-name]');
  const fileMeta = root.querySelector('[data-deco-file-meta]');
  if (dropzone) {
    dropzone.classList.toggle('has-source', hasSource);
    dropzone.classList.toggle('is-empty', !hasSource);
  }
  if (preview) {
    disposeDecoUploadPreview(false);
    preview.replaceChildren();
    preview.classList.toggle('is-stl', hasSource && deco.sourceType === 'stl');
    if (hasSource && deco.sourceType === 'stl') {
      try {
        const geometry = decoUploadPreviewGeometry(deco);
        const previewFrame = importedStlPreviewFrame(decoUploadPreviewCache?.metrics);
        decoUploadPreviewController = renderDecorLibraryStlGeometry(preview, geometry, {
          minWidth: 180,
          minHeight: 190,
          fitPadding: 1.05,
          showEdges: (decoUploadPreviewCache?.triangleCount || 0) <= 60000,
          background: theme === 'dark' ? '#151b24' : '#eef1f4',
          color: theme === 'dark' ? 0xe09a3e : 0xa94c16,
          initialCameraDirection: previewFrame.direction,
          cameraUp: previewFrame.up,
        });
        const label = document.createElement('strong');
        label.className = 'deco-preview-badge';
        label.textContent = tr('decor_stl_preview');
        const hint = document.createElement('small');
        hint.className = 'deco-preview-hint';
        hint.textContent = tr('decor_preview_controls');
        preview.append(label, hint);
      } catch (error) {
        console.warn('decor STL preview failed', error);
        const label = document.createElement('span');
        label.textContent = tr('decor_library_error_preview');
        preview.appendChild(label);
      }
    } else if (hasSource) {
      disposeDecoUploadPreview(false);
      const img = document.createElement('img');
      img.src = decoPreviewSrc(deco);
      img.alt = tr('decor_preview_alt');
      preview.appendChild(img);
    } else {
      disposeDecoUploadPreview(true);
      const empty = document.createElement('span');
      empty.textContent = tr('decor_preview_empty');
      preview.appendChild(empty);
    }
  }
  if (fileName) {
    fileName.textContent = deco.sourceName || (hasSource ? deco.sourceType.toUpperCase() : '');
  }
  if (fileMeta) {
    const size = Number(deco.sourceBytes || 0);
    const sizeLabel = size > 0 && size < 1024 ? '< 1 Ko' : `${Math.round(size / 1024)} Ko`;
    const triangleCount = deco.sourceType === 'stl' && decoUploadPreviewCache?.sourceData === deco.sourceData
      ? Number(decoUploadPreviewCache.triangleCount || 0)
      : 0;
    const triangleLabel = triangleCount > 0
      ? `${triangleCount.toLocaleString(locale())} triangles`
      : '';
    const previewTriangleCount = Number(decoUploadPreviewCache?.previewTriangleCount || 0);
    const previewLabel = previewTriangleCount > 0 && previewTriangleCount < triangleCount
      ? tr('decor_stl_preview_count', { count: previewTriangleCount.toLocaleString(locale()) })
      : '';
    fileMeta.textContent = hasSource
      ? [deco.sourceType?.toUpperCase(), size > 0 ? sizeLabel : '', triangleLabel, previewLabel].filter(Boolean).join(' · ')
      : tr('deco_drop_placeholder');
  }
}

function disposeViewerObjects(state) {
  if (state.group) {
    state.scene.remove(state.group);
    state.group = null;
  }
  if (state.environment) {
    state.scene.remove(state.environment);
    state.environment = null;
  }
  state.disposables.forEach((item) => item.dispose && item.dispose());
  state.disposables = [];
}

function fitMainViewerToBounds(state, box) {
  const size = box.getSize(new THREE.Vector3());
  const radius = Math.max(size.length() / 2, 1);
  const width = Math.max(state.width, 320);
  const height = Math.max(state.height, 260);
  const distance = decorViewerFitDistance(state.camera, width, height, radius, 1.12);
  state.boundsRadius = radius;
  state.minDistance = radius * 0.7;
  state.maxDistance = radius * 14;
  cameraState.target.set(0, 0, 0);
  cameraState.dist = Math.min(state.maxDistance, Math.max(state.minDistance, distance));
  state.camera.near = Math.max(distance / 1000, 0.05);
  state.camera.far = distance + (radius * 24);
  state.camera.updateProjectionMatrix();
  state.hasFit = true;
  updateViewerCamera(state);
}

function updateViewerCamera(state) {
  const phi = Math.max(0.18, Math.min(Math.PI - 0.18, cameraState.phi));
  const x = cameraState.dist * Math.sin(phi) * Math.sin(cameraState.theta);
  const y = cameraState.dist * Math.cos(phi);
  const z = cameraState.dist * Math.sin(phi) * Math.cos(cameraState.theta);
  state.camera.position.set(
    cameraState.target.x + x,
    cameraState.target.y + y,
    cameraState.target.z + z,
  );
  state.camera.lookAt(cameraState.target);
}

function resizeViewer(state) {
  if (!state.mount) return;
  const rect = state.mount.getBoundingClientRect();
  const width = Math.max(320, Math.floor(rect.width));
  const height = Math.max(260, Math.floor(rect.height));
  if (state.width === width && state.height === height) return;
  state.width = width;
  state.height = height;
  state.camera.aspect = width / height;
  state.camera.updateProjectionMatrix();
  state.renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
  state.renderer.setSize(width, height);
}

function animateViewer(state) {
  if (viewerState !== state) return;
  resizeViewer(state);
  updateViewerCamera(state);
  state.renderer.render(state.scene, state.camera);
  frameId = requestAnimationFrame(() => animateViewer(state));
}

function bindViewerMount(state, mount) {
  if (state.mount === mount && state.renderer.domElement.parentElement === mount) return;
  if (state.unbindMount) {
    state.unbindMount();
    state.unbindMount = null;
  }
  state.mount = mount;
  mount.textContent = '';
  mount.appendChild(state.renderer.domElement);

  const onPointerDown = (event) => {
    state.dragging = true;
    state.panMode = event.shiftKey || event.button === 1 || event.button === 2;
    state.lastX = event.clientX;
    state.lastY = event.clientY;
    mount.setPointerCapture(event.pointerId);
  };
  const onPointerMove = (event) => {
    if (!state.dragging) return;
    const dx = event.clientX - state.lastX;
    const dy = event.clientY - state.lastY;
    state.lastX = event.clientX;
    state.lastY = event.clientY;
    if (state.panMode) {
      const panScale = cameraState.dist / Math.max(state.width, state.height, 1);
      cameraState.target.x -= dx * panScale;
      cameraState.target.y += dy * panScale;
    } else {
      cameraState.theta -= dx * 0.008;
      cameraState.phi += dy * 0.008;
    }
    updateViewerCamera(state);
  };
  const endDrag = (event) => {
    state.dragging = false;
    if (mount.hasPointerCapture?.(event.pointerId)) {
      mount.releasePointerCapture(event.pointerId);
    }
  };
  const onContextMenu = (event) => event.preventDefault();
  const onWheel = (event) => {
    event.preventDefault();
    const minDistance = state.minDistance || 80;
    const maxDistance = state.maxDistance || 4000;
    cameraState.dist = Math.max(minDistance, Math.min(maxDistance, cameraState.dist * (event.deltaY > 0 ? 1.08 : 0.92)));
    updateViewerCamera(state);
  };

  mount.addEventListener('pointerdown', onPointerDown);
  mount.addEventListener('pointermove', onPointerMove);
  mount.addEventListener('pointerup', endDrag);
  mount.addEventListener('pointercancel', endDrag);
  mount.addEventListener('contextmenu', onContextMenu);
  mount.addEventListener('wheel', onWheel, { passive: false });

  state.unbindMount = () => {
    mount.removeEventListener('pointerdown', onPointerDown);
    mount.removeEventListener('pointermove', onPointerMove);
    mount.removeEventListener('pointerup', endDrag);
    mount.removeEventListener('pointercancel', endDrag);
    mount.removeEventListener('contextmenu', onContextMenu);
    mount.removeEventListener('wheel', onWheel);
  };
  resizeViewer(state);
}

function createViewerState() {
  const scene = new THREE.Scene();
  const camera = new THREE.PerspectiveCamera(42, 1, 1, 5000);
  const renderer = new THREE.WebGLRenderer({ antialias: true });
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.toneMapping = THREE.ACESFilmicToneMapping;
  renderer.toneMappingExposure = 0.96;
  renderer.shadowMap.enabled = true;
  renderer.shadowMap.type = THREE.PCFSoftShadowMap;

  scene.add(new THREE.HemisphereLight(0xfffbf3, 0x313949, 0.95));
  const key = new THREE.DirectionalLight(0xffffff, 1.65);
  key.position.set(300, 420, 260);
  key.castShadow = true;
  key.shadow.mapSize.set(2048, 2048);
  scene.add(key);
  const fill = new THREE.DirectionalLight(0x9fc5ff, 0.5);
  fill.position.set(-260, 180, -260);
  scene.add(fill);
  const rim = new THREE.DirectionalLight(0xffc783, 0.35);
  rim.position.set(180, 120, -320);
  scene.add(rim);

  const state = {
    scene,
    camera,
    renderer,
    mount: null,
    unbindMount: null,
    group: null,
    environment: null,
    disposables: [],
    width: 0,
    height: 0,
    dragging: false,
    panMode: false,
    lastX: 0,
    lastY: 0,
    keyLight: key,
    boundsRadius: 1,
    minDistance: 80,
    maxDistance: 4000,
    hasFit: false,
  };
  frameId = requestAnimationFrame(() => animateViewer(state));
  return state;
}

function disposeViewerState() {
  if (frameId) cancelAnimationFrame(frameId);
  frameId = null;
  if (!viewerState) return;
  if (viewerState.unbindMount) viewerState.unbindMount();
  disposeViewerObjects(viewerState);
  viewerState.renderer.dispose();
  viewerState = null;
}

function meshBoundsSummary(vertices) {
  if (!vertices || vertices.length < 3) return null;
  let minX = Infinity;
  let minY = Infinity;
  let minZ = Infinity;
  let maxX = -Infinity;
  let maxY = -Infinity;
  let maxZ = -Infinity;
  for (let i = 0; i + 2 < vertices.length; i += 3) {
    const x = Number(vertices[i]);
    const y = Number(vertices[i + 1]);
    const z = Number(vertices[i + 2]);
    if (!Number.isFinite(x) || !Number.isFinite(y) || !Number.isFinite(z)) continue;
    minX = Math.min(minX, x);
    minY = Math.min(minY, y);
    minZ = Math.min(minZ, z);
    maxX = Math.max(maxX, x);
    maxY = Math.max(maxY, y);
    maxZ = Math.max(maxZ, z);
  }
  if (![minX, minY, minZ, maxX, maxY, maxZ].every(Number.isFinite)) return null;
  const round = (value) => Math.round(value * 100) / 100;
  return {
    min: [round(minX), round(minY), round(minZ)],
    max: [round(maxX), round(maxY), round(maxZ)],
    size: [round(maxX - minX), round(maxY - minY), round(maxZ - minZ)],
  };
}

function renderViewer() {
  const mount = document.getElementById('viewer');
  if (!mount) return;
  const active = params?.decorActive && params.decos ? params.decos[params.decorActive] : null;
  if (active?.sourceType === 'stl') {
    debugStlLog('renderViewer: active STL before WASM scene build', {
      target: params.decorActive,
      enabled: active.enabled,
      sourceName: active.sourceName,
      sourceBytes: active.sourceBytes,
      sourceDataChars: String(active.sourceData || '').length,
      w: active.w,
      h: active.h,
      depth: active.depth,
      posX: active.posX,
      posY: active.posY,
      rotation: active.rotation,
      clipToPanel: active.clipToPanel,
      viewMode: params.mode,
    });
  }
  const payload = parseResponse(scene_meshes_json(stringifyParamsForPreview(params)));
  if (!payload || !Array.isArray(payload.meshes)) {
    debugStlLog('renderViewer: invalid scene payload from WASM', {
      payload,
    });
    return;
  }
  if (STL_DEBUG_ENABLED && (active?.sourceType === 'stl'
    || payload.meshes.some((mesh) => String(mesh.key || '').startsWith('deco_')))) {
    const meshSummary = payload.meshes.map((mesh) => ({
      key: mesh.key,
      vertices: mesh.vertices?.length || 0,
      triangles: Math.floor((mesh.vertices?.length || 0) / 9),
      bounds: meshBoundsSummary(mesh.vertices),
    }));
    debugStlLog('renderViewer: WASM scene meshes', {
      meshSummary,
      decorMeshes: meshSummary.filter((mesh) => String(mesh.key || '').startsWith('deco_')),
    });
  }

  if (!viewerState) {
    try {
      viewerState = createViewerState();
    } catch (err) {
      console.warn('viewer_unavailable', err);
      mount.innerHTML = '';
      const fallback = document.createElement('div');
      fallback.className = 'viewer-fallback';
      fallback.textContent = tr('viewer_unavailable');
      mount.appendChild(fallback);
      return;
    }
  }

  bindViewerMount(viewerState, mount);
  const css = getComputedStyle(document.body);
  const viewerBg = css.getPropertyValue('--viewer-bg').trim() || '#13151c';
  const edgeColor = css.getPropertyValue('--edge').trim() || '#2a1e15';
  viewerState.scene.background = new THREE.Color(viewerBg);
  disposeViewerObjects(viewerState);

  const group = new THREE.Group();
  viewerState.scene.add(group);
  viewerState.group = group;
  const disposables = [];
  const baseBox = new THREE.Box3();
  const fullBox = new THREE.Box3();

  payload.meshes.forEach((m) => {
    if (!m.vertices || m.vertices.length < 9) return;
    const geo = new THREE.BufferGeometry();
    geo.setAttribute('position', new THREE.Float32BufferAttribute(m.vertices, 3));
    const edgesOnly = params.mode === 'edges';
    const meshKey = String(m.key || '');
    const isFacade = meshKey === 'front' || meshKey === 'back';
    const isDecor = meshKey.startsWith('deco_');
    geo.computeVertexNormals();
    const mat = new THREE.MeshStandardMaterial({
      color: new THREE.Color(isDecor ? '#d15b12' : (m.color || '#d4a574')),
      side: THREE.DoubleSide,
      wireframe: params.mode === 'wireframe',
      transparent: params.mode === 'xray',
      opacity: params.mode === 'xray' ? 0.28 : 1,
      depthWrite: params.mode !== 'xray',
      visible: !edgesOnly,
      roughness: isDecor ? 0.42 : 0.58,
      metalness: 0.02,
      flatShading: isDecor,
      emissive: isDecor ? new THREE.Color(0x2a1202) : new THREE.Color(0x000000),
      emissiveIntensity: isDecor ? 0.085 : 0,
      polygonOffset: isDecor,
      polygonOffsetFactor: isDecor ? -1.2 : 0,
      polygonOffsetUnits: isDecor ? -1.2 : 0,
    });
    const mesh = new THREE.Mesh(geo, mat);
    mesh.castShadow = true;
    mesh.receiveShadow = true;
    group.add(mesh);
    disposables.push(geo, mat);
    geo.computeBoundingBox();
    if (geo.boundingBox) {
      fullBox.union(geo.boundingBox);
      if (!isDecor) baseBox.union(geo.boundingBox);
    }

    if (isFacade && !edgesOnly) return;
    if (isDecor && (hasAdaptiveStlPreview()
      || geo.getAttribute('position').count > DECO_LIBRARY_EDGE_VERTEX_LIMIT) && !edgesOnly) return;
    const edges = new THREE.EdgesGeometry(geo, isDecor ? 30 : 18);
    const lines = new THREE.LineSegments(edges, new THREE.LineBasicMaterial({
      color: edgesOnly ? 0xd4a574 : edgeColor,
      transparent: params.mode === 'xray' || isDecor,
      opacity: params.mode === 'xray' ? 0.62 : (isDecor ? 0.34 : 1),
    }));
    group.add(lines);
    disposables.push(edges, lines.material);
  });
  viewerState.disposables = disposables;

  const box = fullBox.isEmpty() ? new THREE.Box3().setFromObject(group) : fullBox;
  const placementBox = baseBox.isEmpty() ? box : baseBox;
  const center = placementBox.getCenter(new THREE.Vector3());
  const size = box.getSize(new THREE.Vector3());
  group.position.sub(center);
  const radius = Math.max(size.length() / 2, 1);
  const environment = new THREE.Group();
  viewerState.scene.add(environment);
  viewerState.environment = environment;
  const gridSize = Math.max(radius * 3.1, 100);
  const groundY = (placementBox.min.y - center.y) - Math.max(radius * 0.025, 0.5);
  const gridMajor = new THREE.Color(theme === 'dark' ? 0x677184 : 0x9b8b77);
  const gridMinor = new THREE.Color(theme === 'dark' ? 0x343b48 : 0xd8cec0);
  const grid = new THREE.GridHelper(gridSize, 20, gridMajor, gridMinor);
  grid.position.y = groundY;
  grid.material.transparent = true;
  grid.material.opacity = theme === 'dark' ? 0.28 : 0.34;
  environment.add(grid);
  disposables.push(grid.geometry, grid.material);
  const shadowGeometry = new THREE.PlaneGeometry(gridSize, gridSize);
  const shadowMaterial = new THREE.ShadowMaterial({ color: 0x10141b, opacity: theme === 'dark' ? 0.34 : 0.18 });
  const shadowPlane = new THREE.Mesh(shadowGeometry, shadowMaterial);
  shadowPlane.rotation.x = -Math.PI / 2;
  shadowPlane.position.y = groundY - 0.01;
  shadowPlane.receiveShadow = true;
  environment.add(shadowPlane);
  disposables.push(shadowGeometry, shadowMaterial);

  const key = viewerState.keyLight;
  key.position.set(radius * 2.1, radius * 3.2, radius * 2.4);
  const shadowExtent = radius * 1.8;
  key.shadow.camera.left = -shadowExtent;
  key.shadow.camera.right = shadowExtent;
  key.shadow.camera.top = shadowExtent;
  key.shadow.camera.bottom = -shadowExtent;
  key.shadow.camera.near = Math.max(radius * 0.05, 0.1);
  key.shadow.camera.far = radius * 10;
  key.shadow.camera.updateProjectionMatrix();

  if (fitViewerOnNextRender || !viewerState.hasFit) {
    fitMainViewerToBounds(viewerState, box);
    fitViewerOnNextRender = false;
  } else {
    viewerState.boundsRadius = radius;
    viewerState.minDistance = radius * 0.7;
    viewerState.maxDistance = radius * 14;
    cameraState.dist = Math.min(viewerState.maxDistance, Math.max(viewerState.minDistance, cameraState.dist));
    viewerState.camera.near = Math.max(cameraState.dist / 1000, 0.05);
    viewerState.camera.far = cameraState.dist + (radius * 24);
    viewerState.camera.updateProjectionMatrix();
  }
  updateViewerCamera(viewerState);
  viewerState.renderer.render(viewerState.scene, viewerState.camera);
}

function updateTabs() {
  root.querySelectorAll('[data-tab]').forEach((button) => {
    const selected = button.dataset.tab === activeTab;
    button.classList.toggle('active', selected);
    button.setAttribute('aria-selected', selected ? 'true' : 'false');
    button.tabIndex = selected ? 0 : -1;
  });
  root.querySelectorAll('[data-panel]').forEach((panel) => {
    const selected = panel.dataset.panel === activeTab;
    panel.classList.toggle('active', selected);
    panel.hidden = !selected;
  });
}

function bindTabs() {
  const tabs = Array.from(root.querySelectorAll('[data-tab]'));
  const activate = (button, focus = false) => {
    if (!button) return;
    activeTab = button.dataset.tab;
    updateTabs();
    renderPlanPreview();
    if (focus) button.focus();
  };
  tabs.forEach((button) => {
    button.addEventListener('click', () => {
      activate(button);
    });
    button.addEventListener('keydown', (event) => {
      const index = tabs.indexOf(button);
      let next = null;
      if (event.key === 'ArrowRight') next = tabs[(index + 1) % tabs.length];
      if (event.key === 'ArrowLeft') next = tabs[(index - 1 + tabs.length) % tabs.length];
      if (event.key === 'Home') next = tabs[0];
      if (event.key === 'End') next = tabs[tabs.length - 1];
      if (next) {
        event.preventDefault();
        activate(next, true);
      }
    });
  });
  updateTabs();
}

function renderPlanPreview() {
  const target = document.getElementById('plan-preview');
  if (!target) return;
  const payload = parseResponse(plan_preview_svg(stringifyParamsForShell(params)));
  target.innerHTML = payload && payload.svg ? payload.svg : '';
  saveMeshReportToBrowser();
}

function render(options = {}) {
  const useCoarseStl = Boolean(options.coarseStl && hasAdaptiveStlPreview());
  if (stlInteractionRenderTimer !== null) {
    clearTimeout(stlInteractionRenderTimer);
    stlInteractionRenderTimer = null;
  }
  stlInteractionPreviewActive = useCoarseStl;
  if (decoViewRefreshFrame !== null) {
    cancelAnimationFrame(decoViewRefreshFrame);
    decoViewRefreshFrame = null;
  }
  const uiState = captureUiState();
  setDocumentLanguage();
  ensureDecos();
  disposeDecoUploadPreview(false);
  viewerControlsPanelCleanup?.();
  viewerControlsPanelCleanup = null;
  root.innerHTML = render_app_html(stringifyParamsForShell(params));
  applyTheme();
  enhanceAppIcons(root);
  applyExportCostLabels();
  bindMovableViewerControls();
  attachDecorLibraryPanel();

  const accountModal = root.querySelector('[data-account-modal]');
  const accountOpenButton = root.querySelector('[data-action="account-modal-open"]');
  const closeAccountModal = () => {
    if (!accountModal || accountModal.hidden) return;
    accountModal.classList.remove('is-open');
    accountModal.hidden = true;
    modalWasOpen = false;
    if (lastAccountFocus && document.contains(lastAccountFocus)) lastAccountFocus.focus();
  };
  const openAccountModal = () => {
    if (!accountModal) return;
    lastAccountFocus = document.activeElement;
    accountModal.hidden = false;
    accountModal.classList.add('is-open');
    modalWasOpen = true;
    refreshAccountState({ silent: true });
    accountModal.querySelector('.account-sheet')?.focus({ preventScroll: true });
  };
  accountOpenButton?.addEventListener('click', openAccountModal);
  accountModal?.querySelectorAll('[data-account-modal-close]').forEach((button) => {
    button.addEventListener('click', closeAccountModal);
  });
  accountModal?.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      event.preventDefault();
      closeAccountModal();
      return;
    }
    if (event.key !== 'Tab') return;
    const focusable = Array.from(accountModal.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'))
      .filter((el) => !el.disabled && el.offsetParent !== null);
    if (!focusable.length) return;
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  });

  root.querySelector('[data-action="account-login"]')?.addEventListener('click', () => {
    loginAccount();
  });
  root.querySelectorAll('[data-action="account-refresh"]').forEach((button) => {
    button.addEventListener('click', () => {
      refreshAccountState();
    });
  });
  root.querySelector('[data-action="account-logout"]')?.addEventListener('click', () => {
    logoutAccount();
  });
  root.querySelectorAll('[data-site-link]').forEach((link) => {
    const path = link.dataset.siteLink || '/';
    link.href = phpUrl(path);
  });
  root.querySelector('[data-account-ticket-list]')?.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-account-ticket-open]');
    if (!button) return;
    try {
      await loadAccountTicketDetail(button.dataset.accountTicketOpen);
    } catch (err) {
      accountState.error = tr('ticket_error', { error: err?.message || err });
      updateAccountDom();
    }
  });
  root.querySelector('[data-account-ticket-form]')?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    try {
      const payload = await apiRequest('/api/tickets', {
        method: 'POST',
        body: JSON.stringify({ subject: data.get('subject'), body: data.get('body') }),
      });
      event.currentTarget.reset();
      selectedAccountTicketId = payload.ticket_id || null;
      await loadAccountTickets({ openFirst: true });
      setExportStatus(tr('ticket_created'), 'ok');
    } catch (err) {
      accountState.error = tr('ticket_denied', { error: err?.message || err });
      updateAccountDom();
    }
  });
  root.querySelector('[data-account-ticket-reply-form]')?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!selectedAccountTicketId) return;
    const data = new FormData(event.currentTarget);
    try {
      const payload = await apiRequest(`/api/tickets/${selectedAccountTicketId}/messages`, {
        method: 'POST',
        body: JSON.stringify({ body: data.get('body') }),
      });
      event.currentTarget.reset();
      renderAccountTicketDetail(payload);
      await loadAccountTickets();
      setExportStatus(tr('ticket_reply_sent'), 'ok');
    } catch (err) {
      accountState.error = tr('ticket_reply_denied', { error: err?.message || err });
      updateAccountDom();
    }
  });
  root.querySelector('[data-action="account-ticket-toggle"]')?.addEventListener('click', async () => {
    if (!accountTicketDetail?.ticket || !selectedAccountTicketId) return;
    const status = accountTicketDetail.ticket.status === 'open' ? 'closed' : 'open';
    try {
      const payload = await apiRequest(`/api/tickets/${selectedAccountTicketId}/status`, {
        method: 'POST',
        body: JSON.stringify({ status }),
      });
      renderAccountTicketDetail(payload);
      await loadAccountTickets();
      setExportStatus(status === 'open' ? tr('ticket_reopened') : tr('ticket_closed'), 'ok');
    } catch (err) {
      accountState.error = tr('ticket_status_denied', { error: err?.message || err });
      updateAccountDom();
    }
  });
  [
    ['token-pricing', tr('pricing_info')],
  ].forEach(([action, message]) => {
    root.querySelector(`[data-action="${action}"]`)?.addEventListener('click', () => {
      setExportStatus(message, 'info');
    });
  });
  root.querySelectorAll('[data-action="lang-switch"]').forEach((button) => {
    button.addEventListener('click', () => {
      const next = normalizeLang(button.dataset.lang);
      params.lang = next;
      localStorage.setItem(LANG_KEY, next);
      render();
    });
  });

  root.querySelectorAll('[data-param]').forEach((input) => {
    input.addEventListener('input', () => {
      if (input.dataset.param === 'panelW' || input.dataset.param === 'panelH') params.panelPreset = 'custom';
      if (input.dataset.param === 'T') params.thicknessPreset = 'custom';
      params[input.dataset.param] = valueToParam(input);
      normalizeDependentParams(input.dataset.param);
      syncRangeControl(input.dataset.param, input.value);
      refreshGeneratedViews();
    });
    input.addEventListener('change', () => {
      if (input.dataset.param === 'panelW' || input.dataset.param === 'panelH') params.panelPreset = 'custom';
      if (input.dataset.param === 'T') params.thicknessPreset = 'custom';
      params[input.dataset.param] = valueToParam(input);
      normalizeDependentParams(input.dataset.param);
      syncRangeControl(input.dataset.param, input.value);
      render();
    });
  });

  root.querySelectorAll('[data-param-number]').forEach((input) => {
    input.addEventListener('input', () => {
      const value = valueToParam(input);
      if (!Number.isFinite(value)) return;
      if (input.dataset.paramNumber === 'panelW' || input.dataset.paramNumber === 'panelH') params.panelPreset = 'custom';
      if (input.dataset.paramNumber === 'T') params.thicknessPreset = 'custom';
      params[input.dataset.paramNumber] = value;
      normalizeDependentParams(input.dataset.paramNumber);
      syncRangeControl(input.dataset.paramNumber, input.value);
      refreshGeneratedViews();
    });
    input.addEventListener('change', () => {
      const value = valueToParam(input);
      if (!Number.isFinite(value)) return;
      if (input.dataset.paramNumber === 'panelW' || input.dataset.paramNumber === 'panelH') params.panelPreset = 'custom';
      if (input.dataset.paramNumber === 'T') params.thicknessPreset = 'custom';
      params[input.dataset.paramNumber] = value;
      normalizeDependentParams(input.dataset.paramNumber);
      syncRangeControl(input.dataset.paramNumber, input.value);
      render();
    });
  });

  root.querySelectorAll('[data-choice]').forEach((button) => {
    button.addEventListener('click', () => {
      params[button.dataset.choice] = button.dataset.value;
      render();
    });
  });

  root.querySelectorAll('[data-bool]').forEach((input) => {
    input.addEventListener('change', () => {
      params[input.dataset.bool] = input.checked;
      render();
    });
  });

  root.querySelector('[data-deco-target]')?.addEventListener('change', (event) => {
    ensureDecos();
    params.decorActive = event.target.value;
    render();
  });

  root.querySelectorAll('[data-deco-param]').forEach((input) => {
    input.addEventListener('input', () => {
      const deco = activeDeco();
      const key = input.dataset.decoParam;
      const value = decoValueToParam(input);
      if (!Number.isFinite(value)) return;
      const changedKeys = setDecoNumericParam(deco, key, value);
      changedKeys.forEach((changedKey) => syncDecoControlToParam(changedKey, deco[changedKey]));
      refreshGeneratedViews();
    });
    input.addEventListener('change', () => {
      const deco = activeDeco();
      const key = input.dataset.decoParam;
      const value = decoValueToParam(input);
      if (!Number.isFinite(value)) return;
      const changedKeys = setDecoNumericParam(deco, key, value);
      changedKeys.forEach((changedKey) => syncDecoControlToParam(changedKey, deco[changedKey]));
      if (key === 'resolution') {
        refreshDecoRasterIfNeeded(deco).finally(() => render());
      } else {
        render();
        if (deco.sourceType === 'stl') reportActiveStlExportStatus(`after ${key} change`);
      }
    });
  });

  root.querySelectorAll('[data-deco-number]').forEach((input) => {
    input.addEventListener('input', () => {
      const value = decoValueToParam(input);
      if (!Number.isFinite(value)) return;
      const deco = activeDeco();
      const key = input.dataset.decoNumber;
      const changedKeys = setDecoNumericParam(deco, key, value);
      changedKeys.forEach((changedKey) => syncDecoControlToParam(changedKey, deco[changedKey]));
      refreshGeneratedViews();
    });
    input.addEventListener('change', () => {
      const value = decoValueToParam(input);
      if (!Number.isFinite(value)) return;
      const deco = activeDeco();
      const key = input.dataset.decoNumber;
      const changedKeys = setDecoNumericParam(deco, key, value);
      changedKeys.forEach((changedKey) => syncDecoControlToParam(changedKey, deco[changedKey]));
      if (key === 'resolution') {
        refreshDecoRasterIfNeeded(deco).finally(() => render());
      } else {
        render();
        if (deco.sourceType === 'stl') reportActiveStlExportStatus(`after ${key} change`);
      }
    });
  });

  root.querySelectorAll('[data-deco-choice]').forEach((button) => {
    button.addEventListener('click', () => {
      const deco = activeDeco();
      deco[button.dataset.decoChoice] = button.dataset.value;
      render();
    });
  });

  root.querySelectorAll('[data-deco-quality]').forEach((button) => {
    button.addEventListener('click', () => {
      const value = Number(button.dataset.value);
      if (!Number.isFinite(value)) return;
      const deco = activeDeco();
      deco.resolution = value;
      render();
      if (deco.sourceType === 'stl') reportActiveStlExportStatus('after STL fusion quality change');
    });
  });

  root.querySelector('[data-deco-auto-place]')?.addEventListener('click', () => {
    const deco = activeDeco();
    if (deco?.sourceType !== 'stl') return;
    try {
      const geometry = decoUploadPreviewGeometry(deco);
      const metrics = decoUploadPreviewCache?.metrics || importedStlMetricsFromGeometry(geometry);
      if (!autoPlaceImportedStl(deco, metrics)) return;
      if (decoUploadPreviewCache) decoUploadPreviewCache.metrics = metrics;
      fitViewerOnNextRender = true;
      render();
      reportActiveStlExportStatus('after automatic STL placement');
    } catch (error) {
      console.warn('automatic STL placement failed', error);
    }
  });

  root.querySelectorAll('[data-deco-bool]').forEach((input) => {
    input.addEventListener('change', () => {
      const deco = activeDeco();
      if (input.dataset.decoBool === 'enabled' && input.checked && !decoHasSource(deco)) {
        input.checked = false;
        deco.enabled = false;
        setDecoStatus(tr('decor_upload_first'), 'warn');
        updateDecoUploadUi();
        return;
      }
      deco[input.dataset.decoBool] = input.checked;
      render();
      if (deco.sourceType === 'stl') reportActiveStlExportStatus(`after ${input.dataset.decoBool} change`);
    });
  });

  root.querySelector('[data-deco-file]')?.addEventListener('change', async (event) => {
    const file = event.target.files?.[0];
    if (!file) return;
    await loadDecoFile(file);
    event.target.value = '';
  });

  const decoDropzone = root.querySelector('[data-deco-dropzone]');
  if (decoDropzone) {
    ['dragenter', 'dragover'].forEach((type) => {
      decoDropzone.addEventListener(type, (event) => {
        event.preventDefault();
        event.stopPropagation();
        decoDropzone.classList.add('is-dragover');
      });
    });
    ['dragleave', 'drop'].forEach((type) => {
      decoDropzone.addEventListener(type, (event) => {
        event.preventDefault();
        event.stopPropagation();
        decoDropzone.classList.remove('is-dragover');
      });
    });
    decoDropzone.addEventListener('drop', async (event) => {
      const file = event.dataTransfer?.files?.[0];
      if (!file) return;
      await loadDecoFile(file);
    });
  }

  root.querySelector('[data-deco-reload]')?.addEventListener('click', () => {
    root.querySelector('[data-deco-file]')?.click();
  });

  root.querySelector('[data-deco-clear]')?.addEventListener('click', () => {
    const deco = activeDeco();
    resetDecoSource(deco);
    render();
  });

  root.querySelector('[data-panel-preset]')?.addEventListener('change', (event) => {
    const value = event.target.value;
    if (!value) return;
    params.panelPreset = value;
    if (value === 'auto' || value === 'custom') {
      render();
      return;
    }
    const [w, h] = value.split('x').map(Number);
    if (!Number.isFinite(w) || !Number.isFinite(h)) return;
    params.panelW = w;
    params.panelH = h;
    render();
  });

  root.querySelector('[data-thickness-preset]')?.addEventListener('change', (event) => {
    const value = event.target.value;
    if (!value) return;
    params.thicknessPreset = value;
    if (value === 'custom') {
      render();
      return;
    }
    const mm = Number(value);
    if (!Number.isFinite(mm) || mm <= 0) return;
    params.T = mm;
    render();
  });

  root.querySelectorAll('[data-action="reset-view"]').forEach((button) => {
    button.addEventListener('click', () => {
      resetCameraView();
    });
  });

  root.querySelectorAll('[data-action="jump-plan-downloads"]').forEach((button) => {
    button.addEventListener('click', () => {
      jumpToPlanDownloads();
    });
  });

  root.querySelectorAll('[data-action="theme-toggle"]').forEach((button) => {
    button.addEventListener('click', () => {
      toggleTheme();
    });
  });

  root.querySelector('[data-action="export-house"]')?.addEventListener('click', () => {
    const exportParams = JSON.parse(JSON.stringify(params));
    exportBinaryAuthorized(
      exportFilename('house_stl'),
      'model/stl',
      'house_stl',
      async () => export_house_stl(await paramsJsonWithFullStlSources(params)),
      tr('export_house_empty'),
      { exportFingerprint: exportFingerprint('house_stl', exportParams) }
    );
  });

  root.querySelector('[data-action="export-door"]')?.addEventListener('click', () => {
    const exportParams = JSON.parse(JSON.stringify(params));
    const exportInput = stringifyParamsForShell(exportParams);
    exportBinaryAuthorized(
      exportFilename('door_stl'),
      'model/stl',
      'door_stl',
      () => export_door_stl(exportInput),
      tr('export_door_empty'),
      { exportFingerprint: exportFingerprint('door_stl', exportParams) }
    );
  });

  root.querySelector('[data-action="export-wall-mount-receiver"]')?.addEventListener('click', () => {
    const exportParams = JSON.parse(JSON.stringify(params));
    const exportInput = stringifyParamsForShell(exportParams);
    exportBinaryAuthorized(
      tr('file_wall_mount_stl'),
      'model/stl',
      'female_wall_receiver_stl',
      () => export_wall_mount_receiver_stl(exportInput),
      tr('export_wall_mount_empty'),
      { exportFingerprint: exportFingerprint('female_wall_receiver_stl', exportParams) }
    );
  });

  root.querySelector('[data-action="export-panels"]')?.addEventListener('click', () => {
    const exportParams = JSON.parse(JSON.stringify(params));
    exportBinaryAuthorized(
      exportFilename('panels_zip'),
      'application/zip',
      'panels_zip',
      async () => export_panels_zip(await paramsJsonWithFullStlSources(params)),
      tr('export_panels_empty'),
      { exportFingerprint: exportFingerprint('panels_zip', exportParams) }
    );
  });

  root.querySelector('[data-action="export-plan"]')?.addEventListener('click', () => {
    const exportParams = JSON.parse(JSON.stringify(params));
    const exportInput = stringifyParamsForShell(exportParams);
    exportTextAuthorized(
      exportFilename('plan_svg'),
      'image/svg+xml',
      'plan_svg',
      () => {
        const payload = parseResponse(plan_preview_svg(exportInput));
        return payload?.svg || '';
      },
      tr('export_plan_empty'),
      { exportFingerprint: exportFingerprint('plan_svg', exportParams) }
    );
  });

  root.querySelector('[data-action="download-plan-png"]')?.addEventListener('click', async () => {
    const exportParams = JSON.parse(JSON.stringify(params));
    await exportBinaryAuthorized(
      exportFilename('plan_png'),
      'image/png',
      'plan_png',
      buildPlanPngDownload,
      tr('plan_png_empty'),
      { exportFingerprint: exportFingerprint('plan_png', exportParams) }
    );
  });

  root.querySelector('[data-action="download-explosion-png"]')?.addEventListener('click', async () => {
    const exportParams = JSON.parse(JSON.stringify(params));
    await exportBinaryAuthorized(
      exportFilename('explosion_png'),
      'image/png',
      'explosion_png',
      buildExplosionPngDownload,
      tr('exploded_mesh_missing'),
      { exportFingerprint: exportFingerprint('explosion_png', exportParams) }
    );
  });

  root.querySelector('[data-action="download-plan-pdf"]')?.addEventListener('click', async () => {
    const exportParams = JSON.parse(JSON.stringify(params));
    await exportTextAuthorized(
      exportFilename('plan_pdf'),
      'application/pdf',
      'plan_pdf',
      buildPlanPdfDownload,
      tr('plan_pdf_empty'),
      { exportFingerprint: exportFingerprint('plan_pdf', exportParams) }
    );
  });

  root.querySelector('[data-action="export-obj"]')?.addEventListener('click', async () => {
    if (!(await hasAdminExportAccess())) {
      setExportStatus(tr('authorization_denied', { code: 'admin_required' }), 'error');
      return;
    }
    const exportInput = await paramsJsonWithFullStlSources(params);
    exportText(
      exportFilename('debug_obj'),
      'text/plain',
      () => export_house_obj(exportInput),
      tr('export_obj_empty')
    );
  });

  root.querySelector('[data-action="download-calcs-pdf"]')?.addEventListener('click', async () => {
    const exportParams = JSON.parse(JSON.stringify(params));
    await exportTextAuthorized(
      exportFilename('calcs_pdf'),
      'application/pdf',
      'calculations_pdf',
      buildCalculationsPdfDownload,
      tr('plan_pdf_empty'),
      { exportFingerprint: exportFingerprint('calculations_pdf', exportParams) }
    );
  });

  root.querySelector('[data-action="mesh-report"]')?.addEventListener('click', async () => {
    if (!(await hasAdminExportAccess())) {
      setExportStatus(tr('authorization_denied', { code: 'admin_required' }), 'error');
      return;
    }
    try {
      const snapshot = await buildFullMeshReportSnapshot();
      const payload = snapshot?.report;
      if (!payload) {
        setExportStatus(tr('mesh_report_invalid'), 'error');
        return;
      }
      const report = JSON.stringify(payload, null, 2);
      download(report, exportFilename('mesh_report_json'), 'application/json');
      const deg = payload.house?.degenerate_triangles ?? 0;
      const warnCount = payload.house?.warnings?.length ?? 0;
      const tone = deg || warnCount ? 'warn' : 'ok';
      setExportStatus(
        tr('mesh_report_created', {
          triangles: formatCountText(payload.house?.triangles ?? 0),
          degenerate: formatCountText(deg),
          bytes: formatCountText(payload.zip_bytes ?? 0),
        }),
        tone
      );
    } catch (err) {
      console.error(err);
      setExportStatus(tr('mesh_report_error', { error: err?.message || err }), 'error');
    }
  });

  bindTabs();
  updateDecoUploadUi();
  renderPlanPreview();
  renderViewer();
  saveMeshReportToBrowser();
  updateAccountDom();
  applyAdminVisibility();
  restoreUiState(uiState);
  if (uiState.modalOpen || modalWasOpen) openAccountModal();
  if (useCoarseStl) {
    stlInteractionRenderTimer = setTimeout(() => {
      stlInteractionRenderTimer = null;
      stlInteractionPreviewActive = false;
      renderViewer();
    }, 180);
  }
}

window.addEventListener('pagehide', () => {
  saveMeshReportToBrowser();
  if (stlInteractionRenderTimer !== null) clearTimeout(stlInteractionRenderTimer);
  stlPreviewWorker?.terminate();
  stlPreviewWorker = null;
  rejectStlPreviewWorkerRequests(new Error('page_unloaded'));
  viewerControlsPanelCleanup?.();
  viewerControlsPanelCleanup = null;
  disposeDecoUploadPreview(true);
  disposeViewerState();
});

window.addEventListener('pageshow', (event) => {
  if (event.persisted) renderViewer();
  refreshAccountState({ silent: true });
});

document.addEventListener('visibilitychange', () => {
  if (document.visibilityState === 'visible') {
    refreshAccountState({ silent: true });
  }
});

try {
  await init({ module_or_path: new URL(`../wasm/pkg/wasm_bg.wasm?v=${APP_BUILD_ID}`, import.meta.url) });
  params = JSON.parse(default_params_json());
  debugStlLog('app booted', {
    appBuildId: APP_BUILD_ID,
    phpBase: PHP_BASE,
    wasmUrl: new URL(`../wasm/pkg/wasm_bg.wasm?v=${APP_BUILD_ID}`, import.meta.url).toString(),
    decorTargets: DECO_TARGET_KEYS,
  });
  params.lang = detectInitialLanguage();
  localStorage.setItem(LANG_KEY, params.lang);
  setDocumentLanguage();
  cameraState = initialCameraState();
  applyTheme();
  render();
  refreshExportCatalog();
  refreshAccountState({ silent: true });
  refreshAdminSession({ silent: true });
} catch (err) {
  console.error(err);
  sendClientLog('critical', 'wasm_load_failed', err?.message || 'WASM load failed', clientErrorContext(err));
  if (root) {
    root.textContent = tr('app_unavailable');
  }
}
