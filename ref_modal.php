<?php
/**
 * ref_modal.php - রেফারেল পপআপ (index.php-তে include হয়)
 *  1) নতুন ইউজার রেফার লিংকে এলে  -> "🎉 Congratulations!" পপআপ ($ref_popup, সার্ভার থেকে, একবারই)
 *  2) নিজের লিংকে নিজে ঢুকলে      -> "🚫 SELF REFERRAL DETECTED!" পপআপ (প্রতিবার অ্যাপ খোলায় একবার)
 */
$__rm_self_text = ref_text_self(ref_display_name($user));
$__rm_data = [
    'welcome' => (isset($ref_popup) && $ref_popup && $ref_popup['type'] === 'welcome') ? $ref_popup['text'] : null,
    'self'    => $__rm_self_text,
    'me'      => (string)$user['chat_id'],
];
?>
<style>
#refOverlay{position:fixed;inset:0;z-index:99999;display:none;align-items:center;justify-content:center;padding:20px;background:rgba(10,16,44,.62);backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px)}
#refOverlay.show{display:flex;animation:refFade .25s ease-out}
#refBox{width:100%;max-width:360px;max-height:86vh;overflow:auto;background:#fff;border-radius:26px;padding:26px 22px 20px;text-align:center;box-shadow:0 25px 60px rgba(0,0,0,.35);animation:refPop .35s cubic-bezier(.2,1.4,.4,1)}
#refIcon{font-size:54px;line-height:1;margin-bottom:10px}
#refText{white-space:pre-line;text-align:left;font-size:14.5px;line-height:1.65;color:#1e293b;word-break:break-word}
#refBtn{width:100%;margin-top:18px;border:0;border-radius:14px;padding:13px;font-weight:600;font-size:15px;color:#fff;cursor:pointer}
#refBox.welcome #refBtn{background:linear-gradient(135deg,#4facfe,#6366f1)}
#refBox.self #refBtn{background:linear-gradient(135deg,#ef4444,#dc2626)}
#refBox.self{border-top:6px solid #ef4444}
#refBox.welcome{border-top:6px solid #4facfe}
@keyframes refFade{from{opacity:0}to{opacity:1}}
@keyframes refPop{from{transform:scale(.82);opacity:0}to{transform:scale(1);opacity:1}}
</style>
<div id="refOverlay" role="dialog" aria-modal="true">
    <div id="refBox">
        <div id="refIcon"></div>
        <div id="refText"></div>
        <button type="button" id="refBtn">ঠিক আছে</button>
    </div>
</div>
<script>
(function () {
    var D = <?= json_encode($__rm_data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var tg = window.Telegram && window.Telegram.WebApp;
    var ov = document.getElementById('refOverlay'), box = document.getElementById('refBox');
    var queue = [];

    function show(kind, text) {
        box.className = kind;
        document.getElementById('refIcon').textContent = kind === 'welcome' ? '🎉' : '🚫';
        document.getElementById('refText').textContent = text;   // textContent = নিরাপদ (HTML ইনজেকশন নেই)
        ov.classList.add('show');
        try { if (tg && tg.HapticFeedback) tg.HapticFeedback.notificationOccurred(kind === 'welcome' ? 'success' : 'error'); } catch (e) {}
    }
    function next() {
        ov.classList.remove('show');
        var n = queue.shift();
        if (n) setTimeout(function () { show(n[0], n[1]); }, 250);
    }
    document.getElementById('refBtn').onclick = next;

    // নিজের লিংকে ঢুকেছে কিনা (start_param বা ?ref=)
    function startParam() {
        var p = '';
        try { p = (tg && tg.initDataUnsafe && tg.initDataUnsafe.start_param) || ''; } catch (e) {}
        if (!p) { try { p = new URLSearchParams(location.search).get('ref') || ''; } catch (e) {} }
        if (!p) { var m = /tgWebAppStartParam=([^&]+)/.exec(location.hash || ''); if (m) p = decodeURIComponent(m[1]); }
        var r = /^(?:ref_?)?(\d{5,15})$/i.exec(String(p).trim());
        return r ? r[1] : '';
    }

    if (D.welcome) queue.push(['welcome', D.welcome]);

    var sp = startParam();
    if (sp && sp === D.me) {
        var key = 'selfref_' + sp + '_' + ((tg && tg.initDataUnsafe && tg.initDataUnsafe.auth_date) || '');
        var seen = false;
        try { seen = sessionStorage.getItem(key) === '1'; sessionStorage.setItem(key, '1'); } catch (e) {}
        if (!seen) queue.push(['self', D.self]);
    }

    var first = queue.shift();
    if (first) show(first[0], first[1]);
})();
</script>
