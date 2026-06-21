<?php
session_start();
include 'config.php';
date_default_timezone_set('Asia/Bangkok');

// ต้องล็อกอินก่อน
if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    exit();
}

$user_id = $_SESSION['user_id'];
$today = date('Y-m-d');

// --- กรณีที่ 1: JavaScript ขอเวลาล่าสุด (GET) ---
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $sql = "SELECT seconds FROM daily_usage WHERE user_id = '$user_id' AND usage_date = '$today'";
    $result = mysqli_query($conn, $sql);
    $row = mysqli_fetch_assoc($result);
    $seconds = $row ? $row['seconds'] : 0;
    
    echo json_encode(['seconds' => (int)$seconds]);
    exit();
}

// --- กรณีที่ 2: JavaScript ส่งเวลามาบวกเพิ่ม (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // รับค่า seconds ที่เพิ่มขึ้น (เช่น ทุก 10 วินาที ส่งมา +10)
    $add_seconds = isset($_POST['add']) ? (int)$_POST['add'] : 0;
    
    if ($add_seconds > 0) {
        // ใช้ ON DUPLICATE KEY UPDATE: ถ้ามีของวันนี้แล้วให้บวกเพิ่ม ถ้ายังไม่มีให้สร้างใหม่
        $sql = "INSERT INTO daily_usage (user_id, usage_date, seconds) 
                VALUES ('$user_id', '$today', '$add_seconds')
                ON DUPLICATE KEY UPDATE seconds = seconds + VALUES(seconds)";
        mysqli_query($conn, $sql);
    }
    exit();
}
?>