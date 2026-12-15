<?php
/** join_ui.php - অ্যানিমেশনযুক্ত Force Join স্ক্রিন */
function render_join_page($channels, $missing_ids)
{
    $e = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
    $rows = '';
    foreach (array_values($channels) as $i => $c) {
        $done = !in_array($c['chat_id'], $missing_ids, true);
        $rows .= '<a class="ch' . ($done ? ' done' : '') . '" style="--i:' . $i . '" data-id="' . $e($c['chat_id']) . '" href="' . $e($c['link'] ?: '#') . '">'
            . '<span class="ic">📢</span><span class="nm">' . $e($c['title']) . '</span><span class="st"></span></a>';
    }
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    ?><!DOCTYPE html><html lang="bn"><head><meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<script src="https://telegram.org/js/telegram-web-app.js"></script>
<link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;600;700&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0}
body{font-family:'Hind Siliguri',sans-serif;background:#0d1640;color:#fff;min-height:100vh;padding:32px 18px;text-align:center}
main{max-width:380px;margin:auto}
.stage{position:relative;width:150px;height:150px;margin:0 auto 18px}
.stage i{position:absolute;inset:25px;border:2px solid #229ED9;border-radius:50%;animation:wave 2.4s ease-out infinite}
.stage i+i{animation-delay:1.2s}
svg{position:relative;width:150px;height:150px}
.shackle{transition:transform .6s cubic-bezier(.3,1.8,.5,1)}
.open .shackle{transform:translateY(-12px) rotate(18deg);transform-origin:96px 70px}
.body{fill:#229ED9;transition:fill .4s}.open .body{fill:#2ee6a6}
h1{font-size:23px}p{color:#b7c3ee;margin:4px 0 20px}
.ch{display:flex;align-items:center;gap:12px;padding:14px;margin-bottom:10px;border-radius:16px;background:#1b2760;border:1px solid #33448f;color:#fff;text-decoration:none;text-align:left;animation:in .5s both;animation-delay:calc(var(--i)*90ms)}
.ch:active{transform:scale(.97)}
.nm{flex:1;font-weight:600;overflow-wrap:anywhere}
.st::after{content:'Join';background:#229ED9;padding:5px 14px;border-radius:20px;font-size:14px;display:inline-block}
.done{border-color:#2ee6a6}.done .st::after{content:'✓';background:#2ee6a6;color:#0d1640;animation:pop .4s}
button{width:100%;margin-top:10px;padding:15px;border:0;border-radius:16px;font:700 17px 'Hind Siliguri',sans-serif;background:#2ee6a6;color:#0d1640;cursor:pointer}
button:disabled{opacity:.7}
#msg{min-height:24px;margin-top:12px;color:#ffb4b4}
.shake{animation:shake .45s}
@keyframes wave{from{transform:scale(.8);opacity:.9}to{transform:scale(1.6);opacity:0}}
@keyframes in{from{opacity:0;transform:translateX(-24px)}}
@keyframes pop{from{transform:scale(0)}70%{transform:scale(1.3)}}
@keyframes shake{25%{transform:translateX(-9px)}75%{transform:translateX(9px)}}
@media (prefers-reduced-motion:reduce){*,*::after{animation:none!important;transition:none!important}}
</style></head><body><main>
<div class="stage" id="stage"><i></i><i></i>
<svg viewBox="0 0 150 150" aria-hidden="true"><path class="shackle" d="M54 74V56a21 21 0 0 1 42 0v18" fill="none" stroke="#fff" stroke-width="9" stroke-linecap="round"/><rect class="body" x="42" y="70" width="66" height="52" rx="13"/><circle cx="75" cy="92" r="7" fill="#0d1640"/><rect x="72" y="94" width="6" height="14" rx="3" fill="#0d1640"/></svg></div>
<h1>চ্যানেলে জয়েন করুন</h1><p>সবগুলোতে জয়েন করলেই অ্যাপ খুলে যাবে।</p>
<?= $rows ?>
<button id="v">Verify করুন</button><div id="msg" role="status"></div>
</main>
<script>
var tg = window.Telegram && Telegram.WebApp, v = document.getElementById('v'), msg = document.getElementById('msg'), busy = false;
document.querySelectorAll('.ch').forEach(function (a) {
    a.addEventListener('click', function (ev) {
        ev.preventDefault();
        var u = a.getAttribute('href');
        if (u === '#') return;
        if (tg && tg.initData) tg.openTelegramLink(u); else location.href = u;
    });
});
function check(manual) {
    if (busy) return;
    busy = true; v.disabled = true; v.textContent = 'যাচাই হচ্ছে...'; msg.textContent = '';
    fetch(location.pathname, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: 'join_check=1'})
    .then(function (r) { return r.json(); })
    .then(function (d) {
        document.querySelectorAll('.ch').forEach(function (a) { a.classList.toggle('done', d.missing.indexOf(a.dataset.id) === -1); });
        if (!d.missing.length) {
            document.getElementById('stage').classList.add('open');
            v.textContent = '✓ যাচাই সফল';
            if (tg && tg.HapticFeedback) tg.HapticFeedback.notificationOccurred('success');
            setTimeout(function () { location.replace(location.pathname); }, 1100);
            return;
        }
        reset();
        if (manual) {
            msg.textContent = 'আরো ' + d.missing.length + 'টি চ্যানেলে জয়েন বাকি।';
            var s = document.getElementById('stage');
            s.classList.remove('shake'); void s.offsetWidth; s.classList.add('shake');
        }
    })
    .catch(function () { reset(); msg.textContent = 'যাচাই করা যায়নি। আবার চাপুন।'; });
}
function reset() { busy = false; v.disabled = false; v.textContent = 'Verify করুন'; }
v.onclick = function () { check(true); };
document.addEventListener('visibilitychange', function () { if (!document.hidden) check(false); });
window.addEventListener('focus', function () { check(false); });
</script></body></html><?php
}
