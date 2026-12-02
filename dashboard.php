<?php
require 'db.php';
require 'theme.php';

if (empty($_SESSION['lecturer_id'])) {
    header("Location: index.php");
    exit;
}

$lecturerId = (int)$_SESSION['lecturer_id'];

// Helper: cek apakah dosen memiliki akses ke class_group tertentu
function lecturerHasClassAccess(PDO $pdo, int $lecturerId, int $classGroupId): bool {
    $stmt = $pdo->prepare("SELECT 1 FROM qrc_lecturer_class_groups WHERE lecturer_id = ? AND class_group_id = ? LIMIT 1");
    $stmt->execute([$lecturerId, $classGroupId]);
    return (bool)$stmt->fetchColumn();
}

// Endpoint AJAX: ganti session_token di DB agar QR lama langsung hangus seketika
if (isset($_GET['ajax_refresh_qr'])) {
    header('Content-Type: application/json');
    $sid = (int)$_GET['ajax_refresh_qr'];
    $sStmt = $pdo->prepare("
        SELECT s.id
        FROM qrc_sessions s
        JOIN qrc_lecturer_class_groups lcg ON lcg.class_group_id = s.class_group_id
        WHERE s.id = ? AND lcg.lecturer_id = ?
    ");
    $sStmt->execute([$sid, $lecturerId]);
    $row = $sStmt->fetch();

    if ($row) {
        $newToken = bin2hex(random_bytes(16));
        $pdo->prepare("UPDATE qrc_sessions SET session_token = ? WHERE id = ?")
            ->execute([$newToken, $sid]);

        $now = time();
        echo json_encode([
            'url'       => generateTimedAttendUrl($newToken, $now),
            'remaining' => QR_REFRESH_SECONDS
        ]);
    } else {
        http_response_code(403);
        echo json_encode(['error' => 'Akses ditolak']);
    }
    exit;
}

$msg = $_GET['msg'] ?? '';
$err = '';
$activeSession = null;
$inspectSession = null;
$inspectAttendees = [];

$currentYear = (int)date('Y');
$allowedTerms = ['Ganjil', 'Genap'];
$allowedAcademicYears = [
    $currentYear . '/' . ($currentYear + 1),
    ($currentYear - 1) . '/' . $currentYear
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'add_semester') {
            $term = trim($_POST['semester_term'] ?? '');
            $acadYear = trim($_POST['academic_year'] ?? '');

            if (in_array($term, $allowedTerms, true) && in_array($acadYear, $allowedAcademicYears, true)) {
                $semName = $term . ' ' . $acadYear;

                // Cari semester kanonik berdasarkan nama (Semester + Tahun Akademik)
                $findSem = $pdo->prepare("SELECT id FROM qrc_semesters WHERE LOWER(TRIM(semester_name)) = LOWER(?) ORDER BY id ASC LIMIT 1");
                $findSem->execute([$semName]);
                $semId = $findSem->fetchColumn();

                if (!$semId) {
                    $stmt = $pdo->prepare("INSERT INTO qrc_semesters (lecturer_id, semester_name) VALUES (?, ?)");
                    $stmt->execute([$lecturerId, $semName]);
                    $semId = (int)$pdo->lastInsertId();
                }

                header("Location: dashboard.php?semester_id=$semId&msg=" . urlencode("Semester '$semName' siap digunakan."));
                exit;
            } else {
                $err = "Pilihan Semester atau Tahun Akademik tidak valid.";
            }
        } elseif ($action === 'add_course') {
            $semId = (int)$_POST['semester_id'];
            $code  = strtoupper(trim($_POST['course_code'] ?? ''));
            $name  = trim($_POST['course_name'] ?? '');

            if ($semId && $code && $name) {
                $semNameStmt = $pdo->prepare("SELECT semester_name FROM qrc_semesters WHERE id = ?");
                $semNameStmt->execute([$semId]);
                $semName = $semNameStmt->fetchColumn();

                if ($semName) {
                    // Cari apakah mata kuliah dengan kode sama sudah ada PADA SEMESTER YANG SAMA
                    $findCourse = $pdo->prepare("
                        SELECT c.id, c.semester_id
                        FROM qrc_courses c
                        JOIN qrc_semesters s ON c.semester_id = s.id
                        WHERE LOWER(TRIM(s.semester_name)) = LOWER(TRIM(?))
                          AND UPPER(TRIM(c.course_code)) = ?
                        ORDER BY c.id ASC LIMIT 1
                    ");
                    $findCourse->execute([$semName, $code]);
                    $existingCourse = $findCourse->fetch();

                    if ($existingCourse) {
                        $courseId = (int)$existingCourse['id'];
                        $targetSemId = (int)$existingCourse['semester_id'];
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO qrc_courses (semester_id, course_code, course_name) VALUES (?, ?, ?)");
                        $stmt->execute([$semId, $code, $name]);
                        $courseId = (int)$pdo->lastInsertId();
                        $targetSemId = $semId;
                    }

                    header("Location: dashboard.php?semester_id=$targetSemId&course_id=$courseId&msg=" . urlencode("Mata kuliah [$code] $name dipilih. Silakan tambahkan/pilih kelas."));
                    exit;
                }
            }
        } elseif ($action === 'add_group') {
            $semId     = (int)$_POST['semester_id'];
            $courseId  = (int)$_POST['course_id'];
            $groupName = strtoupper(trim($_POST['group_name'] ?? ''));

            if ($courseId && $groupName) {
                // Ambil metadata semester & kode MK dari courseId
                $metaStmt = $pdo->prepare("
                    SELECT s.semester_name, c.course_code
                    FROM qrc_courses c
                    JOIN qrc_semesters s ON c.semester_id = s.id
                    WHERE c.id = ?
                ");
                $metaStmt->execute([$courseId]);
                $meta = $metaStmt->fetch();

                if ($meta) {
                    // Cocokkan HANYA jika Semester SAMA + Kode MK SAMA + Nama Kelas SAMA
                    // Jika semester berbeda, otomatis dibuatkan record & daftar hadir terpisah
                    $findGroup = $pdo->prepare("
                        SELECT cg.id AS group_id, c.id AS course_id, s.id AS semester_id
                        FROM qrc_class_groups cg
                        JOIN qrc_courses c ON cg.course_id = c.id
                        JOIN qrc_semesters s ON c.semester_id = s.id
                        WHERE LOWER(TRIM(s.semester_name)) = LOWER(TRIM(?))
                          AND UPPER(TRIM(c.course_code)) = UPPER(TRIM(?))
                          AND UPPER(TRIM(cg.group_name)) = ?
                        ORDER BY cg.id ASC LIMIT 1
                    ");
                    $findGroup->execute([$meta['semester_name'], $meta['course_code'], $groupName]);
                    $sharedGroup = $findGroup->fetch();

                    if ($sharedGroup) {
                        $groupId     = (int)$sharedGroup['group_id'];
                        $targetCId   = (int)$sharedGroup['course_id'];
                        $targetSemId = (int)$sharedGroup['semester_id'];
                        $notice      = "Kelas '$groupName' ({$meta['semester_name']}) terhubung ke data yang sudah terdaftar — riwayat pertemuan & presensi dilanjutkan otomatis.";
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO qrc_class_groups (course_id, group_name) VALUES (?, ?)");
                        $stmt->execute([$courseId, $groupName]);
                        $groupId     = (int)$pdo->lastInsertId();
                        $targetCId   = $courseId;
                        $targetSemId = $semId;
                        $notice      = "Kelas '$groupName' ({$meta['semester_name']}) berhasil ditambahkan ke daftar Anda.";
                    }

                    // Daftarkan kelas ini ke daftar pribadi dosen yang sedang login
                    $pdo->prepare("INSERT IGNORE INTO qrc_lecturer_class_groups (lecturer_id, class_group_id) VALUES (?, ?)")
                        ->execute([$lecturerId, $groupId]);

                    header("Location: dashboard.php?semester_id=$targetSemId&course_id=$targetCId&group_id=$groupId&msg=" . urlencode($notice));
                    exit;
                }
            }
        } elseif ($action === 'generate_session') {
            $semId    = (int)$_POST['semester_id'];
            $courseId = (int)$_POST['course_id'];
            $groupId  = (int)$_POST['class_group_id'];
            $week     = (int)$_POST['week'];
            $topic    = trim($_POST['course_topic'] ?? '');

            if ($groupId && $week >= 1 && $week <= 16 && $topic) {
                if (!lecturerHasClassAccess($pdo, $lecturerId, $groupId)) {
                    $err = "Anda tidak terdaftar pada kelas tersebut.";
                } else {
                    $check = $pdo->prepare("SELECT id FROM qrc_sessions WHERE class_group_id = ? AND week = ?");
                    $check->execute([$groupId, $week]);
                    $existing = $check->fetch();

                    $freshToken = bin2hex(random_bytes(16));

                    if ($existing) {
                        $pdo->prepare("UPDATE qrc_sessions SET course_topic = ?, session_token = ? WHERE id = ?")
                            ->execute([$topic, $freshToken, $existing['id']]);
                        $sessionId = $existing['id'];
                    } else {
                        $ins = $pdo->prepare("INSERT INTO qrc_sessions (class_group_id, week, course_topic, session_token) VALUES (?, ?, ?, ?)");
                        $ins->execute([$groupId, $week, $topic, $freshToken]);
                        $sessionId = $pdo->lastInsertId();
                    }

                    header("Location: dashboard.php?semester_id=$semId&course_id=$courseId&group_id=$groupId&session_id=$sessionId");
                    exit;
                }
            }
        }
    } catch (PDOException $e) {
        $err = ($e->getCode() == 23000) ? "Data tersebut sudah terdaftar sebelumnya." : "Kesalahan basis data: " . $e->getMessage();
    }
}

// 1. Daftar Semester milik dosen (dari kelas terdaftar + semester yang baru dipilih)
$requestedSemId = isset($_GET['semester_id']) ? (int)$_GET['semester_id'] : 0;
$semStmt = $pdo->prepare("
    SELECT DISTINCT s.id, s.semester_name
    FROM qrc_semesters s
    LEFT JOIN qrc_courses c ON c.semester_id = s.id
    LEFT JOIN qrc_class_groups cg ON cg.course_id = c.id
    LEFT JOIN qrc_lecturer_class_groups lcg ON lcg.class_group_id = cg.id
    WHERE lcg.lecturer_id = ? OR s.lecturer_id = ? OR s.id = ?
    ORDER BY s.id DESC
");
$semStmt->execute([$lecturerId, $lecturerId, $requestedSemId]);
$semesters = $semStmt->fetchAll();

$selectedSemesterId = $requestedSemId ?: ($semesters[0]['id'] ?? 0);

// 2. Daftar Mata Kuliah milik dosen pada semester terpilih
$courses = [];
$selectedCourse = null;
$requestedCourseId = isset($_GET['course_id']) ? (int)$_GET['course_id'] : 0;

if ($selectedSemesterId) {
    $cStmt = $pdo->prepare("
        SELECT DISTINCT c.*
        FROM qrc_courses c
        LEFT JOIN qrc_class_groups cg ON cg.course_id = c.id
        LEFT JOIN qrc_lecturer_class_groups lcg ON lcg.class_group_id = cg.id
        WHERE c.semester_id = ?
          AND (lcg.lecturer_id = ? OR c.id = ?)
        ORDER BY c.course_code ASC
    ");
    $cStmt->execute([$selectedSemesterId, $lecturerId, $requestedCourseId]);
    $courses = $cStmt->fetchAll();
}
$selectedCourseId = $requestedCourseId ?: ($courses[0]['id'] ?? 0);
foreach ($courses as $c) {
    if ($c['id'] == $selectedCourseId) {
        $selectedCourse = $c;
        break;
    }
}

// 3. Daftar Kelas milik dosen pada mata kuliah & semester terpilih
$classGroups = [];
$selectedGroup = null;
$requestedGroupId = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;

if ($selectedCourseId) {
    $gStmt = $pdo->prepare("
        SELECT cg.*
        FROM qrc_class_groups cg
        JOIN qrc_lecturer_class_groups lcg ON lcg.class_group_id = cg.id
        WHERE cg.course_id = ? AND lcg.lecturer_id = ?
        ORDER BY cg.group_name ASC
    ");
    $gStmt->execute([$selectedCourseId, $lecturerId]);
    $classGroups = $gStmt->fetchAll();
}
$selectedGroupId = $requestedGroupId ?: ($classGroups[0]['id'] ?? 0);
foreach ($classGroups as $cg) {
    if ($cg['id'] == $selectedGroupId) {
        $selectedGroup = $cg;
        break;
    }
}

// 4. Riwayat pertemuan bersama pada kelas & semester terpilih
$groupSessions = [];
$recordedWeeksMap = [];
$maxRecordedWeek = 0;

if ($selectedGroupId && $selectedGroup) {
    $gsStmt = $pdo->prepare("
        SELECT s.id AS session_id, s.week, s.course_topic, s.session_token, COUNT(a.id) AS present_count
        FROM qrc_sessions s
        LEFT JOIN qrc_attendances a ON a.session_id = s.id
        WHERE s.class_group_id = ?
        GROUP BY s.id
        ORDER BY s.week ASC
    ");
    $gsStmt->execute([$selectedGroupId]);
    $groupSessions = $gsStmt->fetchAll();

    foreach ($groupSessions as $gs) {
        $wk = (int)$gs['week'];
        if ($wk > $maxRecordedWeek) {
            $maxRecordedWeek = $wk;
        }
        $recordedWeeksMap[$wk] = [
            'topic'         => $gs['course_topic'],
            'present_count' => (int)$gs['present_count']
        ];
    }
}

// Otomatis pilih 1 minggu setelah minggu tertinggi yang sudah tercatat (maksimal 16)
$defaultNextWeek = ($maxRecordedWeek > 0) ? min(16, $maxRecordedWeek + 1) : 1;

if (isset($_GET['session_id'])) {
    $sStmt = $pdo->prepare("
        SELECT s.*, cg.group_name, c.course_code, c.course_name, sem.semester_name
        FROM qrc_sessions s
        JOIN qrc_class_groups cg ON s.class_group_id = cg.id
        JOIN qrc_courses c ON cg.course_id = c.id
        JOIN qrc_semesters sem ON c.semester_id = sem.id
        JOIN qrc_lecturer_class_groups lcg ON lcg.class_group_id = cg.id
        WHERE s.id = ? AND lcg.lecturer_id = ?
    ");
    $sStmt->execute([(int)$_GET['session_id'], $lecturerId]);
    $activeSession = $sStmt->fetch();

    if ($activeSession) {
        $freshOpenToken = bin2hex(random_bytes(16));
        $pdo->prepare("UPDATE qrc_sessions SET session_token = ? WHERE id = ?")
            ->execute([$freshOpenToken, $activeSession['id']]);
        $activeSession['session_token'] = $freshOpenToken;
    }
}

if (isset($_GET['view_list_id'])) {
    $vStmt = $pdo->prepare("
        SELECT s.*, cg.group_name, c.course_code, c.course_name, sem.semester_name
        FROM qrc_sessions s
        JOIN qrc_class_groups cg ON s.class_group_id = cg.id
        JOIN qrc_courses c ON cg.course_id = c.id
        JOIN qrc_semesters sem ON c.semester_id = sem.id
        JOIN qrc_lecturer_class_groups lcg ON lcg.class_group_id = cg.id
        WHERE s.id = ? AND lcg.lecturer_id = ?
    ");
    $vStmt->execute([(int)$_GET['view_list_id'], $lecturerId]);
    $inspectSession = $vStmt->fetch();

    if ($inspectSession) {
        $attListStmt = $pdo->prepare("
            SELECT st.student_id, st.full_name, st.signature_data, a.recorded_at
            FROM qrc_attendances a
            JOIN qrc_students st ON a.student_id = st.student_id
            WHERE a.session_id = ?
            ORDER BY a.recorded_at ASC
        ");
        $attListStmt->execute([$inspectSession['id']]);
        $inspectAttendees = $attListStmt->fetchAll();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <?php renderThemeHead('Dasbor Dosen'); ?>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <style>
        .grid-main { display: grid; grid-template-columns: 0.85fr 1.15fr; gap: 20px; align-items: start; }
        .input-group-right { display: flex; gap: 8px; align-items: stretch; margin-bottom: 14px; }
        .input-group-right select { margin-bottom: 0; flex: 1; }
        .input-group-right .btn { white-space: nowrap; padding: 0 14px; }

        .scrollable-table {
            max-height: 360px;
            overflow-y: auto;
            border: 1px solid var(--border-color);
            border-radius: 8px;
        }
        .scrollable-table thead th {
            position: sticky;
            top: 0;
            z-index: 2;
            background: var(--bg-subtle);
        }

        dialog.modal {
            border: 1px solid var(--border-color);
            border-radius: 14px;
            padding: 24px;
            max-width: 440px;
            width: 92%;
            background: var(--bg-surface);
            color: var(--text-main);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.35);
        }
        dialog.modal-wide { max-width: 680px; }

        .warn-highlight-box {
            background: rgba(245, 158, 11, 0.12);
            border: 1px solid rgba(245, 158, 11, 0.45);
            border-left: 5px solid #D97706;
            border-radius: 10px;
            padding: 14px 16px;
            margin: 14px 0 18px;
        }
        .warn-week-badge {
            display: inline-block;
            background: #D97706;
            color: #FFFFFF;
            font-weight: 700;
            font-size: 0.95rem;
            padding: 4px 12px;
            border-radius: 999px;
            margin-bottom: 8px;
        }

        /* Large 2-Column Projector QR Modal */
        dialog.modal-qr {
            max-width: 1320px;
            width: 96vw;
            padding: 24px 28px;
            margin: auto;
        }
        .qr-modal-grid {
            display: grid;
            grid-template-columns: 1fr auto;
            gap: 32px;
            align-items: start;
        }
        .qr-left-panel {
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            gap: 16px;
            text-align: left;
        }
        .qr-meta-box {
            background: var(--bg-subtle);
            border: 1px solid var(--border-color);
            border-left: 5px solid var(--brand-accent);
            border-radius: 12px;
            padding: 20px 22px;
        }
        .qr-meta-item {
            margin-bottom: 14px;
        }
        .qr-meta-item:last-child {
            margin-bottom: 0;
        }
        .qr-meta-label {
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: var(--text-muted);
            margin-bottom: 3px;
        }
        .qr-meta-value {
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--text-main);
            line-height: 1.3;
        }
        .qr-url-box {
            background: var(--bg-subtle);
            border: 1px solid var(--border-color);
            border-radius: 10px;
            padding: 14px 16px;
        }
        .qr-controls-row {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .qr-right-panel {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }
        .qr-frame-xl {
            background: #FFFFFF;
            padding: 20px;
            border-radius: 16px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 20px rgba(0,0,0,0.12);
        }
        .qr-frame-xl canvas,
        .qr-frame-xl img {
            width: 750px !important;
            height: 750px !important;
            max-width: 74vh;
            max-height: 74vh;
            display: block;
        }

        dialog.modal::backdrop {
            background: rgba(9, 13, 22, 0.78);
            backdrop-filter: blur(3px);
        }
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 16px;
            padding-bottom: 10px;
            border-bottom: 1px solid var(--border-color);
        }
        .modal-header h3 { margin: 0; font-size: 1.15rem; }
        .close-x {
            background: transparent;
            border: none;
            color: var(--text-muted);
            font-size: 1.5rem;
            line-height: 1;
            cursor: pointer;
            padding: 2px 6px;
        }
        .close-x:hover { color: var(--text-main); }

        .copy-feedback {
            font-size: 0.85rem;
            color: var(--success);
            font-weight: 600;
            min-height: 20px;
        }
        .sig-thumb {
            height: 30px;
            background: #FFFFFF;
            border: 1px solid var(--border-color);
            border-radius: 4px;
            padding: 2px 4px;
        }
        @media (max-width: 1120px) {
            .qr-modal-grid { grid-template-columns: 1fr; }
            .qr-frame-xl canvas,
            .qr-frame-xl img { width: min(750px, 82vw) !important; height: min(750px, 82vw) !important; }
        }
        @media (max-width: 860px) { .grid-main { grid-template-columns: 1fr; } }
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
        <span style="font-size:0.85rem; opacity:0.9;">👋 <?= htmlspecialchars($_SESSION['lecturer_name']) ?></span>
        <button type="button" id="themeToggleBtn" class="btn btn-nav btn-sm" onclick="toggleTheme()">🌙 Mode Malam</button>
        <a href="change_password.php" class="btn btn-nav btn-sm">Kata Sandi</a>
        <a href="logout.php" class="btn btn-accent btn-sm">Keluar</a>
    </div>
</nav>

<div class="container">
    <?php if ($msg): ?><div class="alert alert-ok"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert-err"><?= htmlspecialchars($err) ?></div><?php endif; ?>

    <!-- 1. FILTER SEMESTER AKADEMIK -->
    <div class="card" style="padding: 18px 24px;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px; flex-wrap:wrap; gap:6px;">
            <label style="margin-bottom:0;">Semester Aktif</label>
            <span class="pill">Host Jaringan: <?= htmlspecialchars(getServerLanHost()) ?></span>
        </div>

        <div class="input-group-right" style="margin-bottom: 0;">
            <form method="GET" style="flex:1; margin:0;">
                <select name="semester_id" onchange="this.form.submit()" style="margin-bottom:0;">
                    <?php if (empty($semesters)): ?>
                        <option value="">-- Belum Ada Semester Terdaftar --</option>
                    <?php else: ?>
                        <?php foreach ($semesters as $sem): ?>
                            <option value="<?= $sem['id'] ?>" <?= $sem['id'] == $selectedSemesterId ? 'selected' : '' ?>>
                                <?= htmlspecialchars($sem['semester_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </form>
            <button type="button" class="btn btn-primary" onclick="document.getElementById('addSemesterModal').showModal()">+ Tambah Semester</button>
        </div>
    </div>

    <?php if ($selectedSemesterId): ?>
    <div class="grid-main">

        <!-- KARTU KIRI: BUAT QR PRESENSI MINGGUAN -->
        <div class="card">
            <h3 class="card-title">Buat QR Presensi Mingguan</h3>

            <label>Mata Kuliah</label>
            <div class="input-group-right">
                <form method="GET" style="flex:1; margin:0;">
                    <input type="hidden" name="semester_id" value="<?= $selectedSemesterId ?>">
                    <select name="course_id" onchange="this.form.submit()" <?= empty($courses) ? 'disabled' : '' ?>>
                        <?php if (empty($courses)): ?>
                            <option value="">-- Klik + Tambah untuk mendaftarkan mata kuliah --</option>
                        <?php else: ?>
                            <?php foreach ($courses as $c): ?>
                                <option value="<?= $c['id'] ?>" <?= $c['id'] == $selectedCourseId ? 'selected' : '' ?>>
                                    [<?= htmlspecialchars($c['course_code']) ?>] <?= htmlspecialchars($c['course_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </form>
                <button type="button" class="btn btn-primary" onclick="document.getElementById('addCourseModal').showModal()">+ Tambah</button>
            </div>

            <?php if (!empty($courses)): ?>
                <label>Kelas</label>
                <div class="input-group-right">
                    <form method="GET" style="flex:1; margin:0;">
                        <input type="hidden" name="semester_id" value="<?= $selectedSemesterId ?>">
                        <input type="hidden" name="course_id" value="<?= $selectedCourseId ?>">
                        <select name="group_id" onchange="this.form.submit()" <?= empty($classGroups) ? 'disabled' : '' ?>>
                            <?php if (empty($classGroups)): ?>
                                <option value="">-- Klik + Tambah untuk mendaftarkan kelas --</option>
                            <?php else: ?>
                                <?php foreach ($classGroups as $cg): ?>
                                    <option value="<?= $cg['id'] ?>" <?= $cg['id'] == $selectedGroupId ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($cg['group_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </form>
                    <button type="button" class="btn btn-primary" onclick="document.getElementById('addGroupModal').showModal()">+ Tambah</button>
                </div>
            <?php endif; ?>

            <?php if (!empty($classGroups)): ?>
                <form method="POST" id="generateSessionForm">
                    <input type="hidden" name="action" value="generate_session">
                    <input type="hidden" name="semester_id" value="<?= $selectedSemesterId ?>">
                    <input type="hidden" name="course_id" value="<?= $selectedCourseId ?>">
                    <input type="hidden" name="class_group_id" value="<?= $selectedGroupId ?>">

                    <label>Pertemuan Ke- (1 - 16)</label>
                    <select name="week" id="weekSelect" required>
                        <?php for ($w = 1; $w <= 16; $w++):
                            $isRecorded = isset($recordedWeeksMap[$w]);
                        ?>
                            <option value="<?= $w ?>" <?= $w === $defaultNextWeek ? 'selected' : '' ?>>
                                Pertemuan <?= $w ?><?= $isRecorded ? ' (Sudah tercatat)' : '' ?>
                            </option>
                        <?php endfor; ?>
                    </select>

                    <label>Topik / Materi Perkuliahan</label>
                    <input type="text" name="course_topic" id="courseTopicInput" required placeholder="Contoh: Pengenalan REST API & Autentikasi">

                    <button type="submit" class="btn btn-accent" style="width:100%; padding:11px;">
                        Tampilkan Kode QR Presensi
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <!-- KARTU KANAN: RINGKASAN KEHADIRAN PER MATA KULIAH & KELAS -->
        <div class="card">
            <?php if ($selectedCourse && $selectedGroup): ?>
                <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px; margin-bottom:16px; flex-wrap:wrap; border-bottom:1px solid var(--border-color); padding-bottom:14px;">
                    <div>
                        <div style="font-size:1.12rem; font-weight:700; line-height:1.3;">
                            <span class="pill pill-accent" style="vertical-align:middle; margin-right:6px;"><?= htmlspecialchars($selectedCourse['course_code']) ?></span>
                            <?= htmlspecialchars($selectedCourse['course_name']) ?>
                        </div>
                        <div style="font-size:0.9rem; color:var(--text-muted); margin-top:4px; font-weight:600;">
                            Kelas <?= htmlspecialchars($selectedGroup['group_name']) ?>
                        </div>
                    </div>
                    <div style="display:flex; gap:6px; flex-wrap:wrap;">
                        <a href="export.php?course_id=<?= $selectedCourseId ?>&group_id=<?= $selectedGroupId ?>" class="btn btn-success btn-sm">
                            📊 Excel (.xls)
                        </a>
                        <a href="export_pdf.php?course_id=<?= $selectedCourseId ?>&group_id=<?= $selectedGroupId ?>" target="_blank" class="btn btn-primary btn-sm">
                            📄 PDF (Tanda Tangan)
                        </a>
                    </div>
                </div>

                <?php if (empty($groupSessions)): ?>
                    <div style="padding: 36px 16px; text-align: center; color: var(--text-muted); font-size: 0.92rem; border: 1px dashed var(--border-color); border-radius: 8px;">
                        Belum ada sesi presensi yang dibuat untuk kelas <strong><?= htmlspecialchars($selectedGroup['group_name']) ?></strong>.<br>
                        Gunakan panel di sebelah kiri untuk membuat QR pertemuan 1–16.
                    </div>
                <?php else: ?>
                    <div class="table-wrap scrollable-table">
                        <table>
                            <thead>
                                <tr>
                                    <th style="width: 85px;">Pertemuan</th>
                                    <th>Topik Perkuliahan</th>
                                    <th style="width: 105px;">Hadir</th>
                                    <th style="width: 145px;">Daftar Hadir</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($groupSessions as $sess): ?>
                                <tr>
                                    <td><span class="pill"><?= (int)$sess['week'] ?></span></td>
                                    <td><?= htmlspecialchars($sess['course_topic']) ?></td>
                                    <td><strong><?= $sess['present_count'] ?></strong> mhs</td>
                                    <td>
                                        <a href="dashboard.php?semester_id=<?= $selectedSemesterId ?>&course_id=<?= $selectedCourseId ?>&group_id=<?= $selectedGroupId ?>&view_list_id=<?= $sess['session_id'] ?>" class="btn btn-outline btn-sm">
                                            👥 Lihat Daftar
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div style="padding: 40px 16px; text-align: center; color: var(--text-muted); font-size: 0.92rem;">
                    Pilih atau tambahkan <strong>Mata Kuliah</strong> dan <strong>Kelas</strong> di panel kiri untuk melihat rekap presensi mingguan.
                </div>
            <?php endif; ?>
        </div>

    </div>
    <?php endif; ?>
</div>

<!-- POPUP KONFIRMASI PERTEMUAN SUDAH TERCATAT -->
<dialog id="confirmOverwriteModal" class="modal" style="max-width: 470px;">
    <div class="modal-header">
        <h3>⚠️ Pertemuan Sudah Tercatat</h3>
        <button type="button" class="close-x" onclick="document.getElementById('confirmOverwriteModal').close()">&times;</button>
    </div>

    <p style="font-size:0.9rem; color:var(--text-muted); margin:0;">
        Anda memilih pertemuan yang sudah memiliki rekaman presensi pada mata kuliah &amp; kelas ini:
    </p>

    <div class="warn-highlight-box">
        <div class="warn-week-badge" id="warnWeekBadge">Pertemuan Ke-1</div>
        <div style="font-size:0.88rem; margin-bottom:4px;">
            <strong>Topik Sebelumnya:</strong> <span id="warnPrevTopic">-</span>
        </div>
        <div style="font-size:0.88rem;">
            <strong>Mahasiswa Tercatat:</strong> <span id="warnPrevCount">0</span> mahasiswa
        </div>
    </div>

    <p style="font-size:0.84rem; color:var(--text-muted); margin:0 0 16px;">
        Melanjutkan akan memperbarui topik perkuliahan dan membuat kode QR baru untuk pertemuan tersebut (data kehadiran mahasiswa sebelumnya tetap tersimpan).
    </p>

    <div style="display:flex; gap:10px; justify-content:flex-end;">
        <button type="button" class="btn btn-outline" onclick="document.getElementById('confirmOverwriteModal').close()">Batal</button>
        <button type="button" id="confirmOverwriteProceedBtn" class="btn btn-accent">Ya, Perbarui &amp; Tampilkan QR</button>
    </div>
</dialog>

<!-- POPUP 1: TAMBAH SEMESTER (2 DROPDOWN: SEMESTER & TAHUN AKADEMIK) -->
<dialog id="addSemesterModal" class="modal">
    <div class="modal-header">
        <h3>Tambah Semester Baru</h3>
        <button type="button" class="close-x" onclick="document.getElementById('addSemesterModal').close()">&times;</button>
    </div>
    <form method="POST">
        <input type="hidden" name="action" value="add_semester">

        <label>Semester</label>
        <select name="semester_term" required>
            <option value="Ganjil">Ganjil</option>
            <option value="Genap">Genap</option>
        </select>

        <label>Tahun Akademik</label>
        <select name="academic_year" required>
            <?php foreach ($allowedAcademicYears as $ay): ?>
                <option value="<?= htmlspecialchars($ay) ?>"><?= htmlspecialchars($ay) ?></option>
            <?php endforeach; ?>
        </select>

        <div style="display:flex; gap:10px; justify-content:flex-end; margin-top:8px;">
            <button type="button" class="btn btn-outline" onclick="document.getElementById('addSemesterModal').close()">Batal</button>
            <button type="submit" class="btn btn-accent">Simpan Semester</button>
        </div>
    </form>
</dialog>

<!-- POPUP 2: TAMBAH MATA KULIAH -->
<dialog id="addCourseModal" class="modal">
    <div class="modal-header">
        <h3>Tambah Mata Kuliah Baru</h3>
        <button type="button" class="close-x" onclick="document.getElementById('addCourseModal').close()">&times;</button>
    </div>
    <form method="POST">
        <input type="hidden" name="action" value="add_course">
        <input type="hidden" name="semester_id" value="<?= $selectedSemesterId ?>">
        <label>Kode Mata Kuliah</label>
        <input type="text" name="course_code" required placeholder="Contoh: MK104">
        <label>Nama Mata Kuliah</label>
        <input type="text" name="course_name" required placeholder="Contoh: Pemrograman Web">
        <div style="display:flex; gap:10px; justify-content:flex-end; margin-top:8px;">
            <button type="button" class="btn btn-outline" onclick="document.getElementById('addCourseModal').close()">Batal</button>
            <button type="submit" class="btn btn-accent">Simpan Mata Kuliah</button>
        </div>
    </form>
</dialog>

<!-- POPUP 3: TAMBAH KELAS -->
<dialog id="addGroupModal" class="modal">
    <div class="modal-header">
        <h3>Tambah Kelas Baru</h3>
        <button type="button" class="close-x" onclick="document.getElementById('addGroupModal').close()">&times;</button>
    </div>
    <form method="POST">
        <input type="hidden" name="action" value="add_group">
        <input type="hidden" name="semester_id" value="<?= $selectedSemesterId ?>">
        <input type="hidden" name="course_id" value="<?= $selectedCourseId ?>">
        <label>Nama Kelas</label>
        <input type="text" name="group_name" required placeholder="Contoh: PTIK-A">
        <div style="display:flex; gap:10px; justify-content:flex-end; margin-top:8px;">
            <button type="button" class="btn btn-outline" onclick="document.getElementById('addGroupModal').close()">Batal</button>
            <button type="submit" class="btn btn-accent">Simpan Kelas</button>
        </div>
    </form>
</dialog>

<!-- POPUP 4: KODE QR PRESENSI 2 SISI (PROYEKTOR JARAK JAUH >= 750PX) -->
<?php if ($activeSession):
    $now = time();
    $attendUrl = generateTimedAttendUrl($activeSession['session_token'], $now);
    $initialRemaining = QR_REFRESH_SECONDS;
?>
<dialog id="qrModal" class="modal modal-qr">
    <div class="modal-header">
        <h3>Pindai Kode QR Presensi Perkuliahan</h3>
        <button type="button" class="close-x" onclick="closeQrModal()">&times;</button>
    </div>

    <div class="qr-modal-grid">
        <!-- SISI KIRI (RATA ATAS): INFORMASI PERKULIAHAN, TAUTAN, & BARIS KONTROL -->
        <div class="qr-left-panel">
            <div class="qr-meta-box">
                <div class="qr-meta-item">
                    <div class="qr-meta-label">Semester</div>
                    <div>
                        <span class="pill pill-accent" style="font-size:0.95rem; padding:5px 14px;">
                            <?= htmlspecialchars($activeSession['semester_name']) ?>
                        </span>
                    </div>
                </div>

                <div class="qr-meta-item">
                    <div class="qr-meta-label">Mata Kuliah</div>
                    <div class="qr-meta-value" style="font-size:1.5rem;">
                        [<?= htmlspecialchars($activeSession['course_code']) ?>] <?= htmlspecialchars($activeSession['course_name']) ?>
                    </div>
                </div>

                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:14px; margin-bottom:14px;">
                    <div class="qr-meta-item" style="margin-bottom:0;">
                        <div class="qr-meta-label">Kelas</div>
                        <div class="qr-meta-value"><?= htmlspecialchars($activeSession['group_name']) ?></div>
                    </div>
                    <div class="qr-meta-item" style="margin-bottom:0;">
                        <div class="qr-meta-label">Pertemuan</div>
                        <div class="qr-meta-value">Pertemuan Ke-<?= (int)$activeSession['week'] ?></div>
                    </div>
                </div>

                <div class="qr-meta-item">
                    <div class="qr-meta-label">Topik / Materi</div>
                    <div style="font-size:1.05rem; font-weight:500; color:var(--text-main);">
                        <?= htmlspecialchars($activeSession['course_topic']) ?>
                    </div>
                </div>
            </div>

            <div class="qr-url-box">
                <div class="qr-meta-label">Tautan Presensi Aktif</div>
                <a id="attendLinkAnchor" href="<?= htmlspecialchars($attendUrl) ?>" target="_blank" style="font-size:0.92rem; font-weight:600; color:var(--brand-accent); word-break:break-all; text-decoration:none;">
                    <?= htmlspecialchars($attendUrl) ?>
                </a>
            </div>

            <!-- BARIS COUNTDOWN & TOMBOL AKSI DI BAWAH KARTU URL -->
            <div class="qr-controls-row">
                <span class="pill" style="background:rgba(245, 158, 11, 0.14); color:#D97706; border-color:rgba(245, 158, 11, 0.35); font-size:0.9rem; padding:8px 14px;">
                    🔄 Refresh: <strong id="qrCountdown"><?= $initialRemaining ?></strong> dtk
                </span>
                <button type="button" class="btn btn-outline" onclick="copyAttendLink()">🔗 Salin Tautan</button>
                <button type="button" class="btn btn-primary" onclick="copyQrImage()">📋 Salin Gambar QR</button>
                <button type="button" class="btn btn-accent" onclick="closeQrModal()">Tutup</button>
            </div>
            <div id="copyFeedback" class="copy-feedback"></div>
        </div>

        <!-- SISI KANAN: HANYA KODE QR >= 750PX -->
        <div class="qr-right-panel">
            <div class="qr-frame-xl">
                <div id="qrcode"></div>
            </div>
        </div>
    </div>

    <script>
        const activeSessionId = <?= (int)$activeSession['id'] ?>;
        let currentAttendUrl = <?= json_encode($attendUrl) ?>;
        let secondsLeft = <?= (int)$initialRemaining ?>;
        let qrTimerInterval = null;
        let isFetchingToken = false;

        const qrContainer = document.getElementById("qrcode");
        new QRCode(qrContainer, {
            text: currentAttendUrl,
            width: 750,
            height: 750,
            colorDark: "#0F2A4A",
            colorLight: "#FFFFFF"
        });

        async function fetchNewQrToken() {
            if (isFetchingToken) return;
            isFetchingToken = true;
            try {
                const res = await fetch(`dashboard.php?ajax_refresh_qr=${activeSessionId}`, { cache: 'no-store' });
                if (!res.ok) return;
                const data = await res.json();
                if (data.url) {
                    currentAttendUrl = data.url;
                    secondsLeft = data.remaining || 120;

                    qrContainer.innerHTML = '';
                    new QRCode(qrContainer, {
                        text: currentAttendUrl,
                        width: 750,
                        height: 750,
                        colorDark: "#0F2A4A",
                        colorLight: "#FFFFFF"
                    });

                    const anchor = document.getElementById('attendLinkAnchor');
                    anchor.href = currentAttendUrl;
                    anchor.textContent = currentAttendUrl;
                }
            } catch (e) {
                console.error("Gagal memperbarui QR:", e);
            } finally {
                isFetchingToken = false;
            }
        }

        function startQrAutoRefresh() {
            const countdownEl = document.getElementById('qrCountdown');
            qrTimerInterval = setInterval(() => {
                secondsLeft--;
                if (secondsLeft <= 0) {
                    countdownEl.textContent = '0';
                    fetchNewQrToken();
                } else {
                    countdownEl.textContent = secondsLeft;
                }
            }, 1000);
        }

        function closeQrModal() {
            if (qrTimerInterval) clearInterval(qrTimerInterval);
            document.getElementById('qrModal').close();
        }

        function showFeedback(text) {
            const el = document.getElementById('copyFeedback');
            el.textContent = text;
            setTimeout(() => { el.textContent = ''; }, 3000);
        }

        async function copyAttendLink() {
            try {
                await navigator.clipboard.writeText(currentAttendUrl);
                showFeedback("✓ Tautan presensi terbaru berhasil disalin!");
            } catch (err) {
                showFeedback("Gagal menyalin tautan secara otomatis.");
            }
        }

        async function copyQrImage() {
            const canvas = document.querySelector('#qrcode canvas');
            if (!canvas) {
                copyAttendLink();
                return;
            }
            try {
                canvas.toBlob(async (blob) => {
                    await navigator.clipboard.write([
                        new ClipboardItem({ 'image/png': blob })
                    ]);
                    showFeedback("✓ Gambar QR terbaru disalin!");
                }, 'image/png');
            } catch (err) {
                await copyAttendLink();
                showFeedback("✓ Tautan disalin (salin gambar memerlukan HTTPS).");
            }
        }

        document.getElementById('qrModal').showModal();
        startQrAutoRefresh();
    </script>
</dialog>
<?php endif; ?>

<!-- POPUP 5: DAFTAR HADIR MAHASISWA (DENGAN PENCARIAN) -->
<?php if ($inspectSession): ?>
<dialog id="attendanceListModal" class="modal modal-wide">
    <div class="modal-header">
        <div>
            <h3>Daftar Hadir Pertemuan <?= (int)$inspectSession['week'] ?></h3>
            <div style="font-size:0.82rem; color:var(--text-muted); margin-top:2px;">
                [<?= htmlspecialchars($inspectSession['course_code']) ?>] <?= htmlspecialchars($inspectSession['course_name']) ?> &bull; Kelas <?= htmlspecialchars($inspectSession['group_name']) ?>
            </div>
        </div>
        <button type="button" class="close-x" onclick="document.getElementById('attendanceListModal').close()">&times;</button>
    </div>

    <div style="display:flex; gap:10px; align-items:center; margin-bottom:12px; flex-wrap:wrap;">
        <input type="text" id="studentSearchInput" placeholder="🔍 Cari berdasarkan NIM atau Nama Mahasiswa..." style="margin-bottom:0; flex:1;" onkeyup="filterStudentList()">
        <a href="dashboard.php?semester_id=<?= $selectedSemesterId ?>&course_id=<?= $selectedCourseId ?>&group_id=<?= $selectedGroupId ?>&session_id=<?= $inspectSession['id'] ?>" class="btn btn-primary btn-sm">
            📱 Buka Ulang QR
        </a>
    </div>

    <?php if (empty($inspectAttendees)): ?>
        <div style="padding:28px; text-align:center; color:var(--text-muted); border:1px dashed var(--border-color); border-radius:8px;">
            Belum ada mahasiswa yang mengonfirmasi kehadiran pada Pertemuan <?= (int)$inspectSession['week'] ?>.
        </div>
    <?php else: ?>
        <div class="table-wrap" style="max-height: 380px; overflow-y: auto;">
            <table id="attendeeTable">
                <thead>
                    <tr>
                        <th style="width:45px;">No</th>
                        <th>NIM</th>
                        <th>Nama Mahasiswa</th>
                        <th>Waktu Presensi</th>
                        <th style="width:95px;">Tanda Tangan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $no = 1; foreach ($inspectAttendees as $att): ?>
                    <tr>
                        <td><?= $no++ ?></td>
                        <td class="col-sid"><strong><?= htmlspecialchars($att['student_id']) ?></strong></td>
                        <td class="col-name"><?= htmlspecialchars($att['full_name']) ?></td>
                        <td style="font-size:0.82rem; color:var(--text-muted);"><?= htmlspecialchars($att['recorded_at']) ?></td>
                        <td>
                            <img src="<?= htmlspecialchars($att['signature_data']) ?>" alt="Tanda Tangan" class="sig-thumb">
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div id="noSearchMatch" style="display:none; padding:18px; text-align:center; color:var(--text-muted); font-size:0.88rem;">
            Mahasiswa tidak ditemukan.
        </div>
    <?php endif; ?>

    <div style="display:flex; justify-content:space-between; align-items:center; margin-top:16px;">
        <span style="font-size:0.84rem; color:var(--text-muted);">Total Hadir: <strong><?= count($inspectAttendees) ?></strong> mahasiswa</span>
        <button type="button" class="btn btn-accent btn-sm" onclick="document.getElementById('attendanceListModal').close()">Tutup</button>
    </div>

    <script>
        function filterStudentList() {
            const query = document.getElementById('studentSearchInput').value.toLowerCase().trim();
            const rows = document.querySelectorAll('#attendeeTable tbody tr');
            let visibleCount = 0;

            rows.forEach(row => {
                const sid = row.querySelector('.col-sid').textContent.toLowerCase();
                const name = row.querySelector('.col-name').textContent.toLowerCase();
                if (sid.includes(query) || name.includes(query)) {
                    row.style.display = '';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            });

            const emptyMsg = document.getElementById('noSearchMatch');
            if (emptyMsg) {
                emptyMsg.style.display = (visibleCount === 0 && rows.length > 0) ? 'block' : 'none';
            }
        }

        document.getElementById('attendanceListModal').showModal();
    </script>
</dialog>
<?php endif; ?>

<script>
    (function() {
        const recordedWeeks = <?= json_encode($recordedWeeksMap, JSON_FORCE_OBJECT) ?>;
        const form = document.getElementById('generateSessionForm');
        const weekSelect = document.getElementById('weekSelect');
        const confirmModal = document.getElementById('confirmOverwriteModal');
        const proceedBtn = document.getElementById('confirmOverwriteProceedBtn');
        let overwriteConfirmed = false;

        if (form && weekSelect && confirmModal) {
            form.addEventListener('submit', function(e) {
                if (overwriteConfirmed) return;

                const selectedWeek = weekSelect.value;
                if (Object.prototype.hasOwnProperty.call(recordedWeeks, selectedWeek)) {
                    e.preventDefault();
                    const info = recordedWeeks[selectedWeek];
                    document.getElementById('warnWeekBadge').textContent = 'Pertemuan Ke-' + selectedWeek;
                    document.getElementById('warnPrevTopic').textContent = info.topic;
                    document.getElementById('warnPrevCount').textContent = info.present_count;
                    confirmModal.showModal();
                }
            });

            proceedBtn.addEventListener('click', function() {
                overwriteConfirmed = true;
                confirmModal.close();
                form.submit();
            });
        }
    })();
</script>

<?php renderThemeToggleScript(); ?>
</body>
</html>