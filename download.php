<?php
/**
 * Server-side PDF download handler dengan verifikasi keamanan
 * Menangani verifikasi kode dan pengunduhan file PDF
 */

session_start();

// Rate limiting sederhana - maksimal 5 percobaan per 15 menit per IP
function checkRateLimit() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $key = 'rate_limit_' . md5($ip);
    
    if (!isset($_SESSION[$key])) {
        $_SESSION[$key] = ['count' => 0, 'reset_time' => time() + 900]; // 15 menit
    }
    
    $rateData = $_SESSION[$key];
    
    // Reset jika sudah lebih dari 15 menit
    if (time() > $rateData['reset_time']) {
        $_SESSION[$key] = ['count' => 0, 'reset_time' => time() + 900];
        $rateData = $_SESSION[$key];
    }
    
    // Cek apakah sudah melebihi batas
    if ($rateData['count'] >= 5) {
        http_response_code(429); // Too Many Requests
        echo json_encode([
            'success' => false,
            'error' => 'Terlalu banyak percobaan. Silakan coba lagi setelah 15 menit.'
        ]);
        exit;
    }
    
    // Increment counter
    $_SESSION[$key]['count']++;
}

// Fungsi untuk membaca data sekolah dari JSON
function loadSchoolData() {
    $json_file = 'data_sekolah.json';
    
    if (!file_exists($json_file)) {
        return null;
    }
    
    $json_data = file_get_contents($json_file);
    if ($json_data === false) {
        return null;
    }
    
    $data = json_decode($json_data, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        return null;
    }
    
    return $data;
}

// Fungsi untuk mencari kode verifikasi berdasarkan nama sekolah dan nama pendamping
function findVerificationCode($school_data, $pdf_file, $pendamping_name) {
    foreach ($school_data as $item) {
        // Cari berdasarkan pdf_file untuk identifikasi sekolah yang lebih aman
        if ($item['pdf_file'] === $pdf_file) {
            // Cari pendamping yang cocok
            if (isset($item['pendamping']) && isset($item['verification_codes'])) {
                foreach ($item['pendamping'] as $idx => $pendamping) {
                    // Gunakan stripos untuk matching yang lebih fleksibel (case-insensitive)
                    if (stripos($pendamping, $pendamping_name) !== false || 
                        stripos($pendamping_name, $pendamping) !== false) {
                        if (isset($item['verification_codes'][$idx])) {
                            return $item['verification_codes'][$idx];
                        }
                    }
                }
            }
        }
    }
    return null;
}

// Validasi dan sanitasi nama file PDF untuk mencegah path traversal
function validatePdfFileName($filename) {
    // Hanya izinkan alphanumeric, underscore, dash, dan titik
    if (!preg_match('/^[a-zA-Z0-9._-]+\.pdf$/', $filename)) {
        return false;
    }
    
    // Pastikan tidak ada path traversal (../, ..\, dll)
    if (strpos($filename, '..') !== false || 
        strpos($filename, '/') !== false || 
        strpos($filename, '\\') !== false) {
        return false;
    }
    
    return true;
}

// Set header untuk JSON response
header('Content-Type: application/json');

// Cek apakah request method adalah POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); // Method Not Allowed
    echo json_encode([
        'success' => false,
        'error' => 'Metode request tidak diizinkan.'
    ]);
    exit;
}

// Cek rate limiting
checkRateLimit();

// Ambil input dari POST request
$pdf_file = $_POST['pdf_file'] ?? '';
$pendamping_name = $_POST['pendamping_name'] ?? '';
$verification_code = $_POST['verification_code'] ?? '';

// Validasi input tidak kosong
if (empty($pdf_file) || empty($pendamping_name) || empty($verification_code)) {
    http_response_code(400); // Bad Request
    echo json_encode([
        'success' => false,
        'error' => 'Semua field harus diisi.'
    ]);
    exit;
}

// Validasi format kode verifikasi (4 digit angka)
if (!preg_match('/^\d{4}$/', $verification_code)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Kode verifikasi harus berupa 4 digit angka.'
    ]);
    exit;
}

// Validasi nama file PDF
if (!validatePdfFileName($pdf_file)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Nama file tidak valid.'
    ]);
    exit;
}

// Load data sekolah
$school_data = loadSchoolData();
if ($school_data === null) {
    http_response_code(500); // Internal Server Error
    echo json_encode([
        'success' => false,
        'error' => 'Gagal memuat data sekolah.'
    ]);
    exit;
}

// Cari kode verifikasi yang benar
$expected_code = findVerificationCode($school_data, $pdf_file, $pendamping_name);

if ($expected_code === null) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'error' => 'Data tidak ditemukan.'
    ]);
    exit;
}

// Verifikasi kode
if ($verification_code !== $expected_code) {
    http_response_code(401); // Unauthorized
    echo json_encode([
        'success' => false,
        'error' => 'Kode verifikasi salah.'
    ]);
    exit;
}

// Jika kode benar, berikan URL download yang aman
$pdf_path = 'pdf_files/' . basename($pdf_file); // basename untuk extra security

// Cek apakah file PDF benar-benar ada
if (!file_exists($pdf_path)) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'error' => 'File PDF tidak ditemukan di server.'
    ]);
    exit;
}

// Generate token sementara untuk download (opsional, untuk keamanan tambahan)
// Token ini valid selama 5 menit
$download_token = bin2hex(random_bytes(16));
$_SESSION['download_token_' . $download_token] = [
    'pdf_file' => $pdf_file,
    'expires' => time() + 300 // 5 menit
];

// Kembalikan token untuk digunakan pada download endpoint
echo json_encode([
    'success' => true,
    'download_url' => 'download_file.php?token=' . urlencode($download_token),
    'filename' => $pdf_file
]);

