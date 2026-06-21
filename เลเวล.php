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
$total_score_all = $money_score + $mission_score;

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
// 5. [เชื่อม 2 ตาราง] ดึงข้อมูลการตั้งค่าเลเวลและเหรียญตรา
// =========================================================
// ดึง b.id (รหัสเหรียญ) มาด้วย เพื่อใช้เช็คว่าตรงกับที่เคยกดรับไหม
$sql_levels = "SELECT l.level_number, l.score_required, b.id as badge_id, b.badge_image 
               FROM levels l 
               LEFT JOIN badges b ON l.id = b.level_id 
               ORDER BY l.score_required ASC";
$result_levels = mysqli_query($conn, $sql_levels);
$levels_array = [];
if($result_levels){
    while($row = mysqli_fetch_assoc($result_levels)) {
        $levels_array[] = [
            'level' => (int)$row['level_number'],
            'score' => (int)$row['score_required'],
            'badge_id' => $row['badge_id'] !== null ? (int)$row['badge_id'] : 0,
            'badge' => !empty($row['badge_image']) ? $row['badge_image'] : ''
        ];
    }
}
$levels_json = json_encode($levels_array, JSON_UNESCAPED_UNICODE);
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>เลเวล - MooJomKep</title>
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
  margin:0;
  padding:0;
  font-family:'Kanit',sans-serif;
  background-color: #fff8fb;
  background-image: radial-gradient(var(--secondary-bg) 1px, transparent 1px);
  background-size: 20px 20px;
  color: var(--text-dark);
  display:flex;
  flex-direction:column;
  min-height:100vh;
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

main { flex:1; padding: 30px 20px; display: flex; flex-direction: column; align-items: center; }
h2.main-title { text-align:center; color: var(--primary-color); margin-top: 0; font-size: 2rem; margin-bottom: 25px; font-weight: 600; text-shadow: 1px 1px 0px #fff; }
.container-grid { display: grid; grid-template-columns: 1fr; gap: 20px; width: 100%; max-width: 95%; }
.card { background: #fff; border-radius: var(--radius-lg); box-shadow: var(--shadow-card); padding: 25px; position: relative; overflow: hidden; display: flex; flex-direction: column; }
h3.card-title { font-size: 1.3rem; color: var(--text-dark); margin: 0 0 20px 0; border-left: 5px solid var(--primary-color); padding-left: 10px; }

.level-info-card { background: linear-gradient(135deg, #fff0f6 0%, #ffe6f2 100%); border-radius: var(--radius-md); padding: 30px; text-align: center; border: 1px solid var(--border-color); margin-bottom: 0; }
.level-text-large { font-size: 2.5rem; font-weight: 700; color: var(--primary-color); margin: 0; text-shadow: 2px 2px 4px rgba(0,0,0,0.05); }
.score-details { color: var(--text-dark); font-size: 1.1rem; margin-top: 15px; font-weight: 500; }
.score-highlight { color: var(--primary-color); font-weight: 600; font-size: 1.2rem; }

.level-progress-wrapper { max-width: 600px; margin: 20px auto; }
.level-progress-container { background: #fff; border-radius: 20px; height: 30px; width: 100%; box-shadow: inset 0 2px 5px rgba(0,0,0,0.1); border: 1px solid #ffcce6; position: relative; overflow: hidden; margin-bottom: 5px; }
.level-progress-bar { height: 100%; background: var(--primary-color); border-radius: 20px; transition: width 0.8s ease-in-out; }
.level-progress-text-label { text-align: right; color: var(--primary-color); font-weight: 600; font-size: 1rem; margin-right: 5px; }

.content-wrapper { flex: 1; position: relative; display: flex; flex-direction: column; overflow: hidden; }
.table-responsive { width: 100%; overflow-x: auto; border-radius: var(--radius-md); }
table { width: 100%; border-collapse: separate; border-spacing: 0; min-width: 700px; margin-bottom: 0;}
table th { background: var(--secondary-bg); color: var(--primary-color); padding: 15px; font-weight: 600; text-align: left; border-bottom: 2px solid var(--border-color); position: sticky; top: 0; z-index: 2;}
table td { padding: 15px; border-bottom: 1px solid #eee; color: #555; background: #fff; transition: background 0.2s; vertical-align: middle; }
table tr:last-child td { border-bottom: none; }
table tr:hover td { background: #fafafa; }
table th:first-child, table td:first-child { border-radius: var(--radius-md) 0 0 var(--radius-md); padding-left: 20px; text-align: center;}
table th:last-child, table td:last-child { border-radius: 0 var(--radius-md) var(--radius-md) 0; text-align: center;}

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
  .level-text-large { font-size: 2rem; }
  .level-progress-container { height: 25px; }
  table th, table td { padding: 10px; font-size: 0.9rem; }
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
        <a href="เลเวล.php" class="active">เลเวล</a>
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
  <h2 class="main-title">เลเวลผู้เล่น</h2>
  <div class="container-grid">
    <div class="card">
      <div class="level-info-card">
        <h3 id="levelDisplay" class="level-text-large">Level 0</h3>
        
        <div class="level-progress-wrapper">
            <div class="level-progress-container">
                <div class="level-progress-bar" id="levelProgress" style="width: 0%;"></div>
            </div>
            <div id="levelProgressText" class="level-progress-text-label">0%</div>
        </div>

        <div class="score-details">
            คะแนนปัจจุบัน: 
            <span id="currentScore" class="score-highlight">0</span> 
            / 
            <span id="nextLevelScore">2,000</span>
        </div>
        <small style="color:#888; display:block; margin-top:5px;">สะสมคะแนนจากการออมเงินและทำภารกิจเพื่ออัปเลเวล</small>
      </div>
    </div>

    <div class="card">
      <h3 class="card-title">ตารางเลเวลผู้เล่น</h3>
      <div class="content-wrapper">
        <div class="table-responsive">
          <table id="levelTableMain">
            <thead>
              <tr>
                <th width="15%" style="text-align:center;">เหรียญตรา</th>
                <th width="15%" style="text-align:center;">อันดับ</th>
                <th width="35%" style="text-align:center;">ผู้ใช้</th>
                <th width="20%" style="text-align:center;">คะแนน</th>
                <th width="15%" style="text-align:center;">เลเวล</th>
              </tr>
            </thead>
            <tbody id="levelTable"></tbody>
          </table>
        </div>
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
// การตั้งค่าระบบเลเวล (เชื่อมกับ Database)
// ==========================================
let currentScore = <?php echo $total_score_all; ?>;
let username = "<?php echo $username; ?>";

const dbLevels = <?php echo $levels_json; ?>;
const claimedBadges = <?php echo $claimed_badges_json; ?>; // รายการ ID เหรียญที่เคยกดรับแล้ว

// --- ฟังก์ชันเก่า (Fallback กันเหนียว) ---
function getNextLevelScore_Default(level) {
  if(level === 0) return 2000;
  if(level === 1) return 3500;
  if(level === 2) return 5000;
  if(level === 3) return 7000;
  if(level === 4) return 9500;
  return 9500 + (level - 4) * 3000;
}
function getTotalScoreToLevel_Default(lv){
  let total = 0;
  for(let i=0;i<lv;i++) total += getNextLevelScore_Default(i);
  return total;
}
const milestones_default = [
  { id: -1, level: 10, badge: "หมูออมฝึกหัด.png", score: getTotalScoreToLevel_Default(10) },
  { id: -2, level: 20, badge: "หมูออมมือใหม่.png", score: getTotalScoreToLevel_Default(20) },
  { id: -3, level: 30, badge: "หมูออมสะสม.png", score: getTotalScoreToLevel_Default(30) },
  { id: -4, level: 40, badge: "หมูออมเติบโต.png", score: getTotalScoreToLevel_Default(40) }
];

// --- ฟังก์ชันหลัก ---
function getLevelData(score) {
    if (dbLevels.length > 0) {
        dbLevels.sort((a,b) => a.score - b.score);
        let currentLv = 0;
        let currentBadge = "";
        let nextScore = "MAX";

        let reached = dbLevels.filter(l => score >= l.score);
        if (reached.length > 0) {
            currentLv = reached[reached.length - 1].level;
            
            // คัดกรองเฉพาะเหรียญตราที่มีภาพ และ "ผู้ใช้เคยกดรับไปแล้ว (claimedBadges.includes)" เท่านั้น
            let claimed = reached.filter(l => l.badge !== "" && claimedBadges.includes(l.badge_id));
            if(claimed.length > 0) currentBadge = claimed[claimed.length - 1].badge;
        }

        let upcoming = dbLevels.filter(l => score < l.score);
        if (upcoming.length > 0) nextScore = upcoming[0].score;

        let percent = 100;
        if (nextScore !== "MAX") {
            // คำนวณเปอร์เซ็นต์โดยเทียบจาก 0 ไปยัง nextScore
            percent = (score / nextScore) * 100;
        }

        return { level: currentLv, nextScore: nextScore, percent: Math.min(100, Math.floor(percent)), badge: currentBadge };
    } else {
        // Fallback แบบเดิม (ในกรณีที่ฐานข้อมูลว่างเปล่า)
        let lv = 0;
        let totalRequired = getNextLevelScore_Default(0);
        let tempScore = score;
        while(tempScore >= totalRequired){
            tempScore -= totalRequired;
            lv++;
            totalRequired = getNextLevelScore_Default(lv);
        }
        let badge = "";
        for(let i = milestones_default.length - 1; i >= 0; i--){
            // สำหรับ Fallback เดิม อนุญาตให้โชว์เลยถ้าถึงคะแนน
            if(score >= milestones_default[i].score){
                badge = milestones_default[i].badge; break;
            }
        }
        let nextScoreTotal = totalRequired + (score - tempScore);
        let percent = (tempScore / totalRequired) * 100;
        if (lv >= 100) { lv = 100; percent = 100; nextScoreTotal = "MAX"; }
        return { level: lv, nextScore: nextScoreTotal, percent: Math.min(100, Math.floor(percent)), badge: badge };
    }
}

// ==========================================
// อัปเดตข้อมูลบนหน้าจอ (UI)
// ==========================================
const myLevelInfo = getLevelData(currentScore);

document.getElementById("levelDisplay").textContent = "Level " + myLevelInfo.level;
document.getElementById("currentScore").textContent = Number(currentScore).toLocaleString();

if (myLevelInfo.nextScore === "MAX") {
    document.getElementById("nextLevelScore").textContent = "MAX";
    document.getElementById("levelProgressText").textContent = "LEVEL MAX";
    setTimeout(() => { document.getElementById("levelProgress").style.width = "100%"; }, 200);
} else {
    document.getElementById("nextLevelScore").textContent = Number(myLevelInfo.nextScore).toLocaleString();
    document.getElementById("levelProgressText").textContent = myLevelInfo.percent + "%";
    setTimeout(() => { document.getElementById("levelProgress").style.width = myLevelInfo.percent + "%"; }, 200);
}

// ตารางผู้เล่น
const players = [{name: username, score: currentScore}]; 
const levelTable = document.getElementById("levelTable");
levelTable.innerHTML = "";

players.forEach((p, i) => {
    let pInfo = getLevelData(p.score);
    let medalHTML = "<span style='color:#ccc; font-size:0.9rem;'>-</span>";
    
    // จะมีเหรียญก็ต่อเมื่อผ่านเงื่อนไขการ claim จาก getLevelData ด้านบนแล้ว
    if (pInfo.badge && pInfo.badge !== "") {
        medalHTML = `<a href="เหรียญตรา.php" title="คลิกเพื่อดูทำเนียบเหรียญตรา">
                        <img src="${pInfo.badge}" alt="เหรียญ" style="width:40px;height:40px; vertical-align:middle; transition:transform 0.2s;" onmouseover="this.style.transform='scale(1.2)'" onmouseout="this.style.transform='scale(1)'">
                     </a>`;
    }

    levelTable.innerHTML += `
        <tr>
          <td style="text-align:center;">${medalHTML}</td>
          <td style="text-align:center; color:var(--primary-color); font-weight:600;">${i+1}</td>
          <td style="text-align:center;"><strong>${p.name}</strong></td>
          <td style="text-align:center;">${Number(p.score).toLocaleString()}</td>
          <td style="text-align:center;">${pInfo.level}</td>
        </tr>`;
});
</script>
</body>
</html>