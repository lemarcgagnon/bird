<?php

declare(strict_types=1);

$root = dirname(__DIR__);

require_once $root . '/server-php/src/helpers.php';
require_once $root . '/server-php/src/db.php';
require_once $root . '/server-php/src/stripe.php';
require_once $root . '/server-php/src/stripe_webhook.php';
require_once $root . '/server-php/src/public_pages.php';
require_once $root . '/server-php/src/admin_pages.php';

function test_fail(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function test_same(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        test_fail($message . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function test_true(bool $value, string $message): void
{
    if (!$value) {
        test_fail($message);
    }
}

function test_user_credits(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare('SELECT credits FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

$databasePath = trim((string) getenv('NICHOIR_SQLITE_PATH'));
if ($databasePath === '' || !str_contains($databasePath, '/tmp/') || !str_contains($databasePath, 'test')) {
    test_fail('Refusing to run without a disposable test database under /tmp.');
}

run_migrations();
$pdo = db();

test_same(
    1,
    (int) $pdo->query("SELECT COUNT(*) FROM schema_migrations WHERE migration = '004_stripe_credit_grants.sql'")->fetchColumn(),
    'The Stripe credit grant migration must be applied'
);

$_POST = [
    'stripe_currency' => 'cad',
    'stripe_price_credits' => 'price_topup_test',
    'stripe_price_atelier' => 'price_atelier_test',
    'stripe_price_pro' => 'price_pro_test',
    'stripe_credits_quantity' => '40',
    'stripe_atelier_credits_quantity' => '120',
    'stripe_pro_credits_quantity' => '300',
];
admin_update_stripe_settings($pdo);
$_POST = [];

$offers = stripe_offer_catalog($pdo);
test_same('payment', $offers['credits']['mode'], 'The credit offer must stay a one-time payment');
test_same(40, $offers['credits']['credits'], 'The top-up quantity must come from admin settings');
test_same('subscription', $offers['atelier']['mode'], 'Atelier must stay a subscription');
test_same(120, $offers['atelier']['credits'], 'Atelier quantity must come from admin settings');
test_same('subscription', $offers['pro']['mode'], 'Pro must stay a subscription');
test_same(300, $offers['pro']['credits'], 'Pro quantity must come from admin settings');

$pdo->prepare(
    'INSERT INTO users (email, password_hash, display_name, credits, status, email_verified_at, stripe_customer_id)
     VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP, ?)'
)->execute([
    'stripe-credit-test@example.com',
    password_hash('StripeCreditTest-2026!', PASSWORD_DEFAULT),
    'Stripe Credit Test',
    0,
    'active',
    'cus_credit_test',
]);
$userId = (int) $pdo->lastInsertId();

$topUp = [
    'id' => 'cs_topup_001',
    'customer' => 'cus_credit_test',
    'amount_total' => 999,
    'currency' => 'cad',
    'payment_status' => 'paid',
    'metadata' => [
        'user_id' => (string) $userId,
        'offer' => 'credits',
        'plan' => 'credits',
        'credits' => '40',
    ],
];
$topUpResult = stripe_process_event($pdo, 'checkout.session.completed', $topUp);
test_same(40, $topUpResult['credits_granted'], 'The top-up must grant its configured credits');
$topUpDuplicate = stripe_process_event($pdo, 'checkout.session.completed', $topUp);
test_same(0, $topUpDuplicate['credits_granted'], 'A repeated Checkout session must not grant twice');
test_same(40, test_user_credits($pdo, $userId), 'The top-up balance must be exact');
test_same(0, (int) $pdo->query('SELECT COUNT(*) FROM subscriptions')->fetchColumn(), 'A top-up must not create a subscription');

$delayedTopUp = $topUp;
$delayedTopUp['id'] = 'cs_topup_delayed_001';
$delayedTopUp['payment_status'] = 'unpaid';
$delayedPending = stripe_process_event($pdo, 'checkout.session.completed', $delayedTopUp);
test_same(0, $delayedPending['credits_granted'], 'An unpaid Checkout session must not grant credits');
test_same(40, test_user_credits($pdo, $userId), 'An unpaid Checkout session must leave the balance unchanged');
$delayedTopUp['payment_status'] = 'paid';
$delayedSucceeded = stripe_process_event($pdo, 'checkout.session.async_payment_succeeded', $delayedTopUp);
test_same(40, $delayedSucceeded['credits_granted'], 'A delayed payment must grant credits only after async success');
$delayedDuplicate = stripe_process_event($pdo, 'checkout.session.async_payment_succeeded', $delayedTopUp);
test_same(0, $delayedDuplicate['credits_granted'], 'A repeated async success must not grant twice');
test_same(80, test_user_credits($pdo, $userId), 'The delayed paid top-up balance must be exact');

$failedTopUp = $topUp;
$failedTopUp['id'] = 'cs_topup_failed_001';
$failedTopUp['payment_status'] = 'unpaid';
$failedTopUpResult = stripe_process_event($pdo, 'checkout.session.async_payment_failed', $failedTopUp);
test_same(0, $failedTopUpResult['credits_granted'], 'A failed delayed payment must not grant credits');
test_same(80, test_user_credits($pdo, $userId), 'A failed delayed payment must leave the balance unchanged');

$subscriptionCheckout = [
    'id' => 'cs_atelier_001',
    'customer' => 'cus_credit_test',
    'subscription' => 'sub_atelier_001',
    'subscription_status' => 'active',
    'amount_total' => 1999,
    'currency' => 'cad',
    'payment_status' => 'paid',
    'metadata' => [
        'user_id' => (string) $userId,
        'offer' => 'atelier',
        'plan' => 'atelier',
        'credits' => '120',
    ],
];
$subscriptionResult = stripe_process_event($pdo, 'checkout.session.completed', $subscriptionCheckout);
test_same(0, $subscriptionResult['credits_granted'], 'Subscription Checkout must wait for its paid invoice');
test_same(80, test_user_credits($pdo, $userId), 'Subscription Checkout must not change the balance');
$subscription = $pdo->query("SELECT plan, status FROM subscriptions WHERE stripe_subscription_id = 'sub_atelier_001'")->fetch();
test_same('atelier', $subscription['plan'] ?? null, 'Atelier subscription must be stored');
test_same('active', $subscription['status'] ?? null, 'Checkout must store an active subscription status');

$atelierInvoiceOne = [
    'id' => 'in_atelier_001',
    'customer' => 'cus_credit_test',
    'subscription' => 'sub_atelier_001',
    'amount_paid' => 1999,
    'currency' => 'cad',
    'status' => 'paid',
    'payment_intent' => 'pi_atelier_001',
];
$invoicePaid = stripe_process_event($pdo, 'invoice.paid', $atelierInvoiceOne);
test_same(120, $invoicePaid['credits_granted'], 'The first paid Atelier invoice must grant the current plan quantity');
$invoiceSucceededDuplicate = stripe_process_event($pdo, 'invoice.payment_succeeded', $atelierInvoiceOne);
test_same(0, $invoiceSucceededDuplicate['credits_granted'], 'The second Stripe success event for one invoice must not double-credit');
test_same(200, test_user_credits($pdo, $userId), 'The first subscription invoice balance must be exact');

setting_set($pdo, 'stripe_atelier_credits_quantity', '150');
$atelierInvoiceTwo = $atelierInvoiceOne;
$atelierInvoiceTwo['id'] = 'in_atelier_002';
$atelierInvoiceTwo['payment_intent'] = 'pi_atelier_002';
$secondInvoice = stripe_process_event($pdo, 'invoice.paid', $atelierInvoiceTwo);
test_same(150, $secondInvoice['credits_granted'], 'A later invoice must use the latest admin-configured Atelier quantity');
test_same(350, test_user_credits($pdo, $userId), 'The changed plan quantity must apply only to the later invoice');

$failedInvoice = $atelierInvoiceOne;
$failedInvoice['id'] = 'in_atelier_failed';
$failedInvoice['status'] = 'open';
$failedInvoice['amount_paid'] = 0;
$failed = stripe_process_event($pdo, 'invoice.payment_failed', $failedInvoice);
test_same(0, $failed['credits_granted'], 'A failed subscription invoice must not grant credits');
test_same(350, test_user_credits($pdo, $userId), 'A failed invoice must leave the balance unchanged');

$proInvoice = [
    'id' => 'in_pro_001',
    'customer' => 'cus_credit_test',
    'subscription' => 'sub_pro_001',
    'amount_paid' => 2499,
    'currency' => 'cad',
    'status' => 'paid',
    'lines' => [
        'data' => [[
            'price' => ['id' => 'price_pro_test'],
        ]],
    ],
];
$proPaid = stripe_process_event($pdo, 'invoice.paid', $proInvoice);
test_same(300, $proPaid['credits_granted'], 'A subscription invoice must resolve Pro from its configured Stripe Price ID');
test_same(650, test_user_credits($pdo, $userId), 'The Pro invoice balance must be exact');

test_same(
    5,
    (int) $pdo->query('SELECT COUNT(*) FROM stripe_credit_grants')->fetchColumn(),
    'Only two paid top-ups and three successful unique invoices may own grant records'
);
test_same(
    3,
    (int) $pdo->query("SELECT COUNT(*) FROM credit_ledger WHERE reason = 'stripe_subscription_credits'")->fetchColumn(),
    'Each successful subscription invoice must have one ledger movement'
);
test_same(
    2,
    (int) $pdo->query("SELECT COUNT(*) FROM credit_ledger WHERE reason = 'stripe_checkout'")->fetchColumn(),
    'Each paid top-up must have one ledger movement'
);

setting_set($pdo, 'stripe_price_atelier', 'price_duplicate_test');
setting_set($pdo, 'stripe_price_pro', 'price_duplicate_test');
$ambiguousPriceRejected = false;
try {
    stripe_invoice_plan($pdo, $userId, [
        'subscription' => 'sub_ambiguous',
        'lines' => ['data' => [['price' => ['id' => 'price_duplicate_test']]]],
    ]);
} catch (RuntimeException $e) {
    $ambiguousPriceRejected = $e->getMessage() === 'stripe_subscription_price_ambiguous';
}
test_true($ambiguousPriceRejected, 'One Stripe Price ID must never resolve to two subscription plans');
setting_set($pdo, 'stripe_price_atelier', 'price_atelier_test');
setting_set($pdo, 'stripe_price_pro', 'price_pro_test');

setting_set($pdo, 'stripe_atelier_credits_quantity', '0');
$unconfiguredRejected = false;
try {
    stripe_assert_offer_checkout_ready(stripe_offer_config($pdo, 'atelier'));
} catch (RuntimeException $e) {
    $unconfiguredRejected = $e->getMessage() === 'stripe_plan_credits_missing';
}
test_true($unconfiguredRejected, 'A subscription Checkout must fail closed until its credit quantity is configured');
setting_set($pdo, 'stripe_atelier_credits_quantity', '150');

$adminPanel = render_stripe_settings_panel($pdo);
test_true(str_contains($adminPanel, 'name="stripe_atelier_credits_quantity"'), 'Admin must expose the Atelier credit quantity');
test_true(str_contains($adminPanel, 'name="stripe_pro_credits_quantity"'), 'Admin must expose the Pro credit quantity');
test_true(str_contains($adminPanel, 'Credits par facture payee'), 'Admin must explain the subscription grant timing');

$_GET['lang'] = 'fr';
$_SERVER['REQUEST_URI'] = '/pricing?lang=fr';
ob_start();
render_pricing_page();
$pricingHtml = (string) ob_get_clean();
test_true(str_contains($pricingHtml, '40 crédits ajoutés après le paiement'), 'Pricing must render the configured top-up quantity');
test_true(str_contains($pricingHtml, '150 crédits par facture payée'), 'Pricing must render the configured Atelier quantity');
test_true(str_contains($pricingHtml, '300 crédits par facture payée'), 'Pricing must render the configured Pro quantity');
test_true(str_contains($pricingHtml, 'de 1 à 5 crédits'), 'Pricing must render the actual catalog cost range');
test_true(!str_contains($pricingHtml, 'Chaque téléchargement premium consomme 3 crédits'), 'Pricing must not claim one fixed export cost');
test_same(
    '150 credits per paid invoice',
    page_tv('pricing_subscription_quantity', ['credits' => 150], 'en'),
    'English pricing must describe the same subscription quantity contract'
);

echo "Stripe plan credit regression: PASS\n";
echo "- top-ups credit once and never create subscriptions\n";
echo "- unpaid and failed delayed payments grant nothing until async success\n";
echo "- Atelier/Pro credit once per paid invoice\n";
echo "- duplicate success events and failed invoices cannot add credits\n";
echo "- later invoices use the latest admin-configured plan quantity\n";
echo "- admin and pricing UI render the configured quantities\n";
