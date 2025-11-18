<?php
/**
 * Endpoint untuk mengunduh file PDF setelah verifikasi berhasil
 * Menggunakan token untuk mencegah direct access tanpa verifikasi
 */

session_start();

// Ambil token dari query string
$token = $_GET['token'] ?? '';

if (empty($token)) {
    http_response_code(400);
    die('Token tidak ditemukan.');
}

// Cek apakah token valid di session
$session_key = 'download_token_' . $token;

if (!isset($_SESSION[$session_key])) {
    http_response_code(401);
    die('Token tidak valid atau telah kedaluwarsa.');
}

$token_data = $_SESSION[$session_key];

// Cek apakah token sudah expired
if (time() > $token_data['expires']) {
    unset($_SESSION[$session_key]);
    http_response_code(401);
    die('Token telah kedaluwarsa. Silakan verifikasi ulang.');
}

$pdf_file = $token_data['pdf_file'];

// Validasi nama file untuk mencegah path traversal
if (!preg_match('/^[a-zA-Z0-9._-]+\.pdf$/', $pdf_file)) {
    http_response_code(400);
    die('Nama file tidak valid.');
}

// Pastikan tidak ada path traversal
if (strpos($pdf_file, '..') !== false || 
    strpos($pdf_file, '/') !== false || 
    strpos($pdf_file, '\\') !== false) {
    http_response_code(400);
    die('Nama file tidak valid.');
}

$pdf_path = 'pdf_files/' . basename($pdf_file);

// Cek apakah file ada
if (!file_exists($pdf_path)) {
    http_response_code(404);
    die('File tidak ditemukan.');
}

// Hapus token setelah digunakan (one-time use)
unset($_SESSION[$session_key]);

// Set headers untuk download file
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . basename($pdf_file) . '"');
header('Content-Length: ' . filesize($pdf_path));
header('Cache-Control: no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

// Baca dan output file
readfile($pdf_path);
exit;

