<?php
include 'config.php'; 
$errors = [];

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = mysqli_real_escape_string($conn, $_POST['username']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    // 1. ตรวจสอบรหัสผ่านไม่ตรงกัน
    if ($password !== $confirm_password) {
        array_push($errors, "รหัสผ่านและยืนยันรหัสผ่านไม่ตรงกัน");
    }

    // 2. ตรวจสอบเงื่อนไขความปลอดภัยของรหัสผ่าน (Server-side)
    if (strlen($password) < 8 || strlen($password) > 15) {
        array_push($errors, "รหัสผ่านต้องมีความยาว 8 - 15 ตัวอักษร");
    }
    if (!preg_match("/[0-9]/", $password)) {
        array_push($errors, "รหัสผ่านต้องมีตัวเลขอย่างน้อย 1 ตัว");
    }
    if (!preg_match("/[A-Z]/", $password)) {
        array_push($errors, "รหัสผ่านต้องมีตัวพิมพ์ใหญ่อย่างน้อย 1 ตัว");
    }
    if (!preg_match("/[a-z]/", $password)) {
        array_push($errors, "รหัสผ่านต้องมีตัวพิมพ์เล็กอย่างน้อย 1 ตัว");
    }

    // 3. เช็คข้อมูลซ้ำ (อีเมล หรือ ชื่อผู้ใช้)
    $check_query = "SELECT * FROM users WHERE email = '$email' OR username = '$username' LIMIT 1";
    $result_check = mysqli_query($conn, $check_query);
    $existing_user = mysqli_fetch_assoc($result_check);

    if ($existing_user) {
        if ($existing_user['email'] === $email) {
            array_push($errors, "อีเมลนี้มีในระบบแล้ว");
        }
        if ($existing_user['username'] === $username) {
            array_push($errors, "ชื่อผู้ใช้นี้มีคนใช้แล้ว กรุณาเปลี่ยนชื่อใหม่");
        }
    }

    // 4. บันทึกข้อมูล (สำคัญ: เข้ารหัสรหัสผ่าน)
    if (count($errors) == 0) {
        $password_hashed = password_hash($password, PASSWORD_DEFAULT);
        
        // กำหนด role เริ่มต้นเป็น 'user'
        $sql = "INSERT INTO users (username, email, password, role) VALUES ('$username', '$email', '$password_hashed', 'user')";
        
        if (mysqli_query($conn, $sql)) {
            echo "<script>alert('สมัครสมาชิกสำเร็จ! กรุณาเข้าสู่ระบบ'); window.location='เข้าสู่ระบบ.php';</script>";
            exit();
        } else {
            array_push($errors, "เกิดข้อผิดพลาดในการบันทึกข้อมูล: " . mysqli_error($conn));
        }
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>สมัครสมาชิก - MooJomKep</title>
  <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500&display=swap" rel="stylesheet">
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
    .form-container { 
        background: #fff; 
        padding: 40px; 
        border-radius: 20px; 
        width: 100%; 
        max-width: 400px; 
        box-shadow: 0 10px 25px rgba(0,0,0,0.15); 
    }
    h2 { 
        color: #ff3399; 
        text-align: center; 
        margin-top: 0;
        margin-bottom: 25px;
    }
    form { display: flex; flex-direction: column; gap: 15px; }
    
    .input-group { position: relative; width: 100%; }
    
    input { 
        width: 100%; 
        padding: 12px 40px 12px 15px; 
        border: 1px solid #ddd; 
        border-radius: 10px; 
        font-family: 'Kanit', sans-serif;
        box-sizing: border-box;
        transition: border-color 0.3s;
    }
    input:focus { outline: none; border-color: #ff3399; }

    /* Eye Icon Style */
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
        padding: 12px; 
        border: none; 
        border-radius: 25px; 
        background: #ff3399; 
        color: #fff; 
        font-weight: bold; 
        cursor: pointer; 
        font-family: 'Kanit', sans-serif;
        font-size: 1rem;
        transition: background 0.3s;
        margin-top: 10px;
    }
    button:hover { background: #e60073; }
    button:disabled { background: #ffb3d9; cursor: not-allowed; }

    .error-msg { 
        background-color: #ffe6e6; 
        color: #cc0000; 
        padding: 10px; 
        border-radius: 8px; 
        font-size: 0.85rem; 
        margin-bottom: 15px; 
        border-left: 4px solid #cc0000;
    }

    .links { margin-top: 20px; font-size: 0.9rem; text-align: center; }
    .links a { color: #ff3399; text-decoration: none; font-weight: 500; }
    .links a:hover { text-decoration: underline; }

    /* Password Strength Meter */
    .strength-container {
        margin-top: -10px;
        margin-bottom: 5px;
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
        margin-top: 5px;
    }
    .validation-item { display: flex; align-items: center; gap: 8px; margin: 4px 0; }
    .validation-item svg { width: 14px; height: 14px; fill: #ccc; }
    .validation-item.valid { color: #28a745; }
    .validation-item.valid svg { fill: #28a745; }
  </style>
</head>
<body>
  <div class="form-container">
    <h2>สมัครสมาชิก</h2>
    
    <?php if(!empty($errors)): ?>
        <div class="error-msg">
            <?php foreach ($errors as $err) echo "<div>• $err</div>"; ?>
        </div>
    <?php endif; ?>

    <form method="POST" id="registerForm">
      <div class="input-group">
        <input type="text" name="username" placeholder="ชื่อผู้ใช้" required value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
      </div>
      
      <div class="input-group">
        <input type="email" name="email" placeholder="อีเมล" required value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
      </div>

      <div class="input-group">
        <input type="password" name="password" id="password" placeholder="รหัสผ่าน" required>
        <svg class="toggle-password" id="togglePassword" viewBox="0 0 24 24" onclick="toggleVisibility('password', 'togglePassword')">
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
        <input type="password" name="confirm_password" id="confirm_password" placeholder="ยืนยันรหัสผ่าน" required>
        <svg class="toggle-password" id="toggleConfirm" viewBox="0 0 24 24" onclick="toggleVisibility('confirm_password', 'toggleConfirm')">
            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
            <circle cx="12" cy="12" r="3"></circle>
        </svg>
      </div>

      <button type="submit" id="submitBtn">สมัครสมาชิก</button>
    </form>
    
    <div class="links">
      <a href="เข้าสู่ระบบ.php">มีบัญชีแล้ว? เข้าสู่ระบบ</a>
    </div>
  </div> 
  
<script>
    // --- 1. Toggle Password (Updated Icon Logic) ---
    function toggleVisibility(inputId, iconId) {
        const input = document.getElementById(inputId);
        const icon = document.getElementById(iconId);
        
        if (input.type === "password") {
            // เปิดตา (Show Password) -> เปลี่ยนไอคอนเป็น "ตาขีดทับ"
            input.type = "text";
            icon.innerHTML = `
                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                <line x1="1" y1="1" x2="23" y2="23"></line>
            `;
        } else {
            // ปิดตา (Hide Password) -> เปลี่ยนไอคอนเป็น "ตาปกติ"
            input.type = "password";
            icon.innerHTML = `
                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                <circle cx="12" cy="12" r="3"></circle>
            `;
        }
    }

    // --- 2. Real-time Validation & Strength ---
    const passwordInput = document.getElementById('password');
    const submitBtn = document.getElementById('submitBtn');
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

    passwordInput.addEventListener('input', function() {
        const val = this.value;
        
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

        // Strength Logic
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

        submitBtn.disabled = !isValid;
        submitBtn.style.opacity = isValid ? "1" : "0.6";
    });

    // เริ่มต้นปิดปุ่ม
    submitBtn.disabled = true;
    submitBtn.style.opacity = "0.6";
</script>
</body>
</html>