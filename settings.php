<?php
session_start();
include 'config.php';

// ตั้งค่าภาษาและโซนเวลา
mysqli_set_charset($conn, "utf8");
date_default_timezone_set('Asia/Bangkok');

// 1. ตรวจสอบการล็อกอิน
if (!isset($_SESSION['user_id'])) {
    header("Location: เข้าสู่ระบบ.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$username = $_SESSION['username']; 

$msg = "";
$msg_type = ""; 

// --- [LOGIC] บันทึกการตั้งค่า ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_settings'])) {
    // รับค่าจาก Checkbox (ถ้าติ๊ก = 1, ไม่ติ๊ก = 0)
    $notify_email = isset($_POST['notify_email']) ? 1 : 0;
    $notify_goal = isset($_POST['notify_goal']) ? 1 : 0;
    $dark_mode = isset($_POST['dark_mode']) ? 1 : 0;
    $language = mysqli_real_escape_string($conn, $_POST['language']);

    $sql_update = "UPDATE users SET 
                   notify_email = '$notify_email', 
                   notify_goal = '$notify_goal', 
                   dark_mode = '$dark_mode', 
                   language = '$language' 
                   WHERE user_id = '$user_id'";

    if (mysqli_query($conn, $sql_update)) {
        $msg = "บันทึกการตั้งค่าเรียบร้อยแล้ว";
        $msg_type = "success";
    } else {
        $msg = "เกิดข้อผิดพลาด: " . mysqli_error($conn);
        $msg_type = "error";
    }
}

// --- ดึงข้อมูลการตั้งค่าปัจจุบัน ---
$query_user = mysqli_query($conn, "SELECT * FROM users WHERE user_id = '$user_id'");
$user_data = mysqli_fetch_assoc($query_user);

// เตรียมค่าสำหรับแสดงผล (ถ้าไม่มีข้อมูลให้ใช้ค่า Default)
$val_notify_email = isset($user_data['notify_email']) ? $user_data['notify_email'] : 1;
$val_notify_goal = isset($user_data['notify_goal']) ? $user_data['notify_goal'] : 1;
$val_dark_mode = isset($user_data['dark_mode']) ? $user_data['dark_mode'] : 0;
$val_language = isset($user_data['language']) ? $user_data['language'] : 'th';

// ข้อมูลสำหรับ Sidebar
$user_email = !empty($user_data['email']) ? $user_data['email'] : 'ยังไม่ได้ระบุอีเมล';
$user_avatar = !empty($user_data['avatar']) ? $user_data['avatar'] : '';
$avatar_display_src = $user_avatar ? $user_avatar . "?v=" . time() : "";
$bg_style_profile = $user_avatar ? 'background: transparent;' : 'background: var(--primary-color); color: #fff;';
$bg_style_navbar = $user_avatar ? 'background: transparent;' : 'background: #fff; color: var(--primary-color);';

// Script Alert
$script_alert = "";
if ($msg != "") {
    $icon = $msg_type == 'success' ? '✅' : '❌';
    $script_alert = "<script>document.addEventListener('DOMContentLoaded', function() { setTimeout(function() { alert('$icon $msg'); }, 300); });</script>";
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>การตั้งค่า - MooJomKep</title>
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="Moo.png">
<style>
/* --- ธีมสีหลัก --- */
:root { --primary-color: #ff3399; --primary-hover: #e60080; --secondary-bg: #ffe6f2; --border-color: #ffcce6; --text-dark: #444; --text-light: #888; --radius-md: 12px; --radius-lg: 20px; }
html, body { 
    margin:0; padding:0; font-family:'Kanit',sans-serif; 
    background-color: #fff8fb; 
    background-image: radial-gradient(var(--secondary-bg) 1px, transparent 1px); 
    background-size: 20px 20px; 
    color: var(--text-dark); 
    display:flex; flex-direction:column; min-height:100vh; 
    overflow-x: hidden; /* ป้องกันสกรอลบาร์ด้านล่าง */
}

/* Navbar */
.navbar { background: var(--primary-color); display:flex; justify-content:space-between; align-items:center; padding: 10px 20px; position:sticky; top:0; z-index:1000; box-shadow: 0 4px 10px rgba(0,0,0,0.1); }
.navbar .logo { font-size:1.8rem; font-weight:600; color:#fff; text-decoration:none; text-shadow: 1px 1px 2px rgba(0,0,0,0.1); }
.navbar ul { list-style:none; margin:0; padding:0; display:flex; align-items:center; gap:10px; }
.navbar ul li { position: relative; }
.navbar ul li a { color:#fff; text-decoration:none; padding:8px 15px; display:block; font-weight:500; border-radius: 20px; transition: all 0.2s; }
.navbar ul li a:hover { background: rgba(255,255,255,0.2); }
.navbar ul > li > a.active { background: rgba(255,255,255,0.3); font-weight: 600; box-shadow: 0 2px 5px rgba(0,0,0,0.05); }
.navbar ul li .btn-special { background:#fff; color:var(--primary-color); box-shadow: 0 2px 5px rgba(0,0,0,0.1); }

/* Dropdown */
.nav-arrow { width: 14px; height: 14px; fill: none; stroke: #fff; stroke-width: 2.5; stroke-linecap: round; stroke-linejoin: round; transition: transform 0.3s ease; margin-left: 5px; }
.dropdown.open .nav-arrow { transform: rotate(180deg); }
.navbar ul li a.has-arrow { display: flex; align-items: center; gap: 4px; }
.dropdown-content { display:block; position:absolute; background:#fff; min-width:220px; top: 100%; left: 0; margin-top: 10px; border-radius: 12px; box-shadow: 0 5px 15px rgba(0,0,0,0.15); z-index:1000; max-height:0; opacity:0; visibility: hidden; overflow:hidden; transition: all 0.3s ease; border: 1px solid var(--border-color); }
.navbar ul li:last-child .dropdown-content, #avatarDropdown .dropdown-content { left: auto; right: 0; }
.dropdown-content a { color: var(--text-dark) !important; font-weight: 400 !important; font-size: 0.95rem; padding:12px 20px; white-space: nowrap; display: block !important; text-decoration: none; box-shadow: none !important; border-radius: 0 !important; }
.dropdown-content a:hover { background: var(--secondary-bg) !important; color: var(--primary-color) !important; }
.dropdown-content a.active { background: transparent !important; color: var(--primary-color) !important; font-weight: 600; }
.dropdown.open .dropdown-content { max-height:500px; opacity:1; visibility: visible; padding: 5px 0; margin-top: 10px; }

.user-avatar { width:40px; height:40px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-weight:600; cursor:pointer; border: none; box-shadow: 0 2px 5px rgba(0,0,0,0.1); overflow: hidden; }
.user-avatar img { width:100%; height:100%; object-fit:cover; }
.navbar .user-avatar { border: none; }

.navbar-toggle { display:none; flex-direction:column; cursor:pointer; }
.navbar-toggle span { height:3px; width:25px; background:#fff; margin:3px 0; border-radius:2px; transition:all 0.3s; }
.navbar-toggle.active span:nth-child(1) { transform:rotate(45deg) translate(5px,5px); }
.navbar-toggle.active span:nth-child(2) { opacity:0; }
.navbar-toggle.active span:nth-child(3) { transform:rotate(-45deg) translate(7px,-7px); }

/* Layout Grid */
main { flex:1; padding: 30px 20px; display: flex; flex-direction: column; align-items: center; max-width: 100%; box-sizing: border-box; }
.account-grid { display: grid; grid-template-columns: 280px 1fr; gap: 25px; width: 100%; max-width: 1100px; }

/* Card Styles */
.card { 
    background: #fff; 
    border-radius: 20px; 
    box-shadow: 0 4px 20px rgba(255, 51, 153, 0.15); 
    padding: 30px; 
    position: relative; 
    height: fit-content; 
    min-width: 0; /* แก้ปัญหา Layout พังในมือถือ */
    word-wrap: break-word;
}

/* Sidebar */
.sidebar-header { text-align: center; padding-bottom: 20px; margin-bottom: 20px; border-bottom: 1px solid #eee; }
.sidebar-avatar-preview { width: 90px; height: 90px; border-radius: 50%; font-size: 2.5rem; font-weight: 600; margin: 0 auto 15px; display: flex; align-items: center; justify-content: center; overflow: hidden; }
.sidebar-avatar-preview img { width: 100%; height: 100%; object-fit: cover; }
.sidebar-header h3 { margin: 0 0 5px; color: var(--text-dark); font-size: 1.2rem; }
.sidebar-header p { margin: 0; color: #888; font-size: 0.9rem; }
.sidebar-menu { list-style: none; padding: 0; margin: 0; }
.sidebar-menu li a { display: block; padding: 12px 15px; color: var(--text-dark); text-decoration: none; border-radius: 12px; transition: all 0.2s; font-weight: 500; margin-bottom: 5px; }
.sidebar-menu li a:hover { background: var(--secondary-bg); color: var(--primary-color); }
.sidebar-menu li a.active { background: var(--primary-color); color: #fff; box-shadow: 0 4px 10px rgba(255, 51, 153, 0.3); }

/* Content Styles */
h2.main-title { text-align: left; color: #ff3366; margin-top: 0; margin-bottom: 20px; font-size: 1.8rem; padding-bottom: 15px; border-bottom: 1px solid #eee; font-weight: 600; }
.settings-section { margin-bottom: 30px; }
.settings-header { font-size: 1.1rem; font-weight: 600; color: #333; margin-bottom: 15px; display: flex; align-items: center; gap: 8px; }
.settings-list { display: flex; flex-direction: column; gap: 0; border: 1px solid #eee; border-radius: 12px; overflow: hidden; }
.settings-item { display: flex; justify-content: space-between; align-items: center; padding: 15px 20px; background: #fff; border-bottom: 1px solid #eee; transition: 0.2s; }
.settings-item:last-child { border-bottom: none; }
.settings-item:hover { background: #fafafa; }
.settings-info { padding-right: 10px; }
.settings-info h4 { margin: 0 0 5px; font-size: 1rem; color: #444; font-weight: 500; }
.settings-info p { margin: 0; font-size: 0.85rem; color: #888; }

/* Toggle Switch */
.toggle-switch { position: relative; display: inline-block; width: 50px; height: 26px; flex-shrink: 0; }
.toggle-switch input { opacity: 0; width: 0; height: 0; }
.slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: #ccc; transition: .4s; border-radius: 34px; }
.slider:before { position: absolute; content: ""; height: 20px; width: 20px; left: 3px; bottom: 3px; background-color: white; transition: .4s; border-radius: 50%; box-shadow: 0 2px 4px rgba(0,0,0,0.2); }
input:checked + .slider { background-color: var(--primary-color); }
input:checked + .slider:before { transform: translateX(24px); }

/* Select Box */
.form-select { padding: 8px 30px 8px 12px; border-radius: 8px; border: 1px solid #ddd; font-family: 'Kanit'; font-size: 0.9rem; color: #555; background: #fff url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%23343a40' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M2 5l6 6 6-6'/%3e%3c/svg%3e") no-repeat right 0.75rem center/16px 12px; appearance: none; cursor: pointer; }
.form-select:focus { outline: none; border-color: var(--primary-color); }

.btn-save-settings { width: 100%; background: var(--primary-color); color: #fff; border: none; padding: 15px; border-radius: 12px; font-size: 1rem; font-weight: 600; cursor: pointer; margin-top: 10px; transition: 0.3s; box-shadow: 0 4px 15px rgba(255, 51, 153, 0.2); }
.btn-save-settings:hover { background: var(--primary-hover); transform: translateY(-2px); }

footer { text-align:center; background: var(--primary-color); color: #fff; padding:20px; margin-top:auto; border-top: 1px solid #eee; font-size: 0.9rem; }

/* === Responsive === */
@media(max-width:768px){
  .navbar ul { position:absolute; top:100%; left:0; right:0; flex-direction:column; background:var(--primary-color); padding:20px; display:none; clip-path: polygon(0 0, 100% 0, 100% 0, 0 0); transition: 0.4s; }
  .navbar ul.show { display:flex; clip-path: polygon(0 0, 100% 0, 100% 100%, 0 100%); }
  .navbar-toggle { display:flex; }
  .navbar ul li { width: 100%; position: static; }
  .navbar ul li a.has-arrow { justify-content: space-between; }
  
  .dropdown-content { position: relative; width: 95%; margin: 5px auto; box-shadow: none; background: #fff; border: 1px solid var(--border-color); top: 0; opacity: 0; max-height: 0; visibility: hidden; }
  .dropdown.open .dropdown-content { opacity: 1; max-height: 500px; visibility: visible; padding: 5px 0; margin-top: 5px; }

  .account-grid { padding: 0; gap: 15px; }
  .card { padding: 20px; }
}

@media(max-width:900px){
    .account-grid { grid-template-columns: 1fr; }
    .sidebar-header { display: flex; align-items: center; gap: 15px; text-align: left; }
    .sidebar-avatar-preview { margin: 0; width: 60px; height: 60px; font-size: 1.5rem; }
}
</style>
</head>
<body>

<nav class="navbar">
  <a href="หน้าแรก.php" class="logo">MooJomKep</a>
  <div class="navbar-toggle" id="navbarToggle">
    <span></span><span></span><span></span>
  </div>
  <ul id="navbarMenu">
    <li><a href="หน้าแรก.php">หน้าแรก</a></li>
    <li class="dropdown">
      <a href="#" class="has-arrow">ออมเงิน <svg class="nav-arrow" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"></polyline></svg></a>
      <div class="dropdown-content">
        <a href="เป้าหมายที่ต้องการออม.php">เป้าหมายที่ต้องการออม</a>
        <a href="หยอดเงินเข้ากระปุก.php">หยอดเงินเข้ากระปุก</a>
        <a href="เป้าหมายที่สำเร็จ.php">เป้าหมายที่สำเร็จ</a>
      </div>
    </li>
    <li><a href="รายรับ-รายจ่าย.php">รายรับ-รายจ่าย</a></li>
    <li class="dropdown">
      <a href="#" class="has-arrow">ภาพรวม <svg class="nav-arrow" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"></polyline></svg></a>
      <div class="dropdown-content">
        <a href="สถิติ.php">สถิติ</a>
        <a href="เลเวล.php">เลเวล</a>
        <a href="เหรียญตรา.php">เหรียญตรา</a>
      </div>
    </li>
    <li><a href="ภารกิจ.php">ภารกิจ</a></li>
    <li id="loginLi" style="position: relative;">
      <div class="dropdown" id="avatarDropdown">
          <div class="user-avatar" style="<?php echo $bg_style_navbar; ?>">
            <?php echo $user_avatar ? "<img src='$avatar_display_src'>" : strtoupper(substr($username, 0, 1)); ?>
          </div>
          <div class="dropdown-content">
            <a href="บัญชีของฉัน.php" class="active">บัญชีของฉัน</a>
            <a href="ออกจากระบบ.php" onclick="return confirm('คุณต้องการออกจากระบบใช่หรือไม่?')">ออกจากระบบ</a>
          </div>
        </div>
    </li>
  </ul>
</nav>

<main>
    <div class="account-grid">
        <div class="card">
            <div class="sidebar-header">
                <div class="sidebar-avatar-preview" style="<?php echo $bg_style_profile; ?>">
                     <?php echo $user_avatar ? "<img src='$avatar_display_src'>" : strtoupper(substr($username, 0, 1)); ?>
                </div>
                <div>
                    <h3><?php echo $username; ?></h3>
                    <p><?php echo $user_email; ?></p>
                </div>
            </div>
            <ul class="sidebar-menu">
                <li><a href="บัญชีของฉัน.php">ข้อมูลส่วนตัว</a></li>
                <li><a href="ประวัติการเข้าสู่ระบบ.php">ประวัติการเข้าสู่ระบบ</a></li>
                <li><a href="settings.php" class="active">การตั้งค่า</a></li>
                <li><a href="ช่วยเหลือ.php">ช่วยเหลือ</a></li>
            </ul>
        </div>

        <div class="card">
            <h2 class="main-title">การตั้งค่า</h2>
            
            <form method="POST">
                
                <div class="settings-section">
                    <div class="settings-header">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
                        การแจ้งเตือน
                    </div>
                    <div class="settings-list">
                        <div class="settings-item">
                            <div class="settings-info">
                                <h4>แจ้งเตือนทางอีเมล</h4>
                                <p>รับข่าวสารและสรุปยอดการออมประจำสัปดาห์</p>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="notify_email" <?php echo $val_notify_email ? 'checked' : ''; ?>>
                                <span class="slider"></span>
                            </label>
                        </div>
                        <div class="settings-item">
                            <div class="settings-info">
                                <h4>แจ้งเตือนเป้าหมาย</h4>
                                <p>แจ้งเตือนเมื่อออมเงินครบตามเป้าหมาย</p>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="notify_goal" <?php echo $val_notify_goal ? 'checked' : ''; ?>>
                                <span class="slider"></span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="settings-section">
                    <div class="settings-header">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="5"></circle><line x1="12" y1="1" x2="12" y2="3"></line><line x1="12" y1="21" x2="12" y2="23"></line><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line><line x1="1" y1="12" x2="3" y2="12"></line><line x1="21" y1="12" x2="23" y2="12"></line><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line></svg>
                        การแสดงผล
                    </div>
                    <div class="settings-list">
                        <div class="settings-item">
                            <div class="settings-info">
                                <h4>โหมดกลางคืน (Dark Mode)</h4>
                                <p>เปลี่ยนธีมเว็บไซต์เป็นสีโทนเข้ม</p>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="dark_mode" <?php echo $val_dark_mode ? 'checked' : ''; ?>>
                                <span class="slider"></span>
                            </label>
                        </div>
                        <div class="settings-item">
                            <div class="settings-info">
                                <h4>ภาษา (Language)</h4>
                                <p>เลือกภาษาที่ต้องการแสดงผล</p>
                            </div>
                            <select name="language" class="form-select">
                                <option value="th" <?php echo $val_language == 'th' ? 'selected' : ''; ?>>ไทย (Thai)</option>
                                <option value="en" <?php echo $val_language == 'en' ? 'selected' : ''; ?>>English</option>
                            </select>
                        </div>
                    </div>
                </div>

                <button type="submit" name="save_settings" class="btn-save-settings">บันทึกการตั้งค่า</button>
            </form>
        </div>
    </div>
</main>

<footer>
  <p>© 2025 MooJomKep — เว็บไซต์ออมเงินสำหรับนักศึกษา</p>
  <p style="font-size: 0.8rem; margin-top: 5px;">Contact : Facebook: MooJomKep | Moojomkep@gmail.com | Bangkok, Thailand</p>
</footer>

<?php echo $script_alert; ?>

<script src="timer.js"></script>

<script>
// Navbar & Dropdown
const navbarToggle = document.getElementById("navbarToggle");
const navbarMenu = document.getElementById("navbarMenu");
navbarToggle.addEventListener("click", ()=>{
  navbarMenu.classList.toggle("show");
  navbarToggle.classList.toggle("active");
});
document.querySelectorAll('.dropdown').forEach(drop => {
    let timeout;
    drop.addEventListener('mouseenter', () => { clearTimeout(timeout); timeout = setTimeout(() => { drop.classList.add('open'); }, 150); });
    drop.addEventListener('mouseleave', () => { clearTimeout(timeout); timeout = setTimeout(() => { drop.classList.remove('open'); }, 150); });
});
</script>
</body>
</html>