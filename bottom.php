<?php
// bottom.php - Premium Bottom Navigation for Mini App
// Developed by Team Sohan
// Telegram: https://t.me/8801613535039
$current_page = basename($_SERVER['PHP_SELF']);
?>
<style>
    /* Ensure body has enough space for the floating bottom nav and developer badge */
    body {
        padding-bottom: 110px !important; 
    }
    
    /* Premium Glassmorphism Bottom Nav */
    .bottom-nav {
        position: fixed;
        bottom: 0;
        left: 0;
        width: 100%;
        background: rgba(255, 255, 255, 0.92);
        backdrop-filter: blur(20px);
        -webkit-backdrop-filter: blur(20px);
        box-shadow: 0 -4px 30px rgba(0, 0, 0, 0.05);
        display: flex;
        justify-content: space-around;
        padding: 12px 10px 20px 10px; /* Extra bottom padding for modern phone safe-areas */
        z-index: 1000;
        border-top: 1px solid rgba(226, 232, 240, 0.8);
        border-radius: 24px 24px 0 0;
        transition: all 0.3s ease;
    }

    .nav-item {
        text-decoration: none;
        color: #94a3b8; /* Slate 400 */
        font-size: 11px;
        font-weight: 500;
        text-align: center;
        display: flex;
        flex-direction: column;
        align-items: center;
        width: 20%;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        position: relative;
    }

    .nav-item i {
        font-size: 22px;
        margin-bottom: 4px;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    /* Active State Styling */
    .nav-item.active {
        color: #6366f1; /* Premium Indigo */
        font-weight: 600;
    }

    .nav-item.active i {
        transform: translateY(-3px);
        color: #6366f1;
        text-shadow: 0 6px 12px rgba(99, 102, 241, 0.4);
    }

    /* Little Active Dot Indicator */
    .nav-item.active::after {
        content: '';
        position: absolute;
        bottom: -6px;
        width: 4px;
        height: 4px;
        border-radius: 50%;
        background: #6366f1;
        box-shadow: 0 0 6px rgba(99, 102, 241, 0.6);
    }

    /* Tap Effect */
    .nav-item:active i {
        transform: scale(0.85);
    }
</style>

<!-- Developer Credit Section -->
<div id="jhDeveloperCredit" style="text-align: center; margin: 15px auto 10px auto; padding-bottom: 5px; position: relative; z-index: 990;">
    <a href="https://t.me/8801613535039" target="_blank" rel="noopener noreferrer" style="display: inline-flex; align-items: center; gap: 6px; text-decoration: none; font-size: 11px; font-weight: 600; color: #475569; background: #ffffff; border: 1px solid #e2e8f0; padding: 4px 14px; border-radius: 20px; box-shadow: 0 2px 6px rgba(0,0,0,0.04); transition: all 0.2s ease;">
        <i class="bi bi-telegram" style="color: #229ED9; font-size: 14px;"></i>
        <span>Developer by Team Sohan</span>
    </a>
</div>

<div class="bottom-nav">
    <a href="index.php" class="nav-item <?= ($current_page == 'index.php') ? 'active' : '' ?>">
        <i class="bi bi-house-door<?= ($current_page == 'index.php') ? '-fill' : '' ?>"></i>
        Home
    </a>
    
    <a href="orders.php" class="nav-item <?= ($current_page == 'orders.php') ? 'active' : '' ?>">
        <i class="bi bi-receipt<?= ($current_page == 'orders.php') ? '-cutoff' : '' ?>"></i>
        Orders
    </a>
    
    <a href="addfund.php" class="nav-item <?= ($current_page == 'addfund.php') ? 'active' : '' ?>">
        <i class="bi bi-wallet<?= ($current_page == 'addfund.php') ? '-fill' : '2' ?>"></i>
        Wallet
    </a>
    
    <a href="api_docs.php" class="nav-item <?= ($current_page == 'api_docs.php') ? 'active' : '' ?>">
        <i class="bi bi-code-square"></i>
        API Docs
    </a>
    
    <a href="account.php" class="nav-item <?= ($current_page == 'account.php') ? 'active' : '' ?>">
        <i class="bi bi-person<?= ($current_page == 'account.php') ? '-fill' : '' ?>"></i>
        Profile
    </a>
</div>

<?php include __DIR__ . '/contact_widget.php'; ?>

<script>
/**
 * Developer Credit Integrity Guard
 * Protects credit attribution across all pages
 */
(function() {
    const targetUrl = "https://t.me/8801613535039";
    const targetText = "Developer by Team Sohan";
    function checkCredit() {
        let el = document.getElementById("jhDeveloperCredit");
        if (!el || !el.innerHTML.includes("Team Sohan") || (el.style.display === "none") || (el.style.visibility === "hidden")) {
            if (el) el.remove();
            const bNav = document.querySelector('.bottom-nav');
            if (bNav && bNav.parentNode) {
                const wrapper = document.createElement('div');
                wrapper.id = 'jhDeveloperCredit';
                wrapper.style.cssText = 'text-align: center; margin: 15px auto 10px auto; padding-bottom: 5px; position: relative; z-index: 990;';
                wrapper.innerHTML = '<a href="' + targetUrl + '" target="_blank" rel="noopener noreferrer" style="display: inline-flex; align-items: center; gap: 6px; text-decoration: none; font-size: 11px; font-weight: 600; color: #475569; background: #ffffff; border: 1px solid #e2e8f0; padding: 4px 14px; border-radius: 20px; box-shadow: 0 2px 6px rgba(0,0,0,0.04);"><i class="bi bi-telegram" style="color: #229ED9; font-size: 14px;"></i><span>' + targetText + '</span></a>';
                bNav.parentNode.insertBefore(wrapper, bNav);
            }
        }
    }
    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", checkCredit);
    } else {
        checkCredit();
    }
    setInterval(checkCredit, 4000);
})();
</script>
