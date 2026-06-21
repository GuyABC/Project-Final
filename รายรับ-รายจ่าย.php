<?php
session_start();
include 'config.php';

// ตั้งค่า Timezone และภาษา
date_default_timezone_set('Asia/Bangkok');
mysqli_set_charset($conn, "utf8");

// 1. ตรวจสอบการล็อกอิน
if (!isset($_SESSION['user_id'])) {
    header("Location: เข้าสู่ระบบ.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'];

// --- [ส่วนที่เพิ่ม 1] :: รองรับการแก้ไข Note ผ่าน AJAX ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_note') {
    $note_id = mysqli_real_escape_string($conn, $_POST['id']);
    $new_note = mysqli_real_escape_string($conn, trim($_POST['note']));
    
    // อัปเดตข้อมูลในฐานข้อมูล (ใช้ saving_id)
    $sql_update = "UPDATE savings SET note = '$new_note' WHERE saving_id = '$note_id' AND user_id = '$user_id'";
    
    if (mysqli_query($conn, $sql_update)) {
        echo json_encode(['status' => 'success', 'message' => 'บันทึกเรียบร้อย']);
    } else {
        echo json_encode(['status' => 'error', 'message' => mysqli_error($conn)]);
    }
    exit(); 
}
// -----------------------------------------------------

// --- ดึงข้อมูล Avatar สำหรับ Navbar ---
$sql_user_nav = "SELECT avatar FROM users WHERE user_id = '$user_id'";
$result_user_nav = mysqli_query($conn, $sql_user_nav);
$user_data_nav = mysqli_fetch_assoc($result_user_nav);
$user_avatar_nav = !empty($user_data_nav['avatar']) ? $user_data_nav['avatar'] : '';
$avatar_display_src = $user_avatar_nav ? $user_avatar_nav . "?v=" . time() : "";
$bg_style_navbar = $user_avatar_nav ? 'background: transparent;' : 'background: #fff; color: var(--primary-color);';

// 2. ดึงข้อมูลจากตาราง savings (ใช้ user_id)
$records_db = [];

$query = "SELECT saving_id, type, note, amount, transaction_date as date 
          FROM savings 
          WHERE user_id = '$user_id' 
          ORDER BY transaction_date DESC";

$result = mysqli_query($conn, $query);

while($row = mysqli_fetch_assoc($result)) {
    $row['date'] = date('Y-m-d\TH:i:s', strtotime($row['date']));
    $row['category_type'] = ($row['amount'] >= 0) ? 'income' : 'expense';
    
    if (is_null($row['note'])) {
        $row['note'] = "";
    }
    
    $records_db[] = $row;
}

$json_records = json_encode($records_db);
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>รายรับ-รายจ่าย - MooJomKep</title>
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<link rel="icon" type="image/png" href="Moo.png">
<style>
/* CSS Styles */
:root { --primary-color: #ff3399; --primary-hover: #e60080; --secondary-bg: #ffe6f2; --border-color: #ffcce6; --text-dark: #444; --text-light: #888; --shadow-card: 0 4px 20px rgba(255, 51, 153, 0.15); --radius-lg: 20px; --radius-md: 12px; --success-color: #33cc33; --danger-color: #ff3366; }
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
.card { background: #fff; border-radius: var(--radius-lg); box-shadow: var(--shadow-card); padding: 25px; position: relative; overflow: hidden; display: flex; flex-direction: column; min-height: 600px; }
h3.card-title { font-size: 1.3rem; color: var(--text-dark); margin: 0 0 20px 0; border-left: 5px solid var(--primary-color); padding-left: 10px; display: flex; align-items: center; justify-content: space-between; }
.dashboard-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 0; }
.stat-card { background: #fff; border-radius: var(--radius-md); padding: 20px; text-align: center; border: 1px solid var(--border-color); box-shadow: 0 4px 10px rgba(0,0,0,0.05); transition: transform 0.2s; }
.stat-card:hover { transform: translateY(-3px); box-shadow: 0 6px 15px rgba(255, 51, 153, 0.15); }
.stat-card h3 { margin: 0 0 10px 0; color: #888; font-size: 1rem; font-weight: 500; }
.stat-card .value { font-size: 1.8rem; font-weight: 600; margin: 0; }
.stat-card.income .value { color: var(--success-color); }
.stat-card.expense .value { color: var(--danger-color); }
.stat-card.balance .value { color: var(--primary-color); }
.filter-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px; }
.filter-toggle { display: inline-flex; align-items: center; gap: 8px; background: var(--secondary-bg); color: var(--primary-color); padding: 8px 15px; border-radius: 30px; font-weight: 500; cursor: pointer; transition: background 0.2s; }
.filter-toggle:hover { background: var(--border-color); }
#filterDropdown { background: #fff; border: 1px solid var(--border-color); box-shadow: 0 10px 30px rgba(0,0,0,0.1); border-radius: var(--radius-md); padding: 20px; top: 45px !important; left: auto !important; right: 0 !important; width: 250px; }
.form-control { padding: 12px 15px; font-size: 1rem; border-radius: var(--radius-md); border: 1px solid #ddd; background: #fafafa; transition: all 0.3s; font-family: 'Kanit', sans-serif; width: 100%; box-sizing: border-box; height: 50px; }
.form-control:focus { outline: none; border-color: var(--primary-color); background: #fff; box-shadow: 0 0 0 3px rgba(255, 51, 153, 0.1); }
.select-wrapper { position: relative; width: 100%; }
.select-wrapper select.form-control { cursor: pointer; -webkit-appearance: none; -moz-appearance: none; appearance: none; background-image: none; }
.select-arrow { position: absolute; right: 15px; top: 50%; transform: translateY(-50%); width: 16px; height: 16px; pointer-events: none; transition: transform 0.3s ease; fill: none; stroke: #666; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; z-index: 3; }
.select-wrapper select:focus + .select-arrow { transform: translateY(-50%) rotate(180deg); }
.content-wrapper { flex: 1; position: relative; display: flex; flex-direction: column; overflow: hidden; }
.table-responsive { width: 100%; overflow-x: auto; border-radius: var(--radius-md); height: 100%; }
table { width: 100%; border-collapse: separate; border-spacing: 0; min-width: 800px; margin-bottom: auto; }
table th { background: var(--secondary-bg); color: var(--primary-color); padding: 15px; font-weight: 600; text-align: left; border-bottom: 2px solid var(--border-color); position: sticky; top: 0; z-index: 2;}
table td { padding: 15px; border-bottom: 1px solid #eee; color: #555; background: #fff; transition: background 0.2s; vertical-align: middle;}
table tr:last-child td { border-bottom: none; }
table tr.main-row:hover td { background: #fafafa; }
table th:first-child, table td:first-child { border-radius: var(--radius-md) 0 0 var(--radius-md); padding-left: 20px;}
table th:last-child, table td:last-child { border-radius: 0 var(--radius-md) var(--radius-md) 0; text-align: center;}
.text-income { color: var(--success-color); font-weight: 600; }
.text-expense { color: var(--danger-color); font-weight: 600; }
.pagination-container { margin-top: auto; padding-top: 15px; }
.pagination { margin-top: 10px; text-align: center; }
.pagination button { background: #fff; color: #555; border: 1px solid #ddd; min-width: 35px; height: 35px; border-radius: 8px; margin: 0 3px; font-weight: 500; cursor: pointer; }
.pagination button.current { background: var(--primary-color); color: #fff; border-color: var(--primary-color); box-shadow: 0 4px 10px rgba(255, 51, 153, 0.3); }
.pagination button:hover:not(:disabled):not(.current) { background: #f0f0f0; }
.pagination button:disabled { cursor: not-allowed; opacity: 0.6; }
.page-info { text-align: center; font-size: 0.9rem; color: #888; margin-top: 10px; font-weight: 500; }
.empty-state { position: absolute; top: 70px; left: 0; right: 0; margin: auto; text-align: center; color: #aaa; z-index: 5; pointer-events: none; }
.empty-state svg { width: 60px; height: 60px; fill: #eee; margin-bottom: 10px; }

/* --- Toggle Note Styles --- */
.arrow-icon { width: 14px; height: 14px; fill: #bbb; transition: transform 0.3s ease, fill 0.3s; vertical-align: middle; margin-right: 8px; }
.arrow-icon.open { transform: rotate(90deg); fill: var(--primary-color); }
.note-row td { background-color: #fcfcfc !important; border-bottom: 1px solid #eee; padding: 0; text-align: left !important; }

/* กรอบ Note */
.note-content { 
    text-align: left; 
    padding: 10px 15px 10px 25px; 
    color: #666; 
    font-size: 0.95rem; 
    line-height: 1.5; 
    border-left: 3px solid var(--secondary-bg); 
    margin: 5px 0 10px 45px; 
    background: #fff; 
    border-radius: 0 8px 8px 0; 
    box-shadow: 0 2px 5px rgba(0,0,0,0.02); 
    display: flex; 
    align-items: center; 
    width: fit-content; 
    max-width: 85%; 
    gap: 15px; 
}

.main-row { cursor: pointer; }

/* ปุ่มเพิ่ม Note */
.add-note-btn {
    cursor: pointer;
    color: var(--primary-color);
    font-weight: 500;
    border: 1px dashed var(--primary-color);
    padding: 2px 10px;
    border-radius: 15px;
    font-size: 0.85rem;
    transition: all 0.2s;
    background: #fff;
    display: inline-block;
}
.add-note-btn:hover {
    background: var(--secondary-bg);
}
.edit-note-icon {
    cursor: pointer;
    color: #bbb;
    transition: color 0.2s;
    font-size: 1rem;
    display: flex;
    align-items: center;
}
.edit-note-icon:hover {
    color: var(--primary-color);
}

/* --- [เพิ่มใหม่] Styles for Edit Note Modal --- */
.modal {
    display: none; 
    position: fixed; 
    z-index: 1000; 
    left: 0;
    top: 0;
    width: 100%; 
    height: 100%; 
    overflow: auto; 
    background-color: rgba(0,0,0,0.5); 
    align-items: center;
    justify-content: center;
}
.modal.show {
    display: flex;
}
.modal-content {
    background-color: #fff;
    padding: 25px;
    border-radius: 15px;
    width: 90%;
    max-width: 400px;
    box-shadow: 0 10px 25px rgba(0,0,0,0.2);
    position: relative;
    animation: slideDown 0.3s ease-out;
}
@keyframes slideDown {
    from { transform: translateY(-30px); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
}
.modal-title {
    margin: 0 0 15px 0;
    color: var(--primary-color);
    font-size: 1.2rem;
    font-weight: 600;
}
.modal-actions {
    margin-top: 20px;
    text-align: right;
    display: flex;
    justify-content: flex-end;
    gap: 10px;
}
.btn-cancel {
    background: #f0f0f0;
    color: #555;
    border: none;
    padding: 10px 15px;
    border-radius: 8px;
    cursor: pointer;
    font-family: 'Kanit';
    transition: 0.2s;
}
.btn-cancel:hover { background: #e0e0e0; }
.btn-save {
    background: var(--primary-color);
    color: #fff;
    border: none;
    padding: 10px 20px;
    border-radius: 8px;
    cursor: pointer;
    font-family: 'Kanit';
    box-shadow: 0 4px 10px rgba(255, 51, 153, 0.3);
    transition: 0.2s;
}
.btn-save:hover { background: var(--primary-hover); transform: translateY(-2px); }

footer { text-align:center; background: var(--primary-color); color: #fff; padding:20px; margin-top:auto; border-top: 1px solid #eee; font-size: 0.9rem; border-radius: 0; }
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
  .dashboard-grid { grid-template-columns: 1fr; }
  table th, table td { padding: 10px; font-size: 0.9rem; }
  .pagination { display: flex; justify-content: center; flex-wrap: nowrap; gap: 3px; align-items: center; }
  .pagination button { white-space: nowrap; font-size: 0.8rem; padding: 0; width: 28px; height: 28px; min-width: 28px; display: flex; align-items: center; justify-content: center; line-height: 1; border-radius: 6px; }
  .note-content { margin: 5px 0 10px 30px; padding: 10px; max-width: 80%; }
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
    <li>
      <a href="รายรับ-รายจ่าย.php" class="active">รายรับ-รายจ่าย</a>
    </li>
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
  <h2 class="main-title">ประวัติรายรับ - รายจ่าย</h2>
  <div class="container-grid">
    
    <div class="dashboard-grid">
      <div class="stat-card income">
        <h3>รายรับรวม (ฝาก/คืนเงิน)</h3>
        <p class="value" id="totalIncome">0 บาท</p>
      </div>
      <div class="stat-card expense">
        <h3>รายจ่ายรวม (ถอน/ซื้อ)</h3>
        <p class="value" id="totalExpense">0 บาท</p>
      </div>
      <div class="stat-card balance">
        <h3>ยอดคงเหลือสุทธิ</h3>
        <p class="value" id="netBalance">0 บาท</p>
      </div>
    </div>

    <div class="card">
      <div class="filter-bar">
        <h3 class="card-title" style="margin-bottom:0;">รายการบันทึกทั้งหมด</h3>
        <div style="position:relative;">
          <div id="filterToggle" class="filter-toggle">
            <svg xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 24 24" width="20" height="20"><path d="M10 18h4v-2h-4v2zm-7-8v2h18v-2H3zm3-6v2h12V4H6z"/></svg>
            <span>กรองข้อมูล</span>
          </div>
          <div id="filterDropdown" style="display:none; position:absolute; z-index: 10;">
            <div style="margin-bottom:12px;">
              <label style="font-size:0.9rem; font-weight:600; color:#ff3366;">เดือน</label>
              <div class="select-wrapper">
                <select id="filterMonth" class="form-control"></select>
                <svg class="select-arrow" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"></polyline></svg>
              </div>
            </div>
            <div style="margin-bottom:12px;">
                <label style="font-size:0.9rem; font-weight:600; color:#ff3366;">รายการ / Note</label>
                <input type="text" id="filterNote" class="form-control" placeholder="ค้นหารายการ..." style="padding: 12px 15px;">
            </div>
            <div style="margin-bottom:12px;">
              <label style="font-size:0.9rem; font-weight:600; color:#ff3366;">ประเภทรายการ</label>
              <div class="select-wrapper">
                <select id="filterType" class="form-control">
                  <option value="all">ทั้งหมด</option>
                  <option value="income">เฉพาะรายรับ 🟢</option>
                  <option value="expense">เฉพาะรายจ่าย 🔴</option>
                </select>
                <svg class="select-arrow" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"></polyline></svg>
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
          <table id="transactionTable">
            <thead>
              <tr>
                <th width="35%" style="text-align:left; padding-left: 20px;">รายการ</th>
                <th width="20%" style="text-align:center;">ประเภท</th>
                <th width="20%" style="text-align:center;">จำนวนเงิน</th>
                <th width="25%" style="text-align:center;">วันที่</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
        
        <div id="noDataMessage" class="empty-state" style="display:none;">
          <svg viewBox="0 0 24 24"><path d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-7 14h-2v-4h2v4zm0-6h-2V7h2v4z"/></svg>
          <p>ไม่พบรายการบันทึก</p>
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

<div id="editNoteModal" class="modal">
  <div class="modal-content">
    <h3 class="modal-title">บันทึกช่วยจำ</h3>
    
    <div style="margin-bottom: 8px; display: flex; justify-content: space-between; align-items: center;">
        <label style="font-weight: 500; color: #666;">ข้อความ</label>
        <span id="modalCharCount" style="font-size: 0.85rem; color: #888;">0/40</span>
    </div>
    
    <input type="text" id="modalNoteInput" class="form-control" maxlength="40" placeholder="กรอกบันทึกช่วยจำ..." style="width:100%;">
    
    <div class="modal-actions">
        <button class="btn-cancel" onclick="closeModal()">ยกเลิก</button>
        <button class="btn-save" onclick="saveModalNote()">บันทึก</button>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://npmcdn.com/flatpickr/dist/l10n/th.js"></script>
<script src="timer.js"></script>

<script>
// Hamburger toggle
const navbarToggle = document.getElementById("navbarToggle");
const navbarMenu = document.getElementById("navbarMenu");
navbarToggle.addEventListener("click", ()=>{ navbarMenu.classList.toggle("show"); navbarToggle.classList.toggle("active"); });

// Dropdown Hover
document.querySelectorAll('.dropdown').forEach(drop => {
    let timeout;
    drop.addEventListener('mouseenter', () => { clearTimeout(timeout); timeout = setTimeout(() => { drop.classList.add('open'); }, 150); });
    drop.addEventListener('mouseleave', () => { clearTimeout(timeout); timeout = setTimeout(() => { drop.classList.remove('open'); }, 150); });
});

// --- รับข้อมูลจาก PHP ---
let records = <?php echo $json_records; ?>;

// Elements
const tableBody = document.querySelector("#transactionTable tbody");
const paginationDiv = document.getElementById("pagination");
const totalIncomeEl = document.getElementById("totalIncome");
const totalExpenseEl = document.getElementById("totalExpense");
const netBalanceEl = document.getElementById("netBalance");
const noDataMessage = document.getElementById("noDataMessage");

// Filter Elements
const filterToggle = document.getElementById('filterToggle');
const filterDropdown = document.getElementById('filterDropdown');
const filterType = document.getElementById("filterType");
const filterMonth = document.getElementById("filterMonth"); 
const filterNote = document.getElementById("filterNote");   
const resetFilterBtn = document.getElementById("resetFilterBtn");

// Modal Elements
const modal = document.getElementById('editNoteModal');
const modalInput = document.getElementById('modalNoteInput');
const modalCharCount = document.getElementById('modalCharCount');
let currentEditingId = null; // เก็บ ID ที่กำลังแก้ไข

// Toggle Filter
filterToggle.addEventListener('click', (e)=>{ e.stopPropagation(); filterDropdown.style.display = filterDropdown.style.display==='none'?'block':'none'; });
document.addEventListener('click', e=>{ if(!filterDropdown.contains(e.target) && !filterToggle.contains(e.target)) filterDropdown.style.display='none'; });

let currentPage = 1;
const rowsPerPage = 10;
let currentFilteredRecords = [];

function populateMonthFilter() {
    const thaiMonthsShort = ["ม.ค.", "ก.พ.", "มี.ค.", "เม.ย.", "พ.ค.", "มิ.ย.", "ก.ค.", "ส.ค.", "ก.ย.", "ต.ค.", "พ.ย.", "ธ.ค."];
    const now = new Date();
    const currentYear = now.getFullYear();
    const currentMonth = now.getMonth() + 1;
    const currentYM = `${currentYear}-${String(currentMonth).padStart(2, '0')}`; 

    const uniqueMonths = new Set();
    uniqueMonths.add(currentYM);

    records.forEach(r => {
        if(r.date) uniqueMonths.add(r.date.substring(0, 7));
    });

    const sortedMonths = Array.from(uniqueMonths).sort((a, b) => b.localeCompare(a));
    filterMonth.innerHTML = '';
    
    const thisMonthOption = document.createElement('option');
    thisMonthOption.value = currentYM;
    thisMonthOption.textContent = "เดือนนี้";
    filterMonth.appendChild(thisMonthOption);

    sortedMonths.forEach(ym => {
        if (ym === currentYM) return;
        const [year, month] = ym.split('-');
        const thaiYear = parseInt(year) + 543;
        const monthName = thaiMonthsShort[parseInt(month) - 1]; 
        const label = `${monthName} ${thaiYear}`;
        const option = document.createElement('option');
        option.value = ym;
        option.textContent = label;
        filterMonth.appendChild(option);
    });
    filterMonth.value = currentYM;
}

function updateDashboard() {
    const totalIncome = records.filter(r => Number(r.amount) > 0).reduce((sum, r) => sum + Number(r.amount), 0);
    const totalExpense = records.filter(r => Number(r.amount) < 0).reduce((sum, r) => sum + Math.abs(Number(r.amount)), 0);
    const balance = totalIncome - totalExpense;

    totalIncomeEl.textContent = totalIncome.toLocaleString() + " บาท";
    totalExpenseEl.textContent = totalExpense.toLocaleString() + " บาท";
    netBalanceEl.textContent = balance.toLocaleString() + " บาท";
}

function formatThaiDateTime(dateStr) {
    if(!dateStr) return "-";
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

// --- [แก้ไข] Logic Modal แทน prompt ---
function editNote(id, currentNote, event) {
    if(event) event.stopPropagation();
    
    currentEditingId = id;
    modalInput.value = currentNote;
    modalCharCount.textContent = `${currentNote.length}/40`;
    
    modal.classList.add('show');
    modalInput.focus();
}

function closeModal() {
    modal.classList.remove('show');
    currentEditingId = null;
}

// อัปเดตตัวนับคำใน Modal
modalInput.addEventListener('input', (e) => {
    modalCharCount.textContent = `${e.target.value.length}/40`;
});

function saveModalNote() {
    if (currentEditingId === null) return;
    
    const newNote = modalInput.value.trim();
    
    // AJAX Call
    const formData = new FormData();
    formData.append('action', 'update_note');
    formData.append('id', currentEditingId);
    formData.append('note', newNote);

    fetch('รายรับ-รายจ่าย.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if(data.status === 'success') {
            const recordIndex = records.findIndex(r => r.saving_id == currentEditingId);
            if(recordIndex !== -1) {
                records[recordIndex].note = newNote;
                applyFilter(); // รีเฟรชตาราง
            }
            closeModal();
        } else {
            alert('เกิดข้อผิดพลาด: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('เกิดข้อผิดพลาดในการเชื่อมต่อ');
    });
}

function renderTable(data) {
    currentFilteredRecords = data; 

    if (currentFilteredRecords.length === 0) {
        tableBody.innerHTML = "";
        noDataMessage.style.display = "block";
        paginationDiv.innerHTML = "";
        const pageInfoEl = document.getElementById("pageInfo");
        if(pageInfoEl) pageInfoEl.innerText = "";
        return;
    } else {
        noDataMessage.style.display = "none";
    }

    const totalPages = Math.ceil(currentFilteredRecords.length / rowsPerPage);
    if(currentPage > totalPages) currentPage = totalPages || 1;
    const start = (currentPage - 1) * rowsPerPage;
    const end = start + rowsPerPage;
    const pageData = currentFilteredRecords.slice(start, end);

    tableBody.innerHTML = "";

    pageData.forEach((r, index) => {
        const amount = Number(r.amount);
        const isIncome = amount > 0;
        const displayAmount = Math.abs(amount).toLocaleString();
        const displayDate = formatThaiDateTime(r.date);

        let typeText = "";
        let classColor = "";
        let displaySign = "";

        if (isIncome) {
            if(r.type && (r.type.includes("คืนเงิน") || r.type.includes("คืนเป้าหมาย"))){
                typeText = "รายรับ (คืนเป้าหมาย)";
            } else {
                typeText = "รายรับ (ฝากเงิน)";
            }
            classColor = "text-income"; 
            displaySign = "+";
        } else {
            if (r.type && (r.type.includes("จ่ายค่าเป้าหมาย") || r.type.includes("ซื้อเป้าหมาย"))) {
                typeText = "รายจ่าย (ซื้อของ)";
            } else {
                typeText = "รายจ่าย (ถอนเงิน)";
            }
            classColor = "text-expense"; 
            displaySign = "-";
        }

        let noteContent = "";
        
        if (!r.note || r.note.trim() === "") {
            noteContent = `<span class="add-note-btn" onclick="editNote(${r.saving_id}, '', event)">+ เพิ่มบันทึกช่วยจำ</span>`;
        } else {
            noteContent = `
                <span><span style="font-weight:600; color:var(--primary-color);">Note:</span> ${r.note}</span>
                <span class="edit-note-icon" onclick="editNote(${r.saving_id}, '${r.note.replace(/'/g, "\\'")}', event)" title="แก้ไข">✎</span>
            `;
        }
        
        const arrowSvg = `<svg class="arrow-icon" viewBox="0 0 24 24"><path d="M10 17l5-5-5-5v10z"/></svg>`;
        
        tableBody.innerHTML += `
            <tr class="main-row" onclick="toggleNote(this)">
                <td style="text-align:left; padding-left: 20px;">
                    <div style="display: flex; align-items: center;">
                        ${arrowSvg}
                        <strong>${r.type}</strong>
                    </div>
                </td>
                <td style="text-align:center;"><span class="${classColor}">${typeText}</span></td>
                <td class="${classColor}" style="text-align:center;">${displaySign} ${displayAmount} บาท</td>
                <td style="text-align:center;">${displayDate}</td>
            </tr>
            <tr class="note-row" style="display:none;">
                <td colspan="4">
                    <div class="note-content">
                        ${noteContent}
                    </div>
                </td>
            </tr>
        `;
    });

    renderPagination(totalPages);
}

// [UPDATED] Toggle Function (Accordion)
function toggleNote(row) {
    const nextRow = row.nextElementSibling;
    const arrow = row.querySelector('.arrow-icon');
    
    if (nextRow && nextRow.classList.contains('note-row')) {
        const isCurrentlyClosed = (nextRow.style.display === 'none' || nextRow.style.display === '');

        // 1. Close ALL note rows
        document.querySelectorAll('.note-row').forEach(r => {
            r.style.display = 'none';
        });

        // 2. Reset ALL arrows
        document.querySelectorAll('.arrow-icon').forEach(a => {
            a.classList.remove('open');
        });

        // 3. Open ONLY the clicked one (if it was closed)
        if (isCurrentlyClosed) {
            nextRow.style.display = 'table-row';
            arrow.classList.add('open');
        }
    }
}

function applyFilter() {
    const type = filterType.value;
    const monthVal = filterMonth.value;
    const noteVal = filterNote.value.trim().toLowerCase();

    const filtered = records.filter(r => {
        const amount = Number(r.amount);
        const rDate = r.date || "";

        let matchType = true;
        if (type === "income") matchType = amount > 0;
        else if (type === "expense") matchType = amount < 0;

        let matchMonth = true;
        if(!rDate.startsWith(monthVal)) matchMonth = false;

        let matchNote = true;
        if(noteVal) {
            const typeStr = (r.type || "").toLowerCase();
            const noteStr = (r.note || "").toLowerCase();
            if(!typeStr.includes(noteVal) && !noteStr.includes(noteVal)) matchNote = false;
        }

        return matchType && matchMonth && matchNote;
    });

    currentPage = 1;
    renderTable(filtered);
}

function renderPagination(totalPages) {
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

function changePage(page) {
    currentPage = page;
    renderTable(currentFilteredRecords);
}

filterType.addEventListener("change", applyFilter);
filterMonth.addEventListener("change", applyFilter);
filterNote.addEventListener("input", applyFilter);

[filterType, filterMonth].forEach(sel => {
    sel.addEventListener("change", function(){ this.blur(); });
});

resetFilterBtn.addEventListener("click", () => {
    const now = new Date();
    const currentYM = `${now.getFullYear()}-${String(now.getMonth()+1).padStart(2,'0')}`;
    filterType.value = "all";
    filterMonth.value = currentYM; 
    filterNote.value = "";
    applyFilter();
});

// Close modal when clicking outside
window.onclick = function(event) {
    if (event.target == modal) {
        closeModal();
    }
}

populateMonthFilter();
updateDashboard();
applyFilter(); 

</script>
</body>
</html>