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

// Ambil seluruh sesi (1..16) yang tercatat untuk kelas ini
$sessStmt = $pdo->prepare("
    SELECT id, week, course_topic 
    FROM qrc_sessions 
    WHERE class_group_id = ? 
    ORDER BY week ASC
");
$sessStmt->execute([$groupId]);
$sessions = $sessStmt->fetchAll();

$sessionMap = [];
foreach ($sessions as $s) {
    $sessionMap[(int)$s['week']] = $s;
}

// Ambil seluruh mahasiswa yang pernah hadir pada kelas ini
$stuStmt = $pdo->prepare("
    SELECT DISTINCT st.student_id, st.full_name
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

$filename = "Rekap_Presensi_" . preg_replace('/[^A-Za-z0-9_-]/', '_', $meta['course_code'] . "_" . $meta['group_name']) . ".xls";

header("Content-Type: application/vnd.ms-excel; charset=utf-8");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Pragma: no-cache");
header("Expires: 0");
?>
<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel">
<head><meta charset="utf-8"></head>
<body>
    <h3>REKAPITULASI PRESENSI PERKULIAHAN</h3>
    <table border="0">
        <tr><td><strong>Semester</strong></td><td>: <?= htmlspecialchars($meta['semester_name']) ?></td></tr>
        <tr><td><strong>Mata Kuliah</strong></td><td>: [<?= htmlspecialchars($meta['course_code']) ?>] <?= htmlspecialchars($meta['course_name']) ?></td></tr>
        <tr><td><strong>Kelas</strong></td><td>: <?= htmlspecialchars($meta['group_name']) ?></td></tr>
        <tr><td><strong>Dosen Pengampu</strong></td><td>: <?= htmlspecialchars($_SESSION['lecturer_name']) ?></td></tr>
    </table>
    <br>

    <table border="1" cellspacing="0" cellpadding="5">
        <thead>
            <tr style="background-color:#0F2A4A; color:#FFFFFF; font-weight:bold;">
                <th rowspan="2">No</th>
                <th rowspan="2">NIM</th>
                <th rowspan="2">Nama Mahasiswa</th>
                <th colspan="16">Pertemuan Ke-</th>
                <th rowspan="2">Total Hadir</th>
                <th rowspan="2">Persentase (%)</th>
            </tr>
            <tr style="background-color:#1E3A5F; color:#FFFFFF; font-weight:bold;">
                <?php for ($w = 1; $w <= 16; $w++): ?>
                    <th><?= $w ?></th>
                <?php endfor; ?>
            </tr>
        </thead>
        <tbody>
            <?php
            $totalHeld = count($sessions);
            $no = 1;
            foreach ($students as $stu):
                $presentCount = 0;
            ?>
                <tr>
                    <td align="center"><?= $no++ ?></td>
                    <td style="mso-number-format:'\@';"><?= htmlspecialchars($stu['student_id']) ?></td>
                    <td><?= htmlspecialchars($stu['full_name']) ?></td>
                    <?php for ($w = 1; $w <= 16; $w++):
                        $isPresent = !empty($attendanceMatrix[$stu['student_id']][$w]);
                        if ($isPresent) $presentCount++;
                    ?>
                        <td align="center"><?= $isPresent ? 'H' : (isset($sessionMap[$w]) ? 'A' : '-') ?></td>
                    <?php endfor; ?>
                    <td align="center"><strong><?= $presentCount ?></strong></td>
                    <td align="center"><?= $totalHeld > 0 ? round(($presentCount / $totalHeld) * 100, 1) . '%' : '0%' ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <br>
    <h4>Log Materi Perkuliahan</h4>
    <table border="1" cellspacing="0" cellpadding="4">
        <tr style="background-color:#F0F4F8; font-weight:bold;">
            <th>Pertemuan</th>
            <th>Topik / Materi</th>
        </tr>
        <?php foreach ($sessions as $s): ?>
            <tr>
                <td align="center">Pertemuan <?= (int)$s['week'] ?></td>
                <td><?= htmlspecialchars($s['course_topic']) ?></td>
            </tr>
        <?php endforeach; ?>
    </table>
</body>
</html>