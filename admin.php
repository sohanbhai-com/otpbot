<?php
// admin.php
session_start();
error_reporting(0);
require_once __DIR__ . '/store.php';
if (!file_exists(LOCK_FILE)) die("System not installed.");

// AUTHENTICATION
if (isset($_POST['login'])) {
    $admin = db_find('admins', 'username', $_POST['username']);
    if ($admin && password_verify($_POST['password'], $admin['password'])) {
        session_regenerate_id(true);
        $_SESSION['admin'] = $admin['id'];
        header("Location: admin.php"); exit;
    } else { $error = "Invalid credentials"; }
}
if (isset($_GET['logout'])) { session_destroy(); header("Location: admin.php"); exit; }

// LOGIN SCREEN
if (!isset($_SESSION['admin'])) {
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style> body { background-color: #f8f9fa; } </style>
</head>
<body class="d-flex align-items-center justify-content-center vh-100 p-3">
    <div class="card p-4 border" style="max-width: 400px; width: 100%; border-radius: 12px; background: #fff;">
        <div class="text-center mb-3">
            <img src="https://ui-avatars.com/api/?name=Admin&background=0d6efd&color=fff&rounded=true" width="70" height="70" alt="Admin Avatar">
        </div>
        <h4 class="text-center mb-4 fw-bold text-dark">Admin Portal</h4>
        <?php if(isset($error)) echo "<div class='alert alert-danger border-0'><i class='bi bi-exclamation-triangle-fill me-2'></i>$error</div>"; ?>
        <form method="POST">
            <div class="mb-3">
                <label class="form-label text-muted small fw-bold">Username</label>
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0"><i class="bi bi-person"></i></span>
                    <input type="text" name="username" class="form-control form-control-lg bg-light border-start-0" required>
                </div>
            </div>
            <div class="mb-4">
                <label class="form-label text-muted small fw-bold">Password</label>
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0"><i class="bi bi-lock"></i></span>
                    <input type="password" name="password" class="form-control form-control-lg bg-light border-start-0" required>
                </div>
            </div>
            <button type="submit" name="login" class="btn btn-primary btn-lg w-100 fw-bold border-0"><i class="bi bi-box-arrow-in-right me-2"></i>Secure Login</button>
        </form>
    </div>
</body></html>
<?php exit; } 

// AJAX HANDLERS
if (isset($_POST['action'])) {
    try {
        if ($_POST['action'] == 'add_category') {
            db_insert('categories', ['name' => $_POST['name'], 'status' => 1]);
            echo "OK"; exit;
        }
        if ($_POST['action'] == 'edit_category') {
            db_update('categories', function($c) { return (string)$c['id'] === (string)$_POST['id']; }, ['name' => $_POST['name']]);
            echo "OK"; exit;
        }
        if ($_POST['action'] == 'del_category') {
            db_delete('categories', function($c) { return (string)$c['id'] === (string)$_POST['id']; });
            echo "OK"; exit;
        }
        
        if ($_POST['action'] == 'add_product') {
            if (!is_dir('uploads')) mkdir('uploads', 0777, true);
            $img = ''; $file = '';
            
            if(isset($_FILES['image']) && $_FILES['image']['error'] == 0) { 
                $img = 'uploads/' . time() . '_img_' . preg_replace("/[^a-zA-Z0-9.]/", "", basename($_FILES['image']['name'])); 
                move_uploaded_file($_FILES['image']['tmp_name'], $img); 
            }
            if(isset($_FILES['file']) && $_FILES['file']['error'] == 0) { 
                $file = 'uploads/' . time() . '_file_' . preg_replace("/[^a-zA-Z0-9.]/", "", basename($_FILES['file']['name'])); 
                move_uploaded_file($_FILES['file']['tmp_name'], $file); 
            }
            
            db_insert('products', [
                'category_id' => (int)$_POST['category_id'], 'name' => $_POST['name'], 'description' => $_POST['description'],
                'price' => round((float)$_POST['price'], 2), 'coin_price' => (int)$_POST['coin_price'],
                'image_path' => $img, 'file_path' => $file, 'status' => 1, 'stock' => -1
            ]);
            echo "OK"; exit;
        }

        if ($_POST['action'] == 'edit_product_full') {
            if (!is_dir('uploads')) mkdir('uploads', 0777, true);
            
            $id = $_POST['id'];
            $p = db_find('products', 'id', $id);
            if (!$p) { echo "Error: Product not found"; exit; }
            
            $img = $p['image_path']; 
            $file = $p['file_path'];
            
            if(isset($_FILES['image']) && $_FILES['image']['error'] == 0) { 
                if($img && file_exists($img)) unlink($img);
                $img = 'uploads/' . time() . '_img_' . preg_replace("/[^a-zA-Z0-9.]/", "", basename($_FILES['image']['name'])); 
                move_uploaded_file($_FILES['image']['tmp_name'], $img); 
            }
            if(isset($_FILES['file']) && $_FILES['file']['error'] == 0) { 
                if($file && file_exists($file)) unlink($file);
                $file = 'uploads/' . time() . '_file_' . preg_replace("/[^a-zA-Z0-9.]/", "", basename($_FILES['file']['name'])); 
                move_uploaded_file($_FILES['file']['tmp_name'], $file); 
            }
            
            db_update('products', function($r) use ($id) { return (string)$r['id'] === (string)$id; }, [
                'category_id' => (int)$_POST['category_id'], 'name' => $_POST['name'], 'description' => $_POST['description'],
                'price' => round((float)$_POST['price'], 2), 'coin_price' => (int)$_POST['coin_price'],
                'image_path' => $img, 'file_path' => $file
            ]);
            echo "OK"; exit;
        }

        if ($_POST['action'] == 'del_product') {
            $p = db_find('products', 'id', $_POST['id']);
            if($p) {
                if($p['image_path'] && file_exists($p['image_path'])) unlink($p['image_path']);
                if($p['file_path'] && file_exists($p['file_path'])) unlink($p['file_path']);
                db_delete('products', function($r) { return (string)$r['id'] === (string)$_POST['id']; });
            }
            echo "OK"; exit;
        }
        
        if ($_POST['action'] == 'save_settings') {
            foreach($_POST['settings'] as $k => $v) {
                setting_set($k, $v);
            }
            echo "OK"; exit;
        }
    } catch (Exception $e) {
        echo "Error: " . $e->getMessage(); exit;
    }
}

function get_set($k) { return setting_get($k); }
$page = $_GET['p'] ?? 'dash';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Professional Admin Panel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body { background-color: #f8f9fa; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; overflow-x: hidden; }
        .card { border-radius: 10px; border: 1px solid #dee2e6; background: #fff; }
        .table-responsive { border-radius: 10px; background: #fff; border: 1px solid #dee2e6; overflow-x: auto; }
        .table { margin-bottom: 0; border: none; }
        .table th { background-color: #f8f9fa; color: #495057; border-bottom: 1px solid #dee2e6; font-weight: 600; text-transform: uppercase; font-size: 0.8rem; padding: 1rem; }
        .table td { padding: 1rem; vertical-align: middle; border-bottom: 1px solid #dee2e6; }
        .btn { border-radius: 6px; }
        .form-control, .form-select { border-radius: 6px; }
        .stat-icon { width: 48px; height: 48px; display: flex; align-items: center; justify-content: center; border-radius: 10px; font-size: 1.5rem; }
        
        /* Sidebar layout */
        .wrapper { display: flex; width: 100%; align-items: stretch; min-height: 100vh; }
        .sidebar { min-width: 260px; max-width: 260px; background: #212529; color: #fff; transition: all 0.3s; z-index: 1050; }
        .main-content { width: 100%; min-width: 0; padding: 20px; transition: all 0.3s; }
        .sidebar .nav-link { color: rgba(255,255,255,0.8); padding: 12px 20px; border-radius: 8px; margin: 4px 15px; font-weight: 500; }
        .sidebar .nav-link:hover, .sidebar .nav-link.active { background: #0d6efd; color: #fff; }
        
        @media (max-width: 768px) {
            .sidebar { position: fixed; height: 100vh; left: -260px; }
            .sidebar.active { left: 0; }
            .sidebar-overlay { display: none; position: fixed; width: 100vw; height: 100vh; background: rgba(0,0,0,0.5); z-index: 1040; top: 0; left: 0; }
            .sidebar-overlay.active { display: block; }
            .main-content { padding: 15px; }
            .btn-mobile-full { width: 100%; margin-top: 10px; }
        }
        .top-navbar { background: #fff; border-bottom: 1px solid #dee2e6; padding: 10px 20px; display: flex; justify-content: space-between; align-items: center; border-radius: 10px; margin-bottom: 20px; }
        
        /* Spin Animation */
        @keyframes spin { 100% { transform: rotate(360deg); } }
        .spin { animation: spin 1s linear infinite; display: inline-block; }
    </style>
</head>
<body>

<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<div class="wrapper">
    <nav class="sidebar d-flex flex-column py-3" id="sidebar">
        <div class="px-4 pb-3 mb-3 border-bottom border-secondary d-flex align-items-center">
            <i class="bi bi-robot fs-3 text-primary me-2"></i>
            <span class="fs-5 fw-bold text-white tracking-wide">Bot Admin</span>
        </div>
        <ul class="nav flex-column mb-auto">
            <li class="nav-item"><a href="?p=dash" class="nav-link <?= $page=='dash'?'active':'' ?>"><i class="bi bi-grid me-2"></i> Dashboard</a></li>
            <li class="nav-item"><a href="?p=cats" class="nav-link <?= $page=='cats'?'active':'' ?>"><i class="bi bi-tags me-2"></i> Categories</a></li>
            <li class="nav-item"><a href="?p=prods" class="nav-link <?= $page=='prods'?'active':'' ?>"><i class="bi bi-box-seam me-2"></i> Products</a></li>
            <li class="nav-item"><a href="?p=users" class="nav-link <?= $page=='users'?'active':'' ?>"><i class="bi bi-receipt me-2"></i> Orders</a></li>
            <li class="nav-item"><a href="?p=settings" class="nav-link <?= $page=='settings'?'active':'' ?>"><i class="bi bi-gear me-2"></i> Settings</a></li>
        </ul>
        <div class="mt-auto px-3 border-top border-secondary pt-3">
            <a href="?logout=1" class="btn btn-outline-light w-100 fw-bold border-0 text-start"><i class="bi bi-box-arrow-right me-2"></i> Logout</a>
        </div>
    </nav>

    <div class="main-content">
        <div class="top-navbar">
            <button class="btn btn-light d-md-none border-0" onclick="toggleSidebar()"><i class="bi bi-list fs-4"></i></button>
            <div class="d-none d-md-block fw-bold text-muted">
                <?php 
                $titles = ['dash'=>'Dashboard Overview', 'cats'=>'Category Management', 'prods'=>'Product Management', 'users'=>'Transaction History', 'settings'=>'System Configuration'];
                echo $titles[$page] ?? 'Dashboard'; 
                ?>
            </div>
            <div class="d-flex align-items-center bg-light rounded-pill px-2 py-1 border">
                <img src="https://ui-avatars.com/api/?name=Admin&background=0d6efd&color=fff&rounded=true" width="30" height="30" alt="Admin Avatar" class="me-2 rounded-circle">
                <span class="text-dark fw-bold small pe-2 d-none d-md-inline">System Admin</span>
            </div>
        </div>

        <?php if($page == 'dash'): 
            $t_users = count(db_all('users'));
            $t_orders = count(db_all('orders'));
            $t_rev = array_sum(array_map(function($o) { return (float)$o['amount']; }, db_where('orders', function($o) { return $o['status'] === 'completed' && $o['method'] === 'nagorikpay'; })));
        ?>
        <div class="row g-4">
            <div class="col-12 col-md-4">
                <div class="card p-4 h-100 bg-primary text-white border-0">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="small fw-bold text-uppercase mb-1 opacity-75">Total Users</p>
                            <h2 class="fw-bold mb-0"><?= $t_users ?></h2>
                        </div>
                        <div class="stat-icon bg-white bg-opacity-25 text-white"><i class="bi bi-people"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="card p-4 h-100 bg-success text-white border-0">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="small fw-bold text-uppercase mb-1 opacity-75">Total Orders</p>
                            <h2 class="fw-bold mb-0"><?= $t_orders ?></h2>
                        </div>
                        <div class="stat-icon bg-white bg-opacity-25 text-white"><i class="bi bi-cart-check"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="card p-4 h-100 bg-info text-white border-0">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="small fw-bold text-uppercase mb-1 opacity-75">Revenue</p>
                            <h2 class="fw-bold mb-0">৳<?= $t_rev?:'0' ?></h2>
                        </div>
                        <div class="stat-icon bg-white bg-opacity-25 text-white"><i class="bi bi-wallet2"></i></div>
                    </div>
                </div>
            </div>
        </div>
        
        <?php elseif($page == 'cats'): ?>
        <div class="card p-3 mb-4 border">
            <form id="catForm" class="d-flex flex-column flex-md-row gap-2" onsubmit="submitForm(event, 'add_category', 'catForm')">
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0"><i class="bi bi-tag"></i></span>
                    <input type="text" name="name" class="form-control bg-light border-start-0" placeholder="Enter new category name..." required>
                </div>
                <button class="btn btn-primary px-4 fw-bold text-nowrap btn-mobile-full border-0"><i class="bi bi-plus-lg me-1"></i> Create</button>
            </form>
        </div>
        <div class="table-responsive border">
            <table class="table align-middle">
                <thead><tr><th>ID</th><th>Category Name</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                <?php $cats = db_all('categories'); foreach($cats as $c): ?>
                <tr>
                    <td class="text-muted">#<?= $c['id'] ?></td>
                    <td class="fw-bold text-dark"><?= htmlspecialchars($c['name']) ?></td>
                    <td><span class="badge bg-success bg-opacity-10 text-success border border-success">Active</span></td>
                    <td class="text-end text-nowrap">
                        <button class="btn btn-sm btn-outline-primary fw-bold border-0" onclick="editCat(<?= $c['id'] ?>, '<?= htmlspecialchars($c['name'], ENT_QUOTES) ?>')"><i class="bi bi-pencil-square"></i></button>
                        <button class="btn btn-sm btn-outline-danger fw-bold border-0" onclick="delCat(<?= $c['id'] ?>)"><i class="bi bi-trash"></i></button>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php elseif($page == 'prods'): ?>
        <div class="card p-4 mb-4 border">
            <h6 class="text-primary fw-bold text-uppercase mb-3"><i class="bi bi-cloud-upload me-2"></i> Deploy New Product</h6>
            <form id="prodForm" onsubmit="submitUpload(event, 'add_product', 'prodForm')">
                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label text-muted small fw-bold">Product Name</label>
                        <input type="text" name="name" class="form-control bg-light border" required>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label text-muted small fw-bold">Category</label>
                        <select name="category_id" class="form-select bg-light border" required><option value="">Choose category...</option>
                            <?php $cats = db_all('categories'); foreach($cats as $c): echo "<option value='{$c['id']}'>{$c['name']}</option>"; endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label text-muted small fw-bold">Price (BDT)</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0">৳</span>
                            <input type="number" step="0.01" name="price" class="form-control bg-light border-start-0" required>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label text-muted small fw-bold">Price (Coins)</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0"><i class="bi bi-coin text-warning"></i></span>
                            <input type="number" name="coin_price" class="form-control bg-light border-start-0" required>
                        </div>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label text-muted small fw-bold">Description</label>
                    <textarea name="description" class="form-control bg-light border" rows="3" required></textarea>
                </div>
                
                <div class="row g-3 mb-4">
                    <div class="col-12 col-md-6">
                        <label class="form-label text-muted small fw-bold"><i class="bi bi-image me-1"></i> Display Image (Optional)</label>
                        <input type="file" name="image" class="form-control bg-light border" accept="image/*">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label text-muted small fw-bold"><i class="bi bi-file-earmark-zip me-1"></i> Deliverable File (Required)</label>
                        <input type="file" name="file" class="form-control bg-light border" required>
                    </div>
                </div>
                
                <div class="progress mb-3 d-none bg-light border" id="progressContainer_prodForm" style="height: 30px; border-radius: 8px;">
                    <div id="progressBar_prodForm" class="progress-bar progress-bar-striped progress-bar-animated bg-primary fw-bold" role="progressbar" style="width: 0%;">0%</div>
                </div>

                <button type="submit" class="btn btn-primary btn-lg w-100 fw-bold border-0"><i class="bi bi-upload me-2"></i>Publish Product</button>
            </form>
        </div>

        <div class="table-responsive border">
            <table class="table align-middle text-nowrap">
                <thead><tr><th>Product Name</th><th>Price (BDT)</th><th>Coins</th><th>Resource</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                <?php $prods = array_reverse(db_all('products')); foreach($prods as $p): ?>
                <tr>
                    <td class="fw-bold text-dark"><?= htmlspecialchars($p['name']) ?></td>
                    <td><span class="text-success fw-bold">৳<?= $p['price'] ?></span></td>
                    <td class="text-muted"><i class="bi bi-coin text-warning me-1"></i><?= $p['coin_price'] ?></td>
                    <td><?= $p['file_path'] ? '<a href="'.$p['file_path'].'" class="btn btn-sm btn-light border fw-bold text-primary" target="_blank"><i class="bi bi-download"></i></a>' : '<span class="text-muted">None</span>' ?></td>
                    <td class="text-end">
                        <button class="btn btn-sm btn-outline-primary fw-bold border-0" onclick='openEditProdModal(<?= htmlspecialchars(json_encode($p), ENT_QUOTES, 'UTF-8') ?>)'><i class="bi bi-pencil-square"></i></button>
                        <button class="btn btn-sm btn-outline-danger fw-bold border-0" onclick="delProd(<?= $p['id'] ?>)"><i class="bi bi-trash"></i></button>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="modal fade" id="editProductModal" tabindex="-1">
            <div class="modal-dialog modal-lg">
                <div class="modal-content border-0">
                    <div class="modal-header bg-light border-bottom-0">
                        <h5 class="modal-title fw-bold text-dark"><i class="bi bi-pencil-square me-2 text-primary"></i>Edit Product</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <form id="editProdForm" onsubmit="submitUpload(event, 'edit_product_full', 'editProdForm')">
                        <div class="modal-body">
                            <input type="hidden" name="id" id="ep_id">
                            <div class="row g-3 mb-3">
                                <div class="col-12 col-md-6">
                                    <label class="form-label text-muted small fw-bold">Product Name</label>
                                    <input type="text" name="name" id="ep_name" class="form-control bg-light border" required>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label text-muted small fw-bold">Category</label>
                                    <select name="category_id" id="ep_cat" class="form-select bg-light border" required>
                                        <?php $cats = db_all('categories'); foreach($cats as $c): echo "<option value='{$c['id']}'>{$c['name']}</option>"; endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-12 col-md-6">
                                    <label class="form-label text-muted small fw-bold">Price (BDT)</label>
                                    <input type="number" step="0.01" name="price" id="ep_price" class="form-control bg-light border" required>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label text-muted small fw-bold">Price (Coins)</label>
                                    <input type="number" name="coin_price" id="ep_coin" class="form-control bg-light border" required>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label text-muted small fw-bold">Description</label>
                                <textarea name="description" id="ep_desc" class="form-control bg-light border" rows="3" required></textarea>
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-12 col-md-6">
                                    <label class="form-label text-muted small fw-bold"><i class="bi bi-image me-1"></i> Replace Image (Leave empty to keep current)</label>
                                    <input type="file" name="image" class="form-control bg-light border" accept="image/*">
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label text-muted small fw-bold"><i class="bi bi-file-earmark-zip me-1"></i> Replace File (Leave empty to keep current)</label>
                                    <input type="file" name="file" class="form-control bg-light border">
                                </div>
                            </div>
                            <div class="progress mb-2 d-none bg-light border" id="progressContainer_editProdForm" style="height: 30px; border-radius: 8px;">
                                <div id="progressBar_editProdForm" class="progress-bar progress-bar-striped progress-bar-animated bg-primary fw-bold" role="progressbar" style="width: 0%;">0%</div>
                            </div>
                        </div>
                        <div class="modal-footer bg-light border-top-0">
                            <button type="button" class="btn btn-secondary border-0 fw-bold" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary border-0 fw-bold"><i class="bi bi-save me-2"></i>Save Changes</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <?php elseif($page == 'users'): ?>
        <div class="table-responsive border">
            <table class="table align-middle text-nowrap">
                <thead><tr><th>Transaction ID</th><th>User</th><th>Amount</th><th>Method</th><th>Status</th></tr></thead>
                <tbody>
                <?php 
                $ords = array_slice(array_reverse(db_all('orders')), 0, 50);
                $users_by_tg = [];
                foreach (db_all('users') as $u) $users_by_tg[(string)$u['telegram_id']] = $u;
                foreach ($ords as &$o) { $u = $users_by_tg[(string)$o['user_id']] ?? null; $o['first_name'] = $u['first_name'] ?? ''; $o['username'] = $u['username'] ?? ''; }
                unset($o);
                foreach($ords as $o): 
                    $display_name = $o['first_name'] ?: 'User';
                    $avatar = "https://ui-avatars.com/api/?name=" . urlencode($display_name) . "&background=random&color=fff&rounded=true";
                ?>
                <tr>
                    <td class="text-muted font-monospace small"><?= $o['trx_id'] ?></td>
                    <td>
                        <div class="d-flex align-items-center">
                            <img src="<?= $avatar ?>" width="32" height="32" class="me-2 rounded-circle border">
                            <div>
                                <div class="fw-bold text-dark"><?= htmlspecialchars($display_name) ?></div>
                                <div class="small text-muted"><?= $o['user_id'] ?></div>
                            </div>
                        </div>
                    </td>
                    <td class="fw-bold text-dark">৳<?= $o['amount'] ?></td>
                    <td><span class="badge bg-light text-dark border"><?= strtoupper($o['method']) ?></span></td>
                    <td>
                        <?php if($o['status'] == 'completed'): ?>
                            <span class="badge bg-success bg-opacity-10 text-success border border-success"><i class="bi bi-check-circle me-1"></i>COMPLETED</span>
                        <?php else: ?>
                            <span class="badge bg-warning bg-opacity-10 text-warning border border-warning"><i class="bi bi-clock-history me-1"></i>PENDING</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php elseif($page == 'settings'): ?>
        <form id="setForm" onsubmit="submitForm(event, 'save_settings', 'setForm')">
            <div class="row g-4">
                <div class="col-12 col-xl-6">
                    <div class="card p-4 h-100 border">
                        <h6 class="text-primary fw-bold text-uppercase mb-4"><i class="bi bi-telegram me-2"></i> Telegram Bot Integration</h6>
                        <div class="mb-3">
                            <label class="form-label text-muted small fw-bold">Telegram Bot Token</label>
                            <input type="text" name="settings[bot_token]" class="form-control bg-light border" value="<?= htmlspecialchars(get_set('bot_token')) ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-muted small fw-bold">Bot Username (Without @)</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light border-end-0">@</span>
                                <input type="text" name="settings[bot_username]" class="form-control bg-light border-start-0" value="<?= htmlspecialchars(get_set('bot_username')) ?>">
                            </div>
                        </div>
                        <div>
                            <label class="form-label text-muted small fw-bold">System Installation URL (Webhook Base)</label>
                            <input type="text" name="settings[bot_url]" class="form-control bg-light border" value="<?= htmlspecialchars(get_set('bot_url')) ?>">
                        </div>
                    </div>
                </div>
                
                <div class="col-12 col-xl-6">
                    <div class="card p-4 h-100 border">
                        <h6 class="text-success fw-bold text-uppercase mb-4"><i class="bi bi-credit-card me-2"></i> Payment Gateway (NagorikPay)</h6>
                        <div class="mb-3">
                            <label class="form-label text-muted small fw-bold">API Base Endpoint</label>
                            <input type="text" name="settings[nagorik_url]" class="form-control bg-light border" value="<?= htmlspecialchars(get_set('nagorik_url')) ?>">
                        </div>
                        <div>
                            <label class="form-label text-muted small fw-bold">API Secret Key</label>
                            <input type="password" name="settings[nagorik_key]" class="form-control bg-light border" value="<?= htmlspecialchars(get_set('nagorik_key')) ?>">
                        </div>
                    </div>
                </div>

                <div class="col-12">
                    <div class="card p-4 border">
                        <h6 class="text-info fw-bold text-uppercase mb-4"><i class="bi bi-cpu me-2"></i> Artificial Intelligence Engine</h6>
                        <div class="row g-3">
                            <div class="col-12 col-md-4">
                                <label class="form-label text-muted small fw-bold">AI Chat Engine</label>
                                <select name="settings[ai_enabled]" class="form-select bg-light border">
                                    <option value="1" <?= get_set('ai_enabled')=='1'?'selected':'' ?>>Online (Active)</option>
                                    <option value="0" <?= get_set('ai_enabled')=='0'?'selected':'' ?>>Offline (Disabled)</option>
                                </select>
                            </div>
                            <div class="col-12 col-md-8">
                                <label class="form-label text-muted small fw-bold">OpenRouter API Key</label>
                                <input type="password" name="settings[openrouter_key]" class="form-control bg-light border" value="<?= htmlspecialchars(get_set('openrouter_key')) ?>">
                            </div>
                        </div>
                        <div class="mt-3">
                            <label class="form-label text-muted small fw-bold">AI System Prompt Override</label>
                            <textarea name="settings[ai_prompt]" class="form-control bg-light border" rows="5"><?= htmlspecialchars(get_set('ai_prompt')) ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="mt-4 text-end">
                <button type="submit" class="btn btn-primary btn-lg px-5 fw-bold btn-mobile-full border-0"><i class="bi bi-save me-2"></i> Save Configuration</button>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('active');
    document.getElementById('sidebarOverlay').classList.toggle('active');
}

function submitForm(e, action, formId) {
    e.preventDefault();
    let fd = new FormData(document.getElementById(formId));
    fd.append('action', action);
    fetch('admin.php', { method: 'POST', body: fd }).then(r => r.text()).then(r => {
        if(r.trim() === 'OK') { location.reload(); } else { alert('System Error: ' + r); }
    });
}

function submitUpload(e, action, formId) {
    e.preventDefault();
    let form = document.getElementById(formId);
    let fd = new FormData(form);
    fd.append('action', action);
    
    let btn = form.querySelector('button[type="submit"]');
    let originalText = btn.innerHTML;
    let pContainer = document.getElementById('progressContainer_' + formId);
    let pBar = document.getElementById('progressBar_' + formId);
    
    btn.disabled = true;
    btn.innerHTML = '<i class="bi bi-arrow-repeat spin me-2"></i>Transmitting...';
    pContainer.classList.remove('d-none');
    pBar.style.width = '0%'; pBar.innerHTML = '0%';
    pBar.classList.remove('bg-danger'); pBar.classList.add('bg-primary');

    let xhr = new XMLHttpRequest();
    xhr.open('POST', 'admin.php', true);
    xhr.upload.onprogress = function(event) {
        if (event.lengthComputable) {
            let percentComplete = Math.round((event.loaded / event.total) * 100);
            pBar.style.width = percentComplete + '%'; pBar.innerHTML = percentComplete + '%';
            if (percentComplete === 100) pBar.innerHTML = 'Finalizing...';
        }
    };
    xhr.onload = function() {
        if (xhr.status === 200 && xhr.responseText.trim() === 'OK') {
            pBar.classList.remove('bg-primary'); pBar.classList.add('bg-success'); pBar.innerHTML = 'Success!';
            setTimeout(() => { location.reload(); }, 300);
        } else {
            pBar.classList.remove('bg-primary'); pBar.classList.add('bg-danger'); pBar.innerHTML = 'Error';
            alert('Upload Failed: ' + xhr.responseText);
            btn.disabled = false; btn.innerHTML = originalText;
        }
    };
    xhr.onerror = function() { alert('Network interruption.'); btn.disabled = false; btn.innerHTML = originalText; };
    xhr.send(fd);
}

// Edit & Delete Actions
function editCat(id, currentName) {
    let name = prompt("Enter new category name:", currentName);
    if(name && name !== currentName) {
        let fd = new FormData(); fd.append('id', id); fd.append('name', name); fd.append('action', 'edit_category');
        fetch('admin.php', {method:'POST', body:fd}).then(r=>r.text()).then(r=>{ if(r.trim()==='OK') location.reload(); else alert(r); });
    }
}
function delCat(id) {
    if(confirm("Are you sure you want to delete this category?")) {
        let fd = new FormData(); fd.append('id', id); fd.append('action', 'del_category');
        fetch('admin.php', {method:'POST', body:fd}).then(r=>r.text()).then(r=>{ if(r.trim()==='OK') location.reload(); else alert(r); });
    }
}

function openEditProdModal(p) {
    document.getElementById('ep_id').value = p.id;
    document.getElementById('ep_name').value = p.name;
    document.getElementById('ep_cat').value = p.category_id;
    document.getElementById('ep_price').value = p.price;
    document.getElementById('ep_coin').value = p.coin_price;
    document.getElementById('ep_desc').value = p.description;
    new bootstrap.Modal(document.getElementById('editProductModal')).show();
}

function delProd(id) {
    if(confirm("Permanently delete this product and its files?")) {
        let fd = new FormData(); fd.append('id', id); fd.append('action', 'del_product');
        fetch('admin.php', {method:'POST', body:fd}).then(r=>r.text()).then(r=>{ if(r.trim()==='OK') location.reload(); else alert(r); });
    }
}
</script>
</body>
</html>
