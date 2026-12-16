<?php
// shared sidebar + mobile bar for every admin page
$here = basename($_SERVER['SCRIPT_NAME']);
$items = [
    ['admin_index.php',      'bi-grid-1x2-fill',   'Dashboard'],
    ['admin_users.php',      'bi-people-fill',     'Manage Users'],
    ['admin_categories.php', 'bi-tags-fill',       'Categories'],
    ['admin_products.php',   'bi-box-seam-fill',   'Services'],
    ['admin_gateways.php',   'bi-credit-card-2-front-fill', 'Gateways'],
    ['admin_deposits.php',   'bi-cash-stack',      'Manage Deposits'],
    ['admin_bonus.php',      'bi-gift-fill',       'Bonuses'],
    ['admin_refer.php',      'bi-diagram-3-fill',  'Refer System'],
    ['admin_contact.php',    'bi-headset',         'Contact & AI Chat'],
    ['admin_message.php',    'bi-megaphone-fill',  'Broadcast & Message'],
    ['admin_backup.php',     'bi-cloud-arrow-down-fill', 'Backup & Restore'],
    ['admin_settings.php',   'bi-sliders',         'Settings'],
];
?>
<div class="mobile-header">
    <div class="m-brand"><i class="bi bi-lightning-charge-fill"></i> SMM Panel</div>
    <button class="menu-toggle" id="menuToggle" aria-label="Menu"><i class="bi bi-list"></i></button>
</div>
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <span class="brand-mark"><i class="bi bi-lightning-charge-fill"></i></span>
        <span>SMM Panel</span>
    </div>
    <?php foreach ($items as $n => [$href, $icon, $label]): ?>
        <div class="nav-item" style="--i:<?= $n ?>">
            <a href="<?= $href ?>" class="<?= $here === $href ? 'active' : '' ?>"><i class="bi <?= $icon ?>"></i> <?= $label ?></a>
        </div>
    <?php endforeach; ?>
    <div class="nav-item nav-logout" style="--i:<?= count($items) ?>">
        <a href="admin_index.php?logout=true"><i class="bi bi-box-arrow-right"></i> Secure Logout</a>
    </div>
</aside>
