<?php
session_start();
include 'config.php';

// ตั้งค่า Timezone
date_default_timezone_set('Asia/Bangkok');
mysqli_set_charset($conn, "utf8");

// 1. ตรวจสอบการล็อกอิน (ใช้ user_id)
if (!isset($_SESSION['user_id'])) {
    header("Location: เข้าสู่ระบบ.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'];
$script_after_load = "";

// --- ดึงข้อมูล Avatar สำหรับ Navbar ---
$sql_user_nav = "SELECT avatar FROM users WHERE user_id = '$user_id'";
$result_user_nav = mysqli_query($conn, $sql_user_nav);
$user_data_nav = mysqli_fetch_assoc($result_user_nav);
$user_avatar_nav = !empty($user_data_nav['avatar']) ? $user_data_nav['avatar'] : '';
$avatar_display_src = $user_avatar_nav ? $user_avatar_nav . "?v=" . time() : "";
$bg_style_navbar = $user_avatar_nav ? 'background: transparent;' : 'background: #fff; color: var(--primary-color);';

// --- [DATABASE] ส่วนจัดการการเลือกซื้อเป้าหมาย (Buy Goal Logic) ---
if (isset($_GET['buy_goal_id'])) {
    $buy_id = mysqli_real_escape_string($conn, $_GET['buy_goal_id']);

    // 1. ดึงข้อมูลเป้าหมาย (ต้องเป็นสถานะ 'กำลังออม')
    $check_goal = mysqli_query($conn, "SELECT * FROM goals WHERE goal_id='$buy_id' AND user_id='$user_id' AND status='กำลังออม'");
    $goal = mysqli_fetch_assoc($check_goal);

    if ($goal) {
        $goal_price = $goal['goal_price'];
        $goal_name = $goal['goal_name'];

        // 2. เช็คยอดเงินคงเหลือ
        $bal_query = mysqli_query($conn, "SELECT SUM(amount) as total FROM savings WHERE user_id = '$user_id'");
        $bal_row = mysqli_fetch_assoc($bal_query);
        $current_balance = $bal_row['total'] ? (float)$bal_row['total'] : 0;

        // 3. ถ้าเงินพอ
        if ($current_balance >= $goal_price) {
            $now = date('Y-m-d H:i:s');
            
            // อัปเดตสถานะเป็น 'รอยืนยัน'
            $sql_update_goal = "UPDATE goals SET status='รอยืนยัน', completed_date=NULL WHERE goal_id='$buy_id' AND user_id='$user_id'";
            
            // ตัดเงินออกจาก savings
            $transaction_name = "-จ่ายค่าเป้าหมาย: " . $goal_name; 
            
            // หมายเหตุสำหรับรายการซื้อเป้าหมาย (เป็นค่าว่าง)
            $note = ""; 

            $sql_pay = "INSERT INTO savings (user_id, type, amount, transaction_date, note) 
                        VALUES ('$user_id', '$transaction_name', '-$goal_price', '$now', '$note')";
            
            if (mysqli_query($conn, $sql_update_goal) && mysqli_query($conn, $sql_pay)) {
                $script_after_load = "<script>
                    setTimeout(function() { 
                        alert('🎉 ตัดยอดเงินเรียบร้อย!\\nเป้าหมาย \"$goal_name\" ย้ายไปอยู่ที่เมนู \"เป้าหมายที่สำเร็จ\" ในสถานะ \"รอยืนยัน\" แล้วครับ'); 
                        window.location='หยอดเงินเข้ากระปุก.php'; 
                    }, 200);
                </script>";
            }
        } else {
            $script_after_load = "<script>
                setTimeout(function() { 
                    alert('เสียใจด้วย ยอดเงินของคุณไม่พอสำหรับเป้าหมายนี้'); 
                    window.location='หยอดเงินเข้ากระปุก.php'; 
                }, 200);
            </script>";
        }
    }
}

// --- [DATABASE] บันทึกรายการฝาก-ถอน ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['save_amount'])) {
    $type = mysqli_real_escape_string($conn, $_POST['transaction_type']);
    $amount_input = str_replace(',', '', $_POST['save_amount']); 
    $amount = (float)$amount_input;
    $created_date = $_POST['save_date'];
    
    // รับค่า Note ถ้ามีก็ใส่ ถ้าไม่มีก็เป็นค่าว่าง
    $note = isset($_POST['save_note']) ? mysqli_real_escape_string($conn, trim($_POST['save_note'])) : '';

    if ($type == '-ถอนเงิน') {
        $amount = -1 * abs($amount); 
    } else {
        $amount = abs($amount);
    }

    $current_time = date('H:i:s');
    $full_datetime = $created_date . ' ' . $current_time;

    $can_proceed = true;
    if ($type == '-ถอนเงิน') {
        $check_query = mysqli_query($conn, "SELECT SUM(amount) as total FROM savings WHERE user_id = '$user_id'");
        $check_result = mysqli_fetch_assoc($check_query);
        $current_balance = $check_result['total'] ? $check_result['total'] : 0;
        
        if (abs($amount) > $current_balance) {
            $script_after_load = "<script>setTimeout(function(){ alert('ยอดเงินในกระปุกไม่เพียงพอ!'); }, 200);</script>";
            $can_proceed = false;
        }
    }

    if ($can_proceed) {
        // บันทึก note ลงฐานข้อมูล
        $sql = "INSERT INTO savings (user_id, type, amount, transaction_date, note) 
                VALUES ('$user_id', '$type', '$amount', '$full_datetime', '$note')";
        
        if (mysqli_query($conn, $sql)) {
            $msg = ($type == '+ฝากเงิน') ? 'ฝากเงินเข้ากระปุกเรียบร้อย!' : 'ถอนเงินเรียบร้อย!';
            $script_after_load = "<script>setTimeout(function(){ alert('$msg'); window.location='หยอดเงินเข้ากระปุก.php'; }, 200);</script>";
        } else {
             $error = mysqli_error($conn);
             $script_after_load = "<script>setTimeout(function(){ alert('เกิดข้อผิดพลาด: $error'); }, 200);</script>";
        }
    }
}

// --- [DATABASE] คำนวณยอดเงินรวม ---
$balance_query = mysqli_query($conn, "SELECT SUM(amount) as total FROM savings WHERE user_id = '$user_id'");
$balance_result = mysqli_fetch_assoc($balance_query);
$current_balance = $balance_result['total'] ? (float)$balance_result['total'] : 0;

// --- [DATABASE] ดึงข้อมูลเป้าหมาย (กำลังออม) ---
$goals_db = [];
$query = "SELECT goal_id as id, goal_name as name, goal_price as amount, created_date as date 
          FROM goals WHERE user_id = '$user_id' AND status='กำลังออม' ORDER BY created_date DESC";
$result = mysqli_query($conn, $query);
while($row = mysqli_fetch_assoc($result)) {
    $row['date'] = date('Y-m-d\TH:i', strtotime($row['date']));
    $goals_db[] = $row;
}
$json_goals = json_encode($goals_db);
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>หยอดเงินเข้ากระปุก - MooJomKep</title>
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
.balance-display { text-align: center; background: linear-gradient(135deg, #fff0f6 0%, #ffe6f2 100%); border-radius: var(--radius-md); padding: 20px; border: 1px solid var(--border-color); width: 100%; box-sizing: border-box; }
.balance-amount { font-size: 2.5rem; font-weight: 600; color: var(--primary-color); margin: 10px 0; text-shadow: 2px 2px 4px rgba(0,0,0,0.05); }
.inter-card-stats { display: flex; justify-content: flex-end; gap: 12px; margin-bottom: 0; }
.mini-stat-item { background: #fff; border: 1px solid var(--border-color); border-radius: 30px; padding: 5px 15px; display: flex; align-items: center; gap: 8px; box-shadow: 0 2px 8px rgba(255, 51, 153, 0.1); transition: transform 0.2s; min-width: 130px; }
.mini-stat-item:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(255, 51, 153, 0.2); }
.mini-stat-icon { width: 28px; height: 28px; background: var(--secondary-bg); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: var(--primary-color); flex-shrink: 0; }
.mini-stat-text { display: flex; flex-direction: column; line-height: 1.2; }
.mini-stat-label { font-size: 0.75rem; color: #888; font-weight: 400; }
.mini-stat-value { font-size: 0.95rem; font-weight: 600; color: var(--primary-color); }
.form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; align-items: end; }
.form-group { display: flex; flex-direction: column; gap: 8px; }
.form-group label { font-weight: 500; font-size: 0.95rem; color: #666; }
.form-control { padding: 12px 15px; font-size: 1rem; border-radius: var(--radius-md); border: 1px solid #ddd; background: #fafafa; transition: all 0.3s; font-family: 'Kanit', sans-serif; width: 100%; box-sizing: border-box; height: 50px; }
.form-control:focus { outline: none; border-color: var(--primary-color); background: #fff; box-shadow: 0 0 0 3px rgba(255, 51, 153, 0.1); }
.select-wrapper { position: relative; width: 100%; display: block; }
.select-wrapper select.form-control { appearance: none; -webkit-appearance: none; background-image: none !important; background-color: #fafafa; z-index: 2; position: relative; width: 100%; height: 50px; line-height: normal; }
.select-arrow { position: absolute; right: 15px; top: 50%; transform: translateY(-50%); width: 16px; height: 16px; pointer-events: none; transition: transform 0.3s ease; fill: none; stroke: #666; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; z-index: 3; }
.select-wrapper select:focus + .select-arrow { transform: translateY(-50%) rotate(180deg); }
.btn-primary { background: var(--primary-color); color: #fff; border: none; padding: 12px 5px; border-radius: var(--radius-md); font-size: 1rem; font-weight: 500; cursor: pointer; transition: all 0.3s; height: 50px; box-shadow: 0 4px 10px rgba(255, 51, 153, 0.3); white-space: nowrap; }
.btn-primary:hover { background: var(--primary-hover); transform: translateY(-2px); box-shadow: 0 6px 15px rgba(255, 51, 153, 0.4); }
.btn-success { background-color: var(--success-color); color: white; border: none; padding: 8px 15px; border-radius: var(--radius-md); cursor: pointer; font-weight: 600; transition: all 0.3s; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
.btn-success:hover { background-color: var(--success-hover); transform: translateY(-1px); box-shadow: 0 4px 8px rgba(0,0,0,0.2); }
.input-icon-wrapper { position: relative; width: 100%; }
.input-icon-wrapper input { padding-right: 40px; }
.input-icon-wrapper .calendar-icon { position: absolute; right: 12px; top: 50%; transform: translateY(-50%); width: 20px; height: 20px; fill: #aaa; cursor: pointer; transition: fill 0.2s; }
.input-icon-wrapper .calendar-icon:hover { fill: var(--primary-color); }
.filter-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px; }
.filter-toggle { display: inline-flex; align-items: center; gap: 8px; background: var(--secondary-bg); color: var(--primary-color); padding: 8px 15px; border-radius: 30px; font-weight: 500; cursor: pointer; transition: background 0.2s; }
.filter-toggle:hover { background: var(--border-color); }
#filterDropdown { background: #fff; border: 1px solid var(--border-color); box-shadow: 0 10px 30px rgba(0,0,0,0.1); border-radius: var(--radius-md); padding: 20px; top: 45px !important; left: auto !important; right: 0 !important; width: 250px; }
#filterDropdown input { border: 1px solid #eee !important; border-radius: 8px !important; margin-bottom: 5px; }
#filterDropdown input:focus { border-color: var(--primary-color) !important; }
.content-wrapper { flex: 1; position: relative; display: flex; flex-direction: column; overflow: hidden; }
.table-responsive { width: 100%; overflow-x: auto; border-radius: var(--radius-md); height: 100%; }
table { width: 100%; border-collapse: separate; border-spacing: 0; min-width: 800px; margin-bottom: auto; }
table th { background: var(--secondary-bg); color: var(--primary-color); padding: 15px; font-weight: 600; text-align: left; border-bottom: 2px solid var(--border-color); position: sticky; top: 0; z-index: 2;}
table td { padding: 15px; border-bottom: 1px solid #eee; color: #555; background: #fff; transition: background 0.2s; vertical-align: middle; }
table tr:last-child td { border-bottom: none; }
table tr:hover td { background: #fafafa; }
table th:first-child, table td:first-child { border-radius: var(--radius-md) 0 0 var(--radius-md); padding-left: 20px;}
table th:last-child, table td:last-child { border-radius: 0 var(--radius-md) var(--radius-md) 0; text-align: center;}
.progress { background: #eee; border-radius: 10px; overflow: hidden; height: 12px; margin: 5px 0 0 0; width: 100%; box-shadow: inset 0 1px 3px rgba(0,0,0,0.1); }
.progress-bar { height: 100%; transition: width 0.5s ease; border-radius: 10px; }
.progress-text { text-align: right; font-size: 0.8rem; font-weight: 600; color: var(--text-light); margin-top: 4px; }
.pagination-container { margin-top: auto; padding-top: 15px; display: flex; flex-direction: column; align-items: center; gap: 10px; }
.pagination { margin-top: 0; text-align: center; }
.pagination button { background: #fff; color: #555; border: 1px solid #ddd; min-width: 35px; height: 35px; border-radius: 8px; margin: 0 3px; font-weight: 500; cursor: pointer; }
.pagination button.current { background: var(--primary-color); color: #fff; border-color: var(--primary-color); box-shadow: 0 4px 10px rgba(255, 51, 153, 0.3); }
.pagination button:hover:not(:disabled):not(.current) { background: #f0f0f0; }
.pagination button:disabled { cursor: not-allowed; opacity: 0.6; }
.page-info { text-align: center; font-size: 0.9rem; color: #888; font-weight: 500; }
.empty-state { position: absolute; top: 70px; left: 0; right: 0; margin: auto; text-align: center; color: #aaa; z-index: 5; pointer-events: none; }
.empty-state svg { width: 60px; height: 60px; fill: #eee; margin-bottom: 10px; }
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
  .mini-stat-label { font-size: 0.75rem; }
  .mini-stat-value { font-size: 0.95rem; }
  .form-grid { grid-template-columns: 1fr; }
  .balance-amount { font-size: 2rem; }
  table th, table td { padding: 10px; font-size: 0.9rem; }
  .pagination { display: flex; justify-content: center; flex-wrap: nowrap; gap: 3px; align-items: center; }
  .pagination button { white-space: nowrap; font-size: 0.8rem; padding: 0; width: 28px; height: 28px; min-width: 28px; display: flex; align-items: center; justify-content: center; line-height: 1; border-radius: 6px; }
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
        <a href="หยอดเงินเข้ากระปุก.php" class="active">หยอดเงินเข้ากระปุก</a>
        <a href="เป้าหมายที่สำเร็จ.php">เป้าหมายที่สำเร็จ</a>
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
  
  <h2 class="main-title">หยอดเงินเข้ากระปุก</h2>

  <div class="container-grid">
    
    <div class="card">
        <div class="balance-display">
            <h3 style="margin:0; color:var(--primary-color); font-size: 1.1rem;">เงินในกระปุกคงเหลือ</h3>
            <p id="bigTotalDisplay" class="balance-amount"><?php echo number_format($current_balance, 2); ?> บาท</p>
            <small style="color:var(--text-light);">เงินจำนวนนี้สามารถใช้เลือกซื้อเป้าหมายด้านล่างเมื่อยอดถึงกำหนด</small>
        </div>
    </div>

    <div class="card">
      <h3 class="card-title">ทำรายการฝาก-ถอน</h3>
      <form id="saveForm" method="POST" action="">
        <div class="form-grid">
          
          <div class="form-group">
            <label>ประเภทรายการ</label>
            <div class="select-wrapper">
                <select id="transactionType" name="transaction_type" class="form-control" required style="font-weight:600;">
                    <option value="+ฝากเงิน" style="color:green;">+ ฝากเงินเข้ากระปุก</option>
                    <option value="-ถอนเงิน" style="color:red;">- ถอนเงินในกระปุก</option>
                </select>
                <svg class="select-arrow" viewBox="0 0 24 24">
                    <polyline points="6 9 12 15 18 9"></polyline>
                </svg>
            </div>
          </div>

          <div class="form-group">
            <label>จำนวนเงิน (บาท)</label>
            <input type="text" id="saveAmount" name="save_amount" class="form-control" placeholder="ระบุจำนวนเงิน" required>
          </div>
          
          <div class="form-group">
            <label>วันที่ทำรายการ</label>
            <div class="input-icon-wrapper">
              <input type="text" id="saveDate" name="save_date" class="form-control" placeholder="วว/ดด/ปปปป" required>
              <svg class="calendar-icon" viewBox="0 0 24 24">
                <path d="M19 4h-1V2h-2v2H8V2H6v2H5c-1.11 0-1.99.9-1.99 2L3 20c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V10h14v10zm0-12H5V6h14v2z"/>
              </svg>
            </div>
          </div>

          <div class="form-group">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <label>หมายเหตุ (ถ้ามี)</label>
                <span id="noteCharCount" style="font-size: 0.85rem; color: #888;">0/40</span>
            </div>
            <input type="text" id="saveNote" name="save_note" class="form-control" placeholder="เช่น ค่าขนม, เก็บเงินเพิ่ม" maxlength="40">
          </div>

          <div class="form-group">
            <button type="submit" id="submitBtn" class="btn-primary">บันทึกรายการ</button>
          </div>

        </div>
      </form>
    </div>

    <div class="stats inter-card-stats" id="statsContainer" style="display: none;">
      <div class="mini-stat-item">
        <div class="mini-stat-icon">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor">
            <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/>
          </svg>
        </div>
        <div class="mini-stat-text">
          <span class="mini-stat-label">ที่ซื้อได้</span>
          <span class="mini-stat-value"><span id="affordableGoals">0</span> เป้าหมาย</span>
        </div>
      </div>
      <div class="mini-stat-item">
        <div class="mini-stat-icon">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V5h14v14z"/><path d="M7 12h2v5H7zm4-3h2v8h-2zm4-3h2v11h-2z"/></svg>
        </div>
        <div class="mini-stat-text">
          <span class="mini-stat-label">เป้าหมายทั้งหมด</span>
          <span class="mini-stat-value"><span id="totalGoals">0</span> เป้าหมาย</span>
        </div>
      </div>
      <div class="mini-stat-item">
        <div class="mini-stat-icon">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M11.8 10.9c-2.27-.59-3-1.2-3-2.15 0-1.09 1.01-1.85 2.7-1.85 1.78 0 2.44.85 2.5 2.1h2.21c-.07-1.72-1.12-3.3-3.21-3.81V3h-3v2.16c-1.94.42-3.5 1.68-3.5 3.61 0 2.31 1.91 3.46 4.7 4.13 2.5.6 3 1.48 3 2.41 0 .69-.49 1.79-2.7 1.79-2.06 0-2.87-.92-2.98-2.1h-2.2c.12 2.19 1.76 3.42 3.68 3.83V21h3v-2.15c1.95-.37 3.5-1.5 3.5-3.55 0-2.84-2.43-3.81-4.7-4.4z"/></svg>
        </div>
        <div class="mini-stat-text">
          <span class="mini-stat-label">มูลค่ารวม</span>
          <span class="mini-stat-value"><span id="totalGoalPrice">0</span> บาท</span>
        </div>
      </div>
    </div>

    <div class="card card-table-layout">
      <div class="filter-bar">
        <h3 class="card-title" style="margin-bottom:0;">รายการเป้าหมายที่เลือกซื้อได้</h3>
        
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
              <input type="text" id="filterName" class="form-control" placeholder="ค้นหาชื่อเป้าหมาย" style="padding: 8px;">
            </div>

            <div style="margin-bottom:12px;">
              <label style="font-size:0.9rem; font-weight:600; color:#ff3366;">ราคาเป้าหมาย (บาท)</label>
              <input type="text" id="filterAmount" class="form-control" placeholder="จำนวนเงิน" style="padding: 8px;">
            </div>

            <div style="margin-bottom:12px;">
              <label style="font-size:0.9rem; font-weight:600; color:#ff3366;">วันที่สร้างเป้าหมาย</label>
              <div class="input-icon-wrapper">
                <input type="text" id="filterDate" class="form-control" placeholder="วว/ดด/ปปปป" style="padding: 8px;">
                <svg class="calendar-icon" style="right: 8px;" viewBox="0 0 24 24">
                  <path d="M19 4h-1V2h-2v2H8V2H6v2H5c-1.11 0-1.99.9-1.99 2L3 20c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V10h14v10zm0-12H5V6h14v2z"/>
                </svg>
              </div>
            </div>

            <div style="margin-bottom:12px;">
              <label style="font-size:0.9rem; font-weight:600; color:#ff3366;">ความคืบหน้า</label>
              <select id="filterProgress" class="form-control" style="padding: 8px;">
                <option value="">ทั้งหมด</option>
                <option value="0-49">0 - 49%</option>
                <option value="50-79">50 - 79%</option>
                <option value="80-100">80 - 100%</option>
              </select>
            </div>

            <div style="display:flex; justify-content:flex-end;">
              <button id="resetFilterBtn" style="background:#ff6699; color:#fff; border:none; padding:5px 15px; border-radius:20px; cursor:pointer; font-size:0.85rem;">Reset</button>
            </div>
          </div>
        </div>
      </div>

      <div class="content-wrapper">
        <div class="table-responsive">
            <table id="recordTable">
            <thead>
                <tr>
                <th width="25%">ชื่อเป้าหมาย</th>
                <th width="20%">ราคาเป้าหมาย (บาท)</th>
                <th width="20%">วันที่สร้างเป้าหมาย</th>
                <th width="25%">ความคืบหน้า</th>
                <th width="10%" style="text-align:center;">เลือก</th>
                </tr>
            </thead>
            <tbody></tbody>
            </table>
        </div>
        
        <div id="noGoalsMessage" class="empty-state" style="display:none;">
            <svg viewBox="0 0 24 24"><path d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-7 14h-2v-4h2v4zm0-6h-2V7h2v4z"/></svg>
            <p>ไม่พบเป้าหมายที่เลือกซื้อได้</p>
        </div>
      </div>

      <div class="pagination-container">
        <div id="pagination" class="pagination"></div>
        <div id="pageInfo" class="page-info"></div>
      </div>

    </div>
    </div>
</main>

<footer>
  <p>© 2025 MooJomKep — เว็บไซต์ออมเงินสำหรับนักศึกษา</p>
  <p style="font-size: 0.8rem; margin-top: 5px;">Contact : Facebook: MooJomKep | Moojomkep@gmail.com | Bangkok, Thailand</p>
</footer>

<?php echo $script_after_load; ?>

<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://npmcdn.com/flatpickr/dist/l10n/th.js"></script>
<script src="timer.js"></script>

<script>
// --- รับข้อมูลจาก PHP ---
let goals = <?php echo $json_goals; ?>;
let currentTotalSavings = <?php echo $current_balance; ?>;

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
    initThaiDatepicker("#saveDate", new Date()); 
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

// --- ตัวแปรหลัก ---
const saveForm = document.getElementById("saveForm");
const saveAmountInput = document.getElementById("saveAmount");
const saveDateInput = document.getElementById("saveDate");
const transactionType = document.getElementById("transactionType"); 
const recordTableBody = document.querySelector("#recordTable tbody");
const statsContainer = document.getElementById("statsContainer");
const totalGoalsEl = document.getElementById("totalGoals");
const totalGoalPriceEl = document.getElementById("totalGoalPrice");
const affordableGoalsEl = document.getElementById("affordableGoals");
const bigTotalDisplay = document.getElementById("bigTotalDisplay");
const noGoalsMessage = document.getElementById("noGoalsMessage");

// --- LOGIC เปลี่ยนสี Dropdown ---
function updateTransactionColor() {
    if(transactionType.value === "+ฝากเงิน") {
        transactionType.style.color = "green";
    } else {
        transactionType.style.color = "red";
    }
}
transactionType.addEventListener("change", updateTransactionColor);
transactionType.addEventListener("change", function() { this.blur(); });
updateTransactionColor();

let currentPage = 1;
const rowsPerPage = 10;
let currentFilteredGoals = []; 

saveAmountInput.addEventListener("input",(e)=>{
  let value = e.target.value.replace(/,/g,'').replace(/[^\d]/g,'');
  e.target.value = value?parseInt(value).toLocaleString(): '';
});

// [เพิ่ม] ตัวนับคำ
const saveNoteInput = document.getElementById("saveNote");
const noteCharCount = document.getElementById("noteCharCount");
saveNoteInput.addEventListener("input", (e) => {
    const len = e.target.value.length;
    noteCharCount.textContent = `${len}/40`;
});

function formatThaiDateTime(dateStr) {
    if(!dateStr) return "-";
    let datePart = dateStr.split('T')[0];
    let timePart = dateStr.split('T')[1] || "00:00"; 
    let [y, m, d] = datePart.split('-').map(Number);
    let [hr, min] = timePart.split(':').map(Number);
    const thaiMonths = ["ม.ค.", "ก.พ.", "มี.ค.", "เม.ย.", "พ.ค.", "มิ.ย.", "ก.ค.", "ส.ค.", "ก.ย.", "ต.ค.", "พ.ย.", "ธ.ค."];
    const thaiYear = y + 543;
    return `${d} ${thaiMonths[m-1]} ${thaiYear} ${hr.toString().padStart(2, '0')}:${min.toString().padStart(2, '0')} น.`;
}

// --- Render Table ---
function renderTable(dataToRender = goals) {
  // Update Big Balance
  bigTotalDisplay.textContent = currentTotalSavings.toLocaleString() + " บาท";
  bigTotalDisplay.style.color = currentTotalSavings < 0 ? "red" : "var(--primary-color)";

  currentFilteredGoals = dataToRender; 

  if (currentFilteredGoals.length === 0) {
    statsContainer.style.display = "none";
    recordTableBody.innerHTML = ""; 
    noGoalsMessage.style.display = "block"; 
    
    // Clear Pagination and Page Info
    const paginationDiv = document.getElementById("pagination");
    const pageInfoEl = document.getElementById("pageInfo");
    if(paginationDiv) paginationDiv.innerHTML = "";
    if(pageInfoEl) pageInfoEl.innerText = "";
    
    return;
  } else {
    noGoalsMessage.style.display = "none"; 
  }

  statsContainer.style.display = "flex"; 
  totalGoalsEl.textContent = currentFilteredGoals.length;
  
  const totalPrice = currentFilteredGoals.reduce((sum, g) => sum + Number(g.amount), 0);
  totalGoalPriceEl.textContent = totalPrice.toLocaleString();

  const affordableCount = currentFilteredGoals.filter(g => currentTotalSavings >= Number(g.amount)).length;
  affordableGoalsEl.textContent = affordableCount;

  currentFilteredGoals.sort((a, b) => {
      if (a.date < b.date) return 1;
      if (a.date > b.date) return -1;
      return 0;
  });

  const totalPages = Math.ceil(currentFilteredGoals.length / rowsPerPage);
  if(currentPage > totalPages) currentPage = totalPages || 1;
  const start = (currentPage-1)*rowsPerPage;
  const end = start + rowsPerPage;
  const pageGoals = currentFilteredGoals.slice(start,end);

  recordTableBody.innerHTML = ''; 

  pageGoals.forEach((goal) => {
    const goalAmount = Number(goal.amount);
    
    let progressPercent = 0;
    if(goalAmount > 0) {
        progressPercent = Math.floor((currentTotalSavings / goalAmount) * 100);
    }
    if(progressPercent < 0) progressPercent = 0;
    
    const displayPercent = progressPercent > 100 ? 100 : progressPercent;

    let barColor = "#ff3366";
    if(displayPercent >= 80) barColor = "#33cc33";
    else if(displayPercent >= 50) barColor = "#ffcc33";

    const isReadyToBuy = currentTotalSavings >= goalAmount;
    let selectBtnHtml = '';
    if(isReadyToBuy) {
        // [IMPORTANT] ส่ง ID ของเป้าหมายไปให้ฟังก์ชัน selectGoal เพื่อส่งไป PHP
        selectBtnHtml = `<button class="btn-success" onclick="selectGoal(${goal.id}, '${goal.name}', ${goalAmount})">เลือก</button>`;
    } else {
        const needed = goalAmount - currentTotalSavings;
        const text = needed > 0 ? `ขาด ${needed.toLocaleString()}` : "เงินไม่พอ";
        selectBtnHtml = `<span style="color:#bbb; font-size:0.85rem;">${text}</span>`;
    }

    const displayDate = formatThaiDateTime(goal.date);

    recordTableBody.innerHTML += `<tr>
      <td><strong>${goal.name}</strong></td>
      <td>${goalAmount.toLocaleString()} บาท</td>
      <td>${displayDate}</td>
      <td>
        <div class="progress">
          <div class="progress-bar" style="width:${displayPercent}%; background-color:${barColor}"></div>
        </div>
        <div class="progress-text">${displayPercent}%</div>
      </td>
      <td style="text-align:center;">${selectBtnHtml}</td>
    </tr>`;
  });

  renderPagination(totalPages);
}

// --- Filter Logic ---
const filterToggle = document.getElementById('filterToggle');
const filterDropdown = document.getElementById('filterDropdown');
filterToggle.addEventListener('click', (e)=>{ 
    e.stopPropagation();
    filterDropdown.style.display = filterDropdown.style.display==='none'?'block':'none'; 
});
document.addEventListener('click', e=>{ 
    if(!filterDropdown.contains(e.target) && !filterToggle.contains(e.target)) {
        filterDropdown.style.display='none'; 
    }
});

const filterName = document.getElementById('filterName');
const filterAmount = document.getElementById('filterAmount'); 
const filterDate = document.getElementById('filterDate'); 
const filterProgress = document.getElementById('filterProgress');
const resetFilterBtn = document.getElementById('resetFilterBtn');

filterName.addEventListener('input', applyFilter);
filterDate.addEventListener('change', applyFilter);
filterProgress.addEventListener('change', applyFilter);
filterAmount.addEventListener('input', (e) => {
    let value = e.target.value.replace(/,/g,'').replace(/[^\d]/g,'');
    e.target.value = value ? parseInt(value).toLocaleString() : '';
    applyFilter();
});

resetFilterBtn.addEventListener('click',()=>{
  filterName.value='';
  filterAmount.value='';
  filterProgress.value='';
  const fp = filterDate._flatpickr;
  if(fp) fp.clear();
  currentPage = 1;
  applyFilter();
});

function applyFilter() {
  const nameText = filterName.value.toLowerCase();
  const amountText = filterAmount.value.replace(/,/g,''); 
  const dateText = filterDate.value; 
  const progressRange = filterProgress.value;

  const filteredGoals = goals.filter(g => {
      const goalAmount = Number(g.amount);
      const goalDateOnly = g.date ? g.date.split('T')[0] : "";
      const matchName = g.name.toLowerCase().includes(nameText);
      const matchAmount = amountText ? goalAmount.toString().includes(amountText) : true;
      let matchDate = true;
      if(dateText) matchDate = goalDateOnly === dateText;

      let matchProgress = true;
      let percent = 0;
      if(goalAmount > 0) percent = Math.floor((currentTotalSavings / goalAmount) * 100);
      const displayPercent = percent > 100 ? 100 : (percent < 0 ? 0 : percent);

      if(progressRange) {
          const [min, max] = progressRange.split('-').map(Number);
          if(max === 100) matchProgress = displayPercent >= min; 
          else matchProgress = displayPercent >= min && displayPercent <= max;
      }
      return matchName && matchAmount && matchDate && matchProgress;
  });
  
  currentPage = 1; 
  renderTable(filteredGoals);
}

function renderPagination(totalPages){
    const paginationDiv = document.getElementById("pagination");
    const pageInfoEl = document.getElementById("pageInfo");

    if (totalPages <= 1) {
        paginationDiv.innerHTML = "";
        if (pageInfoEl) pageInfoEl.innerText = "";
        return;
    }

    const maxVisible = 5;
    const currentGroup = Math.ceil(currentPage / maxVisible);
    const startPage = (currentGroup - 1) * maxVisible + 1;
    let endPage = startPage + maxVisible - 1;
    if (endPage > totalPages) endPage = totalPages;

    let html = ``;
    html += `<button ${currentPage===1?'disabled':''} onclick="changePage(1)" title="หน้าแรก">«</button> `;
    html += `<button ${currentPage===1?'disabled':''} onclick="changePage(currentPage-1)" title="ก่อนหน้า">‹</button> `;
    for (let i = startPage; i <= endPage; i++) {
        html += `<button class="${currentPage===i?'current':''}" onclick="changePage(${i})">${i}</button> `;
    }
    html += `<button ${currentPage===totalPages?'disabled':''} onclick="changePage(currentPage+1)" title="ถัดไป">›</button> `;
    html += `<button ${currentPage===totalPages?'disabled':''} onclick="changePage(${totalPages})" title="หน้าสุดท้าย">»</button>`;
    
    paginationDiv.innerHTML = html;
    if(pageInfoEl) pageInfoEl.innerText = `หน้า ${currentPage} จาก ${totalPages} หน้า`;
}

function changePage(page){
  currentPage = page;
  renderTable(currentFilteredGoals); 
}

// --- ฟังก์ชันเลือกซื้อเป้าหมาย (ส่ง ID ไป PHP) ---
function selectGoal(id, name, price) {
    if(confirm(`ยืนยันที่จะเลือกเป้าหมาย "${name}" หรือไม่?\nยอดเงินในกระปุกจะถูกหักออก ${price.toLocaleString()} บาท`)) {
        // ส่ง id ไปที่ URL parameter เพื่อให้ PHP จัดการตัดเงินและย้ายข้อมูล
        window.location.href = 'หยอดเงินเข้ากระปุก.php?buy_goal_id=' + id;
    }
}

// --- Form Submit: Client Validation Only ---
saveForm.addEventListener("submit", (e) => {
    let amountInput = Number(saveAmountInput.value.replace(/,/g,''));
    if(isNaN(amountInput) || amountInput <= 0) {
        e.preventDefault();
        alert("กรุณากรอกจำนวนเงินให้ถูกต้อง");
        return;
    }

    const dateValue = saveDateInput.value;
    const todayObj = new Date();
    const year = todayObj.getFullYear();
    const month = String(todayObj.getMonth() + 1).padStart(2, '0');
    const day = String(todayObj.getDate()).padStart(2, '0');
    const todayString = `${year}-${month}-${day}`;

    if (dateValue !== todayString) {
        e.preventDefault();
        alert("วันที่ทำรายการไม่ถูกต้อง โปรดเลือกวันที่ทำรายการปัจจุบัน");
        return;
    }

    const type = transactionType.value;
    if(type === '-ถอนเงิน') {
        if(amountInput > currentTotalSavings) {
            e.preventDefault();
            alert(`ยอดเงินในกระปุกไม่เพียงพอ! (มีอยู่ ${currentTotalSavings.toLocaleString()} บาท)`);
            return;
        }
    }

    const d = new Date(dateValue);
    const showDate = `${d.getDate()}/${d.getMonth()+1}/${d.getFullYear()+543}`;
    let msg = type === "+ฝากเงิน" 
        ? `คุณต้องการฝากเงินเข้ากระปุกนี้หรือไม่?\n\nวันที่: ${showDate}\nจำนวนเงิน: ${amountInput.toLocaleString()} บาท`
        : `คุณต้องการถอนเงินในกระปุกนี้หรือไม่?\n\nวันที่: ${showDate}\nจำนวนเงิน: ${amountInput.toLocaleString()} บาท`;

    if(!confirm(msg)) {
        e.preventDefault();
    }
});

applyFilter(); // เริ่มต้นแสดงผล

</script>
</body>
</html>