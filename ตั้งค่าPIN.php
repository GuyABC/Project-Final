<?php
session_start();
include 'config.php';

date_default_timezone_set('Asia/Bangkok');
mysqli_set_charset($conn, "utf8");

if (!isset($_SESSION['user_id'])) {
    header("Location: เข้าสู่ระบบ.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$msg = "";
$msg_type = "";

// ตรวจสอบว่ามี PIN อยู่แล้วหรือไม่
$check_pin = mysqli_fetch_assoc(mysqli_query($conn, "SELECT pin FROM users WHERE user_id = '$user_id'"));
$has_pin = !empty($check_pin['pin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pin = mysqli_real_escape_string($conn, $_POST['pin']);
    $confirm_pin = mysqli_real_escape_string($conn, $_POST['confirm_pin']);
    $password = mysqli_real_escape_string($conn, $_POST['password']);

    // 1. ตรวจสอบรหัสผ่านบัญชีเพื่อยืนยันตัวตน
    $user_query = mysqli_query($conn, "SELECT password FROM users WHERE user_id = '$user_id'");
    $user_row = mysqli_fetch_assoc($user_query);

    if (password_verify($password, $user_row['password'])) {
        // 2. ตรวจสอบ PIN
        if (!preg_match('/^[0-9]{6}$/', $pin)) {
            $msg = "PIN ต้องเป็นตัวเลข 6 หลักเท่านั้น"; $msg_type = "error";
        } elseif ($pin !== $confirm_pin) {
            $msg = "รหัส PIN ไม่ตรงกัน"; $msg_type = "error";
        } else {
            // 3. บันทึก PIN (Hash)
            $pin_hashed = password_hash($pin, PASSWORD_DEFAULT);
            $sql = "UPDATE users SET pin = '$pin_hashed' WHERE user_id = '$user_id'";
            if (mysqli_query($conn, $sql)) {
                $msg = "ตั้งค่ารหัส PIN เรียบร้อยแล้ว"; $msg_type = "success";
                $has_pin = true;
            } else {
                $msg = "เกิดข้อผิดพลาด: " . mysqli_error($conn); $msg_type = "error";
            }
        }
    } else {
        $msg = "รหัสผ่านบัญชีไม่ถูกต้อง"; $msg_type = "error";
    }
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ตั้งค่า PIN - MooJomKep</title>
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="Moo.png">
<style>
:root { --primary-color: #ff3399; --secondary-bg: #ffe6f2; }
body { font-family: 'Kanit', sans-serif; background: #fff8fb; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; }
.card { background: #fff; padding: 40px; border-radius: 20px; box-shadow: 0 4px 20px rgba(255, 51, 153, 0.15); width: 100%; max-width: 400px; text-align: center; }
h2 { color: var(--primary-color); margin-top: 0; }
.form-group { margin-bottom: 20px; text-align: left; }
label { display: block; margin-bottom: 8px; font-weight: 500; color: #666; }
input { width: 100%; padding: 12px 15px; border: 1px solid #ddd; border-radius: 10px; font-family: 'Kanit'; box-sizing: border-box; font-size: 1rem; text-align: center; letter-spacing: 5px; }
input[type="password"] { font-size: 1.5rem; }
button { width: 100%; padding: 12px; border: none; border-radius: 25px; background: var(--primary-color); color: #fff; font-size: 1rem; cursor: pointer; transition: 0.3s; font-weight: 500; margin-top: 10px; }
button:hover { background: #e60073; transform: translateY(-2px); }
.back-link { display: block; margin-top: 20px; color: #888; text-decoration: none; font-size: 0.9rem; }
.alert { padding: 10px; border-radius: 8px; margin-bottom: 20px; font-size: 0.9rem; }
.alert.success { background: #d4edda; color: #155724; }
.alert.error { background: #f8d7da; color: #721c24; }
</style>
</head>
<body>
    <div class="card">
        <h2><?php echo $has_pin ? 'เปลี่ยนรหัส PIN' : 'ตั้งค่ารหัส PIN'; ?></h2>
        <p style="color:#666; font-size:0.9rem; margin-bottom:20px;">
            รหัส PIN 6 หลัก ใช้สำหรับยืนยันการถอนเงิน<br>และเลือกซื้อเป้าหมาย
        </p>

        <?php if($msg): ?>
            <div class="alert <?php echo $msg_type; ?>"><?php echo $msg; ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="form-group">
                <label>รหัสผ่านบัญชีของคุณ (เพื่อยืนยันตัวตน)</label>
                <input type="password" name="password" required placeholder="••••••••" style="letter-spacing: normal;">
            </div>
            <div class="form-group">
                <label>ตั้งรหัส PIN ใหม่ (6 หลัก)</label>
                <input type="password" name="pin" inputmode="numeric" pattern="[0-9]*" maxlength="6" required placeholder="------">
            </div>
            <div class="form-group">
                <label>ยืนยันรหัส PIN อีกครั้ง</label>
                <input type="password" name="confirm_pin" inputmode="numeric" pattern="[0-9]*" maxlength="6" required placeholder="------">
            </div>
            <button type="submit">บันทึก PIN</button>
        </form>
        <a href="ความปลอดภัย.php" class="back-link">← กลับไปหน้าความปลอดภัย</a>
    </div>
</body>
</html>