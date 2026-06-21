<?php
session_start(); // เริ่มต้น session เพื่อให้สามารถเข้าถึงข้อมูลเดิมได้
session_unset(); // ล้างข้อมูลตัวแปร session ทั้งหมด
session_destroy(); // ทำลาย session ในระบบ

// เด้งกลับไปที่หน้าเข้าสู่ระบบ
header("Location: เข้าสู่ระบบ.php");
exit();
?>