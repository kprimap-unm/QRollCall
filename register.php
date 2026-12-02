<?php
require 'db.php';
require 'theme.php';

if (isset($_SESSION['lecturer_id'])) {
    header("Location: dashboard.php");
    exit;
}

define('INSTITUTION_ACCESS_CODE', 'NeAMY3ZV'); // Kosongkan '' untuk menonaktifkan kode akses

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName   = trim($_POST['full_name'] ?? '');
    $username   = trim($_POST['username'] ?? '');
    $password   = $_POST['password'] ?? '';
    $confirm    = $_POST['confirm_password'] ?? '';
    $accessCode = trim($_POST['access_code'] ?? '');

    if (INSTITUTION_ACCESS_CODE !== '' && $accessCode !== INSTITUTION_ACCESS_CODE) {
        $error = "Kode akses institusi tidak valid.";
    } elseif (!$fullName || !$username || !$password) {
        $error = "Semua kolom wajib diisi.";
    } elseif (strlen($password) < 8) {
        $error = "Kata sandi minimal 8 karakter.";
    } elseif ($password !== $confirm) {
        $error = "Konfirmasi kata sandi tidak cocok.";
    } else {
        $check = $pdo->prepare("SELECT id FROM qrc_lecturers WHERE username = ?");
        $check->execute([$username]);
        if ($check->fetch()) {
            $error = "Nama pengguna sudah digunakan. Silakan pilih yang lain.";
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $ins = $pdo->prepare("INSERT INTO qrc_lecturers (username, password_hash, full_name) VALUES (?, ?, ?)");
            $ins->execute([$username, $hash, $fullName]);
            $success = "Akun berhasil dibuat! Silakan masuk menggunakan akun Anda.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <?php renderThemeHead('Pendaftaran Dosen'); ?>
    <style>
        .auth-wrapper { min-height: calc(100vh - 64px); display: flex; align-items: center; justify-content: center; padding: 20px; }
        .auth-card { width: 100%; max-width: 420px; }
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
        <h2 class="card-title">Pendaftaran Akun Dosen</h2>
        <?php if ($error): ?><div class="alert alert-err"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-ok"><?= htmlspecialchars($success) ?></div>
            <a href="login.php" class="btn btn-primary" style="width:100%;">Lanjut ke Halaman Masuk &rarr;</a>
        <?php else: ?>
            <form method="POST">
                <label>Nama Lengkap & Gelar Akademik</label>
                <input type="text" name="full_name" required placeholder="Nama Lengkap & Gelar Akademik">
                <label>Nama Pengguna (Username)</label>
                <input type="text" name="username" required placeholder="Username">
                <label>Kata Sandi (minimal 8 karakter)</label>
                <input type="password" name="password" required minlength="8">
                <label>Konfirmasi Kata Sandi</label>
                <input type="password" name="confirm_password" required minlength="8">
                <?php if (INSTITUTION_ACCESS_CODE !== ''): ?>
                    <label>Kode Akses Institusi</label>
                    <input type="text" name="access_code" required placeholder="Masukkan kode jurusan">
                <?php endif; ?>
                <button type="submit" class="btn btn-accent" style="width:100%; padding:11px;">Buat Akun</button>
            </form>
            <p style="text-align:center; margin-top:16px; font-size:0.88rem; color:var(--text-muted);">
                Sudah terdaftar? <a href="login.php" style="color:var(--brand-accent); font-weight:600; text-decoration:none;">Masuk di sini</a>
            </p>
        <?php endif; ?>
    </div>
</div>
<?php renderThemeToggleScript(); ?>
</body>
</html>