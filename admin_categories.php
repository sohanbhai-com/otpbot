<?php
// categories.php - Manage Categories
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

// Auto-update column length to support long SVG URLs (If not already done)
try {
    $pdo->exec("ALTER TABLE categories MODIFY icon VARCHAR(500)");
} catch(Exception $e) {}

// Handle Add Category
if (isset($_POST['add_category'])) {
    $name = $_POST['name'];
    $icon = $_POST['icon'];
    
    $stmt = $pdo->prepare("INSERT INTO categories (name, icon, status) VALUES (?, ?, 1)");
    if ($stmt->execute([$name, $icon])) {
        $message = "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> Category added successfully!</div>";
    }
}

// Handle Edit Category
if (isset($_POST['edit_category'])) {
    $id = $_POST['cat_id'];
    $name = $_POST['name'];
    $icon = $_POST['icon'];
    
    $stmt = $pdo->prepare("UPDATE categories SET name = ?, icon = ? WHERE id = ?");
    if ($stmt->execute([$name, $icon, $id])) {
        $message = "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> Category updated successfully!</div>";
    }
}

// Handle Status Toggle (On/Off)
if (isset($_GET['toggle_id'])) {
    $id = $_GET['toggle_id'];
    $current_status = $_GET['status'];
    $new_status = ($current_status == 1) ? 0 : 1;
    
    $stmt = $pdo->prepare("UPDATE categories SET status = ? WHERE id = ?");
    $stmt->execute([$new_status, $id]);
    header("Location: admin_categories.php");
    exit;
}

// Handle Delete Category
if (isset($_GET['delete_id'])) {
    $id = $_GET['delete_id'];
    $stmt = $pdo->prepare("DELETE FROM categories WHERE id = ?");
    $stmt->execute([$id]);
    header("Location: admin_categories.php");
    exit;
}

// Fetch All Categories
$categories = $pdo->query("SELECT * FROM categories ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Categories</title>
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
</head>
<body>

<?php require __DIR__ . '/admin_nav.php'; ?>

<div class="main-content">
    <h3 class="fw-bold mb-4 text-dark"><i class="bi bi-tags-fill text-primary me-2"></i> Manage Categories</h3>
    <?= $message ?>

    <div class="row">
        <!-- Add Category Form -->
        <div class="col-xl-4 mb-4">
            <div class="custom-card border-top border-4 border-primary">
                <h5 class="fw-bold mb-3"><i class="bi bi-plus-circle-fill text-primary me-2"></i> New Category</h5>
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Category Name</label>
                        <input type="text" name="name" class="form-control" placeholder="e.g. Telegram / YouTube" required>
                    </div>
                    <div class="mb-4">
                        <label class="form-label text-muted small fw-bold">SVG or Image Link</label>
                        <input type="url" name="icon" class="form-control" placeholder="https://example.com/logo.svg" required>
                        <small class="text-muted d-block mt-1" style="font-size:12px;">এখানে SVG বা PNG লোগোর লিংক দিন।</small>
                    </div>
                    <button type="submit" name="add_category" class="btn btn-primary w-100 fw-bold"><i class="bi bi-save2-fill me-1"></i> Save Category</button>
                </form>
            </div>
        </div>

        <!-- Categories List -->
        <div class="col-xl-8">
            <div class="custom-card">
                <h5 class="fw-bold mb-3"><i class="bi bi-list-task text-primary me-2"></i> Existing Categories</h5>
                <div class="table-responsive">
                    <table class="table table-hover align-middle border mt-2">
                        <thead class="table-dark">
                            <tr>
                                <th class="rounded-start">Logo</th>
                                <th>Name</th>
                                <th>Status</th>
                                <th class="rounded-end text-end pe-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($categories) > 0): ?>
                                <?php foreach ($categories as $cat): ?>
                                    <tr>
                                        <td>
                                            <!-- SVG/Image Display with fallback to raw code -->
                                            <img src="<?= htmlspecialchars($cat['icon']) ?>" class="cat-icon-preview" onerror="this.style.display='none'; this.nextElementSibling.style.display='inline';">
                                            <span style="display:none; font-size:24px; color: #64748b;"><i class="bi bi-image"></i></span>
                                        </td>
                                        <td class="fw-bold text-dark"><?= htmlspecialchars($cat['name']) ?></td>
                                        <td>
                                            <?php if ($cat['status'] == 1): ?>
                                                <span class="badge-active">Active</span>
                                            <?php else: ?>
                                                <span class="badge-disabled">Disabled</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <div class="btn-group shadow-sm rounded-3">
                                                <!-- Edit Button -->
                                                <button class="btn btn-light border text-primary" data-bs-toggle="modal" data-bs-target="#editModal<?= $cat['id'] ?>" title="Edit">
                                                    <i class="bi bi-pencil-square"></i>
                                                </button>
                                                
                                                <!-- Toggle Status -->
                                                <a href="?toggle_id=<?= $cat['id'] ?>&status=<?= $cat['status'] ?>" class="btn btn-light border text-<?= $cat['status'] == 1 ? 'warning' : 'success' ?>" title="<?= $cat['status'] == 1 ? 'Turn Off' : 'Turn On' ?>">
                                                    <i class="bi bi-power"></i>
                                                </a>
                                                
                                                <!-- Delete Button -->
                                                <a href="?delete_id=<?= $cat['id'] ?>" class="btn btn-light border text-danger" onclick="return confirm('Are you sure you want to delete this category?');" title="Delete">
                                                    <i class="bi bi-trash"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>

                                    <!-- Edit Category Modal -->
                                    <div class="modal fade" id="editModal<?= $cat['id'] ?>" tabindex="-1">
                                      <div class="modal-dialog modal-dialog-centered">
                                        <div class="modal-content">
                                          <div class="modal-header">
                                            <h5 class="modal-title fw-bold">Edit Category</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                          </div>
                                          <form method="POST">
                                              <div class="modal-body p-4">
                                                  <input type="hidden" name="cat_id" value="<?= $cat['id'] ?>">
                                                  <div class="mb-3">
                                                      <label class="form-label text-muted small fw-bold">Category Name</label>
                                                      <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($cat['name']) ?>" required>
                                                  </div>
                                                  <div class="mb-3">
                                                      <label class="form-label text-muted small fw-bold">SVG or Image Link</label>
                                                      <input type="url" name="icon" class="form-control mb-3" value="<?= htmlspecialchars($cat['icon']) ?>" required>
                                                      
                                                      <div class="text-center p-3 bg-light rounded-4 border border-dashed">
                                                          <span class="d-block text-muted small mb-2 fw-medium">Current Logo Preview</span>
                                                          <img src="<?= htmlspecialchars($cat['icon']) ?>" style="height: 60px; object-fit: contain;" onerror="this.style.display='none'">
                                                      </div>
                                                  </div>
                                              </div>
                                              <div class="modal-footer border-0 pb-4 pe-4">
                                                  <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancel</button>
                                                  <button type="submit" name="edit_category" class="btn btn-primary rounded-3 px-4">Save Changes</button>
                                              </div>
                                          </form>
                                        </div>
                                      </div>
                                    </div>
                                    <!-- End Edit Modal -->

                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="4" class="text-center text-muted py-4">No categories found. Add one from the left.</td></tr>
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