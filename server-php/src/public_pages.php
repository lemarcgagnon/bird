<?php

declare(strict_types=1);

require_once __DIR__ . '/contact.php';
require_once __DIR__ . '/credits.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/library.php';
require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/stripe.php';

function render_landing_page(): void
{
    $lang = page_lang();

    $appUrl = h(dev_app_url($lang));
    $pricingUrl = h(page_path_with_lang('/pricing', $lang));
    page_response(page_t('home_title', $lang), '
      <section class="hero" aria-labelledby="hero-title">
        <div class="wrap hero-grid">
          <div class="hero-copy">
            <p class="eyebrow">' . h(page_t('landing_hero_eyebrow', $lang)) . '</p>
            <h1 id="hero-title">' . h(page_t('landing_hero_title', $lang)) . '</h1>
            <p class="lead">' . h(page_t('landing_hero_lead', $lang)) . '</p>
            <div class="hero-actions">
              <a class="btn primary" href="' . $appUrl . '">' . h(page_t('home_primary', $lang)) . '</a>
              <a class="btn secondary" href="' . $pricingUrl . '">' . h(page_t('landing_pricing_cta', $lang)) . '</a>
            </div>
            <p class="mini-note"><strong>' . h(page_t('landing_hero_note_title', $lang)) . '</strong> ' . h(page_t('landing_hero_note', $lang)) . '</p>
            <div class="proof-row" aria-label="' . h(page_t('landing_hero_advantages', $lang)) . '">
              <span class="proof-pill"><span class="pill-icon">🐦</span>' . h(page_t('landing_hero_pill_one', $lang)) . '</span>
              <span class="proof-pill"><span class="pill-icon">STL</span>' . h(page_t('landing_hero_pill_two', $lang)) . '</span>
              <span class="proof-pill"><span class="pill-icon">🪙</span>' . h(page_t('landing_hero_pill_three', $lang)) . '</span>
            </div>
          </div>
          <div class="hero-visual" aria-label="' . h(page_t('landing_visual_label', $lang)) . '">
            <div class="sun" aria-hidden="true"></div>
            <div class="cloud one" aria-hidden="true"></div>
            <div class="cloud two" aria-hidden="true"></div>
            <div class="bird one" aria-hidden="true"><svg viewBox="0 0 64 38"><path d="M7 24c9-15 20-15 29 0M31 24c9-14 19-14 27 0"/></svg></div>
            <div class="bird two" aria-hidden="true"><svg viewBox="0 0 64 38"><path d="M7 24c9-15 20-15 29 0M31 24c9-14 19-14 27 0"/></svg></div>
            <div class="bird three" aria-hidden="true"><svg viewBox="0 0 64 38"><path d="M7 24c9-15 20-15 29 0M31 24c9-14 19-14 27 0"/></svg></div>
            <div class="birdhouse-scene" aria-hidden="true">
              <div class="house-wrap">
                <div class="roof"></div>
                <div class="house-body"></div>
                <div class="perch"></div>
              </div>
              <div class="branch"></div>
              <div class="leaves"><span class="leaf"></span><span class="leaf"></span><span class="leaf"></span><span class="leaf"></span></div>
            </div>
            <div class="export-card" aria-hidden="true">
              <span class="card-label">' . h(page_t('landing_hero_export_card', $lang)) . '</span>
              <div class="export-file"><span>STL</span><span class="download-dot">↓</span></div>
            </div>
            <div class="coin-card" aria-hidden="true">
              <span class="card-label">' . h(page_t('landing_hero_credit_card', $lang)) . '</span>
              <div class="coins"><span class="coin"></span><span class="coin"></span><span class="coin"></span></div>
            </div>
          </div>
        </div>
      </section>

      <section id="pourquoi" class="section">
        <div class="wrap">
          <div class="section-head">
            <div>
              <p class="eyebrow">' . h(page_t('landing_why_eyebrow', $lang)) . '</p>
              <h2>' . h(page_t('landing_why_title', $lang)) . '</h2>
            </div>
            <p>' . h(page_t('landing_why_body', $lang)) . '</p>
          </div>
          <div class="cards">
            <article class="card">
              <div class="icon-badge" aria-hidden="true">🏠</div>
              <h3>' . h(page_t('landing_why_card_one_title', $lang)) . '</h3>
              <p>' . h(page_t('landing_why_card_one_body', $lang)) . '</p>
            </article>
            <article class="card">
              <div class="icon-badge" aria-hidden="true">✨</div>
              <h3>' . h(page_t('landing_why_card_two_title', $lang)) . '</h3>
              <p>' . h(page_t('landing_why_card_two_body', $lang)) . '</p>
            </article>
            <article class="card">
              <div class="icon-badge" aria-hidden="true">⬇️</div>
              <h3>' . h(page_t('landing_why_card_three_title', $lang)) . '</h3>
              <p>' . h(page_t('landing_why_card_three_body', $lang)) . '</p>
            </article>
          </div>
        </div>
      </section>

      <section class="section">
        <div class="wrap story">
          <div class="story-grid">
            <div>
              <p class="eyebrow">' . h(page_t('landing_story_eyebrow', $lang)) . '</p>
              <h2>' . h(page_t('landing_story_title', $lang)) . '</h2>
              <p>' . h(page_t('landing_story_body', $lang)) . '</p>
              <div class="hero-actions">
                <a class="btn primary" href="' . $appUrl . '">' . h(page_t('landing_story_cta', $lang)) . '</a>
              </div>
            </div>
            <div class="story-points">
              <div class="point"><div class="icon-badge" aria-hidden="true">🐣</div><div><h3>' . h(page_t('landing_story_point_one_title', $lang)) . '</h3><p>' . h(page_t('landing_story_point_one_body', $lang)) . '</p></div></div>
              <div class="point"><div class="icon-badge" aria-hidden="true">🎨</div><div><h3>' . h(page_t('landing_story_point_two_title', $lang)) . '</h3><p>' . h(page_t('landing_story_point_two_body', $lang)) . '</p></div></div>
              <div class="point"><div class="icon-badge" aria-hidden="true">🖨️</div><div><h3>' . h(page_t('landing_story_point_three_title', $lang)) . '</h3><p>' . h(page_t('landing_story_point_three_body', $lang)) . '</p></div></div>
            </div>
          </div>
        </div>
      </section>

      <section id="fonctionnement" class="section">
        <div class="wrap">
          <div class="section-head">
            <div>
              <p class="eyebrow">' . h(page_t('landing_steps_eyebrow', $lang)) . '</p>
              <h2>' . h(page_t('landing_steps_title', $lang)) . '</h2>
            </div>
            <p>' . h(page_t('landing_steps_body', $lang)) . '</p>
          </div>
          <div class="steps">
            <article class="step"><h3>' . h(page_t('landing_steps_step_one_title', $lang)) . '</h3><p>' . h(page_t('landing_steps_step_one_body', $lang)) . '</p></article>
            <article class="step"><h3>' . h(page_t('landing_steps_step_two_title', $lang)) . '</h3><p>' . h(page_t('landing_steps_step_two_body', $lang)) . '</p></article>
            <article class="step"><h3>' . h(page_t('landing_steps_step_three_title', $lang)) . '</h3><p>' . h(page_t('landing_steps_step_three_body', $lang)) . '</p></article>
            <article class="step"><h3>' . h(page_t('landing_steps_step_four_title', $lang)) . '</h3><p>' . h(page_t('landing_steps_step_four_body', $lang)) . '</p></article>
          </div>
        </div>
      </section>

      <section id="exports" class="section">
        <div class="wrap split">
          <div>
            <p class="eyebrow">' . h(page_t('landing_exports_eyebrow', $lang)) . '</p>
            <h2>' . h(page_t('landing_exports_title', $lang)) . '</h2>
            <p class="lead">' . h(page_t('landing_exports_lead', $lang)) . '</p>
          </div>
          <div class="bonus-card">
            <h3>' . h(page_t('landing_exports_bonus_title', $lang)) . '</h3>
            <p>' . h(page_t('landing_exports_bonus_body', $lang)) . '</p>
            <div class="bonus-list">
              <span class="check">' . h(page_t('landing_exports_bonus_item_one', $lang)) . '</span>
              <span class="check">' . h(page_t('landing_exports_bonus_item_two', $lang)) . '</span>
              <span class="check">' . h(page_t('landing_exports_bonus_item_three', $lang)) . '</span>
              <span class="check">' . h(page_t('landing_exports_bonus_item_four', $lang)) . '</span>
            </div>
          </div>
        </div>
      </section>

      <section id="credits" class="section">
        <div class="wrap banner">
          <div>
            <p class="eyebrow">' . h(page_t('landing_credits_eyebrow', $lang)) . '</p>
            <h2>' . h(page_t('landing_credits_title', $lang)) . '</h2>
            <p>' . h(page_t('landing_credits_body', $lang)) . '</p>
          </div>
          <div class="credit-mini"><span>🪙</span><span>' . h(page_t('landing_credits_mini', $lang)) . '</span></div>
        </div>
      </section>

      <section class="cta">
        <div class="wrap cta-box">
          <p class="eyebrow">' . h(page_t('landing_cta_eyebrow', $lang)) . '</p>
          <h2>' . h(page_t('landing_cta_title', $lang)) . '</h2>
          <p class="lead">' . h(page_t('landing_cta_body', $lang)) . '</p>
          <div class="cta-actions">
            <a class="btn primary" href="' . $appUrl . '">' . h(page_t('home_primary', $lang)) . '</a>
            <a class="btn secondary" href="' . $pricingUrl . '">' . h(page_t('landing_pricing_cta', $lang)) . '</a>
          </div>
        </div>
      </section>

    ', '/');
}

function render_pricing_page(): void
{
    $lang = page_lang();
    $pdo = db();
    $creditPolicy = credit_policy_settings($pdo);
    $offers = stripe_offer_catalog($pdo);
    $catalogCosts = [];
    foreach (export_product_catalog_definition(DEFAULT_EXPORT_APP_ID) as $productCode => $product) {
        if ((bool) ($product['billable'] ?? false) && !(bool) ($product['admin_only'] ?? false)) {
            $cost = export_product_credit_cost($pdo, (string) $productCode, DEFAULT_EXPORT_APP_ID);
            if ($cost !== null) {
                $catalogCosts[] = $cost;
            }
        }
    }
    $minimumCost = $catalogCosts ? min($catalogCosts) : 0;
    $maximumCost = $catalogCosts ? max($catalogCosts) : 0;
    $offerQuantity = static function (array $offer, string $translationKey) use ($lang): string {
        $credits = (int) ($offer['credits'] ?? 0);
        return $credits > 0
            ? page_tv($translationKey, ['credits' => $credits], $lang)
            : page_t('pricing_quantity_unconfigured', $lang);
    };
    page_response(page_t('pricing_title', $lang), '
	      <section class="page-title">
	        <p class="eyebrow">' . h(page_t('pricing_eyebrow', $lang)) . '</p>
	        <h1>' . h(page_t('pricing_title', $lang)) . '</h1>
	        <p>' . h(page_t('pricing_body', $lang)) . '</p>
	      </section>
	      <section class="pricing-grid">
	        <article class="pricing-card">
	          <span class="plan-badge">' . h(page_t('pricing_credits_label', $lang)) . '</span>
	          <h2>Credits</h2>
	          <strong>' . h(page_t('pricing_credits_price', $lang)) . '</strong>
	          <span class="pricing-period">' . h(page_t('pricing_one_time', $lang)) . '</span>
	          <p>' . h(page_t('pricing_credits_body', $lang)) . '</p>
	          <ul>
	            <li>' . h($offerQuantity($offers['credits'], 'pricing_topup_quantity')) . '</li>
	            <li>' . h(page_t('pricing_credits_feature_two', $lang)) . '</li>
	            <li>' . h(page_t('pricing_credits_feature_three', $lang)) . '</li>
	          </ul>
	          <a class="secondary" href="' . h(page_path_with_lang('/account#account-billing', $lang)) . '">' . h(page_t('pricing_cta', $lang)) . '</a>
	        </article>
	        <article class="pricing-card featured">
	          <span class="plan-badge">' . h(page_t('pricing_atelier_label', $lang)) . '</span>
	          <h2>Atelier</h2>
	          <strong>' . h(page_t('pricing_atelier_price', $lang)) . '</strong>
	          <span class="pricing-period">' . h(page_t('pricing_per_billing_period', $lang)) . '</span>
	          <p>' . h(page_t('pricing_atelier_body', $lang)) . '</p>
	          <ul>
	            <li>' . h($offerQuantity($offers['atelier'], 'pricing_subscription_quantity')) . '</li>
	            <li>' . h(page_t('pricing_atelier_feature_two', $lang)) . '</li>
	            <li>' . h(page_t('pricing_atelier_feature_three', $lang)) . '</li>
	          </ul>
	          <a class="primary" href="' . h(page_path_with_lang('/account#account-billing', $lang)) . '">' . h(page_t('pricing_cta', $lang)) . '</a>
	        </article>
	        <article class="pricing-card">
	          <span class="plan-badge">' . h(page_t('pricing_pro_label', $lang)) . '</span>
	          <h2>Pro</h2>
	          <strong>' . h(page_t('pricing_pro_price', $lang)) . '</strong>
	          <span class="pricing-period">' . h(page_t('pricing_per_billing_period', $lang)) . '</span>
	          <p>' . h(page_t('pricing_pro_body', $lang)) . '</p>
	          <ul>
	            <li>' . h($offerQuantity($offers['pro'], 'pricing_subscription_quantity')) . '</li>
	            <li>' . h(page_t('pricing_pro_feature_two', $lang)) . '</li>
	            <li>' . h(page_t('pricing_pro_feature_three', $lang)) . '</li>
	          </ul>
	          <a class="secondary" href="' . h(page_path_with_lang('/account#account-billing', $lang)) . '">' . h(page_t('pricing_cta', $lang)) . '</a>
	        </article>
	      </section>
	      <section class="panel pricing-rules">
	        <div>
	          <p class="eyebrow">' . h(page_t('current_dev_costs', $lang)) . '</p>
	          <h2>' . h(page_t('pricing_rule_title', $lang)) . '</h2>
	          <p>' . h(page_tv('current_dev_costs_body', ['min' => $minimumCost, 'max' => $maximumCost], $lang)) . '</p>
	        </div>
	        <ul>
	          <li>' . h(page_t('pricing_rule_one', $lang)) . '</li>
	          <li>' . h(page_t($creditPolicy['partial_bonus_enabled'] ? 'pricing_rule_two' : 'pricing_rule_two_no_bonus', $lang)) . '</li>
	          <li>' . h(page_t('pricing_rule_three', $lang)) . '</li>
	        </ul>
	      </section>
	    ', '/pricing');
}

function render_library_page(): void
{
    $lang = page_lang();
    $appUrl = h(dev_app_url($lang));
    $body = '
      <section class="page-title">
        <p class="eyebrow">' . h(page_t('library_eyebrow', $lang)) . '</p>
        <h1>' . h(page_t('library_title', $lang)) . '</h1>
        <p>' . h(page_t('library_body', $lang)) . '</p>
      </section>
      <section class="panel feature-panel library-flow">
        <div>
          <p class="eyebrow">' . h(page_t('library_flow_label', $lang)) . '</p>
          <h2>' . h(page_t('library_flow_title', $lang)) . '</h2>
          <p>' . h(page_t('library_flow_body', $lang)) . '</p>
        </div>
        <div class="hero-actions">
          <a class="primary" href="' . $appUrl . '">' . h(page_t('open_app', $lang)) . '</a>
          <a class="secondary" href="' . h(page_path_with_lang('/account', $lang)) . '">' . h(page_t('nav_account', $lang)) . '</a>
        </div>
      </section>
      <section class="panel">
        <div class="section-heading">
          <div>
            <h2>' . h(page_t('library_items_title', $lang)) . '</h2>
            <p>' . h(page_t('library_items_body', $lang)) . '</p>
          </div>
        </div>
        <p class="notice" data-library-message>' . h(page_t('library_loading', $lang)) . '</p>
        <div class="library-grid" data-library-grid></div>
      </section>
      <div class="library-user-preview-modal" hidden data-library-preview-modal>
        <div class="library-user-preview-dialog" role="dialog" aria-modal="true" aria-labelledby="library-user-preview-title">
          <div class="library-user-preview-head">
            <div>
              <h3 id="library-user-preview-title">' . h(page_t('library_preview_title', $lang)) . '</h3>
              <p data-library-preview-meta></p>
            </div>
            <button type="button" class="secondary" data-library-preview-close>' . h(page_t('library_preview_close', $lang)) . '</button>
          </div>
          <div class="library-user-preview-stage library-stl-viewer" data-library-preview-stage></div>
          <div class="library-user-preview-actions">
            <button type="button" class="secondary" data-library-preview-close>' . h(page_t('library_preview_close', $lang)) . '</button>
            <button type="button" data-library-preview-download>' . h(page_t('library_download', $lang)) . '</button>
          </div>
        </div>
      </div>
      <script nonce="' . h(csp_nonce()) . '">
        (() => {
          const prefix = "[nichoir library user]";
          const log = (message, details = {}) => console.log(prefix, message, details);
          const lang = ' . json_encode($lang) . ';
          const labels = lang === "en"
            ? {
                empty: "No library STL is available yet.",
                load_error: "Unable to load the library.",
                download: "Download STL",
                credits: "credits",
                cost: "Cost",
                size: "Size",
                downloads: "Downloads",
                authorize_error: "Download refused",
                insufficient: "Not enough credits. Open your account to add credits.",
                started: "Download started. Import the STL from your computer in the app decoration panel.",
                preview: "Detailed preview",
                preview_loading: "Loading preview...",
                preview_error: "Preview unavailable",
                view_iso: "Isometric",
                view_front: "Front",
                view_top: "Top",
                view_side: "Side"
              }
            : {
                empty: "Aucun STL de librairie disponible pour le moment.",
                load_error: "Impossible de charger la librairie.",
                download: "Telecharger STL",
                credits: "credits",
                cost: "Cout",
                size: "Taille",
                downloads: "Telechargements",
                authorize_error: "Telechargement refuse",
                insufficient: "Credits insuffisants. Ouvre ton compte pour ajouter des credits.",
                started: "Telechargement lance. Importe ensuite le STL depuis ton ordinateur dans le panneau Decor de l app.",
                preview: "Apercu detaille",
                preview_loading: "Chargement de l apercu...",
                preview_error: "Apercu indisponible",
                view_iso: "Isometrique",
                view_front: "Face",
                view_top: "Haut",
                view_side: "Cote"
              };
          const grid = document.querySelector("[data-library-grid]");
          const message = document.querySelector("[data-library-message]");
          const modal = document.querySelector("[data-library-preview-modal]");
          const modalStage = document.querySelector("[data-library-preview-stage]");
          const modalTitle = document.querySelector("#library-user-preview-title");
          const modalMeta = document.querySelector("[data-library-preview-meta]");
          const modalDownload = document.querySelector("[data-library-preview-download]");
          let lastPreviewFocus = null;
          const libraryItems = new Map();
          const esc = (value) => String(value ?? "").replace(/[&<>"\']/g, (ch) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;", "\'": "&#39;" }[ch]));
          const fmtBytes = (bytes) => {
            const value = Number(bytes || 0);
            if (value >= 1048576) return `${(value / 1048576).toFixed(1)} Mo`;
            if (value >= 1024) return `${Math.round(value / 1024)} Ko`;
            return `${value} o`;
          };
          async function api(path, options = {}) {
            const res = await fetch(path, {
              credentials: "same-origin",
              headers: { "Content-Type": "application/json", ...(options.headers || {}) },
              ...options
            });
            const payload = await res.json().catch(() => ({}));
            if (!res.ok || payload.ok === false) {
              const error = new Error(payload.error || res.statusText || "request_failed");
              error.status = res.status;
              error.payload = payload;
              throw error;
            }
            return payload;
          }
          async function load() {
            try {
              log("library_load_start");
              const payload = await api("/api/library");
              const items = payload.items || [];
              libraryItems.clear();
              items.forEach((item) => libraryItems.set(Number(item.id), item));
              log("library_load_success", { count: items.length, items: items.map((item) => ({ id: item.id, type: item.media_type, cost: item.cost, name: item.original_filename })) });
              message.textContent = items.length ? "" : labels.empty;
              const previewHtml = (item) => {
                const label = esc(item.title || item.original_filename);
                if (String(item.media_type || item.file_ext || "").toLowerCase() === "stl") {
                  return `<button type="button" class="library-preview-trigger" data-library-preview="${esc(item.id)}" aria-label="${esc(labels.preview)} ${label}"><img class="library-thumbnail" src="${esc(item.thumbnail_url)}" alt="" loading="lazy"></button>`;
                }
                return `<img class="library-thumbnail" src="${esc(item.thumbnail_url)}" alt="Preview ${label}" loading="lazy">`;
              };
              grid.innerHTML = items.map((item) => `
                <article class="library-card">
                  <div class="library-card-main">
                    ${previewHtml(item)}
                    <div class="library-card-copy">
                      <span class="plan-badge">${esc((item.media_type || item.file_ext || "file").toUpperCase())}</span>
                      <h3>${esc(item.title || item.original_filename)}</h3>
                      ${item.description ? `<p>${esc(item.description)}</p>` : ``}
                      <p>${esc(item.original_filename)}</p>
                    </div>
                  </div>
                  <div class="library-card-side">
                    <dl>
                      <div><dt>${labels.size}</dt><dd>${fmtBytes(item.file_size_bytes)}</dd></div>
                      <div><dt>${labels.downloads}</dt><dd>${esc(item.download_count)}</dd></div>
                      <div><dt>${labels.cost}</dt><dd>${esc(item.cost)} ${labels.credits}</dd></div>
                    </dl>
                    ${String(item.media_type || item.file_ext || "").toLowerCase() === "stl"
                      ? `<button type="button" class="secondary" data-library-preview="${esc(item.id)}">${labels.preview}</button>`
                      : ``}
                    <button type="button" data-library-download="${esc(item.id)}">${labels.download}</button>
                  </div>
                </article>
              `).join("");
              log("library_previews_rendered", { count: items.length });
            } catch (err) {
              log("library_load_failed", { error: err.message || String(err) });
              message.textContent = labels.load_error;
            }
          }
          function closePreview() {
            if (!modal) return;
            modal.hidden = true;
            modal.dataset.itemId = "";
            modalStage?.replaceChildren();
            if (lastPreviewFocus && document.contains(lastPreviewFocus)) lastPreviewFocus.focus();
            lastPreviewFocus = null;
          }
          function renderPreviewViews(item) {
            const views = [
              ["iso", labels.view_iso],
              ["front", labels.view_front],
              ["top", labels.view_top],
              ["side", labels.view_side]
            ];
            const shell = document.createElement("div");
            shell.className = "library-user-image-viewer";
            const toolbar = document.createElement("div");
            toolbar.className = "library-viewer-toolbar library-user-image-toolbar";
            toolbar.setAttribute("role", "toolbar");
            toolbar.setAttribute("aria-label", labels.preview);
            const imageStage = document.createElement("div");
            imageStage.className = "library-user-image-stage";
            const image = document.createElement("img");
            image.className = "library-user-preview-image";
            imageStage.appendChild(image);
            const buttons = new Map();
            const viewUrl = (view) => item.preview_views?.[view]
              || `/api/library/thumbnail?item_id=${encodeURIComponent(item.id)}&view=${encodeURIComponent(view)}`;
            const setView = (view, label) => {
              buttons.forEach((button, name) => button.setAttribute("aria-pressed", name === view ? "true" : "false"));
              image.classList.add("is-loading");
              image.alt = `${labels.preview} ${item.title || item.original_filename || ""} · ${label}`;
              image.src = viewUrl(view);
            };
            views.forEach(([view, label]) => {
              const button = document.createElement("button");
              button.type = "button";
              button.className = "secondary";
              button.textContent = label;
              button.setAttribute("aria-pressed", "false");
              button.addEventListener("click", () => setView(view, label));
              buttons.set(view, button);
              toolbar.appendChild(button);
            });
            image.addEventListener("load", () => image.classList.remove("is-loading"));
            image.addEventListener("error", () => {
              modalStage.textContent = labels.preview_error;
              log("preview_modal_failed", { itemId: item.id, error: "preview_view_load_failed" });
            });
            shell.append(toolbar, imageStage);
            modalStage.replaceChildren(shell);
            setView("iso", labels.view_iso);
          }
          async function openPreview(itemId) {
            const item = libraryItems.get(Number(itemId));
            if (!item || !modal || !modalStage) return;
            lastPreviewFocus = document.activeElement;
            modal.dataset.itemId = String(item.id);
            modal.hidden = false;
            modal.querySelector("[data-library-preview-close]")?.focus();
            if (modalTitle) modalTitle.textContent = item.title || item.original_filename || labels.preview;
            if (modalMeta) modalMeta.textContent = `${item.original_filename || ""} · ${fmtBytes(item.file_size_bytes)} · ${item.cost} ${labels.credits}`;
            modalStage.replaceChildren();
            modalStage.textContent = labels.preview_loading;
            log("preview_modal_open", { itemId: item.id });
            renderPreviewViews(item);
            log("preview_modal_rendered", { itemId: item.id, source: "multi_angle_png" });
          }
          async function startDownload(itemId, button, source) {
            if (!itemId) return;
            button.disabled = true;
            try {
              log("download_authorize_start", { itemId: Number(itemId || 0), source });
              const payload = await api("/api/library/authorize", {
                method: "POST",
                body: JSON.stringify({ item_id: Number(itemId || 0) })
              });
              log("download_authorize_success", { itemId: payload.item_id, cost: payload.cost, expires_at: payload.expires_at, admin: Boolean(payload.admin) });
              message.textContent = labels.started;
              log("download_redirect", { itemId: payload.item_id, download_url: payload.download_url });
              window.location.href = payload.download_url;
            } catch (err) {
              log("download_authorize_failed", { itemId: Number(itemId || 0), source, status: err.status || 0, error: err.message || String(err) });
              message.textContent = err.status === 402 ? labels.insufficient : `${labels.authorize_error}: ${err.message}`;
            } finally {
              button.disabled = false;
            }
          }
          grid.addEventListener("click", async (event) => {
            const previewButton = event.target.closest("[data-library-preview]");
            if (previewButton) {
              openPreview(previewButton.dataset.libraryPreview);
              return;
            }
            const button = event.target.closest("[data-library-download]");
            if (!button) return;
            await startDownload(button.dataset.libraryDownload, button, "grid");
          });
          modal?.addEventListener("click", (event) => {
            if (event.target === modal || event.target.closest("[data-library-preview-close]")) {
              closePreview();
            }
          });
          modal?.addEventListener("keydown", (event) => {
            if (event.key === "Escape") {
              event.preventDefault();
              closePreview();
              return;
            }
            if (event.key !== "Tab") return;
            const focusable = Array.from(modal.querySelectorAll("button, [href], [tabindex]:not([tabindex=\"-1\"])")).filter((item) => !item.disabled && !item.hidden);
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
          modalDownload?.addEventListener("click", async (event) => {
            await startDownload(modal?.dataset.itemId || 0, event.currentTarget, "preview");
          });
          load();
        })();
      </script>
    ';
    page_response(page_t('library_title', $lang), $body, '/library');
}

function render_about_page(): void
{
    $lang = page_lang();
    page_response(page_t('about_title', $lang), '
      <section class="page-title about-hero">
        <div>
          <p class="eyebrow">' . h(page_t('about_eyebrow', $lang)) . '</p>
          <h1>' . h(page_t('about_title', $lang)) . '</h1>
          <p>' . h(page_t('about_body', $lang)) . '</p>
        </div>
        <a class="primary" href="' . h(dev_app_url($lang)) . '">' . h(page_t('home_primary', $lang)) . '</a>
      </section>
      <section class="grid about-grid">
        <article><h2>' . h(page_t('about_card_one_title', $lang)) . '</h2><p>' . h(page_t('about_card_one_body', $lang)) . '</p></article>
        <article><h2>' . h(page_t('about_card_two_title', $lang)) . '</h2><p>' . h(page_t('about_card_two_body', $lang)) . '</p></article>
        <article><h2>' . h(page_t('about_card_three_title', $lang)) . '</h2><p>' . h(page_t('about_card_three_body', $lang)) . '</p></article>
      </section>
      <section class="panel feature-panel">
        <div>
          <p class="eyebrow">' . h(page_t('about_principles_title', $lang)) . '</p>
          <h2>' . h(page_t('about_principles_title', $lang)) . '</h2>
        </div>
        <ol class="step-list">
          <li><strong>' . h(page_t('about_principle_one_title', $lang)) . '</strong><span>' . h(page_t('about_principle_one_body', $lang)) . '</span></li>
          <li><strong>' . h(page_t('about_principle_two_title', $lang)) . '</strong><span>' . h(page_t('about_principle_two_body', $lang)) . '</span></li>
          <li><strong>' . h(page_t('about_principle_three_title', $lang)) . '</strong><span>' . h(page_t('about_principle_three_body', $lang)) . '</span></li>
        </ol>
      </section>
      <section class="hero closing-cta">
        <p class="eyebrow">' . h(page_t('about_cta_title', $lang)) . '</p>
        <p>' . h(page_t('about_cta_body', $lang)) . '</p>
        <div class="hero-actions">
          <a class="primary" href="' . h(dev_app_url($lang)) . '">' . h(page_t('home_primary', $lang)) . '</a>
          <a class="secondary" href="' . h(page_path_with_lang('/pricing', $lang)) . '">' . h(page_t('landing_pricing_cta', $lang)) . '</a>
        </div>
      </section>
    ', '/about');
}

function render_contact_page(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        app_secure_session_start();
    }
    $lang = page_lang();
    $supportEmail = mail_settings(db())['support_email'];
    $errors = $_SESSION['contact_errors'] ?? [];
    $success = (bool) ($_SESSION['contact_success'] ?? false);
    $old = is_array($_SESSION['contact_old'] ?? null) ? $_SESSION['contact_old'] : [];
    unset($_SESSION['contact_errors'], $_SESSION['contact_success'], $_SESSION['contact_old']);
    $errorHtml = '';
    if (is_array($errors) && $errors !== []) {
        $items = '';
        foreach ($errors as $error) {
            $items .= '<li>' . h((string) $error) . '</li>';
        }
        $errorHtml = '<div class="notice bad" role="alert"><strong>' . h(page_t('contact_error_title', $lang)) . '</strong><ul>' . $items . '</ul></div>';
    }
    $successHtml = $success ? '<div class="notice" role="status">' . h(page_t('contact_success', $lang)) . '</div>' : '';
    page_response(page_t('contact_title', $lang), '
      <section class="page-title">
        <p class="eyebrow">' . h(page_t('contact_eyebrow', $lang)) . '</p>
        <h1>' . h(page_t('contact_title', $lang)) . '</h1>
        <p>' . h(page_t('contact_body', $lang)) . '</p>
      </section>
      <section class="grid">
        <article>
          <h2>' . h(page_t('contact_ticket_title', $lang)) . '</h2>
          <p>' . h(page_t('contact_ticket_body', $lang)) . '</p>
          <p class="card-action"><a class="primary" href="' . h(page_path_with_lang('/account#account-support', $lang)) . '">' . h(page_t('contact_ticket_cta', $lang)) . '</a></p>
        </article>
        <article>
          <h2>' . h(page_t('contact_email_title', $lang)) . '</h2>
          <p>' . h(page_t('contact_email_body', $lang)) . '</p>
          <p class="card-action"><a class="secondary" href="mailto:' . h((string) $supportEmail) . '">' . h(page_t('contact_email_cta', $lang)) . '</a></p>
        </article>
      </section>
      <section class="panel contact-form-panel">
        <div>
          <p class="eyebrow">' . h(page_t('contact_form_title', $lang)) . '</p>
          <h2>' . h(page_t('contact_form_title', $lang)) . '</h2>
          <p>' . h(page_t('contact_body', $lang)) . '</p>
        </div>
        <form class="client-form" method="post" action="' . h(page_path_with_lang('/contact', $lang)) . '">
          ' . $successHtml . $errorHtml . '
          <input type="hidden" name="csrf_token" value="' . h(contact_csrf_token()) . '">
          <label class="honeypot" aria-hidden="true"><span>Website</span><input type="text" name="website" tabindex="-1" autocomplete="off"></label>
          <label><span>' . h(page_t('contact_name', $lang)) . '</span><input name="name" type="text" maxlength="120" value="' . h((string) ($old['name'] ?? '')) . '"></label>
          <label><span>' . h(page_t('email', $lang)) . '</span><input name="email" type="email" maxlength="254" required value="' . h((string) ($old['email'] ?? '')) . '"></label>
          <label><span>' . h(page_t('contact_subject', $lang)) . '</span><input name="subject" type="text" maxlength="140" required value="' . h((string) ($old['subject'] ?? '')) . '"></label>
          <label><span>' . h(page_t('contact_message', $lang)) . '</span><textarea name="message" maxlength="4000" required>' . h((string) ($old['message'] ?? '')) . '</textarea></label>
          <button type="submit">' . h(page_t('contact_send', $lang)) . '</button>
        </form>
      </section>
    ', '/contact');
}

function render_terms_page(): void
{
    $lang = page_lang();
    $policyVersion = trim(app_config_value('NICHOIR_LEGAL_POLICY_VERSION'));
    $effectiveDate = trim(app_config_value('NICHOIR_LEGAL_EFFECTIVE_DATE'));
    $isDraft = $policyVersion === '' || $effectiveDate === '';
    page_response(page_t('terms_title', $lang), '
      <section class="page-title legal-page legal-document">
        <p class="eyebrow">' . h(page_t('footer_terms', $lang)) . '</p>
        <h1>' . h(page_t('terms_title', $lang)) . '</h1>
        <p>' . h(page_t('terms_body', $lang)) . '</p>
        ' . ($isDraft ? '<p class="notice legal-draft-notice" role="note">' . h(page_t('legal_draft_notice', $lang)) . '</p>' : '') . '
        <dl class="legal-meta">
          <div><dt>' . h(page_t('legal_policy_version', $lang)) . '</dt><dd>' . h($policyVersion !== '' ? $policyVersion : page_t('legal_not_configured', $lang)) . '</dd></div>
          <div><dt>' . h(page_t('legal_effective_date', $lang)) . '</dt><dd>' . h($effectiveDate !== '' ? $effectiveDate : page_t('legal_not_configured', $lang)) . '</dd></div>
        </dl>
      </section>
      <section class="legal-sections">
        <article class="panel"><h2>' . h(page_t('terms_service_title', $lang)) . '</h2><p>' . h(page_t('terms_service_body', $lang)) . '</p></article>
        <article class="panel"><h2>' . h(page_t('terms_credits_title', $lang)) . '</h2><p>' . h(page_t('terms_credits_body', $lang)) . '</p></article>
        <article class="panel"><h2>' . h(page_t('terms_payment_title', $lang)) . '</h2><p>' . h(page_t('terms_payment_body', $lang)) . '</p></article>
        <article class="panel"><h2>' . h(page_t('terms_files_title', $lang)) . '</h2><p>' . h(page_t('terms_files_body', $lang)) . '</p></article>
        <article class="panel"><h2>' . h(page_t('terms_license_title', $lang)) . '</h2><p>' . h(page_t('terms_license_body', $lang)) . '</p></article>
      </section>
    ', '/terms');
}

function render_legal_page(): void
{
    $lang = page_lang();
    $businessName = trim(app_config_value('NICHOIR_LEGAL_BUSINESS_NAME'));
    $businessAddress = trim(app_config_value('NICHOIR_LEGAL_BUSINESS_ADDRESS'));
    $jurisdiction = trim(app_config_value('NICHOIR_LEGAL_JURISDICTION'));
    $privacyEmail = trim(app_config_value('NICHOIR_PRIVACY_EMAIL'));
    $policyVersion = trim(app_config_value('NICHOIR_LEGAL_POLICY_VERSION'));
    $effectiveDate = trim(app_config_value('NICHOIR_LEGAL_EFFECTIVE_DATE'));
    $missing = array_filter([$businessName, $businessAddress, $jurisdiction, $privacyEmail, $policyVersion, $effectiveDate], static fn (string $value): bool => $value === '');
    $fallback = page_t('legal_not_configured', $lang);
    page_response(page_t('legal_title', $lang), '
      <section class="page-title legal-page legal-document">
        <p class="eyebrow">' . h(page_t('footer_legal', $lang)) . '</p>
        <h1>' . h(page_t('legal_title', $lang)) . '</h1>
        <p>' . h(page_t('legal_body', $lang)) . '</p>
        ' . ($missing !== [] ? '<p class="notice legal-draft-notice" role="note">' . h(page_t('legal_draft_notice', $lang)) . '</p>' : '') . '
        <dl class="legal-meta">
          <div><dt>' . h(page_t('legal_policy_version', $lang)) . '</dt><dd>' . h($policyVersion !== '' ? $policyVersion : $fallback) . '</dd></div>
          <div><dt>' . h(page_t('legal_effective_date', $lang)) . '</dt><dd>' . h($effectiveDate !== '' ? $effectiveDate : $fallback) . '</dd></div>
        </dl>
      </section>
      <section class="legal-sections">
        <article class="panel"><h2>' . h(page_t('legal_operator_title', $lang)) . '</h2><dl class="legal-meta"><div><dt>' . h(page_t('legal_business_name', $lang)) . '</dt><dd>' . h($businessName !== '' ? $businessName : $fallback) . '</dd></div><div><dt>' . h(page_t('legal_business_address', $lang)) . '</dt><dd>' . h($businessAddress !== '' ? $businessAddress : $fallback) . '</dd></div><div><dt>' . h(page_t('legal_jurisdiction', $lang)) . '</dt><dd>' . h($jurisdiction !== '' ? $jurisdiction : $fallback) . '</dd></div></dl></article>
        <article class="panel"><h2>' . h(page_t('legal_data_title', $lang)) . '</h2><p>' . h(page_t('legal_data_body', $lang)) . '</p></article>
        <article class="panel"><h2>' . h(page_t('legal_use_title', $lang)) . '</h2><p>' . h(page_t('legal_use_body', $lang)) . '</p></article>
        <article class="panel"><h2>' . h(page_t('legal_processors_title', $lang)) . '</h2><p>' . h(page_t('legal_processors_body', $lang)) . '</p></article>
        <article class="panel"><h2>' . h(page_t('legal_retention_title', $lang)) . '</h2><p>' . h(page_t('legal_retention_body', $lang)) . '</p></article>
        <article class="panel"><h2>' . h(page_t('legal_rights_title', $lang)) . '</h2><p>' . h(page_t('legal_rights_body', $lang)) . '</p></article>
        <article class="panel"><h2>' . h(page_t('legal_cookies_title', $lang)) . '</h2><p>' . h(page_t('legal_cookies_body', $lang)) . '</p></article>
        <article class="panel"><h2>' . h(page_t('legal_contact_title', $lang)) . '</h2><p>' . h(page_tv('legal_contact_body', ['email' => $privacyEmail !== '' ? $privacyEmail : $fallback], $lang)) . '</p></article>
      </section>
    ', '/legal');
}
