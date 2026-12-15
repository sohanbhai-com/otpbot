<?php
// products.php - Manage Services (COMPLETE FIXED)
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
$usd_rate = 130; // 1 USD = 130 BDT

// ============================================
// 🔥 PROFIT PERCENTAGE - SESSION
// ============================================
if (!isset($_SESSION['profit_percent'])) {
    $_SESSION['profit_percent'] = 100;
}
$profit_percent = $_SESSION['profit_percent'];

// ============================================
// 🔥 UPDATE PROFIT
// ============================================
if (isset($_POST['update_profit'])) {
    $new_profit = (float)$_POST['profit_percent'];
    if ($new_profit > 0) {
        $_SESSION['profit_percent'] = $new_profit;
        $profit_percent = $new_profit;
        $message = "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> ✅ Profit updated to <b>{$profit_percent}%</b>!</div>";
    } else {
        $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> ⚠️ Profit must be greater than 0!</div>";
    }
}

// Average Time (অ্যাডমিন সার্ভিস অ্যাড/এডিটে)
function avg_time_input() {
    $v = max(0, (int)($_POST['avg_time_value'] ?? 0));
    $u = $_POST['avg_time_unit'] ?? 'minutes';
    if (!in_array($u, ['minutes', 'hours', 'days'], true)) $u = 'minutes';
    return [$v, $u];
}

// Fetch Settings
$stmt = $pdo->query("SELECT smm_api_key, smm_api_url FROM settings WHERE id = 1");
$settings = $stmt->fetch(PDO::FETCH_ASSOC);

// ============================================
// 🔥 EDIT SERVICE
// ============================================
if (isset($_POST['edit_service'])) {
    $id = (int)$_POST['service_id'];
    $category_id = (int)$_POST['category_id'];
    $api_service_id = (int)$_POST['api_service_id'];
    $name = trim($_POST['name']);
    $min_qty = (int)$_POST['min_qty'];
    $max_qty = (int)$_POST['max_qty'];
    $api_price_usd = (float)$_POST['api_price'];
    $sell_price_bdt = (float)$_POST['sell_price'];
    
    if (empty($name)) {
        $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> ⚠️ Service name is required!</div>";
    } else {
        $update = $pdo->prepare("UPDATE services SET 
            category_id = ?, 
            api_service_id = ?, 
            name = ?, 
            min_qty = ?, 
            max_qty = ?, 
            api_price = ?, 
            sell_price = ?, 
            avg_time_value = ?, 
            avg_time_unit = ? 
            WHERE id = ?");
        [$at_v, $at_u] = avg_time_input();
        if ($update->execute([$category_id, $api_service_id, $name, $min_qty, $max_qty, $api_price_usd, $sell_price_bdt, $at_v, $at_u, $id])) {
            $message = "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> ✅ Service Updated Successfully!</div>";
        }
    }
}

// ============================================
// 🔥 AUTO FETCH
// ============================================
if (isset($_POST['auto_fetch'])) {
    $category_id = (int)$_POST['category_id'];
    $service_id = trim($_POST['service_id']);
    
    if (empty($category_id)) {
        $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> ⚠️ Please select a category!</div>";
    } elseif (empty($service_id)) {
        $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> ⚠️ Please enter a Service ID!</div>";
    } else {
        $api_url = $settings['smm_api_url'];
        $api_key = $settings['smm_api_key'];
        
        if (empty($api_key)) {
            $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> ⚠️ SMMGen API Key not found!</div>";
        } else {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $api_url);
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(['key' => $api_key, 'action' => 'services']));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            $response = curl_exec($ch);
            $curl_error = curl_error($ch);
            curl_close($ch);
            
            if ($curl_error) {
                $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> ⚠️ cURL Error: " . htmlspecialchars($curl_error) . "</div>";
            } else {
                $services_data = json_decode($response, true);
                $found = false;
                
                if (!is_array($services_data)) {
                    $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> ⚠️ Invalid API Response!</div>";
                } else {
                    foreach ($services_data as $srv) {
                        if (isset($srv['service']) && $srv['service'] == $service_id) {
                            $found = true;
                            $name = $srv['name'] ?? 'Unknown Service';
                            $min = $srv['min'] ?? 1;
                            $max = $srv['max'] ?? 10000;
                            $api_price_usd = (float)($srv['rate'] ?? 0);
                            
                            $cost_bdt = $api_price_usd * $usd_rate;
                            $sell_price_bdt = $cost_bdt * (1 + ($profit_percent / 100));
                            
                            [$at_v, $at_u] = avg_time_input();
                            $insert = $pdo->prepare("INSERT INTO services (category_id, api_service_id, name, min_qty, max_qty, api_price, sell_price, avg_time_value, avg_time_unit, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
                            if ($insert->execute([$category_id, $service_id, $name, $min, $max, $api_price_usd, $sell_price_bdt, $at_v, $at_u])) {
                                $message = "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> ✅ Service Added!<br>💲 Cost: <b>$$api_price_usd</b> | 🏷️ Sell: <b>৳" . number_format($sell_price_bdt, 2) . "</b> | 📈 Profit: <b>{$profit_percent}%</b></div>";
                            }
                            break;
                        }
                    }
                    if (!$found) {
                        $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> ⚠️ Service ID '<b>{$service_id}</b>' not found!</div>";
                    }
                }
            }
        }
    }
}

// ============================================
// 🔥 MANUAL ADD
// ============================================
if (isset($_POST['manual_add'])) {
    $category_id = (int)$_POST['category_id'];
    $api_service_id = (int)$_POST['api_service_id'];
    $name = trim($_POST['name']);
    $min_qty = (int)$_POST['min_qty'];
    $max_qty = (int)$_POST['max_qty'];
    $api_price_usd = (float)$_POST['api_price'];
    $sell_price_bdt = (float)$_POST['sell_price'];
    
    if (empty($name)) {
        $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> ⚠️ Service name is required!</div>";
    } elseif ($api_price_usd <= 0) {
        $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> ⚠️ Provider cost must be greater than 0!</div>";
    } elseif ($sell_price_bdt <= 0) {
        $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> ⚠️ Sell price must be greater than 0!</div>";
    } else {
        [$at_v, $at_u] = avg_time_input();
        $insert = $pdo->prepare("INSERT INTO services (category_id, api_service_id, name, min_qty, max_qty, api_price, sell_price, avg_time_value, avg_time_unit, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
        if ($insert->execute([$category_id, $api_service_id, $name, $min_qty, $max_qty, $api_price_usd, $sell_price_bdt, $at_v, $at_u])) {
            $message = "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> ✅ Service Added Manually!</div>";
        }
    }
}

// ============================================
// 🔥 DELETE SERVICE
// ============================================
if (isset($_GET['delete_id'])) {
    $id = (int)$_GET['delete_id'];
    $pdo->prepare("DELETE FROM services WHERE id = ?")->execute([$id]);
    header("Location: admin_products.php");
    exit;
}

// ============================================
// 📊 FETCH DATA
// ============================================
$categories = $pdo->query("SELECT * FROM categories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
$services = $pdo->query("SELECT s.*, c.name as cat_name FROM services s LEFT JOIN categories c ON s.category_id = c.id ORDER BY s.id DESC")->fetchAll(PDO::FETCH_ASSOC);

// Group by category
$services_by_category = [];
foreach ($services as $srv) {
    $cat_name = $srv['cat_name'] ?? 'Uncategorized';
    if (!isset($services_by_category[$cat_name])) {
        $services_by_category[$cat_name] = [];
    }
    $services_by_category[$cat_name][] = $srv;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Services</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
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
        .form-control, .form-select { border-radius: 12px; padding: 12px 16px; border: 1.5px solid #e2e8f0; background: #f8fafc; font-size: 14px;}
        .form-control:focus, .form-select:focus { border-color: #6366f1; background: #fff; box-shadow: none;}
        
        /* Buttons */
        .btn-primary { background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%); color: white; border: none; border-radius: 12px; padding: 12px; font-weight: 600; transition: transform 0.2s;}
        .btn-primary:active { transform: scale(0.95); }
        .btn-dark-custom { background: #0f172a; color: white; border: none; border-radius: 12px; padding: 12px; font-weight: 600; transition: transform 0.2s;}
        .btn-dark-custom:active { transform: scale(0.95); }
        .btn-danger-custom { background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); color: white; border: none; border-radius: 10px; padding: 8px 14px; font-weight: 600; font-size: 13px; transition: transform 0.2s;}
        .btn-danger-custom:active { transform: scale(0.95); }
        .btn-edit-custom { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: white; border: none; border-radius: 10px; padding: 8px 14px; font-weight: 600; font-size: 13px; transition: transform 0.2s;}
        .btn-edit-custom:active { transform: scale(0.95); }
        .btn-success-custom { background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white; border: none; border-radius: 10px; padding: 8px 20px; font-weight: 600; font-size: 13px; transition: transform 0.2s;}
        .btn-success-custom:active { transform: scale(0.95); }
        
        .custom-alert { border-radius: 16px; font-size: 14px; font-weight: 500; border: none; }

        /* Badges */
        .badge-usd { background: rgba(239, 68, 68, 0.1); color: #dc2626; padding: 6px 12px; border-radius: 8px; font-weight: 600; font-size: 13px;}
        .badge-bdt { background: rgba(16, 185, 129, 0.1); color: #10b981; padding: 6px 12px; border-radius: 8px; font-weight: 600; font-size: 13px;}
        .badge-cat { background: rgba(99, 102, 241, 0.1); color: #6366f1; padding: 4px 12px; border-radius: 8px; font-weight: 600; font-size: 12px;}
        .badge-profit { background: rgba(245, 158, 11, 0.1); color: #d97706; padding: 4px 12px; border-radius: 8px; font-weight: 600; font-size: 11px;}

        /* Table */
        .table-hover tbody tr:hover { background-color: #f8fafc; }
        .table-dark { background-color: #0f172a; color: #fff; border-radius: 12px; }
        .table-dark th { font-weight: 600; font-size: 13px; text-transform: uppercase; letter-spacing: 0.5px; border: none; padding: 12px 16px; }

        /* ============================================
           🔥 PROFIT BOX
           ============================================ */
        .profit-box {
            background: linear-gradient(135deg, #d1fae5, #a7f3d0);
            border-radius: 16px;
            padding: 15px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }
        .profit-box .label { font-weight: 600; color: #065f46; }
        .profit-box .value { font-weight: 700; color: #047857; font-size: 24px; }
        .profit-box .input-group-custom { display: flex; gap: 8px; align-items: center; }
        .profit-box .input-group-custom input { 
            width: 100px; border-radius: 10px; border: 2px solid #10b981; 
            padding: 8px 12px; font-weight: 600; text-align: center; 
            background: white; font-size: 14px;
        }
        .profit-box .input-group-custom input:focus { outline: none; border-color: #059669; box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2); }

        /* ============================================
           🔥 CATEGORY SECTION
           ============================================ */
        .category-section { margin-bottom: 25px; }
        .category-title { 
            font-size: 16px; font-weight: 700; color: #0f172a; 
            padding: 10px 0; border-bottom: 2px solid #e2e8f0; 
            display: flex; align-items: center; gap: 10px;
        }
        .category-title i { color: #6366f1; }
        .category-title .badge-count { 
            background: #6366f1; color: white; 
            padding: 2px 12px; border-radius: 20px; 
            font-size: 12px; font-weight: 600;
        }

        /* ============================================
           🔥 FLOATING EDIT MODAL (MODERN)
           ============================================ */
        .modal-content {
            border-radius: 28px;
            border: none;
            box-shadow: 0 30px 80px rgba(0,0,0,0.15);
            overflow: hidden;
        }
        .modal-header {
            background: linear-gradient(135deg, #0f172a, #1e293b);
            color: white;
            border: none;
            padding: 20px 30px;
        }
        .modal-header .btn-close {
            background: rgba(255,255,255,0.2);
            border-radius: 50%;
            padding: 10px;
            opacity: 1;
            color: white;
        }
        .modal-header .btn-close:hover {
            background: rgba(255,255,255,0.3);
        }
        .modal-body {
            padding: 30px;
            background: #f8fafc;
        }
        .modal-footer {
            background: white;
            border-top: 1px solid #f1f5f9;
            padding: 20px 30px;
        }
        .modal-footer .btn {
            border-radius: 12px;
            padding: 10px 28px;
            font-weight: 600;
        }
        
        /* Floating Label Effect */
        .floating-group {
            position: relative;
            margin-bottom: 20px;
        }
        .floating-group .form-label {
            position: absolute;
            top: -10px;
            left: 15px;
            background: #f8fafc;
            padding: 0 8px;
            font-size: 12px;
            font-weight: 600;
            color: #6366f1;
            z-index: 5;
        }
        .floating-group .form-control,
        .floating-group .form-select {
            padding: 14px 16px 12px 16px;
            border-radius: 14px;
            border: 1.5px solid #e2e8f0;
            background: white;
            transition: all 0.3s ease;
        }
        .floating-group .form-control:focus,
        .floating-group .form-select:focus {
            border-color: #6366f1;
            box-shadow: 0 0 0 4px rgba(99,102,241,0.1);
        }
        
        .modal .profit-info-card {
            background: linear-gradient(135deg, #fef3c7, #fde68a);
            border-radius: 14px;
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 10px;
        }
        .modal .profit-info-card .label { color: #92400e; font-weight: 600; font-size: 13px; }
        .modal .profit-info-card .value { color: #d97706; font-weight: 700; font-size: 18px; }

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
    <h3 class="fw-bold mb-4 text-dark"><i class="bi bi-box-seam-fill text-primary me-2"></i> 📦 Manage Services</h3>
    
    <!-- 🔥 Profit Control -->
    <div class="profit-box mb-4">
        <div>
            <span class="label"><i class="bi bi-percent me-2"></i> Profit Percentage</span>
            <span class="value ms-2"><?= $profit_percent ?>%</span>
        </div>
        <form method="POST" class="input-group-custom">
            <input type="number" name="profit_percent" value="<?= $profit_percent ?>" min="1" max="1000" required>
            <button type="submit" name="update_profit" class="btn-success-custom"><i class="bi bi-arrow-repeat me-1"></i> Update</button>
        </form>
    </div>
    
    <?= $message ?>

    <div class="row">
        <!-- Auto Fetch -->
        <div class="col-xl-5 mb-4">
            <div class="custom-card border-top border-4 border-primary">
                <h5 class="fw-bold mb-3"><i class="bi bi-cloud-download-fill text-primary me-2"></i> Auto Fetch</h5>
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">📂 Select Category</label>
                        <select name="category_id" class="form-select" required>
                            <option value="">-- Choose --</option>
                            <?php foreach($categories as $cat): ?>
                                <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">🔢 SMMGen Service ID</label>
                        <input type="number" name="service_id" class="form-control" placeholder="e.g. 1" required>
                        <small class="text-muted d-block mt-1" style="font-size:12px;">
                            💰 Auto convert USD → BDT with <b class="text-success"><?= $profit_percent ?>% profit</b>
                        </small>
                    </div>
                    <div class="mb-3">
                            <label class="form-label text-muted small fw-bold">⏱️ Average Time</label>
                            <div class="input-group">
                                <input type="number" min="0" name="avg_time_value" class="form-control" placeholder="e.g. 1" value="">
                                <select name="avg_time_unit" class="form-select" style="max-width:120px;">
                                    <option value="minutes">Minutes</option>
                                    <option value="hours">Hours</option>
                                    <option value="days">Days</option>
                                </select>
                            </div>
                    </div>                    <button type="submit" name="auto_fetch" class="btn btn-primary w-100 fw-bold"><i class="bi bi-cloud-download-fill me-1"></i> Fetch & Add</button>
                </form>
            </div>
        </div>

        <!-- Manual Add -->
        <div class="col-xl-7 mb-4">
            <div class="custom-card border-top border-4 border-dark">
                <h5 class="fw-bold mb-3"><i class="bi bi-pencil-square text-dark me-2"></i> Manual Add</h5>
                <form method="POST">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label text-muted small fw-bold">📂 Category</label>
                            <select name="category_id" class="form-select" required>
                                <?php foreach($categories as $cat): ?>
                                    <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label text-muted small fw-bold">🔢 API Service ID</label>
                            <input type="number" name="api_service_id" class="form-control" required>
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label text-muted small fw-bold">📝 Service Name</label>
                            <input type="text" name="name" class="form-control" placeholder="e.g. Telegram Members" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label text-muted small fw-bold">📉 Min Quantity</label>
                            <input type="number" name="min_qty" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label text-muted small fw-bold">📈 Max Quantity</label>
                            <input type="number" name="max_qty" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label text-muted small fw-bold text-danger">💲 Provider Cost (USD)</label>
                            <input type="text" name="api_price" id="api_price_input" class="form-control border-danger" required onkeyup="calculateBDT(<?= $profit_percent ?>)">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label text-muted small fw-bold text-success">🏷️ Sell Price (BDT)</label>
                            <input type="text" name="sell_price" id="sell_price_input" class="form-control border-success" required>
                            <small class="text-muted" style="font-size:11px;">💡 <?= $profit_percent ?>% profit auto-calculated</small>
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label text-muted small fw-bold">⏱️ Average Time</label>
                            <div class="input-group">
                                <input type="number" min="0" name="avg_time_value" class="form-control" placeholder="e.g. 1" value="">
                                <select name="avg_time_unit" class="form-select" style="max-width:120px;">
                                    <option value="minutes">Minutes</option>
                                    <option value="hours">Hours</option>
                                    <option value="days">Days</option>
                                </select>
                            </div>
                        </div>                    </div>
                    <button type="submit" name="manual_add" class="btn-dark-custom w-100 fw-bold"><i class="bi bi-save2-fill me-1"></i> Save Service</button>
                </form>
            </div>
        </div>
    </div>

    <!-- ============================================
    📋 SERVICES LIST - CATEGORY WISE
    ============================================ -->
    <div class="custom-card">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold m-0"><i class="bi bi-list-task text-primary me-2"></i> All Services</h5>
            <span class="badge bg-light text-dark border">Total: <?= count($services) ?></span>
        </div>
        
        <?php if(empty($services)): ?>
            <div class="text-center text-muted py-4">
                <i class="bi bi-box-seam fs-1 d-block mb-2" style="color: #cbd5e1;"></i>
                <p class="mb-0">No services added yet. Add your first service!</p>
            </div>
        <?php else: ?>
            <?php foreach($services_by_category as $cat_name => $cat_services): ?>
            <div class="category-section">
                <div class="category-title">
                    <i class="bi bi-tag-fill"></i> <?= htmlspecialchars($cat_name) ?>
                    <span class="badge-count"><?= count($cat_services) ?></span>
                </div>
                
                <div class="table-responsive">
                    <table class="table table-hover align-middle border mt-2">
                        <thead class="table-dark">
                            <tr>
                                <th class="rounded-start">ID</th>
                                <th class="text-start">Service Name</th>
                                <th>Min-Max</th>
                                <th>API Cost</th>
                                <th>Sell Price</th>
                                <th>Profit</th>
                                <th class="rounded-end text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($cat_services as $srv): 
                                $cost_bdt = $srv['api_price'] * $usd_rate;
                                $profit = $srv['sell_price'] - $cost_bdt;
                                $profit_percent_real = ($cost_bdt > 0) ? ($profit / $cost_bdt) * 100 : 0;
                            ?>
                            <tr>
                                <td class="fw-bold text-muted">#<?= $srv['api_service_id'] ?></td>
                                <td class="text-start fw-bold text-dark" style="font-size:14px;"><?= htmlspecialchars($srv['name']) ?></td>
                                <td>
                                    <span class="fw-medium"><?= $srv['min_qty'] ?></span>
                                    <i class="bi bi-arrow-right text-muted mx-1"></i>
                                    <span class="fw-medium"><?= $srv['max_qty'] ?></span>
                                </td>
                                <td>
                                    <span class="badge-usd">$<?= number_format($srv['api_price'], 2) ?></span>
                                    <div class="small text-muted">= ৳<?= number_format($cost_bdt, 2) ?></div>
                                </td>
                                <td>
                                    <span class="badge-bdt fs-6">৳ <?= number_format($srv['sell_price'], 2) ?></span>
                                </td>
                                <td>
                                    <span class="fw-bold text-success">+৳<?= number_format($profit, 2) ?></span>
                                    <div class="small text-muted">(<?= number_format($profit_percent_real, 0) ?>%)</div>
                                </td>
                                <td class="text-center">
                                    <div class="d-flex gap-1 justify-content-center">
                                        <button class="btn btn-edit-custom" data-bs-toggle="modal" data-bs-target="#editModal<?= $srv['id'] ?>" title="Edit">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <a href="?delete_id=<?= $srv['id'] ?>" class="btn btn-danger-custom" onclick="return confirm('Delete this service?')">
                                            <i class="bi bi-trash"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- ============================================
🔥 FLOATING EDIT MODAL (Outside Loop - Better Performance)
============================================ -->
<?php foreach($services as $srv): 
    $cost_bdt = $srv['api_price'] * $usd_rate;
    $profit = $srv['sell_price'] - $cost_bdt;
    $profit_percent_real = ($cost_bdt > 0) ? ($profit / $cost_bdt) * 100 : 0;
?>
<div class="modal fade" id="editModal<?= $srv['id'] ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-pencil-square me-2"></i> ✏️ Edit Service
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            
            <div class="modal-body">
                <input type="hidden" name="service_id" value="<?= $srv['id'] ?>">
                
                <div class="row">
                    <div class="col-md-6">
                        <div class="floating-group">
                            <label class="form-label">📂 Category</label>
                            <select name="category_id" class="form-select" required>
                                <?php foreach($categories as $cat): ?>
                                    <option value="<?= $cat['id'] ?>" <?= ($cat['id'] == $srv['category_id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($cat['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="floating-group">
                            <label class="form-label">🔢 API Service ID</label>
                            <input type="number" name="api_service_id" class="form-control" value="<?= $srv['api_service_id'] ?>" required>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="floating-group">
                            <label class="form-label">📝 Service Name</label>
                            <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($srv['name']) ?>" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="floating-group">
                            <label class="form-label">📉 Min Quantity</label>
                            <input type="number" name="min_qty" class="form-control" value="<?= $srv['min_qty'] ?>" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="floating-group">
                            <label class="form-label">📈 Max Quantity</label>
                            <input type="number" name="max_qty" class="form-control" value="<?= $srv['max_qty'] ?>" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="floating-group">
                            <label class="form-label text-danger">💲 Provider Cost (USD)</label>
                            <input type="text" name="api_price" class="form-control border-danger" value="<?= $srv['api_price'] ?>" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="floating-group">
                            <label class="form-label text-success">🏷️ Sell Price (BDT)</label>
                            <input type="text" name="sell_price" class="form-control border-success" value="<?= $srv['sell_price'] ?>" required>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="floating-group">
                            <label class="form-label">⏱️ Average Time</label>
                            <div class="input-group">
                                <input type="number" min="0" name="avg_time_value" class="form-control" value="<?= (int)($srv['avg_time_value'] ?? 0) ?>">
                                <select name="avg_time_unit" class="form-select" style="max-width:120px;">
                                    <?php foreach (['minutes'=>'Minutes','hours'=>'Hours','days'=>'Days'] as $uk=>$ul): ?>
                                    <option value="<?= $uk ?>" <?= (($srv['avg_time_unit'] ?? 'minutes') === $uk) ? 'selected' : '' ?>><?= $ul ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Profit Info -->
                <div class="profit-info-card">
                    <span class="label"><i class="bi bi-graph-up-arrow me-2"></i> Current Profit</span>
                    <span class="value">
                        +৳<?= number_format($profit, 2) ?> (<?= number_format($profit_percent_real, 0) ?>%)
                        <small style="font-size:12px; font-weight:400; color:#92400e;">
                            Cost: ৳<?= number_format($cost_bdt, 2) ?> → Sell: ৳<?= number_format($srv['sell_price'], 2) ?>
                        </small>
                    </span>
                </div>
            </div>
            
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg me-1"></i> Cancel
                </button>
                <button type="submit" name="edit_service" class="btn btn-warning">
                    <i class="bi bi-save2-fill me-1"></i> Update Service
                </button>
            </div>
        </form>
    </div>
</div>
<?php endforeach; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Auto Calculate BDT Sell Price
    function calculateBDT(profit) {
        const usdRate = <?= $usd_rate ?>;
        const apiPriceUSD = parseFloat(document.getElementById('api_price_input').value) || 0;
        const costBDT = apiPriceUSD * usdRate;
        const sellPriceBDT = costBDT * (1 + (profit / 100));
        document.getElementById('sell_price_input').value = sellPriceBDT.toFixed(2);
    }
</script>
<script src="admin_panel.js"></script>
</body>
</html>