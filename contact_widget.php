<?php
/**
 * contact_widget.php - নিচে ডানদিকের ভাসমান কন্টাক্ট বাটন + AI চ্যাট
 * bottom.php থেকে সব পেজে ইনক্লুড হয়। অ্যাডমিন প্যানেল → "Contact & AI Chat" থেকে নিয়ন্ত্রণ।
 */
if (defined('CONTACT_WIDGET_DONE') || !isset($pdo) || !$pdo) return;
define('CONTACT_WIDGET_DONE', 1);
require_once __DIR__ . '/contact_lib.php';

try {
    $__cw = $pdo->query("SELECT fab_enabled, ai_enabled, ai_api_key, ai_welcome FROM settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) { return; }
if (!$__cw || (int)$__cw['fab_enabled'] !== 1) return;

$__links = contact_active_links($pdo);
$__ai = ((int)$__cw['ai_enabled'] === 1 && trim((string)$__cw['ai_api_key']) !== '');
if (!$__links && !$__ai) return;

$__types = contact_types();
$__welcome = trim((string)$__cw['ai_welcome']);
if ($__welcome === '') $__welcome = 'আসসালামু আলাইকুম! 👋 অ্যাপ সম্পর্কে যেকোনো প্রশ্ন করুন, আমি সাহায্য করব।';
$__h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
?>
<style>
.cw-root{position:fixed;right:16px;bottom:calc(96px + env(safe-area-inset-bottom,0px));z-index:1100;display:flex;flex-direction:column;align-items:flex-end;font-family:'Hind Siliguri','Poppins',system-ui,sans-serif}
.cw-back{position:fixed;inset:0;background:rgba(15,23,42,.38);backdrop-filter:blur(3px);-webkit-backdrop-filter:blur(3px);opacity:0;pointer-events:none;transition:opacity .25s;z-index:-1}
.cw-open .cw-back{opacity:1;pointer-events:auto}
.cw-list{display:flex;flex-direction:column;align-items:flex-end;gap:12px;margin-bottom:14px;max-height:calc(100dvh - 230px);overflow-y:auto;overflow-x:hidden;padding:4px 2px 6px;scrollbar-width:none}
.cw-list::-webkit-scrollbar{display:none}
.cw-item{display:flex;align-items:center;gap:12px;padding:7px 8px 7px 20px;border-radius:40px;background:#fff;color:#0f172a;text-decoration:none;font-weight:700;font-size:16px;box-shadow:0 8px 24px rgba(30,41,59,.16);border:0;cursor:pointer;
  opacity:0;transform:translateY(18px) scale(.9);pointer-events:none;transition:opacity .22s ease,transform .28s cubic-bezier(.3,1.5,.5,1);transition-delay:calc((var(--n) - var(--i)) * 35ms)}
.cw-open .cw-item{opacity:1;transform:none;pointer-events:auto;transition-delay:calc(var(--i) * 45ms)}
.cw-item:active{transform:scale(.96)}
.cw-ic{width:42px;height:42px;border-radius:50%;display:flex;align-items:center;justify-content:center;color:#fff;font-size:20px;flex:none;background:var(--c)}
.cw-ai .cw-ic{background:linear-gradient(135deg,#6366f1,#8b5cf6)}
.cw-fab{width:62px;height:62px;border-radius:50%;border:0;color:#fff;font-size:28px;display:flex;align-items:center;justify-content:center;cursor:pointer;background:linear-gradient(135deg,#6366f1,#4f46e5);box-shadow:0 0 0 7px rgba(99,102,241,.16),0 10px 26px rgba(79,70,229,.45);transition:transform .25s,box-shadow .25s;position:relative}
.cw-fab:active{transform:scale(.92)}
.cw-fab i{position:absolute;transition:transform .3s,opacity .2s}
.cw-fab .cw-x{opacity:0;transform:rotate(-90deg) scale(.5)}
.cw-open .cw-fab .cw-hs{opacity:0;transform:rotate(90deg) scale(.5)}
.cw-open .cw-fab .cw-x{opacity:1;transform:none}

/* AI চ্যাট শিট */
.cw-sheet{position:fixed;left:0;right:0;bottom:0;height:min(82dvh,640px);background:#f8fafc;border-radius:26px 26px 0 0;box-shadow:0 -12px 40px rgba(15,23,42,.25);z-index:1300;display:flex;flex-direction:column;transform:translateY(105%);transition:transform .32s cubic-bezier(.3,1,.4,1);max-width:560px;margin:0 auto}
.cw-sheet.on{transform:none}
.cw-shade{position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:1290;opacity:0;pointer-events:none;transition:opacity .25s}
.cw-shade.on{opacity:1;pointer-events:auto}
.cw-head{display:flex;align-items:center;gap:12px;padding:16px 18px;background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;border-radius:26px 26px 0 0}
.cw-head .cw-ic{background:rgba(255,255,255,.2);width:40px;height:40px}
.cw-head b{display:block;font-size:17px;line-height:1.1}.cw-head small{opacity:.85;font-size:12px}
.cw-close{margin-left:auto;background:rgba(255,255,255,.2);border:0;color:#fff;width:34px;height:34px;border-radius:50%;font-size:16px;cursor:pointer}
.cw-msgs{flex:1;overflow-y:auto;padding:16px 14px;display:flex;flex-direction:column;gap:10px;-webkit-overflow-scrolling:touch}
.cw-m{max-width:84%;padding:10px 14px;border-radius:18px;font-size:15px;line-height:1.5;word-wrap:break-word;overflow-wrap:anywhere;animation:cwIn .25s both}
.cw-m.bot{background:#fff;color:#1e293b;border:1px solid #e2e8f0;border-bottom-left-radius:6px;align-self:flex-start}
.cw-m.me{background:linear-gradient(135deg,#6366f1,#4f46e5);color:#fff;border-bottom-right-radius:6px;align-self:flex-end}
.cw-m.err{background:#fef2f2;color:#b91c1c;border:1px solid #fecaca}
.cw-dots span{display:inline-block;width:7px;height:7px;margin:0 2px;border-radius:50%;background:#94a3b8;animation:cwDot 1s infinite}
.cw-dots span:nth-child(2){animation-delay:.15s}.cw-dots span:nth-child(3){animation-delay:.3s}
.cw-form{display:flex;gap:10px;padding:12px 14px calc(12px + env(safe-area-inset-bottom,0px));background:#fff;border-top:1px solid #e2e8f0}
.cw-form input{flex:1;min-width:0;border:1.5px solid #e2e8f0;background:#f8fafc;border-radius:24px;padding:11px 16px;font-size:16px;outline:none;font-family:inherit}
.cw-form input:focus{border-color:#6366f1;background:#fff}
.cw-form button{width:46px;height:46px;border-radius:50%;border:0;background:linear-gradient(135deg,#6366f1,#4f46e5);color:#fff;font-size:18px;cursor:pointer;flex:none}
.cw-form button:disabled{opacity:.5}
@keyframes cwIn{from{opacity:0;transform:translateY(8px)}}
@keyframes cwDot{0%,80%,100%{transform:translateY(0);opacity:.5}40%{transform:translateY(-5px);opacity:1}}
@media (prefers-reduced-motion:reduce){.cw-item,.cw-sheet,.cw-m{transition:none;animation:none}}
</style>

<div class="cw-root" id="cwRoot">
    <div class="cw-back" id="cwBack"></div>
    <div class="cw-list" id="cwList" style="--n:<?= count($__links) + ($__ai ? 1 : 0) ?>">
        <?php $i = 0; foreach ($__links as $l):
            $t = $__types[$l['type']] ?? $__types['custom']; ?>
            <a class="cw-item" style="--i:<?= $i++ ?>;--c:<?= $__h($t[2]) ?>" href="<?= $__h($l['url']) ?>" target="_blank" rel="noopener noreferrer" data-cw-link>
                <span><?= $__h($l['title']) ?></span>
                <span class="cw-ic"><i class="bi <?= $__h($t[1]) ?>"></i></span>
            </a>
        <?php endforeach; ?>
        <?php if ($__ai): ?>
            <button type="button" class="cw-item cw-ai" style="--i:<?= $i++ ?>" id="cwAiBtn">
                <span>AI Help</span>
                <span class="cw-ic"><i class="bi bi-stars"></i></span>
            </button>
        <?php endif; ?>
    </div>
    <button type="button" class="cw-fab" id="cwFab" aria-label="Contact" aria-expanded="false">
        <i class="bi bi-headset cw-hs"></i><i class="bi bi-x-lg cw-x"></i>
    </button>
</div>

<?php if ($__ai): ?>
<div class="cw-shade" id="cwShade"></div>
<div class="cw-sheet" id="cwSheet" role="dialog" aria-label="AI Help" aria-hidden="true">
    <div class="cw-head">
        <span class="cw-ic"><i class="bi bi-stars"></i></span>
        <div><b>AI Help</b><small>অ্যাপ সম্পর্কে জানুন ও সাহায্য নিন</small></div>
        <button type="button" class="cw-close" id="cwClose" aria-label="Close"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="cw-msgs" id="cwMsgs"></div>
    <form class="cw-form" id="cwForm" autocomplete="off">
        <input type="text" id="cwInput" maxlength="600" placeholder="আপনার প্রশ্ন লিখুন..." enterkeyhint="send">
        <button type="submit" id="cwSend" aria-label="Send"><i class="bi bi-send-fill"></i></button>
    </form>
</div>
<?php endif; ?>

<script>
(function () {
    var root = document.getElementById('cwRoot'), fab = document.getElementById('cwFab');
    function setOpen(v) { root.classList.toggle('cw-open', v); fab.setAttribute('aria-expanded', v ? 'true' : 'false'); }
    fab.addEventListener('click', function () { setOpen(!root.classList.contains('cw-open')); });
    document.getElementById('cwBack').addEventListener('click', function () { setOpen(false); });

    // Telegram Mini App-এর ভেতরে লিংক ঠিকভাবে খোলা
    var tg = window.Telegram && window.Telegram.WebApp;
    document.querySelectorAll('[data-cw-link]').forEach(function (a) {
        a.addEventListener('click', function (e) {
            var url = a.getAttribute('href');
            setOpen(false);
            if (/^(tel:|mailto:)/i.test(url)) return;          // ফোন/ইমেইল ব্রাউজারই সামলাবে
            if (tg && tg.openTelegramLink && /^https:\/\/(t|telegram)\.me\//i.test(url)) { e.preventDefault(); tg.openTelegramLink(url); }
            else if (tg && tg.openLink) { e.preventDefault(); tg.openLink(url); }
        });
    });

<?php if ($__ai): ?>
    // ---------- AI চ্যাট ----------
    var sheet = document.getElementById('cwSheet'), shade = document.getElementById('cwShade'),
        box = document.getElementById('cwMsgs'), form = document.getElementById('cwForm'),
        input = document.getElementById('cwInput'), send = document.getElementById('cwSend'),
        history = [], busy = false, started = false;
    var WELCOME = <?= json_encode($__welcome, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;

    function fmt(t) {   // নিরাপদ ফরম্যাট: আগে escape, তারপর **bold** ও নতুন লাইন
        var s = t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        return s.replace(/\*\*(.+?)\*\*/g, '<b>$1</b>').replace(/\n/g, '<br>');
    }
    function add(text, cls, raw) {
        var d = document.createElement('div');
        d.className = 'cw-m ' + cls;
        if (raw) d.innerHTML = text; else d.innerHTML = fmt(text);
        box.appendChild(d); box.scrollTop = box.scrollHeight; return d;
    }
    function openChat() {
        setOpen(false);
        sheet.classList.add('on'); shade.classList.add('on'); sheet.setAttribute('aria-hidden', 'false');
        if (!started) { started = true; add(WELCOME, 'bot'); }
        setTimeout(function () { input.focus(); }, 350);
    }
    function closeChat() { sheet.classList.remove('on'); shade.classList.remove('on'); sheet.setAttribute('aria-hidden', 'true'); input.blur(); }
    document.getElementById('cwAiBtn').addEventListener('click', openChat);
    document.getElementById('cwClose').addEventListener('click', closeChat);
    shade.addEventListener('click', closeChat);

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var text = input.value.trim();
        if (!text || busy) return;
        input.value = ''; busy = true; send.disabled = true;
        add(text, 'me'); history.push({ role: 'user', content: text });
        var wait = add('<span class="cw-dots"><span></span><span></span><span></span></span>', 'bot', true);

        var ctl = window.AbortController ? new AbortController() : null;
        var tmo = setTimeout(function () { if (ctl) ctl.abort(); }, 50000);
        var FALL = 'bhaiya ektu pore sms den, net ektu prb korche amr ekhne';
        fetch('ai_chat.php', {
            method: 'POST', credentials: 'same-origin', signal: ctl ? ctl.signal : undefined,
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'msg=' + encodeURIComponent(text)
        }).then(function (r) { return r.json().catch(function () { return { ok: true, reply: FALL }; }); })
          .then(function (j) {
            wait.remove();
            if (j && j.ok) { add(j.reply, 'bot'); history.push({ role: 'assistant', content: j.reply }); }
            else { history.pop(); add((j && j.error) || FALL, 'bot err'); }
        }).catch(function () {
            wait.remove(); history.pop(); add(FALL, 'bot');
        }).then(function () { clearTimeout(tmo); busy = false; send.disabled = false; input.focus(); });
    });
<?php endif; ?>
})();
</script>
