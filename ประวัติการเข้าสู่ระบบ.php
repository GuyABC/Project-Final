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

// --- ดึงข้อมูลผู้ใช้เพื่อแสดงใน Sidebar และ Navbar ---
$result_user = mysqli_query($conn, "SELECT * FROM users WHERE user_id = '$user_id'");
$user_data = mysqli_fetch_assoc($result_user);
$user_email = !empty($user_data['email']) ? $user_data['email'] : 'ยังไม่ได้ระบุอีเมล';
$user_avatar = !empty($user_data['avatar']) ? $user_data['avatar'] : '';
$avatar_display_src = $user_avatar ? $user_avatar . "?v=" . time() : "";

$bg_style_profile = $user_avatar ? 'background: transparent;' : 'background: var(--primary-color); color: #fff;';
$bg_style_navbar = $user_avatar ? 'background: transparent;' : 'background: #fff; color: var(--primary-color);';

// --- ดึงข้อมูลประวัติการเข้าสู่ระบบทั้งหมดมาแปลงเป็น JSON เพื่อทำ Pagination ด้วย JS ---
$logs_db = [];
$check_table = mysqli_query($conn, "SHOW TABLES LIKE 'login_logs'");

if(mysqli_num_rows($check_table) > 0) {
    // ดึงข้อมูลทั้งหมดมาทำ Pagination
    $sql_log = "SELECT * FROM login_logs WHERE user_id = '$user_id' ORDER BY login_time DESC";
    $result_log = mysqli_query($conn, $sql_log);
    
    while ($log = mysqli_fetch_assoc($result_log)) {
        $date = date('d/m/Y H:i', strtotime($log['login_time']));
        
        $agent = $log['user_agent'];
        $device = "Unknown";
        if (strpos($agent, 'Mobile') !== false) $device = "Mobile";
        else if (strpos($agent, 'Windows') !== false) $device = "Windows PC";
        else if (strpos($agent, 'Macintosh') !== false) $device = "Mac";
        else if (strpos($agent, 'iPad') !== false) $device = "iPad";
        else if (strpos($agent, 'Android') !== false) $device = "Android";
        
        $browser = "Browser";
        if (strpos($agent, 'Chrome') !== false) $browser = "Chrome";
        else if (strpos($agent, 'Safari') !== false) $browser = "Safari";
        else if (strpos($agent, 'Firefox') !== false) $browser = "Firefox";
        else if (strpos($agent, 'Edge') !== false) $browser = "Edge";

        $logs_db[] = [
            'date' => $date,
            'device_browser' => "$device ($browser)",
            'ip' => $log['ip_address']
        ];
    }
}
$json_logs = json_encode($logs_db);
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ประวัติการเข้าสู่ระบบ - MooJomKep</title>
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
    min-width: 0; 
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
h3.section-title { font-size: 1.2rem; color: #333; margin-bottom: 15px; font-weight: 600; display:flex; align-items:center; gap:10px; }

/* --- Login History Table & Pagination --- */
.history-table-wrapper {
    overflow-x: auto; 
    width: 100%; 
    max-width: 100%;
    border: 1px solid #eee;
    border-radius: 12px;
    margin-bottom: 20px;
    -webkit-overflow-scrolling: touch; 
}
.history-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 500px; 
}
.history-table th {
    background: #f9f9f9;
    padding: 12px 15px;
    text-align: left;
    font-size: 0.9rem;
    color: #666;
    font-weight: 600;
}
.history-table td {
    padding: 12px 15px;
    border-top: 1px solid #eee;
    font-size: 0.9rem;
    color: #444;
}
.badge-success {
    background: #d4edda;
    color: #155724;
    padding: 3px 10px;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 500;
}

/* Pagination Styles (จากหน้าเป้าหมาย) */
.pagination-container { padding-top: 5px; display: flex; flex-direction: column; align-items: center; gap: 10px; }
.pagination { margin-top: 0; text-align: center; }
.pagination button { background: #fff; color: #555; border: 1px solid #ddd; min-width: 35px; height: 35px; border-radius: 8px; margin: 0 3px; font-weight: 500; cursor: pointer; transition: all 0.2s; }
.pagination button.current { background: var(--primary-color); color: #fff; border-color: var(--primary-color); box-shadow: 0 4px 10px rgba(255, 51, 153, 0.3); }
.pagination button:hover:not(:disabled):not(.current) { background: #f0f0f0; }
.pagination button:disabled { cursor: not-allowed; opacity: 0.6; }
.page-info { text-align: center; font-size: 0.9rem; color: #888; font-weight: 500; }
.empty-state { text-align: center; color: #aaa; padding: 20px; font-size: 0.9rem; }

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
  
  .pagination { display: flex; justify-content: center; flex-wrap: nowrap; gap: 3px; }
  .pagination button { font-size: 0.8rem; padding: 0; width: 28px; height: 28px; min-width: 28px; line-height: 1; }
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
                <li><a href="ประวัติการเข้าสู่ระบบ.php" class="active">ประวัติการเข้าสู่ระบบ</a></li>
                <li><a href="settings.php">การตั้งค่า</a></li>
                <li><a href="ช่วยเหลือ.php">ช่วยเหลือ</a></li>
            </ul>
        </div>

        <div class="card">
            <h2 class="main-title">ประวัติการเข้าสู่ระบบ</h2>

            <div class="login-history-section">
                <h3 class="section-title">
                    <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                    ประวัติการเข้าสู่ระบบ
                </h3>
                <p style="color:#888; font-size:0.9rem; margin-bottom:20px;">ตรวจสอบกิจกรรมการเข้าใช้งานบัญชีของคุณ (แสดงหน้าละ 10 รายการ)</p>

                <div class="history-table-wrapper">
                    <table class="history-table">
                        <thead>
                            <tr>
                                <th width="25%">เวลา</th>
                                <th width="40%">อุปกรณ์ (Browser)</th>
                                <th width="20%">IP Address</th>
                                <th width="15%">สถานะ</th>
                            </tr>
                        </thead>
                        <tbody id="logTableBody">
                            </tbody>
                    </table>
                    <div id="noLogsMessage" class="empty-state" style="display:none;">
                        ยังไม่มีประวัติการเข้าใช้งาน หรือ ตาราง login_logs ไม่ถูกต้อง
                    </div>
                </div>

                <div class="pagination-container">
                    <div id="pagination" class="pagination"></div>
                    <div id="pageInfo" class="page-info"></div>
                </div>
            </div>
        </div>
    </div>
</main>

<footer>
  <p>© 2025 MooJomKep — เว็บไซต์ออมเงินสำหรับนักศึกษา</p>
  <p style="font-size: 0.8rem; margin-top: 5px;">Contact : Facebook: MooJomKep | Moojomkep@gmail.com | Bangkok, Thailand</p>
</footer>

<script>
// --- Navbar Toggle ---
const navbarToggle = document.getElementById("navbarToggle");
const navbarMenu = document.getElementById("navbarMenu");
navbarToggle.addEventListener("click", ()=>{ navbarMenu.classList.toggle("show"); navbarToggle.classList.toggle("active"); });

// --- Dropdown Toggle ---
document.querySelectorAll('.dropdown').forEach(drop => {
    let timeout;
    drop.addEventListener('mouseenter', () => { clearTimeout(timeout); timeout = setTimeout(() => { drop.classList.add('open'); }, 150); });
    drop.addEventListener('mouseleave', () => { clearTimeout(timeout); timeout = setTimeout(() => { drop.classList.remove('open'); }, 150); });
});

// --- Logic Pagination ประวัติการเข้าสู่ระบบ ---
let loginLogs = <?php echo $json_logs; ?>; 
const logTableBody = document.getElementById("logTableBody");
const noLogsMessage = document.getElementById("noLogsMessage");

let currentPage = 1;
const rowsPerPage = 10; // แสดงหน้าละ 10 รายการ

function renderLogs() {
    // กรณีไม่มีข้อมูล
    if(loginLogs.length === 0) {
        logTableBody.innerHTML = "";
        noLogsMessage.style.display = "block";
        document.getElementById("pagination").innerHTML = "";
        document.getElementById("pageInfo").innerText = "";
        return;
    }
    
    noLogsMessage.style.display = "none";
    
    // คำนวณจำนวนหน้า
    const totalPages = Math.ceil(loginLogs.length / rowsPerPage);
    if(currentPage > totalPages) currentPage = totalPages || 1;

    // เคลียร์ข้อมูลเดิม
    logTableBody.innerHTML = "";
    
    // ตัด Array เอาแค่หน้าที่กำลังดู
    const start = (currentPage - 1) * rowsPerPage;
    const end = start + rowsPerPage;
    const pageLogs = loginLogs.slice(start, end);

    // Loop วาดตาราง
    pageLogs.forEach(log => {
        logTableBody.innerHTML += `
            <tr>
                <td>${log.date}</td>
                <td>${log.device_browser}</td>
                <td>${log.ip}</td>
                <td><span class='badge-success'>สำเร็จ</span></td>
            </tr>
        `;
    });

    renderPagination(totalPages);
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
    html += `<button ${currentPage === 1 ? 'disabled' : ''} onclick="changePage(1)" title="หน้าแรก">«</button> `;
    html += `<button ${currentPage === 1 ? 'disabled' : ''} onclick="changePage(currentPage - 1)" title="ก่อนหน้า">‹</button> `;
    
    for (let i = startPage; i <= endPage; i++) {
        html += `<button class="${currentPage === i ? 'current' : ''}" onclick="changePage(${i})">${i}</button> `;
    }
    
    html += `<button ${currentPage === totalPages ? 'disabled' : ''} onclick="changePage(currentPage + 1)" title="ถัดไป">›</button> `;
    html += `<button ${currentPage === totalPages ? 'disabled' : ''} onclick="changePage(${totalPages})" title="หน้าสุดท้าย">»</button>`;
    
    paginationDiv.innerHTML = html;
    if(pageInfoEl) pageInfoEl.innerText = `หน้า ${currentPage} จาก ${totalPages} หน้า`;
}

function changePage(page){
    currentPage = page;
    renderLogs();
}

// โหลดครั้งแรก
document.addEventListener("DOMContentLoaded", () => {
    renderLogs();
});
</script>
</body>
</html>