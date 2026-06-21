<?php
session_start();
include 'config.php';

// ตั้งค่า Timezone
date_default_timezone_set('Asia/Bangkok');

$error_msg = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // รับค่าจากฟอร์ม
    $username_input = mysqli_real_escape_string($conn, $_POST['username']);
    $password_input = $_POST['password'];

    // ค้นหาข้อมูลผู้ใช้
    $sql = "SELECT * FROM users WHERE username = '$username_input' OR email = '$username_input'";
    $result = mysqli_query($conn, $sql);

    if (mysqli_num_rows($result) == 1) {
        $row = mysqli_fetch_assoc($result);
        $hashed_password = $row['password'];

        // ตรวจสอบรหัสผ่าน
        if (password_verify($password_input, $hashed_password)) {
            // --- ตั้งค่า Session ---
            $_SESSION['user_id'] = $row['user_id'];
            $_SESSION['username'] = $row['username'];
            $_SESSION['role'] = $row['role'];

            // --- [ส่วนที่เพิ่ม] บันทึกประวัติการเข้าสู่ระบบ ---
            $user_id = $row['user_id'];
            $ip_address = $_SERVER['REMOTE_ADDR'];
            $user_agent = $_SERVER['HTTP_USER_AGENT']; // ข้อมูล Browser/Device
            $now = date('Y-m-d H:i:s');

            // บันทึกลงตาราง login_logs
            // (ต้องสร้างตาราง login_logs ใน DB ก่อน)
            $log_sql = "INSERT INTO login_logs (user_id, login_time, ip_address, user_agent, status) 
                        VALUES ('$user_id', '$now', '$ip_address', '$user_agent', 'success')";
            mysqli_query($conn, $log_sql);
            // ----------------------------------------------

            // --- [ส่วนที่แก้ไข] การ Redirect ตาม Role ---
            if ($row['role'] === 'admin') {
                // ถ้าเป็น admin ให้ไปหน้า Dashboard ของ Admin
                header("Location: admin_dashboard.php");
            } else {
                // ถ้าเป็น user ปกติ ให้ไปหน้าแรกเดิม
                header("Location: หน้าแรก.php");
            }
            exit();
            
        } else {
            $error_msg = "รหัสผ่านไม่ถูกต้อง";
        }
    } else {
        $error_msg = "ไม่พบชื่อผู้ใช้หรืออีเมลนี้ในระบบ";
    }
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>เข้าสู่ระบบ - MooJomKep</title>
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="Moo.png">
    <style>
        /* CSS ธีมเดียวกับหน้าสมัครสมาชิก */
        body { 
            font-family: 'Kanit', sans-serif; 
            background: linear-gradient(135deg, #ff99cc 0%, #ff6699 100%); 
            display: flex; 
            justify-content: center; 
            align-items: center; 
            min-height: 100vh; 
            margin: 0; 
            padding: 20px;
        }
        .login-container { 
            background: #fff; 
            padding: 40px; 
            border-radius: 20px; 
            width: 100%; 
            max-width: 380px; 
            text-align: center;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2); 
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        h2 { 
            color: #ff3399; 
            margin-top: 0; 
            margin-bottom: 25px; 
            font-size: 1.8rem;
        }
        .form-group { margin-bottom: 20px; text-align: left; }
        .input-group { position: relative; }
        
        input { 
            width: 100%; 
            padding: 12px 15px; 
            padding-right: 40px; /* เว้นที่ให้ไอคอน */
            border: 1px solid #ddd; 
            border-radius: 10px; 
            font-family: 'Kanit', sans-serif;
            box-sizing: border-box; 
            font-size: 1rem;
            transition: all 0.3s;
        }
        input:focus { 
            outline: none; 
            border-color: #ff3399; 
            box-shadow: 0 0 0 3px rgba(255, 51, 153, 0.1);
        }

        /* Eye Icon */
        .toggle-password {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            width: 20px;
            height: 20px;
            fill: none;
            stroke: #aaa;
            stroke-width: 2;
            stroke-linecap: round;
            stroke-linejoin: round;
            transition: stroke 0.3s;
        }
        .toggle-password:hover { stroke: #ff3399; }

        button { 
            width: 100%;
            padding: 12px; 
            border: none; 
            border-radius: 25px; 
            background: #ff3399; 
            color: #fff; 
            font-weight: 600; 
            cursor: pointer; 
            font-family: 'Kanit', sans-serif;
            font-size: 1.1rem;
            transition: all 0.3s;
            margin-top: 10px;
            box-shadow: 0 4px 15px rgba(255, 51, 153, 0.3);
        }
        button:hover { 
            background: #e60073; 
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(255, 51, 153, 0.4);
        }

        .error-msg { 
            color: #ff3366; 
            background: #ffe6eb; 
            padding: 10px; 
            border-radius: 8px; 
            margin-bottom: 20px; 
            font-size: 0.9rem;
            border: 1px solid #ffcce6;
        }

        .links { margin-top: 25px; font-size: 0.95rem; }
        .links a { color: #ff3399; text-decoration: none; transition: color 0.2s; font-weight: 500; }
        .links a:hover { color: #cc0066; text-decoration: underline; }
        .divider { color: #ddd; margin: 0 5px; }
    </style>
</head>
<body>

<div class="login-container">
    <h2>เข้าสู่ระบบ</h2>
    
    <?php if($error_msg): ?>
        <div class="error-msg">
            <svg style="width:16px; height:16px; vertical-align:text-bottom; margin-right:5px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
            <?php echo $error_msg; ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-group">
            <input type="text" name="username" placeholder="ชื่อผู้ใช้ หรือ อีเมล" required value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
        </div>

        <div class="form-group">
            <div class="input-group">
                <input type="password" name="password" id="password" placeholder="รหัสผ่าน" required>
                <svg class="toggle-password" id="togglePassword" viewBox="0 0 24 24" onclick="toggleVisibility()">
                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                    <circle cx="12" cy="12" r="3"></circle>
                </svg>
            </div>
        </div>

        <button type="submit">เข้าสู่ระบบ</button>
    </form>
    
    <div class="links">
        <a href="สมัครสมาชิก.php">สมัครสมาชิกใหม่</a>
        <span class="divider">|</span>
        <a href="ลืมรหัสผ่าน.php">ลืมรหัสผ่าน?</a>
    </div>
</div>

<script>
    function toggleVisibility() {
        const input = document.getElementById("password");
        const icon = document.getElementById("togglePassword");
        
        if (input.type === "password") {
            input.type = "text";
            // เปลี่ยนไอคอนเป็นตาขีดทับ
            icon.innerHTML = `<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line>`;
        } else {
            input.type = "password";
            // เปลี่ยนไอคอนเป็นตาปกติ
            icon.innerHTML = `<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle>`;
        }
    }
</script>

</body>
</html>