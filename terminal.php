<?php




require_once 'db_config.php';

require_once 'auth.php';


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'scan_rfid') {
    requireLogin(true);
    ob_start(); 
    header('Content-Type: application/json');

    
    mysqli_query($connection,
        "CREATE TABLE IF NOT EXISTS scan_log (
            id               INT AUTO_INCREMENT PRIMARY KEY,
            student_id       INT NOT NULL,
            student_name     VARCHAR(100) NOT NULL,
            photo            VARCHAR(255) DEFAULT NULL,
            year_level       VARCHAR(20)  DEFAULT NULL,
            section          VARCHAR(50)  DEFAULT NULL,
            scan_type        ENUM('time_in','time_out','suspended') NOT NULL,
            suspension_reason VARCHAR(255) DEFAULT NULL,
            scanned_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX (scanned_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    
    function logScan($conn, $student, $type) {
        $sid    = (int)($student['id'] ?? 0);
        $name   = mysqli_real_escape_string($conn, $student['name'] ?? '');
        $photo  = mysqli_real_escape_string($conn, $student['photo'] ?? '');
        $yr     = mysqli_real_escape_string($conn, $student['year_level'] ?? '');
        $sec    = mysqli_real_escape_string($conn, $student['section'] ?? '');
        $reason = mysqli_real_escape_string($conn, $student['suspension_reason'] ?? '');
        $t      = mysqli_real_escape_string($conn, $type);
        mysqli_query($conn,
            "INSERT INTO scan_log (student_id,student_name,photo,year_level,section,scan_type,suspension_reason)
             VALUES ($sid,'$name','$photo','$yr','$sec','$t','$reason')");
    }

    
    $rfid_uid = mysqli_real_escape_string($connection, trim($_POST['rfid_uid'] ?? ''));

    
    if (empty($rfid_uid)) {
        echo json_encode([
            'status' => 'error',
            'message' => 'No RFID data received.',
            'type' => 'invalid'
        ]);
        exit();
    }

    
    $search_query = "SELECT id, name, lrn, section, year_level, photo, guardian_name, contact_number, is_suspended, suspension_reason FROM students WHERE rfid_uid = '$rfid_uid' LIMIT 1";
    $search_result = mysqli_query($connection, $search_query);

    if (mysqli_num_rows($search_result) === 0) {
        
        echo json_encode([
            'status' => 'error',
            'message' => 'RFID card not registered in the system.',
            'type' => 'unregistered'
        ]);
        exit();
    }

    
    $student = mysqli_fetch_assoc($search_result);
    $student_id = $student['id'];
    $student_name = $student['name'];
    $student_photo = $student['photo'];
    $student_lrn = $student['lrn'];
    $student_section = $student['section'];
    $student_year = $student['year_level'];

    
    if (!empty($student['is_suspended']) && (int)$student['is_suspended'] === 1) {
        ob_end_clean();
        $susp_raw_photo = $student['photo'] ?? '';
        $susp_photo_path = (!empty($susp_raw_photo) && file_exists("uploads/students/" . $susp_raw_photo))
            ? "uploads/students/" . htmlspecialchars($susp_raw_photo)
            : 'assets/images/default-student.png';

        
        logScan($connection, $student, 'suspended');

        echo json_encode([
            'status'  => 'error',
            'type'    => 'suspended',
            'message' => 'This student is currently suspended and is not allowed to enter the school.',
            'student' => [
                'name'       => $student['name'],
                'photo'      => $susp_photo_path,
                'section'    => $student['section'],
                'year_level' => $student['year_level'],
                'reason'     => $student['suspension_reason'] ?? ''
            ]
        ]);
        exit();
    }

    $time_in_status = 'Present';

    
    $today = date('Y-m-d');
    $check_attendance_query = "SELECT id, time_in, time_out, status FROM attendance WHERE student_id = $student_id AND attendance_date = '$today' LIMIT 1";
    $check_attendance_result = mysqli_query($connection, $check_attendance_query);

    $attendance_status = null;
    $time_display = date('h:i:s A');
    $is_first_tap = true;
    $day_status = null;
    $sms_sent = false;
    $sms_error = null;

    if (mysqli_num_rows($check_attendance_result) > 0) {
        $existing_attendance = mysqli_fetch_assoc($check_attendance_result);
        $is_first_tap = false;

        
        if (empty($existing_attendance['time_in'])) {
            $update_query = "UPDATE attendance SET time_in = CURTIME(), status = '$time_in_status' WHERE id = " . (int)$existing_attendance['id'];
            mysqli_query($connection, $update_query);
            $attendance_status = 'Time In';
            $day_status = $time_in_status;
            logScan($connection, $student, 'time_in');
        } elseif (empty($existing_attendance['time_out'])) {
            
            $update_query = "UPDATE attendance SET time_out = CURTIME() WHERE id = " . (int)$existing_attendance['id'];
            mysqli_query($connection, $update_query);
            $attendance_status = 'Time Out';
            $day_status = $existing_attendance['status'] ?? null;
            logScan($connection, $student, 'time_out');
        } else {
            
            echo json_encode([
                'status' => 'error',
                'message' => 'Attendance already completed for today (Time In and Time Out already recorded).',
                'type' => 'already_completed'
            ]);
            exit();
        }
    } else {
        
        $insert_query = "INSERT INTO attendance (student_id, attendance_date, time_in, status) VALUES ($student_id, '$today', CURTIME(), '$time_in_status')";

        try {
            mysqli_query($connection, $insert_query);
        } catch (Throwable $e) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to record attendance.',
                'type' => 'database_error'
            ]);
            exit();
        }

        $attendance_status = 'Time In';
        $day_status = $time_in_status;
        logScan($connection, $student, 'time_in');
    }

    if ($day_status === null) {
        $day_status = $time_in_status;
    }

    
    $student_contact = $student['contact_number'] ?? '';
    $dongle_ip    = '192.168.100.1';
    $sms_timein   = 'GuardianLink: {name} has safely entered {school} at {time}.';
    $sms_timeout  = 'GuardianLink: {name} has exited {school} at {time}.';
    $school_name  = 'ACNHS-SHS';

    $cfg_res = mysqli_query($connection, "SELECT `key`, `value` FROM system_settings WHERE `key` IN ('dongle_ip','sms_timein_msg','sms_timeout_msg','school_name')");
    if ($cfg_res) {
        while ($cfg_row = mysqli_fetch_assoc($cfg_res)) {
            switch ($cfg_row['key']) {
                case 'dongle_ip':      $dongle_ip    = $cfg_row['value']; break;
                case 'sms_timein_msg':    $sms_timein   = $cfg_row['value']; break;
                case 'sms_timeout_msg':   $sms_timeout  = $cfg_row['value']; break;
                case 'school_name':       $school_name  = $cfg_row['value']; break;
            }
        }
    }

    if (!empty($student_contact) && !empty($dongle_ip)) {
        $ts  = date('h:i A');
        $tpl = ($attendance_status === 'Time In') ? $sms_timein : $sms_timeout;
        $sms_message = str_replace(['{name}', '{school}', '{time}'], [$student_name, $school_name, $ts], $tpl);
        $sms_sent = dongleSendSms($student_contact, $sms_message, $sms_error, $dongle_ip);
    }

    
    $photo_path = !empty($student_photo) && file_exists("uploads/students/" . $student_photo) 
        ? "uploads/students/" . htmlspecialchars($student_photo)
        : "assets/images/default-student.png";

    
    ob_end_clean(); 
    echo json_encode([
        'status' => 'success',
        'message' => 'Welcome, ' . $student_name . '!',
        'student' => [
            'id' => $student_id,
            'name' => $student_name,
            'lrn' => $student_lrn,
            'section' => $student_section,
            'year_level' => $student_year,
            'photo' => $photo_path,
            'guardian_name' => $student['guardian_name'],
            'contact_number' => $student['contact_number']
        ],
        'attendance_status' => $attendance_status,
        'day_status' => $day_status,
        'time' => $time_display,
        'is_first_tap' => $is_first_tap,
        'sms' => [
            'attempted' => !empty($student_contact) && !empty($dongle_ip),
            'sent' => $sms_sent,
            'error' => $sms_error
        ]
    ]);
    exit();
}


if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_live_logs') {
    requireLogin(true);
    header('Content-Type: application/json');

    $today = date('Y-m-d');
    $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 10;

    $logs_query = "
        SELECT 
            a.id,
            a.student_id,
            a.time_in,
            a.time_out,
            a.status,
            s.name,
            s.lrn,
            s.year_level,
            s.section
        FROM attendance a
        JOIN students s ON a.student_id = s.id
        WHERE a.attendance_date = '$today'
        ORDER BY a.id DESC
        LIMIT $limit
    ";

    $logs_result = mysqli_query($connection, $logs_query);
    $logs = [];

    while ($row = mysqli_fetch_assoc($logs_result)) {
        $logs[] = [
            'id'         => $row['id'],
            'name'       => $row['name'],
            'lrn'        => $row['lrn'],
            'year_level' => $row['year_level'],
            'section'    => $row['section'],
            'time_in'    => $row['time_in'],
            'time_out'   => $row['time_out'],
            'status'     => $row['status']
        ];
    }

    echo json_encode($logs);
    exit();
}


$pageTitle = 'Attendance Terminal';
if (isset($_GET['kiosk']) && (string)$_GET['kiosk'] === '1') {
    $kioskMode = true;
}
requireLogin(false);
include_once 'header.php';
?>

    <!-- Attendance Terminal Content -->
    <div class="terminal-container">
        <?php if (isset($kioskMode) && $kioskMode): ?>
            <div class="kiosk-controls">
                <button type="button" class="btn btn-sm" style="background: var(--jasmine-green); color: var(--primary-dark);" onclick="toggleFullscreen()">
                    <i class="fas fa-expand"></i> Fullscreen
                </button>
                <a class="btn btn-sm btn-outline-secondary" href="terminal.php" style="background: rgba(255,255,255,0.85);">
                    <i class="fas fa-times"></i> Exit
                </a>
            </div>
        <?php endif; ?>
        <!-- RFID Input (Hidden, Always Focused) -->
        <input 
            type="text" 
            id="rfidInput" 
            class="rfid-input-hidden" 
            placeholder="Scan RFID Card"
            autofocus
            autocomplete="off"
        >

        <div class="terminal-wrapper">
            <!-- Left Column: Student Information Display -->
            <div class="terminal-left">
                <!-- Student Card -->
                <div class="student-display-card" id="studentCard">
                    <!-- Default / Welcome State -->
                    <div class="student-display-default" id="defaultDisplay">
                        <div class="welcome-icon">
                            <i class="fas fa-qrcode"></i>
                        </div>
                        <h2 class="welcome-text">Welcome to Attendance Terminal</h2>
                        <p class="welcome-subtext">Please scan your RFID card to record attendance</p>
                        <div class="scanning-indicator">
                            <span class="pulse-dot"></span>
                            <span>Waiting for RFID scan...</span>
                        </div>
                    </div>

                    <!-- Student Information State (Hidden by default) -->
                    <div class="student-display-info" id="studentInfo" style="display: none;">
                        <!-- Student Photo -->
                        <div class="student-photo-container">
                            <img id="studentPhoto" src="" alt="Student Photo" class="student-photo">
                        </div>

                        <!-- Student Name (Large & Bold) -->
                        <h1 class="student-name" id="studentName"></h1>

                        <!-- Student Details -->
                        <div class="student-details-grid">
                            <div class="detail-item">
                                <span class="detail-label">LRN</span>
                                <span class="detail-value" id="studentLRN"></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Section</span>
                                <span class="detail-value" id="studentSection"></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Year Level</span>
                                <span class="detail-value" id="studentYear"></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Guardian</span>
                                <span class="detail-value" id="studentGuardian"></span>
                            </div>
                        </div>

                        <!-- Attendance Status Badge -->
                        <div class="attendance-status" id="attendanceStatus">
                            <span id="statusText" class="status-badge status-present">Present</span>
                            <span id="timeDisplay" class="time-display"></span>
                        </div>

                        <!-- SMS Status -->
                        <div id="smsIndicator" class="sms-indicator" style="display:none;">
                            <i class="fas fa-sms" id="smsIcon"></i>
                            <span id="smsText">SMS sent to guardian</span>
                        </div>

                        <!-- Auto-Hide Timer Info -->
                        <p class="info-text">This display will clear in <span id="countdown">8</span> seconds...</p>
                    </div>
                </div>

            </div>

            <!-- Right Column: Live Logs -->
            <div class="terminal-right">
                <!-- Live Clock -->
                <div class="live-clock-bar">
                    <div class="clock-left">
                        <i class="fas fa-calendar-day"></i>
                        <span id="logsDate"></span>
                    </div>
                    <div id="liveClock" class="live-clock-time">--:--:-- --</div>
                    <button id="fullscreenBtn" onclick="toggleFullscreen()"
                        title="Toggle Fullscreen"
                        style="background: var(--jasmine-green); border: none; border-radius: 8px;
                               padding: 6px 14px; cursor: pointer; font-size: 13px; font-weight: 700;
                               color: var(--primary-dark); display: flex; align-items: center; gap: 6px;
                               transition: background 0.2s;">
                        <i class="fas fa-expand" id="fullscreenIcon"></i>
                        <span id="fullscreenLabel">Fullscreen</span>
                    </button>
                </div>

                <div class="logs-card">
                    <div class="logs-header">
                        <h3 class="logs-title">
                            <i class="fas fa-history"></i>
                            Today's Attendance Log
                        </h3>
                        <div class="campus-pop" title="Students currently inside campus">
                            <i class="fas fa-school"></i>
                            <span id="campusPop">0</span> inside
                        </div>
                    </div>

                    <div class="logs-table-wrapper">
                        <table class="logs-table">
                            <thead>
                                <tr>
                                    <th>Time In</th>
                                    <th>Student Name</th>
                                    <th>Year / Section</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody id="logsTableBody">
                                <tr class="no-logs">
                                    <td colspan="4" style="text-align: center; padding: 30px;">
                                        <p style="color: #999; margin: 0;">
                                            <i class="fas fa-inbox"></i><br>
                                            No attendance records yet
                                        </p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Logs Statistics -->
                    <div class="logs-stats">
                        <div class="stat">
                            <span class="stat-label">Total Today</span>
                            <span class="stat-value" id="totalTaps">0</span>
                        </div>
                        <div class="stat">
                            <span class="stat-label">Present</span>
                            <span class="stat-value" id="presentCount" style="color: #4caf50;">0</span>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Student-Facing Fullscreen Scan Overlay -->
    <div id="scanOverlay" style="
        display:none; position:fixed; inset:0; z-index:9999;
        background:rgba(0,0,0,0.82); backdrop-filter:blur(6px);
        align-items:center; justify-content:center;
        cursor:pointer;">
        <div id="scanOverlayBox" style="
            background:white; border-radius:24px; padding:48px 56px;
            text-align:center; max-width:480px; width:90%;
            border-top:6px solid var(--jasmine-green);
            animation:overlayPop .3s ease;
            box-shadow:0 24px 60px rgba(0,0,0,.35);">
            <img id="overlayPhoto" src="" alt=""
                 style="width:110px;height:110px;border-radius:50%;object-fit:cover;
                        border:4px solid var(--jasmine-green);margin-bottom:18px;">
            <div id="overlayStatusIcon" style="font-size:36px;margin-bottom:8px;">✅</div>
            <div id="overlayStatus" style="font-size:20px;font-weight:800;color:#2d5016;margin-bottom:6px;">
                Attendance Recorded
            </div>
            <div id="overlayName" style="font-size:28px;font-weight:900;color:var(--primary-dark);margin-bottom:4px;"></div>
            <div id="overlayTime" style="font-size:15px;color:#888;margin-bottom:20px;"></div>
            <div style="font-size:13px;color:#bbb;">
                Tap anywhere to dismiss &nbsp;·&nbsp; auto-closes in <span id="overlayCountdown">5</span>s
            </div>
        </div>
    </div>

    <!-- Styles for Terminal -->
    <style>
        /* Terminal Layout */
        .terminal-container {
            padding: 0;
            margin-left: -30px;
            margin-right: -30px;
            margin-top: -30px;
            margin-bottom: -30px;
            width: calc(100% + 60px);
            height: 100vh;
            background: var(--ivory-cream);
            overflow: hidden;
        }

        <?php if (isset($kioskMode) && $kioskMode): ?>
        .terminal-container {
            margin: 0;
            width: 100%;
            height: 100vh;
        }
        <?php endif; ?>

        .kiosk-controls {
            position: fixed;
            top: 12px;
            right: 12px;
            z-index: 2000;
            display: flex;
            gap: 10px;
        }

        .kiosk-controls .btn {
            border-radius: 10px;
            font-weight: 700;
        }

        .rfid-input-hidden {
            position: fixed;
            top: -9999px;
            left: -9999px;
            width: 1px;
            height: 1px;
            opacity: 0;
            z-index: -9999;
        }

        .terminal-wrapper {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            height: 100vh;
            padding: 30px;
            overflow-y: auto;
        }

        /* Left Column - Student Display */
        .terminal-left {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .student-display-card {
            background: white;
            border-radius: 16px;
            box-shadow: var(--shadow-medium);
            padding: 40px;
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            min-height: 500px;
            transition: all 0.3s ease;
            border: 3px solid transparent;
        }

        .student-display-card.has-student {
            border-color: var(--jasmine-green);
        }

        /* Default Display */
        .student-display-default {
            text-align: center;
            animation: fadeIn 0.5s ease;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
            }
            to {
                opacity: 1;
            }
        }

        .welcome-icon {
            font-size: 80px;
            color: var(--jasmine-green);
            margin-bottom: 20px;
            animation: pulse-icon 2s ease-in-out infinite;
        }

        @keyframes pulse-icon {
            0%, 100% {
                transform: scale(1);
                opacity: 0.8;
            }
            50% {
                transform: scale(1.1);
                opacity: 1;
            }
        }

        .welcome-text {
            font-size: 32px;
            font-weight: 700;
            color: var(--primary-dark);
            margin: 0 0 10px 0;
        }

        .welcome-subtext {
            font-size: 16px;
            color: #666;
            margin: 0 0 30px 0;
        }

        .scanning-indicator {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            font-size: 14px;
            color: var(--primary-dark);
            margin-top: 30px;
        }

        .pulse-dot {
            width: 12px;
            height: 12px;
            background-color: var(--jasmine-green);
            border-radius: 50%;
            animation: pulse 2s ease-in-out infinite;
        }

        @keyframes pulse {
            0%, 100% {
                opacity: 1;
                transform: scale(1);
            }
            50% {
                opacity: 0.5;
                transform: scale(1.2);
            }
        }

        /* Student Information Display */
        .student-display-info {
            display: flex;
            flex-direction: column;
            align-items: center;
            width: 100%;
            animation: slideUp 0.3s ease;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .student-photo-container {
            margin-bottom: 30px;
        }

        .student-photo {
            width: 140px;
            height: 140px;
            border-radius: 12px;
            object-fit: cover;
            box-shadow: 0 6px 16px rgba(0, 0, 0, 0.15);
            border: 4px solid var(--jasmine-green);
        }

        /* Student Name - VERY LARGE & BOLD */
        .student-name {
            font-size: 56px;
            font-weight: 800;
            color: var(--primary-dark);
            margin: 0 0 30px 0;
            text-align: center;
            line-height: 1.1;
            letter-spacing: -1px;
            word-break: break-word;
        }

        /* Student Details Grid */
        .student-details-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            width: 100%;
            margin-bottom: 30px;
        }

        .detail-item {
            background: #f9f9f9;
            padding: 15px;
            border-radius: 10px;
            border-left: 4px solid var(--jasmine-green);
        }

        .detail-label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            color: #999;
            letter-spacing: 1px;
            margin-bottom: 5px;
        }

        .detail-value {
            display: block;
            font-size: 16px;
            font-weight: 600;
            color: var(--primary-dark);
        }

        /* Attendance Status */
        .attendance-status {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            width: 100%;
            padding: 20px;
            background: rgba(226, 234, 177, 0.3);
            border-radius: 10px;
            margin-bottom: 20px;
        }

        .status-badge {
            display: inline-block;
            padding: 10px 25px;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .status-present {
            background: linear-gradient(135deg, var(--jasmine-green), #d4e0a1);
            color: var(--primary-dark);
        }

        .status-timeout {
            background: linear-gradient(135deg, #4caf50, #66bb6a);
            color: white;
        }

        .time-display {
            font-size: 18px;
            font-weight: 600;
            color: var(--primary-dark);
        }

        .info-text {
            font-size: 13px;
            color: #999;
            margin: 0;
            text-align: center;
        }



        /* Right Column - Live Logs */
        .terminal-right {
            display: flex;
            flex-direction: column;
        }

        .logs-card {
            background: white;
            border-radius: 16px;
            box-shadow: var(--shadow-medium);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            flex: 1;
        }

        .logs-header {
            background: linear-gradient(135deg, var(--jasmine-green), #d4e0a1);
            padding: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 3px solid var(--jasmine-green);
        }

        .logs-title {
            font-size: 18px;
            font-weight: 700;
            color: var(--primary-dark);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .logs-title i {
            font-size: 20px;
        }

        .logs-date {
            font-size: 13px;
            font-weight: 600;
            color: rgba(45, 80, 22, 0.7);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Logs Table */
        .logs-table-wrapper {
            flex: 1;
            overflow-y: auto;
            border-bottom: 2px solid var(--border-light);
        }

        .logs-table-wrapper::-webkit-scrollbar {
            width: 6px;
        }

        .logs-table-wrapper::-webkit-scrollbar-track {
            background: #f5f5f5;
        }

        .logs-table-wrapper::-webkit-scrollbar-thumb {
            background: rgba(226, 234, 177, 0.6);
            border-radius: 3px;
        }

        .logs-table {
            width: 100%;
            border-collapse: collapse;
        }

        .logs-table thead tr {
            background: #f9f9f9;
            border-bottom: 2px solid var(--border-light);
        }

        .logs-table th {
            padding: 15px;
            text-align: left;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            color: #999;
            letter-spacing: 0.5px;
        }

        .logs-table tbody tr {
            border-bottom: 1px solid var(--border-light);
            transition: background-color 0.2s ease;
        }

        .logs-table tbody tr:hover {
            background-color: #f9f9f9;
        }

        .logs-table tbody tr.new-entry {
            background: rgba(226, 234, 177, 0.2);
            animation: highlightRow 1s ease;
        }

        @keyframes highlightRow {
            0% {
                background: rgba(226, 234, 177, 0.5);
            }
            100% {
                background: rgba(226, 234, 177, 0.2);
            }
        }

        .logs-table td {
            padding: 12px 15px;
            font-size: 14px;
            color: var(--text-dark);
        }

        .logs-table td:first-child {
            font-weight: 600;
            color: var(--primary-dark);
            font-size: 13px;
        }

        .status-badge-log {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .status-badge-log.in {
            background: rgba(76, 175, 80, 0.2);
            color: #2e7d32;
        }

        .status-badge-log.out {
            background: rgba(33, 150, 243, 0.2);
            color: #1565c0;
        }

        .status-badge-log.late {
            background: rgba(255, 152, 0, 0.2);
            color: #e65100;
        }

        /* Live clock bar */
        .live-clock-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: white;
            border-radius: 12px;
            box-shadow: var(--shadow-soft);
            padding: 12px 20px;
            margin-bottom: 16px;
        }
        .clock-left {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            font-weight: 600;
            color: rgba(45,80,22,0.7);
        }
        .live-clock-time {
            font-size: 28px;
            font-weight: 800;
            color: var(--primary-dark);
            font-variant-numeric: tabular-nums;
            letter-spacing: 1px;
        }

        /* Campus population badge */
        .campus-pop {
            display: flex;
            align-items: center;
            gap: 7px;
            background: rgba(226,234,177,0.5);
            border-radius: 20px;
            padding: 5px 14px;
            font-size: 13px;
            font-weight: 700;
            color: var(--primary-dark);
        }

        /* SMS indicator */
        .sms-indicator {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 10px;
        }
        .sms-indicator.sent {
            background: rgba(76,175,80,0.15);
            color: #2e7d32;
        }
        .sms-indicator.failed {
            background: rgba(244,67,54,0.1);
            color: #c62828;
        }
        .sms-indicator.no-contact {
            background: rgba(0,0,0,0.05);
            color: #999;
        }
        .status-late {
            background: linear-gradient(135deg, #ff9800, #ffa726);
            color: white;
        }

        /* Logs Statistics */
        .logs-stats {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 0;
            padding: 0;
            border-top: 2px solid var(--border-light);
        }

        .stat {
            padding: 15px;
            border-right: 2px solid var(--border-light);
            text-align: center;
        }

        .stat:last-child {
            border-right: none;
        }

        .stat-label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            color: #999;
            margin-bottom: 5px;
            letter-spacing: 0.5px;
        }

        .stat-value {
            display: block;
            font-size: 28px;
            font-weight: 800;
            color: var(--primary-dark);
        }

        /* Responsive */
        @media (max-width: 1200px) {
            .terminal-wrapper {
                grid-template-columns: 1fr;
                height: auto;
            }

            .student-name {
                font-size: 42px;
            }
        }

        @media (max-width: 768px) {
            .terminal-container {
                margin-left: -20px;
                margin-right: -20px;
                width: calc(100% + 40px);
            }

            .student-name {
                font-size: 32px;
            }

            .student-details-grid {
                grid-template-columns: 1fr;
            }
        }

        @keyframes overlayPop {
            from { transform: scale(0.85); opacity: 0; }
            to   { transform: scale(1);    opacity: 1; }
        }
    </style>

    <!-- JavaScript for RFID Scanning -->
    <script>
        // Initialize Terminal
        document.addEventListener('DOMContentLoaded', function() {
            initializeTerminal();
            loadLiveLogs();
            setDisplayDate();
            startLiveClock();
            focusRFIDInput();

            // Refresh logs every 5 seconds
            setInterval(loadLiveLogs, 5000);
        });

        // Live clock
        function startLiveClock() {
            function tick() {
                const now = new Date();
                const h = now.getHours();
                const m = now.getMinutes();
                const s = now.getSeconds();
                const ampm = h >= 12 ? 'PM' : 'AM';
                const hh = String(h % 12 || 12).padStart(2, '0');
                const mm = String(m).padStart(2, '0');
                const ss = String(s).padStart(2, '0');
                const el = document.getElementById('liveClock');
                if (el) el.textContent = `${hh}:${mm}:${ss} ${ampm}`;
            }
            tick();
            setInterval(tick, 1000);
        }

        // Initialize Terminal
        function initializeTerminal() {
            const rfidInput = document.getElementById('rfidInput');

            rfidInput.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    const rfidUid = rfidInput.value.trim();

                    if (rfidUid.length > 0) {
                        scanRFID(rfidUid);
                        rfidInput.value = '';
                    }
                }
            });
        }

        // Scan RFID Card
        let isScanning = false;
        let scanCooldownTimer = null;

        function scanRFID(rfidUid) {
            // Prevent concurrent / double scans
            if (isScanning) return;
            isScanning = true;

            // Clear any previous cooldown and start a new one
            if (scanCooldownTimer) clearTimeout(scanCooldownTimer);

            // Show loading state
            const studentCard = document.getElementById('studentCard');
            studentCard.classList.add('loading');

            const formData = new FormData();
            formData.append('action', 'scan_rfid');
            formData.append('rfid_uid', rfidUid);

            fetch('terminal.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.text())
            .then(raw => {
                let data;
                try {
                    data = JSON.parse(raw);
                } catch (e) {
                    console.error('Non-JSON response from server:', raw);
                    displayError('Server error. Please refresh the page and try again.', 'error');
                    playErrorSound();
                    studentCard.classList.remove('loading');
                    focusRFIDInput();
                    return;
                }

                if (data.status === 'success') {
                    displayStudentInfo(data.student, data.attendance_status, data.time, data.day_status, data.sms);
                    playSuccessSound();
                    showWelcomeNotification(data.student.name, data.attendance_status, data.day_status);
                } else if (data.type === 'suspended') {
                    displaySuspendedOverlay(data.student);
                    playErrorSound();
                } else {
                    displayError(data.message, data.type);
                    playErrorSound();
                }

                studentCard.classList.remove('loading');
                loadLiveLogs();
                focusRFIDInput();
            })
            .catch(error => {
                console.error('Fetch error:', error);
                displayError('Network error. Check your connection.', 'error');
                playErrorSound();
                studentCard.classList.remove('loading');
                focusRFIDInput();
            })
            .finally(() => {
                // Release scan lock after 2.5s cooldown (prevents RFID reader double-fire)
                scanCooldownTimer = setTimeout(() => { isScanning = false; }, 2500);
            });
        }

        // Display Student Information
        function displayStudentInfo(student, status, time, dayStatus, sms) {
            const defaultDisplay = document.getElementById('defaultDisplay');
            const studentInfo = document.getElementById('studentInfo');
            const studentCard = document.getElementById('studentCard');

            // Populate student data
            document.getElementById('studentPhoto').src = student.photo;
            document.getElementById('studentName').textContent = student.name;
            document.getElementById('studentLRN').textContent = student.lrn;
            document.getElementById('studentSection').textContent = student.section;
            document.getElementById('studentYear').textContent = student.year_level;
            document.getElementById('studentGuardian').textContent = student.guardian_name || 'N/A';

            // Update status badge
            const statusText = document.getElementById('statusText');
            const timeDisplay = document.getElementById('timeDisplay');

            if (status === 'Time In') {
                statusText.textContent = '✓ Time In';
                statusText.className = 'status-badge status-present';
            } else {
                statusText.textContent = '✓ Time Out';
                statusText.className = 'status-badge status-timeout';
            }

            timeDisplay.textContent = time;

            // SMS indicator
            const smsEl = document.getElementById('smsIndicator');
            const smsIcon = document.getElementById('smsIcon');
            const smsTextEl = document.getElementById('smsText');
            if (sms && sms.attempted) {
                smsEl.style.display = 'flex';
                if (sms.sent) {
                    smsEl.className = 'sms-indicator sent';
                    smsIcon.className = 'fas fa-check-circle';
                    smsTextEl.textContent = 'SMS sent to guardian';
                } else {
                    smsEl.className = 'sms-indicator failed';
                    smsIcon.className = 'fas fa-times-circle';
                    smsTextEl.textContent = 'SMS failed: ' + (sms.error || 'Unknown error');
                }
            } else {
                smsEl.style.display = 'flex';
                smsEl.className = 'sms-indicator no-contact';
                smsIcon.className = 'fas fa-comment-slash';
                smsTextEl.textContent = 'No contact number on file';
            }

            // Toggle displays
            defaultDisplay.style.display = 'none';
            studentInfo.style.display = 'flex';
            studentCard.classList.add('has-student');

            // Start countdown and auto-hide
            let countdown = 8;
            const countdownEl = document.getElementById('countdown');

            // Show student-facing overlay
            showScanOverlay(student, status, time, dayStatus);

            const countdownInterval = setInterval(() => {
                countdown--;
                countdownEl.textContent = countdown;

                if (countdown <= 0) {
                    clearInterval(countdownInterval);
                    defaultDisplay.style.display = 'block';
                    studentInfo.style.display = 'none';
                    smsEl.style.display = 'none';
                    studentCard.classList.remove('has-student');
                }
            }, 1000);
        }

        // Show student-facing confirmation overlay
        let overlayTimer = null;
        function showScanOverlay(student, status, time, dayStatus) {
            const overlay = document.getElementById('scanOverlay');
            const box     = document.getElementById('scanOverlayBox');

            document.getElementById('overlayPhoto').src   = student.photo || 'assets/images/default-student.png';
            document.getElementById('overlayName').textContent = student.name;
            document.getElementById('overlayDetails').textContent =
                student.year_level + ' â€” ' + student.section;
            document.getElementById('overlayTime').textContent = time;

            const statusEl   = document.getElementById('overlayStatus');
            const iconEl     = document.getElementById('overlayStatusIcon');
            const overlayBox = document.getElementById('scanOverlayBox');

            if (status === 'Time Out') {
                statusEl.textContent          = 'âœ“ Time Out Recorded';
                statusEl.style.color          = '#1565c0';
                iconEl.textContent            = 'ðŸ”µ';
                overlayBox.style.borderTop    = '6px solid #2196f3';
            } else if (false) { // Late removed
                statusEl.textContent          = 'âš  Late â€” Attendance Recorded';
                statusEl.style.color          = '#e65100';
                iconEl.textContent            = 'âš ï¸';
                overlayBox.style.borderTop    = '6px solid #ff9800';
            } else {
                statusEl.textContent          = 'âœ“ Attendance Recorded';
                statusEl.style.color          = '#2d5016';
                iconEl.textContent            = 'âœ…';
                overlayBox.style.borderTop    = '6px solid #E2EAB1';
            }

            overlay.style.display = 'flex';
            // re-trigger animation
            box.style.animation = 'none';
            box.offsetHeight;
            box.style.animation = 'overlayPop .3s ease';

            let cd = 5;
            document.getElementById('overlayCountdown').textContent = cd;
            if (overlayTimer) clearInterval(overlayTimer);
            overlayTimer = setInterval(() => {
                cd--;
                document.getElementById('overlayCountdown').textContent = cd;
                if (cd <= 0) {
                    clearInterval(overlayTimer);
                    overlay.style.display = 'none';
                }
            }, 1000);
        }

        // Tap overlay to dismiss early
        document.getElementById('scanOverlay').addEventListener('click', function() {
            if (overlayTimer) clearInterval(overlayTimer);
            this.style.display = 'none';
        });

        // Display Error
        function displayError(message, type) {
            let title = 'Error';
            let icon = 'error';

            if (type === 'unregistered') {
                title = 'Card Not Registered';
                icon = 'warning';
            } else if (type === 'database_error') {
                title = 'System Error';
            }

            Swal.fire({
                icon: icon,
                title: title,
                text: message,
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 4000,
                timerProgressBar: true
            });
        }

        // Display SUSPENDED full-screen overlay
        function displaySuspendedOverlay(student) {
            const overlay = document.getElementById('scanOverlay');
            const box     = document.getElementById('scanOverlayBox');

            // Photo
            document.getElementById('overlayPhoto').src =
                student.photo ? student.photo : 'assets/images/default-student.png';
            document.getElementById('overlayPhoto').style.border = '4px solid #d32f2f';

            // Icon + status
            document.getElementById('overlayStatusIcon').textContent = '🚫';
            const statusEl = document.getElementById('overlayStatus');
            statusEl.textContent = 'ACCESS DENIED — SUSPENDED';
            statusEl.style.color = '#d32f2f';

            // Name + detail
            document.getElementById('overlayName').textContent = student.name;
            document.getElementById('overlayName').style.color = '#d32f2f';

            const reasonText = student.reason
                ? 'Reason: ' + student.reason
                : student.year_level + ' — ' + student.section;
            document.getElementById('overlayTime').textContent = reasonText;
            document.getElementById('overlayTime').style.color = '#c62828';

            // Red border on box
            box.style.borderTop = '6px solid #d32f2f';

            // Show overlay + countdown (8s)
            overlay.style.display = 'flex';
            box.style.animation = 'none';
            box.offsetHeight;
            box.style.animation = 'overlayPop .3s ease';

            let cd = 8;
            document.getElementById('overlayCountdown').textContent = cd;
            if (overlayTimer) clearInterval(overlayTimer);
            overlayTimer = setInterval(() => {
                cd--;
                document.getElementById('overlayCountdown').textContent = cd;
                if (cd <= 0) {
                    clearInterval(overlayTimer);
                    overlay.style.display = 'none';
                    // Reset styles for next successful scan
                    document.getElementById('overlayPhoto').style.border = '4px solid var(--jasmine-green)';
                    document.getElementById('overlayName').style.color = 'var(--primary-dark)';
                    document.getElementById('overlayTime').style.color = '#888';
                    box.style.borderTop = '6px solid var(--jasmine-green)';
                }
            }, 1000);
        }

        // Load Live Logs
        function loadLiveLogs() {
            fetch('terminal.php?action=get_live_logs&limit=20')
            .then(response => response.json())
            .then(logs => {
                updateLogsTable(logs);
                updateStatistics(logs);
            })
            .catch(error => console.error('Error loading logs:', error));
        }

        // Update Logs Table
        function updateLogsTable(logs) {
            const tbody = document.getElementById('logsTableBody');

            if (logs.length === 0) {
                tbody.innerHTML = `
                    <tr class="no-logs">
                        <td colspan="4" style="text-align: center; padding: 30px;">
                            <p style="color: #999; margin: 0;">
                                <i class="fas fa-inbox"></i><br>
                                No attendance records yet
                            </p>
                        </td>
                    </tr>
                `;
                return;
            }

            tbody.innerHTML = logs.map((log, index) => {
                const statusClass = log.time_out ? 'out' : 'in';
                const statusLabel = log.time_out ? 'Time Out' : 'Time In';
                return `
                <tr class="${index === 0 ? 'new-entry' : ''}">
                    <td>${formatTime(log.time_in) || 'N/A'}</td>
                    <td>${log.name}</td>
                    <td style="font-size:12px;">${log.year_level}<br><span style="color:#999;">${log.section || ''}</span></td>
                    <td>
                        <span class="status-badge-log ${statusClass}">${statusLabel}</span>
                    </td>
                </tr>`;
            }).join('');
        }

        // Update Statistics
        function updateStatistics(logs) {
            document.getElementById('totalTaps').textContent = logs.length;
            document.getElementById('presentCount').textContent = logs.filter(l => l.status === 'Present').length;

            // Campus population: students with time_in but no time_out
            const inside = logs.filter(l => l.time_in && !l.time_out).length;
            document.getElementById('campusPop').textContent = inside;
        }

        // Format Time
        function formatTime(timeString) {
            if (!timeString) return null;
            const date = new Date('2000-01-01 ' + timeString);
            return date.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
        }

        // Set Display Date
        function setDisplayDate() {
            const today = new Date();
            const dateString = today.toLocaleDateString('en-US', { 
                weekday: 'long', 
                month: 'long', 
                day: 'numeric', 
                year: 'numeric' 
            });
            document.getElementById('logsDate').textContent = dateString;
        }

        // Play Success Sound
        function playSuccessSound() {
            const audioContext = new (window.AudioContext || window.webkitAudioContext)();
            const oscillator = audioContext.createOscillator();
            const gainNode = audioContext.createGain();

            oscillator.connect(gainNode);
            gainNode.connect(audioContext.destination);

            oscillator.frequency.setValueAtTime(800, audioContext.currentTime);
            oscillator.frequency.setValueAtTime(600, audioContext.currentTime + 0.1);
            gainNode.gain.setValueAtTime(0.3, audioContext.currentTime);
            gainNode.gain.exponentialRampToValueAtTime(0.01, audioContext.currentTime + 0.1);

            oscillator.start(audioContext.currentTime);
            oscillator.stop(audioContext.currentTime + 0.1);
        }

        // Play Error Sound
        function playErrorSound() {
            const audioContext = new (window.AudioContext || window.webkitAudioContext)();
            const oscillator = audioContext.createOscillator();
            const gainNode = audioContext.createGain();

            oscillator.connect(gainNode);
            gainNode.connect(audioContext.destination);

            oscillator.frequency.setValueAtTime(400, audioContext.currentTime);
            gainNode.gain.setValueAtTime(0.2, audioContext.currentTime);
            gainNode.gain.exponentialRampToValueAtTime(0.01, audioContext.currentTime + 0.2);

            oscillator.start(audioContext.currentTime);
            oscillator.stop(audioContext.currentTime + 0.2);
        }

        // Show Welcome Notification
        function showWelcomeNotification(name, status, dayStatus) {
            const isLate = false; // Late removed
            const message = status === 'Time In'
                ? (isLate ? `⚠ Late Entry: ${name}` : `Welcome, ${name}!`)
                : `Goodbye, ${name}!`;

            Swal.fire({
                icon: isLate ? 'warning' : 'success',
                title: message,
                toast: true,
                position: 'top-center',
                showConfirmButton: false,
                timer: 3000,
                didOpen: (toast) => {
                    toast.style.fontSize = '18px';
                    toast.style.fontWeight = '700';
                    if (isLate) toast.style.background = '#fff3e0';
                }
            });
        }

        // Focus RFID Input
        function focusRFIDInput() {
            document.getElementById('rfidInput').focus();
        }

        // Keep focus on RFID input
        document.addEventListener('click', function() {
            focusRFIDInput();
        });

        // Prevent default behaviors that might lose focus
        document.addEventListener('blur', function() {
            focusRFIDInput();
        });

        function toggleFullscreen() {
            const doc = document;
            const el  = document.documentElement;
            const icon  = document.getElementById('fullscreenIcon');
            const label = document.getElementById('fullscreenLabel');

            if (!doc.fullscreenElement) {
                if (el.requestFullscreen) el.requestFullscreen();
            } else {
                if (doc.exitFullscreen) doc.exitFullscreen();
            }
        }

        // Update button icon + hide/show sidebar whenever fullscreen state changes
        document.addEventListener('fullscreenchange', function() {
            const icon        = document.getElementById('fullscreenIcon');
            const label       = document.getElementById('fullscreenLabel');
            const sidebar     = document.getElementById('sidebar');
            const mainContent = document.querySelector('.main-content');

            if (document.fullscreenElement) {
                // Entering fullscreen — hide sidebar, stretch content
                if (icon)  icon.className    = 'fas fa-compress';
                if (label) label.textContent = 'Exit';
                if (sidebar)     sidebar.style.display     = 'none';
                if (mainContent) mainContent.style.marginLeft = '0';
            } else {
                // Exiting fullscreen — restore sidebar
                if (icon)  icon.className    = 'fas fa-expand';
                if (label) label.textContent = 'Fullscreen';
                if (sidebar)     sidebar.style.display     = '';
                if (mainContent) mainContent.style.marginLeft = '';
            }
        });
    </script>

</body>
</html>
