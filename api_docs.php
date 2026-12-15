<?php
// api_docs.php - API Documents (Coming Soon)
require 'config.php';
app_session_start();

if (!isset($is_installed) || !$is_installed) {
    header("Location: admin_install.php");
    exit;
}

if (!isset($_SESSION['user_chat_id'])) {
    header("Location: index.php");
    exit;
}

require_join($pdo, $_SESSION['user_chat_id']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>API Documents</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        body { background:#f8fafc; font-family:'Poppins',sans-serif; color:#1e293b; margin:0; }
        .soon-wrap { min-height:70vh; display:flex; align-items:center; justify-content:center; padding:20px; }
        .soon-card { background:#fff; border-radius:24px; padding:40px 28px; text-align:center; width:100%; max-width:380px;
                     box-shadow:0 10px 40px rgba(0,0,0,.06); border:1px solid #e2e8f0; }
        .soon-icon { width:84px; height:84px; border-radius:50%; margin:0 auto 18px; display:flex; align-items:center; justify-content:center;
                     background:linear-gradient(135deg,#4facfe,#6366f1); color:#fff; font-size:38px; }
        .soon-card h4 { font-weight:700; color:#111c44; margin-bottom:8px; }
        .soon-badge { display:inline-block; background:rgba(99,102,241,.1); color:#6366f1; font-weight:600; font-size:20px;
                      padding:8px 22px; border-radius:30px; }
    </style>
</head>
<body>
<div class="soon-wrap">
    <div class="soon-card">
        <div class="soon-icon"><i class="bi bi-code-square"></i></div>
        <h4>API Documents</h4>
        <span class="soon-badge">Coming Soon</span>
    </div>
</div>
<?php include 'bottom.php'; ?>
</body>
</html>
