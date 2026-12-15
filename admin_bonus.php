<?php
// bonus.php - Manage Bonuses & Redeem Codes
require __DIR__ . '/admin_boot.php';
require __DIR__ . '/config.php';

if (!isset($is_installed) || !$is_installed) {
    header("Location: admin_install.php");
    exit;
}

if (!isset($_SESSION['admin_logged_in'])) {
    header("Location: admin_index.php");
    exit;
}

$message = "";

// Auto create milestones table if not exists
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS milestones (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255),
        type VARCHAR(50),
        requirement DECIMAL(10,2),
        reward DECIMAL(10,2),
        status TINYINT(1) DEFAULT 1
    )");
} catch (Exception $e) {}

// Add Redeem Code
if (isset($_POST['add_code'])) {
    $code = strtoupper($_POST['code']);
    $reward = $_POST['reward'];
    $max_uses = $_POST['max_uses'];
    
    $stmt = $pdo->prepare("INSERT INTO redeem_codes (code, reward, max_uses) VALUES (?, ?, ?)");
    if ($stmt->execute([$code, $reward, $max_uses])) {
        $message = "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> Redeem Code Created Successfully!</div>";
    }
}

// Add Milestone
if (isset($_POST['add_milestone'])) {
    $title = $_POST['title'];
    $type = $_POST['type'];
    $requirement = $_POST['requirement'];
    $reward = $_POST['reward'];
    
    $stmt = $pdo->prepare("INSERT INTO milestones (title, type, requirement, reward) VALUES (?, ?, ?, ?)");
    if ($stmt->execute([$title, $type, $requirement, $reward])) {
        $message = "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> Milestone Bonus Added Successfully!</div>";
    }
}

// Delete Handlers
if (isset($_GET['del_code'])) {
    $pdo->prepare("DELETE FROM redeem_codes WHERE id = ?")->execute([$_GET['del_code']]);
    header("Location: admin_bonus.php");
    exit;
}
if (isset($_GET['del_mile'])) {
    $pdo->prepare("DELETE FROM milestones WHERE id = ?")->execute([$_GET['del_mile']]);
    header("Location: admin_bonus.php");
    exit;
}

$codes = $pdo->query("SELECT * FROM redeem_codes ORDER BY id DESC")->fetchAll();
$milestones = $pdo->query("SELECT * FROM milestones ORDER BY id DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Bonuses</title>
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
        .custom-alert { border-radius: 16px; font-size: 14px; font-weight: 500; border: none; padding: 14px 18px; }
        
        .form-control { border-radius: 12px; padding: 12px 16px; border: 1.5px solid #e2e8f0; background: #f8fafc; font-size: 14px;}
        .form-control:focus { border-color: #6366f1; background: #fff; box-shadow: none;}
        .form-select { border-radius: 12px; padding: 12px 16px; border: 1.5px solid #e2e8f0; background: #f8fafc; font-size: 14px;}
        .form-select:focus { border-color: #6366f1; box-shadow: none;}
        
        .btn-warning-custom { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: white; border: none; border-radius: 12px; padding: 12px; font-weight: 600; transition: transform 0.2s;}
        .btn-warning-custom:active { transform: scale(0.95); }
        .btn-success-custom { background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white; border: none; border-radius: 12px; padding: 12px; font-weight: 600; transition: transform 0.2s;}
        .btn-success-custom:active { transform: scale(0.95); }
        .btn-danger-custom { background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); color: white; border: none; border-radius: 10px; padding: 6px 14px; font-weight: 600; font-size: 13px; transition: transform 0.2s;}
        .btn-danger-custom:active { transform: scale(0.95); }

        /* Badges */
        .badge-type { background: rgba(99, 102, 241, 0.1); color: #6366f1; padding: 4px 12px; border-radius: 8px; font-weight: 600; font-size: 11px;}
        .badge-used { background: rgba(16, 185, 129, 0.1); color: #10b981; padding: 4px 12px; border-radius: 8px; font-weight: 600; font-size: 11px;}

        /* Table */
        .table-hover tbody tr:hover { background-color: #f8fafc; }
        .table-dark { background-color: #0f172a; color: #fff; border-radius: 12px; }
        .table-dark th { font-weight: 600; font-size: 13px; text-transform: uppercase; letter-spacing: 0.5px; border: none;}
        .table td { vertical-align: middle; }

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
    <h3 class="fw-bold mb-4 text-dark"><i class="bi bi-gift-fill text-primary me-2"></i> Manage Bonuses & Rewards</h3>
    <?= $message ?>

    <div class="row">
        <!-- Redeem Codes -->
        <div class="col-xl-6 mb-4">
            <div class="custom-card border-top border-4 border-warning">
                <h5 class="fw-bold mb-3"><i class="bi bi-ticket-perforated-fill text-warning me-2"></i> Create Redeem Code</h5>
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Code (e.g. FREEGIFT10)</label>
                        <input type="text" name="code" class="form-control" placeholder="Enter unique code" required>
                        <small class="text-muted d-block mt-1" style="font-size:12px;">কোডটি অবশ্যই ইউনিক এবং বড় হাতের অক্ষরে হবে</small>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label text-muted small fw-bold">Reward (BDT)</label>
                            <input type="number" step="0.0001" name="reward" class="form-control" placeholder="100" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label text-muted small fw-bold">Max Uses</label>
                            <input type="number" name="max_uses" class="form-control" placeholder="50" required>
                            <small class="text-muted d-block mt-1" style="font-size:12px;">কতজন ইউজার এই কোড ব্যবহার করতে পারবে</small>
                        </div>
                    </div>
                    <button type="submit" name="add_code" class="btn-warning-custom w-100 fw-bold"><i class="bi bi-plus-circle-fill me-1"></i> Generate Code</button>
                </form>

                <h6 class="mt-4 fw-bold text-dark"><i class="bi bi-list-ul me-2 text-warning"></i> Active Codes</h6>
                <div class="table-responsive">
                    <table class="table table-hover align-middle border mt-2">
                        <thead class="table-dark">
                            <tr>
                                <th class="rounded-start">Code</th>
                                <th>Reward</th>
                                <th>Usage</th>
                                <th class="rounded-end text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($codes as $c): ?>
                            <tr>
                                <td><code class="fw-bold bg-light px-2 py-1 rounded"><?= htmlspecialchars($c['code']) ?></code></td>
                                <td class="text-success fw-bold">৳ <?= number_format($c['reward'], 2) ?></td>
                                <td>
                                    <span class="badge-used"><?= $c['used'] ?> / <?= $c['max_uses'] ?></span>
                                </td>
                                <td class="text-center">
                                    <a href="?del_code=<?= $c['id'] ?>" class="btn-danger-custom" onclick="return confirm('Delete this code?')">
                                        <i class="bi bi-trash"></i>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if(empty($codes)): ?>
                                <tr><td colspan="4" class="text-center text-muted py-3">No redeem codes created yet.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Milestone Bonuses -->
        <div class="col-xl-6 mb-4">
            <div class="custom-card border-top border-4 border-success">
                <h5 class="fw-bold mb-3"><i class="bi bi-trophy-fill text-success me-2"></i> Create Milestone Bonus</h5>
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Milestone Title</label>
                        <input type="text" name="title" class="form-control" placeholder="e.g. First Deposit Reward" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Milestone Type</label>
                        <select name="type" class="form-select">
                            <option value="deposit">Total Deposit</option>
                            <option value="spent">Total Spent</option>
                            <option value="refer">Total Referrals</option>
                        </select>
                        <small class="text-muted d-block mt-1" style="font-size:12px;">কোন বিষয়ে মাইলস্টোন সেট করতে চান</small>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label text-muted small fw-bold">Requirement</label>
                            <input type="number" step="0.01" name="requirement" class="form-control" placeholder="1000" required>
                            <small class="text-muted d-block mt-1" style="font-size:12px;">কতটুকু পূরণ করলে বোনাস পাবে</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label text-muted small fw-bold">Reward Bonus (BDT)</label>
                            <input type="number" step="0.0001" name="reward" class="form-control" placeholder="200" required>
                        </div>
                    </div>
                    <button type="submit" name="add_milestone" class="btn-success-custom w-100 fw-bold"><i class="bi bi-plus-circle-fill me-1"></i> Add Milestone</button>
                </form>

                <h6 class="mt-4 fw-bold text-dark"><i class="bi bi-list-ul me-2 text-success"></i> Active Milestones</h6>
                <div class="table-responsive">
                    <table class="table table-hover align-middle border mt-2">
                        <thead class="table-dark">
                            <tr>
                                <th class="rounded-start">Title</th>
                                <th>Type</th>
                                <th>Requirement → Reward</th>
                                <th class="rounded-end text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($milestones as $m): ?>
                            <tr>
                                <td class="fw-bold text-dark" style="font-size:14px;"><?= htmlspecialchars($m['title']) ?></td>
                                <td>
                                    <span class="badge-type">
                                        <?php 
                                            $type_icons = ['deposit' => 'bi-wallet2', 'spent' => 'bi-cash', 'refer' => 'bi-people'];
                                            $type_labels = ['deposit' => 'Deposit', 'spent' => 'Spent', 'refer' => 'Referral'];
                                        ?>
                                        <i class="bi <?= $type_icons[$m['type']] ?? 'bi-trophy' ?> me-1"></i>
                                        <?= $type_labels[$m['type']] ?? ucfirst($m['type']) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="fw-medium"><?= number_format($m['requirement'], 0) ?></span>
                                    <i class="bi bi-arrow-right text-muted mx-1"></i>
                                    <span class="text-success fw-bold">৳ <?= number_format($m['reward'], 2) ?></span>
                                </td>
                                <td class="text-center">
                                    <a href="?del_mile=<?= $m['id'] ?>" class="btn-danger-custom" onclick="return confirm('Delete this milestone?')">
                                        <i class="bi bi-trash"></i>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if(empty($milestones)): ?>
                                <tr><td colspan="4" class="text-center text-muted py-3">No milestones created yet.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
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