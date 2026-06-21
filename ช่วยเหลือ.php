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

// --- [LOGIC] บันทึกข้อความสนับสนุน/แจ้งปัญหา ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_ticket'])) {
    $subject = mysqli_real_escape_string($conn, $_POST['subject']);
    $category = mysqli_real_escape_string($conn, $_POST['category']);
    $message = mysqli_real_escape_string($conn, $_POST['message']);

    $sql = "INSERT INTO support_tickets (user_id, subject, category, message) 
            VALUES ('$user_id', '$subject', '$category', '$message')";

    if (mysqli_query($conn, $sql)) {
        $msg = "ส่งข้อความเรียบร้อยแล้ว ทีมงานจะรีบตรวจสอบครับ";
        $msg_type = "success";
    } else {
        $msg = "เกิดข้อผิดพลาด: " . mysqli_error($conn);
        $msg_type = "error";
    }
}

// --- ดึงข้อมูลผู้ใช้เพื่อแสดงผลใน Sidebar/Navbar ---
$query_user = mysqli_query($conn, "SELECT * FROM users WHERE user_id = '$user_id'");
$user_data = mysqli_fetch_assoc($query_user);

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
<title>ศูนย์ช่วยเหลือ - MooJomKep</title>
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="Moo.png">
<style>
/* --- ธีมสีหลัก (ปรับให้เหมือน 3 ไฟล์มาตรฐาน) --- */
:root { --primary-color: #ff3399; --primary-hover: #e60080; --secondary-bg: #ffe6f2; --border-color: #ffcce6; --text-dark: #444; --text-light: #888; --radius-md: 12px; --radius-lg: 20px; }
html, body { 
    margin:0; padding:0; font-family:'Kanit',sans-serif; 
    background-color: #fff8fb; 
    background-image: radial-gradient(var(--secondary-bg) 1px, transparent 1px); 
    background-size: 20px 20px; 
    color: var(--text-dark); 
    display:flex; flex-direction:column; min-height:100vh; 
    overflow-x: hidden;
}

/* Navbar */
.navbar { background: var(--primary-color); display:flex; justify-content:space-between; align-items:center; padding: 10px 20px; position:sticky; top:0; z-index:1000; box-shadow: 0 4px 10px rgba(0,0,0,0.1); }
.navbar .logo { font-size:1.8rem; font-weight:600; color:#fff; text-decoration:none; text-shadow: 1px 1px 2px rgba(0,0,0,0.1); }
.navbar ul { list-style:none; margin:0; padding:0; display:flex; align-items:center; gap:10px; }
.navbar ul li { position: relative; }
.navbar ul li a { color:#fff; text-decoration:none; padding:8px 15px; display:block; font-weight:500; border-radius: 20px; transition: all 0.2s; }
.navbar ul li a:hover { background: rgba(255,255,255,0.2); }
.navbar ul > li > a.active { background: rgba(255,255,255,0.3); font-weight: 600; box-shadow: 0 2px 5px rgba(0,0,0,0.05); }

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

/* Avatar */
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
.card { background: #fff; border-radius: 20px; box-shadow: 0 4px 20px rgba(255, 51, 153, 0.15); padding: 30px; position: relative; height: fit-content; min-width: 0; word-wrap: break-word; }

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
h3.section-title { font-size: 1.2rem; color: #333; margin-bottom: 15px; font-weight: 600; display: flex; align-items: center; gap: 8px; }

/* FAQ Accordion */
.faq-container { margin-bottom: 40px; }
.faq-item { border: 1px solid #eee; border-radius: 12px; margin-bottom: 10px; overflow: hidden; background: #fff; transition: 0.3s; }
.faq-item:hover { box-shadow: 0 4px 10px rgba(0,0,0,0.05); }
.faq-item summary { padding: 15px 20px; cursor: pointer; font-weight: 500; color: #333; background-color: #fafafa; list-style: none; position: relative; display: flex; justify-content: space-between; align-items: center; }
.faq-item summary::-webkit-details-marker { display: none; }
.faq-item summary::after { content: '+'; font-size: 1.2rem; font-weight: bold; color: var(--primary-color); transition: 0.3s; }
.faq-item[open] summary::after { content: '-'; transform: rotate(180deg); }
.faq-content { padding: 15px 20px; color: #666; font-size: 0.95rem; line-height: 1.6; border-top: 1px solid #eee; background: #fff; }

/* Contact Form */
.form-group { margin-bottom: 20px; }
.form-group label { display: block; margin-bottom: 8px; font-weight: 500; color: #444; }
.form-control { width: 100%; padding: 12px 15px; border-radius: 8px; border: 1px solid #ddd; background: #fff; color: #444; font-family: 'Kanit'; box-sizing: border-box; font-size: 1rem; transition: 0.3s; }
.form-control:focus { outline: none; border-color: var(--primary-color); box-shadow: 0 0 0 3px rgba(255, 51, 153, 0.1); }
textarea.form-control { min-height: 120px; resize: vertical; }

.btn-send { width: 100%; background: var(--primary-color); color: #fff; border: none; padding: 12px; border-radius: 12px; font-size: 1rem; font-weight: 600; cursor: pointer; transition: 0.3s; box-shadow: 0 4px 15px rgba(255, 51, 153, 0.2); }
.btn-send:hover { background: var(--primary-hover); transform: translateY(-2px); }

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
            <a href="บัญชีของฉัน.php">บัญชีของฉัน</a>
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
                <li><a href="settings.php">การตั้งค่า</a></li>
                <li><a href="ช่วยเหลือ.php" class="active">ช่วยเหลือ</a></li>
            </ul>
        </div>

        <div class="card">
            <h2 class="main-title">ศูนย์ช่วยเหลือ</h2>
            
            <h3 class="section-title">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"></path><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                คำถามที่พบบ่อย (FAQ)
            </h3>
            
            <div class="faq-container">
                <details class="faq-item">
                    <summary>ฉันจะเริ่มออมเงินได้อย่างไร?</summary>
                    <div class="faq-content">
                        ไปที่เมนู "ออมเงิน" > "เป้าหมายที่ต้องการออม" แล้วกดปุ่ม "+ เพิ่มเป้าหมายใหม่" เพื่อสร้างกระปุกออมสินของคุณ จากนั้นคุณสามารถหยอดเงินเข้ากระปุกได้ที่เมนู "หยอดเงินเข้ากระปุก"
                    </div>
                </details>
                
                <details class="faq-item">
                    <summary>ใช้งานหน้าหยอดเงินเข้ากระปุกยังไง?</summary>
                    <div class="faq-content">
                        หน้า "หยอดเงินเข้ากระปุก" คือกระปุกเงินรวมของคุณ คุณสามารถเลือก <strong>"ฝากเงิน"</strong> เพื่อสะสมเงินไว้สำหรับซื้อสินค้าหรือบรรลุเป้าหมายที่ตั้งไว้ หรือเลือก <strong>"ถอนเงิน"</strong> ออกจากระบบ 
                        <br><br>
                        เมื่อคุณสะสมเงินในหน้านี้จนยอดรวมเพียงพอกับราคาสินค้าหรือเป้าหมายที่ตั้งไว้ เป้าหมายนั้นจะพร้อมให้คุณกดยืนยันความสำเร็จ และระบบจะนำเงินกองกลางตรงนี้ไปหักออกให้อัตโนมัติครับ
                    </div>
                </details>

                <details class="faq-item">
                    <summary>เมื่อทำการกดเลือกสินค้าในหน้าหยอดเงินเข้ากระปุก สินค้าที่เลือกไปอยู่ตรงไหน?</summary>
                    <div class="faq-content">
                        เมื่อคุณทำการกดเลือกเป้าหมายหรือซื้อสินค้าในหน้า "หยอดเงินเข้ากระปุก" สินค้าหรือเป้าหมายนั้นจะถูกย้ายไปที่หน้า <strong>"เป้าหมายที่สำเร็จ"</strong> (เมนูออมเงิน > เป้าหมายที่สำเร็จ) โดยจะอยู่ในสถานะ <strong>"รอการยืนยัน"</strong> เพื่อให้คุณสามารถตรวจสอบและกดยืนยันการหักเงินขั้นสุดท้าย หรือกดปุ่มคืนค่าเพื่อยกเลิกได้ครับ
                    </div>
                </details>

                <details class="faq-item">
                    <summary>ทำไมบางเป้าหมายถึงแสดงสถานะว่า "รอการยืนยัน"?</summary>
                    <div class="faq-content">
                        เมื่อคุณหยอดเงินเข้ากระปุกรวมจนยอดเงินมีมูลค่าเพียงพอสำหรับเป้าหมายที่คุณตั้งไว้ ระบบจะปรับสถานะของเป้าหมายนั้นเป็น "รอการยืนยัน" โดยคุณจะต้องไปที่หน้า "เป้าหมายที่สำเร็จ" เพื่อกดยืนยันรายการให้เสร็จสมบูรณ์ ระบบจึงจะทำการหักเงินออกจากกระปุกให้ครับ
                    </div>
                </details>

                <details class="faq-item">
                    <summary>หน้า "เป้าหมายที่สำเร็จ" มีไว้ทำไม และการคืนค่าคืออะไร?</summary>
                    <div class="faq-content">
                        หน้านี้จะเก็บรวบรวมเป้าหมายที่คุณเก็บเงินจนครบแล้ว (ทั้งที่รอยืนยัน และที่ยืนยันแล้ว) หากเป้าหมายอยู่ในสถานะ "รอยืนยัน" คุณสามารถเลือกกดยืนยันเพื่อบันทึกเป็นความสำเร็จ หรือกดปุ่ม <strong>"คืนค่า"</strong> เพื่อยกเลิกเป้าหมายนั้น และดึงเงินที่จองไว้กลับเข้าสู่กระปุกเงินรวมของคุณได้ครับ
                    </div>
                </details>

                <details class="faq-item">
                    <summary>ระบบภารกิจ (เลเวลและเหรียญตรา) ทำงานอย่างไร?</summary>
                    <div class="faq-content">
                        เรามีภารกิจรายวัน รายสัปดาห์ และการเช็คอินให้คุณทำในหน้า "ภารกิจ" เมื่อคุณทำสำเร็จและกดรับรางวัล คุณจะได้ <strong>"คะแนนสะสม (Points)"</strong> ซึ่งคะแนนเหล่านี้ (รวมถึงคะแนนจากการออมเงินสำเร็จ) จะนำไปเพิ่ม <strong>"เลเวล"</strong> ของคุณ เมื่อเลเวลของคุณถึงเกณฑ์ที่กำหนด คุณจะได้รับ <strong>"เหรียญตรา"</strong> ประจำเลเวลเพื่อแสดงถึงความสำเร็จในการออมเงินครับ
                    </div>
                </details>

                <details class="faq-item">
                    <summary>ฉันสามารถจดบันทึกเพิ่มเติมในรายการรับ-จ่ายได้หรือไม่?</summary>
                    <div class="faq-content">
                        ได้แน่นอนครับ! ในหน้า "รายรับ-รายจ่าย" คุณสามารถกดขยายรายการที่ต้องการ และกด <strong>"+ เพิ่มบันทึกช่วยจำ (Note)"</strong> หรือแก้ไข Note เดิม เพื่อจดรายละเอียดเพิ่มเติมว่าเงินก้อนนั้นได้มาอย่างไร หรือจ่ายไปกับค่าอะไรได้ครับ
                    </div>
                </details>
            </div>

            <hr style="margin: 30px 0; border: 0; border-top: 1px solid #eee;">

            <h3 class="section-title">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>
                ติดต่อสอบถาม & รายงานปัญหา
            </h3>
            
            <form method="POST">
                <div class="form-group">
                    <label>หัวข้อเรื่อง</label>
                    <input type="text" name="subject" class="form-control" placeholder="เช่น ไม่สามารถอัปโหลดรูปโปรไฟล์ได้" required>
                </div>
                <div class="form-group">
                    <label>หมวดหมู่</label>
                    <select name="category" class="form-control">
                        <option value="General">สอบถามทั่วไป</option>
                        <option value="Bug">แจ้งปัญหาการใช้งาน (Bug)</option>
                        <option value="Account">ปัญหาบัญชี/การเข้าสู่ระบบ</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>รายละเอียด</label>
                    <textarea name="message" class="form-control" placeholder="ระบุรายละเอียดปัญหา หรือข้อเสนอแนะ..." required></textarea>
                </div>
                <button type="submit" name="send_ticket" class="btn-send">ส่งข้อความ</button>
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