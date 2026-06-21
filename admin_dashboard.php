<?php
session_start();
include 'config.php';

// ตั้งค่าภาษาและโซนเวลา
mysqli_set_charset($conn, "utf8");
date_default_timezone_set('Asia/Bangkok');

// 1. ตรวจสอบสิทธิ์แอดมิน
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    echo "<script>alert('เฉพาะผู้ดูแลระบบเท่านั้นที่สามารถเข้าถึงหน้านี้ได้'); window.location='หน้าแรก.php';</script>";
    exit();
}

$admin_username = $_SESSION['username'];
$page = isset($_GET['page']) ? $_GET['page'] : 'dashboard';
$script_after_load = ""; // ใช้ตัวแปรนี้เก็บ Script แจ้งเตือนและ Redirect แทน $msg

// --- [AUTO CREATE TABLES] สร้างตารางที่จำเป็นหากยังไม่มี ---
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS missions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    mission_key VARCHAR(50) NOT NULL,
    mission_name VARCHAR(255) NOT NULL,
    points INT DEFAULT 0,
    category VARCHAR(50) DEFAULT 'daily'
)");

// ตารางเลเวล (เก็บแค่คะแนนและเลเวล)
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS levels (
    id INT AUTO_INCREMENT PRIMARY KEY,
    level_number INT NOT NULL,
    score_required INT NOT NULL
)");

// ตารางเหรียญตรา (เก็บรูป ชื่อ และ level_id)
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS badges (
    id INT AUTO_INCREMENT PRIMARY KEY,
    badge_name VARCHAR(255) NOT NULL,
    badge_image VARCHAR(255) NOT NULL,
    level_id INT NOT NULL
)");

// ตาราง Support Tickets
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS support_tickets (
    ticket_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    subject VARCHAR(255) NOT NULL,
    category VARCHAR(100) DEFAULT 'General',
    message TEXT NOT NULL,
    status ENUM('pending', 'checking', 'resolved') DEFAULT 'pending',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");
mysqli_query($conn, "ALTER TABLE support_tickets MODIFY status ENUM('pending', 'checking', 'resolved') DEFAULT 'pending'");

// --- [ACTIONS] จัดการข้อมูล POST/GET ---

// ลบผู้ใช้
if (isset($_GET['delete_user'])) {
    $u_id = mysqli_real_escape_string($conn, $_GET['delete_user']);
    mysqli_query($conn, "DELETE FROM savings WHERE user_id = '$u_id'");
    mysqli_query($conn, "DELETE FROM goals WHERE user_id = '$u_id'");
    mysqli_query($conn, "DELETE FROM users WHERE user_id = '$u_id'");
    $script_after_load = "<script>setTimeout(function(){ alert('ลบผู้ใช้เรียบร้อยแล้ว'); window.location='?page=users'; }, 200);</script>";
}

// เปลี่ยนสิทธิ์ผู้ใช้
if (isset($_POST['change_role'])) {
    $u_id = mysqli_real_escape_string($conn, $_POST['user_id']);
    $new_role = mysqli_real_escape_string($conn, $_POST['role']);
    mysqli_query($conn, "UPDATE users SET role = '$new_role' WHERE user_id = '$u_id'");
    $script_after_load = "<script>setTimeout(function(){ alert('อัปเดตสิทธิ์ผู้ใช้เรียบร้อยแล้ว'); window.location='?page=users'; }, 200);</script>";
}

// เพิ่มทรัพยากร (เงินและคะแนน)
if (isset($_POST['add_resources'])) {
    $target_u_id = mysqli_real_escape_string($conn, $_POST['target_user_id']);
    $add_money = (float)$_POST['add_money'];
    $add_points = (int)$_POST['add_points'];

    if ($add_money > 0) {
        mysqli_query($conn, "INSERT INTO savings (user_id, amount) VALUES ('$target_u_id', '$add_money')");
    }
    if ($add_points > 0) {
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS missions_log (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, mission_id INT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
        $mission_key = "admin_bonus_" . time();
        mysqli_query($conn, "INSERT INTO missions (mission_key, mission_name, points, category) VALUES ('$mission_key', 'Admin เพิ่มคะแนนพิเศษ', '$add_points', 'special')");
        $mission_id = mysqli_insert_id($conn);
        mysqli_query($conn, "INSERT INTO missions_log (user_id, mission_id) VALUES ('$target_u_id', '$mission_id')");
    }
    $script_after_load = "<script>setTimeout(function(){ alert('เพิ่มทรัพยากรให้ผู้ใช้เรียบร้อยแล้ว'); window.location='?page=".$page."'; }, 200);</script>";
}

// เพิ่ม/แก้ไข ภารกิจ
if (isset($_POST['save_mission'])) {
    $m_key = mysqli_real_escape_string($conn, $_POST['mission_key']);
    $m_name = mysqli_real_escape_string($conn, $_POST['mission_name']);
    $m_points = (int)$_POST['points'];
    $m_cat = mysqli_real_escape_string($conn, $_POST['category']);

    if ($m_cat == 'checkin') {
        $count_checkin = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM missions WHERE category = 'checkin'"))['total'];
        $valid_keys = ['checkin_day_1', 'checkin_day_2', 'checkin_day_3', 'checkin_day_4', 'checkin_day_5', 'checkin_day_6', 'checkin_day_7'];
        $is_invalid_day = (preg_match('/(วันที่|day|เช็คอิน)\s*([8-9]|[1-9][0-9]+)/i', $m_name) || preg_match('/(day|checkin)_?([8-9]|[1-9][0-9]+)/i', $m_key));

        if ($count_checkin >= 7) {
            $script_after_load = "<script>setTimeout(function(){ alert('ไม่สามารถเพิ่มได้ เนื่องจากมีรายการเช็คอินครบ 7 วันแล้ว'); }, 200);</script>";
        } elseif (!in_array($m_key, $valid_keys) || $is_invalid_day) {
            $script_after_load = "<script>setTimeout(function(){ alert('ไม่สามารถเพิ่มได้ สามารถเพิ่มได้แค่ ถึง checkin วันที่ 7 และคีย์ต้องถูกต้อง (checkin_day_1 ถึง checkin_day_7)'); }, 200);</script>";
        } else {
            mysqli_query($conn, "INSERT INTO missions (mission_key, mission_name, points, category) VALUES ('$m_key', '$m_name', '$m_points', '$m_cat')");
            $script_after_load = "<script>setTimeout(function(){ alert('เพิ่มภารกิจเช็คอินเรียบร้อยแล้ว'); window.location='?page=missions'; }, 200);</script>";
        }
    } else {
        mysqli_query($conn, "INSERT INTO missions (mission_key, mission_name, points, category) VALUES ('$m_key', '$m_name', '$m_points', '$m_cat')");
        $script_after_load = "<script>setTimeout(function(){ alert('เพิ่มภารกิจเรียบร้อยแล้ว'); window.location='?page=missions'; }, 200);</script>";
    }
}

// ลบภารกิจ
if (isset($_GET['delete_mission'])) {
    $m_id = (int)$_GET['delete_mission'];
    mysqli_query($conn, "DELETE FROM missions WHERE id = '$m_id'");
    $script_after_load = "<script>setTimeout(function(){ alert('ลบภารกิจเรียบร้อยแล้ว'); window.location='?page=missions'; }, 200);</script>";
}

// ==========================================
// ส่วนจัดการ: เลเวล และ เหรียญตรา (แบบแยกกัน)
// ==========================================

// 1. บันทึก / อัปเดต เฉพาะเลเวล
if (isset($_POST['save_level_config'])) {
    $l_num = (int)$_POST['level_number'];
    $l_score = (int)$_POST['score_required'];

    $check = mysqli_query($conn, "SELECT * FROM levels WHERE level_number = '$l_num'");
    if (mysqli_num_rows($check) > 0) {
        mysqli_query($conn, "UPDATE levels SET score_required = '$l_score' WHERE level_number = '$l_num'");
        $script_after_load = "<script>setTimeout(function(){ alert('อัปเดตคะแนนสำหรับ เลเวล $l_num เรียบร้อยแล้ว'); window.location='?page=levels'; }, 200);</script>";
    } else {
        mysqli_query($conn, "INSERT INTO levels (level_number, score_required) VALUES ('$l_num', '$l_score')");
        $script_after_load = "<script>setTimeout(function(){ alert('ตั้งค่าเกณฑ์คะแนน เลเวล $l_num ใหม่เรียบร้อยแล้ว'); window.location='?page=levels'; }, 200);</script>";
    }
}

// 2. บันทึก / อัปเดต เฉพาะเหรียญตรา
if (isset($_POST['save_badge'])) {
    $b_name = mysqli_real_escape_string($conn, $_POST['badge_name']);
    $level_id = (int)$_POST['level_id'];
    $b_image = "";

    if (isset($_FILES['badge_image']) && $_FILES['badge_image']['error'] == 0) {
        $target_dir = "badges/"; 
        if (!file_exists($target_dir)) mkdir($target_dir, 0777, true);
        $file_extension = pathinfo($_FILES["badge_image"]["name"], PATHINFO_EXTENSION);
        $new_filename = "badge_lv" . $level_id . "_" . time() . "." . $file_extension;
        $target_file = $target_dir . $new_filename;

        if (move_uploaded_file($_FILES["badge_image"]["tmp_name"], $target_file)) {
            $b_image = $target_file; 
            
            $check_badge = mysqli_query($conn, "SELECT badge_image FROM badges WHERE level_id = '$level_id'");
            if (mysqli_num_rows($check_badge) > 0) {
                $old_data = mysqli_fetch_assoc($check_badge);
                if(file_exists($old_data['badge_image'])) unlink($old_data['badge_image']);
                mysqli_query($conn, "UPDATE badges SET badge_name = '$b_name', badge_image = '$b_image' WHERE level_id = '$level_id'");
                $script_after_load = "<script>setTimeout(function(){ alert('อัปเดตเหรียญตราเรียบร้อยแล้ว'); window.location='?page=badges'; }, 200);</script>";
            } else {
                mysqli_query($conn, "INSERT INTO badges (badge_name, badge_image, level_id) VALUES ('$b_name', '$b_image', '$level_id')");
                $script_after_load = "<script>setTimeout(function(){ alert('เพิ่มเหรียญตรา \'$b_name\' เรียบร้อยแล้ว'); window.location='?page=badges'; }, 200);</script>";
            }
        } else {
            $script_after_load = "<script>setTimeout(function(){ alert('เกิดข้อผิดพลาดในการอัปโหลดรูปภาพเหรียญตรา'); }, 200);</script>";
        }
    } else {
        $script_after_load = "<script>setTimeout(function(){ alert('กรุณาอัปโหลดไฟล์รูปภาพเหรียญตรา'); }, 200);</script>";
    }
}

// 3. ลบเลเวล
if (isset($_GET['delete_level'])) {
    $l_id = (int)$_GET['delete_level'];
    mysqli_query($conn, "DELETE FROM levels WHERE id = '$l_id'");
    $script_after_load = "<script>setTimeout(function(){ alert('ลบการตั้งค่าเลเวลเรียบร้อยแล้ว'); window.location='?page=levels'; }, 200);</script>";
}

// 4. ลบเหรียญตรา
if (isset($_GET['delete_badge'])) {
    $b_id = (int)$_GET['delete_badge'];
    $get_img_sql = mysqli_query($conn, "SELECT badge_image FROM badges WHERE id = '$b_id'");
    if($row = mysqli_fetch_assoc($get_img_sql)){
        if(file_exists($row['badge_image']) && !empty($row['badge_image'])) unlink($row['badge_image']); 
    }
    mysqli_query($conn, "DELETE FROM badges WHERE id = '$b_id'");
    $script_after_load = "<script>setTimeout(function(){ alert('ลบเหรียญตราเรียบร้อยแล้ว'); window.location='?page=badges'; }, 200);</script>";
}

// อัปเดตสถานะการติดต่อ
if (isset($_POST['update_ticket'])) {
    $t_id = (int)$_POST['ticket_id'];
    $t_status = mysqli_real_escape_string($conn, trim($_POST['status']));
    if(mysqli_query($conn, "UPDATE support_tickets SET status = '$t_status' WHERE ticket_id = '$t_id'")){
        $script_after_load = "<script>setTimeout(function(){ alert('อัปเดตสถานะการรายงานเรียบร้อยแล้ว'); window.location='?page=contacts'; }, 200);</script>";
    } else {
        $script_after_load = "<script>setTimeout(function(){ alert('เกิดข้อผิดพลาดในการอัปเดต: " . mysqli_error($conn) . "'); }, 200);</script>";
    }
}

// ลบการติดต่อ
if (isset($_GET['delete_ticket'])) {
    $t_id = (int)$_GET['delete_ticket'];
    mysqli_query($conn, "DELETE FROM support_tickets WHERE ticket_id = '$t_id'");
    $script_after_load = "<script>setTimeout(function(){ alert('ลบข้อความรายงานเรียบร้อยแล้ว'); window.location='?page=contacts'; }, 200);</script>";
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Dashboard - MooJomKep</title>
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="Moo.png">
<style>
    :root { 
        --primary-pink: #ff3399; 
        --light-pink: #fff0f6;
        --dark-pink: #e60073;
        --text-gray: #555;
        --bg-body: #fff5f8;
    }

    body { 
        font-family: 'Kanit', sans-serif; 
        background: var(--bg-body); 
        margin: 0; 
        display: flex; 
        flex-direction: column;
        color: var(--text-gray);
        min-height: 100vh;
    }

    /* Mobile Header */
    .mobile-header {
        display: none; background: white; padding: 15px 20px; align-items: center; justify-content: space-between;
        border-bottom: 2px solid var(--light-pink); position: sticky; top: 0; z-index: 1000; box-shadow: 0 2px 10px rgba(255, 51, 153, 0.05);
    }
    .mobile-header h2 { margin: 0; color: var(--primary-pink); font-size: 1.5rem; font-weight: 600; }
    .hamburger { cursor: pointer; display: flex; flex-direction: column; gap: 5px; }
    .hamburger span { display: block; width: 25px; height: 3px; background: var(--primary-pink); border-radius: 2px; transition: 0.3s; }

    /* Sidebar Overlay */
    .sidebar-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.4); z-index: 1001; opacity: 0; transition: opacity 0.3s; }
    .sidebar-overlay.active { display: block; opacity: 1; }
    
    /* Sidebar */
    .sidebar { 
        width: 260px; background: white; color: var(--text-gray); min-height: 100vh; padding: 20px; 
        box-sizing: border-box; border-right: 2px solid var(--light-pink); position: fixed; height: 100%;
        overflow-y: auto; z-index: 1002; transition: transform 0.3s ease;
    }
    .sidebar h2 { color: var(--primary-pink); text-align: center; margin-bottom: 30px; font-weight: 600; letter-spacing: 1px; }
    .sidebar-menu { list-style: none; padding: 0; }
    .sidebar-menu li { margin-bottom: 5px; }
    .sidebar-menu li a { padding: 12px 15px; color: var(--text-gray); text-decoration: none; display: block; border-radius: 10px; transition: 0.3s; font-weight: 400; }
    .sidebar-menu li a:hover { background: var(--light-pink); color: var(--primary-pink); padding-left: 20px; }
    .sidebar-menu li.active a { background: var(--primary-pink); color: white; }

    /* Main Content */
    .main-content { flex: 1; padding: 40px; margin-left: 260px; transition: margin-left 0.3s; }
    .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; }
    .header h1 { margin: 0; font-size: 1.8rem; color: var(--primary-pink); font-weight: 600; }
    
    /* Stats Grid */
    .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 25px; margin-bottom: 40px; }
    .stat-card { background: white; padding: 25px; border-radius: 20px; box-shadow: 0 10px 20px rgba(255, 51, 153, 0.05); text-align: center; border: 1px solid var(--light-pink); transition: transform 0.3s; }
    .stat-card:hover { transform: translateY(-5px); }
    .stat-card h3 { margin: 0; color: #999; font-size: 0.95rem; font-weight: 400; }
    .stat-card .value { font-size: 2.2rem; font-weight: 600; color: var(--primary-pink); margin: 10px 0; }
    .stat-card small { color: #bbb; }

    /* Layout Grid */
    .admin-grid { display: flex; gap: 20px; align-items: flex-start; flex-wrap: wrap; }
    .admin-form-col { width: 350px; flex-shrink: 0; }
    .admin-table-col { flex: 1; min-width: 0; display: flex; flex-direction: column;}

    /* Table Section */
    .table-card { background: white; border-radius: 20px; padding: 25px; box-shadow: 0 10px 25px rgba(255, 51, 153, 0.05); border: 1px solid var(--light-pink); margin-bottom: 30px;}
    .table-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
    .table-header h3 { margin: 0; color: var(--text-gray); font-weight: 500; }
    
    .table-responsive { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; border-radius: 8px; }
    table { width: 100%; border-collapse: collapse; min-width: 600px; }
    table th { text-align: left; padding: 15px; border-bottom: 2px solid var(--light-pink); color: var(--primary-pink); font-weight: 500; white-space: nowrap; }
    table td { padding: 15px; border-bottom: 1px solid #fff0f6; vertical-align: middle; }
    
    /* Buttons */
    .btn-action { padding: 8px 15px; border-radius: 8px; text-decoration: none; font-size: 0.9rem; cursor: pointer; border: none; font-family: 'Kanit'; transition: 0.2s; white-space: nowrap; display: inline-block;}
    .btn-primary { background: var(--primary-pink); color: white; }
    .btn-primary:hover { background: var(--dark-pink); }
    .btn-delete { background: #ffe6e6; color: #ff4d4d; }
    .btn-delete:hover { background: #ffcccc; }
    .btn-edit { background: #e6f7ff; color: #0080ff; }
    .btn-edit:hover { background: #cceeff; }
    .btn-detail { background: #e6f7ff; color: #0080ff; padding: 8px 15px; border-radius: 8px; border: none; cursor: pointer; font-size: 0.85rem; font-family: 'Kanit'; }
    .btn-detail:hover { background: #cceeff; }

    .role-badge { padding: 5px 12px; border-radius: 20px; font-size: 0.8rem; background: #f0f0f0; font-weight: 500; white-space: nowrap;}
    .role-admin { background: var(--primary-pink); color: white; }

    /* Forms */
    .form-control { width: 100%; padding: 10px; border-radius: 8px; border: 1px solid #ddd; font-family: 'Kanit'; box-sizing: border-box; margin-bottom: 15px;}
    .form-group label { display: block; margin-bottom: 8px; font-weight: 500; color: #555; }
    input[type="file"].form-control { background: #fdfdfd; padding: 8px; cursor: pointer;}

    /* Filter & Pagination */
    .filter-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; flex-wrap: wrap; gap: 10px; }
    .filter-toggle { display: inline-flex; align-items: center; gap: 8px; background: var(--light-pink); color: var(--primary-pink); padding: 8px 15px; border-radius: 30px; font-weight: 500; cursor: pointer; transition: background 0.2s; user-select: none;}
    .filter-toggle:hover { background: #ffd9ec; }
    #filterDropdown { background: #fff; border: 1px solid var(--light-pink); box-shadow: 0 10px 30px rgba(0,0,0,0.1); border-radius: 12px; padding: 20px; position: absolute; right: 0; top: 45px; width: 250px; z-index: 10; display: none; }
    #filterDropdown input, #filterDropdown select { border: 1px solid #eee; border-radius: 8px; width: 100%; padding: 8px; box-sizing: border-box; margin-bottom: 10px; font-family: 'Kanit';}
    
    .pagination-container { margin-top: auto; padding-top: 20px; display: flex; flex-direction: column; align-items: center; gap: 10px; border-top: 1px dashed var(--light-pink); }
    .pagination { display: flex; gap: 5px; flex-wrap: wrap; justify-content: center; }
    .pagination a { background: #fff; color: #555; border: 1px solid #ddd; min-width: 35px; height: 35px; border-radius: 8px; font-weight: 500; display: inline-flex; align-items: center; justify-content: center; text-decoration: none; transition: 0.2s; font-size: 0.9rem;}
    .pagination a.current { background: var(--primary-pink); color: #fff; border-color: var(--primary-pink); box-shadow: 0 4px 10px rgba(255, 51, 153, 0.3); }
    .pagination a:hover:not(.current):not(.disabled) { background: #f0f0f0; }
    .pagination a.disabled { cursor: not-allowed; opacity: 0.5; pointer-events: none; background: #fafafa;}
    .page-info { text-align: center; font-size: 0.85rem; color: #888; font-weight: 500; margin-top: 5px;}

    /* ====================================================
       ส่วนสีสำหรับสถานะ และ Popup Modal
       ==================================================== */
    .status-pending { background-color: #ffffff !important; color: #333 !important; }
    .status-checking { background-color: #fff3cd !important; color: #856404 !important; }
    .status-resolved { background-color: #d4edda !important; color: #155724 !important; }

    .modal { display: none; position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); overflow: auto; }
    .modal-content { 
        background-color: #fff; margin: 10% auto; padding: 25px; border-radius: 20px; 
        width: 90%; max-width: 600px; box-shadow: 0 5px 25px rgba(0,0,0,0.3); position: relative;
        word-wrap: break-word; overflow-wrap: break-word; word-break: break-word;
    }
    .close-modal { position: absolute; right: 20px; top: 15px; font-size: 24px; cursor: pointer; color: #aaa; }
    .close-modal:hover { color: #555; }

    /* Scrollbar */
    ::-webkit-scrollbar { width: 8px; height: 8px;}
    ::-webkit-scrollbar-track { background: var(--bg-body); }
    ::-webkit-scrollbar-thumb { background: #ffcce6; border-radius: 10px; }
    ::-webkit-scrollbar-thumb:hover { background: #ffb3d9; }

    @media(max-width: 992px) {
        .admin-grid { flex-direction: column; }
        .admin-form-col { width: 100%; }
    }

    @media(max-width: 768px) {
        .mobile-header { display: flex; z-index: 1000; }
        .sidebar-overlay { z-index: 1001; }
        .sidebar { transform: translateX(-100%); z-index: 1002; padding-top: 30px; }
        .sidebar.active { transform: translateX(0); box-shadow: 5px 0 15px rgba(0,0,0,0.1); }
        .sidebar .sidebar-title-desktop { display: none; }
        
        .main-content { margin-left: 0; padding: 20px; display: flex; flex-direction: column;}
        .header { flex-direction: column; align-items: flex-start; gap: 10px; margin-bottom: 20px; }
        .header h1 { font-size: 1.5rem; }
        .stats-grid { grid-template-columns: repeat(2, 1fr); gap: 15px; }
        .stat-card { padding: 15px; }
        .stat-card .value { font-size: 1.8rem; }
        
        .table-card { padding: 15px; }
        form[style*="display:flex"] { flex-direction: column; align-items: stretch; }
        select.form-control { width: 100% !important; margin-bottom: 10px !important;}
        #filterDropdown { right: 0; left: 0; width: auto; }
    }
</style>
</head>
<body>

<div class="mobile-header">
    <h2>MooJomKep</h2>
    <div class="hamburger" onclick="toggleSidebar()">
        <span></span><span></span><span></span>
    </div>
</div>
<div class="sidebar-overlay" onclick="toggleSidebar()"></div>

<div class="sidebar">
    <h2 class="sidebar-title-desktop">MooJomKep</h2>
    <ul class="sidebar-menu">
        <li class="<?php echo $page == 'dashboard' ? 'active' : ''; ?>"><a href="?page=dashboard">📊 แดชบอร์ดภาพรวม</a></li>
        <li class="<?php echo $page == 'users' ? 'active' : ''; ?>"><a href="?page=users">👥 จัดการสมาชิก</a></li>
        <li class="<?php echo $page == 'missions' ? 'active' : ''; ?>"><a href="?page=missions">🎁 จัดการภารกิจ</a></li>
        <li class="<?php echo $page == 'levels' ? 'active' : ''; ?>"><a href="?page=levels">⭐ จัดการระบบเลเวล</a></li>
        <li class="<?php echo $page == 'badges' ? 'active' : ''; ?>"><a href="?page=badges">🏅 จัดการระบบเหรียญตรา</a></li>
        <li class="<?php echo $page == 'contacts' ? 'active' : ''; ?>"><a href="?page=contacts">📩 ติดต่อ & รายงานปัญหา</a></li>
        <hr style="border: 0; border-top: 1px solid var(--light-pink); margin: 15px 0;">
        <li><a href="หน้าแรก.php">🏠 กลับหน้าเว็บไซต์</a></li>
        <li><a href="ออกจากระบบ.php" style="color: #ff4d4d;">🚪 ออกจากระบบ</a></li>
    </ul>
</div>

<div class="main-content">
    <div class="header">
        <h1>
            <?php 
                if($page == 'dashboard') echo "แดชบอร์ดแอดมิน";
                elseif($page == 'users') echo "จัดการสมาชิกระบบ";
                elseif($page == 'missions') echo "จัดการภารกิจ (Missions)";
                elseif($page == 'levels') echo "จัดการระบบเลเวล";
                elseif($page == 'badges') echo "จัดการระบบเหรียญตรา";
                elseif($page == 'contacts') echo "ติดต่อสอบถาม & รายงานปัญหา";
            ?>
        </h1>
        <div>ยินดีต้อนรับคุณ <strong><?php echo $admin_username; ?></strong></div>
    </div>

    <?php 
    // ==========================================
    // 1. DASHBOARD PAGE
    // ==========================================
    if ($page == 'dashboard'): 
        // สมาชิกทั้งหมด
        $total_users = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM users"))['count'];
        
        // ยอดเงินออมรวมทั้งหมด
        $sql_total_savings = "SELECT SUM(amount) as total FROM savings";
        $total_savings = mysqli_fetch_assoc(mysqli_query($conn, $sql_total_savings))['total'] ?? 0;
        
        // --- คำนวณคะแนนรวมทั้งหมดในระบบ (ภารกิจ + เงินออม) ---
        // 1. รวมคะแนนจากภารกิจของทุกคน
        $total_points_query = mysqli_query($conn, "SELECT SUM(m.points) as total_pts FROM missions_log l JOIN missions m ON l.mission_id = m.id");
        $mission_pts = $total_points_query ? (int)(mysqli_fetch_assoc($total_points_query)['total_pts'] ?? 0) : 0;
        
        // 2. รวมคะแนนจากเป้าหมายเงินออมที่สำเร็จของทุกคน (หาร 10 ตามสูตรของระบบผู้เล่น)
        $total_goal_query = mysqli_query($conn, "SELECT SUM(goal_price) as total_amount FROM goals WHERE status = 'ยืนยันแล้ว'");
        $goal_amount = $total_goal_query ? (float)(mysqli_fetch_assoc($total_goal_query)['total_amount'] ?? 0) : 0;
        $money_pts = floor($goal_amount / 10);

        // 3. นำคะแนนทั้งสองส่วนมาบวกกัน
        $total_points = $mission_pts + $money_pts;
        
        // ปัญหาแจ้งรอแก้ไข
        $pending_contacts = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM support_tickets WHERE status = 'pending'"))['count'] ?? 0;
        
        // Pagination
        $limit_dash = 10; 
        $current_p_dash = isset($_GET['p']) ? max(1, (int)$_GET['p']) : 1;
        $offset_dash = ($current_p_dash - 1) * $limit_dash;

        $total_query_dash = mysqli_query($conn, "SELECT COUNT(*) as total FROM users");
        $total_users_dash_list = mysqli_fetch_assoc($total_query_dash)['total'];
        $total_pages_dash = ceil($total_users_dash_list / $limit_dash);

        $users_list = mysqli_query($conn, "SELECT user_id, username, email, created_at, role FROM users ORDER BY created_at DESC LIMIT $offset_dash, $limit_dash");
    ?>
        <div class="stats-grid">
            <div class="stat-card">
                <h3>สมาชิกทั้งหมด</h3>
                <div class="value"><?php echo number_format($total_users); ?></div>
                <small>คน</small>
            </div>
            <div class="stat-card">
                <h3>ยอดเงินออมรวมทั้งหมด</h3>
                <div class="value"><?php echo number_format($total_savings, 2); ?></div>
                <small>บาท</small>
            </div>
            <div class="stat-card">
                <h3>คะแนนรวมทั้งหมด</h3>
                <div class="value"><?php echo number_format($total_points); ?></div>
                <small>คะแนน</small>
            </div>
            <div class="stat-card">
                <h3>ปัญหาแจ้งรอแก้ไข</h3>
                <div class="value" style="color: #ffaa00;"><?php echo number_format($pending_contacts); ?></div>
                <small>รายการ</small>
            </div>
        </div>

        <div class="table-card">
            <div class="filter-bar">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <h3 style="margin:0;">รายชื่อสมาชิกในระบบ</h3>
                    <a href="?page=users" class="btn-action btn-primary" style="font-size: 0.8rem; padding: 5px 10px;">จัดการแบบเต็ม</a>
                </div>
                <div style="position:relative;">
                    <div id="filterToggleDash" class="filter-toggle" onclick="toggleFilter('filterDropdownDash')">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 24 24" width="20" height="20"><path d="M10 18h4v-2h-4v2zm-7-8v2h18v-2H3zm3-6v2h12V4H6z"/></svg><span>กรองข้อมูล</span>
                    </div>
                    <div id="filterDropdownDash" style="display:none; position:absolute; right:0; top:45px; background:#fff; border:1px solid var(--light-pink); box-shadow:0 10px 30px rgba(0,0,0,0.1); border-radius:12px; padding:20px; width:250px; z-index:10;">
                        <label style="font-size:0.9rem; font-weight:600; color:var(--primary-pink); display:block; margin-bottom:5px;">ค้นหาชื่อผู้ใช้ / อีเมล</label>
                        <input type="text" id="s_dash" class="form-control" placeholder="ระบุคำค้นหา...">
                        <div style="display:flex; justify-content:flex-end; margin-top: 5px;">
                            <button type="button" id="reset_dash" style="background:#ff6699;color:#fff;border:none;padding:5px 15px;border-radius:20px;cursor:pointer;font-size:0.85rem;">Reset</button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="table-responsive">
                <table id="table_dash">
                    <thead>
                        <tr><th>ID</th><th>ชื่อผู้ใช้</th><th>อีเมล</th><th>วันที่สมัคร</th><th>สิทธิ์</th></tr>
                    </thead>
                    <tbody>
                        <?php while($user = mysqli_fetch_assoc($users_list)): ?>
                        <tr>
                            <td>#<?php echo $user['user_id']; ?></td>
                            <td><strong><?php echo $user['username']; ?></strong></td>
                            <td><?php echo $user['email']; ?></td>
                            <td><?php echo date('d/m/Y', strtotime($user['created_at'])); ?></td>
                            <td>
                                <span class="role-badge <?php echo ($user['role'] == 'admin') ? 'role-admin' : ''; ?>">
                                    <?php echo strtoupper($user['role']); ?>
                                </span>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                        <?php if(mysqli_num_rows($users_list) == 0): ?>
                            <tr class="php-empty-row"><td colspan='5' style='text-align:center;'>ไม่พบข้อมูลสมาชิก</td></tr>
                        <?php endif; ?>
                        <tr id="empty_dash" style="display:none;"><td colspan="5" style="text-align:center;">ไม่พบข้อมูล</td></tr>
                    </tbody>
                </table>
            </div>

            <?php if ($total_pages_dash > 1): ?>
            <div class="pagination-container">
                <div class="pagination">
                    <?php 
                    $maxVisible = 5; $currentGroup = ceil($current_p_dash / $maxVisible);
                    $startPage = ($currentGroup - 1) * $maxVisible + 1; $endPage = min($total_pages_dash, $startPage + $maxVisible - 1);
                    ?>
                    <a href="?page=dashboard&p=1" class="<?php echo $current_p_dash == 1 ? 'disabled' : ''; ?>">«</a>
                    <a href="?page=dashboard&p=<?php echo max(1, $current_p_dash - 1); ?>" class="<?php echo $current_p_dash == 1 ? 'disabled' : ''; ?>">‹</a>
                    <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                        <a href="?page=dashboard&p=<?php echo $i; ?>" class="<?php echo $current_p_dash == $i ? 'current' : ''; ?>"><?php echo $i; ?></a>
                    <?php endfor; ?>
                    <a href="?page=dashboard&p=<?php echo min($total_pages_dash, $current_p_dash + 1); ?>" class="<?php echo $current_p_dash == $total_pages_dash ? 'disabled' : ''; ?>">›</a>
                    <a href="?page=dashboard&p=<?php echo $total_pages_dash; ?>" class="<?php echo $current_p_dash == $total_pages_dash ? 'disabled' : ''; ?>">»</a>
                </div>
                <div class="page-info">หน้า <?php echo $current_p_dash; ?> จาก <?php echo max(1, $total_pages_dash); ?> หน้า (ทั้งหมด <?php echo $total_users_dash_list; ?> รายการ)</div>
            </div>
            <?php endif; ?>
        </div>

    <?php 
    // ==========================================
    // 2. USERS MANAGEMENT PAGE
    // ==========================================
    elseif ($page == 'users'): 
        $limit_u = 15; 
        $current_p_u = isset($_GET['p']) ? max(1, (int)$_GET['p']) : 1;
        $offset_u = ($current_p_u - 1) * $limit_u;

        $total_query_u = mysqli_query($conn, "SELECT COUNT(*) as total FROM users");
        $total_items_u = mysqli_fetch_assoc($total_query_u)['total'];
        $total_pages_u = ceil($total_items_u / $limit_u);

        $all_users = mysqli_query($conn, "SELECT user_id, username, email, created_at, role FROM users ORDER BY user_id DESC LIMIT $offset_u, $limit_u");
    ?>
        <div class="table-card" style="width: 100%;">
            <div class="filter-bar">
                <h3 style="margin:0;">รายชื่อสมาชิกทั้งหมด</h3>
                <div style="position:relative;">
                    <div id="filterToggleUsers" class="filter-toggle" onclick="toggleFilter('filterDropdownUsers')">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 24 24" width="20" height="20"><path d="M10 18h4v-2h-4v2zm-7-8v2h18v-2H3zm3-6v2h12V4H6z"/></svg><span>กรองข้อมูล</span>
                    </div>
                    <div id="filterDropdownUsers" style="display:none; position:absolute; right:0; top:45px; background:#fff; border:1px solid var(--light-pink); box-shadow:0 10px 30px rgba(0,0,0,0.1); border-radius:12px; padding:20px; width:250px; z-index:10;">
                        <label style="font-size:0.9rem; font-weight:600; color:var(--primary-pink); display:block; margin-bottom:5px;">ค้นหาชื่อผู้ใช้ / อีเมล</label>
                        <input type="text" id="s_user" class="form-control" placeholder="ค้นหา...">
                        <label style="font-size:0.9rem; font-weight:600; color:var(--primary-pink); display:block; margin-bottom:5px; margin-top:10px;">สิทธิ์ใช้งาน</label>
                        <select id="s_role" class="form-control">
                            <option value="">ทั้งหมด</option>
                            <option value="user">User</option>
                            <option value="admin">Admin</option>
                        </select>
                        <div style="display:flex; justify-content:flex-end; margin-top: 5px;">
                            <button type="button" id="reset_users" style="background:#ff6699;color:#fff;border:none;padding:5px 15px;border-radius:20px;cursor:pointer;font-size:0.85rem;">Reset</button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="table-responsive">
                <table id="table_users">
                    <thead>
                        <tr><th>ID</th><th>ชื่อผู้ใช้</th><th>อีเมล</th><th>สิทธิ์ใช้งาน</th><th>การจัดการ</th></tr>
                    </thead>
                    <tbody>
                        <?php while($user = mysqli_fetch_assoc($all_users)): ?>
                        <tr>
                            <td>#<?php echo $user['user_id']; ?></td>
                            <td><strong><?php echo $user['username']; ?></strong></td>
                            <td><?php echo $user['email']; ?></td>
                            <td>
                                <form method="POST" action="?page=users" style="display:flex; gap:10px; align-items:center;">
                                    <input type="hidden" name="user_id" value="<?php echo $user['user_id']; ?>">
                                    <select name="role" class="form-control" style="margin-bottom:0; width:auto; padding:5px;">
                                        <option value="user" <?php echo ($user['role'] == 'user') ? 'selected' : ''; ?>>User</option>
                                        <option value="admin" <?php echo ($user['role'] == 'admin') ? 'selected' : ''; ?>>Admin</option>
                                    </select>
                                    <button type="submit" name="change_role" class="btn-action btn-edit">อัปเดต</button>
                                </form>
                            </td>
                            <td>
                                <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                                    <button type="button" class="btn-action btn-detail" onclick="showResourceModal('<?php echo $user['user_id']; ?>', '<?php echo htmlspecialchars($user['username'], ENT_QUOTES); ?>')">เพิ่มเติม</button>
                                    
                                    <?php if($user['user_id'] != $_SESSION['user_id']): ?>
                                        <a href="?page=users&delete_user=<?php echo $user['user_id']; ?>" 
                                           class="btn-action btn-delete" 
                                           onclick="return confirm('ยืนยันการลบผู้ใช้นี้? ข้อมูลทั้งหมดของผู้ใช้จะหายไปถาวร')">ลบข้อมูล</a>
                                    <?php else: ?>
                                        <span style="font-size: 0.8rem; color: #ccc;">(บัญชีปัจจุบัน)</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                        <?php if(mysqli_num_rows($all_users) == 0): ?>
                            <tr class="php-empty-row"><td colspan='5' style='text-align:center;'>ไม่พบข้อมูลสมาชิก</td></tr>
                        <?php endif; ?>
                        <tr id="empty_users" style="display:none;"><td colspan="5" style="text-align:center;">ไม่พบข้อมูล</td></tr>
                    </tbody>
                </table>
            </div>

            <?php if ($total_pages_u > 1): ?>
            <div class="pagination-container">
                <div class="pagination">
                    <?php 
                    $maxVisible = 5; $currentGroup = ceil($current_p_u / $maxVisible);
                    $startPage = ($currentGroup - 1) * $maxVisible + 1; $endPage = min($total_pages_u, $startPage + $maxVisible - 1);
                    ?>
                    <a href="?page=users&p=1" class="<?php echo $current_p_u == 1 ? 'disabled' : ''; ?>">«</a>
                    <a href="?page=users&p=<?php echo max(1, $current_p_u - 1); ?>" class="<?php echo $current_p_u == 1 ? 'disabled' : ''; ?>">‹</a>
                    <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                        <a href="?page=users&p=<?php echo $i; ?>" class="<?php echo $current_p_u == $i ? 'current' : ''; ?>"><?php echo $i; ?></a>
                    <?php endfor; ?>
                    <a href="?page=users&p=<?php echo min($total_pages_u, $current_p_u + 1); ?>" class="<?php echo $current_p_u == $total_pages_u ? 'disabled' : ''; ?>">›</a>
                    <a href="?page=users&p=<?php echo $total_pages_u; ?>" class="<?php echo $current_p_u == $total_pages_u ? 'disabled' : ''; ?>">»</a>
                </div>
                <div class="page-info">หน้า <?php echo $current_p_u; ?> จาก <?php echo max(1, $total_pages_u); ?> หน้า (ทั้งหมด <?php echo $total_items_u; ?> รายการ)</div>
            </div>
            <?php endif; ?>
        </div>

    <?php 
    // ==========================================
    // 3. MISSIONS MANAGEMENT PAGE
    // ==========================================
    elseif ($page == 'missions'): 
        $limit = 15; 
        $current_p = isset($_GET['p']) ? max(1, (int)$_GET['p']) : 1;
        $offset = ($current_p - 1) * $limit;

        $total_query = mysqli_query($conn, "SELECT COUNT(*) as total FROM missions");
        $total_missions = mysqli_fetch_assoc($total_query)['total'];
        $total_pages = ceil($total_missions / $limit);

        $all_missions = mysqli_query($conn, "SELECT * FROM missions ORDER BY id DESC LIMIT $offset, $limit");
    ?>
        <div class="admin-grid">
            <div class="table-card admin-form-col">
                <h3>เพิ่มภารกิจใหม่</h3>
                <form method="POST" action="?page=missions">
                    <div class="form-group">
                        <label>คีย์ภารกิจ (ภาษาอังกฤษ/ตัวเลข)</label>
                        <input type="text" name="mission_key" class="form-control" placeholder="เช่น daily_login" required>
                    </div>
                    <div class="form-group">
                        <label>ชื่อภารกิจ (แสดงผล)</label>
                        <input type="text" name="mission_name" class="form-control" placeholder="เช่น เข้าสู่ระบบรายวัน" required>
                    </div>
                    <div class="form-group">
                        <label>คะแนน (Points)</label>
                        <input type="number" name="points" class="form-control" placeholder="เช่น 10" required>
                    </div>
                    <div class="form-group">
                        <label>หมวดหมู่</label>
                        <select name="category" class="form-control">
                            <option value="daily">รายวัน (Daily)</option>
                            <option value="weekly">รายสัปดาห์ (Weekly)</option>
                            <option value="checkin">เช็คอิน (Check-in)</option>
                        </select>
                    </div>
                    <button type="submit" name="save_mission" class="btn-action btn-primary" style="width:100%;">บันทึกภารกิจ</button>
                </form>
            </div>

            <div class="table-card admin-table-col">
                <div class="filter-bar">
                    <h3 style="margin:0;">รายการภารกิจในระบบ</h3>
                    <div style="position:relative;">
                        <div id="filterToggleMissions" class="filter-toggle" onclick="toggleFilter('filterDropdownMissions')">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 24 24" width="20" height="20"><path d="M10 18h4v-2h-4v2zm-7-8v2h18v-2H3zm3-6v2h12V4H6z"/></svg><span>กรองข้อมูล</span>
                        </div>
                        <div id="filterDropdownMissions" style="display:none; position:absolute; right:0; top:45px; background:#fff; border:1px solid var(--light-pink); box-shadow:0 10px 30px rgba(0,0,0,0.1); border-radius:12px; padding:20px; width:250px; z-index:10;">
                            <label style="font-size:0.9rem; font-weight:600; color:var(--primary-pink); display:block; margin-bottom:5px;">ชื่อภารกิจ / คีย์</label>
                            <input type="text" id="s_name_mission" class="form-control" placeholder="ค้นหาชื่อหรือคีย์ภารกิจ">
                            <label style="font-size:0.9rem; font-weight:600; color:var(--primary-pink); display:block; margin-bottom:5px; margin-top:10px;">หมวดหมู่</label>
                            <select id="s_cat_mission" class="form-control">
                                <option value="">ทั้งหมด</option>
                                <option value="daily">รายวัน (Daily)</option>
                                <option value="weekly">รายสัปดาห์ (Weekly)</option>
                                <option value="checkin">เช็คอิน (Check-in)</option>
                            </select>
                            <div style="display:flex; justify-content:flex-end; margin-top: 5px;">
                                <button type="button" id="reset_missions" style="background:#ff6699;color:#fff;border:none;padding:5px 15px;border-radius:20px;cursor:pointer;font-size:0.85rem;">Reset</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table id="table_missions">
                        <thead><tr><th>หมวดหมู่</th><th>คีย์อ้างอิง</th><th>ชื่อภารกิจ</th><th>คะแนน</th><th>จัดการ</th></tr></thead>
                        <tbody>
                            <?php while($m = mysqli_fetch_assoc($all_missions)): ?>
                            <tr>
                                <td><span class="role-badge"><?php echo strtoupper($m['category']); ?></span></td>
                                <td><?php echo $m['mission_key']; ?></td>
                                <td><?php echo $m['mission_name']; ?></td>
                                <td><strong style="color:var(--primary-pink);"><?php echo $m['points']; ?> Pts</strong></td>
                                <td><a href="?page=missions&p=<?php echo $current_p; ?>&delete_mission=<?php echo $m['id']; ?>" class="btn-action btn-delete" onclick="return confirm('ยืนยันการลบ?')">ลบ</a></td>
                            </tr>
                            <?php endwhile; ?>
                            <?php if(mysqli_num_rows($all_missions) == 0): ?>
                                <tr class="php-empty-row"><td colspan='5' style='text-align:center;'>ไม่พบข้อมูลภารกิจ</td></tr>
                            <?php endif; ?>
                            <tr id="empty_missions" style="display:none;"><td colspan="5" style="text-align:center;">ไม่พบข้อมูล</td></tr>
                        </tbody>
                    </table>
                </div>

                <?php if ($total_pages > 1): ?>
                <div class="pagination-container">
                    <div class="pagination">
                        <?php 
                        $maxVisible = 5; $currentGroup = ceil($current_p / $maxVisible);
                        $startPage = ($currentGroup - 1) * $maxVisible + 1; $endPage = min($total_pages, $startPage + $maxVisible - 1);
                        ?>
                        <a href="?page=missions&p=1" class="<?php echo $current_p == 1 ? 'disabled' : ''; ?>">«</a>
                        <a href="?page=missions&p=<?php echo max(1, $current_p - 1); ?>" class="<?php echo $current_p == 1 ? 'disabled' : ''; ?>">‹</a>
                        <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                            <a href="?page=missions&p=<?php echo $i; ?>" class="<?php echo $current_p == $i ? 'current' : ''; ?>"><?php echo $i; ?></a>
                        <?php endfor; ?>
                        <a href="?page=missions&p=<?php echo min($total_pages, $current_p + 1); ?>" class="<?php echo $current_p == $total_pages ? 'disabled' : ''; ?>">›</a>
                        <a href="?page=missions&p=<?php echo $total_pages; ?>" class="<?php echo $current_p == $total_pages ? 'disabled' : ''; ?>">»</a>
                    </div>
                    <div class="page-info">หน้า <?php echo $current_p; ?> จาก <?php echo max(1, $total_pages); ?> หน้า (ทั้งหมด <?php echo $total_missions; ?> รายการ)</div>
                </div>
                <?php endif; ?>
            </div>
        </div>

    <?php 
    // ==========================================
    // 4.1 LEVELS MANAGEMENT PAGE
    // ==========================================
    elseif ($page == 'levels'): 
        $limit = 15; 
        $current_p = isset($_GET['p']) ? max(1, (int)$_GET['p']) : 1;
        $offset = ($current_p - 1) * $limit;

        $total_query = mysqli_query($conn, "SELECT COUNT(*) as total FROM levels");
        $total_levels = mysqli_fetch_assoc($total_query)['total'];
        $total_pages = ceil($total_levels / $limit);

        $all_data = mysqli_query($conn, "SELECT * FROM levels ORDER BY id DESC LIMIT $offset, $limit");
    ?>
        <div class="admin-grid">
            <div class="table-card admin-form-col">
                <h3 style="margin-top: 0;">จัดการเกณฑ์เลเวล</h3>
                <form method="POST" action="?page=levels">
                    <div class="form-group">
                        <label>ตัวเลขเลเวล (Level)</label>
                        <input type="number" name="level_number" class="form-control" placeholder="เช่น 1, 5, 10" required>
                    </div>
                    <div class="form-group">
                        <label>คะแนนสะสมที่ต้องทำให้ถึง</label>
                        <input type="number" name="score_required" class="form-control" placeholder="เช่น 3000" required>
                    </div>
                    <button type="submit" name="save_level_config" class="btn-action btn-primary" style="width:100%;">บันทึกข้อมูลเลเวล</button>
                </form>
            </div>

            <div class="table-card admin-table-col">
                <div class="filter-bar">
                    <h3 style="margin:0;">ข้อมูลเลเวลในระบบ</h3>
                    <div style="position:relative;">
                        <div id="filterToggleLevels" class="filter-toggle" onclick="toggleFilter('filterDropdownLevels')">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 24 24" width="20" height="20"><path d="M10 18h4v-2h-4v2zm-7-8v2h18v-2H3zm3-6v2h12V4H6z"/></svg><span>กรองข้อมูล</span>
                        </div>
                        <div id="filterDropdownLevels" style="display:none; position:absolute; right:0; top:45px; background:#fff; border:1px solid var(--light-pink); box-shadow:0 10px 30px rgba(0,0,0,0.1); border-radius:12px; padding:20px; width:250px; z-index:10;">
                            <label style="font-size:0.9rem; font-weight:600; color:var(--primary-pink); display:block; margin-bottom:5px;">ค้นหาตามเลเวล</label>
                            <input type="number" id="s_level" class="form-control" placeholder="ระบุตัวเลขเลเวล">
                            <div style="display:flex; justify-content:flex-end; margin-top: 5px;">
                                <button type="button" id="reset_levels" style="background:#ff6699;color:#fff;border:none;padding:5px 15px;border-radius:20px;cursor:pointer;font-size:0.85rem;">Reset</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table id="table_levels">
                        <thead>
                            <tr>
                                <th width="30%" style="text-align:center;">Level</th>
                                <th width="50%">คะแนนที่ต้องการ</th>
                                <th width="20%">จัดการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while($l = mysqli_fetch_assoc($all_data)): ?>
                            <tr>
                                <td style="text-align:center;"><strong style="font-size:1.2rem; color:var(--primary-pink);">Lv. <?php echo $l['level_number']; ?></strong></td>
                                <td><?php echo number_format($l['score_required']); ?> Points</td>
                                <td><a href="?page=levels&p=<?php echo $current_p; ?>&delete_level=<?php echo $l['id']; ?>" class="btn-action btn-delete" onclick="return confirm('ยืนยันการลบเลเวลนี้?')">ลบทั้งเลเวล</a></td>
                            </tr>
                            <?php endwhile; ?>
                            <?php if(mysqli_num_rows($all_data) == 0): ?>
                                <tr class="php-empty-row"><td colspan='3' style='text-align:center;'>ยังไม่มีข้อมูลการตั้งค่าเลเวลในระบบ</td></tr>
                            <?php endif; ?>
                            <tr id="empty_levels" style="display:none;"><td colspan="3" style="text-align:center;">ไม่พบข้อมูล</td></tr>
                        </tbody>
                    </table>
                </div>

                <?php if ($total_pages > 1): ?>
                <div class="pagination-container">
                    <div class="pagination">
                        <?php 
                        $maxVisible = 5; $currentGroup = ceil($current_p / $maxVisible);
                        $startPage = ($currentGroup - 1) * $maxVisible + 1; $endPage = min($total_pages, $startPage + $maxVisible - 1);
                        ?>
                        <a href="?page=levels&p=1" class="<?php echo $current_p == 1 ? 'disabled' : ''; ?>">«</a>
                        <a href="?page=levels&p=<?php echo max(1, $current_p - 1); ?>" class="<?php echo $current_p == 1 ? 'disabled' : ''; ?>">‹</a>
                        <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                            <a href="?page=levels&p=<?php echo $i; ?>" class="<?php echo $current_p == $i ? 'current' : ''; ?>"><?php echo $i; ?></a>
                        <?php endfor; ?>
                        <a href="?page=levels&p=<?php echo min($total_pages, $current_p + 1); ?>" class="<?php echo $current_p == $total_pages ? 'disabled' : ''; ?>">›</a>
                        <a href="?page=levels&p=<?php echo $total_pages; ?>" class="<?php echo $current_p == $total_pages ? 'disabled' : ''; ?>">»</a>
                    </div>
                    <div class="page-info">หน้า <?php echo $current_p; ?> จาก <?php echo max(1, $total_pages); ?> หน้า (ทั้งหมด <?php echo $total_levels; ?> รายการ)</div>
                </div>
                <?php endif; ?>
            </div>
        </div>

    <?php 
    // ==========================================
    // 4.2 BADGES MANAGEMENT PAGE
    // ==========================================
    elseif ($page == 'badges'): 
        $limit = 15; 
        $current_p = isset($_GET['p']) ? max(1, (int)$_GET['p']) : 1;
        $offset = ($current_p - 1) * $limit;

        $total_query = mysqli_query($conn, "SELECT COUNT(*) as total FROM badges");
        $total_badges = mysqli_fetch_assoc($total_query)['total'];
        $total_pages = ceil($total_badges / $limit);

        $sql_all = "SELECT b.*, l.level_number FROM badges b LEFT JOIN levels l ON b.level_id = l.id ORDER BY b.id DESC LIMIT $offset, $limit";
        $all_data = mysqli_query($conn, $sql_all);
    ?>
        <div class="admin-grid">
            <div class="table-card admin-form-col">
                <h3 style="margin-top: 0; color: var(--primary-pink);">จัดการเหรียญตรา</h3>
                <form method="POST" action="?page=badges" enctype="multipart/form-data">
                    <div class="form-group">
                        <label>ชื่อเหรียญตรา</label>
                        <input type="text" name="badge_name" class="form-control" placeholder="เช่น หมูออมมือใหม่" required>
                    </div>
                    <div class="form-group">
                        <label>เลเวลที่ต้องถึงจึงจะได้รับ</label>
                        <select name="level_id" class="form-control" required>
                            <option value="">-- กรุณาเลือกเลเวล --</option>
                            <?php
                            $lv_dropdown = mysqli_query($conn, "SELECT id, level_number, score_required FROM levels ORDER BY level_number ASC");
                            while($lv = mysqli_fetch_assoc($lv_dropdown)) {
                                echo "<option value='".$lv['id']."'>เลเวล ".$lv['level_number']." (ใช้ ".$lv['score_required']." คะแนน)</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>อัปโหลดรูปเหรียญตรา</label>
                        <input type="file" name="badge_image" class="form-control" accept="image/*" required>
                    </div>
                    <button type="submit" name="save_badge" class="btn-action btn-primary" style="width:100%;">บันทึกเหรียญตรา</button>
                </form>
            </div>

            <div class="table-card admin-table-col">
                <div class="filter-bar">
                    <h3 style="margin:0;">ข้อมูลเหรียญตราในระบบ</h3>
                    <div style="position:relative;">
                        <div id="filterToggleBadges" class="filter-toggle" onclick="toggleFilter('filterDropdownBadges')">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 24 24" width="20" height="20"><path d="M10 18h4v-2h-4v2zm-7-8v2h18v-2H3zm3-6v2h12V4H6z"/></svg><span>กรองข้อมูล</span>
                        </div>
                        <div id="filterDropdownBadges" style="display:none; position:absolute; right:0; top:45px; background:#fff; border:1px solid var(--light-pink); box-shadow:0 10px 30px rgba(0,0,0,0.1); border-radius:12px; padding:20px; width:250px; z-index:10;">
                            <label style="font-size:0.9rem; font-weight:600; color:var(--primary-pink); display:block; margin-bottom:5px;">ค้นหาชื่อเหรียญ/เลเวล</label>
                            <input type="text" id="s_badge" class="form-control" placeholder="ระบุคำค้นหา">
                            <div style="display:flex; justify-content:flex-end; margin-top: 5px;">
                                <button type="button" id="reset_badges" style="background:#ff6699;color:#fff;border:none;padding:5px 15px;border-radius:20px;cursor:pointer;font-size:0.85rem;">Reset</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table id="table_badges">
                        <thead>
                            <tr>
                                <th width="20%" style="text-align:center;">เป้าหมาย Level</th>
                                <th width="60%">รูปและชื่อเหรียญตรา</th>
                                <th width="20%">จัดการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while($l = mysqli_fetch_assoc($all_data)): ?>
                            <tr>
                                <td style="text-align:center;"><strong style="font-size:1.2rem; color:var(--primary-pink);">Lv. <?php echo $l['level_number']; ?></strong></td>
                                <td>
                                    <?php if(!empty($l['badge_image']) && file_exists($l['badge_image'])): ?>
                                        <div style="display:flex; align-items:center; gap: 15px;">
                                            <img src="<?php echo $l['badge_image']; ?>" style="width: 45px; height: 45px; object-fit: contain; background: #fff0f6; padding: 5px; border-radius: 50%;">
                                            <div>
                                                <strong><?php echo htmlspecialchars($l['badge_name']); ?></strong>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <span style="color:#aaa; font-size: 0.9rem;">- ไม่พบรูปภาพ -</span>
                                    <?php endif; ?>
                                </td>
                                <td><a href="?page=badges&p=<?php echo $current_p; ?>&delete_badge=<?php echo $l['id']; ?>" class="btn-action btn-delete" onclick="return confirm('ยืนยันการลบเหรียญตรานี้?')">ลบเหรียญตรา</a></td>
                            </tr>
                            <?php endwhile; ?>
                            <?php if(mysqli_num_rows($all_data) == 0): ?>
                                <tr class="php-empty-row"><td colspan='3' style='text-align:center;'>ยังไม่มีข้อมูลเหรียญตราในระบบ</td></tr>
                            <?php endif; ?>
                            <tr id="empty_badges" style="display:none;"><td colspan="3" style="text-align:center;">ไม่พบข้อมูล</td></tr>
                        </tbody>
                    </table>
                </div>

                <?php if ($total_pages > 1): ?>
                <div class="pagination-container">
                    <div class="pagination">
                        <?php 
                        $maxVisible = 5; $currentGroup = ceil($current_p / $maxVisible);
                        $startPage = ($currentGroup - 1) * $maxVisible + 1; $endPage = min($total_pages, $startPage + $maxVisible - 1);
                        ?>
                        <a href="?page=badges&p=1" class="<?php echo $current_p == 1 ? 'disabled' : ''; ?>">«</a>
                        <a href="?page=badges&p=<?php echo max(1, $current_p - 1); ?>" class="<?php echo $current_p == 1 ? 'disabled' : ''; ?>">‹</a>
                        <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                            <a href="?page=badges&p=<?php echo $i; ?>" class="<?php echo $current_p == $i ? 'current' : ''; ?>"><?php echo $i; ?></a>
                        <?php endfor; ?>
                        <a href="?page=badges&p=<?php echo min($total_pages, $current_p + 1); ?>" class="<?php echo $current_p == $total_pages ? 'disabled' : ''; ?>">›</a>
                        <a href="?page=badges&p=<?php echo $total_pages; ?>" class="<?php echo $current_p == $total_pages ? 'disabled' : ''; ?>">»</a>
                    </div>
                    <div class="page-info">หน้า <?php echo $current_p; ?> จาก <?php echo max(1, $total_pages); ?> หน้า (ทั้งหมด <?php echo $total_badges; ?> รายการ)</div>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
    <?php 
    // ==========================================
    // 5. CONTACTS & REPORTS MANAGEMENT PAGE
    // ==========================================
    elseif ($page == 'contacts'): 
        $limit = 15; 
        $current_p = isset($_GET['p']) ? max(1, (int)$_GET['p']) : 1;
        $offset = ($current_p - 1) * $limit;

        $total_query = mysqli_query($conn, "SELECT COUNT(*) as total FROM support_tickets c");
        $total_contacts = mysqli_fetch_assoc($total_query)['total'];
        $total_pages = ceil($total_contacts / $limit);

        $sql_contacts = "SELECT c.*, u.username, u.email FROM support_tickets c LEFT JOIN users u ON c.user_id = u.user_id ORDER BY c.created_at DESC LIMIT $offset, $limit";
        $all_contacts = mysqli_query($conn, $sql_contacts);
    ?>
        <div class="admin-grid">
            <div class="table-card admin-table-col" style="width: 100%;">
                
                <div class="filter-bar">
                    <h3 style="margin:0;">ข้อมูลติดต่อ & รายงานปัญหาจากผู้ใช้งาน</h3>
                    <div style="position:relative;">
                        <div id="filterToggleContacts" class="filter-toggle" onclick="toggleFilter('filterDropdownContacts')">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 24 24" width="20" height="20"><path d="M10 18h4v-2h-4v2zm-7-8v2h18v-2H3zm3-6v2h12V4H6z"/></svg><span>กรองข้อมูล</span>
                        </div>
                        <div id="filterDropdownContacts" style="display:none; position:absolute; right:0; top:45px; background:#fff; border:1px solid var(--light-pink); box-shadow:0 10px 30px rgba(0,0,0,0.1); border-radius:12px; padding:20px; width:250px; z-index:10;">
                            <label style="font-size:0.9rem; font-weight:600; color:var(--primary-pink); display:block; margin-bottom:5px;">คำค้นหา (หัวข้อ/ข้อความ)</label>
                            <input type="text" id="s_topic_contact" class="form-control" placeholder="ค้นหาปัญหา...">
                            <label style="font-size:0.9rem; font-weight:600; color:var(--primary-pink); display:block; margin-bottom:5px; margin-top:10px;">สถานะ</label>
                            <select id="s_status_contact" class="form-control">
                                <option value="">ทั้งหมด</option>
                                <option value="pending">รอดำเนินการ</option>
                                <option value="checking">กำลังตรวจสอบ</option>
                                <option value="resolved">แก้ไขแล้ว</option>
                            </select>
                            <div style="display:flex; justify-content:flex-end; margin-top: 5px;">
                                <button type="button" id="reset_contacts" style="background:#ff6699;color:#fff;border:none;padding:5px 15px;border-radius:20px;cursor:pointer;font-size:0.85rem;">Reset</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table id="table_contacts">
                        <thead>
                            <tr>
                                <th>วันที่แจ้ง</th>
                                <th>ผู้ส่ง (Email)</th>
                                <th>หมวดหมู่</th>
                                <th>หัวข้อ</th>
                                <th style="text-align: center;">รายละเอียด</th>
                                <th>สถานะ</th>
                                <th>การจัดการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while($c = mysqli_fetch_assoc($all_contacts)): 
                                $c_status = strtolower(trim($c['status'])); 
                                $status_class = ($c_status == 'pending') ? 'status-pending' : (($c_status == 'checking') ? 'status-checking' : 'status-resolved');
                                
                                $clean_subject = htmlspecialchars($c['subject'], ENT_QUOTES);
                                $clean_message = nl2br(htmlspecialchars($c['message'], ENT_QUOTES));
                                $clean_message = str_replace(array("\r", "\n"), '', $clean_message);
                                $clean_message = addslashes($clean_message);
                            ?>
                            <tr>
                                <td style="color:#777; font-size:0.9rem;"><?php echo date('d/m/Y H:i', strtotime($c['created_at'])); ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($c['username']); ?></strong><br>
                                    <span style="font-size: 0.8rem; color: #888;"><?php echo htmlspecialchars($c['email']); ?></span>
                                </td>
                                <td><span style="background: #eee; padding: 4px 10px; border-radius: 15px; font-size: 0.85rem;"><?php echo htmlspecialchars($c['category']); ?></span></td>
                                <td><strong style="color:var(--text-gray);"><?php echo htmlspecialchars($c['subject']); ?></strong></td>
                                
                                <td style="text-align: center;">
                                    <button type="button" class="btn-action btn-detail" onclick="showModal('<?php echo $clean_subject; ?>', '<?php echo $clean_message; ?>')">ดูรายละเอียด</button>
                                </td>

                                <td style="min-width: 160px;">
                                    <form method="POST" action="?page=contacts" style="margin: 0;">
                                        <input type="hidden" name="ticket_id" value="<?php echo $c['ticket_id']; ?>">
                                        <input type="hidden" name="update_ticket" value="1">
                                        <select name="status" class="form-control <?php echo $status_class; ?>" 
                                                data-old-value="<?php echo $c_status; ?>" 
                                                style="padding: 5px 25px 5px 5px; font-size: 0.9rem; cursor: pointer; width: 100%; border: 1px solid #ddd;" 
                                                onchange="confirmStatusChange(this)">
                                            <option value="pending" <?php echo ($c_status == 'pending') ? 'selected' : ''; ?>>รอดำเนินการ</option>
                                            <option value="checking" <?php echo ($c_status == 'checking') ? 'selected' : ''; ?>>กำลังตรวจสอบ</option>
                                            <option value="resolved" <?php echo ($c_status == 'resolved') ? 'selected' : ''; ?>>แก้ไขแล้ว</option>
                                        </select>
                                    </form>
                                </td>
                                <td><a href="?page=contacts&p=<?php echo $current_p; ?>&delete_ticket=<?php echo $c['ticket_id']; ?>" class="btn-action btn-delete" onclick="return confirm('ยืนยันการลบรายการนี้?')">ลบ</a></td>
                            </tr>
                            <?php endwhile; ?>
                            <?php if(mysqli_num_rows($all_contacts) == 0): ?>
                                <tr class="php-empty-row"><td colspan='7' style='text-align:center;'>ไม่พบข้อมูลการติดต่อ</td></tr>
                            <?php endif; ?>
                            <tr id="empty_contacts" style="display:none;"><td colspan="7" style="text-align:center;">ไม่พบข้อมูล</td></tr>
                        </tbody>
                    </table>
                </div>

                <?php if ($total_pages > 1): ?>
                <div class="pagination-container">
                    <div class="pagination">
                        <?php 
                        $maxVisible = 5; $currentGroup = ceil($current_p / $maxVisible);
                        $startPage = ($currentGroup - 1) * $maxVisible + 1; $endPage = min($total_pages, $startPage + $maxVisible - 1);
                        ?>
                        <a href="?page=contacts&p=1" class="<?php echo $current_p == 1 ? 'disabled' : ''; ?>">«</a>
                        <a href="?page=contacts&p=<?php echo max(1, $current_p - 1); ?>" class="<?php echo $current_p == 1 ? 'disabled' : ''; ?>">‹</a>
                        <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                            <a href="?page=contacts&p=<?php echo $i; ?>" class="<?php echo $current_p == $i ? 'current' : ''; ?>"><?php echo $i; ?></a>
                        <?php endfor; ?>
                        <a href="?page=contacts&p=<?php echo min($total_pages, $current_p + 1); ?>" class="<?php echo $current_p == $total_pages ? 'disabled' : ''; ?>">›</a>
                        <a href="?page=contacts&p=<?php echo $total_pages; ?>" class="<?php echo $current_p == $total_pages ? 'disabled' : ''; ?>">»</a>
                    </div>
                    <div class="page-info">หน้า <?php echo $current_p; ?> จาก <?php echo max(1, $total_pages); ?> หน้า (ทั้งหมด <?php echo $total_contacts; ?> รายการ)</div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<div id="messageModal" class="modal">
    <div class="modal-content">
        <span class="close-modal" onclick="closeModal()">&times;</span>
        <h3 id="modalSubject" style="color: var(--primary-pink); margin-top: 0; padding-right: 30px;"></h3>
        <p id="modalBody" style="white-space: pre-wrap; word-wrap: break-word; overflow-wrap: break-word; word-break: break-word; color: #555; line-height: 1.6; font-family: 'Kanit';"></p>
    </div>
</div>

<div id="resourceModal" class="modal">
    <div class="modal-content">
        <span class="close-modal" onclick="closeResourceModal()">&times;</span>
        <h3 style="color: var(--primary-pink); margin-top: 0; margin-bottom: 20px;">
            🎁 เพิ่มทรัพยากรให้คุณ: <span id="modalResUsername" style="color: #555;"></span>
        </h3>
        <form method="POST" action="?page=<?php echo $page; ?>">
            <input type="hidden" name="target_user_id" id="modalResUserId">
            <div class="form-group">
                <label>เพิ่มยอดเงินออม (บาท)</label>
                <input type="number" step="0.01" name="add_money" class="form-control" value="0" min="0" required>
            </div>
            <div class="form-group">
                <label>เพิ่มคะแนนสะสม (Points)</label>
                <input type="number" name="add_points" class="form-control" value="0" min="0" required>
            </div>
            <button type="submit" name="add_resources" class="btn-action btn-primary" style="width: 100%; padding: 12px; font-size: 1rem; margin-top: 10px;">ยืนยันการเพิ่ม</button>
        </form>
    </div>
</div>

<?php echo $script_after_load; ?>

<script>
    function toggleSidebar() {
        document.querySelector('.sidebar').classList.toggle('active');
        document.querySelector('.sidebar-overlay').classList.toggle('active');
    }

    function toggleFilter(dropdownId = 'filterDropdown') {
        var dropdown = document.getElementById(dropdownId);
        if (dropdown) dropdown.style.display = dropdown.style.display === 'block' ? 'none' : 'block';
    }

    document.addEventListener('click', function(e) {
        var toggles = document.querySelectorAll('.filter-toggle');
        var dropdowns = document.querySelectorAll('div[id^="filterDropdown"]');
        
        let isClickInside = false;
        toggles.forEach(t => { if (t.contains(e.target)) isClickInside = true; });
        dropdowns.forEach(d => { if (d.contains(e.target)) isClickInside = true; });

        if (!isClickInside) {
            dropdowns.forEach(d => d.style.display = 'none');
        }
    });

    function showModal(subject, message) {
        document.getElementById('modalSubject').innerText = subject;
        document.getElementById('modalBody').innerHTML = message;
        document.getElementById('messageModal').style.display = 'block';
    }

    function closeModal() {
        document.getElementById('messageModal').style.display = 'none';
    }

    function showResourceModal(userId, username) {
        document.getElementById('modalResUserId').value = userId;
        document.getElementById('modalResUsername').innerText = username;
        document.getElementById('resourceModal').style.display = 'block';
    }

    function closeResourceModal() {
        document.getElementById('resourceModal').style.display = 'none';
    }

    window.onclick = function(event) {
        if (event.target == document.getElementById('messageModal')) closeModal();
        if (event.target == document.getElementById('resourceModal')) closeResourceModal();
    }

    function confirmStatusChange(selectElement) {
        const selectedText = selectElement.options[selectElement.selectedIndex].text;
        const oldValue = selectElement.getAttribute('data-old-value');

        if (confirm("คุณต้องการเปลี่ยนสถานะเป็น '" + selectedText + "' ใช่หรือไม่?")) {
            selectElement.form.submit();
        } else {
            selectElement.value = oldValue;
        }
    }

    // ==========================================
    // ระบบ JavaScript Live Filter (พิมพ์แล้วกรองข้อมูลทันที)
    // ==========================================
    document.addEventListener('DOMContentLoaded', () => {
        function setupLiveFilter(tableId, inputIds, resetBtnId, emptyRowId) {
            const table = document.getElementById(tableId);
            if (!table) return;
            const tbody = table.querySelector('tbody');
            if (!tbody) return;
            const emptyRow = document.getElementById(emptyRowId);

            function filter() {
                let hasVisible = false;
                const rows = Array.from(tbody.querySelectorAll('tr')).filter(r => r.id !== emptyRowId && !r.classList.contains('php-empty-row'));
                
                rows.forEach(row => {
                    let rowText = "";
                    row.querySelectorAll('td').forEach(td => {
                        let select = td.querySelector('select');
                        if (select) {
                            rowText += select.value.toLowerCase() + " "; 
                        } else {
                            rowText += td.innerText.toLowerCase() + " ";
                        }
                    });

                    let match = true;
                    inputIds.forEach(id => {
                        let el = document.getElementById(id);
                        if (!el) return;
                        
                        let val = el.value;
                        if (!val) return; 
                        
                        if (el.tagName === 'SELECT') {
                            val = el.options[el.selectedIndex].value.toLowerCase().trim();
                        } else {
                            val = val.toLowerCase().trim();
                        }

                        if (val && !rowText.includes(val)) {
                            match = false;
                        }
                    });

                    if (match) {
                        row.style.display = '';
                        hasVisible = true;
                    } else {
                        row.style.display = 'none';
                    }
                });

                if (emptyRow) {
                    emptyRow.style.display = hasVisible ? 'none' : '';
                }
                const phpEmptyRow = tbody.querySelector('.php-empty-row');
                if (phpEmptyRow) {
                    phpEmptyRow.style.display = 'none'; 
                }
            }

            inputIds.forEach(id => {
                let el = document.getElementById(id);
                if (el) {
                    el.addEventListener('input', filter);
                    if (el.tagName === 'SELECT') {
                        el.addEventListener('change', filter);
                    }
                }
            });

            const resetBtn = document.getElementById(resetBtnId);
            if (resetBtn) {
                resetBtn.addEventListener('click', () => {
                    inputIds.forEach(id => {
                        let el = document.getElementById(id);
                        if (el) el.value = '';
                    });
                    filter(); 
                });
            }
        }

        setupLiveFilter('table_dash', ['s_dash'], 'reset_dash', 'empty_dash');
        setupLiveFilter('table_users', ['s_user', 's_role'], 'reset_users', 'empty_users');
        setupLiveFilter('table_missions', ['s_name_mission', 's_cat_mission'], 'reset_missions', 'empty_missions');
        setupLiveFilter('table_levels', ['s_level'], 'reset_levels', 'empty_levels');
        setupLiveFilter('table_badges', ['s_badge'], 'reset_badges', 'empty_badges');
        setupLiveFilter('table_contacts', ['s_topic_contact', 's_status_contact'], 'reset_contacts', 'empty_contacts');
    });
</script>
</body>
</html>