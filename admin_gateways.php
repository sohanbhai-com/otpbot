<?php
// gateways.php - Payment Gateways Configuration
require __DIR__ . '/admin_boot.php';
require __DIR__ . '/config.php';
require_once __DIR__ . '/brandpay.php';

if (!isset($is_installed) || !$is_installed) {
    header("Location: admin_install.php");
    exit;
}

if (!isset($_SESSION['admin_logged_in'])) {
    header("Location: admin_index.php");
    exit;
}

$message = "";

// Handle Urontopay Update
if (isset($_POST['update_urontopay'])) {
    $old_c = [];
    $old_row = $pdo->query("SELECT credentials FROM gateways WHERE type = 'auto' AND name = 'Urontopay Auto'")->fetchColumn();
    if ($old_row) $old_c = json_decode($old_row, true) ?: [];
    $client_id = trim($_POST['client_id'] ?? '');
    $secret_key = trim($_POST['secret_key'] ?? '') !== '' ? trim($_POST['secret_key']) : ($old_c['secret_key'] ?? '');
    $brand_key = trim($_POST['brand_key'] ?? '') !== '' ? trim($_POST['brand_key']) : ($old_c['brand_key'] ?? '');
    $min_amount = max(0, (float)($_POST['min_amount'] ?? 0));
    
    $creds = json_encode([
        'base_url' => 'https://pay1.urontopay.com',
        'client_id' => $client_id,
        'secret_key' => $secret_key,
        'brand_key' => $brand_key
    ]);
    
    $exists = $pdo->query("SELECT id FROM gateways WHERE type = 'auto' AND name = 'Urontopay Auto'")->fetchColumn();
    if ($exists) {
        $stmt = $pdo->prepare("UPDATE gateways SET credentials = ?, min_amount = ? WHERE type = 'auto' AND name = 'Urontopay Auto'");
    } else {
        $stmt = $pdo->prepare("INSERT INTO gateways (name, type, credentials, min_amount, max_amount, status) VALUES ('Urontopay Auto', 'auto', ?, ?, 10000.00, 1)");
    }
    if ($stmt->execute([$creds, $min_amount])) {
        $message = "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> Urontopay Gateway Updated Successfully!</div>";
    }
}

// Handle Brand Pay (Gateway Link + Brand Key) Update
$bp_test = null;
if (isset($_POST['update_brandpay']) || isset($_POST['test_brandpay'])) {
    $bp0 = bp_load($pdo);
    $old_c = $bp0['c'];
    $in_key = trim((string)($_POST['brand_key'] ?? ''));
    $url = trim((string)($_POST['gateway_url'] ?? ''));
    if ($url !== '' && !preg_match('#^https?://[^\s<>]+$#i', preg_match('#^https?://#i', $url) ? $url : 'https://' . $url)) {
        $message = "<div class='alert alert-danger custom-alert'>Gateway Link সঠিক নয়। উদাহরণ: https://pay.example.com</div>";
    } else {
        $creds = json_encode([
            'gateway_url'    => $url,
            'brand_key'      => $in_key !== '' ? $in_key : ($old_c['brand_key'] ?? ''),
            'brand_name'     => trim((string)($_POST['brand_name'] ?? '')),
            'trust_redirect' => (($_POST['trust_redirect'] ?? '1') === '0') ? '0' : '1',
        ], JSON_UNESCAPED_UNICODE);
        $min_amount = max(0, (float)($_POST['min_amount'] ?? 0));
        if ($bp0['row']) {
            $pdo->prepare("UPDATE gateways SET credentials = ?, min_amount = ? WHERE id = ?")->execute([$creds, $min_amount, (int)$bp0['row']['id']]);
        } else {
            $pdo->prepare("INSERT INTO gateways (name, type, credentials, min_amount, max_amount, status) VALUES (?, 'auto', ?, ?, 100000.00, 1)")->execute([BP_NAME, $creds, $min_amount]);
        }
        if (isset($_POST['test_brandpay'])) {
            $bp_test = bp_diagnose($pdo);
        } else {
            $message = "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> Brand Pay সেভ হয়েছে।</div>";
        }
    }
}

// Handle Add Manual Gateway
if (isset($_POST['add_manual'])) {
    $name = $_POST['name'];
    $min_amount = $_POST['min_amount'];
    $max_amount = $_POST['max_amount'];
    $instructions = $_POST['instructions'];
    
    $creds = json_encode(['instructions' => $instructions]);
    
    $stmt = $pdo->prepare("INSERT INTO gateways (name, type, credentials, min_amount, max_amount, status) VALUES (?, 'manual', ?, ?, ?, 1)");
    if ($stmt->execute([$name, $creds, $min_amount, $max_amount])) {
        $message = "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> Manual Gateway Added Successfully!</div>";
    }
}

// Handle Delete Manual Gateway
if (isset($_GET['delete_id'])) {
    $pdo->prepare("DELETE FROM gateways WHERE id = ? AND type = 'manual'")->execute([$_GET['delete_id']]);
    header("Location: admin_gateways.php");
    exit;
}

// Toggle Status
if (isset($_GET['toggle_id'])) {
    $id = $_GET['toggle_id'];
    $status = $_GET['status'] == 1 ? 0 : 1;
    $pdo->prepare("UPDATE gateways SET status = ? WHERE id = ?")->execute([$status, $id]);
    header("Location: admin_gateways.php");
    exit;
}

// Fetch Brand Pay
$bpl = bp_load($pdo);
$brandpay = $bpl['row'] ?: ['id' => 0, 'status' => 0, 'min_amount' => '10.00'];
$bp_c = $bpl['c'];

// Fetch Urontopay
$stmt = $pdo->query("SELECT * FROM gateways WHERE type = 'auto' AND name = 'Urontopay Auto'");
$urontopay = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$urontopay) $urontopay = ['id' => 0, 'status' => 0, 'min_amount' => '10.00', 'credentials' => '{}'];
$u_creds = json_decode($urontopay['credentials'], true);

// Fetch Manual Gateways
$manual_gateways = $pdo->query("SELECT * FROM gateways WHERE type = 'manual' ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Gateways</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        body { background: #f1f5f9; font-family: 'Poppins', sans-serif; color: #1e293b; overflow-x: hidden;}
        
        /* Sidebar */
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

        /* Cards */
        .custom-card { background: #fff; border-radius: 24px; padding: 25px; box-shadow: 0 10px 30px -10px rgba(0,0,0,0.05); border: none; margin-bottom: 25px;}
        .form-control { border-radius: 12px; padding: 12px 16px; border: 1.5px solid #e2e8f0; background: #f8fafc; font-size: 14px;}
        .form-control:focus { border-color: #6366f1; background: #fff; box-shadow: none;}
        .form-select { border-radius: 12px; padding: 12px 16px; border: 1.5px solid #e2e8f0; background: #f8fafc; font-size: 14px;}
        .form-select:focus { border-color: #6366f1; box-shadow: none;}
        
        .btn-success-custom { background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white; border: none; border-radius: 12px; padding: 12px; font-weight: 600; transition: transform 0.2s;}
        .btn-success-custom:active { transform: scale(0.95); }
        .btn-primary-custom { background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%); color: white; border: none; border-radius: 12px; padding: 12px; font-weight: 600; transition: transform 0.2s;}
        .btn-primary-custom:active { transform: scale(0.95); }
        .btn-danger-custom { background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); color: white; border: none; border-radius: 12px; padding: 8px 16px; font-weight: 600; transition: transform 0.2s;}
        .btn-danger-custom:active { transform: scale(0.95); }
        
        .custom-alert { border-radius: 16px; font-size: 14px; font-weight: 500; border: none; }

        /* Badges */
        .badge-active { background: rgba(16, 185, 129, 0.1); color: #10b981; padding: 6px 12px; border-radius: 8px; font-weight: 600; font-size: 13px;}
        .badge-inactive { background: rgba(239, 68, 68, 0.1); color: #ef4444; padding: 6px 12px; border-radius: 8px; font-weight: 600; font-size: 13px;}
        .badge-auto { background: rgba(99, 102, 241, 0.1); color: #6366f1; padding: 4px 12px; border-radius: 8px; font-weight: 600; font-size: 11px;}
        .badge-manual { background: rgba(251, 146, 60, 0.1); color: #f97316; padding: 4px 12px; border-radius: 8px; font-weight: 600; font-size: 11px;}

        /* Table */
        .table-hover tbody tr:hover { background-color: #f8fafc; }
        .table-dark { background-color: #0f172a; color: #fff; border-radius: 12px; }
        .table-dark th { font-weight: 600; font-size: 13px; text-transform: uppercase; letter-spacing: 0.5px; border: none;}

        /* Responsive */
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
</head>
<body>

<?php require __DIR__ . '/admin_nav.php'; ?>

<!-- Main Content -->
<div class="main-content">
    <h3 class="fw-bold mb-4 text-dark"><i class="bi bi-credit-card-fill text-primary me-2"></i> Payment Gateways</h3>
    <?= $message ?>

    <div class="row">
        <!-- Urontopay Auto Setup -->
        <div class="col-xl-6 mb-4">
            <div class="custom-card border-top border-4 border-success">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold m-0"><i class="bi bi-robot text-success me-2"></i> Urontopay (Auto)</h5>
                    <div>
                        <span class="badge-auto me-2">AUTO</span>
                        <a href="?toggle_id=<?= $urontopay['id'] ?>&status=<?= $urontopay['status'] ?>" class="text-decoration-none">
                            <?php if($urontopay['status'] == 1): ?>
                                <span class="badge-active"><i class="bi bi-check-circle-fill me-1"></i> Active</span>
                            <?php else: ?>
                                <span class="badge-inactive"><i class="bi bi-x-circle-fill me-1"></i> Disabled</span>
                            <?php endif; ?>
                        </a>
                    </div>
                </div>
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Client ID</label>
                        <input type="text" name="client_id" class="form-control" value="<?= htmlspecialchars($u_creds['client_id'] ?? '') ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Secret Key</label>
                        <input type="password" name="secret_key" class="form-control" value="" autocomplete="new-password" placeholder="<?= !empty($u_creds['secret_key']) ? htmlspecialchars('সেভ করা আছে: ' . mask_secret($u_creds['secret_key'])) : '' ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Brand Key</label>
                        <input type="password" name="brand_key" class="form-control" value="" autocomplete="new-password" placeholder="<?= !empty($u_creds['brand_key']) ? htmlspecialchars('সেভ করা আছে: ' . mask_secret($u_creds['brand_key'])) : '' ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Minimum Deposit (BDT)</label>
                        <input type="text" name="min_amount" class="form-control" value="<?= $urontopay['min_amount'] ?>">
                    </div>
                    <button type="submit" name="update_urontopay" class="btn-success-custom w-100 fw-bold"><i class="bi bi-save2-fill me-1"></i> Update Urontopay</button>
                </form>
            </div>
        </div>

        <!-- Brand Pay Auto Setup (বটের মতো) -->
        <div class="col-xl-6 mb-4">
            <div class="custom-card border-top border-4 border-primary">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold m-0"><i class="bi bi-lightning-charge-fill text-primary me-2"></i> Brand Pay (Auto)</h5>
                    <div>
                        <span class="badge-auto me-2">AUTO</span>
                        <?php if ($brandpay['id']): ?>
                        <a href="?toggle_id=<?= (int)$brandpay['id'] ?>&status=<?= (int)$brandpay['status'] ?>" class="text-decoration-none">
                            <?php if ($brandpay['status'] == 1): ?><span class="badge-active"><i class="bi bi-check-circle-fill me-1"></i> Active</span>
                            <?php else: ?><span class="badge-inactive"><i class="bi bi-x-circle-fill me-1"></i> Disabled</span><?php endif; ?>
                        </a>
                        <?php else: ?><span class="badge-inactive">Not set</span><?php endif; ?>
                    </div>
                </div>
                <p class="text-muted small">আপনার বটের মতোই: টপআপ সাইটের <b>Gateway Link</b> ও <b>Brand Key</b> দিন। ইউজার Add Money-তে পেমেন্ট করলে অটো ব্যালেন্স যোগ হবে।</p>
                <?php if ($bp_test): ?>
                    <div class="mb-3 p-3 rounded-3" style="background:#f8fafc;border:1px solid #e2e8f0;font-size:13px;">
                        <?php foreach ($bp_test as [$lbl, $val, $good]): ?>
                            <div class="mb-1"><?= $good ? '✅' : '❌' ?> <b><?= htmlspecialchars($lbl) ?>:</b> <span style="word-break:break-all"><?= htmlspecialchars($val) ?></span></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Gateway Link <span class="fw-normal">(ফাঁকা রাখলে <?= htmlspecialchars(BP_DEFAULT_URL) ?>)</span></label>
                        <input type="text" name="gateway_url" class="form-control" value="<?= htmlspecialchars($bp_c['gateway_url'] ?? '') ?>" placeholder="https://pay.example.com">
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Brand Key (API Key)</label>
                        <input type="password" name="brand_key" class="form-control" autocomplete="new-password" placeholder="<?= !empty($bp_c['brand_key']) ? htmlspecialchars('সেভ করা আছে: ' . mask_secret($bp_c['brand_key'])) : 'টপআপ সাইটের API Key' ?>">
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label class="form-label text-muted small fw-bold">Brand Name</label>
                            <input type="text" name="brand_name" class="form-control" value="<?= htmlspecialchars($bp_c['brand_name'] ?? '') ?>" placeholder="Team Sohan">
                        </div>
                        <div class="col-6">
                            <label class="form-label text-muted small fw-bold">Minimum Deposit (BDT)</label>
                            <input type="text" name="min_amount" class="form-control" value="<?= htmlspecialchars((string)$brandpay['min_amount']) ?>">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">গেটওয়ে verify উত্তর না দিলে রিডাইরেক্টকে পেমেন্ট ধরবে? <span class="fw-normal">(বটের মতো)</span></label>
                        <select name="trust_redirect" class="form-select" style="border-radius:12px;padding:12px;">
                            <option value="1" <?= ($bp_c['trust_redirect'] ?? '1') !== '0' ? 'selected' : '' ?>>হ্যাঁ (টপআপের মতো)</option>
                            <option value="0" <?= ($bp_c['trust_redirect'] ?? '1') === '0' ? 'selected' : '' ?>>না (শুধু verify হলেই)</option>
                        </select>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" name="update_brandpay" class="btn-success-custom flex-fill fw-bold"><i class="bi bi-save2-fill me-1"></i> Save Brand Pay</button>
                        <button type="submit" name="test_brandpay" class="btn btn-outline-primary fw-bold" style="border-radius:12px"><i class="bi bi-activity me-1"></i> Save & Test</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Manual Payment Add -->
        <div class="col-xl-6 mb-4">
            <div class="custom-card border-top border-4 border-warning">
                <h5 class="fw-bold mb-3"><i class="bi bi-wallet2 text-warning me-2"></i> Add Manual Method</h5>
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Method Name</label>
                        <input type="text" name="name" class="form-control" placeholder="e.g. bKash / Nagad / Rocket" required>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label text-muted small fw-bold">Min Amount (BDT)</label>
                            <input type="number" step="0.01" name="min_amount" class="form-control" placeholder="100" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label text-muted small fw-bold">Max Amount (BDT)</label>
                            <input type="number" step="0.01" name="max_amount" class="form-control" placeholder="50000" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Payment Instructions</label>
                        <textarea name="instructions" class="form-control" rows="3" placeholder="Send money to 01xxxxxxxxx. Enter TrxID below." required></textarea>
                        <small class="text-muted d-block mt-1" style="font-size:12px;">এখানে নাম্বার ও পেমেন্ট নির্দেশনা দিন</small>
                    </div>
                    <button type="submit" name="add_manual" class="btn-primary-custom w-100 fw-bold"><i class="bi bi-plus-circle-fill me-1"></i> Add Manual Gateway</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Manual Gateways List -->
    <div class="custom-card">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold m-0"><i class="bi bi-list-ul text-primary me-2"></i> Manual Gateways</h5>
            <span class="badge bg-light text-dark border">Total: <?= count($manual_gateways) ?></span>
        </div>
        
        <div class="table-responsive">
            <table class="table table-hover align-middle border">
                <thead class="table-dark">
                    <tr>
                        <th class="rounded-start">Method</th>
                        <th>Amount Range</th>
                        <th>Instructions</th>
                        <th>Status</th>
                        <th class="rounded-end text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($manual_gateways as $mg): 
                        $info = json_decode($mg['credentials'], true);
                    ?>
                    <tr>
                        <td>
                            <span class="fw-bold text-dark"><?= htmlspecialchars($mg['name']) ?></span>
                            <div><span class="badge-manual"><i class="bi bi-hand-index-thumb"></i> Manual</span></div>
                        </td>
                        <td>
                            <span class="fw-medium">৳ <?= number_format($mg['min_amount'], 2) ?></span>
                            <i class="bi bi-arrow-right text-muted mx-1"></i>
                            <span class="fw-medium">৳ <?= number_format($mg['max_amount'], 2) ?></span>
                        </td>
                        <td style="max-width:200px;">
                            <div class="text-muted small" style="word-wrap: break-word;">
                                <?= nl2br(htmlspecialchars(substr($info['instructions'], 0, 60))) ?>
                                <?= strlen($info['instructions']) > 60 ? '...' : '' ?>
                            </div>
                        </td>
                        <td>
                            <a href="?toggle_id=<?= $mg['id'] ?>&status=<?= $mg['status'] ?>" class="text-decoration-none">
                                <?php if($mg['status'] == 1): ?>
                                    <span class="badge-active"><i class="bi bi-check-circle-fill me-1"></i> Active</span>
                                <?php else: ?>
                                    <span class="badge-inactive"><i class="bi bi-x-circle-fill me-1"></i> Disabled</span>
                                <?php endif; ?>
                            </a>
                        </td>
                        <td class="text-center">
                            <a href="?delete_id=<?= $mg['id'] ?>" class="btn btn-danger-custom" onclick="return confirm('Delete this gateway method?')">
                                <i class="bi bi-trash"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if(count($manual_gateways) == 0): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">No manual gateways added yet. Add your first one!</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Developer Credit Footer -->
    <div class="text-center py-4 mt-3 border-top">
        <a href="https://t.me/8801613535039" target="_blank" rel="noopener noreferrer" style="text-decoration:none; color:#64748b; font-size:12px; font-weight:600;">
            <i class="bi bi-telegram text-primary me-1"></i> Developer by Team Sohan
        </a>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="admin_panel.js"></script>
</body>
</html>