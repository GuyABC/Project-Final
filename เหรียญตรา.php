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

// =========================================================
// [เพิ่มใหม่] โลจิกสำหรับการกดรับเหรียญตรา
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['claim_badge_id'])) {
    $claim_badge_id = (int)$_POST['claim_badge_id'];
    
    // ตรวจสอบก่อนว่าเคยรับเหรียญนี้ไปหรือยัง (ป้องกันการกดรัวๆ หรือบั๊ก)
    $check_claim = mysqli_query($conn, "SELECT id FROM user_badges WHERE user_id = '$user_id' AND badge_id = '$claim_badge_id'");
    if(mysqli_num_rows($check_claim) == 0) {
        // บันทึกลงตาราง user_badges
        mysqli_query($conn, "INSERT INTO user_badges (user_id, badge_id) VALUES ('$user_id', '$claim_badge_id')");
    }
    
    // รีเฟรชหน้าเว็บ 1 รอบเพื่อล้างค่า POST
    header("Location: เหรียญตรา.php");
    exit();
}

// --- [FETCH DATA] ---

// 1. ข้อมูลผู้ใช้ & Avatar
$sql_user = "SELECT avatar FROM users WHERE user_id = '$user_id'";
$result_user = mysqli_query($conn, $sql_user);
$user_data = mysqli_fetch_assoc($result_user);
$user_avatar = !empty($user_data['avatar']) ? $user_data['avatar'] : '';
$avatar_display_src = $user_avatar ? $user_avatar . "?v=" . time() : "";
$bg_style_navbar = $user_avatar ? 'background: transparent;' : 'background: #fff; color: var(--primary-color);';

// 2. คำนวณคะแนนจากเงินออม (Money Score)
$sql_money_score = "SELECT SUM(goal_price) as total_amount 
                    FROM goals 
                    WHERE user_id = '$user_id' AND status = 'ยืนยันแล้ว'";
$result_money = mysqli_query($conn, $sql_money_score);
$row_money = mysqli_fetch_assoc($result_money);
$total_completed_amount = $row_money['total_amount'] ? (float)$row_money['total_amount'] : 0;
$money_score = floor($total_completed_amount / 10);

// 3. คำนวณคะแนนจากภารกิจ (Mission Score)
$sql_mission_score = "SELECT SUM(m.points) as total_points 
                      FROM missions_log l
                      JOIN missions m ON l.mission_id = m.id
                      WHERE l.user_id = '$user_id'";
$result_mission = mysqli_query($conn, $sql_mission_score);
$row_mission = mysqli_fetch_assoc($result_mission);
$mission_score = $row_mission['total_points'] ? (int)$row_mission['total_points'] : 0;

// 4. คะแนนรวมทั้งหมด
$current_total_score = $money_score + $mission_score;

// =========================================================
// [เพิ่มใหม่] ดึงข้อมูลเหรียญที่ผู้ใชคเคยกดรับไปแล้ว
// =========================================================
$claimed_badges = [];
$sql_claimed = "SELECT badge_id FROM user_badges WHERE user_id = '$user_id'";
$res_claimed = mysqli_query($conn, $sql_claimed);
if($res_claimed) {
    while($rc = mysqli_fetch_assoc($res_claimed)) {
        $claimed_badges[] = (int)$rc['badge_id'];
    }
}
$claimed_badges_json = json_encode($claimed_badges);

// =========================================================
// 5. [เชื่อม 2 ตาราง] ดึงข้อมูลเหรียญตราและคะแนนเป้าหมาย
// =========================================================
// เพิ่ม b.id เข้ามาใน Query เพื่อนำไปใช้อ้างอิงตอนกดรับเหรียญ
$sql_badges = "SELECT b.id as badge_id, b.badge_name, b.badge_image, l.level_number, l.score_required 
               FROM badges b
               LEFT JOIN levels l ON b.level_id = l.id
               ORDER BY l.score_required ASC, l.level_number ASC";

$badges_array = [];
$result_badges = mysqli_query($conn, $sql_badges);
if($result_badges){
    while($row = mysqli_fetch_assoc($result_badges)) {
        $badges_array[] = [
            'id' => (int)$row['badge_id'], // เก็บรหัสเหรียญ
            'level' => (int)$row['level_number'], 
            'name' => $row['badge_name'],
            'badge' => $row['badge_image'],
            'score' => $row['score_required'] !== null ? (int)$row['score_required'] : 9999999 
        ];
    }
}
$badges_json = json_encode($badges_array, JSON_UNESCAPED_UNICODE);
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>เหรียญตรา - MooJomKep</title>
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="Moo.png">
<style>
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
  background-color: #fff8fb; background-image: radial-gradient(var(--secondary-bg) 1px, transparent 1px);
  background-size: 20px 20px; color: var(--text-dark);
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

/* Main Layout */
main { flex:1; padding: 30px 20px; display: flex; flex-direction: column; align-items: center; }
h2.main-title { text-align:center; color: var(--primary-color); margin-top: 0; font-size: 2rem; margin-bottom: 25px; font-weight: 600; text-shadow: 1px 1px 0px #fff; }
.container-grid { display: grid; grid-template-columns: 1fr; gap: 20px; width: 100%; max-width: 95%; }
.card { background: #fff; border-radius: var(--radius-lg); box-shadow: var(--shadow-card); padding: 25px; position: relative; overflow: hidden; display: flex; flex-direction: column; }
h3.card-title { font-size: 1.3rem; color: var(--text-dark); margin: 0 0 20px 0; border-left: 5px solid var(--primary-color); padding-left: 10px; display: flex; align-items: center; justify-content: space-between; }

/* Level Grid & Cards */
.level-grid { display:grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 20px; padding: 10px 0; justify-content: start; }
.level-card {
  display: flex; flex-direction: column; align-items: center;
  background: linear-gradient(135deg, #fff0f6 0%, #fff 100%);
  padding: 20px; border-radius: var(--radius-md); text-align: center;
  box-shadow: 0 2px 8px rgba(0,0,0,0.05); border: 1px solid var(--border-color);
  transition: transform 0.3s, box-shadow 0.3s; position: relative; overflow: hidden; 
}
.level-card:hover { transform: translateY(-5px); box-shadow: 0 5px 15px rgba(255, 51, 153, 0.2); }
.level-card h4 { margin:0 0 10px 0; font-weight:600; color:var(--text-dark); font-size: 1.1rem; }
.level-card h3 { margin:10px 0; color:var(--primary-color); font-size: 1rem; font-weight: 500;}

/* Progress bar inside card */
.progress-container { background:#eee; border-radius:10px; overflow:hidden; height:12px; margin:10px 0; width:100%; box-shadow: inset 0 1px 2px rgba(0,0,0,0.1); }
.progress-bar { height:100%; background: var(--primary-color); width:0; border-radius:10px; transition: width 0.8s ease; }

/* Badge Image Style */
.badge-img { width: 80px; height: 80px; object-fit: contain; margin: 5px 0; transition: transform 0.3s; filter: drop-shadow(0 4px 6px rgba(0,0,0,0.1)); }
.level-card:hover .badge-img { transform: scale(1.1); }

/* ปุ่มกดรับเหรียญ */
.btn-claim { background: #28a745; color: #fff; border: none; padding: 8px 15px; border-radius: 8px; font-weight: 600; cursor: pointer; font-size: 0.9rem; transition: 0.3s; box-shadow: 0 4px 10px rgba(40, 167, 69, 0.3); margin-top: 5px; font-family: 'Kanit'; width: 100%;}
.btn-claim:hover { background: #218838; transform: translateY(-2px); }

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
  .level-grid { grid-template-columns: repeat(2, 1fr); gap: 10px; }
  .level-card { padding: 15px 10px; }
  .level-card h4 { font-size: 0.95rem; }
  .badge-img { width: 60px; height: 60px; }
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
      <a href="#" class="active has-arrow">ภาพรวม <svg class="nav-arrow" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"></polyline></svg></a>
      <div class="dropdown-content">
        <a href="สถิติ.php">สถิติ</a>
        <a href="เลเวล.php">เลเวล</a>
        <a href="เหรียญตรา.php" class="active">เหรียญตรา</a>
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
  
  <h2 class="main-title">เหรียญตราผู้เล่น</h2>

  <div class="container-grid">
    <div class="card">
        <h3 class="card-title">ทำเนียบเหรียญตรา</h3>
        <div class="level-grid" id="levelGrid"></div>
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

// ==========================================
// Score System (ดึงข้อมูลจาก Database)
// ==========================================
const currentScore = <?php echo $current_total_score; ?>;
const dbBadges = <?php echo $badges_json; ?>;
const claimedBadges = <?php echo $claimed_badges_json; ?>; // รายชื่อเหรียญที่เคยกดรับแล้ว

// --- ฟังก์ชันเก่า (Fallback กันเหนียวในกรณีที่แอดมินยังไม่เพิ่มเหรียญ) ---
function getNextLevelScore_Default(level) {
  if(level === 0) return 2000;
  if(level === 1) return 3500;
  if(level === 2) return 5000;
  if(level === 3) return 7000;
  if(level === 4) return 9500;
  return 9500 + (level-4)*3000;
}
function getTotalScoreToLevel_Default(lv){
  let total = 0;
  for(let i=0;i<lv;i++) total += getNextLevelScore_Default(i);
  return total;
}

// โหลดข้อมูลเหรียญ (ถ้ามีใน DB ใช้ DB, ถ้าไม่มีใช้ของเดิม)
let milestones = [];
if (dbBadges.length > 0) {
    milestones = dbBadges;
} else {
    milestones = [
      { id: -1, level: 10,  name: "หมูออมฝึกหัด",     badge: "หมูออมฝึกหัด.png", score: getTotalScoreToLevel_Default(10) },
      { id: -2, level: 20,  name: "หมูออมมือใหม่",    badge: "หมูออมมือใหม่.png", score: getTotalScoreToLevel_Default(20) },
      { id: -3, level: 30,  name: "หมูออมสะสม",      badge: "หมูออมสะสม.png", score: getTotalScoreToLevel_Default(30) }
    ];
}

const levelGrid = document.getElementById("levelGrid");

function updateBadges(){
  levelGrid.innerHTML = "";
  
  if (milestones.length === 0) {
      levelGrid.innerHTML = "<p style='text-align:center; color:#aaa; width:100%;'>ยังไม่มีการตั้งค่าเหรียญตราในระบบ</p>";
      return;
  }

  milestones.forEach((m, index) => {
    const div = document.createElement("div");
    div.className = "level-card";
    
    // ดึงคะแนนเป้าหมายที่ต้องถึง
    const milestoneScore = m.score;
    const canReceive = currentScore >= milestoneScore;
    
    // ตรวจสอบว่าเหรียญนี้เคยกดรับไปหรือยัง
    const hasClaimed = claimedBadges.includes(m.id);

    // หาคะแนนก่อนหน้าเพื่อคำนวณเปอร์เซ็นต์
    const prevScore = index === 0 ? 0 : milestones[index-1].score;
    let progressPercent = 0;
    
    // คำนวณเปอร์เซ็นต์หลอด
    if(currentScore > prevScore) {
       progressPercent = Math.floor((currentScore-prevScore)/(milestoneScore-prevScore)*100);
    }
    // ถ้าคะแนนถึงแล้ว ให้เต็ม 100% 
    if (canReceive) progressPercent = 100;
    progressPercent = Math.min(100, Math.max(0, progressPercent));

    // แสดงรูปเหรียญตรา
    const imageHTML = `<img src="${m.badge}" alt="${m.name}" class="badge-img">`;

    div.innerHTML = `
      <h4>${m.name}</h4>
      ${imageHTML}
      <h3>Level ${m.level}</h3>
      <div class="progress-container">
        <div class="progress-bar" style="width:${progressPercent}%"></div>
      </div>
    `;

    // --- ตรวจสอบเงื่อนไขการแสดงปุ่ม/แบนเนอร์ ---
    if (canReceive && hasClaimed) {
      // กรณี 1: เลเวลถึงแล้ว และ "กดรับไปแล้ว" -> แสดงแบนเนอร์ได้รับแล้ว
      const overlay = document.createElement("div");
      
      Object.assign(overlay.style, {
        position: "absolute", top: "0", left: "0", width: "100%", height: "100%",
        display: "flex", justifyContent: "center", alignItems: "center",
        backdropFilter: "blur(3px)", webkitBackdropFilter: "blur(3px)",
        background: "rgba(255, 255, 255, 0.4)", borderRadius: "var(--radius-md)",
        zIndex: "10", pointerEvents: "none", border: "2px solid rgba(255, 255, 255, 0.6)" 
      });

      const text = document.createElement("span");
      text.textContent = "ได้รับแล้ว";
      
      Object.assign(text.style, {
        background: "linear-gradient(135deg, #ff80b3 0%, #ff3366 100%)", 
        color: "#fff", padding: "8px 20px", borderRadius: "20px",
        fontSize: "1.2rem", fontWeight: "bold", boxShadow: "0 4px 15px rgba(255, 51, 102, 0.4)", 
        border: "2px solid #fff", transform: "rotate(-10deg) scale(1.1)", textShadow: "1px 1px 2px rgba(0,0,0,0.2)" 
      });

      overlay.appendChild(text);
      div.appendChild(overlay);

    } else if (canReceive && !hasClaimed && m.id > 0) {
      // กรณี 2: เลเวลถึงแล้ว แต่ "ยังไม่ได้กดรับ" -> แสดงปุ่มกดรับ
      const form = document.createElement("form");
      form.method = "POST";
      form.style.margin = "0";
      form.style.width = "100%";
      
      const inputId = document.createElement("input");
      inputId.type = "hidden";
      inputId.name = "claim_badge_id";
      inputId.value = m.id;
      
      const btn = document.createElement("button");
      btn.type = "submit";
      btn.className = "btn-claim";
      btn.innerHTML = "🎁 กดรับเหรียญ";
      
      form.appendChild(inputId);
      form.appendChild(btn);
      div.appendChild(form);

    } else {
      // กรณี 3: เลเวลยังไม่ถึง -> แสดงปุ่มเทาๆ ว่ายังไม่ได้
      const btn = document.createElement("button");
      btn.textContent = "ยังไม่ได้";
      Object.assign(btn.style, {
        marginTop: "5px", padding: "5px 10px", border: "none", borderRadius: "5px",
        fontWeight: "bold", background: "#ddd", color: "#888", cursor: "not-allowed", fontSize: "0.85rem", width: "100%"
      });
      btn.disabled = true;
      div.appendChild(btn);
    } 

    levelGrid.appendChild(div);
  });
}

updateBadges();
</script>

</body>
</html>