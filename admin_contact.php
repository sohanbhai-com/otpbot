<?php
// contact.php - Floating Contact Button + AI Chat settings
require __DIR__ . '/admin_boot.php';
require __DIR__ . '/config.php';
require_once __DIR__ . '/contact_lib.php';

if (!isset($is_installed) || !$is_installed) {
    header("Location: admin_install.php");
    exit;
}
if (!isset($_SESSION['admin_logged_in'])) {
    header("Location: admin_index.php");
    exit;
}

$message = "";
$types = contact_types();
$ok  = function ($t) { return "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> " . htmlspecialchars($t) . "</div>"; };
$bad = function ($t) { return "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> " . htmlspecialchars($t) . "</div>"; };

$settings = $pdo->query("SELECT * FROM settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);

/* ---------- ফ্লোটিং বাটন অন/অফ ---------- */
if (isset($_POST['save_fab'])) {
    $v = isset($_POST['fab_enabled']) ? 1 : 0;
    $pdo->prepare("UPDATE settings SET fab_enabled = ? WHERE id = 1")->execute([$v]);
    $settings['fab_enabled'] = $v;
    $message = $ok($v ? 'কন্টাক্ট বাটন চালু হয়েছে।' : 'কন্টাক্ট বাটন বন্ধ করা হয়েছে।');
}

/* ---------- লিংক যোগ / এডিট ---------- */
if (isset($_POST['add_link']) || isset($_POST['edit_link'])) {
    $type = (string)($_POST['type'] ?? 'custom');
    if (!isset($types[$type])) $type = 'custom';
    $title = trim((string)($_POST['title'] ?? ''));
    if ($title === '') $title = $types[$type][0];
    $title = cw_cut($title, 40);
    $url = contact_normalize_url($type, $_POST['url'] ?? '');
    $sort = max(0, min(9999, (int)($_POST['sort_order'] ?? 0)));

    if ($url === '') {
        $message = $bad("লিংক/নম্বর সঠিক নয়। উদাহরণ: " . $types[$type][3]);
    } elseif (isset($_POST['add_link'])) {
        $pdo->prepare("INSERT INTO contact_links (type, title, url, sort_order, status) VALUES (?, ?, ?, ?, 1)")
            ->execute([$type, $title, $url, $sort]);
        $message = $ok('নতুন কন্টাক্ট অপশন যোগ হয়েছে।');
    } else {
        $pdo->prepare("UPDATE contact_links SET type = ?, title = ?, url = ?, sort_order = ? WHERE id = ?")
            ->execute([$type, $title, $url, $sort, (int)($_POST['link_id'] ?? 0)]);
        $message = $ok('আপডেট হয়েছে।');
    }
}

/* ---------- অন/অফ ও ডিলিট (CSRF টোকেন _boot.php অটো বসায়) ---------- */
if (isset($_GET['toggle_id'])) {
    $new = ((int)($_GET['status'] ?? 1) === 1) ? 0 : 1;
    $pdo->prepare("UPDATE contact_links SET status = ? WHERE id = ?")->execute([$new, (int)$_GET['toggle_id']]);
    header("Location: admin_contact.php");
    exit;
}
if (isset($_GET['delete_id'])) {
    $pdo->prepare("DELETE FROM contact_links WHERE id = ?")->execute([(int)$_GET['delete_id']]);
    header("Location: admin_contact.php");
    exit;
}

/* ---------- AI সেটিংস ---------- */
if (isset($_POST['save_ai'])) {
    $en = isset($_POST['ai_enabled']) ? 1 : 0;
    $dbg = isset($_POST['ai_debug']) ? 1 : 0;
    $in_key = trim((string)($_POST['ai_api_key'] ?? ''));
    $key = $in_key !== '' ? $in_key : (string)$settings['ai_api_key'];   // ফাঁকা রাখলে আগেরটাই থাকবে
    $welcome = cw_cut(trim((string)($_POST['ai_welcome'] ?? '')), 300);
    $info = cw_cut(trim((string)($_POST['ai_info'] ?? '')), 4000);

    if ($en && $key === '') {
        $message = $bad('AI চালু করতে OpenRouter API Key দিন।');
    } else {
        $pdo->prepare("UPDATE settings SET ai_enabled = ?, ai_api_key = ?, ai_welcome = ?, ai_info = ?, ai_debug = ? WHERE id = 1")
            ->execute([$en, $key, $welcome, $info, $dbg]);
        $settings['ai_debug'] = $dbg;
        $settings['ai_enabled'] = $en; $settings['ai_api_key'] = $key;
        $settings['ai_welcome'] = $welcome; $settings['ai_info'] = $info;
        $message = $ok('AI সেটিংস সেভ হয়েছে।');
    }
}

/* ---------- AI টেস্ট ---------- */
if (isset($_POST['test_ai'])) {
    if ((string)$settings['ai_api_key'] === '') {
        $message = $bad('আগে API Key সেভ করুন।');
    } else {
        $reply = ai_openrouter($settings['ai_api_key'], $settings['ai_model'] ?: 'openai/gpt-4o-mini', [
            ['role' => 'system', 'content' => ai_system_prompt($pdo, $settings)],
            ['role' => 'user', 'content' => 'আসসালামু আলাইকুম, আপনি কীভাবে সাহায্য করতে পারেন?'],
        ], $aerr);
        $message = $reply !== null
            ? "<div class='alert alert-success custom-alert'><b>AI কাজ করছে ✅</b><br>" . nl2br(htmlspecialchars($reply)) . "</div>"
            : $bad('AI টেস্ট ব্যর্থ: ' . $aerr);
    }
}

$links = $pdo->query("SELECT * FROM contact_links ORDER BY sort_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);

function type_options($sel = '')
{
    $h = '';
    foreach (contact_types() as $k => $t) {
        $h .= '<option value="' . $k . '"' . ($k === $sel ? ' selected' : '') . '>' . htmlspecialchars($t[0]) . '</option>';
    }
    return $h;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact & AI Chat</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<style>
        body { background: #f1f5f9; font-family: 'Poppins', sans-serif; color: #1e293b; overflow-x: hidden;}
        
        /* Sidebar Styling */
        .sidebar { height: 100vh; background: #0f172a; padding-top: 20px; position: fixed; width: 260px; z-index: 1040; transition: 0.3s ease; box-shadow: 4px 0 20px rgba(0,0,0,0.05); overflow-y: auto;}
        .sidebar::-webkit-scrollbar { width: 5px; }
        .sidebar::-webkit-scrollbar-thumb { background: #334155; border-radius: 10px; }
        .sidebar-brand { color: #fff; font-weight: 700; font-size: 22px; text-align: center; margin-bottom: 30px; letter-spacing: 1px; display: flex; align-items: center; justify-content: center; gap: 10px;}
        .nav-item { padding: 0 15px; margin-bottom: 5px; }
        .sidebar a { color: #94a3b8; text-decoration: none; padding: 12px 20px; display: flex; align-items: center; font-weight: 500; font-size: 15px; border-radius: 12px; transition: all 0.3s; }
        .sidebar a i { margin-right: 12px; font-size: 18px; }
        .sidebar a:hover, .sidebar a.active { background: rgba(99, 102, 241, 0.1); color: #6366f1; }
        .sidebar a.active { background: #6366f1; color: #fff; box-shadow: 0 4px 15px rgba(99, 102, 241, 0.3); }

        /* Main Content */
        .main-content { margin-left: 260px; padding: 30px; transition: 0.3s ease; }
        .mobile-header { display: none; background: #fff; padding: 15px 20px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); align-items: center; justify-content: space-between; position: sticky; top: 0; z-index: 1030;}
        .menu-toggle { font-size: 24px; color: #0f172a; cursor: pointer; border: none; background: none; padding: 0;}

        /* Cards & Forms */
        .custom-card { background: #fff; border-radius: 24px; padding: 25px; box-shadow: 0 10px 30px -10px rgba(0,0,0,0.05); border: none;}
        .form-control { border-radius: 12px; padding: 12px 16px; border: 1.5px solid #e2e8f0; background: #f8fafc; font-size: 14px;}
        .form-control:focus { border-color: #6366f1; background: #fff; box-shadow: none;}
        .btn-primary { background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%); color: white; border: none; border-radius: 12px; padding: 12px; font-weight: 600; transition: transform 0.2s;}
        .btn-primary:active { transform: scale(0.95); }
        .custom-alert { border-radius: 16px; font-size: 14px; font-weight: 500; border: none; }

        /* Table & Badges */
        .table-hover tbody tr:hover { background-color: #f8fafc; }
        .table-dark { background-color: #0f172a; color: #fff; border-radius: 12px; }
        .table-dark th { font-weight: 600; font-size: 13px; text-transform: uppercase; letter-spacing: 0.5px; border: none;}
        .cat-icon-preview { width: 45px; height: 45px; object-fit: contain; background: #f8fafc; padding: 8px; border-radius: 12px; border: 1px solid #e2e8f0; box-shadow: 0 2px 5px rgba(0,0,0,0.02);}
        
        .badge-active { background: rgba(16, 185, 129, 0.1); color: #10b981; padding: 6px 12px; border-radius: 8px; font-weight: 600;}
        .badge-disabled { background: rgba(239, 68, 68, 0.1); color: #ef4444; padding: 6px 12px; border-radius: 8px; font-weight: 600;}
        
        /* Modals */
        .modal-content { border-radius: 24px; border: none; box-shadow: 0 20px 50px rgba(0,0,0,0.1);}
        .modal-header { border-bottom: 1px solid #f1f5f9; padding: 20px 25px;}

        @media (max-width: 991px) {
            .sidebar { transform: translateX(-100%); }
            .sidebar.show { transform: translateX(0); }
            .main-content { margin-left: 0; padding: 20px; }
            .mobile-header { display: flex; }
            .sidebar-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1035; display: none; }
            .sidebar-overlay.show { display: block; }
        }
    </style>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="admin_panel.css">
    <style>
        .ct-ic { width: 40px; height: 40px; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center; color: #fff; font-size: 19px; }
        .form-select { border-radius: 12px; padding: 12px 16px; border: 1.5px solid #e2e8f0; background-color: #f8fafc; font-size: 14px; }
        textarea.form-control { min-height: 110px; }
    </style>
</head>
<body>

<?php require __DIR__ . '/admin_nav.php'; ?>

<div class="main-content">
    <h3 class="fw-bold mb-4 text-dark"><i class="bi bi-headset text-primary me-2"></i> Contact Button & AI Chat</h3>
    <?= $message ?>

    <div class="row">
        <!-- ===== বাম: লিংক যোগ + মাস্টার সুইচ ===== -->
        <div class="col-xl-4 mb-4">
            <div class="custom-card mb-4">
                <form method="POST" class="d-flex align-items-center justify-content-between">
                    <div>
                        <div class="fw-bold">Floating Contact Button</div>
                        <small class="text-muted">ইউজারের স্ক্রিনের নিচে ডানে দেখা যায়</small>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" name="fab_enabled" style="width:2.6em;height:1.4em" <?= (int)$settings['fab_enabled'] === 1 ? 'checked' : '' ?>>
                        </div>
                        <button type="submit" name="save_fab" class="btn btn-sm btn-primary px-3 py-2">Save</button>
                    </div>
                </form>
            </div>

            <div class="custom-card border-top border-4 border-primary">
                <h5 class="fw-bold mb-3"><i class="bi bi-plus-circle-fill text-primary me-2"></i> New Contact Option</h5>
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Type</label>
                        <select name="type" id="addType" class="form-select"><?= type_options('telegram_channel') ?></select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Button Name <span class="fw-normal">(ফাঁকা রাখলে ডিফল্ট নাম)</span></label>
                        <input type="text" name="title" class="form-control" maxlength="40" placeholder="e.g. Telegram Channel">
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Link / Number</label>
                        <input type="text" name="url" id="addUrl" class="form-control" required placeholder="<?= htmlspecialchars($types['telegram_channel'][3]) ?>">
                    </div>
                    <div class="mb-4">
                        <label class="form-label text-muted small fw-bold">Order <span class="fw-normal">(ছোট সংখ্যা আগে দেখায়)</span></label>
                        <input type="number" name="sort_order" class="form-control" value="<?= count($links) + 1 ?>" min="0" max="9999">
                    </div>
                    <button type="submit" name="add_link" class="btn btn-primary w-100 fw-bold"><i class="bi bi-save2-fill me-1"></i> Add Option</button>
                </form>
            </div>
        </div>

        <!-- ===== ডান: লিস্ট ===== -->
        <div class="col-xl-8 mb-4">
            <div class="custom-card">
                <h5 class="fw-bold mb-3"><i class="bi bi-list-task text-primary me-2"></i> Contact Options</h5>
                <div class="table-responsive">
                    <table class="table table-hover align-middle border mt-2">
                        <thead class="table-dark">
                            <tr><th class="rounded-start">Icon</th><th>Name</th><th>Link</th><th>Status</th><th class="rounded-end text-end pe-3">Actions</th></tr>
                        </thead>
                        <tbody>
                        <?php if ($links): foreach ($links as $l):
                            $t = $types[$l['type']] ?? $types['custom']; ?>
                            <tr>
                                <td><span class="ct-ic" style="background:<?= $t[2] ?>"><i class="bi <?= $t[1] ?>"></i></span></td>
                                <td class="fw-bold text-dark"><?= htmlspecialchars($l['title']) ?><br><small class="text-muted fw-normal">#<?= (int)$l['sort_order'] ?></small></td>
                                <td style="max-width:220px;word-break:break-all;"><small><?= htmlspecialchars($l['url']) ?></small></td>
                                <td><?= (int)$l['status'] === 1 ? '<span class="badge-active">Active</span>' : '<span class="badge-disabled">Hidden</span>' ?></td>
                                <td class="text-end">
                                    <div class="btn-group shadow-sm rounded-3">
                                        <button class="btn btn-light border text-primary" data-bs-toggle="modal" data-bs-target="#edit<?= (int)$l['id'] ?>"><i class="bi bi-pencil-square"></i></button>
                                        <a href="?toggle_id=<?= (int)$l['id'] ?>&status=<?= (int)$l['status'] ?>" class="btn btn-light border text-<?= (int)$l['status'] === 1 ? 'warning' : 'success' ?>"><i class="bi bi-power"></i></a>
                                        <a href="?delete_id=<?= (int)$l['id'] ?>" class="btn btn-light border text-danger" onclick="return confirm('ডিলিট করবেন?');"><i class="bi bi-trash"></i></a>
                                    </div>
                                </td>
                            </tr>

                            <div class="modal fade" id="edit<?= (int)$l['id'] ?>" tabindex="-1">
                              <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
                                <div class="modal-header"><h5 class="modal-title fw-bold">Edit Option</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                                <form method="POST">
                                  <div class="modal-body p-4">
                                    <input type="hidden" name="link_id" value="<?= (int)$l['id'] ?>">
                                    <div class="mb-3"><label class="form-label text-muted small fw-bold">Type</label>
                                        <select name="type" class="form-select"><?= type_options($l['type']) ?></select></div>
                                    <div class="mb-3"><label class="form-label text-muted small fw-bold">Button Name</label>
                                        <input type="text" name="title" class="form-control" maxlength="40" value="<?= htmlspecialchars($l['title']) ?>"></div>
                                    <div class="mb-3"><label class="form-label text-muted small fw-bold">Link / Number</label>
                                        <input type="text" name="url" class="form-control" required value="<?= htmlspecialchars($l['url']) ?>"></div>
                                    <div class="mb-1"><label class="form-label text-muted small fw-bold">Order</label>
                                        <input type="number" name="sort_order" class="form-control" min="0" max="9999" value="<?= (int)$l['sort_order'] ?>"></div>
                                  </div>
                                  <div class="modal-footer border-0 pb-4 pe-4">
                                    <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" name="edit_link" class="btn btn-primary rounded-3 px-4">Save Changes</button>
                                  </div>
                                </form>
                              </div></div>
                            </div>
                        <?php endforeach; else: ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">কোনো অপশন নেই। বাম পাশ থেকে যোগ করুন।</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- ===== AI Chat ===== -->
    <div class="custom-card border-top border-4 border-success mb-4">
        <h5 class="fw-bold mb-1"><i class="bi bi-stars text-success me-2"></i> AI Chat (OpenRouter)</h5>
        <p class="text-muted small mb-4">চালু করলে কন্টাক্ট মেনুর একদম উপরে "AI Help" বাটন আসবে। ইউজার অ্যাপ সম্পর্কে প্রশ্ন করলে AI উত্তর দেবে।
            API Key পেতে <a href="https://openrouter.ai/keys" target="_blank" rel="noopener">openrouter.ai/keys</a>।</p>
        <form method="POST">
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label text-muted small fw-bold">OpenRouter API Key</label>
                    <input type="password" name="ai_api_key" class="form-control" autocomplete="new-password"
                           placeholder="<?= $settings['ai_api_key'] !== '' ? htmlspecialchars(mask_secret($settings['ai_api_key'])) . ' (বদলাতে নতুনটা লিখুন)' : 'sk-or-v1-...' ?>">
                </div>
                <div class="col-12">
                    <label class="form-label text-muted small fw-bold">Welcome Message <span class="fw-normal">(ফাঁকা রাখলে ডিফল্ট)</span></label>
                    <input type="text" name="ai_welcome" class="form-control" maxlength="300" value="<?= htmlspecialchars($settings['ai_welcome']) ?>" placeholder="আসসালামু আলাইকুম! আমি আপনাকে কীভাবে সাহায্য করতে পারি?">
                </div>
                <div class="col-12">
                    <label class="form-label text-muted small fw-bold">অ্যাপ সম্পর্কে তথ্য (AI এটা পড়ে উত্তর দেবে)</label>
                    <textarea name="ai_info" class="form-control" maxlength="4000" placeholder="যেমন: কীভাবে টাকা অ্যাড করবেন (bKash/Nagad নম্বর, নিয়ম), ডেলিভারি কত সময়, রিফান্ড পলিসি, সাপোর্টের সময়, রেফার বোনাস কত ... যত বিস্তারিত দেবেন AI তত ভালো উত্তর দেবে।"><?= htmlspecialchars($settings['ai_info']) ?></textarea>
                </div>
                <div class="col-12 d-flex flex-wrap align-items-center gap-3">
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input" type="checkbox" name="ai_enabled" id="aiEn" style="width:2.6em;height:1.4em" <?= (int)$settings['ai_enabled'] === 1 ? 'checked' : '' ?>>
                        <label class="form-check-label ms-2 fw-bold" for="aiEn">AI Chat চালু</label>
                    </div>
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input" type="checkbox" name="ai_debug" id="aiDbg" style="width:2.6em;height:1.4em" <?= (int)($settings['ai_debug'] ?? 0) === 1 ? 'checked' : '' ?>>
                        <label class="form-check-label ms-2" for="aiDbg">ডিবাগ (চ্যাটে এরর কারণ দেখাও)</label>
                    </div>
                    <button type="submit" name="save_ai" class="btn btn-primary px-4"><i class="bi bi-save2-fill me-1"></i> Save AI Settings</button>
                    <button type="submit" name="test_ai" class="btn btn-outline-success px-4 fw-bold" style="border-radius:12px"><i class="bi bi-play-circle me-1"></i> Test AI</button>
                </div>
            </div>
        </form>
    </div>

    <div class="text-center py-4 mt-3 border-top">
        <a href="https://t.me/8801613535039" target="_blank" rel="noopener noreferrer" style="text-decoration:none; color:#64748b; font-size:12px; font-weight:600;">
            <i class="bi bi-telegram text-primary me-1"></i> Developer by Team Sohan
        </a>
    </div>
</div>

<script>
var HINTS = <?= json_encode(array_map(function ($t) { return $t[3]; }, $types), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
document.getElementById('addType').addEventListener('change', function () {
    document.getElementById('addUrl').placeholder = HINTS[this.value] || '';
});
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="admin_panel.js"></script>
</body>
</html>
