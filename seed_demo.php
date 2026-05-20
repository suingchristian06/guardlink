<?php

require_once 'db_config.php';
require_once 'auth.php';
requireLogin(false);

$log = [];
$today = date('Y-m-d');

$sections = [
    ['STEM-A',   'STEM',  'Grade 11'],
    ['STEM-B',   'STEM',  'Grade 11'],
    ['ABM-A',    'ABM',   'Grade 11'],
    ['HUMSS-A',  'HUMSS', 'Grade 11'],
    ['TVL-A',    'TVL',   'Grade 11'],
    ['STEM-A',   'STEM',  'Grade 12'],
    ['STEM-B',   'STEM',  'Grade 12'],
    ['ABM-A',    'ABM',   'Grade 12'],
    ['HUMSS-A',  'HUMSS', 'Grade 12'],
    ['TVL-A',    'TVL',   'Grade 12'],
];

$sec_added = 0;
foreach ($sections as [$name, $strand, $grade]) {
    $n = mysqli_real_escape_string($connection, $name);
    $st = mysqli_real_escape_string($connection, $strand);
    $g  = mysqli_real_escape_string($connection, $grade);
    $r = mysqli_query($connection,
        "INSERT IGNORE INTO sections (name, strand, year_level) VALUES ('$n','$st','$g')");
    if ($r && mysqli_affected_rows($connection) > 0) $sec_added++;
}
$log[] = "✅ Sections: $sec_added added (duplicates skipped).";

$students = [

    ['112345600001','Reyes, Maria Santos',        'Grade 11','STEM-A', 'Eduardo Reyes',    '09171234501','RFID10001001'],
    ['112345600002','Dela Cruz, Jose Antonio',    'Grade 11','STEM-A', 'Lourdes Dela Cruz','09181234502','RFID10001002'],
    ['112345600003','Santos, Ana Gabriela',        'Grade 11','STEM-A', 'Ramon Santos',     '09191234503','RFID10001003'],
    ['112345600004','Garcia, Miguel Andres',       'Grade 11','STEM-A', 'Teresita Garcia',  '09201234504','RFID10001004'],
    ['112345600005','Mendoza, Clarissa Joy',       'Grade 11','STEM-A', 'Roberto Mendoza',  '09211234505','RFID10001005'],

    ['112345600006','Villanueva, Patrick John',    'Grade 11','STEM-B', 'Marita Villanueva','09221234506','RFID10001006'],
    ['112345600007','Castillo, Angela Rose',       'Grade 11','STEM-B', 'Fernando Castillo','09231234507','RFID10001007'],
    ['112345600008','Ramos, Danilo Jr.',           'Grade 11','STEM-B', 'Gloria Ramos',     '09241234508','RFID10001008'],

    ['112345600009','Torres, Liza Mae',            'Grade 11','ABM-A',  'Alejandro Torres', '09251234509','RFID10001009'],
    ['112345600010','Flores, Bryan Carlo',         'Grade 11','ABM-A',  'Maricel Flores',   '09261234510','RFID10001010'],

    ['112345600011','Aquino, Sheena Marie',        'Grade 11','HUMSS-A','Nestor Aquino',    '09271234511','RFID10001011'],
    ['112345600012','Bautista, Jerome Luis',       'Grade 11','HUMSS-A','Corazon Bautista', '09281234512','RFID10001012'],

    ['112345600013','Cruz, Richelle Ann',          'Grade 11','TVL-A',  'Danilo Cruz',      '09291234513','RFID10001013'],
    ['112345600014','Hernandez, Mark Anthony',     'Grade 11','TVL-A',  'Felisa Hernandez', '09301234514','RFID10001014'],
    ['112345600015','Delos Santos, Kristine Joy',  'Grade 11','TVL-A',  'Rodrigo Delos Santos','09311234515','RFID10001015'],

    ['112345600016','Pascual, Rafael Enrique',     'Grade 12','STEM-A', 'Nora Pascual',     '09321234516','RFID10001016'],
    ['112345600017','Navarro, Camille Anne',       'Grade 12','STEM-A', 'Carlos Navarro',   '09331234517','RFID10001017'],
    ['112345600018','Morales, John Vincent',       'Grade 12','STEM-A', 'Leticia Morales',  '09341234518','RFID10001018'],
    ['112345600019','Salazar, Melissa Grace',      'Grade 12','STEM-A', 'Arsenio Salazar',  '09351234519','RFID10001019'],
    ['112345600020','Lim, Francis Xavier',         'Grade 12','STEM-A', 'Milagros Lim',     '09361234520','RFID10001020'],

    ['112345600021','Guevarra, Dianne Kristel',   'Grade 12','STEM-B', 'Renato Guevarra',  '09371234521','RFID10001021'],
    ['112345600022','Aguilar, Raymond Joseph',     'Grade 12','STEM-B', 'Caridad Aguilar',  '09381234522','RFID10001022'],

    ['112345600023','Soriano, Trisha Nicole',      'Grade 12','ABM-A',  'Arturo Soriano',   '09391234523','RFID10001023'],
    ['112345600024','Reyes, Lance Michael',        'Grade 12','ABM-A',  'Gloria Reyes',     '09401234524','RFID10001024'],
    ['112345600025','Batungbakal, April Joy',      'Grade 12','ABM-A',  'Benjamin Batungbakal','09411234525','RFID10001025'],

    ['112345600026','Valera, Sophia Beatriz',      'Grade 12','HUMSS-A','Jocelyn Valera',   '09421234526','RFID10001026'],
    ['112345600027','Tolentino, Edwin Jr.',        'Grade 12','HUMSS-A','Perla Tolentino',  '09431234527','RFID10001027'],

    ['112345600028','Macaraig, Jessa Mae',         'Grade 12','TVL-A',  'Virgilio Macaraig','09441234528','RFID10001028'],
    ['112345600029','Pangilinan, Nico Andre',      'Grade 12','TVL-A',  'Rosario Pangilinan','09451234529','RFID10001029'],
    ['112345600030','Bernardo, Katrina Louise',    'Grade 12','TVL-A',  'Manuel Bernardo',  '09461234530','RFID10001030'],
];

$stu_added = 0;
$old_date = date('Y-m-d H:i:s', strtotime('-4 months'));
foreach ($students as [$lrn, $name, $grade, $section, $guardian, $contact, $rfid]) {
    $lrn_s  = mysqli_real_escape_string($connection, $lrn);
    $name_s = mysqli_real_escape_string($connection, $name);
    $grd_s  = mysqli_real_escape_string($connection, $grade);
    $sec_s  = mysqli_real_escape_string($connection, $section);
    $gua_s  = mysqli_real_escape_string($connection, $guardian);
    $con_s  = mysqli_real_escape_string($connection, $contact);
    $rfi_s  = mysqli_real_escape_string($connection, $rfid);
    $old_s  = mysqli_real_escape_string($connection, $old_date);

    $r = mysqli_query($connection,
        "INSERT IGNORE INTO students (lrn,name,year_level,section,guardian_name,contact_number,rfid_uid,created_at,updated_at)
         VALUES ('$lrn_s','$name_s','$grd_s','$sec_s','$gua_s','$con_s','$rfi_s','$old_s','$old_s')");
    if ($r && mysqli_affected_rows($connection) > 0) $stu_added++;
}

mysqli_query($connection,
    "UPDATE students SET created_at='$old_s', updated_at='$old_s'
     WHERE lrn LIKE '1123456%' AND created_at > DATE_SUB(NOW(), INTERVAL 2 DAY)");
$log[] = "✅ Students: $stu_added added — backdated to 4 months ago (no NEW badge).";

$all_students = [];
$res = mysqli_query($connection,
    "SELECT id, name FROM students WHERE lrn LIKE '1123456%' ORDER BY id ASC");
if ($res) while ($row = mysqli_fetch_assoc($res)) $all_students[] = $row;

$time_ins = [
    '06:12:44','06:18:03','06:25:31','06:31:09','06:40:22',
    '06:47:55','06:52:18','06:58:04','07:01:33','07:05:47',
    '07:09:12','07:14:58','07:18:27','07:22:03','07:26:44',
    '07:28:11','07:30:09','07:35:22','07:41:38','07:48:50',
    '07:52:17','07:56:03','08:02:44','08:09:15',
];

$time_outs = [
    '16:05:22','16:12:08','16:18:44','16:25:17','16:30:09',
    '16:38:55','16:44:22','16:50:03','16:55:47','17:02:18',
    '17:08:34','17:14:02',
];

$att_added = 0;
$i = 0;
foreach ($all_students as $stu) {
    $sid = (int)$stu['id'];

    if ($i < count($time_ins)) {
        $tin   = $time_ins[$i];

        $tout  = ($i < count($time_outs)) ? "'".$time_outs[$i]."'" : 'NULL';
        $r = mysqli_query($connection,
            "INSERT IGNORE INTO attendance (student_id, attendance_date, time_in, time_out, status)
             VALUES ($sid, '$today', '$tin', $tout, 'Present')");
        if ($r && mysqli_affected_rows($connection) > 0) $att_added++;
    }

    $i++;
}
$log[] = "✅ Attendance: $att_added records added for today ($today).";
$log[] = "   → " . min(count($time_outs), count($all_students)) . " students: Time In + Time Out";
$log[] = "   → " . max(0, min(count($time_ins), count($all_students)) - count($time_outs)) . " students: Time In only (still inside)";
$log[] = "   → " . max(0, count($all_students) - count($time_ins)) . " students: Absent (no record)";

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Demo Seeder — GuardianLink</title>
    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <style>
        body { background:#f4f6f9; display:flex; align-items:center;
               justify-content:center; min-height:100vh; }
        .card { max-width:580px; width:100%; border-radius:16px;
                box-shadow:0 8px 32px rgba(0,0,0,0.1); border:none; }
        .card-header { background:linear-gradient(135deg,#E2EAB1,#d4e0a1);
                       border-radius:16px 16px 0 0; }
        pre { background:#f8f9fa; border-radius:10px; padding:16px;
              font-size:13px; line-height:1.8; }
    </style>
</head>
<body>
<div class="card">
    <div class="card-header p-4">
        <h5 class="mb-0 fw-800" style="color:#2d5016;">
            🌱 GuardianLink — Demo Data Seeder
        </h5>
        <div style="font-size:13px;color:#4a7a2a;margin-top:4px;">
            Results for <strong><?php echo $today; ?></strong>
        </div>
    </div>
    <div class="card-body p-4">
        <pre><?php echo implode("\n", $log); ?></pre>
        <div class="d-flex gap-2 mt-3">
            <a href="index.php" class="btn btn-sm fw-700"
               style="background:#E2EAB1;color:#2d5016;border-radius:10px;">
                🏠 Go to Dashboard
            </a>
            <a href="students.php" class="btn btn-sm btn-outline-secondary fw-700"
               style="border-radius:10px;">
                👥 View Students
            </a>
            <a href="terminal.php" class="btn btn-sm btn-outline-secondary fw-700"
               style="border-radius:10px;">
                🖥️ Terminal
            </a>
        </div>
        <div class="mt-3 p-3 rounded" style="background:#fff3e0;font-size:12px;color:#e65100;">
            ⚠️ <strong>Delete this file after your defense:</strong>
            <code>seed_demo.php</code>
        </div>
    </div>
</div>
</body>
</html>
