<?php
require 'db.php';
require 'theme.php';

if (empty($_SESSION['lecturer_id'])) {
    header("Location: index.php");
    exit;
}

$lecturerId = $_SESSION['lecturer_id'];
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = $_POST['current_password'] ?? '';
    $newPass = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    $stmt = $pdo->prepare("SELECT password_hash FROM qrc_lecturers WHERE id = ?");
    $stmt->execute([$lecturerId]);
    $lecturer = $stmt->fetch();

    if (!$lecturer || !password_verify($current, $lecturer['password_hash'])) {
        $error = "Kata sandi saat ini tidak sesuai.";
    } elseif (strlen($newPass) < 8) {
        $error = "Kata sandi baru minimal 8 karakter.";
    } elseif ($newPass !== $confirm) {
        $error = "Konfirmasi kata sandi baru tidak cocok.";
    } else {
        $hash = password_hash($newPass, PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE qrc_lecturers SET password_hash = ? WHERE id = ?")->execute([$hash, $lecturerId]);
        $success = "Kata sandi berhasil diperbarui.";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <?php renderThemeHead('Ubah Kata Sandi'); ?>
    <style>
        .auth-wrapper { min-height: calc(100vh - 64px); display: flex; align-items: center; justify-content: center; padding: 20px; }
        .auth-card { width: 100%; max-width: 400px; }
    </style>
</head>
<body>
<nav class="navbar">
    <a href="index.php" class="navbar-brand">
        <img src="assets/JTIK-white.png" alt="JTIK UNM" class="navbar-logo">
        <div class="brand-text-group">
            <span class="brand-title">QRoll Call</span>
            <span class="brand-subtitle">Pencatatan Cepat Presensi Perkuliahan</span>
        </div>
    </a>
    <div class="nav-actions">
        <button type="button" id="themeToggleBtn" class="btn btn-nav btn-sm" onclick="toggleTheme()">🌙 Mode Malam</button>
        <a href="dashboard.php" class="btn btn-nav btn-sm">&larr; Dasbor</a>
    </div>
</nav>

<div class="auth-wrapper">
    <div class="card auth-card">
        <h2 class="card-title">Ubah Kata Sandi</h2>
        <?php if ($error): ?><div class="alert alert-err"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <?php if ($success): ?><div class="alert alert-ok"><?= htmlspecialchars($success) ?></div><?php endif; ?>
        <form method="POST">
            <label>Kata Sandi Saat Ini</label>
            <input type="password" name="current_password" required>
            <label>Kata Sandi Baru (minimal 8 karakter)</label>
            <input type="password" name="new_password" required minlength="8">
            <label>Konfirmasi Kata Sandi Baru</label>
            <input type="password" name="confirm_password" required minlength="8">
            <button type="submit" class="btn btn-primary" style="width:100%; padding:11px;">Simpan Kata Sandi</button>
        </form>
    </div>
</div>
<?php renderThemeToggleScript(); ?>
</body>
</html>