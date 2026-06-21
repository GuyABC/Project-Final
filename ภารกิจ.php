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

// --- [API PART] รับรางวัลภารกิจ (ระบบ 3NF) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'claim') {
    header('Content-Type: application/json');
    
    $mission_key_input = mysqli_real_escape_string($conn, $_POST['mission_id']); 
    $category = $_POST['category']; 
    
    $sql_master = "SELECT id, points, mission_name FROM missions WHERE mission_key = '$mission_key_input'";
    $res_master = mysqli_query($conn, $sql_master);
    
    if (mysqli_num_rows($res_master) == 0) {
        echo json_encode(['status' => 'error', 'msg' => 'ไม่พบข้อมูลภารกิจ']);
        exit();
    }
    
    $mission_data = mysqli_fetch_assoc($res_master);
    $master_id = $mission_data['id']; 
    $points = $mission_data['points'];

    // สร้าง Log Key
    $log_key = "";
    if ($category === 'daily' || $category === 'checkin') {
        $log_key = $mission_key_input . '_' . date('Y-m-d'); 
    } else if ($category === 'weekly') {
        $log_key = $mission_key_input . '_' . date('oW'); 
    } else {
        $log_key = $mission_key_input; 
    }

    $check_sql = "SELECT id FROM missions_log WHERE user_id = '$user_id' AND log_key = '$log_key'";
    $check_result = mysqli_query($conn, $check_sql);
    
    if (mysqli_num_rows($check_result) == 0) {
        $insert_sql = "INSERT INTO missions_log (user_id, mission_id, log_key) 
                       VALUES ('$user_id', '$master_id', '$log_key')";
        
        if (mysqli_query($conn, $insert_sql)) {
            echo json_encode(['status' => 'success', 'msg' => "ยินดีด้วย! คุณได้รับ $points คะแนน"]);
        } else {
            echo json_encode(['status' => 'error', 'msg' => 'Database error']);
        }
    } else {
        echo json_encode(['status' => 'error', 'msg' => 'คุณได้รับรางวัลนี้ไปแล้ว']);
    }
    exit();
}

// --- [FETCH DATA DYNAMICALLY] ดึงข้อมูลภารกิจจากฐานข้อมูล ---
$missionsData = [
    'daily' => [],
    'weekly' => [],
    'checkin' => []
];

// ดึงข้อมูลภารกิจทั้งหมดมาจัดกลุ่มเข้า JSON
$sql_all_missions = "SELECT * FROM missions ORDER BY points ASC";
$res_all = mysqli_query($conn, $sql_all_missions);
while($row = mysqli_fetch_assoc($res_all)) {
    if ($row['category'] == 'checkin') {
        $missionsData['checkin'][] = (int)$row['points'];
    } else {
        $missionsData[$row['category']][] = [
            'id' => $row['mission_key'],
            'name' => $row['mission_name'],
            'points' => (int)$row['points'],
            'type' => $row['mission_type'],
            'req' => (int)$row['requirement']
        ];
    }
}

// 1. ข้อมูลผู้ใช้
$sql_user = "SELECT avatar FROM users WHERE user_id = '$user_id'";
$result_user = mysqli_query($conn, $sql_user);
$user_data = mysqli_fetch_assoc($result_user);
$user_avatar = !empty($user_data['avatar']) ? $user_data['avatar'] : '';
$avatar_display_src = $user_avatar ? $user_avatar . "?v=" . time() : "";
$bg_style_navbar = $user_avatar ? 'background: transparent;' : 'background: #fff; color: var(--primary-color);';

// 2. คะแนนรวม
$sql_score = "SELECT SUM(m.points) as total FROM missions_log l JOIN missions m ON l.mission_id = m.id WHERE l.user_id = '$user_id'";
$res_score = mysqli_query($conn, $sql_score);
$mission_points_total = mysqli_fetch_assoc($res_score)['total'] ?? 0;

// 3. ประวัติการทำ (Keys)
$claimed_keys = [];
$sql_logs = "SELECT log_key FROM missions_log WHERE user_id = '$user_id'";
$res_logs = mysqli_query($conn, $sql_logs);
while ($row = mysqli_fetch_assoc($res_logs)) { $claimed_keys[] = $row['log_key']; }

// 4. ข้อมูล Progress
$sql_bal = "SELECT SUM(amount) as total FROM savings WHERE user_id = '$user_id'";
$current_balance = mysqli_fetch_assoc(mysqli_query($conn, $sql_bal))['total'] ?? 0;

$sql_rec = "SELECT COUNT(*) as count FROM savings WHERE user_id = '$user_id' AND YEARWEEK(transaction_date, 1) = YEARWEEK(CURDATE(), 1)";
$weekly_records = mysqli_fetch_assoc(mysqli_query($conn, $sql_rec))['count'];

$sql_goals = "SELECT COUNT(*) as count FROM goals WHERE user_id = '$user_id' AND status = 'ยืนยันแล้ว' AND YEARWEEK(completed_date, 1) = YEARWEEK(CURDATE(), 1)";
$weekly_goals_done = mysqli_fetch_assoc(mysqli_query($conn, $sql_goals))['count'];

$sql_ag = "SELECT COUNT(*) as count FROM goals WHERE user_id = '$user_id' AND status = 'กำลังออม'";
$active_goals = mysqli_fetch_assoc(mysqli_query($conn, $sql_ag))['count'];

// 5. Daily Usage Time
$today_str = date('Y-m-d');
$sql_time = "SELECT seconds FROM daily_usage WHERE user_id = '$user_id' AND usage_date = '$today_str'";
$res_time = mysqli_query($conn, $sql_time);
$usage_sec = ($res_time && mysqli_num_rows($res_time) > 0) ? mysqli_fetch_assoc($res_time)['seconds'] : 0;
$time_min = floor($usage_sec / 60);

// ==========================================
// 6. Checkin Logic แบบ "รีเซ็ตทุกวันจันทร์" (Weekly Reset)
// ==========================================
$checkin_day = 1; 
$checked_today = false;

// ดึงประวัติการทำภารกิจหมวด checkin ของ "สัปดาห์นี้" เท่านั้น (YEARWEEK แบบโหมด 1 เริ่มวันจันทร์)
$sql_checkin_week = "SELECT l.created_at 
                     FROM missions_log l 
                     JOIN missions m ON l.mission_id = m.id 
                     WHERE l.user_id = '$user_id' 
                     AND m.category = 'checkin' 
                     AND YEARWEEK(l.created_at, 1) = YEARWEEK(CURDATE(), 1)
                     ORDER BY l.created_at DESC";
$res_checkin_week = mysqli_query($conn, $sql_checkin_week);
$checkins_count = mysqli_num_rows($res_checkin_week); // จำนวนครั้งที่เช็คอินไปแล้วในสัปดาห์นี้

if ($checkins_count > 0) {
    $last_log = mysqli_fetch_assoc($res_checkin_week);
    $last_date = date('Y-m-d', strtotime($last_log['created_at']));
    
    if ($last_date === $today_str) {
        // วันนี้กดเช็คอินไปแล้ว
        $checked_today = true;
        $checkin_day = $checkins_count; 
    } else {
        // ยังไม่ได้กดเช็คอินวันนี้ ให้รอรับระดับถัดไป
        $checkin_day = $checkins_count + 1; 
    }
} else {
    // สัปดาห์นี้ยังไม่ได้เช็คอินเลย (เริ่มใหม่)
    $checkin_day = 1;
    $checked_today = false;
}

$serverData = [
    'claimed_keys' => $claimed_keys,
    'balance' => (float)$current_balance,
    'weekly_records' => (int)$weekly_records,
    'weekly_goals_done' => (int)$weekly_goals_done,
    'has_goals' => ($active_goals + $weekly_goals_done),
    'time_spent' => (int)$time_min,
    'checkin' => [ 'day' => $checkin_day, 'checked_today' => $checked_today, 'today' => $today_str, 'year_week' => date('oW') ]
];
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ภารกิจ - MooJomKep</title>
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="Moo.png">
<style>
/* CSS Styles */
:root { --primary-color: #ff3399; --primary-hover: #e60080; --secondary-bg: #ffe6f2; --border-color: #ffcce6; --text-dark: #444; --text-light: #888; --shadow-card: 0 4px 20px rgba(255, 51, 153, 0.15); --radius-lg: 20px; --radius-md: 12px; --success-color: #33cc33; }
html, body { margin:0; padding:0; font-family:'Kanit',sans-serif; background-color: #fff8fb; background-image: radial-gradient(var(--secondary-bg) 1px, transparent 1px); background-size: 20px 20px; color: var(--text-dark); display:flex; flex-direction:column; min-height:100vh; }
.navbar { background: var(--primary-color); display:flex; justify-content:space-between; align-items:center; padding: 10px 20px; position:sticky; top:0; z-index:1000; box-shadow: 0 4px 10px rgba(0,0,0,0.1); }
.navbar .logo { font-size:1.8rem; font-weight:600; color:#fff; text-decoration:none; text-shadow: 1px 1px 2px rgba(0,0,0,0.1); }
.navbar ul { list-style:none; margin:0; padding:0; display:flex; align-items:center; gap:10px; }
.navbar ul li { position: relative; }
.navbar ul li a { color:#fff; text-decoration:none; padding:8px 15px; display:block; font-weight:500; border-radius: 20px; transition: all 0.2s; }
.navbar ul li a:hover { background: rgba(255,255,255,0.2); }
.navbar ul > li > a.active { background: rgba(255,255,255,0.3); font-weight: 600; box-shadow: 0 2px 5px rgba(0,0,0,0.05); }
.navbar ul li .btn-special { background:#fff; color:var(--primary-color); box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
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
.user-avatar { width:40px; height:40px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-weight:600; cursor:pointer; border: none; box-shadow: 0 2px 5px rgba(0,0,0,0.1); overflow:hidden; }
.user-avatar img { width:100%; height:100%; object-fit:cover; }
.navbar-toggle { display:none; flex-direction:column; cursor:pointer; }
.navbar-toggle span { height:3px; width:25px; background:#fff; margin:3px 0; border-radius:2px; transition:all 0.3s; }
.navbar-toggle.active span:nth-child(1) { transform:rotate(45deg) translate(5px,5px); }
.navbar-toggle.active span:nth-child(2) { opacity:0; }
.navbar-toggle.active span:nth-child(3) { transform:rotate(-45deg) translate(7px,-7px); }

main { flex:1; padding: 30px 20px; display: flex; flex-direction: column; align-items: center; }
h2.main-title { text-align:center; color: var(--primary-color); margin-top: 0; font-size: 2rem; margin-bottom: 25px; font-weight: 600; text-shadow: 1px 1px 0px #fff; }
.container-grid { display: grid; grid-template-columns: 1fr; gap: 20px; width: 100%; max-width: 95%; }
.card { background: #fff; border-radius: var(--radius-lg); box-shadow: var(--shadow-card); padding: 25px; position: relative; overflow: hidden; display: flex; flex-direction: column; }
h3.card-title { font-size: 1.3rem; color: var(--text-dark); margin: 0 0 20px 0; border-left: 5px solid var(--primary-color); padding-left: 10px; display: flex; align-items: center; }

.score-banner-container { background: linear-gradient(135deg, #fff0f6 0%, #ffe6f2 100%); border-radius: var(--radius-md); padding: 20px; text-align: center; border: 1px solid var(--border-color); box-shadow: inset 0 2px 5px rgba(0,0,0,0.02); }
.score-banner-title { color: var(--text-dark); font-size: 1.1rem; font-weight: 500; margin-bottom: 5px; }
.score-banner-val { font-size: 2.2rem; font-weight: 600; color: var(--primary-color); text-shadow: 1px 1px 2px rgba(0,0,0,0.05); }

.mission-cat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 15px; }
.mission-cat-box { background: #fff; border: 2px solid var(--secondary-bg); border-radius: var(--radius-md); padding: 20px; text-align: center; cursor: pointer; transition: all 0.3s; position: relative; }
.mission-cat-box:hover, .mission-cat-box.active { background: #fff0f6; border-color: var(--primary-color); transform: translateY(-3px); box-shadow: 0 4px 12px rgba(255, 51, 153, 0.25); }
.mission-cat-box h3 { margin: 0 0 8px 0; color: var(--primary-color); font-size: 1.2rem; display: flex; align-items: center; justify-content: center; gap: 8px; }
.pink-cat-icon { width: 28px; height: 28px; stroke: var(--primary-color); fill: none; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
.mission-cat-box p { color: #777; font-size: 0.9rem; margin: 0; }
.reset-info { font-size: 0.75rem; color: #ff3366; margin-top: 8px; display: block; font-weight: 600; opacity: 0.8; }

.mission-item-card { display: flex; align-items: center; justify-content: space-between; background: #fff; border: 1px solid #eee; border-radius: var(--radius-md); padding: 15px 20px; margin-bottom: 12px; transition: all 0.2s; }
.mission-item-card:hover { border-color: var(--border-color); background: #fffbfd; box-shadow: 0 2px 8px rgba(0,0,0,0.03); }
.mission-details { flex: 1; }
.mission-name { font-size: 1rem; font-weight: 600; color: var(--text-dark); margin-bottom: 4px; }
.mission-desc { font-size: 0.85rem; color: #888; }
.mission-action-group { display: flex; align-items: center; gap: 15px; }
.points-tag { background: #fff9c4; color: #f57f17; padding: 4px 12px; border-radius: 20px; font-weight: 600; font-size: 0.85rem; box-shadow: 0 1px 3px rgba(0,0,0,0.1); white-space: nowrap; }
.btn-receive { padding: 8px 20px; border: none; border-radius: 30px; font-size: 0.9rem; font-weight: 600; cursor: pointer; transition: all 0.3s; white-space: nowrap; }
.btn-receive.disabled { background: #eee; color: #aaa; cursor: not-allowed; }
.btn-receive.ready { background: linear-gradient(90deg, #ff6699, #ff3366); color: #fff; box-shadow: 0 3px 8px rgba(255, 51, 102, 0.3); }
.btn-receive.ready:hover { transform: translateY(-2px); box-shadow: 0 5px 12px rgba(255, 51, 102, 0.4); }
.btn-receive.claimed { background: var(--success-color); color: #fff; cursor: default; }

.checkin-grid { display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; margin-top: 10px; }
.day-box { width: 60px; height: 80px; background: #f5f5f5; border-radius: 12px; display: flex; flex-direction: column; align-items: center; justify-content: center; color: #aaa; position: relative; border: 2px solid transparent; transition: all 0.3s; }
.day-box.active { background: #fff; border-color: var(--primary-color); color: var(--primary-color); box-shadow: 0 3px 10px rgba(255, 51, 153, 0.15); }
.day-box.checked { background: var(--success-color); color: white; border-color: transparent; }
.day-box span { font-size: 0.8rem; margin-bottom: 4px; }
.day-box .points { font-weight: 700; font-size: 1rem; }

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
  .mission-cat-grid { grid-template-columns: 1fr; }
  .mission-item-card { flex-direction: column; align-items: flex-start; gap: 12px; }
  .mission-action-group { width: 100%; justify-content: space-between; }
  .btn-receive { width: 100%; padding: 10px; text-align: center; }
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
      <a href="#" class="has-arrow"> ภาพรวม 
          <svg class="nav-arrow" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"></polyline></svg>
      </a>
      <div class="dropdown-content">
        <a href="สถิติ.php">สถิติ</a>
        <a href="เลเวล.php">เลเวล</a>
        <a href="เหรียญตรา.php">เหรียญตรา</a>
      </div>
    </li>
    <li><a href="ภารกิจ.php" class="active">ภารกิจ</a></li>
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
  
  <h2 class="main-title">ภารกิจผู้เล่น</h2>

  <div class="container-grid">
    
    <div class="card">
        <div class="score-banner-container">
            <div class="score-banner-title">คะแนนสะสมจากภารกิจ</div>
            <div class="score-banner-val"><span id="missionScoreDisplay"><?php echo number_format($mission_points_total); ?></span> คะแนน</div>
        </div>
    </div>

    <div class="card">
        <h3 class="card-title" style="margin-bottom:15px;">เลือกหมวดหมู่ภารกิจ</h3>
        <div class="mission-cat-grid">
            <div class="mission-cat-box" id="cat-daily" onclick="showCategory('daily')">
                <h3>
                    <svg class="pink-cat-icon" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                    ภารกิจรายวัน
                </h3>
                <p>ใช้งานเว็บไซต์สะสมเวลา</p>
                <span class="reset-info">*รีเซ็ตทุกเที่ยงคืน*</span>
            </div>
            <div class="mission-cat-box" id="cat-weekly" onclick="showCategory('weekly')">
                <h3>
                    <svg class="pink-cat-icon" viewBox="0 0 24 24"><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"></path><path d="M18 9h1.5a2.5 2.5 0 0 1 0 5H18"></path><path d="M4 22h16"></path><path d="M10 14.66V17"></path><path d="M14 14.66V17"></path><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"></path></svg>
                    ภารกิจรายสัปดาห์
                </h3>
                <p>สะสมความสำเร็จและยอดออม</p>
                <span class="reset-info">*รีเซ็ตทุกวันจันทร์*</span>
            </div>
            <div class="mission-cat-box" id="cat-checkin" onclick="showCategory('checkin')">
                <h3>
                    <svg class="pink-cat-icon" viewBox="0 0 24 24"><polyline points="20 12 20 22 4 22 4 12"></polyline><rect x="2" y="7" width="20" height="5"></rect><line x1="12" y1="22" x2="12" y2="7"></line><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"></path><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"></path></svg>
                    เช็คอิน 7 วัน
                </h3>
                <p>เข้าใช้งานต่อเนื่อง</p>
                <span class="reset-info">*รีเซ็ตทุกวันจันทร์*</span>
            </div>
        </div>
    </div>

    <div class="card" style="min-height: 400px;">
        <h3 class="card-title" id="categoryTitle">รายการภารกิจ</h3>
        <div id="missionList"></div>
    </div>

  </div>
</main>

<footer>
  <p>© 2025 MooJomKep — เว็บไซต์ออมเงินสำหรับนักศึกษา</p>
  <p style="font-size: 0.8rem; margin-top: 5px;">Contact : Facebook: MooJomKep | Moojomkep@gmail.com | Bangkok, Thailand</p>
</footer>

<script src="timer.js"></script>

<script>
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

// --- Server Data from PHP ---
const serverData = <?php echo json_encode($serverData); ?>;
const claimedKeys = serverData.claimed_keys; 

// [DYNAMIC] --- Missions Data จาก Database ---
const missionsData = <?php echo json_encode($missionsData); ?>;

// --- Time Logic from timer.js (Server Sync) ---
let timeSpent = serverData.time_spent || 0; 

setInterval(() => {
    let rawSeconds = parseInt(localStorage.getItem('dailySeconds')) || 0;
    let localTimeSpent = Math.floor(rawSeconds / 60);
    
    if (localTimeSpent > timeSpent) {
        timeSpent = localTimeSpent;
    }

    if(currentCategory === 'daily') {
        renderMissionList('daily');
    }
}, 1000);

// --- Mission Logic ---
let currentCategory = 'daily';

function showCategory(cat) {
    currentCategory = cat;
    
    const newUrl = new URL(window.location);
    newUrl.searchParams.set('tab', cat);
    window.history.pushState({}, '', newUrl);

    document.querySelectorAll('.mission-cat-box').forEach(b => b.classList.remove('active'));
    const activeBox = document.getElementById('cat-' + cat);
    if(activeBox) activeBox.classList.add('active');
    renderMissionList(cat);
}

// Check Mission Status
function checkMissionStatus(m, cat) {
    let checkKey = m.id;
    if (cat === 'daily') {
        checkKey = m.id + '_' + serverData.checkin.today; 
    } else if (cat === 'weekly') {
        checkKey = m.id + '_' + serverData.checkin.year_week; 
    }
    
    if (claimedKeys.includes(checkKey)) return 'claimed';

    let ready = false;
    if (m.type === 'time') ready = timeSpent >= m.req;
    if (m.type === 'record_count') ready = serverData.weekly_records >= m.req;
    if (m.type === 'total_savings') ready = serverData.balance >= m.req;
    if (m.type === 'goal_exists') ready = serverData.has_goals >= m.req;
    if (m.type === 'goal_completed') ready = serverData.weekly_goals_done >= m.req;

    return ready ? 'ready' : 'locked';
}

function renderMissionList(cat) {
    const container = document.getElementById('missionList');
    const categoryTitle = document.getElementById('categoryTitle');
    container.innerHTML = ''; 

    // Header Icons & Title
    let iconHTML = '';
    let titleText = '';
    if (cat === 'daily') {
        iconHTML = `<svg class="pink-cat-icon" style="width:24px; height:24px; vertical-align:middle; margin-right:8px;" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>`;
        titleText = 'ภารกิจรายวัน <span style="font-size:0.85rem; color:#888;">(รีเซ็ตเที่ยงคืน)</span>';
    } else if (cat === 'weekly') {
        iconHTML = `<svg class="pink-cat-icon" style="width:24px; height:24px; vertical-align:middle; margin-right:8px;" viewBox="0 0 24 24"><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"></path><path d="M18 9h1.5a2.5 2.5 0 0 1 0 5H18"></path><path d="M4 22h16"></path><path d="M10 14.66V17"></path><path d="M14 14.66V17"></path><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"></path></svg>`;
        titleText = 'ภารกิจรายสัปดาห์ <span style="font-size:0.85rem; color:#888;">(รีเซ็ตจันทร์)</span>';
    } else {
        iconHTML = `<svg class="pink-cat-icon" style="width:24px; height:24px; vertical-align:middle; margin-right:8px;" viewBox="0 0 24 24"><polyline points="20 12 20 22 4 22 4 12"></polyline><rect x="2" y="7" width="20" height="5"></rect><line x1="12" y1="22" x2="12" y2="7"></line><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"></path><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"></path></svg>`;
        titleText = 'เช็คอิน 7 วัน <span style="font-size:0.85rem; color:#888;">(รีเซ็ตทุกวันจันทร์)</span>';
        categoryTitle.innerHTML = iconHTML + titleText;
        renderCheckinUI();
        return;
    }
    categoryTitle.innerHTML = iconHTML + titleText;

    // Render Items
    const list = missionsData[cat] || [];
    if(list.length === 0) {
        container.innerHTML = '<p style="text-align:center; color:#999; margin-top:20px;">ยังไม่มีภารกิจในหมวดหมู่นี้</p>';
        return;
    }

    list.forEach(m => {
        const status = checkMissionStatus(m, cat);
        let btnHTML = '';
        let progressText = '';

        if (status === 'claimed') {
            btnHTML = `<button class="btn-receive claimed">รับแล้ว ✓</button>`;
        } else if (status === 'ready') {
            btnHTML = `<button class="btn-receive ready" onclick="claimReward('${m.id}', '${cat}')">รับรางวัล</button>`;
        } else {
            if(m.type === 'time') progressText = `${timeSpent}/${m.req} นาที`;
            if(m.type === 'record_count') progressText = `${serverData.weekly_records}/${m.req} ครั้ง`;
            if(m.type === 'total_savings') progressText = `${serverData.balance}/${m.req}`;
            if(m.type === 'goal_exists') progressText = `${serverData.has_goals}/${m.req}`;
            if(m.type === 'goal_completed') progressText = `${serverData.weekly_goals_done}/${m.req}`;
            
            btnHTML = `<button class="btn-receive disabled">${progressText}</button>`;
        }

        const div = document.createElement('div');
        div.className = 'mission-item-card';
        div.innerHTML = `
            <div class="mission-details">
                <div class="mission-name">${m.name}</div>
                <div class="mission-desc">สะสมคะแนนเพื่อเลื่อนระดับ</div>
            </div>
            <div class="mission-action-group">
                <div class="points-tag">+${m.points}</div>
                ${btnHTML}
            </div>
        `;
        container.appendChild(div);
    });
}

function renderCheckinUI() {
    const container = document.getElementById('missionList');
    const checkinInfo = serverData.checkin;
    
    // --- เงื่อนไข: ถ้าแอดมินยังไม่เพิ่มข้อมูลเช็คอินลงฐานข้อมูล ให้แสดงข้อความว่าง ---
    if (!missionsData.checkin || missionsData.checkin.length === 0) {
        container.innerHTML = '<p style="text-align:center; color:#999; margin-top:20px;">ยังไม่มีภารกิจเช็คอินในระบบ รอแอดมินเพิ่มข้อมูลครับ</p>';
        return;
    }
    
    const grid = document.createElement('div');
    grid.className = 'checkin-grid';

    missionsData.checkin.forEach((points, index) => {
        const dayNum = index + 1;
        let boxClass = 'day-box';
        let statusText = `วันที่ ${dayNum}`;
        let styleAttr = '';

        if (dayNum < checkinInfo.day) {
            boxClass += ' checked';
            statusText = '✓';
        }
        else if (dayNum === checkinInfo.day) {
            if (checkinInfo.checked_today) {
                boxClass += ' checked';
                statusText = '✓';
            } else {
                boxClass += ' active';
            }
        }
        else {
            styleAttr = 'opacity:0.6;';
            statusText = 'รอ';
        }

        grid.innerHTML += `
            <div class="${boxClass}" style="${styleAttr}">
                <span>${statusText}</span>
                <span class="points">+${points}</span>
            </div>
        `;
    });
    container.appendChild(grid);

    const actionDiv = document.createElement('div');
    actionDiv.style.textAlign = 'center';
    actionDiv.style.marginTop = '20px';
    actionDiv.style.width = '100%';

    if (checkinInfo.checked_today) {
        if(checkinInfo.day >= missionsData.checkin.length) {
            actionDiv.innerHTML = `<p style="color:#ff3366; font-weight:600;">🎉 เช็คอินครบกำหนดสัปดาห์นี้แล้ว! (รอรอบใหม่วันจันทร์)</p>`;
        } else {
            actionDiv.innerHTML = `<p style="color:#33cc33; font-weight:600;">✅ วันนี้เช็คอินแล้ว พรุ่งนี้มาใหม่นะ</p>`;
        }
    } else {
        if (checkinInfo.day <= missionsData.checkin.length) {
            const points = missionsData.checkin[checkinInfo.day - 1];
            actionDiv.innerHTML = `<button class="btn-receive ready" style="width:100%; max-width:250px;" onclick="claimReward('checkin_day_${checkinInfo.day}', 'checkin')">กดเช็คอินรับ ${points} คะแนน</button>`;
        } else {
            actionDiv.innerHTML = `<p style="color:#ff3366; font-weight:600;">🎉 เช็คอินครบกำหนดสัปดาห์นี้แล้ว! (รอรอบใหม่วันจันทร์)</p>`;
        }
    }
    container.appendChild(actionDiv);
}

window.claimReward = function(id, cat) {
    const formData = new FormData();
    formData.append('action', 'claim');
    formData.append('mission_id', id);
    formData.append('category', cat);

    fetch('ภารกิจ.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if(data.status === 'success') {
            alert(data.msg);
            location.reload(); 
        } else {
            alert(data.msg);
        }
    })
    .catch(err => {
        console.error(err);
        alert('เกิดข้อผิดพลาดในการเชื่อมต่อ');
    });
}

// โหลดครั้งแรก
const urlParams = new URLSearchParams(window.location.search);
const tabFromUrl = urlParams.get('tab') || 'daily';
showCategory(tabFromUrl);

</script>
</body>
</html>