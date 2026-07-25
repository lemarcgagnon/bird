<?php

declare(strict_types=1);

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_private_config(): array
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }
    $path = (string) getenv('NICHOIR_CONFIG_FILE');
    if ($path === '') {
        $path = dirname(__DIR__, 2) . '/config/production.php';
    }
    if (!is_file($path)) {
        $config = [];
        return $config;
    }
    try {
        $loaded = require $path;
    } catch (Throwable) {
        $loaded = [];
    }
    $config = is_array($loaded) ? $loaded : [];
    return $config;
}

function app_environment(): string
{
    $env = strtolower(trim(app_config_value('NICHOIR_ENV', 'development')));
    if (in_array($env, ['production', 'prod'], true)) {
        return 'production';
    }
    if (in_array($env, ['development', 'dev', 'local'], true)) {
        return 'development';
    }
    throw new RuntimeException('Invalid NICHOIR_ENV. Use development or production.');
}

function app_is_production(): bool
{
    return app_environment() === 'production';
}

function app_validate_runtime_config(): void
{
    if (!app_is_production()) {
        return;
    }

    $missing = [];
    foreach (['NICHOIR_PUBLIC_BASE_URL', 'NICHOIR_ADMIN_PASSWORD_HASH', 'NICHOIR_LOG_HASH_SALT'] as $name) {
        if (app_config_value($name) === '') {
            $missing[] = $name;
        }
    }

    if ($missing !== []) {
        throw new RuntimeException('Production configuration is incomplete. Missing: ' . implode(', ', $missing));
    }

    if (app_config_value('NICHOIR_DEBUG') === '1') {
        throw new RuntimeException('NICHOIR_DEBUG must be disabled in production.');
    }
    if (app_config_value('NICHOIR_ALLOW_UNSIGNED_STRIPE_WEBHOOKS') === '1') {
        throw new RuntimeException('Unsigned Stripe webhooks are not allowed in production.');
    }
}

function app_config_value(string $name, string $default = ''): string
{
    $env = getenv($name);
    if (is_string($env) && $env !== '') {
        return $env;
    }
    $config = app_private_config();
    $value = $config[$name] ?? null;
    return is_scalar($value) && (string) $value !== '' ? (string) $value : $default;
}

function app_apply_runtime_security(): void
{
    error_reporting(E_ALL);
    ini_set('log_errors', '1');
    ini_set('display_errors', app_config_value('NICHOIR_DEBUG') === '1' ? '1' : '0');
    $maxSeconds = max(5, min(120, (int) app_config_value('NICHOIR_MAX_REQUEST_SECONDS', '30')));
    ini_set('max_execution_time', (string) $maxSeconds);
}

function app_is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function app_secure_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => app_environment() === 'production' ? true : app_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function money_cents(int $amountCents, string $currency): string
{
    $amount = number_format($amountCents / 100, 2, ',', ' ');
    return $amount . ' ' . strtoupper($currency);
}

function dev_login_credentials(): array
{
    if (app_is_production()) {
        return [];
    }
    return [
        'user_email' => app_config_value('NICHOIR_DEV_USER_EMAIL', 'client.demo@nichoir.local'),
        'user_password' => app_config_value('NICHOIR_DEV_USER_PASSWORD', 'client-demo-2026'),
        'admin_password' => app_config_value('NICHOIR_DEV_ADMIN_PASSWORD', 'admin-demo-2026'),
    ];
}

function dev_field_placeholder(string $key): string
{
    $credentials = dev_login_credentials();
    $value = (string) ($credentials[$key] ?? '');
    return $value === '' ? '' : ' placeholder="' . h($value) . '"';
}

function dev_login_panel(string $page): string
{
    $credentials = dev_login_credentials();
    if ($credentials === []) {
        return '';
    }
    $userActive = $page === 'user';
    $userAction = $userActive
        ? '<button type="button" data-dev-fill="user" data-email="' . h($credentials['user_email']) . '" data-password="' . h($credentials['user_password']) . '">Remplir le formulaire client</button>'
        : '<a href="/account">Ouvrir la page client</a>';
    $adminAction = !$userActive
        ? '<button type="button" data-dev-fill="admin" data-password="' . h($credentials['admin_password']) . '">Remplir le formulaire admin</button>'
        : '<a href="' . h(admin_base_path()) . '">Ouvrir le back-office</a>';
    return '
      <section class="panel dev-login-panel" data-dev-login>
        <p class="eyebrow">Mode developpement</p>
        <div class="form-actions" role="group" aria-label="Profil de connexion dev">
          <button type="button" data-dev-tab="user" aria-pressed="' . ($userActive ? 'true' : 'false') . '">Utilisateur</button>
          <button type="button" data-dev-tab="admin" aria-pressed="' . ($userActive ? 'false' : 'true') . '">Admin</button>
        </div>
        <div data-dev-card="user"' . ($userActive ? '' : ' hidden') . '>
          <p>Courriel : <code>' . h($credentials['user_email']) . '</code><br>Mot de passe : <code>' . h($credentials['user_password']) . '</code></p>
          <p>' . $userAction . '</p>
        </div>
        <div data-dev-card="admin"' . ($userActive ? ' hidden' : '') . '>
          <p>Mot de passe admin : <code>' . h($credentials['admin_password']) . '</code></p>
          <p>' . $adminAction . '</p>
        </div>
      </section>
      <script nonce="' . h(csp_nonce()) . '">
      (function () {
        var root = document.querySelector("[data-dev-login]");
        if (!root) { return; }
        var tabs = root.querySelectorAll("[data-dev-tab]");
        var cards = root.querySelectorAll("[data-dev-card]");
        tabs.forEach(function (tab) {
          tab.addEventListener("click", function () {
            tabs.forEach(function (t) { t.setAttribute("aria-pressed", t === tab ? "true" : "false"); });
            cards.forEach(function (card) { card.hidden = card.getAttribute("data-dev-card") !== tab.getAttribute("data-dev-tab"); });
          });
        });
        var fill = root.querySelector("[data-dev-fill]");
        if (!fill) { return; }
        fill.addEventListener("click", function () {
          var mode = fill.getAttribute("data-dev-fill");
          if (mode === "user") {
            var form = document.querySelector("form[data-login-form]");
            if (!form) { return; }
            form.querySelector("input[name=\"email\"]").value = fill.getAttribute("data-email");
            form.querySelector("input[name=\"password\"]").value = fill.getAttribute("data-password");
            return;
          }
          var adminPassword = document.querySelector("form input[name=\"password\"]");
          if (adminPassword) { adminPassword.value = fill.getAttribute("data-password"); }
        });
      })();
      </script>';
}
