<?php
session_start();
include 'config.php';

// ตั้งค่าให้รองรับภาษาไทยและเวลาไทย
mysqli_set_charset($conn, "utf8");
date_default_timezone_set('Asia/Bangkok');

// 1. ตรวจสอบการล็อกอิน
if (!isset($_SESSION['user_id'])) {
    header("Location: เข้าสู่ระบบ.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'];

// --- [ดึงข้อมูลผู้ใช้] ---
$sql_user = "SELECT * FROM users WHERE user_id = '$user_id'";
$result_user = mysqli_query($conn, $sql_user);
$user_data = mysqli_fetch_assoc($result_user);
$user_avatar = !empty($user_data['avatar']) ? $user_data['avatar'] : '';

$avatar_display_src = $user_avatar ? $user_avatar . "?v=" . time() : "";
$bg_style_navbar = $user_avatar ? 'background: transparent;' : 'background: #fff; color: var(--primary-color);';
$bg_style_stats_header = $user_avatar ? 'background: transparent;' : 'background: var(--primary-color); color: #fff;';

// --- [1] คำนวณเงินในกระปุก ---
$sql_balance = "SELECT SUM(amount) as total FROM savings WHERE user_id = '$user_id'";
$result_balance = mysqli_query($conn, $sql_balance);
$row_balance = mysqli_fetch_assoc($result_balance);
$current_balance = $row_balance['total'] ? (float)$row_balance['total'] : 0;

// --- [2] นับจำนวนรายการบันทึก ---
$sql_tx = "SELECT COUNT(*) as count FROM savings WHERE user_id = '$user_id'";
$result_tx = mysqli_query($conn, $sql_tx);
$row_tx = mysqli_fetch_assoc($result_tx);
$total_tx = $row_tx['count'];

// --- [3] ดึงข้อมูลเป้าหมายทั้งหมด ---
$all_goals_data = [];
$total_confirmed_amount_score = 0; 
$count_confirmed_success = 0; // นับเฉพาะที่ยืนยันแล้ว

$sql_goals = "SELECT goal_name as name, goal_price as amount, status, created_date, completed_date 
              FROM goals 
              WHERE user_id = '$user_id' 
              ORDER BY 
                CASE 
                    WHEN status = 'รอยืนยัน' THEN 1 
                    WHEN status = 'กำลังออม' THEN 2 
                    ELSE 3 
                END, created_date DESC";

$result_goals = mysqli_query($conn, $sql_goals);

while ($row = mysqli_fetch_assoc($result_goals)) {
    $row['amount'] = (float)$row['amount'];
    $row['raw_status'] = $row['status']; // เก็บสถานะจริงจาก DB
    
    // คำนวณ % ความคืบหน้า
    if ($row['amount'] > 0) {
        // ถ้าสถานะเป็น ยืนยันแล้ว หรือ รอยืนยัน ให้ถือว่า 100%
        if ($row['raw_status'] == 'ยืนยันแล้ว' || $row['raw_status'] == 'รอยืนยัน') {
            $row['percent'] = 100;
        } else {
            // ถ้ากำลังออม ให้คำนวณจากเงินกองกลาง
            $percent = floor(($current_balance / $row['amount']) * 100);
            $row['percent'] = ($percent > 100) ? 100 : ($percent < 0 ? 0 : $percent);
        }
    } else {
        $row['percent'] = 0;
    }

    // Flag สำหรับการแยกหมวดหมู่ในกราฟ (นับเฉพาะยืนยันแล้ว)
    $row['isCompleted'] = ($row['raw_status'] == 'ยืนยันแล้ว');

    // นับคะแนนและจำนวนเป้าหมายที่สำเร็จ (เฉพาะยืนยันแล้ว)
    if ($row['raw_status'] == 'ยืนยันแล้ว') {
        $total_confirmed_amount_score += $row['amount'];
        $count_confirmed_success++; 
    }
    
    $all_goals_data[] = $row;
}

$json_all_data = json_encode($all_goals_data, JSON_UNESCAPED_UNICODE);

// --- [6] คำนวณสถิติ ---
$total_goals_count = count($all_goals_data);

// [แก้ไข] ใช้สูตรคำนวณแบบเก่า: หาค่าเฉลี่ยของ % ความคืบหน้าทั้งหมด
$sum_percent = 0;
foreach ($all_goals_data as $g) {
    $sum_percent += $g['percent'];
}
// ถ้าไม่มีเป้าหมายให้เป็น 0, ถ้ามีให้เอาผลรวม % หารด้วยจำนวนเป้าหมาย
$average_success_rate = ($total_goals_count > 0) ? round($sum_percent / $total_goals_count) : 0;

// --- [7] คะแนนรวม ---
$money_score = floor($total_confirmed_amount_score / 10);

$sql_mission = "SELECT SUM(m.points) as total 
                FROM missions_log l
                JOIN missions m ON l.mission_id = m.id
                WHERE l.user_id = '$user_id'";
$result_mission = mysqli_query($conn, $sql_mission);
$mission_score = mysqli_fetch_assoc($result_mission)['total'] ?? 0;

$total_score_all = $money_score + $mission_score;
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>สถิติ (คะแนนโดยรวม) - MooJomKep</title>
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<link rel="icon" type="image/png" href="Moo.png">
<style>
/* --- ธีมสีหลัก --- */
:root {
  --primary-color: #ff3399;       
  --primary-hover: #e60080;       
  --secondary-bg: #ffe6f2;        
  --border-color: #ffcce6;        
  --text-dark: #444;
  --text-light: #888;
  --shadow-card: 0 4px 20px rgba(255, 51, 153, 0.15);
  --radius-lg: 20px;
  --radius-md: 12px;
}

html, body {
  margin:0; padding:0; font-family:'Kanit',sans-serif;
  background-color: #fff8fb;
  background-image: radial-gradient(var(--secondary-bg) 1px, transparent 1px);
  background-size: 20px 20px;
  color: var(--text-dark);
  display:flex; flex-direction:column; min-height:100vh;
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
.user-avatar { width:40px; height:40px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-weight:600; cursor:pointer; border: none; box-shadow: 0 2px 5px rgba(0,0,0,0.1); overflow: hidden; }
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

/* Profile & Stats */
.profile-row { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 15px; padding-bottom: 20px; border-bottom: 1px dashed var(--border-color); margin-bottom: 20px; text-align: center; }
.profile-pic { width: 90px; height: 90px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 2.5rem; font-weight: 600; border: none; box-shadow: none; overflow: hidden; }
.profile-pic img { width: 100%; height: 100%; object-fit: cover; }
.profile-info h3 { margin: 0; color: var(--primary-color); font-size: 1.6rem; }
.profile-info p { margin: 5px 0 0; color: #666; font-size: 1rem; }

.stats-grid-6 { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 15px; margin-bottom: 0; }
.stat-box { background: #fff; border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 20px 15px; text-align: center; transition: all 0.3s ease; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; box-shadow: 0 2px 8px rgba(255, 51, 153, 0.05); cursor: default; }
.stat-box:hover { transform: translateY(-3px); box-shadow: 0 5px 15px rgba(255, 51, 153, 0.2); }
.stat-icon { width: 45px; height: 45px; background: var(--secondary-bg); color: var(--primary-color); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin-bottom: 3px; transition: all 0.3s ease; }
.stat-box:hover .stat-icon { background: var(--primary-color); color: #fff; transform: scale(1.1); }
.stat-icon svg { width: 22px; height: 22px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
.stat-val { font-size: 1.4rem; font-weight: 600; color: var(--primary-color); line-height: 1; }
.stat-label { font-size: 0.85rem; color: #888; font-weight: 500; }

.charts-wrapper { display: flex; flex-wrap: wrap; gap: 20px; margin-top: 10px; }
.chart-container { background: #fff; border: 1px solid #eee; border-radius: var(--radius-md); padding: 15px; flex: 1; min-width: 300px; }
.chart-container h4 { text-align: center; color: #666; margin-top: 0; margin-bottom: 15px; }
.canvas-holder-bar { height: 400px; position: relative; width: 100%; }
.canvas-holder-pie { height: 300px; position: relative; width: 100%; display: flex; justify-content: center; }

/* Filter & Table */
.filter-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px; }
.filter-toggle { display: inline-flex; align-items: center; gap: 8px; background: var(--secondary-bg); color: var(--primary-color); padding: 8px 15px; border-radius: 30px; font-weight: 500; cursor: pointer; transition: background 0.2s; }
.filter-toggle:hover { background: var(--border-color); }
#filterDropdown { background: #fff; border: 1px solid var(--border-color); box-shadow: 0 10px 30px rgba(0,0,0,0.1); border-radius: var(--radius-md); padding: 20px; top: 45px !important; left: auto !important; right: 0 !important; width: 250px; z-index: 10; }
#filterDropdown input, #filterDropdown select { width: 100%; padding: 8px; border: 1px solid #eee; border-radius: 8px; margin-bottom: 5px; box-sizing: border-box; font-family: 'Kanit'; font-size: 1rem; }
#filterDropdown input:focus, #filterDropdown select:focus { outline: none; border-color: var(--primary-color); }

.content-wrapper { flex: 1; position: relative; display: flex; flex-direction: column; overflow: hidden; }
.table-responsive { width: 100%; overflow-x: auto; border-radius: var(--radius-md); height: 100%; }
table { width: 100%; border-collapse: separate; border-spacing: 0; min-width: 700px; margin-bottom: auto; }
table th { background: var(--secondary-bg); color: var(--primary-color); padding: 15px; font-weight: 600; text-align: left; border-bottom: 2px solid var(--border-color); position: sticky; top: 0; z-index: 2; }
table td { padding: 15px; border-bottom: 1px solid #eee; color: #555; background: #fff; transition: background 0.2s; vertical-align: middle; }
table tr:last-child td { border-bottom: none; }
table tr:hover td { background: #fafafa; }
table th:first-child, table td:first-child { border-radius: var(--radius-md) 0 0 var(--radius-md); padding-left: 20px; }
table th:last-child, table td:last-child { border-radius: 0 var(--radius-md) var(--radius-md) 0; text-align: center; }

/* Status Badges */
.status-badge { padding: 4px 12px; border-radius: 20px; font-size: 0.85rem; color: white; display: inline-block; font-weight: 500; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
.status-done { background: #4caf50; } /* เขียว */
.status-waiting { background: #ff7f07; color: #fff; } /* ส้มเข้ม (รอการยืนยัน) */
.status-process { background: #ffb347; } /* ส้มอ่อน (กำลังออม) */

.progress { background: #eee; border-radius: 10px; overflow: hidden; height: 12px; margin: 5px 0 0 0; width: 100%; box-shadow: inset 0 1px 3px rgba(0,0,0,0.1); }
.progress-bar { height: 100%; transition: width 0.5s ease; border-radius: 10px; }
.progress-text { text-align: right; font-size: 0.8rem; font-weight: 600; margin-top: 4px; }
.empty-state { position: absolute; top: 70px; left: 0; right: 0; margin: auto; text-align: center; color: #aaa; z-index: 5; pointer-events: none; }
.empty-state svg { width: 60px; height: 60px; fill: #eee; margin-bottom: 10px; }

.pagination-container { margin-top: auto; padding-top: 15px; display: flex; flex-direction: column; align-items: center; gap: 10px; }
.pagination { margin-top: 0; text-align: center; }
.pagination button { background: #fff; color: #555; border: 1px solid #ddd; min-width: 35px; height: 35px; border-radius: 8px; margin: 0 3px; font-weight: 500; cursor: pointer; }
.pagination button.current { background: var(--primary-color); color: #fff; border-color: var(--primary-color); box-shadow: 0 4px 10px rgba(255, 51, 153, 0.3); }
.pagination button:hover:not(:disabled):not(.current) { background: #f0f0f0; }
.pagination button:disabled { cursor: not-allowed; opacity: 0.6; }
.page-info { text-align: center; font-size: 0.9rem; color: #888; font-weight: 500; }
footer { text-align:center; background: var(--primary-color); color: #fff; padding:20px; margin-top:auto; border-top: 1px solid #eee; font-size: 0.9rem; }

@media(max-width:768px){
  h2.main-title { font-size: 1.5rem; margin-bottom: 15px; }
  h3.card-title { font-size: 1.1rem; }
  .navbar ul { position:absolute; top:100%; left:0; right:0; flex-direction:column; background:var(--primary-color); padding:20px; display:none; clip-path: polygon(0 0, 100% 0, 100% 0, 0 0); transition: 0.4s; }
  .navbar ul.show { display:flex; clip-path: polygon(0 0, 100% 0, 100% 100%, 0 100%); }
  .navbar ul li { width: 100%; position: static; }
  .navbar-toggle { display:flex; }
  .navbar ul li a.has-arrow { justify-content: space-between; }
  .dropdown-content { position: relative; width: 95%; margin: 5px auto; box-shadow: none; background: #fff; border: 1px solid var(--border-color); top: 0; opacity: 1; max-height: 0; visibility: hidden; }
  .dropdown.open .dropdown-content { max-height: 500px; visibility: visible; }
  .dropdown-content a { color: var(--text-dark) !important; padding-left: 30px; border-radius: 0; }
  .dropdown-content a:first-child { border-radius: var(--radius-md) var(--radius-md) 0 0; }
  .dropdown-content a:last-child { border-radius: 0 0 var(--radius-md) var(--radius-md); }
  .dropdown-content a:hover { background: var(--secondary-bg) !important; color: var(--primary-color) !important; }
  .container-grid { padding: 0; gap: 15px; }
  .card { padding: 15px; border-radius: 15px; }
  .stats-grid-6 { grid-template-columns: repeat(2, 1fr); gap: 10px; }
  .stat-box { padding: 15px 10px; min-height: 110px; }
  .charts-wrapper { flex-direction: row; flex-wrap: nowrap; overflow-x: auto; padding-bottom: 15px; gap: 15px; scroll-snap-type: x mandatory; }
  .chart-container { min-width: 85vw; flex: 0 0 auto; scroll-snap-align: center; }
  .canvas-holder-bar { height: 300px; }
  table th, table td { padding: 10px; font-size: 0.85rem; }
  .pagination { display: flex; justify-content: center; flex-wrap: nowrap; gap: 3px; }
  .pagination button { font-size: 0.8rem; padding: 0; width: 28px; height: 28px; min-width: 28px; line-height: 1; }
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
      <a href="#" class="has-arrow">
          ออมเงิน 
          <svg class="nav-arrow" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"></polyline></svg>
      </a>
      <div class="dropdown-content">
        <a href="เป้าหมายที่ต้องการออม.php">เป้าหมายที่ต้องการออม</a>
        <a href="หยอดเงินเข้ากระปุก.php">หยอดเงินเข้ากระปุก</a>
        <a href="เป้าหมายที่สำเร็จ.php">เป้าหมายที่สำเร็จ</a>
      </div>
    </li>
    <li><a href="รายรับ-รายจ่าย.php">รายรับ-รายจ่าย</a></li>
    <li class="dropdown">
      <a href="#" class="active has-arrow">
          ภาพรวม 
          <svg class="nav-arrow" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"></polyline></svg>
      </a>
      <div class="dropdown-content">
        <a href="สถิติ.php" class="active">สถิติ</a>
        <a href="เลเวล.php">เลเวล</a>
        <a href="เหรียญตรา.php">เหรียญตรา</a>
      </div>
    </li>
    <li><a href="ภารกิจ.php">ภารกิจ</a></li>
    <li id="loginLi" style="position: relative;">
      <?php if(isset($_SESSION['user_id'])): ?>
        <div class="dropdown" id="avatarDropdown">
          <div class="user-avatar" style="<?php echo $bg_style_navbar; ?>">
            <?php echo $user_avatar ? "<img src='$avatar_display_src'>" : strtoupper(substr($username, 0, 1)); ?>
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
  <h2 class="main-title">สถิติและคะแนนผลงาน</h2>
  <div class="container-grid">
    <div class="card">
        <div class="profile-row">
            <div class="profile-pic" style="<?php echo $bg_style_stats_header; ?>">
                <?php echo $user_avatar ? "<img src='$avatar_display_src'>" : strtoupper(substr($username, 0, 1)); ?>
            </div>
            <div class="profile-info">
                <h3><?php echo $username; ?></h3>
                <p>ยินดีต้อนรับสู่หน้าสรุปผลงานของคุณ</p>
            </div>
        </div>
        
        <h3 class="card-title" style="margin-bottom:15px; font-size:1.1rem;">ภาพรวมทั้งหมด</h3>
        <div class="stats-grid-6">
            <div class="stat-box">
                <div class="stat-icon"><svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg></div>
                <span class="stat-val"><?php echo $total_goals_count; ?></span>
                <span class="stat-label">เป้าหมายทั้งหมด</span>
            </div>
            <div class="stat-box">
                <div class="stat-icon"><svg viewBox="0 0 24 24"><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"></path><path d="M18 9h1.5a2.5 2.5 0 0 1 0 5H18"></path><path d="M4 22h16"></path><path d="M10 14.66V17"></path><path d="M14 14.66V17"></path><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"></path></svg></div>
                <span class="stat-val"><?php echo $count_confirmed_success; ?></span>
                <span class="stat-label">เป้าหมายที่สำเร็จ</span>
            </div>
            <div class="stat-box">
                <div class="stat-icon"><svg viewBox="0 0 24 24"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path><line x1="3" y1="6" x2="21" y2="6"></line><path d="M16 10a4 4 0 0 1-8 0"></path></svg></div>
                <span class="stat-val"><?php echo number_format($current_balance); ?></span>
                <span class="stat-label">เงินในกระปุก</span>
            </div>
            <div class="stat-box">
                <div class="stat-icon"><svg viewBox="0 0 24 24"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"></path><line x1="4" y1="22" x2="4" y2="15"></line></svg></div>
                <span class="stat-val"><?php echo $average_success_rate; ?>%</span>
                <span class="stat-label">% ความสำเร็จ</span>
            </div>
            <div class="stat-box">
                <div class="stat-icon"><svg viewBox="0 0 24 24"><path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"></path></svg></div>
                <span class="stat-val"><?php echo $total_tx; ?></span>
                <span class="stat-label">รายการบันทึก</span>
            </div>
            <div class="stat-box" style="border-color: #ffd700; background: #fffdf0;">
                <div class="stat-icon" style="background:#fff7cc; color:#eeb211;">
                     <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"></path><line x1="12" y1="18" x2="12" y2="22"></line><line x1="12" y1="2" x2="12" y2="6"></line></svg>
                </div>
                <span class="stat-val" id="totalScoreDisplay" style="color: #d4af37;"><?php echo number_format($total_score_all); ?></span>
                <span class="stat-label">คะแนนรวม</span>
            </div>
        </div>
    </div>

    <div class="card" id="chartsArea">
        <h3 class="card-title">กราฟแสดงผลงาน</h3>
        <div class="charts-wrapper">
            <div class="chart-container" style="flex:2;">
                <h4>ความคืบหน้า (ราคาเป้าหมาย)</h4>
                <div class="canvas-holder-bar">
                    <canvas id="chartSaving"></canvas>
                </div>
            </div>
            <div class="chart-container" style="flex:1;">
                <h4>สถานะเป้าหมาย</h4>
                <div class="canvas-holder-pie">
                    <canvas id="chartStatus"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="card card-table-layout">
      <div class="filter-bar">
        <h3 class="card-title" style="margin-bottom:0;">รายละเอียดเป้าหมาย</h3>
        <div style="position:relative;">
          <div id="filterToggle" class="filter-toggle">
            <svg xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 24 24" width="20" height="20"><path d="M10 18h4v-2h-4v2zm-7-8v2h18v-2H3zm3-6v2h12V4H6z"/></svg><span>กรองข้อมูล</span>
          </div>
          <div id="filterDropdown" style="display:none; position:absolute;">
            <div style="margin-bottom:12px;">
              <label style="font-size:0.9rem; font-weight:600; color:#ff3366;">ชื่อเป้าหมาย</label>
              <input type="text" id="filterName" placeholder="ค้นหาชื่อเป้าหมาย">
            </div>
            <div style="margin-bottom:12px;">
              <label style="font-size:0.9rem; font-weight:600; color:#ff3366;">สถานะ</label>
              <select id="filterStatus">
                <option value="all">ทั้งหมด</option>
                <option value="confirmed">ยืนยันสำเร็จ</option>
                <option value="waiting">รอการยืนยัน</option>
                <option value="process">กำลังออม</option>
              </select>
            </div>
            <div style="display:flex; justify-content:flex-end;">
              <button id="resetFilterBtn" style="background:#ff6699;color:#fff;border:none;padding:5px 15px;border-radius:20px; cursor:pointer; font-size:0.85rem;">Reset</button>
            </div>
          </div>
        </div>
      </div>

      <div class="content-wrapper">
        <div class="table-responsive">
          <table id="statsTable">
            <thead>
              <tr>
                <th width="30%">ชื่อเป้าหมาย</th>
                <th width="25%">ราคาเป้าหมาย</th>
                <th width="30%">ความพร้อม (จากเงินกองกลาง)</th>
                <th width="15%">สถานะ</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
        <div id="noDataMessage" class="empty-state" style="display:none;"><svg viewBox="0 0 24 24"><path d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-7 14h-2v-4h2v4zm0-6h-2V7h2v4z"/></svg><p>ไม่พบข้อมูลรายละเอียดผลงาน</p></div>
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

<script src="timer.js"></script>

<script>
// --- รับข้อมูล JSON จาก PHP ---
let allGoalsData = <?php echo ($json_all_data && $json_all_data !== 'null') ? $json_all_data : '[]'; ?>;
let totalScoreFromServer = <?php echo $total_score_all; ?>;

document.addEventListener("DOMContentLoaded", () => {
    const scoreDisplay = document.getElementById("totalScoreDisplay");
    if(scoreDisplay) scoreDisplay.textContent = totalScoreFromServer.toLocaleString();
    initDashboard();
});

// --- Navbar Logic ---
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

// --- Table & Filter Logic ---
let currentPage = 1;
const rowsPerPage = 10;
let currentTableData = []; 

if (Array.isArray(allGoalsData)) {
    currentTableData = [...allGoalsData];
}

const filterToggle = document.getElementById('filterToggle');
const filterDropdown = document.getElementById('filterDropdown');
const filterName = document.getElementById('filterName');
const filterStatus = document.getElementById('filterStatus');
const resetFilterBtn = document.getElementById('resetFilterBtn');

filterToggle.addEventListener('click', (e)=>{ e.stopPropagation(); filterDropdown.style.display = filterDropdown.style.display === 'none' ? 'block' : 'none'; });
document.addEventListener('click', (e)=>{ if(!filterDropdown.contains(e.target) && !filterToggle.contains(e.target)) filterDropdown.style.display = 'none'; });

function applyFilter() {
    const nameText = filterName.value.toLowerCase();
    const statusVal = filterStatus.value; 

    if (!Array.isArray(allGoalsData)) return;

    currentTableData = allGoalsData.filter(g => {
        const matchName = g.name.toLowerCase().includes(nameText);
        let matchStatus = true;
        
        // Strict DB Status Check
        if (statusVal === 'confirmed') {
            matchStatus = (g.raw_status === 'ยืนยันแล้ว');
        } else if (statusVal === 'waiting') {
            matchStatus = (g.raw_status === 'รอยืนยัน');
        } else if (statusVal === 'process') {
            matchStatus = (g.raw_status === 'กำลังออม');
        }
        
        return matchName && matchStatus;
    });

    currentPage = 1; 
    renderTable(); 
}

filterName.addEventListener('input', applyFilter);
filterStatus.addEventListener('change', applyFilter);
resetFilterBtn.addEventListener('click', ()=>{
    filterName.value = '';
    filterStatus.value = 'all';
    applyFilter();
});

function initDashboard(){
  if (!allGoalsData || allGoalsData.length === 0) {
      document.getElementById("chartsArea").style.display = "none";
  } else {
      document.getElementById("chartsArea").style.display = "block"; 
      
      const countConfirmed = allGoalsData.filter(g => g.raw_status === 'ยืนยันแล้ว').length;
      const countWaiting = allGoalsData.filter(g => g.raw_status === 'รอยืนยัน').length;
      const countProcess = allGoalsData.filter(g => g.raw_status === 'กำลังออม').length;
      
      renderCharts(allGoalsData, countConfirmed, countWaiting, countProcess);
  }
  
  applyFilter(); 
}

function renderTable(){
  const tbody = document.querySelector("#statsTable tbody");
  const noData = document.getElementById("noDataMessage");
  
  if(!currentTableData || currentTableData.length === 0) {
      tbody.innerHTML = "";
      noData.style.display = "block";
      renderPagination(0);
      return;
  } else {
      noData.style.display = "none";
  }

  const totalPages = Math.ceil(currentTableData.length / rowsPerPage);
  if(currentPage > totalPages) currentPage = totalPages || 1;

  const start = (currentPage - 1) * rowsPerPage;
  const end = start + rowsPerPage;
  const pageGoals = currentTableData.slice(start, end);
  
  let html = "";
  pageGoals.forEach(g => {
    let statusLabel = "";
    let badgeClass = "";
    let barColor = "";

    // STRICT DB STATUS CHECK
    if (g.raw_status === 'ยืนยันแล้ว') {
        statusLabel = "ยืนยันสำเร็จ";
        badgeClass = "status-done"; 
        barColor = "#4caf50"; 
    } else if (g.raw_status === 'รอยืนยัน') {
        statusLabel = "รอการยืนยัน";
        badgeClass = "status-waiting"; 
        barColor = "#ff7f07"; 
    } else {
        // Default Case: กำลังออม (Even if percent > 100)
        statusLabel = "กำลังออม";
        badgeClass = "status-process"; 
        barColor = "#ffb347"; 
    }

    let percentText = g.percent + "%";
    
    html += `<tr>
      <td style="text-align:left; padding-left:20px;"><strong>${g.name || 'ไม่มีชื่อ'}</strong></td>
      <td>${Number(g.amount).toLocaleString()} บาท</td>
      <td style="min-width:120px;">
        <div class="progress">
            <div class="progress-bar" style="width:${Math.min(100, g.percent)}%; background-color:${barColor}"></div>
        </div>
        <div class="progress-text" style="color:${barColor}">${percentText}</div>
      </td>
      <td>
        <span class="status-badge ${badgeClass}">
          ${statusLabel}
        </span>
      </td>
    </tr>`;
  });
  
  tbody.innerHTML = html;
  renderPagination(totalPages);
}

function renderPagination(totalPages){
  const paginationDiv = document.getElementById("pagination");
  const pageInfoEl = document.getElementById("pageInfo");

  if(totalPages <= 1){
    if(paginationDiv) paginationDiv.innerHTML = "";
    if(pageInfoEl) pageInfoEl.innerText = "";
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
  
  if(paginationDiv) paginationDiv.innerHTML = html;
  
  if(pageInfoEl) pageInfoEl.innerText = `หน้า ${currentPage} จาก ${totalPages} หน้า`;
}

function changePage(page){
  currentPage = page;
  renderTable(); 
}

// --- Chart Logic ---
let barChartInstance = null;
let pieChartInstance = null;

function renderCharts(allData, countConfirmed, countWaiting, countProcess){
  const ctxBar = document.getElementById("chartSaving");
  if(ctxBar) {
      if (barChartInstance) barChartInstance.destroy();

      const labels = allData.map(g => g.name);
      
      const dataConfirmed = allData.map(g => g.raw_status === 'ยืนยันแล้ว' ? g.amount : 0);
      const dataWaiting = allData.map(g => g.raw_status === 'รอยืนยัน' ? g.amount : 0);
      const dataProcess = allData.map(g => g.raw_status === 'กำลังออม' ? g.amount : 0);

      barChartInstance = new Chart(ctxBar.getContext("2d"), {
        type: "bar",
        data: {
          labels: labels,
          datasets: [
            { label: "ยืนยันสำเร็จ", data: dataConfirmed, backgroundColor: '#4caf50', borderRadius: 5, barPercentage: 0.6, stack: 'Stack 0' },
            { label: "รอการยืนยัน", data: dataWaiting, backgroundColor: '#ff7f07', borderRadius: 5, barPercentage: 0.6, stack: 'Stack 0' },
            { label: "กำลังออม", data: dataProcess, backgroundColor: '#ffb347', borderRadius: 5, barPercentage: 0.6, stack: 'Stack 0' }
          ]
        },
        options: {
          indexAxis: 'y', 
          responsive: true,
          maintainAspectRatio: false,
          plugins: { 
              legend: { display: true, position: 'top', labels: { font: { family:'Kanit', size: 14 } } },
              tooltip: {
                  callbacks: {
                      label: function(context) {
                          if(context.raw === 0) return null;
                          return context.dataset.label + ': ' + context.parsed.x.toLocaleString() + ' บาท';
                      }
                  },
                  filter: function(tooltipItem) { return tooltipItem.raw > 0; }
              }
          },
          scales: { 
              x: { beginAtZero: true, stacked: true, grid: { color: '#f3f3f3' }, ticks: { font: { family:'Kanit' } } }, 
              y: { stacked: true, grid: { display: false }, ticks: { font: { family:'Kanit', size: 14, weight: '500' } } } 
          }
        }
      });
  }

  const ctxPie = document.getElementById("chartStatus");
  if(ctxPie) {
      if (pieChartInstance) pieChartInstance.destroy();
      pieChartInstance = new Chart(ctxPie.getContext("2d"), {
        type: 'doughnut',
        data: {
          labels: ['ยืนยันสำเร็จ', 'รอการยืนยัน', 'กำลังออม'],
          datasets: [{
            data: [countConfirmed, countWaiting, countProcess],
            backgroundColor: ['#4caf50', '#ff7f07', '#ffb347'],
            borderWidth: 0,
            hoverOffset: 4
          }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom', labels: { font: { family:'Kanit', size: 14 } } } },
            cutout: '65%'
        }
      });
  }
}
</script>
</body>
</html>