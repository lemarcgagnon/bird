<?php

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/stripe.php';

function render_account_page(): void
{
    $lang = page_lang();
    $billingOffers = stripe_offer_catalog(db());
    $topUpLabel = page_tv('billing_topup_offer', ['credits' => (int) $billingOffers['credits']['credits']], $lang);
    $subscriptionOfferLabel = static function (string $plan, array $offer) use ($lang): string {
        $credits = (int) ($offer['credits'] ?? 0);
        return $credits > 0
            ? page_tv('billing_subscription_offer', ['plan' => $plan, 'credits' => $credits], $lang)
            : page_tv('billing_offer_unconfigured', ['plan' => $plan], $lang);
    };
    $topUpDisabled = $billingOffers['credits']['configured'] ? '' : ' disabled aria-disabled="true"';
    $atelierDisabled = $billingOffers['atelier']['configured'] ? '' : ' disabled aria-disabled="true"';
    $proDisabled = $billingOffers['pro']['configured'] ? '' : ' disabled aria-disabled="true"';
    $appChoices = '';
    foreach (export_app_catalog(db()) as $app) {
        $entryPath = rtrim((string) ($app['entry_path'] ?? ''), '/') . '/index.html?lang=' . rawurlencode($lang);
        $costs = array_values(array_filter(array_map(
            static fn (array $product): ?int => ($product['billable'] ?? false) ? (int) ($product['credit_cost'] ?? 0) : null,
            is_array($app['products'] ?? null) ? $app['products'] : []
        ), static fn (?int $cost): bool => $cost !== null));
        $costSummary = $costs
            ? min($costs) . '–' . max($costs) . ' ' . page_t('credits', $lang)
            : page_t('none', $lang);
        $appChoices .= '<article class="panel app-choice" data-app-choice="' . h((string) $app['app_id']) . '">'
            . '<p class="eyebrow"><code>' . h((string) $app['app_id']) . '</code></p>'
            . '<h2>' . h((string) $app['name']) . '</h2>'
            . '<p>' . h((string) $app['description']) . '</p>'
            . '<p class="control-note">' . h($costSummary) . '</p>'
            . '<a class="button-link" href="' . h($entryPath) . '">' . h(page_t('open_app', $lang)) . '</a>'
            . '</article>';
    }
    $clientI18n = json_encode([
        'not_connected' => page_t('not_connected', $lang),
        'none' => page_t('none', $lang),
        'account_load_prompt' => page_t('account_load_prompt', $lang),
        'no_movement' => page_t('no_movement', $lang),
        'no_library_download' => page_t('no_library_download', $lang),
        'no_payment' => page_t('no_payment', $lang),
        'no_ticket' => page_t('no_ticket', $lang),
        'no_message' => page_t('no_message', $lang),
        'view' => page_t('view', $lang),
        'open' => page_t('open', $lang),
        'close' => page_t('close', $lang),
        'reopen' => page_t('reopen', $lang),
        'loaded' => page_t('loaded', $lang),
        'invalid_session' => page_t('invalid_session', $lang),
        'ticket_missing' => page_t('ticket_missing', $lang),
        'login_denied' => page_t('login_denied', $lang),
        'register_sent' => page_t('register_sent', $lang),
        'register_denied' => page_t('register_denied', $lang),
        'account_activated' => page_t('account_activated', $lang),
        'activation_denied' => page_t('activation_denied', $lang),
        'resend_sent' => page_t('resend_sent', $lang),
        'resend_denied' => page_t('resend_denied', $lang),
        'profile_saved' => page_t('profile_saved', $lang),
        'profile_email_pending' => page_t('profile_email_pending', $lang),
        'email_change_verified' => page_t('email_change_verified', $lang),
        'verify_new_email_hint' => page_t('verify_new_email_hint', $lang),
        'profile_denied' => page_t('profile_denied', $lang),
        'checkout_redirect' => page_t('checkout_redirect', $lang),
        'checkout_denied' => page_t('checkout_denied', $lang),
        'portal_redirect' => page_t('portal_redirect', $lang),
        'portal_denied' => page_t('portal_denied', $lang),
        'ticket_denied' => page_t('ticket_denied', $lang),
        'reply_denied' => page_t('reply_denied', $lang),
        'status_denied' => page_t('status_denied', $lang),
        'status' => page_t('status', $lang),
        'status_active' => page_t('status_active', $lang),
        'archived' => page_t('archived', $lang),
        'priority' => page_t('priority', $lang),
        'priority_normal' => page_t('priority_normal', $lang),
        'updated' => page_t('updated', $lang),
        'support' => page_t('support', $lang),
        'pdf' => page_t('pdf', $lang),
        'client' => page_t('role_client', $lang),
        'activation_unavailable' => page_t('activation_unavailable', $lang),
        'activation_failed' => page_t('activation_failed', $lang),
        'too_many_requests' => page_t('too_many_requests', $lang),
        'invalid_credentials' => page_t('invalid_credentials', $lang),
        'reauthentication_required' => page_t('reauthentication_required', $lang),
        'email_verification_failed' => page_t('email_verification_failed', $lang),
        'email_verification_unavailable' => page_t('email_verification_unavailable', $lang),
        'email_exists' => page_t('email_exists', $lang),
        'weak_password' => page_t('weak_password', $lang),
        'invalid_profile' => page_t('invalid_profile', $lang),
        'profile_update_failed' => page_t('profile_update_failed', $lang),
        'password_reset_request_sent' => page_t('password_reset_request_sent', $lang),
        'password_reset_request_failed' => page_t('password_reset_request_failed', $lang),
        'password_reset_success' => page_t('password_reset_success', $lang),
        'password_reset_invalid' => page_t('password_reset_invalid', $lang),
        'password_reset_failed' => page_t('password_reset_failed', $lang),
        'password_confirmation_mismatch' => page_t('password_confirmation_mismatch', $lang),
        'billing_legal_required' => page_t('billing_legal_required', $lang),
        'deletion_request_sent' => page_t('deletion_request_sent', $lang),
        'deletion_request_failed' => page_t('deletion_request_failed', $lang),
        'invalid_deletion_confirmation' => page_t('invalid_deletion_confirmation', $lang),
        'legal_consent_required' => page_t('legal_consent_required', $lang),
        'legal_policy_unconfigured' => page_t('legal_policy_unconfigured', $lang),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $accountUser = function_exists('current_user') ? current_user() : null;
    $isAuthenticated = is_array($accountUser);
    $accountTitleKey = $isAuthenticated ? 'account_title' : 'account_guest_title';
    $accountBodyKey = $isAuthenticated ? 'account_body' : 'account_guest_body';
    page_response(page_t($accountTitleKey, $lang), '
	      <section class="page-title">
	        <p class="eyebrow">' . h(page_t('account_eyebrow', $lang)) . '</p>
	        <h1>' . h(page_t($accountTitleKey, $lang)) . '</h1>
	        <p>' . h(page_t($accountBodyKey, $lang)) . '</p>
	      </section>
	      <p id="account-status-message" class="notice account-status-message" data-account-message role="status" aria-live="polite">' . h(page_t('account_load_prompt', $lang)) . '</p>
' . (!$isAuthenticated ? '
	      <section class="account-guest" data-account-guest-shell>
' . (function_exists('dev_signin_panel') ? dev_signin_panel('user') : '') . '
	        <section class="account-grid">
	          <div class="panel">
	            <h2>' . h(page_t('login', $lang)) . '</h2>
	            <form class="client-form" data-login-form>
		      <label><span>' . h(page_t('email', $lang)) . '</span><input name="email" type="email" autocomplete="username"' . (function_exists('dev_field_placeholder') ? dev_field_placeholder('user_email') : '') . ' required></label>
		      <label><span>' . h(page_t('password', $lang)) . '</span><input name="password" type="password" autocomplete="current-password"' . (function_exists('dev_field_placeholder') ? dev_field_placeholder('user_password') : '') . ' required></label>
	              <div class="form-actions">
	                <button type="submit">' . h(page_t('login', $lang)) . '</button>
	                <button type="button" data-forgot-password-open>' . h(page_t('forgot_password', $lang)) . '</button>
	              </div>
	            </form>
	          </div>
	          <div class="panel">
	            <h2>' . h(page_t('create_account', $lang)) . '</h2>
	            <form class="client-form" data-register-form>
	              <label><span>' . h(page_t('name', $lang)) . '</span><input name="display_name" type="text" maxlength="120"></label>
	              <label><span>' . h(page_t('email', $lang)) . '</span><input name="email" type="email" placeholder="' . h(page_t('email_placeholder', $lang)) . '" required></label>
	              <label><span>' . h(page_t('password', $lang)) . '</span><input name="password" type="password" minlength="8" maxlength="200" required></label>
	              <button type="submit">' . h(page_t('create_account', $lang)) . '</button>
	            </form>
	          </div>
	          <div class="panel">
	            <h2>' . h(page_t('activation', $lang)) . '</h2>
	            <form class="client-form" data-activation-form>
	              <label><span>' . h(page_t('email', $lang)) . '</span><input name="email" type="email" placeholder="' . h(page_t('email_placeholder', $lang)) . '" required></label>
	              <label><span>' . h(page_t('code', $lang)) . '</span><input name="code" type="text" inputmode="numeric" minlength="6" maxlength="6" autocomplete="one-time-code" required></label>
	              <div class="form-actions">
	                <button type="submit">' . h(page_t('activate', $lang)) . '</button>
	                <button type="button" data-resend-activation>' . h(page_t('resend_code', $lang)) . '</button>
	              </div>
	            </form>
	          </div>
	        </section>
	      </section>
' : '') . '
	      <section class="panel account-recovery-panel" data-password-recovery-shell hidden>
	        <div data-password-reset-request-view>
	          <h2>' . h(page_t('forgot_password_title', $lang)) . '</h2>
	          <p>' . h(page_t('forgot_password_body', $lang)) . '</p>
	          <form class="client-form" data-forgot-password-form>
	            <label><span>' . h(page_t('email', $lang)) . '</span><input name="email" type="email" autocomplete="email" required></label>
	            <div class="form-actions">
	              <button type="submit">' . h(page_t('forgot_password_submit', $lang)) . '</button>
	              <button type="button" data-password-recovery-cancel>' . h(page_t('cancel', $lang)) . '</button>
	            </div>
	          </form>
	        </div>
	        <div data-password-reset-view hidden>
	          <h2>' . h(page_t('password_reset_title', $lang)) . '</h2>
	          <p>' . h(page_t('password_reset_body', $lang)) . '</p>
	          <form class="client-form" data-password-reset-form>
	            <label><span>' . h(page_t('new_password', $lang)) . '</span><input name="password" type="password" minlength="8" maxlength="200" autocomplete="new-password" required></label>
	            <label><span>' . h(page_t('password_confirmation', $lang)) . '</span><input name="password_confirmation" type="password" minlength="8" maxlength="200" autocomplete="new-password" required></label>
	            <div class="form-actions">
	              <button type="submit">' . h(page_t('password_reset_submit', $lang)) . '</button>
	              <button type="button" data-password-recovery-cancel>' . h(page_t('cancel', $lang)) . '</button>
	            </div>
	          </form>
	        </div>
	      </section>
' . ($isAuthenticated ? '
	      <section class="panel account-panel" data-account-summary>
	        <div class="stat"><span>' . h(page_t('status', $lang)) . '</span><strong data-account-state>' . h(page_t('not_connected', $lang)) . '</strong></div>
	        <div class="stat"><span>' . h(page_t('email', $lang)) . '</span><strong data-account-email>-</strong></div>
	        <div class="stat"><span>' . h(page_t('credits_total', $lang)) . '</span><strong data-account-credits-total>0</strong></div>
	        <div class="stat"><span>' . h(page_t('credits_reserved', $lang)) . '</span><strong data-account-credits-reserved>0</strong></div>
	        <div class="stat"><span>' . h(page_t('credits_available', $lang)) . '</span><strong data-account-credits-available>0</strong></div>
	        <div class="stat"><span>' . h(page_t('subscription', $lang)) . '</span><strong data-account-plan>' . h(page_t('none', $lang)) . '</strong></div>
	      </section>
	      <div data-account-authenticated-shell>
	      <nav class="tab-nav" data-tab-nav role="tablist" aria-label="' . h(page_t('account_sections', $lang)) . '">
		        <a id="tab-account-profile" role="tab" aria-selected="true" aria-controls="account-profile" data-tab-target="account-profile" href="#account-profile">' . h(page_t('profile', $lang)) . '</a>
		        <a id="tab-account-billing" role="tab" aria-selected="false" aria-controls="account-billing" data-tab-target="account-billing" href="#account-billing">' . h(page_t('billing', $lang)) . '</a>
		        <a id="tab-account-support" role="tab" aria-selected="false" aria-controls="account-support" data-tab-target="account-support" href="#account-support">' . h(page_t('support', $lang)) . '</a>
		        <a id="tab-account-app" role="tab" aria-selected="false" aria-controls="account-app" data-tab-target="account-app" href="#account-app">' . h(page_t('app', $lang)) . '</a>
	      </nav>

	      <section class="tab-panel" id="account-profile" data-tab-panel role="tabpanel" aria-labelledby="tab-account-profile">
        <section class="panel">
	          <h2>' . h(page_t('profile', $lang)) . '</h2>
	          <form class="client-form profile-form" data-profile-form aria-describedby="account-status-message">
	            <label><span>' . h(page_t('name', $lang)) . '</span><input name="display_name" type="text" maxlength="120"></label>
	            <label><span>' . h(page_t('email', $lang)) . '</span><input name="email" type="email" required></label>
	            <label><span>' . h(page_t('current_password', $lang)) . '</span><input name="current_password" type="password" autocomplete="current-password" aria-describedby="current-password-hint"></label>
	            <p id="current-password-hint" class="control-note">' . h(page_t('current_password_hint', $lang)) . '</p>
	            <label><span>' . h(page_t('new_password', $lang)) . '</span><input name="password" type="password" minlength="8" maxlength="200" autocomplete="new-password" placeholder="' . h(page_t('keep_password', $lang)) . '"></label>
	            <div class="form-actions">
	              <button type="submit">' . h(page_t('save_profile', $lang)) . '</button>
	              <button type="button" data-logout>' . h(page_t('logout', $lang)) . '</button>
	            </div>
	          </form>
	          <form class="client-form" data-email-verification-form hidden>
	            <h3>' . h(page_t('verify_new_email', $lang)) . '</h3>
	            <p data-pending-email-hint></p>
	            <label><span>' . h(page_t('code', $lang)) . '</span><input name="code" type="text" inputmode="numeric" minlength="6" maxlength="6" autocomplete="one-time-code" required></label>
	            <button type="submit">' . h(page_t('verify_email', $lang)) . '</button>
	          </form>
          <section class="account-danger-zone" aria-labelledby="deletion-request-title">
            <h3 id="deletion-request-title">' . h(page_t('deletion_request_title', $lang)) . '</h3>
            <p>' . h(page_t('deletion_request_body', $lang)) . '</p>
            <form class="client-form" data-deletion-request-form aria-describedby="account-status-message">
              <label><span>' . h(page_t('current_password', $lang)) . '</span><input name="current_password" type="password" autocomplete="current-password" required></label>
              <label><span>' . h(page_t('deletion_confirmation_label', $lang)) . '</span><input name="confirmation" type="text" autocomplete="off" required></label>
              <button type="submit" class="danger-button">' . h(page_t('deletion_request_submit', $lang)) . '</button>
            </form>
          </section>
        </section>
      </section>

	      <section class="tab-panel" id="account-billing" data-tab-panel role="tabpanel" aria-labelledby="tab-account-billing" hidden>
        <section class="panel">
	          <h2>' . h(page_t('credit_history', $lang)) . '</h2>
	          <div class="table-wrap"><table><thead><tr><th>' . h(page_t('delta', $lang)) . '</th><th>' . h(page_t('reason', $lang)) . '</th><th>' . h(page_t('reference', $lang)) . '</th><th>' . h(page_t('date', $lang)) . '</th></tr></thead><tbody data-ledger-rows><tr><td colspan="4">' . h(page_t('not_connected', $lang)) . '.</td></tr></tbody></table></div>
        </section>

        <section class="panel">
	          <h2>' . h(page_t('library_download_history', $lang)) . '</h2>
	          <div class="table-wrap"><table><thead><tr><th>' . h(page_t('id', $lang)) . '</th><th>' . h(page_t('file', $lang)) . '</th><th>' . h(page_t('cost', $lang)) . '</th><th>' . h(page_t('status', $lang)) . '</th><th>' . h(page_t('date', $lang)) . '</th></tr></thead><tbody data-library-download-rows><tr><td colspan="5">' . h(page_t('not_connected', $lang)) . '.</td></tr></tbody></table></div>
        </section>

        <section class="account-grid">
        <div class="panel">
	          <h2>' . h(page_t('subscription', $lang)) . '</h2>
	          <div class="client-summary compact">
	            <div class="stat"><span>' . h(page_t('plan', $lang)) . '</span><strong data-billing-plan>' . h(page_t('none', $lang)) . '</strong></div>
	            <div class="stat"><span>' . h(page_t('status', $lang)) . '</span><strong data-billing-status>' . h(page_t('none', $lang)) . '</strong></div>
	            <div class="stat"><span>' . h(page_t('period_end', $lang)) . '</span><strong data-billing-period>-</strong></div>
	          </div>
	        </div>
	        <div class="panel">
	          <h2>' . h(page_t('stripe_title', $lang)) . '</h2>
	          <p>' . h(page_t('stripe_body', $lang)) . '</p>
          <div class="form-actions billing-actions" aria-describedby="billing-offer-help">
            <button type="button" data-billing-offer="credits"' . $topUpDisabled . '>' . h($topUpLabel) . '</button>
            <button type="button" data-billing-offer="atelier"' . $atelierDisabled . '>' . h($subscriptionOfferLabel('Atelier', $billingOffers['atelier'])) . '</button>
            <button type="button" data-billing-offer="pro"' . $proDisabled . '>' . h($subscriptionOfferLabel('Pro', $billingOffers['pro'])) . '</button>
	            <button type="button" data-billing-portal>' . h(page_t('stripe_portal', $lang)) . '</button>
          </div>
          <p id="billing-offer-help" class="control-note">' . h(page_t('billing_offer_help', $lang)) . '</p>
          <label class="checkbox-label billing-legal-consent"><input type="checkbox" data-legal-consent> <span>' . h(page_t('billing_legal_consent', $lang)) . ' <a href="' . h(page_path_with_lang('/terms', $lang)) . '">' . h(page_t('footer_terms', $lang)) . '</a> · <a href="' . h(page_path_with_lang('/legal', $lang)) . '">' . h(page_t('footer_legal', $lang)) . '</a></span></label>
          <p data-checkout-message role="status" aria-live="polite"></p>
        </div>
      </section>

        <section class="panel">
	          <h2>' . h(page_t('invoices_payments', $lang)) . '</h2>
	          <div class="table-wrap"><table><thead><tr><th>' . h(page_t('id', $lang)) . '</th><th>' . h(page_t('amount', $lang)) . '</th><th>' . h(page_t('status', $lang)) . '</th><th>' . h(page_t('description', $lang)) . '</th><th>' . h(page_t('invoice', $lang)) . '</th><th>' . h(page_t('date', $lang)) . '</th></tr></thead><tbody data-payment-rows><tr><td colspan="6">' . h(page_t('not_connected', $lang)) . '.</td></tr></tbody></table></div>
        </section>
      </section>

	      <section class="tab-panel panel support-panel" id="account-support" data-tab-panel role="tabpanel" aria-labelledby="tab-account-support" hidden>
        <div class="section-heading">
          <div>
	            <p class="eyebrow">' . h(page_t('support', $lang)) . '</p>
	            <h2>' . h(page_t('tickets', $lang)) . '</h2>
	          </div>
	          <span class="section-hint">' . h(page_t('ticket_hint', $lang)) . '</span>
	        </div>
	        <div class="support-layout">
	          <form class="client-form ticket-form support-compose" data-ticket-form>
	            <h3>' . h(page_t('new_ticket', $lang)) . '</h3>
	            <label><span>' . h(page_t('subject', $lang)) . '</span><input name="subject" type="text" placeholder="' . h(page_t('ticket_subject_placeholder', $lang)) . '" maxlength="140" required></label>
	            <label><span>' . h(page_t('message', $lang)) . '</span><textarea name="body" rows="4" placeholder="' . h(page_t('ticket_message_placeholder', $lang)) . '" maxlength="5000" required></textarea></label>
	            <button type="submit">' . h(page_t('send_ticket', $lang)) . '</button>
	          </form>
	          <div class="support-inbox">
	            <h3>' . h(page_t('my_requests', $lang)) . '</h3>
	            <div class="table-wrap"><table><thead><tr><th>' . h(page_t('id', $lang)) . '</th><th>' . h(page_t('subject', $lang)) . '</th><th>' . h(page_t('status', $lang)) . '</th><th>' . h(page_t('priority', $lang)) . '</th><th>' . h(page_t('updated', $lang)) . '</th><th></th></tr></thead><tbody data-ticket-rows><tr><td colspan="6">' . h(page_t('not_connected', $lang)) . '.</td></tr></tbody></table></div>
	            <div class="ticket-detail" data-ticket-detail hidden>
              <div class="ticket-detail-header">
                <div>
	                  <h3 data-ticket-title>' . h(page_t('ticket', $lang)) . '</h3>
	                  <p data-ticket-meta></p>
	                </div>
	                <button type="button" data-ticket-toggle-status>' . h(page_t('change_status', $lang)) . '</button>
	              </div>
	              <div class="ticket-thread" data-ticket-thread></div>
	              <form class="client-form ticket-form" data-ticket-reply-form>
	                <label><span>' . h(page_t('reply', $lang)) . '</span><textarea name="body" rows="3" maxlength="5000" required></textarea></label>
	                <button type="submit">' . h(page_t('reply_thread', $lang)) . '</button>
              </form>
            </div>
          </div>
        </div>
      </section>

	      <section class="tab-panel grid" id="account-app" data-tab-panel role="tabpanel" aria-labelledby="tab-account-app" hidden>
	        ' . $appChoices . '
	        <article><h2>' . h(page_t('master_server', $lang)) . '</h2><p>' . h(page_t('master_server_body', $lang)) . '</p></article>
	        <article><h2>' . h(page_t('stripe_title', $lang)) . '</h2><p>' . h(page_t('stripe_webhook_body', $lang)) . '</p></article>
	      </section>
	      </div>
' : '') . '

	      <script nonce="' . h(csp_nonce()) . '">
	      const I18N = ' . ($clientI18n ?: '{}') . ';
	      const LANG = "' . h($lang) . '";
	      const t = (key) => I18N[key] || key;
	      localStorage.removeItem("nichoir-auth-token");
	      let selectedTicketId = null;
	      let selectedTicket = null;
	      let passwordResetToken = "";
	      const resetFragment = new URLSearchParams(window.location.hash.replace(/^#/, ""));
	      const fragmentToken = resetFragment.get("reset_token") || "";
	      if (/^[A-Za-z0-9_-]{43}$/.test(fragmentToken)) {
	        passwordResetToken = fragmentToken;
	        history.replaceState(null, "", window.location.pathname + window.location.search);
	      }
	      const passwordResetSuccessPending = sessionStorage.getItem("nichoir-password-reset-success") === "1";
	      if (passwordResetSuccessPending) sessionStorage.removeItem("nichoir-password-reset-success");
	      const setText = (selector, value) => {
	        const element = document.querySelector(selector);
	        if (element) element.textContent = value;
	      };
	      const setHtml = (selector, value) => {
	        const element = document.querySelector(selector);
	        if (element) element.innerHTML = value;
	      };
	      const esc = (value) => String(value ?? "").replace(/[&<>"\x27]/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;", "\x27": "&#39;" }[c]));
	      const row = (cells) => `<tr>${cells.map((cell) => `<td>${esc(cell)}</td>`).join("")}</tr>`;
	      const locale = LANG === "en" ? "en-CA" : "fr-CA";
	      const fmtDate = (value) => {
	        if (!value) return "-";
	        const date = new Date(value);
	        return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleString(locale);
	      };
	      const fmtMoney = (cents, currency) => new Intl.NumberFormat(locale, {
	        style: "currency",
	        currency: String(currency || "cad").toUpperCase(),
	      }).format(Number(cents || 0) / 100);

      async function api(path, options = {}) {
        const headers = { "Content-Type": "application/json", ...(options.headers || {}) };
        const res = await fetch(path, { credentials: "same-origin", ...options, headers });
        const payload = await res.json().catch(() => ({}));
        if (!res.ok || payload.ok === false) throw new Error(payload.error || `api_${res.status}`);
        return payload;
      }

      function setAccountDashboardVisible(isConnected) {
        const guestShell = document.querySelector("[data-account-guest-shell]");
        const authenticatedShell = document.querySelector("[data-account-authenticated-shell]");
        const accountSummary = document.querySelector("[data-account-summary]");
        if (guestShell) guestShell.hidden = isConnected;
        if (authenticatedShell) authenticatedShell.hidden = !isConnected;
        if (accountSummary) accountSummary.hidden = !isConnected;
      }

      function showPasswordRecovery(view) {
        const recovery = document.querySelector("[data-password-recovery-shell]");
        if (!recovery) return;
        recovery.hidden = false;
        const guestShell = document.querySelector("[data-account-guest-shell]");
        const authenticatedShell = document.querySelector("[data-account-authenticated-shell]");
        const accountSummary = document.querySelector("[data-account-summary]");
        if (guestShell) guestShell.hidden = true;
        if (authenticatedShell) authenticatedShell.hidden = true;
        if (accountSummary) accountSummary.hidden = true;
        const requestView = recovery.querySelector("[data-password-reset-request-view]");
        const resetView = recovery.querySelector("[data-password-reset-view]");
        if (requestView) requestView.hidden = view !== "request";
        if (resetView) resetView.hidden = view !== "reset";
        recovery.querySelector(view === "reset" ? "[name=password]" : "[name=email]")?.focus();
      }

      function closePasswordRecovery() {
        passwordResetToken = "";
        const recovery = document.querySelector("[data-password-recovery-shell]");
        if (recovery) recovery.hidden = true;
        setAccountDashboardVisible(Boolean(document.querySelector("[data-account-authenticated-shell]")));
      }

      function renderLoggedOut(messageText = t("account_load_prompt")) {
        if (!document.querySelector("[data-account-guest-shell]") && document.querySelector("[data-account-authenticated-shell]")) {
          window.location.reload();
          return;
        }
        setAccountDashboardVisible(false);
        selectedTicketId = null;
        selectedTicket = null;
        setText("[data-account-state]", t("not_connected"));
        setText("[data-account-email]", "-");
        setText("[data-account-credits-total]", "0");
        setText("[data-account-credits-reserved]", "0");
        setText("[data-account-credits-available]", "0");
        setText("[data-account-plan]", t("none"));
        document.querySelector("[data-profile-form]")?.reset();
        const emailVerificationForm = document.querySelector("[data-email-verification-form]");
        if (emailVerificationForm) emailVerificationForm.hidden = true;
        setText("[data-billing-plan]", t("none"));
        setText("[data-billing-status]", t("none"));
        setText("[data-billing-period]", "-");
        setHtml("[data-ledger-rows]", `<tr><td colspan="4">${esc(t("not_connected"))}.</td></tr>`);
        setHtml("[data-library-download-rows]", `<tr><td colspan="5">${esc(t("not_connected"))}.</td></tr>`);
        setHtml("[data-payment-rows]", `<tr><td colspan="6">${esc(t("not_connected"))}.</td></tr>`);
        setHtml("[data-ticket-rows]", `<tr><td colspan="6">${esc(t("not_connected"))}.</td></tr>`);
        renderTicketDetail(null);
        document.querySelector("[data-account-message]").textContent = messageText;
      }

	      function readableError(error) {
	        const code = error?.message || String(error);
	        const labels = {
	          activation_unavailable: t("activation_unavailable"),
	          activation_failed: t("activation_failed"),
	          too_many_requests: t("too_many_requests"),
	          invalid_credentials: t("invalid_credentials"),
	          reauthentication_required: t("reauthentication_required"),
	          email_verification_failed: t("email_verification_failed"),
	          email_verification_unavailable: t("email_verification_unavailable"),
	          email_exists: t("email_exists"),
	          weak_password: t("weak_password"),
	          invalid_profile: t("invalid_profile"),
	          profile_update_failed: t("profile_update_failed"),
	          password_reset_invalid: t("password_reset_invalid"),
	          password_reset_failed: t("password_reset_failed"),
	          password_confirmation_mismatch: t("password_confirmation_mismatch"),
              invalid_deletion_confirmation: t("invalid_deletion_confirmation"),
              legal_consent_required: t("legal_consent_required"),
              legal_policy_unconfigured: t("legal_policy_unconfigured"),
	        };
	        return labels[code] || code;
	      }

      async function loadAccount() {
        const message = document.querySelector("[data-account-message]");
        try {
          const account = await api("/api/me");
          if (!document.querySelector("[data-account-authenticated-shell]")) {
            window.location.reload();
            return;
          }
          setAccountDashboardVisible(true);
          setText("[data-account-state]", account.user.status || t("status_active"));
          setText("[data-account-email]", account.user.email);
          setText("[data-account-credits-total]", account.user.credits_total ?? account.user.credits ?? 0);
          setText("[data-account-credits-reserved]", account.user.credits_reserved ?? 0);
          setText("[data-account-credits-available]", account.user.credits_available ?? account.user.credits_usable ?? account.user.credits ?? 0);
          setText("[data-account-plan]", account.user.subscription_status);
          document.querySelector("[data-profile-form] [name=display_name]").value = account.user.display_name || "";
          document.querySelector("[data-profile-form] [name=email]").value = account.user.pending_email || account.user.email || "";
          const emailVerificationForm = document.querySelector("[data-email-verification-form]");
          if (emailVerificationForm) {
            emailVerificationForm.hidden = !account.user.pending_email;
            const hint = emailVerificationForm.querySelector("[data-pending-email-hint]");
            if (hint) hint.textContent = t("verify_new_email_hint").replace("{email}", account.user.pending_email || "");
          }
	          const ledger = await api("/api/credits/ledger");
	          document.querySelector("[data-ledger-rows]").innerHTML = ledger.ledger.length
	            ? ledger.ledger.map((item) => row([item.delta, item.reason, item.reference || "-", fmtDate(item.created_at)])).join("")
	            : `<tr><td colspan="4">${esc(t("no_movement"))}</td></tr>`;
          const libraryDownloads = await api("/api/library/downloads");
	          document.querySelector("[data-library-download-rows]").innerHTML = (libraryDownloads.downloads || []).length
	            ? libraryDownloads.downloads.map((item) => row([`#${item.id}`, item.original_filename || item.title || "-", item.credit_cost, item.archived ? t("archived") : (item.media_type || "-"), fmtDate(item.downloaded_at)])).join("")
	            : `<tr><td colspan="5">${esc(t("no_library_download"))}</td></tr>`;
          const billing = await api("/api/billing/summary");
          setText("[data-billing-plan]", billing.subscription.plan || t("none"));
          setText("[data-billing-status]", billing.subscription.status || t("none"));
          setText("[data-billing-period]", billing.subscription.current_period_end || "-");
	          document.querySelector("[data-payment-rows]").innerHTML = billing.payments.length
	            ? billing.payments.map((item) => `<tr><td>${esc(item.id)}</td><td>${esc(fmtMoney(item.amount_cents, item.currency))}</td><td>${esc(item.status)}</td><td>${esc(item.description || "-")}</td><td>${item.invoice_url ? `<a href="${esc(item.invoice_url)}" target="_blank" rel="noreferrer">${esc(t("view"))}</a>` : "-"} ${item.invoice_pdf ? `<a href="${esc(item.invoice_pdf)}" target="_blank" rel="noreferrer">${esc(t("pdf"))}</a>` : ""}</td><td>${esc(fmtDate(item.created_at))}</td></tr>`).join("")
	            : `<tr><td colspan="6">${esc(t("no_payment"))}</td></tr>`;
          const tickets = await api("/api/tickets");
          renderTicketRows(tickets.tickets || []);
	          message.textContent = t("loaded");
	        } catch (err) {
	          renderLoggedOut(err.message === "unauthorized" ? t("account_load_prompt") : `${t("invalid_session")}: ${err.message || err}`);
	        }
      }

	      function renderTicketRows(tickets) {
	        document.querySelector("[data-ticket-rows]").innerHTML = tickets.length
	          ? tickets.map((item) => `<tr${Number(item.id) === Number(selectedTicketId) ? ` class="selected-row"` : ``}><td>#${esc(item.id)}</td><td>${esc(item.subject)}</td><td>${esc(item.status)}</td><td>${esc(item.priority || t("priority_normal"))}</td><td>${esc(fmtDate(item.updated_at || item.created_at))}</td><td><button type="button" data-open-ticket="${esc(item.id)}">${esc(t("open"))}</button></td></tr>`).join("")
	          : `<tr><td colspan="6">${esc(t("no_ticket"))}</td></tr>`;
        if (!tickets.some((item) => Number(item.id) === Number(selectedTicketId))) {
          selectedTicketId = tickets[0]?.id || null;
        }
        if (selectedTicketId) loadTicketDetail(selectedTicketId);
        else renderTicketDetail(null);
      }

      function renderTicketDetail(payload) {
        const box = document.querySelector("[data-ticket-detail]");
        if (!box) return;
        if (!payload || !payload.ticket) {
          box.hidden = true;
          selectedTicket = null;
          return;
        }
        selectedTicket = payload.ticket;
        box.hidden = false;
        document.querySelector("[data-ticket-title]").textContent = `#${payload.ticket.id} - ${payload.ticket.subject}`;
	        document.querySelector("[data-ticket-meta]").textContent = `${t("status")}: ${payload.ticket.status} · ${t("priority")}: ${payload.ticket.priority || t("priority_normal")} · ${t("updated")}: ${fmtDate(payload.ticket.updated_at)}`;
	        document.querySelector("[data-ticket-toggle-status]").textContent = payload.ticket.status === "open" ? t("close") : t("reopen");
        document.querySelector("[data-ticket-reply-form]").hidden = payload.ticket.status !== "open";
        document.querySelector("[data-ticket-thread]").innerHTML = (payload.messages || []).length
	          ? payload.messages.map((message) => `<article class="ticket-message ${esc(message.author_role || t("client"))}"><header><strong>${message.author_role === "admin" ? t("support") : t("client")}</strong><span>${esc(fmtDate(message.created_at))}</span></header><p>${esc(message.body).replace(/\\n/g, "<br>")}</p></article>`).join("")
	          : `<p>${esc(t("no_message"))}</p>`;
      }

      async function loadTicketDetail(ticketId) {
        if (!ticketId) return;
        selectedTicketId = ticketId;
	        try {
	          renderTicketDetail(await api(`/api/tickets/${ticketId}`));
	        } catch (err) {
	          document.querySelector("[data-account-message]").textContent = `${t("ticket_missing")}: ${err.message || err}`;
	        }
      }

      async function login(email, password) {
        const payload = await api("/api/auth/login", {
          method: "POST",
          body: JSON.stringify({ email, password }),
        });
        await loadAccount();
      }

      document.querySelector("[data-login-form]")?.addEventListener("submit", async (event) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
	        try {
	          await login(data.get("email"), data.get("password"));
	        } catch (err) {
	          document.querySelector("[data-account-message]").textContent = `${t("login_denied")}: ${readableError(err)}`;
	        }
      });

      document.querySelector("[data-forgot-password-open]")?.addEventListener("click", () => {
        const loginEmail = document.querySelector("[data-login-form] [name=email]")?.value || "";
        const recoveryEmail = document.querySelector("[data-forgot-password-form] [name=email]");
        if (recoveryEmail) recoveryEmail.value = loginEmail;
        showPasswordRecovery("request");
      });

      document.querySelectorAll("[data-password-recovery-cancel]").forEach((button) => {
        button.addEventListener("click", closePasswordRecovery);
      });

      document.querySelector("[data-forgot-password-form]")?.addEventListener("submit", async (event) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        try {
          await api("/api/auth/forgot-password", {
            method: "POST",
            body: JSON.stringify({ email: data.get("email"), lang: LANG }),
          });
          event.currentTarget.reset();
          document.querySelector("[data-account-message]").textContent = t("password_reset_request_sent");
        } catch (err) {
          document.querySelector("[data-account-message]").textContent = `${t("password_reset_request_failed")}: ${readableError(err)}`;
        }
      });

      document.querySelector("[data-password-reset-form]")?.addEventListener("submit", async (event) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        if (data.get("password") !== data.get("password_confirmation")) {
          document.querySelector("[data-account-message]").textContent = t("password_confirmation_mismatch");
          return;
        }
        try {
          await api("/api/auth/reset-password", {
            method: "POST",
            body: JSON.stringify({
              token: passwordResetToken,
              password: data.get("password"),
              password_confirmation: data.get("password_confirmation"),
              lang: LANG,
            }),
          });
          event.currentTarget.reset();
          passwordResetToken = "";
          if (document.querySelector("[data-account-authenticated-shell]")) {
            sessionStorage.setItem("nichoir-password-reset-success", "1");
            window.location.replace(`/account?lang=${encodeURIComponent(LANG)}`);
            return;
          }
          closePasswordRecovery();
          document.querySelector("[data-account-message]").textContent = t("password_reset_success");
          document.querySelector("[data-login-form] [name=email]")?.focus();
        } catch (err) {
          document.querySelector("[data-account-message]").textContent = `${t("password_reset_failed")}: ${readableError(err)}`;
        }
      });

      document.querySelector("[data-register-form]")?.addEventListener("submit", async (event) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        try {
          const payload = await api("/api/auth/register", {
            method: "POST",
            body: JSON.stringify({
              email: data.get("email"),
              password: data.get("password"),
              display_name: data.get("display_name"),
            }),
          });
          document.querySelector("[data-activation-form] [name=email]").value = payload.email || data.get("email");
          document.querySelector("[data-activation-form] [name=code]").focus();
	          document.querySelector("[data-account-message]").textContent = t("register_sent");
	        } catch (err) {
	          document.querySelector("[data-account-message]").textContent = `${t("register_denied")}: ${readableError(err)}`;
	        }
      });

      document.querySelector("[data-activation-form]")?.addEventListener("submit", async (event) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        try {
          const payload = await api("/api/auth/activate", {
            method: "POST",
            body: JSON.stringify({ email: data.get("email"), code: data.get("code") }),
          });
          event.currentTarget.reset();
	          document.querySelector("[data-account-message]").textContent = t("account_activated");
	          await loadAccount();
	        } catch (err) {
	          document.querySelector("[data-account-message]").textContent = `${t("activation_denied")}: ${readableError(err)}`;
	        }
      });

      document.querySelector("[data-resend-activation]")?.addEventListener("click", async () => {
        const email = document.querySelector("[data-activation-form] [name=email]").value || document.querySelector("[data-register-form] [name=email]").value;
        try {
          await api("/api/auth/resend-activation", {
            method: "POST",
            body: JSON.stringify({ email }),
          });
	          document.querySelector("[data-account-message]").textContent = t("resend_sent");
	        } catch (err) {
	          document.querySelector("[data-account-message]").textContent = `${t("resend_denied")}: ${readableError(err)}`;
	        }
      });

      document.querySelector("[data-profile-form]")?.addEventListener("submit", async (event) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        try {
          const body = {
            display_name: data.get("display_name"),
            email: data.get("email"),
            current_password: data.get("current_password"),
          };
          if (data.get("password")) body.password = data.get("password");
	          const payload = await api("/api/profile", {
            method: "POST",
            body: JSON.stringify(body),
          });
          event.currentTarget.querySelector("[name=password]").value = "";
	          event.currentTarget.querySelector("[name=current_password]").value = "";
	          document.querySelector("[data-account-message]").textContent = payload.requires_email_verification ? t("profile_email_pending") : t("profile_saved");
	          await loadAccount();
	        } catch (err) {
	          document.querySelector("[data-account-message]").textContent = `${t("profile_denied")}: ${readableError(err)}`;
	        }
      });

	      document.querySelector("[data-email-verification-form]")?.addEventListener("submit", async (event) => {
	        event.preventDefault();
	        const data = new FormData(event.currentTarget);
	        try {
	          await api("/api/profile/verify-email", {
	            method: "POST",
	            body: JSON.stringify({ code: data.get("code") }),
	          });
	          event.currentTarget.reset();
	          document.querySelector("[data-account-message]").textContent = t("email_change_verified");
	          await loadAccount();
	        } catch (err) {
	          document.querySelector("[data-account-message]").textContent = `${t("profile_denied")}: ${readableError(err)}`;
	        }
	      });

      document.querySelector("[data-deletion-request-form]")?.addEventListener("submit", async (event) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        try {
          await api("/api/account/deletion-request", {
            method: "POST",
            body: JSON.stringify({
              current_password: data.get("current_password"),
              confirmation: data.get("confirmation"),
            }),
          });
          event.currentTarget.reset();
          document.querySelector("[data-account-message]").textContent = t("deletion_request_sent");
          await loadTickets();
        } catch (err) {
          document.querySelector("[data-account-message]").textContent = `${t("deletion_request_failed")}: ${readableError(err)}`;
        }
      });

      document.querySelectorAll("[data-billing-offer]").forEach((button) => {
        button.addEventListener("click", async () => {
          const consent = document.querySelector("[data-legal-consent]");
          if (!consent?.checked) {
            document.querySelector("[data-checkout-message]").textContent = t("billing_legal_required");
            consent?.focus();
            return;
          }
          try {
            const payload = await api("/api/checkout/stripe-link", {
              method: "POST",
              body: JSON.stringify({ offer: button.dataset.billingOffer, legal_consent: true }),
            });
	            document.querySelector("[data-checkout-message]").textContent = `${t("checkout_redirect")} ${payload.offer}...`;
	            window.location.href = payload.checkout_url;
	          } catch (err) {
	            document.querySelector("[data-checkout-message]").textContent = `${t("checkout_denied")}: ${readableError(err)}`;
	          }
        });
      });
      document.querySelector("[data-billing-portal]")?.addEventListener("click", async () => {
        try {
          const payload = await api("/api/billing/portal", { method: "POST" });
	          document.querySelector("[data-checkout-message]").textContent = t("portal_redirect");
	          window.location.href = payload.portal_url;
	        } catch (err) {
	          document.querySelector("[data-checkout-message]").textContent = `${t("portal_denied")}: ${err.message || err}`;
	        }
      });
      document.querySelector("[data-logout]")?.addEventListener("click", async () => {
        try { await api("/api/auth/logout", { method: "POST" }); } catch {}
        window.location.reload();
      });

      document.querySelector("[data-ticket-form]")?.addEventListener("submit", async (event) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        try {
          await api("/api/tickets", {
            method: "POST",
            body: JSON.stringify({ subject: data.get("subject"), body: data.get("body") }),
          });
          event.currentTarget.reset();
          selectedTicketId = null;
          await loadAccount();
	        } catch (err) {
	          document.querySelector("[data-account-message]").textContent = `${t("ticket_denied")}: ${err.message || err}`;
	        }
      });

      document.querySelector("[data-ticket-rows]")?.addEventListener("click", async (event) => {
        const button = event.target.closest("[data-open-ticket]");
        if (!button) return;
        await loadTicketDetail(button.dataset.openTicket);
        await loadAccount();
      });

      document.querySelector("[data-ticket-reply-form]")?.addEventListener("submit", async (event) => {
        event.preventDefault();
        if (!selectedTicketId) return;
        const data = new FormData(event.currentTarget);
        try {
          const payload = await api(`/api/tickets/${selectedTicketId}/messages`, {
            method: "POST",
            body: JSON.stringify({ body: data.get("body") }),
          });
          event.currentTarget.reset();
          renderTicketDetail(payload);
          await loadAccount();
	        } catch (err) {
	          document.querySelector("[data-account-message]").textContent = `${t("reply_denied")}: ${err.message || err}`;
	        }
      });

      document.querySelector("[data-ticket-toggle-status]")?.addEventListener("click", async () => {
        if (!selectedTicketId || !selectedTicket) return;
        const status = selectedTicket.status === "open" ? "closed" : "open";
        try {
          renderTicketDetail(await api(`/api/tickets/${selectedTicketId}/status`, {
            method: "POST",
            body: JSON.stringify({ status }),
          }));
          await loadAccount();
	        } catch (err) {
	          document.querySelector("[data-account-message]").textContent = `${t("status_denied")}: ${err.message || err}`;
	        }
	      });

      document.addEventListener("visibilitychange", () => {
        if (document.visibilityState === "visible" && document.querySelector("[data-account-authenticated-shell]")) {
          loadAccount();
        }
      });
      window.addEventListener("pageshow", (event) => {
        if (event.persisted && document.querySelector("[data-account-authenticated-shell]")) loadAccount();
      });

      if (passwordResetToken) {
        showPasswordRecovery("reset");
      } else {
        loadAccount().then(() => {
          if (passwordResetSuccessPending) {
            document.querySelector("[data-account-message]").textContent = t("password_reset_success");
          }
        });
      }
      </script>
    ', '/account');
}
