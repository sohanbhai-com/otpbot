<?php
// users.php - ইউজার লিস্ট, ব্যালেন্স এডিট, ban/unban, ডিলিট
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

// ব্যালেন্স এডিট
if (isset($_POST['edit_balance'])) {
    $user_id = $_POST['user_id'];
    $new_balance = $_POST['new_balance'];
    $action = $_POST['balance_action']; // 'set', 'add', 'subtract'
    
    // Get current balance
    $stmt = $pdo->prepare("SELECT balance FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $current_balance = $stmt->fetchColumn();
    
    if ($action == 'set') {
        $final_balance = $new_balance;
        $action_text = "Set to";
    } elseif ($action == 'add') {
        $final_balance = $current_balance + $new_balance;
        $action_text = "Added";
    } elseif ($action == 'subtract') {
        $final_balance = $current_balance - $new_balance;
        $action_text = "Subtracted";
    }
    
    // Ensure balance doesn't go negative
    if ($final_balance < 0) {
        $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> Balance cannot be negative!</div>";
    } else {
        $update = $pdo->prepare("UPDATE users SET balance = ? WHERE id = ?");
        if ($update->execute([$final_balance, $user_id])) {
            $message = "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> Balance updated successfully! <br> <b>$action_text:</b> ৳ " . number_format($new_balance, 2) . " | <b>New Balance:</b> ৳ " . number_format($final_balance, 2) . "</div>";
        }
    }
}

// ইউজার ও তার সব ডেটা ডিলিট
if (isset($_POST['delete_user'])) {
    $st = $pdo->prepare("SELECT id, chat_id FROM users WHERE id = ?");
    $st->execute([$_POST['delete_user']]);
    if ($u = $st->fetch(PDO::FETCH_ASSOC)) {
        foreach (['orders', 'deposits', 'user_redeems', 'user_milestones'] as $t) {
            $pdo->prepare("DELETE FROM $t WHERE user_id = ?")->execute([$u['id']]);
        }
        $pdo->prepare("UPDATE users SET refer_by = NULL WHERE refer_by = ?")->execute([$u['chat_id']]);
        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$u['id']]);
        $avatar = __DIR__ . '/cache/avatars/' . preg_replace('/\D/', '', $u['chat_id']) . '.jpg';
        if (is_file($avatar)) @unlink($avatar);
        $message = "<div class='alert alert-success custom-alert'>ইউজার ও তার সব ডেটা ডিলিট হয়েছে।</div>";
    }
}

// Handle Ban / Unban
if (isset($_GET['action']) && isset($_GET['id'])) {
    $id = $_GET['id'];
    $status = ($_GET['action'] == 'ban') ? 1 : 0;
    $pdo->prepare("UPDATE users SET is_banned = ? WHERE id = ?")->execute([$status, $id]);
    header("Location: admin_users.php");
    exit;
}

// Pagination setup
$limit = 50; 
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $limit;

$q = trim($_GET['q'] ?? '');
if ($q !== '') {
    $like = '%' . ltrim($q, '@') . '%';
    $st = $pdo->prepare("SELECT * FROM users WHERE first_name LIKE ? OR username LIKE ? OR chat_id LIKE ? ORDER BY id DESC");
    $st->execute([$like, $like, $like]);
    $users = $st->fetchAll(PDO::FETCH_ASSOC);
    $total_pages = 1;
    $page = 1;
} else {
    $total_users = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $total_pages = ceil($total_users / $limit);
    $users = $pdo->query("SELECT * FROM users ORDER BY id DESC LIMIT $limit OFFSET $offset")->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users</title>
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
        .custom-card { background: #fff; border-radius: 24px; padding: 25px; box-shadow: 0 10px 30px -10px rgba(0,0,0,0.05); border: none; margin-bottom: 25px;}
        .form-control { border-radius: 12px; padding: 12px 16px; border: 1.5px solid #e2e8f0; background: #f8fafc; font-size: 14px;}
        .form-control:focus { border-color: #6366f1; background: #fff; box-shadow: none;}
        .btn-gradient { background: linear-gradient(135deg, #0ea5e9 0%, #3b82f6 100%); color: white; border: none; border-radius: 12px; padding: 12px 25px; font-weight: 600; transition: transform 0.2s;}
        .btn-gradient:active { transform: scale(0.95); }
        .btn-success-gradient { background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white; border: none; border-radius: 12px; padding: 12px 25px; font-weight: 600; transition: transform 0.2s;}
        .btn-success-gradient:active { transform: scale(0.95); }
        .btn-warning-gradient { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: white; border: none; border-radius: 12px; padding: 12px 25px; font-weight: 600; transition: transform 0.2s;}
        .btn-warning-gradient:active { transform: scale(0.95); }
        .btn-danger-gradient { background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); color: white; border: none; border-radius: 12px; padding: 12px 25px; font-weight: 600; transition: transform 0.2s;}
        .btn-danger-gradient:active { transform: scale(0.95); }
        .custom-alert { border-radius: 16px; font-size: 14px; font-weight: 500; border: none; }

        /* Table Styling */
        .table-hover tbody tr:hover { background-color: #f8fafc; }
        .table-dark { background-color: #0f172a; color: #fff; border-radius: 12px; }
        .table-dark th { font-weight: 600; font-size: 13px; text-transform: uppercase; letter-spacing: 0.5px; border: none;}
        .badge-active { background: rgba(16, 185, 129, 0.1); color: #10b981; padding: 6px 12px; border-radius: 8px; font-weight: 600;}
        .badge-banned { background: rgba(239, 68, 68, 0.1); color: #ef4444; padding: 6px 12px; border-radius: 8px; font-weight: 600;}
        
        /* Pagination */
        .pagination .page-link { border-radius: 8px; margin: 0 4px; border: none; color: #475569; font-weight: 600; background: #f1f5f9;}
        .pagination .page-item.active .page-link { background: #6366f1; color: white; box-shadow: 0 4px 10px rgba(99, 102, 241, 0.3);}

        /* Modals */
        .modal-content { border-radius: 24px; border: none; box-shadow: 0 20px 50px rgba(0,0,0,0.1);}
        .modal-header { border-bottom: 1px solid #f1f5f9; padding: 20px 25px;}
        .modal-footer { border-top: 1px solid #f1f5f9; padding: 20px 25px;}

        /* Balance Edit Badge */
        .balance-edit-btn {
            background: rgba(99, 102, 241, 0.1);
            color: #6366f1;
            border: none;
            padding: 2px 10px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .balance-edit-btn:hover {
            background: #6366f1;
            color: white;
        }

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

<div class="main-content">
    <h3 class="fw-bold mb-4 text-dark"><i class="bi bi-people-fill text-primary me-2"></i> Manage Users</h3>
    <?= $message ?>

    <div class="custom-card">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold m-0">User Directory</h5>
            <span class="badge bg-light text-dark border">Page <?= $page ?> of <?= $total_pages ?></span>
        </div>
        
        <form method="GET" class="d-flex gap-2 mb-3">
            <input type="text" name="q" class="form-control" placeholder="নাম, username বা Chat ID দিয়ে খুঁজুন" value="<?= htmlspecialchars($q) ?>">
            <button type="submit" class="btn-gradient">Search</button>
        </form>

        <div class="table-responsive">
            <table class="table table-hover align-middle border">
                <thead class="table-dark">
                    <tr>
                        <th class="rounded-start">ID</th>
                        <th>User Info</th>
                        <th>Chat ID</th>
                        <th>Balance</th>
                        <th>Spent</th>
                        <th>Status</th>
                        <th class="rounded-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($users as $user): ?>
                    <tr>
                        <td class="fw-bold text-muted">#<?= $user['id'] ?></td>
                        <td>
                            <div class="fw-bold text-dark"><?= htmlspecialchars($user['first_name']) ?></div>
                            <div class="text-muted small">@<?= htmlspecialchars($user['username'] ?: 'NoUsername') ?></div>
                        </td>
                        <td class="text-secondary"><?= htmlspecialchars($user['chat_id']) ?></td>
                        <td>
                            <span class="fw-bold text-success">৳ <?= number_format($user['balance'], 2) ?></span>
                            <button class="balance-edit-btn ms-1" data-bs-toggle="modal" data-bs-target="#balanceModal<?= $user['id'] ?>">
                                <i class="bi bi-pencil"></i>
                            </button>
                        </td>
                        <td class="text-danger fw-bold">৳ <?= number_format($user['total_spent'], 2) ?></td>
                        <td>
                            <?= $user['is_banned'] ? '<span class="badge-banned">Banned</span>' : '<span class="badge-active">Active</span>' ?>
                        </td>
                        <td>
                            <div class="dropdown">
                                <button class="btn btn-light btn-sm border rounded-3 dropdown-toggle fw-bold text-secondary" type="button" data-bs-toggle="dropdown">Manage</button>
                                <ul class="dropdown-menu shadow-sm border-0" style="border-radius: 12px;">
                                    <?php if($user['is_banned']): ?>
                                        <li><a class="dropdown-item text-success fw-medium" href="?action=unban&id=<?= $user['id'] ?>"><i class="bi bi-unlock-fill me-2"></i> Unban</a></li>
                                    <?php else: ?>
                                        <li><a class="dropdown-item text-danger fw-medium" href="?action=ban&id=<?= $user['id'] ?>"><i class="bi bi-ban me-2"></i> Ban</a></li>
                                    <?php endif; ?>
                                    <li><a class="dropdown-item fw-medium" href="admin_message.php?to=<?= urlencode($user['chat_id']) ?>"><i class="bi bi-chat-dots-fill me-2 text-primary"></i> Send Message</a></li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li>
                                        <form method="POST" onsubmit="return confirm('এই ইউজার ও তার সব অর্ডার, ডিপোজিট, ব্যালেন্স মুছে যাবে। ফেরত আনা যাবে না। ডিলিট করবেন?')">
                                            <button type="submit" name="delete_user" value="<?= (int)$user['id'] ?>" class="dropdown-item text-danger fw-medium"><i class="bi bi-trash-fill me-2"></i> Delete User</button>
                                        </form>
                                    </li>
                                </ul>
                            </div>

                            <!-- Balance Edit Modal -->
                            <div class="modal fade" id="balanceModal<?= $user['id'] ?>" tabindex="-1">
                                <div class="modal-dialog modal-dialog-centered">
                                    <form method="POST" class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title fw-bold">
                                                <i class="bi bi-wallet2 text-success me-2"></i> 
                                                Edit Balance: <?= htmlspecialchars($user['first_name']) ?>
                                            </h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body p-4">
                                            <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                            
                                            <div class="mb-3">
                                                <label class="form-label text-muted small fw-bold">Current Balance</label>
                                                <div class="form-control bg-light" style="border-radius: 12px; font-weight: 700; color: #10b981;">
                                                    ৳ <?= number_format($user['balance'], 4) ?>
                                                </div>
                                            </div>
                                            
                                            <div class="mb-3">
                                                <label class="form-label text-muted small fw-bold">Action</label>
                                                <select name="balance_action" class="form-select" required>
                                                    <option value="set">Set to (Replace)</option>
                                                    <option value="add">Add (+) </option>
                                                    <option value="subtract">Subtract (-) </option>
                                                </select>
                                            </div>
                                            
                                            <div class="mb-3">
                                                <label class="form-label text-muted small fw-bold">Amount (BDT)</label>
                                                <div class="input-group">
                                                    <span class="input-group-text border-end-0">৳</span>
                                                    <input type="number" step="0.0001" name="new_balance" class="form-control border-start-0" style="border-radius: 0 12px 12px 0;" placeholder="Enter amount..." required>
                                                </div>
                                                <small class="text-muted d-block mt-1" style="font-size:11px;">
                                                    <i class="bi bi-info-circle me-1"></i>
                                                    Positive numbers only. Use Subtract for negative.
                                                </small>
                                            </div>
                                            
                                            <div class="alert alert-info py-2" style="font-size:13px; border-radius:12px;">
                                                <i class="bi bi-lightbulb-fill me-1"></i>
                                                <b>Tip:</b> Use "Set to" to replace entire balance. Use "Add/Subtract" to modify.
                                            </div>
                                        </div>
                                        <div class="modal-footer border-0 pb-4 pe-4">
                                            <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" name="edit_balance" class="btn btn-success rounded-3 px-4 fw-bold">
                                                <i class="bi bi-save2-fill me-1"></i> Update Balance
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if(empty($users)) echo "<tr><td colspan='7' class='text-center text-muted py-4'>No users found.</td></tr>"; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        <?php if($total_pages > 1): ?>
        <nav class="mt-4">
            <ul class="pagination justify-content-center">
                <?php for($i=1; $i<=$total_pages; $i++): ?>
                    <li class="page-item <?= ($i==$page)?'active':'' ?>"><a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a></li>
                <?php endfor; ?>
            </ul>
        </nav>
        <?php endif; ?>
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