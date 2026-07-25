<?php
/**
 * Outillage de connexion dev (placeholders et panneau de remplissage).
 *
 * Charge par helpers.php uniquement hors production et exclu de l'artefact
 * cPanel (scripts/build-cpanel-artifact.sh) : aucun identifiant de demo ne
 * doit etre empaquete. Ne jamais inclure ce fichier depuis le code empaquete.
 */

function dev_signin_credentials(): array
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
    $credentials = dev_signin_credentials();
    $value = (string) ($credentials[$key] ?? '');
    return $value === '' ? '' : ' placeholder="' . h($value) . '"';
}

function dev_signin_panel(string $page): string
{
    $credentials = dev_signin_credentials();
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
