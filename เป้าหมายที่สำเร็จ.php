<?php
session_start();
include 'config.php';

// ตั้งค่า Timezone และภาษา
date_default_timezone_set('Asia/Bangkok');
mysqli_set_charset($conn, "utf8");

// 1. ตรวจสอบการล็อกอิน (ใช้ user_id)
if (!isset($_SESSION['user_id'])) {
    header("Location: เข้าสู่ระบบ.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'];

// --- ดึงข้อมูล Avatar สำหรับ Navbar ---
$sql_user_nav = "SELECT avatar FROM users WHERE user_id = '$user_id'";
$result_user_nav = mysqli_query($conn, $sql_user_nav);
$user_data_nav = mysqli_fetch_assoc($result_user_nav);
$user_avatar_nav = !empty($user_data_nav['avatar']) ? $user_data_nav['avatar'] : '';
$avatar_display_src = $user_avatar_nav ? $user_avatar_nav . "?v=" . time() : "";
$bg_style_navbar = $user_avatar_nav ? 'background: transparent;' : 'background: #fff; color: var(--primary-color);';

// --- [ACTION] คืนค่าเป้าหมายเดี่ยว (Restore Single) ---
if (isset($_GET['restore_id'])) {
    $id = mysqli_real_escape_string($conn, $_GET['restore_id']);
    
    $check_query = mysqli_query($conn, "SELECT * FROM goals WHERE goal_id='$id' AND user_id='$user_id' AND status='รอยืนยัน'");
    $goal = mysqli_fetch_assoc($check_query);

    if ($goal) {
        $name = $goal['goal_name'];
        $price = $goal['goal_price'];
        $now = date('Y-m-d H:i:s');

        // 1. เปลี่ยนกลับเป็น 'กำลังออม'
        $sql_restore = "UPDATE goals SET status='กำลังออม', completed_date=NULL WHERE goal_id='$id'";
        
        // 2. คืนเงินเข้ากระปุก (Note เป็นค่าว่าง)
        $transaction_name = "+คืนเงินและเป้าหมาย: " . $name; 
        $note = "";

        $sql_refund = "INSERT INTO savings (user_id, type, amount, transaction_date, note) 
                       VALUES ('$user_id', '$transaction_name', '$price', '$now', '$note')";
        
        if (mysqli_query($conn, $sql_restore) && mysqli_query($conn, $sql_refund)) {
            echo "<script>
                setTimeout(function() { 
                    alert('คืนค่าเป้าหมายเรียบร้อย! ได้รับเงินคืน ".number_format($price)." บาท\\n(กลับไปที่หน้าเป้าหมายที่ต้องการออม)'); 
                    window.location='เป้าหมายที่สำเร็จ.php'; 
                }, 100);
            </script>";
        }
    }
}

// --- [ACTION] ยืนยันเป้าหมายเดี่ยว (Confirm Single) ---
if (isset($_GET['confirm_id'])) {
    $id = mysqli_real_escape_string($conn, $_GET['confirm_id']);
    $now = date('Y-m-d H:i:s'); // บันทึกเวลาที่กดยืนยัน
    
    // เปลี่ยนสถานะเป็น 'ยืนยันแล้ว' และใส่วันที่ปัจจุบัน
    $sql_confirm = "UPDATE goals SET status='ยืนยันแล้ว', completed_date='$now' WHERE goal_id='$id' AND user_id='$user_id' AND status='รอยืนยัน'";
    
    if (mysqli_query($conn, $sql_confirm)) {
        echo "<script>
            setTimeout(function() { 
                alert('ยืนยันความสำเร็จเรียบร้อยแล้ว!'); 
                window.location='เป้าหมายที่สำเร็จ.php'; 
            }, 100);
        </script>";
    }
}

// --- [ACTION] คืนค่าทั้งหมด (Restore All Pending) ---
if (isset($_GET['action']) && $_GET['action'] == 'restore_all') {
    $query_all = mysqli_query($conn, "SELECT * FROM goals WHERE user_id='$user_id' AND status='รอยืนยัน'");
    $count = 0;
    $total_refund = 0;
    $now = date('Y-m-d H:i:s');

    mysqli_begin_transaction($conn);
    $error = false;

    while($goal = mysqli_fetch_assoc($query_all)) {
        $total_refund += $goal['goal_price'];
        $count++;
    }

    if ($count > 0) {
        $sql_update_all = "UPDATE goals SET status='กำลังออม', completed_date=NULL WHERE user_id='$user_id' AND status='รอยืนยัน'";
        if(!mysqli_query($conn, $sql_update_all)) $error = true;

        $transaction_name = "+คืนเงินและเป้าหมายทั้งหมด ($count รายการ)";
        $note = "";

        $sql_refund_all = "INSERT INTO savings (user_id, type, amount, transaction_date, note) 
                           VALUES ('$user_id', '$transaction_name', '$total_refund', '$now', '$note')";
                           
        if(!mysqli_query($conn, $sql_refund_all)) $error = true;

        if (!$error) {
            mysqli_commit($conn);
            echo "<script>
                setTimeout(function() { 
                    alert('คืนค่า $count รายการเรียบร้อย! คืนเงินรวม ".number_format($total_refund)." บาท'); 
                    window.location='เป้าหมายที่สำเร็จ.php'; 
                }, 100);
            </script>";
        } else {
            mysqli_rollback($conn);
            echo "<script>alert('เกิดข้อผิดพลาดในการคืนค่า');</script>";
        }
    } else {
        echo "<script>alert('ไม่มีรายการที่สามารถคืนค่าได้'); window.location='เป้าหมายที่สำเร็จ.php';</script>";
    }
}

// --- [ACTION] ยืนยันทั้งหมด (Confirm All Pending) ---
if (isset($_GET['action']) && $_GET['action'] == 'confirm_all') {
    $now = date('Y-m-d H:i:s');
    $sql_confirm_all = "UPDATE goals SET status='ยืนยันแล้ว', completed_date='$now' WHERE user_id='$user_id' AND status='รอยืนยัน'";
    
    if (mysqli_query($conn, $sql_confirm_all)) {
        echo "<script>
            setTimeout(function() { 
                alert('ยืนยันรายการทั้งหมดเรียบร้อยแล้ว'); 
                window.location='เป้าหมายที่สำเร็จ.php'; 
            }, 100);
        </script>";
    }
}

// --- [FETCH DATA] ดึงข้อมูลมาแสดงผล ---
$completed_goals = [];
// เลือก status ที่เป็น 'รอยืนยัน' หรือ 'ยืนยันแล้ว'
$query = "SELECT goal_id, goal_name, goal_price, completed_date, status 
          FROM goals 
          WHERE user_id = '$user_id' AND status IN ('รอยืนยัน', 'ยืนยันแล้ว') 
          ORDER BY status ASC, completed_date DESC"; 
$result = mysqli_query($conn, $query);

while($row = mysqli_fetch_assoc($result)) {
    $item = [];
    $item['id'] = $row['goal_id'];
    $item['goal_name'] = $row['goal_name'];
    $item['goal_price'] = $row['goal_price'];
    $item['status'] = $row['status'];
    $item['isConfirmed'] = ($row['status'] === 'ยืนยันแล้ว');
    
    // ถ้ามีวันที่ (ยืนยันแล้ว) ให้แสดงวันที่ ถ้าไม่มี (รอยืนยัน) ให้เป็นค่าว่าง
    if(!empty($row['completed_date'])) {
        $item['date'] = date('Y-m-d\TH:i:s', strtotime($row['completed_date']));
    } else {
        $item['date'] = null;
    }
    
    $completed_goals[] = $item;
}
$json_data = json_encode($completed_goals);
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>เป้าหมายที่สำเร็จ - MooJomKep</title>
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<link rel="icon" type="image/png" href="Moo.png">
<style>
/* CSS Styles */
:root { --primary-color: #ff3399; --primary-hover: #e60080; --secondary-bg: #ffe6f2; --border-color: #ffcce6; --text-dark: #444; --text-light: #888; --shadow-card: 0 4px 20px rgba(255, 51, 153, 0.15); --radius-lg: 20px; --radius-md: 12px; --success-color: #33cc33; --success-hover: #29a329; }
html, body { margin:0; padding:0; font-family:'Kanit',sans-serif; background-color: #fff8fb; background-image: radial-gradient(var(--secondary-bg) 1px, transparent 1px); background-size: 20px 20px; color: var(--text-dark); display:flex; flex-direction:column; min-height:100vh; }
.navbar { background: var(--primary-color); display:flex; justify-content:space-between; align-items:center; padding: 10px 20px; position:sticky; top:0; z-index:1000; box-shadow: 0 4px 10px rgba(0,0,0,0.1); }
.navbar .logo { font-size:1.8rem; font-weight:600; color:#fff; text-decoration:none; text-shadow: 1px 1px 2px rgba(0,0,0,0.1); }
.navbar ul { list-style:none; margin:0; padding:0; display:flex; align-items:center; gap:10px; }
.navbar ul li { position: relative; }
.navbar ul li a { color:#fff; text-decoration:none; padding:8px 15px; display:block; font-weight:500; border-radius: 20px; transition: all 0.2s; }
.navbar ul li a:hover { background: rgba(255,255,255,0.2); }
.navbar ul > li > a.active { background: rgba(255,255,255,0.3); font-weight: 600; box-shadow: 0 2px 5px rgba(0,0,0,0.05); }
.navbar ul li .btn-special { background:#fff; color:var(--primary-color); box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
.navbar ul li .btn-special:hover { background: var(--secondary-bg); transform: translateY(-1px); }
.nav-arrow { width: 14px; height: 14px; fill: none; stroke: #fff; stroke-width: 2.5; stroke-linecap: round; stroke-linejoin: round; transition: transform 0.3s ease; margin-left: 5px; }
.dropdown.open .nav-arrow { transform: rotate(180deg); }
.navbar ul li a.has-arrow { display: flex; align-items: center; gap: 4px; }
.dropdown-content { display:block; position:absolute; background:#fff; min-width:220px; top: 100%; left: 0; margin-top: 10px; border-radius: var(--radius-md); box-shadow: 0 5px 15px rgba(0,0,0,0.15); z-index:1000; max-height:0; opacity:0; visibility: hidden; overflow:hidden; transition: all 0.3s ease; border: 1px solid var(--border-color); }
.dropdown-content::before { content: ''; display: block; position: absolute; top: -20px; left: 0; width: 100%; height: 20px; background: transparent; }
.navbar ul li:last-child .dropdown-content, #avatarDropdown .dropdown-content { left: auto; right: 0; }
.dropdown-content a { color: var(--text-dark) !important; font-weight: 400 !important; font-size: 0.95rem; padding:12px 20px; white-space: nowrap; display: block !important; text-decoration: none; box-shadow: none !important; border-radius: 0 !important; }
.dropdown-content a:hover { background: var(--secondary-bg) !important; color: var(--primary-color) !important; border-radius: 0 !important; }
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
main { flex:1; padding: 30px 20px; display: flex; flex-direction: column; align-items: center; }
h2.main-title { text-align:center; color: var(--primary-color); margin-top: 0; font-size: 2rem; margin-bottom: 25px; font-weight: 600; text-shadow: 1px 1px 0px #fff; }
.container-grid { display: grid; grid-template-columns: 1fr; gap: 20px; width: 100%; max-width: 95%; }
.card { background: #fff; border-radius: var(--radius-lg); box-shadow: var(--shadow-card); padding: 25px; position: relative; overflow: hidden; display: flex; flex-direction: column; }
.card-table-layout { min-height: 600px; }
h3.card-title { font-size: 1.3rem; color: var(--text-dark); margin: 0 0 20px 0; border-left: 5px solid var(--primary-color); padding-left: 10px; display: flex; align-items: center; justify-content: space-between; }
.inter-card-stats { display: flex; justify-content: flex-end; gap: 12px; margin-bottom: 0; }
.mini-stat-item { background: #fff; border: 1px solid var(--border-color); border-radius: 30px; padding: 5px 15px; display: flex; align-items: center; gap: 8px; box-shadow: 0 2px 8px rgba(255, 51, 153, 0.1); transition: transform 0.2s; min-width: 130px; }
.mini-stat-item:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(255, 51, 153, 0.2); }
.mini-stat-icon { width: 28px; height: 28px; background: var(--secondary-bg); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: var(--primary-color); flex-shrink: 0; }
.mini-stat-text { display: flex; flex-direction: column; line-height: 1.2; }
.mini-stat-label { font-size: 0.75rem; color: #888; font-weight: 400; }
.mini-stat-value { font-size: 0.95rem; font-weight: 600; color: var(--primary-color); }
.filter-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px; }
.filter-toggle { display: inline-flex; align-items: center; gap: 8px; background: var(--secondary-bg); color: var(--primary-color); padding: 8px 15px; border-radius: 30px; font-weight: 500; cursor: pointer; transition: background 0.2s; }
.filter-toggle:hover { background: var(--border-color); }
#filterDropdown { background: #fff; border: 1px solid var(--border-color); box-shadow: 0 10px 30px rgba(0,0,0,0.1); border-radius: var(--radius-md); padding: 20px; top: 45px !important; left: auto !important; right: 0 !important; width: 250px; z-index: 10; }
.form-control { padding: 12px 15px; font-size: 1rem; border-radius: var(--radius-md); border: 1px solid #ddd; background: #fafafa; transition: all 0.3s; font-family: 'Kanit', sans-serif; width: 100%; box-sizing: border-box; height: 50px; }
.form-control:focus { outline: none; border-color: var(--primary-color); background: #fff; box-shadow: 0 0 0 3px rgba(255, 51, 153, 0.1); }
#filterDropdown input { margin-bottom: 5px; } /* ปรับระยะห่าง */

.input-icon-wrapper { position: relative; width: 100%; }
.input-icon-wrapper input { padding-right: 40px; }
.input-icon-wrapper .calendar-icon { 
    position: absolute; right: 12px; top: 50%; transform: translateY(-50%); 
    width: 20px; height: 20px; /* กำหนดขนาดใน CSS ด้วย */
    fill: #aaa; cursor: pointer; transition: fill 0.2s; 
}
.input-icon-wrapper .calendar-icon:hover { fill: var(--primary-color); }

.content-wrapper { flex: 1; position: relative; display: flex; flex-direction: column; overflow: hidden; }
.table-responsive { width: 100%; overflow-x: auto; border-radius: var(--radius-md); height: 100%; }
table { width: 100%; border-collapse: separate; border-spacing: 0; min-width: 700px; margin-bottom: auto; }
table th { background: var(--secondary-bg); color: var(--primary-color); padding: 15px; font-weight: 600; text-align: left; border-bottom: 2px solid var(--border-color); position: sticky; top: 0; z-index: 2; }
table td { padding: 15px; border-bottom: 1px solid #eee; color: #555; background: #fff; transition: background 0.2s; vertical-align: middle; }
table tr:last-child td { border-bottom: none; }
table tr:hover td { background: #fafafa; }
table th:first-child, table td:first-child { border-radius: var(--radius-md) 0 0 var(--radius-md); padding-left: 20px; }
table th:last-child, table td:last-child { border-radius: 0 var(--radius-md) var(--radius-md) 0; text-align: center; }
.icon-btn { width: 35px; height: 35px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; background: #fff; border: 1px solid #eee; margin: 0 2px; transition: all 0.2s; box-shadow: 0 2px 4px rgba(0,0,0,0.05); cursor: pointer; }
.icon-btn:hover { transform: scale(1.1); box-shadow: 0 4px 8px rgba(0,0,0,0.1); }
.icon-btn.restore:hover { border-color: #ffaa00; background: #fff8e6; } 
.icon-btn.confirm { border-color: #33cc33; color: #33cc33; }
.icon-btn.confirm:hover { background: #e6fffa; }
.status-badge-success { display: inline-block; padding: 6px 15px; background-color: #33cc33; color: white; border-radius: 30px; font-size: 0.9rem; font-weight: 500; box-shadow: 0 2px 5px rgba(0,0,0,0.1); white-space: nowrap; }
.status-badge-pending { display: inline-block; padding: 6px 15px; background-color: #ffcc00; color: #333; border-radius: 30px; font-size: 0.9rem; font-weight: 500; box-shadow: 0 2px 5px rgba(0,0,0,0.1); white-space: nowrap; }
.pagination-container { margin-top: auto; padding-top: 15px; display: flex; flex-direction: column; align-items: center; gap: 10px; }
.pagination { margin-top: 0; text-align: center; }
.pagination button { background: #fff; color: #555; border: 1px solid #ddd; min-width: 35px; height: 35px; border-radius: 8px; margin: 0 3px; font-weight: 500; cursor: pointer; }
.pagination button.current { background: var(--primary-color); color: #fff; border-color: var(--primary-color); box-shadow: 0 4px 10px rgba(255, 51, 153, 0.3); }
.pagination button:hover:not(:disabled):not(.current) { background: #f0f0f0; }
.pagination button:disabled { cursor: not-allowed; opacity: 0.6; }
.page-info { text-align: center; font-size: 0.9rem; color: #888; font-weight: 500; }
.empty-state { position: absolute; top: 70px; left: 0; right: 0; margin: auto; text-align: center; color: #aaa; z-index: 5; pointer-events: none; }
.empty-state svg { width: 60px; height: 60px; fill: #eee; margin-bottom: 10px; }
.action-buttons-group { display: flex; gap: 10px; margin-top: 10px; justify-content: flex-end; width: 100%; flex-wrap: wrap; }
#clearAllBtn { background: transparent; color: var(--primary-color); border: 1px dashed var(--primary-color); padding: 8px 20px; border-radius: 30px; font-size: 0.9rem; transition: all 0.2s; cursor: pointer; }
#clearAllBtn:hover { background: var(--secondary-bg); border-style: solid; }
#confirmAllBtn { background: transparent; color: var(--success-color); border: 1px dashed var(--success-color); padding: 8px 20px; border-radius: 30px; font-size: 0.9rem; transition: all 0.2s; cursor: pointer; }
#confirmAllBtn:hover { background: #e6fffa; border-style: solid; }
footer { text-align:center; background: var(--primary-color); color: #fff; padding:20px; margin-top:auto; border-top: 1px solid #eee; font-size: 0.9rem; }
@media(max-width:768px){
  h2.main-title { font-size: 1.5rem; margin-bottom: 15px; }
  h3.card-title { font-size: 1.1rem; }
  .navbar ul { position:absolute; top:100%; left:0; right:0; flex-direction:column; background:var(--primary-color); padding:20px; display:none; clip-path: polygon(0 0, 100% 0, 100% 0, 0 0); transition: 0.4s; }
  .navbar ul li { width: 100%; position: static; }
  .navbar ul.show { display:flex; clip-path: polygon(0 0, 100% 0, 100% 100%, 0 100%); }
  .navbar-toggle { display:flex; }
  .navbar ul li a.has-arrow { justify-content: space-between; }
  .dropdown-content { position: relative; width: 95%; margin: 5px auto; box-shadow: none; background: #fff; border: 1px solid var(--border-color); border-radius: var(--radius-md); top: 0; opacity: 0; max-height: 0; visibility: hidden; }
  .dropdown.open .dropdown-content { opacity: 1; max-height: 500px; visibility: visible; padding: 5px 0; margin-top: 5px; }
  .dropdown-content a { color: var(--text-dark) !important; padding-left: 30px; border-radius: 0; }
  .dropdown-content a:first-child { border-radius: var(--radius-md) var(--radius-md) 0 0; }
  .dropdown-content a:last-child { border-radius: 0 0 var(--radius-md) var(--radius-md); }
  .dropdown-content a:hover { background: var(--secondary-bg) !important; color: var(--primary-color) !important; }
  .dropdown-content a.active { background: transparent !important; color: var(--primary-color) !important; font-weight: 600; }
  .container-grid { padding: 0; gap: 15px; }
  .card { padding: 15px; border-radius: 15px; }
  .inter-card-stats { flex-direction: row; flex-wrap: wrap; overflow-x: visible; justify-content: space-between; gap: 10px; margin-bottom: 0; }
  .mini-stat-item { flex: 1 1 45%; justify-content: center; min-width: unset; padding: 8px; margin: 0; }
  .mini-stat-item:last-child { flex: 1 1 100%; margin-top: 5px; margin-left: 0; margin-right: 0; }
  .form-grid { grid-template-columns: 1fr; }
  table th, table td { padding: 10px; font-size: 0.9rem; }
  .pagination { display: flex; justify-content: center; flex-wrap: nowrap; gap: 3px; align-items: center; }
  .pagination button { white-space: nowrap; font-size: 0.8rem; padding: 0; width: 28px; height: 28px; min-width: 28px; display: flex; align-items: center; justify-content: center; line-height: 1; border-radius: 6px; }
  .action-buttons-group { justify-content: center; }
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
      <a href="#" class="active has-arrow">
          ออมเงิน 
          <svg class="nav-arrow" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"></polyline></svg>
      </a>
      <div class="dropdown-content">
        <a href="เป้าหมายที่ต้องการออม.php">เป้าหมายที่ต้องการออม</a>
        <a href="หยอดเงินเข้ากระปุก.php">หยอดเงินเข้ากระปุก</a>
        <a href="เป้าหมายที่สำเร็จ.php" class="active">เป้าหมายที่สำเร็จ</a>
      </div>
    </li>
    <li><a href="รายรับ-รายจ่าย.php">รายรับ-รายจ่าย</a></li>
    <li class="dropdown">
      <a href="#" class="has-arrow">
          ภาพรวม 
          <svg class="nav-arrow" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"></polyline></svg>
      </a>
      <div class="dropdown-content">
        <a href="สถิติ.php">สถิติ</a>
        <a href="เลเวล.php">เลเวล</a>
        <a href="เหรียญตรา.php">เหรียญตรา</a>
      </div>
    </li>
    <li><a href="ภารกิจ.php">ภารกิจ</a></li>
    <li id="loginLi" style="position: relative;">
      <?php if(isset($_SESSION['user_id'])): ?>
        <div class="dropdown" id="avatarDropdown">
          <div class="user-avatar" style="<?php echo $bg_style_navbar; ?>">
            <?php echo $user_avatar_nav ? "<img src='$avatar_display_src'>" : strtoupper(substr($username, 0, 1)); ?>
          </div>
          <div class="dropdown-content">
            <a href="บัญชีของฉัน.php">บัญชีของฉัน</a>
            <a href="ออกจากระบบ.php" onclick="return confirm('คุณต้องการออกจากระบบใช่หรือไม่?')">ออกจากระบบ</a>
          </div>
        </div>
      <?php else: ?>
        <a href="เข้าสู่ระบบ.php" class="btn-special">เข้าสู่ระบบ</a>
      <?php endif; ?>
    </li>
  </ul>
</nav>

<main>
  
  <h2 class="main-title">เป้าหมายที่สำเร็จ</h2>

  <div class="container-grid">
    
    <div class="stats inter-card-stats" style="display:none;">
      <div class="mini-stat-item">
        <div class="mini-stat-icon">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor">
            <path d="M9.68 13.69L12 11.93l2.31 1.76-.88-2.85L15.75 9h-2.84L12 6.19 11.09 9H8.25l2.31 1.84-.88 2.85zM20 10c0-4.42-3.58-8-8-8s-8 3.58-8 8c0 2.03.76 3.87 2 5.28V23l6-2 6 2v-7.72c1.24-1.41 2-3.25 2-5.28z"/>
          </svg>
        </div>
        <div class="mini-stat-text">
          <span class="mini-stat-label">สำเร็จแล้ว</span>
          <span class="mini-stat-value"><span id="totalCompletedGoals">0</span> เป้าหมาย</span>
        </div>
      </div>
      <div class="mini-stat-item">
        <div class="mini-stat-icon">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor">
            <path d="M11.8 10.9c-2.27-.59-3-1.2-3-2.15 0-1.09 1.01-1.85 2.7-1.85 1.78 0 2.44.85 2.5 2.1h2.21c-.07-1.72-1.12-3.3-3.21-3.81V3h-3v2.16c-1.94.42-3.5 1.68-3.5 3.61 0 2.31 1.91 3.46 4.7 4.13 2.5.6 3 1.48 3 2.41 0 .69-.49 1.79-2.7 1.79-2.06 0-2.87-.92-2.98-2.1h-2.2c.12 2.19 1.76 3.42 3.68 3.83V21h3v-2.15c1.95-.37 3.5-1.5 3.5-3.55 0-2.84-2.43-3.81-4.7-4.4z"/>
          </svg>
        </div>
        <div class="mini-stat-text">
          <span class="mini-stat-label">มูลค่ารวม</span>
          <span class="mini-stat-value"><span id="totalCompletedAmount">0</span> บาท</span>
        </div>
      </div>
    </div>

    <div class="card card-table-layout">
      <div class="filter-bar">
        <h3 class="card-title" style="margin-bottom:0;">รายการเป้าหมายที่สำเร็จ</h3>
        <div style="position:relative;">
          <div id="filterToggle" class="filter-toggle">
            <svg xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 24 24" width="20" height="20">
              <path d="M10 18h4v-2h-4v2zm-7-8v2h18v-2H3zm3-6v2h12V4H6z"/>
            </svg>
            <span>กรองข้อมูล</span>
          </div>
          <div id="filterDropdown" style="display:none; position:absolute; z-index: 10;">
            <div style="margin-bottom:12px;">
              <label style="font-size:0.9rem; font-weight:600; color:#ff3366;">ชื่อเป้าหมาย</label>
              <input type="text" id="filterName" class="form-control" placeholder="ค้นหาชื่อเป้าหมาย">
            </div>
            <div style="margin-bottom:12px;">
              <label style="font-size:0.9rem; font-weight:600; color:#ff3366;">ราคาเป้าหมาย (บาท)</label>
              <input type="text" id="filterAmount" class="form-control" placeholder="จำนวนเงิน">
            </div>
            <div style="margin-bottom:12px;">
              <label style="font-size:0.9rem; font-weight:600; color:#ff3366;">วันที่สำเร็จ</label>
              <div class="input-icon-wrapper">
                <input type="text" id="filterDate" class="form-control" placeholder="วว/ดด/ปปปป">
                <svg class="calendar-icon" style="right: 8px;" viewBox="0 0 24 24" width="20" height="20">
                  <path d="M19 4h-1V2h-2v2H8V2H6v2H5c-1.11 0-1.99.9-1.99 2L3 20c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V10h14v10zm0-12H5V6h14v2z"/>
                </svg>
              </div>
            </div>
            <div style="display:flex; justify-content:flex-end;">
              <button id="resetFilterBtn" style="background:#ff6699; color:#fff; border:none; padding:5px 15px; border-radius:20px; cursor:pointer; font-size:0.85rem;">Reset</button>
            </div>
          </div>
        </div>
      </div>

      <div class="content-wrapper">
        <div class="table-responsive">
          <table id="goalTable">
            <thead>
              <tr>
                <th width="35%">ชื่อเป้าหมาย</th>
                <th width="25%">ราคาเป้าหมาย (บาท)</th>
                <th width="25%">วันที่สำเร็จ</th>
                <th width="15%" style="text-align:center;">การจัดการ</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
        
        <div id="noGoalsMessage" class="empty-state" style="display:none;">
          <svg viewBox="0 0 24 24"><path d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-7 14h-2v-4h2v4zm0-6h-2V7h2v4z"/></svg>
          <p>ไม่พบข้อมูลเป้าหมายที่สำเร็จ</p>
        </div>
      </div>

      <div class="pagination-container">
        <div id="pagination" class="pagination"></div>
        <div id="pageInfo" class="page-info"></div>
        
        <div class="action-buttons-group" id="actionButtonsGroup" style="display:none;">
            <button id="clearAllBtn">
              <span style="font-size:1.2em; vertical-align:middle;">🔄</span> คืนค่าเป้าหมายทั้งหมด
            </button>
            <button id="confirmAllBtn">
              <span style="font-size:1.2em; vertical-align:middle;">✔</span> ยืนยันการเลือกเป้าหมายทั้งหมด
            </button>
        </div>
      </div>

    </div>
    </div>
</main>

<footer>
  <p>© 2025 MooJomKep — เว็บไซต์ออมเงินสำหรับนักศึกษา</p>
  <p style="font-size: 0.8rem; margin-top: 5px;">Contact : Facebook: MooJomKep | Moojomkep@gmail.com | Bangkok, Thailand</p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://npmcdn.com/flatpickr/dist/l10n/th.js"></script>
<script src="timer.js"></script>

<script>
// --- รับข้อมูลจาก PHP ---
let completedGoals = <?php echo $json_data; ?>;

// --- ฟังก์ชันตั้งค่าปฏิทินไทย (Flatpickr) ---
function initThaiDatepicker(selector, defaultDate = null) {
  const updateYear = (instance) => {
    if(instance.currentYearElement) {
        instance.currentYearElement.value = instance.currentYear + 543;
    }
  };

  const config = {
    locale: "th",             
    dateFormat: "Y-m-d",      
    altInput: true,           
    altFormat: "d/m/Y",       
    disableMobile: "true",
    clickOpens: false,
    formatDate: (date, format) => {
        if (format === "d/m/Y") {
            let d = date.getDate(), m = date.getMonth() + 1, y = date.getFullYear() + 543;
            return `${d < 10 ? '0'+d : d}/${m < 10 ? '0'+m : m}/${y}`;
        }
        return flatpickr.formatDate(date, format);
    },
    onReady: (s, d, instance) => {
       updateYear(instance);
       const container = instance.element.parentElement; 
       const icon = container.querySelector('.calendar-icon');
       if(icon) icon.addEventListener('click', () => instance.toggle());
    },
    onOpen: (s, d, instance) => updateYear(instance),
    onMonthChange: (s, d, instance) => updateYear(instance),
    onYearChange: (s, d, instance) => updateYear(instance),
    onValueUpdate: (s, d, instance) => updateYear(instance)
  };

  if(defaultDate) config.defaultDate = defaultDate;
  flatpickr(selector, config);
}

document.addEventListener("DOMContentLoaded", function() {
    initThaiDatepicker("#filterDate");
});

// Hamburger toggle
const navbarToggle = document.getElementById("navbarToggle");
const navbarMenu = document.getElementById("navbarMenu");
navbarToggle.addEventListener("click", ()=>{
  navbarMenu.classList.toggle("show");
  navbarToggle.classList.toggle("active");
});

// Dropdown hover Logic (Unified)
document.querySelectorAll('.dropdown').forEach(drop => {
    let timeout;
    drop.addEventListener('mouseenter', () => {
        clearTimeout(timeout);
        timeout = setTimeout(() => { drop.classList.add('open'); }, 150);
    });
    drop.addEventListener('mouseleave', () => {
        clearTimeout(timeout);
        timeout = setTimeout(() => { drop.classList.remove('open'); }, 150);
    });
});

/* --- Table & Logic --- */
const goalTableBody = document.querySelector("#goalTable tbody");
const noGoalsMessage = document.getElementById("noGoalsMessage");
const actionButtonsGroup = document.getElementById("actionButtonsGroup");
const clearAllBtn = document.getElementById("clearAllBtn");
const confirmAllBtn = document.getElementById("confirmAllBtn");

let currentPage = 1;
const rowsPerPage = 10;
let currentFilteredCompletedGoals = completedGoals;

function updateStats(data = completedGoals){
  // คำนวณสถิติเฉพาะรายการที่ "ยืนยันแล้ว" หรือแสดงทั้งหมดตามชอบ
  const statsEl = document.querySelector('.stats');
  if(data.length === 0){
    statsEl.style.display = 'none';
    actionButtonsGroup.style.display = 'none';
  } else {
    statsEl.style.display = 'flex';
    actionButtonsGroup.style.display = 'flex';
  }
  
  document.getElementById("totalCompletedGoals").textContent = data.length;
  const totalGoalAmount = data.reduce((sum, g) => sum + Number(g.goal_price), 0);
  document.getElementById("totalCompletedAmount").textContent = totalGoalAmount.toLocaleString();
}

function formatThaiDateTime(dateStr) {
    // ถ้าไม่มีวันที่ (เป็น null หรือ ค่าว่าง) ให้แสดงข้อความรอ
    if(!dateStr) return "<span style='color:#bbb;'>-</span>";
    
    let d = new Date(dateStr);
    if(isNaN(d.getTime())) return dateStr;
    let day = d.getDate();
    let month = d.getMonth() + 1;
    let year = d.getFullYear() + 543;
    const thaiMonths = ["ม.ค.", "ก.พ.", "มี.ค.", "เม.ย.", "พ.ค.", "มิ.ย.", "ก.ค.", "ส.ค.", "ก.ย.", "ต.ค.", "พ.ย.", "ธ.ค."];
    
    let hour = d.getHours().toString().padStart(2, '0');
    let minute = d.getMinutes().toString().padStart(2, '0');
    return `${day} ${thaiMonths[month-1]} ${year} ${hour}:${minute} น.`;
}

// --- ส่งคำสั่งไป PHP ---
function returnToActive(id, name, amount) {
  if (confirm(`คุณแน่ใจหรือไม่ว่าต้องการคืนค่าเป้าหมาย "${name}"?\n(เป้าหมายจะกลับไปที่หน้าหยอดเงินฯ และเงิน ${Number(amount).toLocaleString()} บาท จะถูกคืนเข้ากระปุก)`)) {
      window.location.href = `เป้าหมายที่สำเร็จ.php?restore_id=${id}`;
  }
}

function confirmTransaction(id, name) {
    if (confirm(`คุณต้องการยืนยันการเลือกเป้าหมาย "${name}" ใช่หรือไม่?\n\n(เมื่อยืนยันแล้ว ระบบจะบันทึกวันที่สำเร็จ ณ เวลานี้ และไม่สามารถคืนค่าได้อีก)`)) {
        window.location.href = `เป้าหมายที่สำเร็จ.php?confirm_id=${id}`;
    }
}

function renderGoals(dataToRender = completedGoals){
  currentFilteredCompletedGoals = dataToRender;

  if(currentFilteredCompletedGoals.length === 0){
    noGoalsMessage.style.display = "block"; 
    goalTableBody.innerHTML = "";
    document.getElementById("pagination").innerHTML = "";
    document.getElementById("pageInfo").innerText = "";
  } else {
    noGoalsMessage.style.display = "none"; 
  }
  
  const totalPages = Math.ceil(currentFilteredCompletedGoals.length / rowsPerPage);
  if(currentPage > totalPages) currentPage = totalPages || 1;

  goalTableBody.innerHTML = "";
  const start = (currentPage-1)*rowsPerPage;
  const end = start + rowsPerPage;
  const pageGoals = currentFilteredCompletedGoals.slice(start, end);

  pageGoals.forEach((g)=>{
    // ตรวจสอบสถานะก่อนกำหนดค่า displayDate
    // ถ้ายังไม่ยืนยัน ให้ displayDate เป็น "รอการยืนยัน" (เพื่อความชัวร์ในการแสดงผล)
    // แต่ถ้า isConfirmed เป็น true ต้องแสดงวันที่จริง
    let displayDate = "";
    if (g.isConfirmed) {
        displayDate = formatThaiDateTime(g.date); 
    } else {
        displayDate = "<span style='color:#ffaa00; font-weight:500;'>รอการยืนยัน</span>";
    }
    
    let actionButtons = '';
    let statusText = '';

    if (g.isConfirmed) {
        // [Modified] ยืนยันแล้ว: แสดงข้อความ "ยืนยันการเลือกเป้าหมายสำเร็จ" ในกรอบเขียว
        statusText = `<span class="status-badge-success">ยืนยันการเลือกเป้าหมายสำเร็จ</span>`;
        actionButtons = statusText;
    } else {
        // รอยืนยัน
        const restoreBtn = `<button onclick="returnToActive(${g.id}, '${g.goal_name}', ${g.goal_price})" class="icon-btn restore" title="คืนค่า"><svg xmlns="http://www.w3.org/2000/svg" fill="none" stroke="#ffaa00" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" width="20" height="20"><polyline points="1 4 1 10 7 10"></polyline><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path></svg></button>`;
        const confirmBtn = `<button onclick="confirmTransaction(${g.id}, '${g.goal_name}')" class="icon-btn confirm" title="ยืนยันความสำเร็จ"><svg xmlns="http://www.w3.org/2000/svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" width="20" height="20"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg></button>`;
        actionButtons = restoreBtn + ' ' + confirmBtn;
    }

    goalTableBody.innerHTML += `
      <tr>
        <td><strong>${g.goal_name}</strong></td>
        <td>${Number(g.goal_price).toLocaleString()} บาท</td>
        <td>${displayDate}</td>
        <td style="text-align:center;">${actionButtons}</td>
      </tr>`;
  });
  
  renderPagination(totalPages);
  updateStats(currentFilteredCompletedGoals); 
}

// --- Filter ---
const filterToggle = document.getElementById('filterToggle');
const filterDropdown = document.getElementById('filterDropdown');
const filterName = document.getElementById('filterName');
const filterAmount = document.getElementById('filterAmount');
const filterDate = document.getElementById('filterDate');
const resetFilterBtn = document.getElementById('resetFilterBtn');

filterAmount.addEventListener("input",(e)=>{
  let value = e.target.value.replace(/,/g,'').replace(/[^\d]/g,'');
  e.target.value = value ? parseInt(value).toLocaleString() : '';
  applyFilter();
});

filterToggle.addEventListener('click', (e)=>{ 
    e.stopPropagation(); 
    filterDropdown.style.display = filterDropdown.style.display === 'none' ? 'block' : 'none'; 
});
document.addEventListener('click', (e)=>{ 
    if(!filterDropdown.contains(e.target) && !filterToggle.contains(e.target)) {
        filterDropdown.style.display = 'none'; 
    }
});

function applyFilter(){
  const nameText = filterName.value.toLowerCase();
  const amountText = filterAmount.value.replace(/,/g,''); 
  const dateText = filterDate.value;

  const filtered = completedGoals.filter(g=>{
    const matchName = g.goal_name.toLowerCase().includes(nameText);
    const matchAmount = amountText ? g.goal_price.toString().includes(amountText) : true;
    let matchDate = true;
    
    // ถ้ามี filter วันที่:
    // - ถ้ายืนยันแล้ว (มีวันที่) -> เช็ควันที่ตรงกัน
    // - ถ้ายังไม่ยืนยัน (ไม่มีวันที่) -> ไม่แสดง (เพราะไม่มีวันที่ให้ match) หรือจะให้แสดง? 
    //   ปกติถ้า filter วันที่ สิ่งที่ไม่มีวันที่ควรถูกกรองออก
    if(dateText) {
        if(g.date) {
            matchDate = g.date.startsWith(dateText);
        } else {
            matchDate = false; 
        }
    }
    return matchName && matchAmount && matchDate;
  });

  currentPage = 1; 
  renderGoals(filtered); 
}

[filterName, filterDate].forEach(input=>{ input.addEventListener('input', applyFilter); input.addEventListener('change', applyFilter); });
resetFilterBtn.addEventListener('click', ()=>{ 
    window.location.href = window.location.href.split('?')[0]; 
});

// --- Pagination ---
function renderPagination(totalPages){
    const paginationDiv = document.getElementById("pagination");
    const pageInfoEl = document.getElementById("pageInfo");
    if (totalPages <= 1) { paginationDiv.innerHTML = ""; if (pageInfoEl) pageInfoEl.innerText = ""; return; }
    let html = `<button ${currentPage===1?'disabled':''} onclick="changePage(1)">«</button> `;
    html += `<button ${currentPage===1?'disabled':''} onclick="changePage(currentPage-1)">‹</button> `;
    for (let i = 1; i <= totalPages; i++) { html += `<button class="${currentPage===i?'current':''}" onclick="changePage(${i})">${i}</button> `; }
    html += `<button ${currentPage===totalPages?'disabled':''} onclick="changePage(currentPage+1)">›</button> `;
    html += `<button ${currentPage===totalPages?'disabled':''} onclick="changePage(${totalPages})">»</button>`;
    paginationDiv.innerHTML = html;
    if(pageInfoEl) pageInfoEl.innerText = `หน้า ${currentPage} จาก ${totalPages} หน้า`;
}
function changePage(page){ currentPage = page; renderGoals(currentFilteredCompletedGoals); }

// --- ปุ่มคืนค่า/ยืนยันทั้งหมด ---
clearAllBtn.addEventListener("click", ()=>{
  // คืนค่าเฉพาะรายการที่ยังไม่ได้ยืนยัน (รอยืนยัน)
  const pendingGoals = completedGoals.filter(g => !g.isConfirmed);
  if(pendingGoals.length === 0) { alert("ไม่มีรายการที่สามารถคืนค่าได้ (รายการที่ยืนยันแล้วไม่สามารถคืนค่าได้)"); return; }
  
  const total = pendingGoals.reduce((sum, g) => sum + Number(g.goal_price), 0);
  if(confirm(`คุณแน่ใจหรือไม่ว่าต้องการคืนค่ารายการ "รอยืนยัน" ทั้งหมด (${pendingGoals.length} รายการ)?\n(เงิน ${total.toLocaleString()} บาท จะถูกคืนเข้ากระปุก)`)){
    window.location.href = 'เป้าหมายที่สำเร็จ.php?action=restore_all';
  }
});

confirmAllBtn.addEventListener("click", () => {
    // ยืนยันเฉพาะรายการที่ยังไม่ได้ยืนยัน
    const pendingGoals = completedGoals.filter(g => !g.isConfirmed);
    if (pendingGoals.length === 0) { alert("ไม่มีรายการใหม่ที่ต้องยืนยัน"); return; }
    
    if (confirm(`คุณต้องการยืนยันเป้าหมายทั้งหมด (${pendingGoals.length} รายการ) ใช่หรือไม่?\n(ระบบจะบันทึกวันที่สำเร็จเป็นเวลานี้)`)) {
        window.location.href = 'เป้าหมายที่สำเร็จ.php?action=confirm_all';
    }
});

renderGoals();
</script>

</body>
</html>