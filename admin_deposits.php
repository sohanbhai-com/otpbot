<?php
// deposits.php - Manage Deposit Requests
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

// Handle Approve Deposit
if (isset($_GET['approve_id'])) {
    $id = $_GET['approve_id'];
    
    $dep = $pdo->prepare("SELECT * FROM deposits WHERE id = ? AND status = 'Pending'");
    $dep->execute([$id]);
    $deposit = $dep->fetch();

    // Pending -> Completed একবারই হয় (দুবার ক্লিক/প্যারালাল রিকোয়েস্টে ডাবল ব্যালেন্স যোগ হবে না)
    $claim = $deposit ? $pdo->prepare("UPDATE deposits SET status = 'Completed' WHERE id = ? AND status = 'Pending'") : null;
    if ($deposit && $claim->execute([$id]) && $claim->rowCount() > 0) {
        $uid = $deposit['user_id'];
        $amount = $deposit['amount'];

        $pdo->prepare("UPDATE users SET balance = balance + ? WHERE id = ?")->execute([$amount, $uid]);

        // Referral Bonus (Percentage মোডে প্রথম ডিপোজিটে, একবারই)
        ref_deposit_bonus($pdo, (int)$id, $uid, $amount);
        
        header("Location: admin_deposits.php?msg=approved");
        exit;
    }
}

// Handle Reject Deposit
if (isset($_GET['reject_id'])) {
    $id = $_GET['reject_id'];
    $pdo->prepare("UPDATE deposits SET status = 'Rejected' WHERE id = ? AND status = 'Pending'")->execute([$id]);
    header("Location: admin_deposits.php?msg=rejected");
    exit;
}

// Handle Delete Deposit Record
if (isset($_GET['delete_id'])) {
    $pdo->prepare("DELETE FROM deposits WHERE id = ?")->execute([$_GET['delete_id']]);
    header("Location: admin_deposits.php?msg=deleted");
    exit;
}

// Display Messages
if (isset($_GET['msg'])) {
    if ($_GET['msg'] == 'approved') $message = "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> Deposit Approved & Balance Added Successfully!</div>";
    if ($_GET['msg'] == 'rejected') $message = "<div class='alert alert-warning custom-alert'><i class='bi bi-x-circle-fill me-2'></i> Deposit Rejected!</div>";
    if ($_GET['msg'] == 'deleted') $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-trash-fill me-2'></i> Record Deleted Permanently!</div>";
}

// Fetch All Deposits
$deposits = $pdo->query("
    SELECT d.*, u.username, u.first_name 
    FROM deposits d 
    LEFT JOIN users u ON d.user_id = u.id 
    ORDER BY FIELD(d.status, 'Pending') DESC, d.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Count Statistics
$pending_count = 0;
$completed_count = 0;
$total_amount = 0;
foreach($deposits as $d) {
    if($d['status'] == 'Pending') $pending_count++;
    if($d['status'] == 'Completed') {
        $completed_count++;
        $total_amount += $d['amount'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Deposits</title>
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
        .custom-alert { border-radius: 16px; font-size: 14px; font-weight: 500; border: none; }

        /* Stat Cards */
        .stat-card { 
            background: #fff; padding: 20px 25px; border-radius: 20px; 
            box-shadow: 0 10px 30px -10px rgba(0,0,0,0.05); 
            border-left: 4px solid #6366f1;
            transition: transform 0.3s;
        }
        .stat-card:hover { transform: translateY(-3px); }
        .stat-card .stat-number { font-size: 28px; font-weight: 700; color: #0f172a; }
        .stat-card .stat-label { font-size: 13px; color: #64748b; font-weight: 500; text-transform: uppercase; letter-spacing: 0.5px; }
        .stat-card .stat-icon { font-size: 32px; opacity: 0.2; position: absolute; right: 20px; top: 50%; transform: translateY(-50%); }

        /* Badges */
        .badge-pending { background: rgba(251, 191, 36, 0.15); color: #d97706; padding: 6px 14px; border-radius: 8px; font-weight: 600; font-size: 13px;}
        .badge-completed { background: rgba(16, 185, 129, 0.15); color: #10b981; padding: 6px 14px; border-radius: 8px; font-weight: 600; font-size: 13px;}
        .badge-rejected { background: rgba(239, 68, 68, 0.15); color: #ef4444; padding: 6px 14px; border-radius: 8px; font-weight: 600; font-size: 13px;}

        /* Buttons */
        .btn-approve { background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white; border: none; border-radius: 10px; padding: 6px 14px; font-weight: 600; font-size: 13px; transition: transform 0.2s;}
        .btn-approve:active { transform: scale(0.95); }
        .btn-reject { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: white; border: none; border-radius: 10px; padding: 6px 14px; font-weight: 600; font-size: 13px; transition: transform 0.2s;}
        .btn-reject:active { transform: scale(0.95); }
        .btn-delete-custom { background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); color: white; border: none; border-radius: 10px; padding: 6px 14px; font-weight: 600; font-size: 13px; transition: transform 0.2s;}
        .btn-delete-custom:active { transform: scale(0.95); }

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
    <h3 class="fw-bold mb-4 text-dark"><i class="bi bi-cash-stack text-success me-2"></i> Manage Deposits</h3>
    
    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card position-relative" style="border-left-color: #6366f1;">
                <div class="stat-icon"><i class="bi bi-files"></i></div>
                <div class="stat-label">Total Deposits</div>
                <div class="stat-number"><?= count($deposits) ?></div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card position-relative" style="border-left-color: #f59e0b;">
                <div class="stat-icon"><i class="bi bi-hourglass-split"></i></div>
                <div class="stat-label">Pending</div>
                <div class="stat-number text-warning"><?= $pending_count ?></div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card position-relative" style="border-left-color: #10b981;">
                <div class="stat-icon"><i class="bi bi-check2-all"></i></div>
                <div class="stat-label">Completed</div>
                <div class="stat-number text-success"><?= $completed_count ?></div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card position-relative" style="border-left-color: #8b5cf6;">
                <div class="stat-icon"><i class="bi bi-coin"></i></div>
                <div class="stat-label">Total Amount</div>
                <div class="stat-number text-primary">৳ <?= number_format($total_amount, 2) ?></div>
            </div>
        </div>
    </div>
    
    <?= $message ?>

    <!-- Deposits Table -->
    <div class="custom-card">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold m-0"><i class="bi bi-list-ul text-primary me-2"></i> Deposit Requests</h5>
            <span class="badge bg-light text-dark border">Total: <?= count($deposits) ?></span>
        </div>
        
        <div class="table-responsive">
            <table class="table table-hover align-middle border">
                <thead class="table-dark">
                    <tr>
                        <th class="rounded-start">#ID</th>
                        <th>User</th>
                        <th>Method</th>
                        <th>Amount</th>
                        <th>Transaction ID</th>
                        <th>Date</th>
                        <th>Status</th>
                        <th class="rounded-end text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($deposits as $dep): ?>
                    <tr>
                        <td class="fw-bold text-muted">#<?= $dep['id'] ?></td>
                        <td>
                            <div class="fw-bold text-dark"><?= htmlspecialchars($dep['first_name']) ?></div>
                            <div class="text-muted small">@<?= htmlspecialchars($dep['username'] ?? 'NoUsername') ?></div>
                        </td>
                        <td>
                            <span class="badge bg-dark px-3 py-2"><?= htmlspecialchars($dep['method']) ?></span>
                        </td>
                        <td class="text-success fw-bold fs-6">৳ <?= number_format($dep['amount'], 2) ?></td>
                        <td>
                            <code class="bg-light px-2 py-1 rounded" style="font-size: 13px;"><?= htmlspecialchars($dep['trx_id']) ?></code>
                        </td>
                        <td style="font-size: 13px; color: #64748b;">
                            <?= date("d M Y, h:i A", strtotime($dep['date'])) ?>
                        </td>
                        <td>
                            <?php if($dep['status'] == 'Pending'): ?>
                                <span class="badge-pending"><i class="bi bi-clock-history me-1"></i> Pending</span>
                            <?php elseif($dep['status'] == 'Completed'): ?>
                                <span class="badge-completed"><i class="bi bi-check-circle-fill me-1"></i> Completed</span>
                            <?php else: ?>
                                <span class="badge-rejected"><i class="bi bi-x-circle-fill me-1"></i> Rejected</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <?php if($dep['status'] == 'Pending'): ?>
                                <div class="d-flex gap-1 justify-content-center flex-wrap">
                                    <a href="?approve_id=<?= $dep['id'] ?>" class="btn-approve" onclick="return confirm('Approve this deposit and add balance to user?')">
                                        <i class="bi bi-check-lg"></i> Approve
                                    </a>
                                    <a href="?reject_id=<?= $dep['id'] ?>" class="btn-reject" onclick="return confirm('Reject this deposit request?')">
                                        <i class="bi bi-x-lg"></i> Reject
                                    </a>
                                </div>
                            <?php else: ?>
                                <a href="?delete_id=<?= $dep['id'] ?>" class="btn-delete-custom" onclick="return confirm('Delete this record permanently?')">
                                    <i class="bi bi-trash"></i> Delete
                                </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if(empty($deposits)): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">No deposit requests found.</td></tr>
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