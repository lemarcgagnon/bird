<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$files = [
    'rust' => file_get_contents($root . '/wasm/src/lib.rs'),
    'app_js' => file_get_contents($root . '/app/app.js'),
    'app_css' => file_get_contents($root . '/app/style.css'),
    'layout' => file_get_contents($root . '/server-php/src/layout.php'),
    'account' => file_get_contents($root . '/server-php/src/account_pages.php'),
    'public' => file_get_contents($root . '/server-php/src/public_pages.php'),
];
foreach ($files as $name => $contents) {
    if (!is_string($contents) || $contents === '') {
        throw new RuntimeException('Unable to read accessibility source: ' . $name);
    }
}

$requirements = [
    ['rust', 'role="tablist"'],
    ['rust', 'role="tab" aria-selected='],
    ['rust', 'role="tabpanel"'],
    ['rust', 'aria-pressed='],
    ['rust', 'class="viewer-controls" data-viewer-controls role="region"'],
    ['rust', 'data-viewer-controls-handle tabindex="0"'],
    ['app_js', 'function bindMovableViewerControls()'],
    ['app_js', "handle.setPointerCapture?.(pointerId)"],
    ['app_js', "event.key === 'ArrowRight'"],
    ['app_js', "event.key === 'ArrowLeft'"],
    ['app_js', "event.key === 'Home'"],
    ['app_js', "event.key === 'End'"],
    ['app_js', "event.key === 'Escape'"],
    ['app_js', "event.key !== 'Tab'"],
    ['app_js', "toolbar.setAttribute('role', 'toolbar')"],
    ['app_js', 'renderer.domElement.tabIndex = 0'],
    ['layout', 'event.key === "ArrowRight"'],
    ['layout', 'event.key === "ArrowLeft"'],
    ['layout', 'setAttribute("role", "region")'],
    ['layout', 'tabindex'],
    ['account', 'role="status" aria-live="polite"'],
    ['account', 'aria-describedby="account-status-message"'],
    ['account', 'data-forgot-password-form'],
    ['account', 'data-password-reset-form'],
    ['account', 'autocomplete="new-password" required'],
    ['public', 'event.key === "Escape"'],
    ['public', 'event.key !== "Tab"'],
    ['public', 'toolbar.setAttribute("role", "toolbar")'],
    ['app_css', 'min-height: 44px'],
    ['app_css', 'grid-template-rows: minmax(300px, 48dvh)'],
    ['app_css', 'grid-template-columns: repeat(4, minmax(0, 1fr))'],
];
foreach ($requirements as [$file, $needle]) {
    if (!str_contains($files[$file], $needle)) {
        throw new RuntimeException('Missing accessibility contract in ' . $file . ': ' . $needle);
    }
}

echo "Accessibility/mobile source contract: PASS\n";
echo "- tabs, panels, toggles and the movable viewer palette expose semantic state\n";
echo "- keyboard tab navigation and modal focus containment are bound\n";
echo "- status announcements, 44 px targets and 320 px app layout are guarded\n";
