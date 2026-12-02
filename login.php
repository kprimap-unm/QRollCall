<?php
require 'db.php';
require 'theme.php';

if (isset($_SESSION['lecturer_id'])) {
    header("Location: dashboard.php");
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare("SELECT * FROM qrc_lecturers WHERE username = ?");
    $stmt->execute([$username]);
    $lecturer = $stmt->fetch();

    if ($lecturer && password_verify($password, $lecturer['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['lecturer_id'] = $lecturer['id'];
        $_SESSION['lecturer_name'] = $lecturer['full_name'];
        header("Location: dashboard.php");
        exit;
    } else {
        $error = "Nama pengguna atau kata sandi salah.";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <?php renderThemeHead('Masuk Dosen'); ?>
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
    <button type="button" id="themeToggleBtn" class="btn btn-nav btn-sm" onclick="toggleTheme()">🌙 Mode Malam</button>
</nav>

<div class="auth-wrapper">
    <div class="card auth-card">
        <h2 class="card-title">Masuk Akun Dosen</h2>
        <?php if ($error): ?><div class="alert alert-err"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <form method="POST">
            <input type="text" name="username" required placeholder="Username">
            <input type="password" name="password" required placeholder="Password">
            <button type="submit" class="btn btn-accent" style="width:100%; padding:11px;">Masuk</button>
        </form>
        <p style="text-align:center; margin-top:16px; font-size:0.88rem; color:var(--text-muted);">
            Belum memiliki akun? <a href="register.php" style="color:var(--brand-accent); font-weight:600; text-decoration:none;">Daftar di sini</a>
        </p>
    </div>
</div>
<?php renderThemeToggleScript(); ?>
</body>
</html>