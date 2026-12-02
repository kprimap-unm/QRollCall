<?php
require 'db.php';
require 'theme.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$sessionToken = $_GET['t'] ?? '';
$timeBucket   = isset($_GET['w']) ? (int)$_GET['w'] : 0;
$urlSignature = $_GET['s'] ?? '';

$stmt = $pdo->prepare("
    SELECT s.*, cg.group_name, c.course_code, c.course_name, sem.semester_name
    FROM qrc_sessions s
    JOIN qrc_class_groups cg ON s.class_group_id = cg.id
    JOIN qrc_courses c ON cg.course_id = c.id
    JOIN qrc_semesters sem ON c.semester_id = sem.id
    WHERE s.session_token = ?
");
$stmt->execute([$sessionToken]);
$session = $stmt->fetch();

if (!$session || !verifyTimedSessionToken($sessionToken, $timeBucket, $urlSignature)) {
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head><?php renderThemeHead('QR Kedaluwarsa'); ?></head>
    <body>
    <nav class="navbar">
        <span class="navbar-brand">
            <img src="assets/JTIK-white.png" alt="JTIK UNM" class="navbar-logo">
            <div class="brand-text-group">
                <span class="brand-title">QRoll Call</span>
                <span class="brand-subtitle">Pencatatan Cepat Presensi Perkuliahan</span>
            </div>
        </span>
        <button type="button" id="themeToggleBtn" class="btn btn-nav btn-sm" onclick="toggleTheme()">🌙 Mode Malam</button>
    </nav>
    <div style="max-width:440px; margin:40px auto; padding:0 16px;">
        <div class="card" style="text-align:center;">
            <div style="font-size:44px; margin-bottom:8px;">⏳</div>
            <h3 style="color:var(--danger); margin:0 0 8px;">Kode QR Sudah Kedaluwarsa</h3>
            <p style="font-size:0.9rem; color:var(--text-muted); margin:0;">
                Tautan QR presensi ini sudah digantikan atau melewati batas waktu <strong>2 menit</strong>. Silakan pindai ulang kode QR terbaru yang ditampilkan oleh dosen di kelas.
            </p>
        </div>
    </div>
    <?php renderThemeToggleScript(); ?>
    </body>
    </html>
    <?php
    exit;
}

$deviceToken = $_COOKIE['qrc_student_device'] ?? null;
$knownStudent = null;
$recordedResult = null;
$error = '';

if ($deviceToken) {
    $devStmt = $pdo->prepare("
        SELECT st.student_id, st.full_name 
        FROM qrc_student_devices d
        JOIN qrc_students st ON d.student_id = st.student_id
        WHERE d.device_token = ?
    ");
    $devStmt->execute([$deviceToken]);
    $knownStudent = $devStmt->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'confirm_attendance') {
    $mode = $_POST['mode'] ?? '';

    if ($mode === 'returning' && $knownStudent) {
        $studentId = $knownStudent['student_id'];
        $fullName  = $knownStudent['full_name'];
        $activeDeviceToken = $deviceToken;

        setDeviceCookie($activeDeviceToken);
        $pdo->prepare("UPDATE qrc_student_devices SET last_seen = NOW() WHERE device_token = ?")
            ->execute([$activeDeviceToken]);

    } elseif ($mode === 'new') {
        $studentId = trim($_POST['student_id'] ?? '');
        $fullName  = trim($_POST['full_name'] ?? '');
        $signature = $_POST['signature_data'] ?? '';

        if (!$studentId || !$fullName || !$signature) {
            $error = "Data identitas atau tanda tangan belum lengkap. Silakan isi kembali formulir.";
        } else {
            $stuStmt = $pdo->prepare("
                INSERT INTO qrc_students (student_id, full_name, signature_data) 
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE full_name = VALUES(full_name), signature_data = VALUES(signature_data)
            ");
            $stuStmt->execute([$studentId, $fullName, $signature]);

            $activeDeviceToken = bin2hex(random_bytes(32));
            $userAgent = substr($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown', 0, 250);
            $pdo->prepare("INSERT INTO qrc_student_devices (device_token, student_id, user_agent) VALUES (?, ?, ?)")
                ->execute([$activeDeviceToken, $studentId, $userAgent]);

            setDeviceCookie($activeDeviceToken);
        }
    } else {
        $error = "Permintaan konfirmasi tidak valid. Silakan coba lagi.";
    }

    if (!$error && !empty($studentId) && !empty($activeDeviceToken)) {
        $ins = $pdo->prepare("INSERT IGNORE INTO qrc_attendances (session_id, student_id, device_token) VALUES (?, ?, ?)");
        $ins->execute([$session['id'], $studentId, $activeDeviceToken]);

        $tsStmt = $pdo->prepare("SELECT recorded_at FROM qrc_attendances WHERE session_id = ? AND student_id = ?");
        $tsStmt->execute([$session['id'], $studentId]);
        $recordedAt = $tsStmt->fetchColumn() ?: date('Y-m-d H:i:s');

        $recordedResult = [
            'student_id'  => $studentId,
            'full_name'   => $fullName,
            'recorded_at' => $recordedAt,
            'is_new_log'  => ($ins->rowCount() > 0)
        ];
    }
}

$forceNewForm = isset($_GET['new_device']);
if ($forceNewForm) {
    $knownStudent = null;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <?php renderThemeHead('Presensi Mahasiswa'); ?>
    <script src="https://cdn.jsdelivr.net/npm/signature_pad@4.1.7/dist/signature_pad.umd.min.js"></script>
    <style>
        .attend-container { max-width: 460px; margin: 20px auto; padding: 0 16px; }
        .session-banner {
            background: var(--bg-subtle);
            border-left: 4px solid var(--brand-accent);
            padding: 14px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        canvas {
            border: 2px dashed var(--border-color);
            border-radius: 8px;
            width: 100%;
            height: 180px;
            touch-action: none;
            background: #FFFFFF;
        }
        dialog {
            border: 1px solid var(--border-color);
            border-radius: 14px;
            padding: 24px;
            max-width: 390px;
            width: 92%;
            background: var(--bg-surface);
            color: var(--text-main);
            box-shadow: 0 15px 35px rgba(0,0,0,0.35);
            text-align: center;
        }
        dialog::backdrop { background: rgba(9, 13, 22, 0.72); backdrop-filter: blur(2px); }
        .confirm-box {
            background: var(--bg-subtle);
            padding: 14px;
            border-radius: 8px;
            text-align: left;
            font-size: 0.92rem;
            margin: 16px 0;
            border: 1px solid var(--border-color);
        }
        .confirm-box div { margin-bottom: 6px; }
        .confirm-box div:last-child { margin-bottom: 0; }
    </style>
</head>
<body>

<nav class="navbar">
    <span class="navbar-brand">
        <img src="assets/JTIK-white.png" alt="JTIK UNM" class="navbar-logo">
        <div class="brand-text-group">
            <span class="brand-title">QRoll Call</span>
            <span class="brand-subtitle">Pencatatan Cepat Presensi Perkuliahan</span>
        </div>
    </span>
    <button type="button" id="themeToggleBtn" class="btn btn-nav btn-sm" onclick="toggleTheme()">🌙 Mode Malam</button>
</nav>

<div class="attend-container">
    <div class="card">
        <div class="session-banner">
            <div style="font-size:0.78rem; color:var(--brand-accent); font-weight:700; text-transform:uppercase;">
                <?= htmlspecialchars($session['semester_name']) ?>
            </div>
            <div style="font-weight:700; font-size:1.05rem; margin:2px 0;">
                [<?= htmlspecialchars($session['course_code']) ?>] <?= htmlspecialchars($session['course_name']) ?>
            </div>
            <div style="font-size:0.88rem; color:var(--text-muted);">
                Kelas <strong><?= htmlspecialchars($session['group_name']) ?></strong> &bull; <strong>Pertemuan Ke-<?= $session['week'] ?></strong><br>
                Materi: <?= htmlspecialchars($session['course_topic']) ?>
            </div>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-err"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if ($recordedResult): ?>
            <div style="text-align:center; padding: 16px 0;">
                <div style="font-size:48px; color:var(--success);">&#10004;</div>
                <h3 style="margin:8px 0; color:var(--success);">
                    <?= $recordedResult['is_new_log'] ? 'Presensi Berhasil Dicatat!' : 'Presensi Sudah Tercatat Sebelumnya' ?>
                </h3>
                <div class="confirm-box">
                    <div><strong>NIM:</strong> <?= htmlspecialchars($recordedResult['student_id']) ?></div>
                    <div><strong>Nama:</strong> <?= htmlspecialchars($recordedResult['full_name']) ?></div>
                    <div><strong>Waktu Tercatat:</strong> <?= htmlspecialchars($recordedResult['recorded_at']) ?></div>
                </div>
                <p style="font-size:0.82rem; color:var(--text-muted);">
                    Perangkat Anda telah dikenali selama 1 tahun ke depan. Anda dapat menutup halaman ini.
                </p>
            </div>

        <?php elseif ($knownStudent): ?>
            <div style="text-align:center; padding: 10px 0;">
                <p style="color:var(--text-muted); font-size:0.9rem;">
                    Perangkat dikenali atas nama <strong><?= htmlspecialchars($knownStudent['full_name']) ?></strong> (<?= htmlspecialchars($knownStudent['student_id']) ?>).
                </p>
                <button type="button" class="btn btn-accent" style="width:100%; padding:11px;" onclick="document.getElementById('returningConfirmDialog').showModal()">
                    Buka Dialog Konfirmasi
                </button>
                <p style="margin-top:14px; font-size:0.82rem;">
                    Bukan Anda? <a href="attend.php?t=<?= urlencode($sessionToken) ?>&w=<?= $timeBucket ?>&s=<?= urlencode($urlSignature) ?>&new_device=1" style="color:var(--brand-accent); font-weight:600;">Daftarkan mahasiswa lain</a>
                </p>
            </div>

            <dialog id="returningConfirmDialog">
                <h3 style="margin:0 0 6px;">Konfirmasi Identitas Anda</h3>
                <p style="font-size:0.86rem; color:var(--text-muted); margin:0;">
                    Tekan tombol <strong>Konfirmasi</strong> di bawah untuk mencatat kehadiran Pertemuan Ke-<?= $session['week'] ?>.
                </p>
                <div class="confirm-box">
                    <div><strong>NIM:</strong> <?= htmlspecialchars($knownStudent['student_id']) ?></div>
                    <div><strong>Nama:</strong> <?= htmlspecialchars($knownStudent['full_name']) ?></div>
                    <div><strong>Mata Kuliah:</strong> <?= htmlspecialchars($session['course_code']) ?> (<?= htmlspecialchars($session['group_name']) ?>)</div>
                </div>
                <form method="POST" style="display:flex; gap:10px;">
                    <input type="hidden" name="action" value="confirm_attendance">
                    <input type="hidden" name="mode" value="returning">
                    <button type="button" class="btn btn-outline" style="flex:0.45;" onclick="document.getElementById('returningConfirmDialog').close()">Batal</button>
                    <button type="submit" class="btn btn-success" style="flex:1; padding:11px;">Konfirmasi</button>
                </form>
            </dialog>
            <script>
                document.getElementById('returningConfirmDialog').showModal();
            </script>

        <?php else: ?>
            <h3 class="card-title">Registrasi Perangkat Pertama Kali</h3>
            <p style="font-size:0.86rem; color:var(--text-muted); margin-top:-8px; margin-bottom:16px;">
                Isi identitas Anda satu kali pada perangkat ini. Anda akan diminta mengonfirmasi data sebelum presensi disimpan.
            </p>

            <form id="preCheckForm">
                <label>NIM (Nomor Induk Mahasiswa)</label>
                <input type="text" id="input_student_id" required placeholder="Contoh: 240209501012">

                <label>Nama Lengkap</label>
                <input type="text" id="input_full_name" required placeholder="Contoh: Muhammad Rifqi">

                <label>Tanda Tangan</label>
                <canvas id="sigCanvas"></canvas>

                <div style="display:flex; gap:10px; margin-top:14px;">
                    <button type="button" class="btn btn-outline" id="clearBtn" style="flex:0.4;">Hapus</button>
                    <button type="submit" class="btn btn-accent" style="flex:1; padding:11px;">Kirim Presensi</button>
                </div>
            </form>

            <dialog id="newConfirmDialog">
                <h3 style="margin:0 0 6px;">Konfirmasi Identitas Anda</h3>
                <p style="font-size:0.86rem; color:var(--text-muted); margin:0;">
                    Pastikan NIM dan Nama Anda sudah benar sebelum presensi dicatat.
                </p>
                <div class="confirm-box">
                    <div><strong>NIM:</strong> <span id="preview_id"></span></div>
                    <div><strong>Nama:</strong> <span id="preview_name"></span></div>
                    <div><strong>Mata Kuliah:</strong> <?= htmlspecialchars($session['course_code']) ?> (Pertemuan Ke-<?= $session['week'] ?>)</div>
                </div>
                <form method="POST" style="display:flex; gap:10px;">
                    <input type="hidden" name="action" value="confirm_attendance">
                    <input type="hidden" name="mode" value="new">
                    <input type="hidden" name="student_id" id="final_student_id">
                    <input type="hidden" name="full_name" id="final_full_name">
                    <input type="hidden" name="signature_data" id="final_signature_data">

                    <button type="button" class="btn btn-outline" style="flex:0.45;" onclick="document.getElementById('newConfirmDialog').close()">Ubah</button>
                    <button type="submit" class="btn btn-success" style="flex:1; padding:11px;">Konfirmasi</button>
                </form>
            </dialog>

            <script>
                const canvas = document.getElementById('sigCanvas');
                const signaturePad = new SignaturePad(canvas, { penColor: '#0F2A4A' });

                function resizeCanvas() {
                    const ratio = Math.max(window.devicePixelRatio || 1, 1);
                    canvas.width = canvas.offsetWidth * ratio;
                    canvas.height = canvas.offsetHeight * ratio;
                    canvas.getContext("2d").scale(ratio, ratio);
                    signaturePad.clear();
                }
                window.addEventListener("resize", resizeCanvas);
                resizeCanvas();

                document.getElementById('clearBtn').addEventListener('click', () => signaturePad.clear());

                document.getElementById('preCheckForm').addEventListener('submit', (e) => {
                    e.preventDefault();
                    const sid = document.getElementById('input_student_id').value.trim();
                    const fname = document.getElementById('input_full_name').value.trim();

                    if (!sid || !fname) {
                        alert("Harap masukkan NIM dan Nama Lengkap Anda.");
                        return;
                    }
                    if (signaturePad.isEmpty()) {
                        alert("Harap bubuhkan tanda tangan Anda sebelum mengirim.");
                        return;
                    }

                    const sigData = signaturePad.toDataURL('image/png');

                    document.getElementById('preview_id').textContent = sid;
                    document.getElementById('preview_name').textContent = fname;
                    document.getElementById('final_student_id').value = sid;
                    document.getElementById('final_full_name').value = fname;
                    document.getElementById('final_signature_data').value = sigData;

                    document.getElementById('newConfirmDialog').showModal();
                });
            </script>
        <?php endif; ?>
    </div>
</div>

<?php renderThemeToggleScript(); ?>
</body>
</html>