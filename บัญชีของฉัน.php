<?php
session_start();
include 'config.php';

// ตั้งค่าภาษาและโซนเวลา
mysqli_set_charset($conn, "utf8");
date_default_timezone_set('Asia/Bangkok');

// 1. ตรวจสอบการล็อกอิน (ใช้ user_id)
if (!isset($_SESSION['user_id'])) {
    header("Location: เข้าสู่ระบบ.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$username = $_SESSION['username']; 

$msg = "";
$msg_type = ""; 

// --- [LOGIC] จัดการข้อมูล ---

// A. ลบรูปโปรไฟล์
if (isset($_POST['remove_avatar'])) {
    $sql_remove = "UPDATE users SET avatar = '' WHERE user_id = '$user_id'";
    if(mysqli_query($conn, $sql_remove)){
        $msg = "ลบรูปโปรไฟล์เรียบร้อยแล้ว";
        $msg_type = "success";
    } else {
        $msg = "เกิดข้อผิดพลาดในการลบรูป";
        $msg_type = "error";
    }
}

// B. เปลี่ยนรูปโปรไฟล์
if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] == 0) {
    $target_dir = "uploads/";
    if (!file_exists($target_dir)) { mkdir($target_dir, 0777, true); }
    
    $file_ext = strtolower(pathinfo($_FILES["avatar"]["name"], PATHINFO_EXTENSION));
    $new_filename = "user_" . $user_id . "_" . time() . "." . $file_ext;
    $target_file = $target_dir . $new_filename;
    
    $allowed_types = array("jpg", "jpeg", "png", "gif", "webp");
    if (in_array($file_ext, $allowed_types)) {
        if (move_uploaded_file($_FILES["avatar"]["tmp_name"], $target_file)) {
            $sql_avatar = "UPDATE users SET avatar = '$target_file' WHERE user_id = '$user_id'";
            if(mysqli_query($conn, $sql_avatar)){
                $msg = "อัปเดตโปรไฟล์เรียบร้อย";
                $msg_type = "success";
            }
        } else {
            $msg = "เกิดข้อผิดพลาดในการอัปโหลด"; $msg_type = "error";
        }
    } else {
        $msg = "รองรับเฉพาะไฟล์รูปภาพเท่านั้น"; $msg_type = "error";
    }
}

// C. เปลี่ยนอีเมล
if (isset($_POST['update_email'])) {
    $new_email = mysqli_real_escape_string($conn, $_POST['email']);
    $sql_email = "UPDATE users SET email = '$new_email' WHERE user_id = '$user_id'";
    if(mysqli_query($conn, $sql_email)) {
        $msg = "อัปเดตอีเมลเรียบร้อย"; $msg_type = "success";
    } else {
        $msg = "เกิดข้อผิดพลาด: " . mysqli_error($conn); $msg_type = "error";
    }
}

// D. เปลี่ยนชื่อผู้ใช้
if (isset($_POST['update_username'])) {
    $new_username = mysqli_real_escape_string($conn, $_POST['new_username']);
    
    $check = mysqli_query($conn, "SELECT * FROM users WHERE username = '$new_username' AND user_id != '$user_id'");
    
    if(mysqli_num_rows($check) > 0) { 
        $msg = "ชื่อนี้มีคนใช้แล้ว"; $msg_type = "error"; 
    } else {
        $sql_update_user = "UPDATE users SET username = '$new_username' WHERE user_id = '$user_id'";
        
        if(mysqli_query($conn, $sql_update_user)) { 
            $_SESSION['username'] = $new_username; 
            $msg = "เปลี่ยนชื่อสำเร็จ"; 
            $msg_type = "success"; 
        } else { 
            $msg = "เกิดข้อผิดพลาด: " . mysqli_error($conn); 
            $msg_type = "error"; 
        }
    }
}

// E. เปลี่ยนรหัสผ่าน
if (isset($_POST['change_password'])) {
    $old_pass = mysqli_real_escape_string($conn, $_POST['old_password']);
    $new_pass = mysqli_real_escape_string($conn, $_POST['new_password']);
    
    $pass_valid = true;
    if (strlen($new_pass) < 8 || strlen($new_pass) > 15) $pass_valid = false;
    if (!preg_match("/[0-9]/", $new_pass)) $pass_valid = false;
    if (!preg_match("/[A-Z]/", $new_pass)) $pass_valid = false;
    if (!preg_match("/[a-z]/", $new_pass)) $pass_valid = false;

    if (!$pass_valid) {
        $msg = "รหัสผ่านใหม่ไม่ผ่านเงื่อนไขความปลอดภัย";
        $msg_type = "error";
    } else {
        $row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT password FROM users WHERE user_id = '$user_id'"));
        
        if (password_verify($old_pass, $row['password'])) { 
            $new_pass_hashed = password_hash($new_pass, PASSWORD_DEFAULT);
            if(mysqli_query($conn, "UPDATE users SET password = '$new_pass_hashed' WHERE user_id = '$user_id'")){
                $msg = "เปลี่ยนรหัสผ่านเรียบร้อย"; $msg_type = "success";
            }
        } else { 
            $msg = "รหัสผ่านเดิมไม่ถูกต้อง"; $msg_type = "error"; 
        }
    }
}

// F. Toggle Newsletter (AJAX)
if (isset($_POST['toggle_newsletter'])) {
    $status = $_POST['newsletter_status'] == 'true' ? 1 : 0;
    mysqli_query($conn, "UPDATE users SET newsletter = '$status' WHERE user_id = '$user_id'");
    exit();
}

// G. ลบบัญชีผู้ใช้ (ย้ายมาจากความปลอดภัย.php)
if (isset($_POST['delete_account'])) {
    $confirm_delete_pass = mysqli_real_escape_string($conn, $_POST['delete_password']);
    
    $query = mysqli_query($conn, "SELECT password FROM users WHERE user_id = '$user_id'");
    $row = mysqli_fetch_assoc($query);

    if (password_verify($confirm_delete_pass, $row['password'])) {
        // ลบข้อมูลที่เกี่ยวข้องทั้งหมด
        mysqli_query($conn, "DELETE FROM savings WHERE user_id = '$user_id'");
        mysqli_query($conn, "DELETE FROM goals WHERE user_id = '$user_id'");
        mysqli_query($conn, "DELETE FROM missions_log WHERE user_id = '$user_id'");
        
        // ลบ User
        if(mysqli_query($conn, "DELETE FROM users WHERE user_id = '$user_id'")) {
            session_destroy();
            echo "<script>alert('บัญชีของคุณถูกลบเรียบร้อยแล้ว'); window.location='เข้าสู่ระบบ.php';</script>";
            exit();
        }
    } else {
        $msg = "รหัสผ่านไม่ถูกต้อง ไม่สามารถลบบัญชีได้";
        $msg_type = "error";
    }
}

// --- ดึงข้อมูลผู้ใช้ล่าสุด ---
$result_user = mysqli_query($conn, "SELECT * FROM users WHERE user_id = '$user_id'");
$user_data = mysqli_fetch_assoc($result_user);

$username = $user_data['username']; 
$user_email = !empty($user_data['email']) ? $user_data['email'] : 'ยังไม่ได้ระบุอีเมล';
$user_avatar = !empty($user_data['avatar']) ? $user_data['avatar'] : '';
$avatar_display_src = $user_avatar ? $user_avatar . "?v=" . time() : "";

$bg_style_profile = $user_avatar ? 'background: transparent;' : 'background: var(--primary-color); color: #fff;';
$bg_style_navbar = $user_avatar ? 'background: transparent;' : 'background: #fff; color: var(--primary-color);';

if (!empty($user_data['created_at'])) {
    $ts = strtotime($user_data['created_at']);
    $thai_year = date('Y', $ts) + 543;
    $member_since = date('d/m/', $ts) . $thai_year;
} else {
    $member_since = date('d/m/') . (date('Y') + 543);
}
$newsletter_checked = ($user_data['newsletter'] == 1) ? 'checked' : '';

$script_alert = "";
if ($msg != "") {
    $icon = $msg_type == 'success' ? '✅ ' : '❌ ';
    $script_alert = "<script>
        document.addEventListener('DOMContentLoaded', function() {
            setTimeout(function() { alert('$icon$msg'); }, 300);
        });
    </script>";
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>บัญชีของฉัน - MooJomKep</title>
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="Moo.png">
<style>
/* CSS Styles */
:root { --primary-color: #ff3399; --primary-hover: #e60080; --secondary-bg: #ffe6f2; --border-color: #ffcce6; --text-dark: #444; --text-light: #888; --radius-md: 12px; --radius-lg: 20px; }
html, body { margin:0; padding:0; font-family:'Kanit',sans-serif; background-color: #fff8fb; background-image: radial-gradient(var(--secondary-bg) 1px, transparent 1px); background-size: 20px 20px; color: var(--text-dark); display:flex; flex-direction:column; min-height:100vh; }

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

/* User Avatar */
.user-avatar { 
    width:40px; height:40px; border-radius:50%; 
    display:flex; align-items:center; justify-content:center; 
    font-weight:600; cursor:pointer; 
    border: none;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1); 
    overflow: hidden; 
}
.user-avatar img { width:100%; height:100%; object-fit:cover; }
.navbar .user-avatar { border: none; }

.navbar-toggle { display:none; flex-direction:column; cursor:pointer; }
.navbar-toggle span { height:3px; width:25px; background:#fff; margin:3px 0; border-radius:2px; transition:all 0.3s; }
.navbar-toggle.active span:nth-child(1) { transform:rotate(45deg) translate(5px,5px); }
.navbar-toggle.active span:nth-child(2) { opacity:0; }
.navbar-toggle.active span:nth-child(3) { transform:rotate(-45deg) translate(7px,-7px); }

/* Layout */
main { flex:1; padding: 30px 20px; display: flex; flex-direction: column; align-items: center; }
.account-grid { display: grid; grid-template-columns: 280px 1fr; gap: 25px; width: 100%; max-width: 1100px; }
.card { background: #fff; border-radius: 20px; box-shadow: 0 4px 20px rgba(255, 51, 153, 0.15); padding: 30px; position: relative; height: fit-content; min-width: 0; word-wrap: break-word; }

/* Sidebar */
.sidebar-header { text-align: center; padding-bottom: 20px; margin-bottom: 20px; border-bottom: 1px solid #eee; }
.sidebar-avatar-preview { 
    width: 90px; height: 90px; border-radius: 50%; 
    font-size: 2.5rem; font-weight: 600; 
    margin: 0 auto 15px; display: flex; align-items: center; justify-content: center; 
    border: none; box-shadow: none; overflow: hidden; 
}
.sidebar-avatar-preview img { width: 100%; height: 100%; object-fit: cover; }
.sidebar-header h3 { margin: 0 0 5px; color: var(--text-dark); font-size: 1.2rem; }
.sidebar-header p { margin: 0; color: #888; font-size: 0.9rem; }
.sidebar-menu { list-style: none; padding: 0; margin: 0; }
.sidebar-menu li a { display: block; padding: 12px 15px; color: var(--text-dark); text-decoration: none; border-radius: 12px; transition: all 0.2s; font-weight: 500; margin-bottom: 5px; }
.sidebar-menu li a:hover { background: var(--secondary-bg); color: var(--primary-color); }
.sidebar-menu li a.active { background: var(--primary-color); color: #fff; box-shadow: 0 4px 10px rgba(255, 51, 153, 0.3); }

/* Content */
h2.main-title { text-align: left; color: #ff3366; margin-top: 0; margin-bottom: 30px; font-size: 1.8rem; padding-bottom: 15px; border-bottom: 1px solid #eee; font-weight: 600; text-shadow: 1px 1px 0px #fff; }
h3.sub-title { margin-top: 20px; margin-bottom: 15px; font-size: 1.4rem; color: #333; font-weight: bold; }
.profile-section { display: flex; align-items: center; gap: 20px; padding: 20px; background: #fff8fb; border-radius: 12px; margin-bottom: 30px; border: 1px solid var(--border-color); }
.profile-avatar-large { 
    width: 80px; height: 80px; border-radius: 50%; 
    font-size: 2.5rem; font-weight: 600; 
    display: flex; align-items: center; justify-content: center; 
    border: none; box-shadow: none; overflow: hidden; flex-shrink: 0; 
}
.profile-avatar-large img { width: 100%; height: 100%; object-fit: cover; }
.profile-info { flex: 1; }
.profile-info h3 { margin: 0 0 5px; color: #333; font-size: 1.5rem; }
.profile-info p { margin: 0; color: #666; font-size: 0.95rem; }

.btn-primary { background: var(--primary-color); color: #fff; border: none; padding: 10px 20px; border-radius: 8px; font-size: 0.95rem; font-weight: 500; cursor: pointer; transition: all 0.3s; box-shadow: 0 4px 10px rgba(255, 51, 153, 0.2); white-space: nowrap; }
.btn-primary:hover { background: var(--primary-hover); transform: translateY(-2px); }
.btn-edit { background: var(--primary-color); border: none; color: #fff; padding: 8px 15px; border-radius: 8px; cursor: pointer; font-size: 0.9rem; transition: all 0.3s; font-weight: 500; }
.btn-edit:hover { background: var(--primary-hover); }

/* List */
.account-details-list { display: flex; flex-direction: column; gap: 0; }
.detail-row { display: flex; align-items: center; justify-content: space-between; padding: 15px 0; border-bottom: 1px solid #eee; }
.detail-row:last-child { border-bottom: none; }
.detail-label { font-weight: 600; color: #333; width: 150px; }
.detail-value { flex: 1; color: #666; display: flex; align-items: center; justify-content: space-between; gap: 10px;}

/* Toggle */
.toggle-switch { position: relative; display: inline-block; width: 46px; height: 24px; }
.toggle-switch input { opacity: 0; width: 0; height: 0; }
.slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: #ccc; transition: .4s; border-radius: 24px; }
.slider:before { position: absolute; content: ""; height: 18px; width: 18px; left: 3px; bottom: 3px; background-color: white; transition: .4s; border-radius: 50%; }
input:checked + .slider { background-color: var(--primary-color); }
input:checked + .slider:before { transform: translateX(22px); }

/* Danger Zone */
.danger-zone { margin-top: 40px; padding-top: 30px; border-top: 1px solid #eee; }
.danger-title { color: #dc3545; font-size: 1.2rem; font-weight: 600; margin-bottom: 10px; }
.danger-desc { color: #666; font-size: 0.9rem; margin-bottom: 20px; line-height: 1.5; }
.btn-danger { background: #fff; color: #dc3545; border: 1px solid #dc3545; padding: 10px 20px; border-radius: 8px; font-size: 0.95rem; cursor: pointer; transition: all 0.3s; font-weight: 500; }
.btn-danger:hover { background: #dc3545; color: #fff; }

/* --- Modals --- */
.modal { display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); justify-content:center; align-items:center; z-index:2000; }
.modal-content { background:#fff; padding:30px; border-radius: 12px; max-width:400px; width:90%; text-align:left; position: relative; }
.modal-content h3 { color: var(--primary-color); margin-top: 0; text-align: center; }

/* Input Group for Eye Icon */
.input-group { position: relative; width: 100%; margin-bottom: 15px; }
.modal-content input, .form-control { 
    width: 100%; 
    padding: 12px 40px 12px 15px; 
    margin-bottom: 0;
    border-radius: 8px; border:1px solid #ddd; 
    box-sizing: border-box; font-family:'Kanit'; 
}
.modal-content input:focus, .form-control:focus { border-color: var(--primary-color); outline: none; }

.toggle-password {
    position: absolute; right: 12px; top: 50%; transform: translateY(-50%);
    cursor: pointer; width: 20px; height: 20px; fill: none; stroke: #aaa; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; transition: stroke 0.3s;
}
.toggle-password:hover { stroke: var(--primary-color); }

/* Password Strength Meter */
.strength-container { margin-top: 5px; margin-bottom: 10px; }
.strength-bar-bg { width: 100%; height: 6px; background-color: #eee; border-radius: 3px; overflow: hidden; margin-bottom: 5px; }
.strength-bar-fill { height: 100%; width: 0%; background-color: #ff3366; transition: width 0.3s, background-color 0.3s; }
.strength-text { font-size: 0.8rem; text-align: right; color: #888; font-weight: 500; }

/* Validation List */
.validation-box {
    background: #f9f9f9; padding: 10px 15px; border-radius: 8px; font-size: 0.8rem; color: #666; margin-bottom: 15px;
}
.validation-item { display: flex; align-items: center; gap: 8px; margin: 4px 0; }
.validation-item svg { width: 14px; height: 14px; fill: #ccc; }
.validation-item.valid { color: #28a745; }
.validation-item.valid svg { fill: #28a745; }

.modal-actions { display: flex; gap: 10px; justify-content: center; margin-top: 20px; }
.btn-secondary { background: #eee; color: #555; border: none; padding: 10px 20px; border-radius: 30px; cursor: pointer; font-family: 'Kanit'; }
.btn-secondary:hover { background: #ddd; }
button:disabled { opacity: 0.6; cursor: not-allowed; }

/* Custom Profile Modal */
#editProfileModal { display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); justify-content:center; align-items:center; z-index:3000; backdrop-filter: blur(5px); }
.custom-modal-content {
    background: #fff; color: var(--text-dark); width: 320px; border-radius: 20px; padding: 25px;
    text-align: center; position: relative; box-shadow: 0 10px 40px rgba(255, 51, 153, 0.2);
    font-family: 'Kanit', sans-serif; border: 1px solid var(--border-color);
}
.custom-modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; }
.custom-modal-header h3 { margin: 0; font-size: 1.2rem; font-weight: 600; color: var(--primary-color); }
.close-modal-btn { font-size: 1.8rem; cursor: pointer; color: #ccc; line-height: 1; }
.close-modal-btn:hover { color: var(--primary-color); }
.three-dots { font-size: 1.5rem; cursor: pointer; color: #ccc; padding: 0 5px; }
.three-dots:hover { color: var(--primary-color); }
.remove-menu-dropdown { display: none; position: absolute; right: 0; top: 30px; background: #fff; border-radius: 12px; padding: 5px 0; box-shadow: 0 5px 15px rgba(0,0,0,0.1); width: 140px; text-align: left; z-index: 10; border: 1px solid #eee; }
.remove-menu-dropdown div { padding: 10px 15px; font-size: 0.9rem; color: #ff3366; cursor: pointer; font-weight: 500; }
.remove-menu-dropdown div:hover { background: #fff0f6; }
.custom-modal-body { display: flex; justify-content: center; margin-bottom: 30px; position: relative; }
.modal-avatar-wrapper { width: 130px; height: 130px; border-radius: 50%; overflow: hidden; border: none; display: flex; align-items: center; justify-content: center; font-size: 4rem; box-shadow: 0 4px 15px rgba(255, 51, 153, 0.15); }
.modal-avatar-wrapper img { width: 100%; height: 100%; object-fit: cover; }
.custom-modal-actions { display: flex; justify-content: space-around; align-items: flex-start; padding-top: 15px; border-top: 1px dashed var(--border-color); }
.action-item { display: flex; flex-direction: column; align-items: center; gap: 8px; cursor: pointer; transition: transform 0.2s; }
.action-item:hover { transform: translateY(-3px); }
.icon-circle { width: 55px; height: 55px; border-radius: 50%; border: 1px solid var(--border-color); background: #fff0f6; display: flex; align-items: center; justify-content: center; transition: 0.3s; color: var(--primary-color); }
.action-item:hover .icon-circle { background: var(--primary-color); color: #fff; box-shadow: 0 4px 10px rgba(255, 51, 153, 0.3); border-color: var(--primary-color); }
.icon-circle svg { width: 24px; height: 24px; fill: currentColor; }
.action-item span { font-size: 0.85rem; color: #666; font-weight: 500; }

/* Small Modals */
#emailModal .modal-content, #usernameModal .modal-content { text-align: center; }
#emailModal input, #usernameModal input { margin-bottom: 15px; }

footer { text-align:center; background: var(--primary-color); color: #fff; padding:20px; margin-top:auto; border-top: 1px solid #eee; font-size: 0.9rem; }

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
  .profile-section { flex-direction: column; text-align: center; }
  .detail-row { flex-direction: column; align-items: flex-start; gap: 8px; }
  .detail-value { width: 100%; }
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
                <li><a href="#" class="active">ข้อมูลส่วนตัว</a></li>
                <li><a href="ประวัติการเข้าสู่ระบบ.php">ประวัติการเข้าสู่ระบบ</a></li>
                <li><a href="settings.php">การตั้งค่า</a></li>
                <li><a href="ช่วยเหลือ.php">ช่วยเหลือ</a></li>
            </ul>
        </div>

        <div class="card">
            <h2 class="main-title">ข้อมูลบัญชี</h2>
            
            <div class="profile-section">
                <div class="profile-avatar-large" style="<?php echo $bg_style_profile; ?>">
                    <?php echo $user_avatar ? "<img src='$avatar_display_src'>" : strtoupper(substr($username, 0, 1)); ?>
                </div>
                <div class="profile-info">
                    <h3><?php echo $username; ?></h3>
                    <p>เป็นสมาชิกแล้ว <?php echo $member_since; ?></p>
                </div>
                
                <button class="btn-primary" onclick="openEditProfileModal()">แก้ไขโปรไฟล์</button>
            </div>

            <h3 class="sub-title">รายละเอียดบัญชี</h3>
            <div class="account-details-list">
                <div class="detail-row">
                    <span class="detail-label">อีเมล</span>
                    <div class="detail-value">
                        <span><?php echo $user_email; ?></span>
                        <button class="btn-edit" onclick="openModal('emailModal')">เปลี่ยน</button>
                    </div>
                </div>
                <div class="detail-row">
                    <span class="detail-label">ชื่อผู้ใช้</span>
                    <div class="detail-value">
                        <span><?php echo $username; ?></span>
                        <button class="btn-edit" onclick="openModal('usernameModal')">เปลี่ยน</button>
                    </div>
                </div>
                <div class="detail-row">
                    <span class="detail-label">รหัสผ่าน</span>
                    <div class="detail-value">
                        <span>********</span>
                        <button class="btn-edit" onclick="openModal('passwordModal')">เปลี่ยน</button>
                    </div>
                </div>
                <div class="detail-row">
                    <span class="detail-label">รับข่าวสาร</span>
                    <div class="detail-value">
                        <span style="font-size:0.9rem; color:#999;">รับแจ้งเตือนทางอีเมล</span>
                        <label class="toggle-switch">
                            <input type="checkbox" id="newsletterToggle" <?php echo $newsletter_checked; ?>>
                            <span class="slider"></span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="danger-zone">
                <h3 class="danger-title">ลบบัญชีผู้ใช้</h3>
                <p class="danger-desc">
                    เมื่อคุณลบบัญชี ข้อมูลทั้งหมดรวมถึง ประวัติการออม, เป้าหมาย, และเหรียญตรา จะถูกลบออกจากระบบถาวรและไม่สามารถกู้คืนได้
                </p>
                <button class="btn-danger" onclick="openModal('deleteModal')">ฉันต้องการลบบัญชี</button>
            </div>
        </div>
    </div>
</main>

<footer>
  <p>© 2025 MooJomKep — เว็บไซต์ออมเงินสำหรับนักศึกษา</p>
  <p style="font-size: 0.8rem; margin-top: 5px;">Contact : Facebook: MooJomKep | Moojomkep@gmail.com | Bangkok, Thailand</p>
</footer>

<div id="editProfileModal" class="custom-modal">
    <div class="custom-modal-content">
        <div class="custom-modal-header">
            <span class="close-modal-btn" onclick="closeEditModal()">&times;</span>
            <h3>เปลี่ยนรูปโปรไฟล์</h3>
            <div class="menu-dots-wrapper">
                <span class="three-dots" onclick="toggleRemoveMenu()">&#8942;</span>
                <div id="removeMenu" class="remove-menu-dropdown">
                    <div onclick="document.getElementById('removeAvatarForm').submit();">นำโปรไฟล์ออก</div>
                </div>
            </div>
        </div>
        <div class="custom-modal-body">
            <div class="modal-avatar-wrapper" style="<?php echo $bg_style_profile; ?>">
                <?php echo $user_avatar ? "<img src='$avatar_display_src'>" : strtoupper(substr($username, 0, 1)); ?>
            </div>
        </div>
        <div class="custom-modal-actions">
            <?php if($user_avatar): ?>
                <div class="action-item" onclick="window.open('<?php echo $user_avatar; ?>', '_blank')">
                    <div class="icon-circle icon-art">
                        <svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
                    </div>
                    <span>เรียกดูภาพ</span>
                </div>
             <?php else: ?>
                <div class="action-item" style="opacity:0.5; pointer-events:none;">
                    <div class="icon-circle icon-art">
                         <svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
                    </div>
                    <span>เรียกดูภาพ</span>
                </div>
             <?php endif; ?>
            <div class="action-item" onclick="document.getElementById('avatarUploadInput').click();">
                <div class="icon-circle icon-upload">
                    <svg viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                </div>
                <span>อัปโหลด</span>
            </div>
            <div class="action-item" onclick="document.getElementById('cameraInput').click();">
                <div class="icon-circle icon-camera">
                    <svg viewBox="0 0 24 24"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"></path><circle cx="12" cy="13" r="4"></circle></svg>
                </div>
                <span>ถ่ายภาพ</span>
            </div>
        </div>
    </div>
</div>

<form id="avatarForm" method="POST" enctype="multipart/form-data" style="display:none;">
    <input type="file" id="avatarUploadInput" name="avatar" accept="image/*" onchange="document.getElementById('avatarForm').submit();">
</form>
<form id="cameraForm" method="POST" enctype="multipart/form-data" style="display:none;">
    <input type="file" id="cameraInput" name="avatar" accept="image/*" capture="environment" onchange="document.getElementById('cameraForm').submit();">
</form>
<form id="removeAvatarForm" method="POST" style="display:none;">
    <input type="hidden" name="remove_avatar" value="1">
</form>

<div id="emailModal" class="modal">
    <div class="modal-content">
        <h3>เปลี่ยนอีเมล</h3>
        <form method="POST">
            <input type="email" name="email" placeholder="อีเมลใหม่" required value="<?php echo ($user_email != 'ยังไม่ได้ระบุอีเมล' ? $user_email : ''); ?>">
            <div class="modal-actions">
                <button type="submit" name="update_email" class="btn-primary">บันทึก</button>
                <button type="button" class="btn-secondary" onclick="closeModal('emailModal')">ยกเลิก</button>
            </div>
        </form>
    </div>
</div>

<div id="usernameModal" class="modal">
    <div class="modal-content">
        <h3>เปลี่ยนชื่อผู้ใช้</h3>
        <p style="font-size:0.8rem; color:#f00; margin-bottom:10px;">คำเตือน: การเปลี่ยนชื่อผู้ใช้จะอัปเดตข้อมูลการออมทั้งหมดของคุณด้วย</p>
        <form method="POST">
            <input type="text" name="new_username" placeholder="ชื่อผู้ใช้ใหม่" required value="<?php echo $username; ?>">
            <div class="modal-actions">
                <button type="submit" name="update_username" class="btn-primary">บันทึก</button>
                <button type="button" class="btn-secondary" onclick="closeModal('usernameModal')">ยกเลิก</button>
            </div>
        </form>
    </div>
</div>

<div id="passwordModal" class="modal">
    <div class="modal-content">
        <h3>เปลี่ยนรหัสผ่าน</h3>
        <form method="POST">
            <div class="input-group">
                <input type="password" name="old_password" id="old_password" placeholder="รหัสผ่านปัจจุบัน" required>
                <svg class="toggle-password" id="toggleOld" viewBox="0 0 24 24" onclick="toggleVisibility('old_password', 'toggleOld')">
                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                    <circle cx="12" cy="12" r="3"></circle>
                </svg>
            </div>
            
            <div class="input-group">
                <input type="password" name="new_password" id="new_password" placeholder="รหัสผ่านใหม่ (อย่างน้อย 4 ตัว)" required>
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

            <div class="modal-actions">
                <button type="submit" name="change_password" id="savePasswordBtn" class="btn-primary" disabled>บันทึก</button>
                <button type="button" class="btn-secondary" onclick="closeModal('passwordModal')">ยกเลิก</button>
            </div>
        </form>
    </div>
</div>

<div id="deleteModal" class="modal">
    <div class="modal-content" style="text-align: center;">
        <h3 style="color:#dc3545;">ยืนยันการลบบัญชี</h3>
        <p style="color:#666; margin-bottom:20px;">กรุณากรอกรหัสผ่านของคุณเพื่อยืนยันการลบบัญชีถาวร</p>
        <form method="POST">
            <input type="password" name="delete_password" class="form-control" placeholder="รหัสผ่านปัจจุบัน" required style="margin-bottom:15px;">
            <div class="modal-actions">
                <button type="submit" name="delete_account" class="btn-primary" style="background:#dc3545;">ยืนยันลบ</button>
                <button type="button" class="btn-secondary" onclick="closeModal('deleteModal')">ยกเลิก</button>
            </div>
        </form>
    </div>
</div>

<?php echo $script_alert; ?>
<script src="timer.js"></script>
<script>
// --- Toggle Password Logic ---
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

// --- Real-time Validation & Strength Meter ---
const newPassInput = document.getElementById('new_password');
const savePassBtn = document.getElementById('savePasswordBtn');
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

if(newPassInput) {
    newPassInput.addEventListener('input', function() {
        const val = this.value;
        
        // Toggle Meter Display
        if(val.length > 0) strengthContainer.style.display = 'block';
        else strengthContainer.style.display = 'none';

        let score = 0;

        // Rules Check
        const isLengthValid = val.length >= 8 && val.length <= 15;
        updateStatus('rule-length', isLengthValid);
        if(isLengthValid) score++;

        const hasNumber = /[0-9]/.test(val);
        updateStatus('rule-number', hasNumber);
        if(hasNumber) score++;

        const hasUpper = /[A-Z]/.test(val);
        updateStatus('rule-upper', hasUpper);
        if(hasUpper) score++;

        const hasLower = /[a-z]/.test(val);
        updateStatus('rule-lower', hasLower);
        if(hasLower) score++;

        const allValid = isLengthValid && hasNumber && hasUpper && hasLower;

        // Update Strength Meter UI
        if (score <= 2) {
            strengthBar.style.width = '33%';
            strengthBar.style.backgroundColor = '#ff4d4d'; // Red
            strengthText.textContent = 'ความยาก: ง่าย';
            strengthText.style.color = '#ff4d4d';
        } else if (score == 3 || (score == 4 && !allValid)) {
            strengthBar.style.width = '66%';
            strengthBar.style.backgroundColor = '#ffc107'; // Yellow
            strengthText.textContent = 'ความยาก: ปานกลาง';
            strengthText.style.color = '#ffc107';
        } else if (score == 4 && allValid) {
            strengthBar.style.width = '100%';
            strengthBar.style.backgroundColor = '#28a745'; // Green
            strengthText.textContent = 'ความยาก: ยาก';
            strengthText.style.color = '#28a745';
        }

        savePassBtn.disabled = !allValid;
    });
}

// --- Modal Logic ---
function openEditProfileModal() {
    document.getElementById("editProfileModal").style.display = "flex";
}
function closeEditModal() {
    document.getElementById("editProfileModal").style.display = "none";
    document.getElementById("removeMenu").style.display = "none"; 
}
function toggleRemoveMenu() {
    const menu = document.getElementById("removeMenu");
    menu.style.display = menu.style.display === "block" ? "none" : "block";
}

window.onclick = function(event) {
    const modal = document.getElementById("editProfileModal");
    const menu = document.getElementById("removeMenu");
    if (event.target == modal) { closeEditModal(); }
    if (!event.target.matches('.three-dots') && menu.style.display === "block") {
         menu.style.display = "none";
    }
}

function openModal(id) { document.getElementById(id).style.display = 'flex'; }
function closeModal(id) { document.getElementById(id).style.display = 'none'; }

// --- Toggle Newsletter (AJAX) ---
const newsletterToggle = document.getElementById('newsletterToggle');
if(newsletterToggle){
    newsletterToggle.addEventListener('change', function() {
        const isChecked = this.checked;
        const formData = new FormData();
        formData.append('toggle_newsletter', '1');
        formData.append('newsletter_status', isChecked);
        fetch('บัญชีของฉัน.php', { method: 'POST', body: formData });
    });
}

// --- Navbar & Dropdown ---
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