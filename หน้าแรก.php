<?php
session_start();
include 'config.php';

// ตั้งค่าภาษาและโซนเวลา
mysqli_set_charset($conn, "utf8");
date_default_timezone_set('Asia/Bangkok');

// เช็คสถานะการเข้าสู่ระบบ (ใช้ user_id เป็นหลัก)
$isLoggedIn = isset($_SESSION['user_id']);
$user_id = $isLoggedIn ? $_SESSION['user_id'] : 0;
$username = isset($_SESSION['username']) ? $_SESSION['username'] : '';

// --- ดึงข้อมูล Avatar (ถ้าล็อกอินแล้ว) ---
$user_avatar_nav = "";
$avatar_display_src = "";
$bg_style_navbar = "";

if ($isLoggedIn) {
    $sql_user_nav = "SELECT avatar FROM users WHERE user_id = '$user_id'";
    $result_user_nav = mysqli_query($conn, $sql_user_nav);
    
    if ($result_user_nav && mysqli_num_rows($result_user_nav) > 0) {
        $user_data_nav = mysqli_fetch_assoc($result_user_nav);
        $user_avatar_nav = !empty($user_data_nav['avatar']) ? $user_data_nav['avatar'] : '';
        
        // Cache busting
        $avatar_display_src = $user_avatar_nav ? $user_avatar_nav . "?v=" . time() : "";
    }
    
    $bg_style_navbar = $user_avatar_nav ? 'background: transparent;' : 'background: #fff; color: var(--primary-color);';
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>หน้าแรก - MooJomKep</title>
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="Moo.png">
<style>
:root {
  --primary-color: #ff3399;
  --primary-hover: #e60080;
  --secondary-bg: #ffe6f2;
  --border-color: #ffcce6;
  --text-dark: #333;
  --text-grey: #666;
  --white: #ffffff;
  --shadow-sm: 0 4px 6px rgba(0,0,0,0.05);
  --shadow-md: 0 10px 30px rgba(255, 51, 153, 0.15);
  --radius-lg: 20px;
  --radius-md: 12px;
}

html, body {
  margin:0;
  padding:0;
  font-family:'Kanit',sans-serif;
  background-color: #fff;
  color: var(--text-dark);
  display:flex;
  flex-direction:column;
  min-height:100vh;
}

/* --- Common Classes --- */
.container {
  max-width: 1200px;
  margin: 0 auto;
  padding: 0 20px;
  position: relative;
}

.section-padding {
  padding: 80px 0;
}

.text-center { text-align: center; }

h2.section-title {
  font-size: 2.2rem;
  font-weight: 600;
  margin-bottom: 1rem;
  position: relative;
  display: inline-block;
}
h2.section-title::after {
  content: '';
  display: block;
  width: 60px;
  height: 4px;
  background: var(--primary-color);
  margin: 10px auto 0;
  border-radius: 2px;
}

p.section-desc {
  color: var(--text-grey);
  max-width: 700px;
  margin: 0 auto 50px;
  font-size: 1.1rem;
  line-height: 1.6;
}

/* --- Navbar Fixed (Sticky) --- */
.navbar {
  background: var(--primary-color);
  display:flex;
  justify-content:space-between;
  align-items:center;
  padding: 10px 20px;
  position: sticky; 
  top: 0;
  z-index: 1000;
  box-shadow: 0 4px 10px rgba(0,0,0,0.1);
  width: 100%;
  box-sizing: border-box;
}
.navbar .logo {
  font-size:1.8rem;
  font-weight:600;
  color:#fff;
  text-decoration:none;
  text-shadow: 1px 1px 2px rgba(0,0,0,0.1);
}
.navbar ul {
  list-style:none;
  margin:0;
  padding:0;
  display:flex;
  align-items:center;
  gap:10px;
}
.navbar ul li { position: relative; }
.navbar ul li a {
  color:#fff;
  text-decoration:none;
  padding:8px 15px;
  display:block;
  font-weight:500;
  border-radius: 20px;
  transition: all 0.2s;
}
.navbar ul li a:hover { background: rgba(255,255,255,0.2); }
.navbar ul > li > a.active {
  background: rgba(255,255,255,0.3);
  font-weight: 600;
  box-shadow: 0 2px 5px rgba(0,0,0,0.05);
}
.navbar ul li .btn-special {
  background:#fff;
  color:var(--primary-color);
  box-shadow: 0 2px 5px rgba(0,0,0,0.1);
}
.navbar ul li .btn-special:hover { background: var(--secondary-bg); transform: translateY(-1px); }
.nav-arrow {
  width: 14px;
  height: 14px;
  fill: none;
  stroke: #fff; 
  stroke-width: 2.5;
  stroke-linecap: round;
  stroke-linejoin: round;
  transition: transform 0.3s ease;
  margin-left: 5px;
}
.dropdown.open .nav-arrow { transform: rotate(180deg); }
.navbar ul li a.has-arrow { display: flex; align-items: center; gap: 4px; }
.dropdown-content {
  display:block;
  position:absolute;
  background:#fff;
  min-width:220px;
  top: 100%;
  left: 0;
  margin-top: 10px;
  border-radius: 12px;
  box-shadow: 0 5px 15px rgba(0,0,0,0.15);
  z-index:1000;
  max-height:0;
  opacity:0;
  visibility: hidden;
  overflow:hidden;
  transition: all 0.3s ease;
  border: 1px solid var(--border-color);
}
.dropdown-content::before {
  content: ''; display: block; position: absolute; top: -20px; left: 0; width: 100%; height: 20px; background: transparent;
}
.navbar ul li:last-child .dropdown-content, #avatarDropdown .dropdown-content { left: auto; right: 0; }
.dropdown-content a {
  color: var(--text-dark) !important;
  font-weight: 400 !important;
  font-size: 0.95rem;
  padding:12px 20px;
  white-space: nowrap;
  box-shadow: none !important; 
  border-radius: 0 !important;
  display: block !important;
}
.dropdown-content a:hover { 
  background: var(--secondary-bg) !important; 
  color: var(--primary-color) !important;
}
.dropdown.open .dropdown-content { 
  max-height:500px; opacity:1; visibility: visible; padding: 5px 0; margin-top: 10px;
}

/* User Avatar (Global Base) */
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

/* --- HERO SECTION --- */
.hero-section {
  background-color: #ff80bf;
  color: #fff;
  padding: 100px 0;
  position: relative;
  overflow: hidden;
}
.hero-section::before {
  content: '';
  position: absolute;
  top:0; left:0; width:100%; height:100%;
  background-image: radial-gradient(rgba(255,255,255,0.2) 2px, transparent 2px);
  background-size: 30px 30px;
  opacity: 0.5;
}
.hero-content {
  position: relative;
  z-index: 2;
  text-align: center;
  max-width: 800px;
  margin: 0 auto;
}
.hero-title {
  font-size: 3rem;
  font-weight: 700;
  margin-bottom: 20px;
  line-height: 1.2;
  text-shadow: 0 4px 10px rgba(0,0,0,0.1);
}
.hero-subtitle {
  font-size: 1.25rem;
  margin-bottom: 40px;
  font-weight: 300;
  opacity: 0.95;
}
.btn-hero {
  display: inline-block;
  background: #fff;
  color: var(--primary-color);
  padding: 15px 40px;
  border-radius: 50px;
  font-size: 1.2rem;
  font-weight: 600;
  text-decoration: none;
  box-shadow: 0 10px 20px rgba(0,0,0,0.15);
  transition: all 0.3s ease;
}
.btn-hero:hover {
  transform: translateY(-5px);
  box-shadow: 0 15px 25px rgba(0,0,0,0.2);
  background: var(--secondary-bg);
}

/* --- FEATURES GRID --- */
.features-section {
  margin-top: -60px;
  position: relative;
  z-index: 10;
  margin-bottom: 60px;
}
.features-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
  gap: 30px;
}
.feature-card {
  background: #fff;
  padding: 30px 25px;
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-md);
  text-align: center;
  transition: transform 0.3s ease;
  border-bottom: 5px solid transparent;
}
.feature-card:hover {
  transform: translateY(-10px);
  border-bottom-color: var(--primary-color);
}
.feature-icon {
  width: 60px;
  height: 60px;
  background: var(--secondary-bg);
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  margin: 0 auto 20px;
  color: var(--primary-color);
}
.feature-icon svg { width: 30px; height: 30px; }
.feature-card h3 {
  font-size: 1.2rem;
  margin: 0 0 10px;
  color: var(--text-dark);
}
.feature-card p {
  font-size: 0.95rem;
  color: var(--text-grey);
  line-height: 1.5;
  margin: 0;
}

/* --- ABOUT SECTION --- */
.about-section { background: #fff; }
.about-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 50px;
  align-items: center;
}
.about-image { position: relative; }

.about-illustration {
  width: 350px;
  height: 350px;
  margin: 0 auto;
  background: var(--secondary-bg);
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  position: relative;
  overflow: hidden;
  box-shadow: var(--shadow-md);
  transition: all 0.3s ease;
  cursor: pointer;
}

.about-illustration:hover {
  transform: translateY(-10px);
  box-shadow: 0 20px 40px rgba(255, 51, 153, 0.25);
}

.about-content h2 {
  font-size: 2.2rem;
  color: var(--text-dark);
  margin-bottom: 20px;
  border-left: 5px solid var(--primary-color);
  padding-left: 20px;
}
.about-content p {
  color: var(--text-grey);
  font-size: 1.1rem;
  line-height: 1.7;
  margin-bottom: 30px;
}
.check-list { list-style: none; padding: 0; margin: 0; }
.check-list li {
  display: flex;
  align-items: center;
  margin-bottom: 15px;
  font-weight: 500;
  color: var(--text-dark);
}
.check-list svg {
  color: var(--primary-color);
  margin-right: 15px;
  width: 24px; height: 24px;
}

/* --- WHY CHOOSE US --- */
.why-section {
  background-color: #f9f9f9;
  background-image: radial-gradient(var(--border-color) 1px, transparent 1px);
  background-size: 20px 20px;
}
.benefit-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 30px;
}
.benefit-item {
  background: #fff;
  padding: 40px 30px;
  border-radius: var(--radius-md);
  border: 1px solid #eee;
  transition: all 0.3s;
}
.benefit-item:hover {
  box-shadow: var(--shadow-md);
  border-color: var(--primary-color);
}
.benefit-item h4 {
  font-size: 1.3rem;
  margin: 15px 0;
  color: var(--text-dark);
  display: flex;
  align-items: center;
  gap: 10px;
}
.benefit-item p {
  color: var(--text-grey);
  line-height: 1.6;
}

/* --- CTA SECTION --- */
.cta-section {
  background: #ff85c2; 
  color: #fff;
  padding: 60px 0;
  text-align: center;
}
.cta-content h2 { margin-bottom: 15px; }
.cta-content p { margin-bottom: 30px; opacity: 0.95; font-size: 1.1rem; }
.btn-white-outline {
  border: 2px solid #fff;
  color: #fff;
  padding: 12px 30px;
  text-decoration: none;
  border-radius: 30px;
  font-weight: 600;
  transition: all 0.3s;
  display: inline-block;
}
.btn-white-outline:hover {
  background: #fff;
  color: #ff85c2;
}

/* --- Footer --- */
footer { 
  text-align:center; 
  background: var(--primary-color);
  color: #fff; 
  padding:20px; 
  margin-top:auto; 
  border-top: 1px solid #eee; 
  font-size: 0.9rem; 
}

/* --- Mobile --- */
@media(max-width:768px){
  .navbar { padding: 15px 20px; }
  .navbar ul {
    position:absolute; top:100%; left:0; right:0;
    flex-direction:column; background:var(--primary-color);
    padding:20px; display:none; clip-path: polygon(0 0, 100% 0, 100% 0, 0 0); transition: 0.4s;
    box-shadow: 0 10px 15px rgba(0,0,0,0.1);
  }
  .navbar ul li { width: 100%; position: static; }
  .navbar ul.show { display:flex; clip-path: polygon(0 0, 100% 0, 100% 100%, 0 100%); }
  .navbar-toggle { display:flex; }
  .navbar ul li a.has-arrow { justify-content: space-between; }
  
  .dropdown-content {
    position: relative; width: 95%; margin: 5px auto; box-shadow: none;
    background: #fff; border: 1px solid var(--border-color); border-radius: var(--radius-md);
    top: 0; opacity: 0; max-height: 0; visibility: hidden;
  }
  .dropdown.open .dropdown-content { opacity: 1; max-height: 500px; visibility: visible; padding: 5px 0; margin-top: 5px; }
  .dropdown-content a { color: var(--text-dark) !important; padding-left: 30px; border-radius: 0; }
  
  .hero-title { font-size: 2rem; }
  .features-section { margin-top: 30px; }
  .about-grid { grid-template-columns: 1fr; }
  .about-image { order: -1; }
  .benefit-grid { grid-template-columns: 1fr; }
}
</style>
</head>
<body>

<nav class="navbar">
  <a href="หน้าแรก.php" class="active logo">MooJomKep</a>
  <div class="navbar-toggle" id="navbarToggle">
    <span></span><span></span><span></span>
  </div>
  <ul id="navbarMenu">
    <li><a href="หน้าแรก.php" class="active">หน้าแรก</a></li>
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
      <?php if($isLoggedIn): ?>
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

<header class="hero-section">
  <div class="container">
    <div class="hero-content">
      <h1 class="hero-title">ยินดีต้อนรับสู่ MooJomKep</h1>
      <p class="hero-subtitle">เว็บไซต์สนุกๆ สำหรับนักศึกษาที่อยากออมเงิน ตั้งเป้าหมาย และติดตามความก้าวหน้าทางการเงินในรูปแบบ Gamification</p>
      <?php if($isLoggedIn): ?>
        <a href="เป้าหมายที่ต้องการออม.php" class="btn-hero">เริ่มสร้างเป้าหมายเลย</a>
      <?php else: ?>
        <a href="สมัครสมาชิก.php" class="btn-hero">เริ่มสร้างเป้าหมายเลย</a>
      <?php endif; ?>
    </div>
  </div>
</header>

<section class="features-section">
  <div class="container">
    <div class="features-grid">
      <div class="feature-card">
        <div class="feature-icon">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><circle cx="12" cy="12" r="3"></circle></svg>
        </div>
        <h3>ตั้งเป้าหมาย</h3>
        <p>สร้างและติดตามเป้าหมายฝันที่เป็นจริง ไม่ว่าจะเป็นของต่างๆ หรือทุนการศึกษา</p>
      </div>
      <div class="feature-card">
        <div class="feature-icon">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
        </div>
        <h3>บันทึกรายรับ-จ่าย</h3>
        <p>จดง่าย แยกหมวดหมู่ชัดเจน ดูย้อนหลังได้ รู้ที่มาที่ไปของเงิน</p>
      </div>
      <div class="feature-card">
        <div class="feature-icon">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
        </div>
        <h3>ดูสถิติ & กราฟ</h3>
        <p>เห็นภาพรวมการเงินด้วยกราฟสวยงาม เข้าใจพฤติกรรมตัวเอง</p>
      </div>
      <div class="feature-card">
        <div class="feature-icon">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"></circle><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"></polyline></svg>
        </div>
        <h3>เลเวล & เหรียญตรา</h3>
        <p>เปลี่ยนการออมให้เป็นเรื่องสนุก พร้อมปลดล็อกรางวัลความสำเร็จ</p>
      </div>
    </div>
  </div>
</section>

<section class="section-padding about-section">
  <div class="container">
    <div class="about-grid">
      <div class="about-content">
        <h2>เราเป็นใคร?</h2>
        <p>MooJomKep คือแพลตฟอร์มเว็บแอปพลิเคชันที่ออกแบบเชิงเกม (Gamification) เพื่อสร้างแรงจูงใจในการออมและวิเคราะห์แผนการเงินของนักศึกษา ช่วยให้การเก็บเงินเป็นเรื่องสนุก ท้าทาย และไม่น่าเบื่ออีกต่อไป</p>
        
        <ul class="check-list">
            <li>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
              ปลอดภัยและน่าเชื่อถือ ข้อมูลเก็บรักษาอย่างดี
            </li>
            <li>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
              ออกแบบเพื่อนักศึกษา ใช้งานง่าย ดีไซน์น่ารัก
            </li>
            <li>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
              ใช้งานฟรี ไม่มีค่าใช้จ่าย เริ่มต้นได้ทันที
            </li>
        </ul>
      </div>
      <div class="about-image">
         <div class="about-illustration">
            <img src="Moo.png" alt="MooJomKep Logo" style="max-width: 95%; max-height: 95%; object-fit: contain;">
         </div>
      </div>
    </div>
  </div>
</section>

<section class="section-padding why-section">
  <div class="container">
    <div class="text-center">
      <h2 class="section-title">ประโยชน์ที่ได้รับ</h2>
      <p class="section-desc">การใช้งาน MooJomKep ไม่ใช่แค่เรื่องของการเก็บเงิน แต่เป็นการสร้างพื้นฐานที่ดีสำหรับอนาคต</p>
    </div>
    
    <div class="benefit-grid">
      <div class="benefit-item">
        <h4>
           <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#ff3399" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
           สร้างวินัยทางการเงิน
        </h4>
        <p>ปลูกฝังนิสัยรักการออม รู้จักวางแผนการใช้จ่ายอย่างมีเหตุผล</p>
      </div>
      <div class="benefit-item">
        <h4>
           <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#ff3399" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polygon points="10 8 16 12 10 16 10 8"></polygon></svg>
           บรรลุเป้าหมาย
        </h4>
        <p>เก็บเงินซื้อของที่อยากได้ด้วยตัวเอง สร้างความภูมิใจและความมั่นใจในตนเอง</p>
      </div>
      <div class="benefit-item">
        <h4>
           <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#ff3399" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>
           รู้คุณค่าของเงิน
        </h4>
        <p>เข้าใจพฤติกรรมการใช้จ่ายของตัวเองผ่านการบันทึกและดูสถิติรายวัน</p>
      </div>
    </div>
  </div>
</section>

<section class="cta-section">
  <div class="container">
    <div class="cta-content">
       <h2>พร้อมที่จะเริ่มออมเงินหรือยัง?</h2>
       <p>สมัครสมาชิกวันนี้เพื่อเริ่มภารกิจพิชิตเงินออมและรับเหรียญตราแรกของคุณ</p>
       <?php if($isLoggedIn): ?>
         <a href="เป้าหมายที่ต้องการออม.php" class="btn-white-outline">เริ่มสร้างเป้าหมายเลย</a>
       <?php else: ?>
         <a href="สมัครสมาชิก.php" class="btn-white-outline">เริ่มต้นใช้งาน</a>
       <?php endif; ?>
    </div>
  </div>
</section>

<footer>
  <p>© 2026 MooJomKep — เว็บไซต์ออมเงินสำหรับนักศึกษา</p>
  <p style="font-size: 0.8rem; margin-top: 5px;">Contact : Facebook: MooJomKep | Moojomkep@gmail.com | Bangkok, Thailand</p>
</footer>

<script src="timer.js"></script>

<script>
// Hamburger
const navbarToggle = document.getElementById("navbarToggle");
const navbarMenu = document.getElementById("navbarMenu");
navbarToggle.addEventListener("click", ()=>{
  navbarMenu.classList.toggle("show");
  navbarToggle.classList.toggle("active");
});

// Setup common dropdowns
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
</script>
</body>
</html>