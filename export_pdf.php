<?php
require 'db.php';

if (empty($_SESSION['lecturer_id'])) {
    header("Location: index.php");
    exit;
}

$lecturerId = (int)$_SESSION['lecturer_id'];
$courseId   = isset($_GET['course_id']) ? (int)$_GET['course_id'] : 0;
$groupId    = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;

$metaStmt = $pdo->prepare("
    SELECT c.course_code, c.course_name, cg.group_name, sem.semester_name
    FROM qrc_class_groups cg
    JOIN qrc_courses c ON cg.course_id = c.id
    JOIN qrc_semesters sem ON c.semester_id = sem.id
    JOIN qrc_lecturer_class_groups lcg ON lcg.class_group_id = cg.id
    WHERE cg.id = ? AND c.id = ? AND lcg.lecturer_id = ?
");
$metaStmt->execute([$groupId, $courseId, $lecturerId]);
$meta = $metaStmt->fetch();

if (!$meta) {
    die("Data mata kuliah atau kelas tidak ditemukan atau Anda tidak memiliki akses.");
}

// Ambil sesi perkuliahan bersama untuk kelas ini
$sessStmt = $pdo->prepare("
    SELECT id, week, course_topic 
    FROM qrc_sessions 
    WHERE class_group_id = ? 
    ORDER BY week ASC
");
$sessStmt->execute([$groupId]);
$sessions = $sessStmt->fetchAll();

// Ambil daftar mahasiswa beserta tanda tangan dari profil registrasi mereka
$stuStmt = $pdo->prepare("
    SELECT DISTINCT st.student_id, st.full_name, st.signature_data
    FROM qrc_attendances a
    JOIN qrc_sessions s ON a.session_id = s.id
    JOIN qrc_students st ON a.student_id = st.student_id
    WHERE s.class_group_id = ?
    ORDER BY st.student_id ASC
");
$stuStmt->execute([$groupId]);
$students = $stuStmt->fetchAll();

// Peta kehadiran [student_id][week] = true
$attStmt = $pdo->prepare("
    SELECT a.student_id, s.week
    FROM qrc_attendances a
    JOIN qrc_sessions s ON a.session_id = s.id
    WHERE s.class_group_id = ?
");
$attStmt->execute([$groupId]);
$attendanceMatrix = [];
foreach ($attStmt->fetchAll() as $row) {
    $attendanceMatrix[$row['student_id']][(int)$row['week']] = true;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Daftar Hadir &amp; Tanda Tangan - <?= htmlspecialchars($meta['course_code'] . ' ' . $meta['group_name']) ?></title>
    <style>
        @page {
            size: A4 landscape;
            margin: 12mm;
        }
        body {
            font-family: "Times New Roman", Times, serif;
            color: #000000;
            margin: 0;
            padding: 16px;
            font-size: 11pt;
        }
        .print-toolbar {
            background: #0F2A4A;
            color: #FFFFFF;
            padding: 10px 18px;
            border-radius: 8px;
            margin-bottom: 16px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-family: system-ui, sans-serif;
            font-size: 0.9rem;
        }
        .print-btn {
            background: #FF6B00;
            color: #FFFFFF;
            border: none;
            padding: 8px 16px;
            border-radius: 6px;
            font-weight: 700;
            cursor: pointer;
        }
        @media print {
            .print-toolbar { display: none !important; }
            body { padding: 0; }
        }
        .doc-header {
            text-align: center;
            border-bottom: 2px solid #000000;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }
        .doc-header h2 {
            margin: 0;
            font-size: 14pt;
            text-transform: uppercase;
        }
        .doc-header p {
            margin: 3px 0 0;
            font-size: 10.5pt;
        }
        .meta-table {
            width: 100%;
            margin-bottom: 12px;
            font-size: 10.5pt;
        }
        .meta-table td {
            padding: 2px 4px;
        }
        table.attendance-grid {
            width: 100%;
            border-collapse: collapse;
            font-size: 9.5pt;
        }
        table.attendance-grid th,
        table.attendance-grid td {
            border: 1px solid #000000;
            padding: 4px 5px;
        }
        table.attendance-grid th {
            background: #EAEAEA;
            font-weight: bold;
            text-align: center;
        }
        .sig-cell {
            text-align: center;
            vertical-align: middle;
            height: 32px;
            width: 90px;
        }
        .sig-cell img {
            max-height: 28px;
            max-width: 82px;
            display: inline-block;
        }
        .footer-sign {
            margin-top: 22px;
            width: 100%;
            display: flex;
            justify-content: flex-end;
        }
        .sign-box {
            width: 260px;
            text-align: left;
            font-size: 10.5pt;
        }
    </style>
</head>
<body>

<div class="print-toolbar">
    <span>Pratinjau Dokumen PDF Daftar Hadir (Gunakan opsi <strong>Save as PDF</strong> pada dialog cetak)</span>
    <button class="print-btn" onclick="window.print()">🖨️ Cetak / Simpan PDF</button>
</div>

<div class="doc-header">
    <h2>DAFTAR HADIR PERKULIAHAN MAHASISWA</h2>
    <p>Jurusan Teknik Informatika dan Komputer &bull; Universitas Negeri Makassar</p>
</div>

<table class="meta-table">
    <tr>
        <td style="width:140px;"><strong>Semester</strong></td>
        <td style="width:45%;">: <?= htmlspecialchars($meta['semester_name']) ?></td>
        <td style="width:140px;"><strong>Kelas</strong></td>
        <td>: <?= htmlspecialchars($meta['group_name']) ?></td>
    </tr>
    <tr>
        <td><strong>Mata Kuliah</strong></td>
        <td>: [<?= htmlspecialchars($meta['course_code']) ?>] <?= htmlspecialchars($meta['course_name']) ?></td>
        <td><strong>Dosen Pengampu</strong></td>
        <td>: <?= htmlspecialchars($_SESSION['lecturer_name']) ?></td>
    </tr>
</table>

<table class="attendance-grid">
    <thead>
        <tr>
            <th rowspan="2" style="width:28px;">No</th>
            <th rowspan="2" style="width:105px;">NIM</th>
            <th rowspan="2">Nama Mahasiswa</th>
            <th colspan="16">Pertemuan Ke-</th>
            <th rowspan="2" style="width:45px;">Hadir</th>
            <th rowspan="2" style="width:95px;">Tanda Tangan</th>
        </tr>
        <tr>
            <?php for ($w = 1; $w <= 16; $w++): ?>
                <th style="width:22px;"><?= $w ?></th>
            <?php endfor; ?>
        </tr>
    </thead>
    <tbody>
        <?php if (empty($students)): ?>
            <tr>
                <td colspan="21" style="text-align:center; padding:16px;">Belum ada data kehadiran mahasiswa untuk kelas ini.</td>
            </tr>
        <?php else: ?>
            <?php $no = 1; foreach ($students as $stu):
                $presentCount = 0;
            ?>
                <tr>
                    <td style="text-align:center;"><?= $no++ ?></td>
                    <td style="text-align:center;"><?= htmlspecialchars($stu['student_id']) ?></td>
                    <td><?= htmlspecialchars($stu['full_name']) ?></td>
                    <?php for ($w = 1; $w <= 16; $w++):
                        $isPresent = !empty($attendanceMatrix[$stu['student_id']][$w]);
                        if ($isPresent) $presentCount++;
                    ?>
                        <td style="text-align:center; font-weight:bold;"><?= $isPresent ? '✓' : '' ?></td>
                    <?php endfor; ?>
                    <td style="text-align:center; font-weight:bold;"><?= $presentCount ?></td>
                    <td class="sig-cell">
                        <?php if (!empty($stu['signature_data'])): ?>
                            <img src="<?= htmlspecialchars($stu['signature_data']) ?>" alt="TTD">
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>

<div class="footer-sign">
    <div class="sign-box">
        <div>Makassar, <?= date('d F Y') ?></div>
        <div>Dosen Pengampu Mata Kuliah,</div>
        <div style="height:58px;"></div>
        <div><strong><u><?= htmlspecialchars($_SESSION['lecturer_name']) ?></u></strong></div>
    </div>
</div>

<script>
    window.addEventListener('load', () => {
        setTimeout(() => window.print(), 400);
    });
</script>
</body>
</html>