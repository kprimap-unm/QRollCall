<?php
session_start();

$host = 'localhost';$db   = 'attendance_app';
$user = 'root';      // Sesuaikan dengan username MySQL Anda$pass = '';          // Sesuaikan dengan password MySQL Anda

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user,$pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    die("Koneksi basis data gagal: " . $e->getMessage());
}

// Perpanjang cookie perangkat mahasiswa selama 1 tahun (365 hari)
function setDeviceCookie(string $token): void {$oneYear = time() + (365 * 24 * 60 * 60);
    setcookie('qrc_student_device', $token, [
        'expires'  => $oneYear,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

// Deteksi IP LAN otomatis jika dijalankan melalui localhost
function getServerLanHost(): string {
    $httpHost = $_SERVER['HTTP_HOST'] ?? 'localhost';$parts = explode(':', $httpHost);$hostname = strtolower($parts[0]);$port = isset($parts[1]) ? ':' .$parts[1] : '';

    if ($hostname === 'localhost' ||$hostname === '127.0.0.1' || $hostname === '::1') {$lanIp = null;

        if (function_exists('socket_create')) {
            $sock = @socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
            if ($sock && @socket_connect($sock, '8.8.8.8', 53)) {
                @socket_getsockname($sock,$lanIp);
                @socket_close($sock);
            }
        }

        if (!$lanIp ||$lanIp === '127.0.0.1') {
            $resolved = gethostbyname(gethostname());
            if ($resolved &&$resolved !== '127.0.0.1') {
                $lanIp =$resolved;
            }
        }

        if ($lanIp) {
            return $lanIp .$port;
        }
    }

    return $httpHost;
}

function getBaseUrl(): string {
    $protocol = (!empty($_SERVER['HTTPS']) &&$_SERVER['HTTPS'] !== 'off') ? "https" : "http";
    $dir = rtrim(dirname($_SERVER['PHP_SELF']), '/\\');
    return $protocol . "://" . getServerLanHost() . $dir;
}

// Rotasi ketat: QR & tautan berlaku tepat selama 2 menit (120 detik) sejak dibuat
define('QR_SECRET_KEY', 'jtik_unm_qrollcall_s3cr3t_2026_!@#');
define('QR_REFRESH_SECONDS', 120);

function generateTimedAttendUrl(string $sessionToken, ?int $timestamp = null): string {
    $issuedAt =$timestamp ?? time();
    $sig = substr(hash_hmac('sha256', $sessionToken . '|' .$issuedAt, QR_SECRET_KEY), 0, 16);

    return getBaseUrl() . "/attend.php?t=" . urlencode($sessionToken) . "&w=" . $issuedAt . "&s=" . $sig;
}

function verifyTimedSessionToken(string $sessionToken, int $issuedAt, string$providedSig): bool {
    if ($sessionToken === '' || $issuedAt <= 0 ||$providedSig === '') {
        return false;
    }

    $age = time() -$issuedAt;

    // Harus berumur 0 s.d. 120 detik sejak link dibuat
    if ($age < 0 ||$age > QR_REFRESH_SECONDS) {
        return false;
    }

    $expectedSig = substr(hash_hmac('sha256', $sessionToken . '|' .$issuedAt, QR_SECRET_KEY), 0, 16);
    return hash_equals($expectedSig,$providedSig);
}