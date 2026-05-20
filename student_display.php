<?php

require_once 'db_config.php';

mysqli_query(
    $connection,
    "CREATE TABLE IF NOT EXISTS scan_log (
        id              INT AUTO_INCREMENT PRIMARY KEY,
        student_id      INT NOT NULL,
        student_name    VARCHAR(100) NOT NULL,
        photo           VARCHAR(255) DEFAULT NULL,
        year_level      VARCHAR(20)  DEFAULT NULL,
        section         VARCHAR(50)  DEFAULT NULL,
        scan_type       ENUM('time_in','time_out','suspended') NOT NULL,
        suspension_reason VARCHAR(255) DEFAULT NULL,
        scanned_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (scanned_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

if (($_GET['action'] ?? '') === 'latest') {
    header('Content-Type: application/json');
    $row = mysqli_fetch_assoc(mysqli_query(
        $connection,
        "SELECT * FROM scan_log ORDER BY scanned_at DESC LIMIT 1"
    ));

    if (!$row) {
        echo json_encode(['status' => 'idle']);
        exit();
    }

    $age = time() - strtotime($row['scanned_at']);
    if ($age > 9) {
        echo json_encode(['status' => 'idle']);
        exit();
    }

    $photo = $row['photo'] ?? '';
    $photo_src = (!empty($photo) && file_exists("uploads/students/$photo"))
        ? "uploads/students/" . htmlspecialchars($photo)
        : 'assets/images/default-student.png';

    echo json_encode([
        'status' => $row['scan_type'],
        'name' => $row['student_name'],
        'year_level' => $row['year_level'],
        'section' => $row['section'],
        'photo' => $photo_src,
        'suspension_reason' => $row['suspension_reason'] ?? '',
        'scanned_at' => date('h:i:s A', strtotime($row['scanned_at'])),
    ]);
    exit();
}

$school = 'ACNHS-SHS';
$res = mysqli_query($connection, "SELECT value FROM system_settings WHERE `key`='school_name' LIMIT 1");
if ($res && $r = mysqli_fetch_assoc($res))
    $school = $r['value'];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GuardianLink — Student Display</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700;800;900&display=swap"
        rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <style>
        *,
        *::before,
        *::after {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --ivory: #F7F3E3;
            --cream: #FEFCF4;
            --jasmine: #E2EAB1;
            --jasmine-md: #c8d88a;
            --jasmine-dk: #a8c040;
            --primary: #2d5016;
            --primary-mid: #3d6b20;
            --red: #c62828;
            --red-light: #fdecea;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--ivory);
            color: var(--primary);
            height: 100vh;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            user-select: none;
        }

        /* ── Top Bar ── */
        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 18px 40px;
            background: var(--primary);
            border-bottom: 3px solid var(--jasmine-md);
            flex-shrink: 0;
        }

        .topbar-left {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .logo-circle {
            width: 46px;
            height: 46px;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--jasmine), var(--jasmine-dk));
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            color: var(--primary);
            font-weight: 900;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
        }

        .brand-name {
            font-size: 22px;
            font-weight: 800;
            color: #fff;
            letter-spacing: -0.5px;
        }

        .brand-sub {
            font-size: 12px;
            color: rgba(226, 234, 177, 0.7);
            font-weight: 400;
            margin-top: 1px;
        }

        .topbar-right {
            text-align: right;
        }

        #clock {
            font-size: 32px;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            color: var(--jasmine);
            letter-spacing: 1px;
        }

        #date-display {
            font-size: 13px;
            color: rgba(226, 234, 177, 0.6);
            margin-top: 2px;
        }

        /* ── Main Stage ── */
        .stage {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
            background: var(--ivory);
        }

        /* Subtle leaf/dot background pattern */
        .stage::before {
            content: '';
            position: absolute;
            inset: 0;
            pointer-events: none;
            background-image: radial-gradient(circle, rgba(45, 80, 22, 0.06) 1px, transparent 1px);
            background-size: 32px 32px;
            z-index: 0;
        }

        /* ── Idle Screen ── */
        #idle-screen {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 28px;
            z-index: 1;
            transition: opacity 0.5s ease;
        }

        .pulse-ring {
            position: relative;
            width: 160px;
            height: 160px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .pulse-ring::before,
        .pulse-ring::after {
            content: '';
            position: absolute;
            border-radius: 50%;
            border: 2px solid rgba(45, 80, 22, 0.2);
            animation: pulse-out 2.5s ease-out infinite;
        }

        .pulse-ring::after {
            animation-delay: 1.25s;
        }

        @keyframes pulse-out {
            0% {
                width: 80px;
                height: 80px;
                opacity: 0.8;
            }

            100% {
                width: 160px;
                height: 160px;
                opacity: 0;
            }
        }

        .rfid-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--jasmine), var(--jasmine-md));
            border: 2px solid var(--jasmine-md);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
            color: var(--primary);
            position: relative;
            z-index: 2;
            box-shadow: 0 8px 24px rgba(45, 80, 22, 0.18);
        }

        .idle-title {
            font-size: 38px;
            font-weight: 800;
            color: var(--primary);
            letter-spacing: -1px;
            text-align: center;
        }

        .idle-sub {
            font-size: 16px;
            color: rgba(45, 80, 22, 0.5);
            font-weight: 500;
            text-align: center;
        }

        .idle-dots {
            display: flex;
            gap: 8px;
            margin-top: 8px;
        }

        .idle-dots span {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--jasmine-md);
            animation: dot-bounce 1.5s ease-in-out infinite;
        }

        .idle-dots span:nth-child(2) {
            animation-delay: 0.2s;
        }

        .idle-dots span:nth-child(3) {
            animation-delay: 0.4s;
        }

        @keyframes dot-bounce {

            0%,
            80%,
            100% {
                transform: scale(1);
                opacity: 0.4;
            }

            40% {
                transform: scale(1.4);
                opacity: 1;
            }
        }

        /* ── Scan Card ── */
        #scan-screen {
            display: none;
            flex-direction: column;
            align-items: center;
            gap: 0;
            z-index: 1;
            animation: slide-up 0.5s cubic-bezier(0.34, 1.56, 0.64, 1) both;
        }

        @keyframes slide-up {
            from {
                transform: translateY(60px) scale(0.95);
                opacity: 0;
            }

            to {
                transform: translateY(0) scale(1);
                opacity: 1;
            }
        }

        .scan-card {
            border-radius: 28px;
            padding: 48px 56px;
            display: flex;
            align-items: center;
            gap: 48px;
            min-width: 700px;
            max-width: 900px;
            position: relative;
            overflow: hidden;
        }

        /* Colors per state */
        .card-timein {
            background: linear-gradient(135deg, #fff, var(--cream));
            border: 2px solid var(--jasmine-md);
            box-shadow: 0 24px 60px rgba(45, 80, 22, 0.15), 0 0 0 6px rgba(226, 234, 177, 0.4);
        }

        .card-timeout {
            background: linear-gradient(135deg, #fff, #f0f7f0);
            border: 2px solid #a8c8a0;
            box-shadow: 0 24px 60px rgba(45, 80, 22, 0.12), 0 0 0 6px rgba(168, 200, 160, 0.3);
        }

        .card-suspended {
            background: linear-gradient(135deg, #fff, var(--red-light));
            border: 2px solid rgba(198, 40, 40, 0.35);
            box-shadow: 0 24px 60px rgba(198, 40, 40, 0.15), 0 0 0 6px rgba(198, 40, 40, 0.08);
        }

        .student-photo-wrap {
            position: relative;
            flex-shrink: 0;
        }

        .student-photo {
            width: 150px;
            height: 150px;
            border-radius: 20px;
            object-fit: cover;
            border: 3px solid var(--jasmine);
        }

        .photo-glow-green {
            box-shadow: 0 0 32px rgba(45, 80, 22, 0.3);
            border-color: var(--jasmine-md) !important;
        }

        .photo-glow-teal {
            box-shadow: 0 0 32px rgba(56, 142, 60, 0.3);
            border-color: #a8c8a0 !important;
        }

        .photo-glow-red {
            box-shadow: 0 0 32px rgba(198, 40, 40, 0.3);
            border-color: rgba(198, 40, 40, 0.5) !important;
        }

        .scan-info {
            flex: 1;
        }

        .scan-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 16px;
            border-radius: 30px;
            font-size: 13px;
            font-weight: 800;
            letter-spacing: 0.5px;
            margin-bottom: 14px;
        }

        .badge-timein {
            background: var(--jasmine);
            color: var(--primary);
            border: 1px solid var(--jasmine-md);
        }

        .badge-timeout {
            background: #d4edd4;
            color: #1b5e20;
            border: 1px solid #a8c8a0;
        }

        .badge-suspended {
            background: rgba(198, 40, 40, 0.1);
            color: var(--red);
            border: 1px solid rgba(198, 40, 40, 0.3);
        }

        .scan-name {
            font-size: 38px;
            font-weight: 900;
            letter-spacing: -1.5px;
            color: var(--primary);
            line-height: 1.1;
            margin-bottom: 10px;
        }

        .scan-name-red {
            color: var(--red) !important;
        }

        .scan-meta {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }

        .scan-meta-pill {
            background: rgba(45, 80, 22, 0.07);
            border-radius: 8px;
            padding: 5px 12px;
            font-size: 13px;
            color: var(--primary-mid);
            font-weight: 600;
        }

        .scan-time-big {
            font-size: 22px;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            letter-spacing: 0.5px;
        }

        .time-green {
            color: var(--primary);
        }

        .time-teal {
            color: #2e7d32;
        }

        .time-red {
            color: var(--red);
        }

        .suspension-reason {
            margin-top: 10px;
            font-size: 13px;
            color: rgba(198, 40, 40, 0.7);
            font-style: italic;
        }

        /* ── Status Bar ── */
        .statusbar {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 40px;
            background: var(--primary);
            border-top: 2px solid var(--jasmine-md);
            font-size: 12px;
            color: rgba(226, 234, 177, 0.6);
            flex-shrink: 0;
        }

        .status-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: var(--jasmine);
            animation: blink 2s ease-in-out infinite;
        }

        @keyframes blink {

            0%,
            100% {
                opacity: 1;
            }

            50% {
                opacity: 0.3;
            }
        }

        .stage {
            z-index: 1;
        }

        .topbar,
        .statusbar {
            position: relative;
            z-index: 2;
        }

        /* ── Fullscreen Button ── */
        .fs-btn {
            display: flex;
            align-items: center;
            gap: 7px;
            margin-top: 8px;
            padding: 6px 14px;
            background: rgba(226, 234, 177, 0.12);
            border: 1px solid rgba(226, 234, 177, 0.25);
            border-radius: 8px;
            color: rgba(226, 234, 177, 0.8);
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: all .2s;
            font-family: 'Inter', sans-serif;
            letter-spacing: 0.3px;
            float: right;
        }

        .fs-btn:hover {
            background: rgba(226, 234, 177, 0.22);
            border-color: rgba(226, 234, 177, 0.5);
            color: #E2EAB1;
        }
    </style>
</head>

<body>

    <!-- Top Bar -->
    <div class="topbar">
        <div class="topbar-left">
            <div class="logo-circle">G</div>
            <div>
                <div class="brand-name">GuardianLink</div>
                <div class="brand-sub"><?php echo htmlspecialchars($school); ?> — Student Attendance Display</div>
            </div>
        </div>
        <div class="topbar-right">
            <div id="clock">--:--:--</div>
            <div id="date-display">Loading...</div>
            <button class="fs-btn" id="fsBtn" onclick="toggleFullscreen()" title="Toggle Fullscreen (F)">
                <i class="fas fa-expand" id="fsIcon"></i> Fullscreen
            </button>
        </div>
    </div>

    <!-- Main Stage -->
    <div class="stage">

        <!-- Idle Screen -->
        <div id="idle-screen">
            <div class="pulse-ring">
                <div class="rfid-icon">
                    <i class="fas fa-id-card"></i>
                </div>
            </div>
            <div>
                <div class="idle-title">Tap Your RFID Card</div>
                <div class="idle-sub">to record your attendance</div>
                <div class="idle-dots">
                    <span></span><span></span><span></span>
                </div>
            </div>
        </div>

        <!-- Scan Result Screen -->
        <div id="scan-screen">
            <div class="scan-card" id="scan-card">
                <div class="student-photo-wrap">
                    <img id="student-photo" class="student-photo" src="" alt="Student Photo">
                </div>
                <div class="scan-info">
                    <div class="scan-badge" id="scan-badge"></div>
                    <div class="scan-name" id="student-name">—</div>
                    <div class="scan-meta">
                        <div class="scan-meta-pill" id="student-grade">—</div>
                        <div class="scan-meta-pill" id="student-section">—</div>
                    </div>
                    <div class="scan-time-big" id="scan-time">—</div>
                    <div class="suspension-reason" id="suspension-reason" style="display:none;"></div>
                </div>
            </div>
        </div>

    </div>

    <!-- Status Bar -->
    <div class="statusbar">
        <div class="status-dot"></div>
        GuardianLink Display — Live &nbsp;|&nbsp; <?php echo htmlspecialchars($school); ?>
        &nbsp;|&nbsp; Refreshing every 2 seconds
    </div>

    <script>
        // ── Live Clock ───────────────────────────────────────────────────────────
        function updateClock() {
            const now = new Date();
            const hrs = now.getHours();
            const ampm = hrs >= 12 ? 'PM' : 'AM';
            const hh = String(hrs % 12 || 12).padStart(2, '0');
            const mm = String(now.getMinutes()).padStart(2, '0');
            const ss = String(now.getSeconds()).padStart(2, '0');
            document.getElementById('clock').textContent = `${hh}:${mm}:${ss} ${ampm}`;

            const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
            const months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
            document.getElementById('date-display').textContent =
                `${days[now.getDay()]}, ${months[now.getMonth()]} ${now.getDate()}, ${now.getFullYear()}`;
        }
        updateClock();
        setInterval(updateClock, 1000);

        // ── Display Logic ────────────────────────────────────────────────────────
        let lastState = 'idle';

        function showIdle() {
            if (lastState === 'idle') return;
            lastState = 'idle';
            const s = document.getElementById('scan-screen');
            const i = document.getElementById('idle-screen');
            s.style.display = 'none';
            i.style.display = 'flex';
        }

        function showScan(data) {
            const s = document.getElementById('scan-screen');
            const i = document.getElementById('idle-screen');

            const card = document.getElementById('scan-card');
            const badge = document.getElementById('scan-badge');
            const photo = document.getElementById('student-photo');

            // Reset animation
            s.style.animation = 'none';
            void s.offsetWidth;
            s.style.animation = '';

            // Set content
            document.getElementById('student-name').textContent = data.name || '—';
            document.getElementById('student-grade').textContent = data.year_level || '—';
            document.getElementById('student-section').textContent = 'Section: ' + (data.section || '—');
            document.getElementById('scan-time').textContent = data.scanned_at || '';
            photo.src = data.photo || 'assets/images/default-student.png';

            const reasonEl = document.getElementById('suspension-reason');

            // Style per scan type
            card.className = 'scan-card';
            badge.className = 'scan-badge';
            photo.className = 'student-photo';
            const timeEl = document.getElementById('scan-time');
            timeEl.className = 'scan-time-big';

            if (data.status === 'time_in') {
                card.classList.add('card-timein');
                badge.classList.add('badge-timein');
                badge.innerHTML = '<i class="fas fa-sign-in-alt"></i> TIME IN';
                photo.classList.add('photo-glow-green');
                timeEl.classList.add('time-green');
                reasonEl.style.display = 'none';
            } else if (data.status === 'time_out') {
                card.classList.add('card-timeout');
                badge.classList.add('badge-timeout');
                badge.innerHTML = '<i class="fas fa-sign-out-alt"></i> TIME OUT';
                photo.classList.add('photo-glow-teal');
                timeEl.classList.add('time-teal');
                reasonEl.style.display = 'none';
            } else if (data.status === 'suspended') {
                card.classList.add('card-suspended');
                badge.classList.add('badge-suspended');
                badge.innerHTML = '<i class="fas fa-ban"></i> ACCESS DENIED — SUSPENDED';
                photo.classList.add('photo-glow-red');
                timeEl.classList.add('time-red');
                if (data.suspension_reason) {
                    reasonEl.textContent = 'Reason: ' + data.suspension_reason;
                    reasonEl.style.display = 'block';
                } else {
                    reasonEl.style.display = 'none';
                }
            }

            i.style.display = 'none';
            s.style.display = 'flex';
            lastState = data.status;
        }

        // ── Poll Server ──────────────────────────────────────────────────────────
        function poll() {
            fetch('student_display.php?action=latest&_=' + Date.now())
                .then(r => r.json())
                .then(data => {
                    if (data.status === 'idle') {
                        showIdle();
                    } else {
                        showScan(data);
                    }
                })
                .catch(() => { /* silent fail — keep current display */ });
        }

        poll();
        setInterval(poll, 2000);

        // ── Fullscreen ────────────────────────────────────────────────────────────
        function toggleFullscreen() {
            if (!document.fullscreenElement) {
                document.documentElement.requestFullscreen().catch(() => { });
            } else {
                document.exitFullscreen().catch(() => { });
            }
        }

        // Update button icon & label when fullscreen state changes
        document.addEventListener('fullscreenchange', function () {
            const icon = document.getElementById('fsIcon');
            const btn = document.getElementById('fsBtn');
            if (document.fullscreenElement) {
                icon.className = 'fas fa-compress';
                btn.innerHTML = '<i class="fas fa-compress" id="fsIcon"></i> Exit Fullscreen';
            } else {
                icon.className = 'fas fa-expand';
                btn.innerHTML = '<i class="fas fa-expand" id="fsIcon"></i> Fullscreen';
            }
        });

        // Press F to toggle fullscreen
        document.addEventListener('keydown', function (e) {
            if (e.key === 'f' || e.key === 'F') toggleFullscreen();
        });
    </script>
</body>

</html>