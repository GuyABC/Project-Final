// timer.js (เวอร์ชัน Database Sync)

(function() {
    let localSeconds = 0; // ตัวนับในฝั่ง Client ชั่วคราว
    const SYNC_INTERVAL = 10000; // ส่งข้อมูลเข้า DB ทุกๆ 10 วินาที (ป้องกัน Server ทำงานหนัก)

    // 1. โหลดเวลาเริ่มต้นจาก Database เมื่อเปิดหน้าเว็บ
    function fetchInitialTime() {
        fetch('api_timer.php')
            .then(response => response.json())
            .then(data => {
                localSeconds = data.seconds || 0;
                console.log("โหลดเวลาเริ่มต้นจาก Server:", localSeconds);
                // บันทึกใส่ LocalStorage เผื่อใช้แสดงผลทันทีในหน้าอื่นๆ ระหว่างรอ Sync
                localStorage.setItem('dailySeconds', localSeconds); 
            })
            .catch(err => console.error("โหลดเวลาไม่สำเร็จ", err));
    }

    // 2. ฟังก์ชันส่งเวลาไปบวกเพิ่มใน Database
    function syncTimeToServer(secondsToAdd) {
        const formData = new FormData();
        formData.append('add', secondsToAdd);

        fetch('api_timer.php', {
            method: 'POST',
            body: formData
        }).catch(err => console.error("Sync เวลาล้มเหลว", err));
    }

    // เริ่มทำงานเมื่อโหลดไฟล์
    fetchInitialTime();

    // ตัวนับเวลา (Client Side Count) - อัปเดตตัวเลขให้เห็นลื่นไหล
    setInterval(() => {
        localSeconds++;
        // อัปเดต LocalStorage เพื่อให้หน้าเว็บอื่นดึงไปแสดงผลได้ทันที (Optional)
        localStorage.setItem('dailySeconds', localSeconds);
    }, 1000);

    // ตัวส่งข้อมูล (Server Sync) - ส่งทุก 10 วินาที
    setInterval(() => {
        syncTimeToServer(10); // บอก Server ว่า "ผ่านไปอีก 10 วินาทีแล้วนะ"
    }, SYNC_INTERVAL);

    // (เสริม) กรณีปิดหน้าเว็บ ให้พยายามส่งเศษวินาทีที่เหลือ (อาจจะไม่ติดเสมอไป แต่ดีกว่าไม่ทำ)
    window.addEventListener('beforeunload', () => {
        // ใช้ navigator.sendBeacon สำหรับส่งข้อมูลตอนปิดหน้าเว็บ (เสถียรกว่า fetch)
        const data = new FormData();
        data.append('add', 1); // ส่งค่าอย่างน้อย 1 วิ
        navigator.sendBeacon('api_timer.php', data);
    });

})();