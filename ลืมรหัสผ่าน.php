<?php
include 'config.php';

// ตั้งค่าภาษาและโซนเวลา
mysqli_set_charset($conn, "utf8");
date_default_timezone_set('Asia/Bangkok');

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    // 1. เช็คว่ามีอีเมลนี้ในระบบไหม
    $result = mysqli_query($conn, "SELECT * FROM users WHERE email = '$email'");
    
    if (mysqli_num_rows($result) > 0) {
        if ($new_password === $confirm_password) {
            
            // 2. ตรวจสอบความปลอดภัยรหัสผ่าน (Server-side)
            $pass_valid = true;
            if (strlen($new_password) < 8 || strlen($new_password) > 15) $pass_valid = false;
            if (!preg_match("/[0-9]/", $new_password)) $pass_valid = false;
            if (!preg_match("/[A-Z]/", $new_password)) $pass_valid = false;
            if (!preg_match("/[a-z]/", $new_password)) $pass_valid = false;

            if ($pass_valid) {
                // 3. เข้ารหัสรหัสผ่านใหม่
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                
                // 4. อัปเดตลงฐานข้อมูล
                $update = "UPDATE users SET password = '$hashed_password' WHERE email = '$email'";
                
                if (mysqli_query($conn, $update)) {
                    $success = "เปลี่ยนรหัสผ่านสำเร็จ! <a href='เข้าสู่ระบบ.php'>คลิกเพื่อเข้าสู่ระบบ</a>";
                } else {
                    $error = "เกิดข้อผิดพลาด: " . mysqli_error($conn);
                }
            } else {
                $error = "รหัสผ่านใหม่ไม่ผ่านเงื่อนไขความปลอดภัย";
            }
        } else {
            $error = "รหัสผ่านใหม่ไม่ตรงกัน";
        }
    } else {
        $error = "ไม่พบอีเมลนี้ในระบบ";
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>ลืมรหัสผ่าน - MooJomKep</title>
  <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600&display=swap" rel="stylesheet">
  <link rel="icon" type="image/png" href="Moo.png">
  <style>
    body { 
        font-family: 'Kanit', sans-serif; 
        background: linear-gradient(to right, #ff99cc, #ff6699); 
        display: flex; 
        justify-content: center; 
        align-items: center; 
        min-height: 100vh; 
        margin: 0; 
        padding: 20px;
    }
    .container { 
        background: #fff; 
        padding: 40px; 
        border-radius: 15px; 
        width: 100%; 
        max-width: 380px; 
        text-align: center; 
        box-shadow: 0 5px 15px rgba(0,0,0,0.2); 
    }
    h2 { color: #ff6699; margin-top: 0; margin-bottom: 20px; }
    form { display: flex; flex-direction: column; gap: 15px; }
    
    .input-group { position: relative; width: 100%; }

    input { 
        width: 100%; 
        padding: 12px 40px 12px 15px; 
        border: 1px solid #ccc; 
        border-radius: 8px; 
        font-family: 'Kanit', sans-serif;
        box-sizing: border-box; 
        transition: border-color 0.3s;
    }
    input:focus { outline: none; border-color: #ff6699; }

    .toggle-password {
        position: absolute;
        right: 12px;
        top: 50%;
        transform: translateY(-50%);
        cursor: pointer;
        width: 22px;
        height: 22px;
        fill: none;
        stroke: #aaa;
        stroke-width: 2;
        stroke-linecap: round;
        stroke-linejoin: round;
        transition: stroke 0.3s;
    }
    .toggle-password:hover { stroke: #ff6699; }

    button { 
        padding: 12px; 
        border: none; 
        border-radius: 25px; 
        background: #ff6699; 
        color: #fff; 
        font-weight: bold; 
        cursor: pointer; 
        font-family: 'Kanit', sans-serif;
        font-size: 1rem;
        transition: background 0.3s;
    }
    button:hover { background: #e65585; }
    button:disabled { background: #ffb3d9; cursor: not-allowed; }

    .error { color: red; font-size: 0.9rem; background-color: #ffe6e6; padding: 8px; border-radius: 5px; margin-bottom: 10px; }
    .success { color: green; font-size: 0.9rem; background-color: #e6ffe6; padding: 8px; border-radius: 5px; margin-bottom: 10px; }
    .success a { color: #008000; font-weight: bold; }

    /* Password Strength Meter */
    .strength-container {
        margin-top: -10px;
        margin-bottom: 5px;
        text-align: left;
    }
    .strength-bar-bg {
        width: 100%;
        height: 6px;
        background-color: #eee;
        border-radius: 3px;
        overflow: hidden;
        margin-bottom: 5px;
    }
    .strength-bar-fill {
        height: 100%;
        width: 0%;
        background-color: #ff3366;
        transition: width 0.3s, background-color 0.3s;
    }
    .strength-text {
        font-size: 0.8rem;
        text-align: right;
        color: #888;
        font-weight: 500;
    }

    /* Validation List */
    .validation-box {
        background: #f9f9f9;
        padding: 10px 15px;
        border-radius: 8px;
        font-size: 0.8rem;
        color: #666;
        text-align: left;
    }
    .validation-item {
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 4px 0;
    }
    .validation-item svg { width: 14px; height: 14px; fill: #ccc; }
    .validation-item.valid { color: #28a745; }
    .validation-item.valid svg { fill: #28a745; }
  </style>
</head>
<body>
  <div class="container">
    <h2>ตั้งรหัสผ่านใหม่</h2>
    <?php if($error) echo "<div class='error'>$error</div>"; ?>
    <?php if($success) echo "<div class='success'>$success</div>"; ?>
    
    <form method="POST">
      <div class="input-group">
        <input type="email" name="email" placeholder="กรอกอีเมลของคุณ" required>
      </div>

      <div class="input-group">
        <input type="password" name="new_password" id="new_password" placeholder="รหัสผ่านใหม่" required>
        <svg class="toggle-password" id="toggleNew" viewBox="0 0 24 24" onclick="toggleVisibility('new_password', 'toggleNew')">
            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
            <circle cx="12" cy="12" r="3"></circle>
        </svg>
      </div>

      <div class="strength-container" id="strengthContainer" style="display:none;">
          <div class="strength-bar-bg">
              <div class="strength-bar-fill" id="strengthBar"></div>
          </div>
          <div class="strength-text" id="strengthText">ความยาก: -</div>
      </div>

      <div class="validation-box">
          <div class="validation-item" id="rule-length"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/></svg> ความยาว 8 - 15 ตัวอักษร</div>
          <div class="validation-item" id="rule-number"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/></svg> มีตัวเลขอย่างน้อย 1 ตัว</div>
          <div class="validation-item" id="rule-upper"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/></svg> มีตัวพิมพ์ใหญ่อย่างน้อย 1 ตัว</div>
          <div class="validation-item" id="rule-lower"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/></svg> มีตัวพิมพ์เล็กอย่างน้อย 1 ตัว</div>
      </div>

      <div class="input-group">
        <input type="password" name="confirm_password" id="confirm_password" placeholder="ยืนยันรหัสผ่านใหม่" required>
        <svg class="toggle-password" id="toggleConfirm" viewBox="0 0 24 24" onclick="toggleVisibility('confirm_password', 'toggleConfirm')">
            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
            <circle cx="12" cy="12" r="3"></circle>
        </svg>
      </div>

      <button type="submit" id="submitBtn" disabled>เปลี่ยนรหัสผ่าน</button>
    </form>
    
    <div style="margin-top:20px;">
      <a href="เข้าสู่ระบบ.php" style="color:#ff6699; text-decoration:none; font-size:0.9rem; font-weight: bold;">กลับหน้าเข้าสู่ระบบ</a>
    </div>
  </div>

  <script>
    function toggleVisibility(inputId, iconId) {
        const input = document.getElementById(inputId);
        const icon = document.getElementById(iconId);
        
        if (input.type === "password") {
            input.type = "text";
            icon.innerHTML = `<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line>`;
        } else {
            input.type = "password";
            icon.innerHTML = `<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle>`;
        }
    }

    const newPassInput = document.getElementById('new_password');
    const submitBtn = document.getElementById('submitBtn');
    
    // Elements for Strength Meter
    const strengthContainer = document.getElementById('strengthContainer');
    const strengthBar = document.getElementById('strengthBar');
    const strengthText = document.getElementById('strengthText');

    function updateStatus(elementId, isValid) {
        const el = document.getElementById(elementId);
        if (isValid) {
            el.classList.add('valid');
            el.querySelector('svg').innerHTML = '<path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/>'; 
        } else {
            el.classList.remove('valid');
            el.querySelector('svg').innerHTML = '<circle cx="12" cy="12" r="10"/>'; 
        }
        return isValid;
    }

    newPassInput.addEventListener('input', function() {
        const val = this.value;
        
        // Show meter if typing
        if(val.length > 0) strengthContainer.style.display = 'block';
        else strengthContainer.style.display = 'none';

        let score = 0;
        
        // 1. Length 8-15
        const isLengthValid = val.length >= 8 && val.length <= 15;
        updateStatus('rule-length', isLengthValid);
        if(isLengthValid) score++;

        // 2. Number
        const hasNumber = /[0-9]/.test(val);
        updateStatus('rule-number', hasNumber);
        if(hasNumber) score++;

        // 3. Uppercase
        const hasUpper = /[A-Z]/.test(val);
        updateStatus('rule-upper', hasUpper);
        if(hasUpper) score++;

        // 4. Lowercase
        const hasLower = /[a-z]/.test(val);
        updateStatus('rule-lower', hasLower);
        if(hasLower) score++;

        // Overall Valid
        const isValid = isLengthValid && hasNumber && hasUpper && hasLower;

        // Strength Logic & Color Update
        if (score <= 2) {
            strengthBar.style.width = '33%';
            strengthBar.style.backgroundColor = '#ff4d4d'; // Red
            strengthText.textContent = 'ความยาก: ง่าย';
            strengthText.style.color = '#ff4d4d';
        } else if (score == 3 || (score == 4 && !isValid)) {
            strengthBar.style.width = '66%';
            strengthBar.style.backgroundColor = '#ffc107'; // Yellow
            strengthText.textContent = 'ความยาก: ปานกลาง';
            strengthText.style.color = '#ffc107';
        } else if (score == 4 && isValid) {
            strengthBar.style.width = '100%';
            strengthBar.style.backgroundColor = '#28a745'; // Green
            strengthText.textContent = 'ความยาก: ยาก';
            strengthText.style.color = '#28a745';
        }
        
        // Button Logic
        submitBtn.disabled = !isValid;
        submitBtn.style.opacity = isValid ? "1" : "0.6";
        submitBtn.style.cursor = isValid ? "pointer" : "not-allowed";
    });
  </script>
</body>
</html>