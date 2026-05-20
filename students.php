<?php
require_once 'db_config.php';
require_once 'auth.php';

requireLogin(false);
requireNotGuard();

$pageTitle = 'Students';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    requireLogin(true);
    header('Content-Type: application/json');

    $action    = (string)($_POST['action'] ?? '');
    $yearLevel = in_array($_POST['year_level'] ?? '', ['Grade 11', 'Grade 12'], true)
               ? $_POST['year_level']
               : '';


    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) { echo json_encode(['status'=>'error','message'=>'Invalid student.']); exit(); }

        $stu_res = mysqli_query($connection, "SELECT * FROM students WHERE id = $id LIMIT 1");
        if (!$stu_res || mysqli_num_rows($stu_res) === 0) {
            echo json_encode(['status'=>'error','message'=>'Student not found.']); exit();
        }
        $stu = mysqli_fetch_assoc($stu_res);

        $deleted_by = '';
        if (function_exists('currentUser')) {
            $cu = currentUser();
            $deleted_by = mysqli_real_escape_string($connection, (string)($cu['full_name'] ?? $cu['username'] ?? ''));
        }

        $arch_lrn      = mysqli_real_escape_string($connection, $stu['lrn']);
        $arch_name     = mysqli_real_escape_string($connection, $stu['name']);
        $arch_year     = mysqli_real_escape_string($connection, $stu['year_level']);
        $arch_section  = mysqli_real_escape_string($connection, $stu['section']);
        $arch_guardian = mysqli_real_escape_string($connection, $stu['guardian_name'] ?? '');
        $arch_contact  = mysqli_real_escape_string($connection, $stu['contact_number'] ?? '');
        $arch_rfid     = $stu['rfid_uid'] ? "'".mysqli_real_escape_string($connection,$stu['rfid_uid'])."'" : "NULL";
        $arch_photo    = $stu['photo']    ? "'".mysqli_real_escape_string($connection,$stu['photo'])."'"    : "NULL";
        $arch_created  = $stu['created_at'] ? "'".mysqli_real_escape_string($connection,$stu['created_at'])."'" : "NOW()";

        mysqli_query($connection, "INSERT INTO deleted_students
            (original_id,lrn,name,year_level,section,guardian_name,contact_number,rfid_uid,photo,created_at,deleted_by)
            VALUES ($id,'$arch_lrn','$arch_name','$arch_year','$arch_section','$arch_guardian','$arch_contact',
                    $arch_rfid,$arch_photo,$arch_created,'$deleted_by')");

        $del = mysqli_query($connection, "DELETE FROM students WHERE id = $id");
        echo json_encode($del
            ? ['status'=>'success','message'=>'Student deleted and moved to history.']
            : ['status'=>'error','message'=>'Failed to delete student.']);
        exit();
    }


    if ($action === 'update') {
        $id             = (int)($_POST['id'] ?? 0);
        $name           = mysqli_real_escape_string($connection, trim($_POST['name']           ?? ''));
        $lrn            = mysqli_real_escape_string($connection, trim($_POST['lrn']            ?? ''));
        $section        = mysqli_real_escape_string($connection, trim($_POST['section']        ?? ''));
        $guardian_name  = mysqli_real_escape_string($connection, trim($_POST['guardian_name']  ?? ''));
        $contact_number = mysqli_real_escape_string($connection, trim($_POST['contact_number'] ?? ''));
        $rfid_uid       = mysqli_real_escape_string($connection, trim($_POST['rfid_uid']       ?? ''));
        $year_level     = mysqli_real_escape_string($connection, trim($_POST['year_level']     ?? ''));

        $photo_sql = '';
        if (isset($_FILES['photo']) && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if (($_FILES['photo']['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                echo json_encode(['status'=>'error','message'=>'Photo upload failed.']); exit();
            }
            $tmp  = $_FILES['photo']['tmp_name'] ?? '';
            $size = (int)($_FILES['photo']['size'] ?? 0);
            $ext  = strtolower(pathinfo((string)($_FILES['photo']['name']??''), PATHINFO_EXTENSION));
            if ($size <= 0 || $size > 2*1024*1024) { echo json_encode(['status'=>'error','message'=>'Photo must be < 2MB.']); exit(); }
            if (!in_array($ext, ['jpg','jpeg','png'], true)) { echo json_encode(['status'=>'error','message'=>'JPG/PNG only.']); exit(); }
            if (@getimagesize($tmp) === false) { echo json_encode(['status'=>'error','message'=>'Invalid image.']); exit(); }
            $uploadDir = __DIR__.DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.'students'.DIRECTORY_SEPARATOR;
            if (!is_dir($uploadDir)) @mkdir($uploadDir, 0755, true);
            $fn = 'student_'.date('Ymd_His').'_'.bin2hex(random_bytes(6)).'.'.$ext;
            if (!move_uploaded_file($tmp, $uploadDir.$fn)) { echo json_encode(['status'=>'error','message'=>'Failed to save photo.']); exit(); }
            $photo_sql = ", photo='".mysqli_real_escape_string($connection,$fn)."'";
        }

        if ($id <= 0) { echo json_encode(['status'=>'error','message'=>'Invalid student.']); exit(); }
        if ($name===''||strlen($name)<3||strlen($name)>100) { echo json_encode(['status'=>'error','message'=>'Name must be 3-100 chars.']); exit(); }
        if (!preg_match('/^\d{12}$/', $lrn)) { echo json_encode(['status'=>'error','message'=>'LRN must be 12 digits.']); exit(); }
        if ($section===''||strlen($section)<2||strlen($section)>50) { echo json_encode(['status'=>'error','message'=>'Section must be 2-50 chars.']); exit(); }
        if ($contact_number!==''&&!preg_match('/^09\d{9}$|^\+639\d{9}$/',$contact_number)) { echo json_encode(['status'=>'error','message'=>'Contact must be 09XXXXXXXXX.']); exit(); }

        $dup_lrn = mysqli_query($connection,"SELECT id FROM students WHERE lrn='$lrn' AND id<>$id LIMIT 1");
        if ($dup_lrn && mysqli_num_rows($dup_lrn)>0) { echo json_encode(['status'=>'error','message'=>'LRN already in use.']); exit(); }

        if ($rfid_uid!=='') {
            $dup_rfid = mysqli_query($connection,"SELECT id FROM students WHERE rfid_uid='$rfid_uid' AND id<>$id LIMIT 1");
            if ($dup_rfid && mysqli_num_rows($dup_rfid)>0) { echo json_encode(['status'=>'error','message'=>'RFID already mapped.']); exit(); }
        }

        $rfid_sql = $rfid_uid==='' ? "NULL" : "'$rfid_uid'";
        $upd = mysqli_query($connection,"UPDATE students SET
            name='$name', lrn='$lrn', section='$section', year_level='$year_level',
            guardian_name='$guardian_name', contact_number='$contact_number',
            rfid_uid=$rfid_sql, updated_at=NOW() $photo_sql WHERE id=$id");

        echo json_encode($upd
            ? ['status'=>'success','message'=>'Student updated successfully.']
            : ['status'=>'error','message'=>'Failed to update student.']);
        exit();
    }


    if ($action === 'suspend') {
        $id           = (int)($_POST['id'] ?? 0);
        $reason       = mysqli_real_escape_string($connection, trim($_POST['reason']       ?? ''));
        $susp_by      = mysqli_real_escape_string($connection, trim($_POST['suspended_by'] ?? ''));
        $start        = trim($_POST['suspension_start'] ?? '');
        $end          = trim($_POST['suspension_end']   ?? '');
        if ($id <= 0)        { echo json_encode(['status'=>'error','message'=>'Invalid student.']);                     exit(); }
        if ($reason === '')  { echo json_encode(['status'=>'error','message'=>'Reason is required.']);                 exit(); }
        if ($susp_by === '') { echo json_encode(['status'=>'error','message'=>'Reported by field is required.']);      exit(); }
        $start_sql = $start ? "'$start'" : 'CURDATE()';
        $end_sql   = $end   ? "'$end'"   : 'NULL';
        $upd = mysqli_query($connection, "UPDATE students SET
            is_suspended=1, suspension_reason='$reason', suspended_by='$susp_by',
            suspension_start=$start_sql, suspension_end=$end_sql WHERE id=$id");
        echo json_encode($upd
            ? ['status'=>'success','message'=>'Student has been marked as suspended.']
            : ['status'=>'error','message'=>'Failed to update.']);
        exit();
    }


    if ($action === 'unsuspend') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) { echo json_encode(['status'=>'error','message'=>'Invalid student.']); exit(); }
        $upd = mysqli_query($connection, "UPDATE students SET
            is_suspended=0, suspension_reason=NULL, suspended_by=NULL,
            suspension_start=NULL, suspension_end=NULL WHERE id=$id");
        echo json_encode($upd
            ? ['status'=>'success','message'=>'Suspension has been lifted.']
            : ['status'=>'error','message'=>'Failed to lift suspension.']);
        exit();
    }

    echo json_encode(['status'=>'error','message'=>'Invalid action.']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'get_attendance') {
    requireLogin(true);
    header('Content-Type: application/json');
    $sid = (int)($_GET['student_id'] ?? 0);
    if ($sid <= 0) { echo json_encode(['status'=>'error','message'=>'Invalid ID.']); exit(); }
    $info = mysqli_fetch_assoc(mysqli_query($connection,
        "SELECT id,name,lrn,section,year_level,photo FROM students WHERE id=$sid LIMIT 1"));
    if (!$info) { echo json_encode(['status'=>'error','message'=>'Not found.']); exit(); }
    $rows = [];
    $ar = mysqli_query($connection,
        "SELECT attendance_date,time_in,time_out,status FROM attendance
          WHERE student_id=$sid ORDER BY attendance_date DESC, id DESC LIMIT 90");
    if ($ar) while ($r = mysqli_fetch_assoc($ar)) $rows[] = $r;
    echo json_encode(['status'=>'success','student'=>$info,'attendance'=>$rows]);
    exit();
}

$grade  = $_GET['grade'] ?? 'all';
$q      = trim($_GET['q'] ?? '');
$q_safe = mysqli_real_escape_string($connection, $q);

$where = '1=1';
if ($grade === 'g11')    $where .= " AND year_level='Grade 11'";
if ($grade === 'g12')    $where .= " AND year_level='Grade 12'";
if ($grade === 'no_rfid')   $where .= " AND (rfid_uid IS NULL OR rfid_uid = '')";
if ($grade === 'suspended') $where .= " AND is_suspended = 1";
if ($q !== '') {
    $like   = "%{$q_safe}%";
    $where .= " AND (name LIKE '$like' OR lrn LIKE '$like' OR section LIKE '$like' OR rfid_uid LIKE '$like')";
}

$students = [];
$res = mysqli_query($connection,
    "SELECT id,lrn,name,year_level,section,guardian_name,contact_number,rfid_uid,photo,created_at,updated_at,
            is_suspended,suspension_reason,suspended_by,suspension_start,suspension_end
     FROM students WHERE $where ORDER BY year_level ASC, name ASC");
if ($res) while ($row = mysqli_fetch_assoc($res)) $students[] = $row;

$total11    = (int)(mysqli_fetch_assoc(mysqli_query($connection,"SELECT COUNT(*) AS c FROM students WHERE year_level='Grade 11'"))['c']??0);
$total12    = (int)(mysqli_fetch_assoc(mysqli_query($connection,"SELECT COUNT(*) AS c FROM students WHERE year_level='Grade 12'"))['c']??0);
$unmapped   = (int)(mysqli_fetch_assoc(mysqli_query($connection,"SELECT COUNT(*) AS c FROM students WHERE rfid_uid IS NULL OR rfid_uid = ''"))['c']??0);
$suspended  = (int)(mysqli_fetch_assoc(mysqli_query($connection,"SELECT COUNT(*) AS c FROM students WHERE is_suspended = 1"))['c']??0);

include_once 'header.php';
?>

<style>
    .grade-tabs { display:flex; gap:8px; margin-bottom:20px; flex-wrap:wrap; }
    .grade-tab {
        padding:8px 20px; border-radius:10px; font-weight:700; font-size:13px;
        border:2px solid #e9ecef; background:white; color:#999; cursor:pointer;
        text-decoration:none; transition:all 0.2s;
    }
    .grade-tab.active, .grade-tab:hover {
        background:var(--jasmine-green); color:var(--primary-dark);
        border-color:var(--jasmine-green);
    }
    .badge-grade {
        display:inline-block; padding:3px 8px; border-radius:6px;
        font-size:11px; font-weight:700;
    }
    .badge-g11 { background:rgba(226,234,177,0.6); color:var(--primary-dark); }
    .badge-g12 { background:rgba(33,150,243,0.12); color:#1565c0; }
</style>

<div class="card border-0 shadow-sm">
    <div class="card-body">

        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h5 class="mb-0" style="color:var(--primary-dark); font-weight:800;">Student Management</h5>
                <div class="text-muted" style="font-size:13px; margin-top:4px;">
                    Grade 11: <strong><?php echo $total11; ?></strong>
                    &nbsp;|&nbsp;
                    Grade 12: <strong><?php echo $total12; ?></strong>
                    &nbsp;|&nbsp;
                    Showing: <strong><?php echo count($students); ?></strong>
                    <?php if ($unmapped > 0): ?>
                    &nbsp;|&nbsp;
                    <span style="color:#e65100; font-weight:700;">
                        <i class="fas fa-exclamation-triangle" style="font-size:11px;"></i>
                        <?php echo $unmapped; ?> without RFID
                    </span>
                    <?php endif; ?>
                    <?php if ($suspended > 0): ?>
                    &nbsp;|&nbsp;
                    <span style="color:#d32f2f; font-weight:700;">
                        <i class="fas fa-user-slash" style="font-size:11px;"></i>
                        <?php echo $suspended; ?> suspended
                    </span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="d-flex gap-2 align-items-center">
                <button onclick="printStudents()"
                    style="background:var(--jasmine-green); border:none; border-radius:8px;
                           padding:7px 16px; cursor:pointer; font-size:13px; font-weight:700;
                           color:var(--primary-dark); display:flex; align-items:center; gap:6px;">
                    <i class="fas fa-print"></i> Print
                </button>
                <a href="register.php" class="btn btn-sm"
                   style="background:var(--jasmine-green); color:var(--primary-dark); font-weight:700; border-radius:10px;">
                    <i class="fas fa-plus"></i> Register New
                </a>
            </div>
        </div>

        <!-- Grade Tabs -->
        <div class="grade-tabs">
            <a href="students.php?grade=all&q=<?php echo urlencode($q); ?>"
               class="grade-tab <?php echo $grade==='all'?'active':''; ?>">
                All Students <span style="font-weight:400;">(<?php echo $total11+$total12; ?>)</span>
            </a>
            <a href="students.php?grade=g11&q=<?php echo urlencode($q); ?>"
               class="grade-tab <?php echo $grade==='g11'?'active':''; ?>">
                Grade 11 <span style="font-weight:400;">(<?php echo $total11; ?>)</span>
            </a>
            <a href="students.php?grade=g12&q=<?php echo urlencode($q); ?>"
               class="grade-tab <?php echo $grade==='g12'?'active':''; ?>">
                Grade 12 <span style="font-weight:400;">(<?php echo $total12; ?>)</span>
            </a>
            <a href="students.php?grade=no_rfid&q=<?php echo urlencode($q); ?>"
               class="grade-tab <?php echo $grade==='no_rfid'?'active':''; ?>"
               style="<?php echo $unmapped>0?'border-color:#ff9800;color:#e65100;background:rgba(255,152,0,0.08);':''; ?>
                      <?php echo ($grade==='no_rfid')?'background:rgba(255,152,0,0.18)!important;':''; ?>">
                <i class="fas fa-id-card-alt" style="font-size:11px;"></i>
                No RFID <span style="font-weight:400;">(<?php echo $unmapped; ?>)</span>
            </a>
            <?php if ($suspended > 0): ?>
            <a href="students.php?grade=suspended&q=<?php echo urlencode($q); ?>"
               class="grade-tab <?php echo $grade==='suspended'?'active':''; ?>"
               style="border-color:#d32f2f;color:#d32f2f;background:rgba(211,47,47,0.07);
                      <?php echo ($grade==='suspended')?'background:rgba(211,47,47,0.18)!important;':''; ?>">
                <i class="fas fa-user-slash" style="font-size:11px;"></i>
                Suspended <span style="font-weight:400;">(<?php echo $suspended; ?>)</span>
            </a>
            <?php endif; ?>
        </div>

        <!-- Search -->
        <form method="GET" class="row g-2 align-items-end mb-3">
            <input type="hidden" name="grade" value="<?php echo htmlspecialchars($grade); ?>">
            <div class="col-md-6">
                <label class="form-label fw-semibold">Search</label>
                <input type="text" name="q" class="form-control"
                       value="<?php echo htmlspecialchars($q); ?>"
                       placeholder="Search by name, LRN, section, RFID UID">
            </div>
            <div class="col-md-6 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-secondary" style="border-radius:10px; font-weight:700;">
                    <i class="fas fa-search"></i> Search
                </button>
                <a href="students.php?grade=<?php echo htmlspecialchars($grade); ?>"
                   class="btn btn-sm btn-outline-secondary" style="border-radius:10px; font-weight:700;">Reset</a>
            </div>
        </form>

        <!-- Table -->
        <div class="table-responsive">
            <table class="table table-hover align-middle" id="studentsTable">
                <thead>
                    <tr class="text-muted" style="font-size:12px; letter-spacing:0.4px;">
                        <th style="width:56px;">Photo</th>
                        <th>Name</th>
                        <th>Grade</th>
                        <th>LRN</th>
                        <th>Section</th>
                        <th>Guardian</th>
                        <th>Contact</th>
                        <th>RFID UID</th>
                        <th style="width:120px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($students) === 0): ?>
                        <tr>
                            <td colspan="9" class="text-center text-muted" style="padding:24px;">
                                No students found.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($students as $s): ?>
                            <?php
                                $p   = $s['photo'] ?? '';
                                $src = (!empty($p) && file_exists(__DIR__.'/uploads/students/'.$p))
                                     ? 'uploads/students/'.$p
                                     : 'assets/images/default-student.png';
                                $isG11    = $s['year_level'] === 'Grade 11';
                                $isNew    = !empty($s['created_at']) && (time() - strtotime($s['created_at'])) < 86400;
                                $isSusp   = !empty($s['is_suspended']) && (int)$s['is_suspended'] === 1;
                                $isUpdated = !$isSusp
                                    && !empty($s['updated_at'])
                                    && (time() - strtotime($s['updated_at'])) < 86400
                                    && abs(strtotime($s['updated_at']) - strtotime($s['created_at'])) > 60;
                            ?>
                            <tr style="<?php echo $isSusp
                                ? 'background:rgba(211,47,47,0.07);border-left:3px solid #d32f2f;'
                                : ($isUpdated ? 'background:rgba(21,101,192,0.06);border-left:3px solid #1565c0;'
                                : ($isNew ? 'background:linear-gradient(90deg,rgba(226,234,177,0.35) 0%,transparent 60%);border-left:3px solid #6aaa2e;' : '')); ?>">
                                <td>
                                    <img src="<?php echo htmlspecialchars($src); ?>" alt="Photo"
                                         style="width:42px; height:42px; border-radius:10px; object-fit:cover;
                                                border:2px solid rgba(226,234,177,0.8);">
                                </td>
                                <td class="fw-semibold">
                                    <?php echo htmlspecialchars($s['name']); ?>
                                    <?php if ($isSusp): ?>
                                        <span style="background:#d32f2f;color:#fff;border-radius:20px;padding:2px 8px;font-size:10px;font-weight:800;margin-left:6px;vertical-align:middle;letter-spacing:0.5px;">SUSPENDED</span>
                                    <?php else: ?>
                                        <?php if ($isNew): ?>
                                            <span style="background:#2e7d32;color:#fff;border-radius:20px;padding:2px 8px;font-size:10px;font-weight:800;margin-left:6px;vertical-align:middle;letter-spacing:0.5px;">NEW</span>
                                        <?php endif; ?>
                                        <?php if ($isUpdated): ?>
                                            <span style="background:#1565c0;color:#fff;border-radius:20px;padding:2px 8px;font-size:10px;font-weight:800;margin-left:6px;vertical-align:middle;letter-spacing:0.5px;">UPDATED</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge-grade <?php echo $isG11?'badge-g11':'badge-g12'; ?>">
                                        <?php echo htmlspecialchars($s['year_level']); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($s['lrn']); ?></td>
                                <td><?php echo htmlspecialchars($s['section']); ?></td>
                                <td><?php echo htmlspecialchars($s['guardian_name'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($s['contact_number'] ?? ''); ?></td>
                                <td>
                                    <?php if (!empty($s['rfid_uid'])): ?>
                                        <code style="font-size:12px;"><?php echo htmlspecialchars($s['rfid_uid']); ?></code>
                                    <?php else: ?>
                                        <span style="display:inline-flex;align-items:center;gap:5px;
                                               background:rgba(255,152,0,0.12);color:#e65100;
                                               border-radius:6px;padding:3px 9px;font-size:11px;font-weight:700;">
                                            <i class="fas fa-exclamation-triangle" style="font-size:10px;"></i> Not mapped
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-sm btn-outline-primary"
                                            style="border-radius:10px;font-weight:700;"
                                            onclick="viewAttendance(<?php echo (int)$s['id']; ?>, '<?php echo htmlspecialchars(addslashes($s['name'])); ?>')"
                                            title="View Attendance History">
                                            <i class="fas fa-clock"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                            style="border-radius:10px; font-weight:700;"
                                            onclick='openEditModal(<?php echo json_encode($s, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>)'>
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <?php if ($isSusp): ?>
                                            <button type="button" class="btn btn-sm btn-outline-success"
                                                style="border-radius:10px;font-weight:700;"
                                                onclick="unsuspendStudent(<?php echo (int)$s['id']; ?>)"
                                                title="Lift Suspension">
                                                <i class="fas fa-user-check"></i>
                                            </button>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-sm"
                                                style="border-radius:10px;font-weight:700;background:rgba(211,47,47,0.1);color:#d32f2f;border:1px solid rgba(211,47,47,0.3);"
                                                onclick='openSuspendModal(<?php echo json_encode($s, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>)'
                                                title="Suspend Student">
                                                <i class="fas fa-user-slash"></i>
                                            </button>
                                        <?php endif; ?>
                                        <button type="button" class="btn btn-sm btn-outline-danger"
                                            style="border-radius:10px; font-weight:700;"
                                            onclick="deleteStudent(<?php echo (int)$s['id']; ?>)">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Attendance History Modal -->
<div class="modal fade" id="attendanceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content" style="border-radius:14px;overflow:hidden;">
            <div class="modal-header" style="background:linear-gradient(135deg,var(--jasmine-green),#d4e0a1);">
                <div>
                    <h5 class="modal-title" style="color:var(--primary-dark);font-weight:800;margin:0;">
                        <i class="fas fa-clock me-2"></i><span id="attModalName">Attendance History</span>
                    </h5>
                    <div id="attModalSub" style="font-size:12px;color:var(--primary-dark);opacity:0.75;margin-top:2px;"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="padding:20px;">
                <div id="attLoadingSpinner" style="text-align:center;padding:40px;">
                    <div class="spinner-border text-success" role="status"></div>
                    <div style="margin-top:10px;color:#888;font-size:13px;">Loading attendance records...</div>
                </div>
                <div id="attContent" style="display:none;">
                    <div id="attStats" style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:16px;"></div>
                    <div style="overflow-x:auto;">
                        <table class="table table-sm table-hover" style="font-size:13px;">
                            <thead style="background:#f8f9fa;">
                                <tr>
                                    <th>Date</th>
                                    <th>Day</th>
                                    <th>Time In</th>
                                    <th>Time Out</th>
                                    <th>Duration</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody id="attTableBody"></tbody>
                        </table>
                    </div>
                    <div id="attEmpty" style="display:none;text-align:center;padding:30px;color:#bbb;">
                        <i class="fas fa-calendar-times" style="font-size:28px;margin-bottom:8px;"></i>
                        <div>No attendance records found.</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer" style="justify-content:space-between;align-items:center;">
                <span id="attRecordCount" style="font-size:12px;color:#888;"></span>
                <button type="button" class="btn btn-outline-secondary btn-sm"
                        style="border-radius:10px;font-weight:700;" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Suspend Modal -->
<div class="modal fade" id="suspendModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-md">
        <div class="modal-content" style="border-radius:14px; overflow:hidden;">
            <div class="modal-header" style="background:linear-gradient(135deg,#ffebee 0%,#ffcdd2 100%);">
                <h5 class="modal-title" style="color:#b71c1c; font-weight:800;">
                    <i class="fas fa-user-slash me-2"></i>Suspend Student
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="suspendStudentName" style="font-size:15px;font-weight:700;color:#b71c1c;margin-bottom:16px;padding:10px 14px;background:rgba(211,47,47,0.07);border-radius:8px;"></div>
                <form id="suspendForm">
                    <input type="hidden" name="action" value="suspend">
                    <input type="hidden" name="id" id="susp_id">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-semibold">Reported / Authorized By <span style="color:#d32f2f">*</span></label>
                            <input type="text" class="form-control" name="suspended_by" id="susp_by"
                                   placeholder="e.g. Mr. Cruz (Principal), Ms. Reyes (Adviser)" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Reason for Suspension <span style="color:#d32f2f">*</span></label>
                            <textarea class="form-control" name="reason" id="susp_reason" rows="3"
                                      placeholder="Describe the reason for suspension..." required></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Start Date</label>
                            <input type="date" class="form-control" name="suspension_start" id="susp_start">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">End Date <span style="font-weight:400;color:#888;font-size:11px;">(optional)</span></label>
                            <input type="date" class="form-control" name="suspension_end" id="susp_end">
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm"
                        style="border-radius:10px;font-weight:700;" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm"
                        style="background:#d32f2f;color:#fff;font-weight:800;border-radius:10px;"
                        onclick="submitSuspend()">
                    <i class="fas fa-user-slash me-1"></i> Mark as Suspended
                </button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="border-radius:14px; overflow:hidden;">
            <div class="modal-header" style="background:linear-gradient(135deg,var(--jasmine-green) 0%,#d4e0a1 100%);">
                <h5 class="modal-title" style="color:var(--primary-dark); font-weight:800;">Edit Student</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="editForm" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="id" id="edit_id">
                    <input type="hidden" name="year_level" id="edit_year_level">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Full Name</label>
                            <input type="text" class="form-control" name="name" id="edit_name" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">LRN</label>
                            <input type="text" class="form-control" name="lrn" id="edit_lrn" maxlength="12" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Year Level</label>
                            <select class="form-select" name="year_level" id="edit_year_level_sel">
                                <option value="Grade 11">Grade 11</option>
                                <option value="Grade 12">Grade 12</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Section</label>
                            <input type="text" class="form-control" name="section" id="edit_section" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">RFID UID</label>
                            <input type="text" class="form-control" name="rfid_uid" id="edit_rfid_uid" placeholder="(optional)">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Guardian Name</label>
                            <input type="text" class="form-control" name="guardian_name" id="edit_guardian_name">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Contact Number</label>
                            <input type="text" class="form-control" name="contact_number" id="edit_contact_number"
                                   placeholder="09123456789">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Update Photo (Optional)</label>
                            <input type="file" class="form-control" name="photo" id="edit_photo"
                                   accept="image/png,image/jpeg">
                            <div class="text-muted" style="font-size:12px; margin-top:4px;">JPG/PNG, max 2MB</div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm"
                        style="border-radius:10px; font-weight:700;" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm"
                        style="background:var(--jasmine-green); color:var(--primary-dark); font-weight:800; border-radius:10px;"
                        onclick="submitEdit()">Save Changes</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const el = document.getElementById('pageTitle');
        if (el) el.textContent = 'Students';
    });

    function openEditModal(s) {
        document.getElementById('edit_id').value             = s.id            || '';
        document.getElementById('edit_name').value           = s.name          || '';
        document.getElementById('edit_lrn').value            = s.lrn           || '';
        document.getElementById('edit_section').value        = s.section       || '';
        document.getElementById('edit_guardian_name').value  = s.guardian_name || '';
        document.getElementById('edit_contact_number').value = s.contact_number|| '';
        document.getElementById('edit_rfid_uid').value       = s.rfid_uid      || '';
        document.getElementById('edit_year_level').value     = s.year_level    || 'Grade 11';
        document.getElementById('edit_year_level_sel').value = s.year_level    || 'Grade 11';
        new bootstrap.Modal(document.getElementById('editModal')).show();
    }

    // Keep hidden year_level in sync with select
    document.getElementById('edit_year_level_sel').addEventListener('change', function() {
        document.getElementById('edit_year_level').value = this.value;
    });

    function submitEdit() {
        const fd = new FormData(document.getElementById('editForm'));
        fetch('students.php', { method:'POST', body:fd })
            .then(r => r.json())
            .then(d => {
                if (d.status === 'success') {
                    Swal.fire({ icon:'success', title:'Saved', text:d.message, confirmButtonColor:'#E2EAB1' })
                        .then(() => location.reload());
                } else {
                    Swal.fire({ icon:'error', title:'Update Failed', text:d.message||'Failed.', confirmButtonColor:'#E2EAB1' });
                }
            })
            .catch(() => Swal.fire({ icon:'error', title:'Connection Error', confirmButtonColor:'#E2EAB1' }));
    }

    function openSuspendModal(s) {
        document.getElementById('susp_id').value    = s.id   || '';
        document.getElementById('susp_by').value    = '';
        document.getElementById('susp_reason').value = '';
        document.getElementById('susp_start').value = new Date().toISOString().split('T')[0];
        document.getElementById('susp_end').value   = '';
        document.getElementById('suspendStudentName').textContent =
            '\u26a0 Suspending: ' + (s.name || 'Unknown Student');
        new bootstrap.Modal(document.getElementById('suspendModal')).show();
    }

    function submitSuspend() {
        const fd = new FormData(document.getElementById('suspendForm'));
        fetch('students.php', { method:'POST', body:fd })
            .then(r => r.json())
            .then(d => {
                if (d.status === 'success') {
                    bootstrap.Modal.getInstance(document.getElementById('suspendModal')).hide();
                    Swal.fire({ icon:'warning', title:'Student Suspended', text:d.message, confirmButtonColor:'#d32f2f' })
                        .then(() => location.reload());
                } else {
                    Swal.fire({ icon:'error', title:'Failed', text:d.message||'Could not suspend student.', confirmButtonColor:'#E2EAB1' });
                }
            })
            .catch(() => Swal.fire({ icon:'error', title:'Connection Error', confirmButtonColor:'#E2EAB1' }));
    }

    function unsuspendStudent(id) {
        Swal.fire({
            icon:'question', title:'Lift Suspension?',
            text:'This will remove the suspended status from this student.',
            showCancelButton:true, confirmButtonText:'Yes, Lift It',
            cancelButtonText:'Cancel', confirmButtonColor:'#2e7d32'
        }).then(result => {
            if (!result.isConfirmed) return;
            const fd = new FormData();
            fd.append('action','unsuspend'); fd.append('id',id);
            fetch('students.php', { method:'POST', body:fd })
                .then(r => r.json())
                .then(d => {
                    if (d.status==='success') {
                        Swal.fire({ icon:'success', title:'Suspension Lifted', text:d.message, confirmButtonColor:'#E2EAB1' })
                            .then(() => location.reload());
                    } else {
                        Swal.fire({ icon:'error', title:'Failed', text:d.message||'Failed.', confirmButtonColor:'#E2EAB1' });
                    }
                })
                .catch(() => Swal.fire({ icon:'error', title:'Connection Error', confirmButtonColor:'#E2EAB1' }));
        });
    }

    function viewAttendance(studentId, studentName) {
        document.getElementById('attModalName').textContent = studentName;
        document.getElementById('attModalSub').textContent  = '';
        document.getElementById('attLoadingSpinner').style.display = 'block';
        document.getElementById('attContent').style.display         = 'none';
        document.getElementById('attEmpty').style.display           = 'none';
        document.getElementById('attRecordCount').textContent       = '';
        new bootstrap.Modal(document.getElementById('attendanceModal')).show();

        fetch('students.php?action=get_attendance&student_id=' + studentId)
            .then(r => r.json())
            .then(d => {
                document.getElementById('attLoadingSpinner').style.display = 'none';
                document.getElementById('attContent').style.display         = 'block';
                if (d.status !== 'success') {
                    document.getElementById('attEmpty').style.display = 'block';
                    return;
                }
                const s   = d.student;
                const att = d.attendance;
                document.getElementById('attModalSub').textContent =
                    s.year_level + ' — ' + s.section + ' — LRN: ' + s.lrn;

                // Stats
                const present  = att.filter(r => r.status === 'Present').length;
                const withOut  = att.filter(r => r.time_out).length;
                document.getElementById('attStats').innerHTML = [
                    ['<i class="fas fa-calendar-check"></i>', 'Total Records', att.length, '#2e7d32'],
                    ['<i class="fas fa-user-check"></i>',     'Present',       present,    '#1565c0'],
                    ['<i class="fas fa-sign-out-alt"></i>',   'Timed Out',     withOut,    '#6a1b9a']
                ].map(([icon,label,val,color]) =>
                    `<div style="background:#f8f9fa;border-radius:10px;padding:10px 16px;min-width:110px;text-align:center;">
                        <div style="font-size:20px;font-weight:900;color:${color};">${val}</div>
                        <div style="font-size:11px;color:#888;margin-top:2px;">${label}</div>
                    </div>`
                ).join('');

                if (att.length === 0) {
                    document.getElementById('attEmpty').style.display = 'block';
                    document.getElementById('attRecordCount').textContent = 'No records.';
                    return;
                }

                const days = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
                const tbody = document.getElementById('attTableBody');
                tbody.innerHTML = att.map(r => {
                    const d     = new Date(r.attendance_date + 'T00:00:00');
                    const dayName = days[d.getDay()];
                    const timeIn  = r.time_in  ? fmtTime(r.time_in)  : '—';
                    const timeOut = r.time_out ? fmtTime(r.time_out) : '<span style="color:#bbb;">Not out</span>';
                    const dur     = (r.time_in && r.time_out) ? calcDur(r.time_in, r.time_out) : '—';
                    const stBadge = r.status === 'Present'
                        ? `<span style="background:#e8f5e9;color:#2e7d32;padding:2px 8px;border-radius:20px;font-size:11px;font-weight:700;">${r.status}</span>`
                        : `<span style="background:#fff3e0;color:#e65100;padding:2px 8px;border-radius:20px;font-size:11px;font-weight:700;">${r.status||'N/A'}</span>`;
                    return `<tr>
                        <td style="font-weight:600;">${r.attendance_date}</td>
                        <td style="color:#888;">${dayName}</td>
                        <td style="color:#2e7d32;font-weight:600;">${timeIn}</td>
                        <td>${timeOut}</td>
                        <td style="color:#555;">${dur}</td>
                        <td>${stBadge}</td>
                    </tr>`;
                }).join('');

                document.getElementById('attRecordCount').textContent =
                    'Showing ' + att.length + ' most recent record' + (att.length !== 1 ? 's' : '');
            })
            .catch(() => {
                document.getElementById('attLoadingSpinner').style.display = 'none';
                document.getElementById('attContent').style.display         = 'block';
                document.getElementById('attEmpty').style.display           = 'block';
            });
    }

    function fmtTime(t) {
        if (!t) return '—';
        const [h, m, s] = t.split(':').map(Number);
        const ap = h >= 12 ? 'PM' : 'AM';
        const hh = h % 12 || 12;
        return hh + ':' + String(m).padStart(2,'0') + ':' + String(s||0).padStart(2,'0') + ' ' + ap;
    }

    function calcDur(tin, tout) {
        const base = '2000-01-01 ';
        const diff = Math.floor((new Date(base+tout) - new Date(base+tin)) / 60000);
        if (diff <= 0) return '—';
        const h = Math.floor(diff / 60), m = diff % 60;
        return h > 0 ? h + 'h ' + m + 'm' : m + 'm';
    }

    function deleteStudent(id) {
        Swal.fire({
            icon:'warning', title:'Delete this student?',
            text:'The student will be moved to History and can be restored later.',
            showCancelButton:true, confirmButtonText:'Delete', cancelButtonText:'Cancel',
            confirmButtonColor:'#d32f2f'
        }).then(result => {
            if (!result.isConfirmed) return;
            const fd = new FormData();
            fd.append('action','delete'); fd.append('id',id);
            fetch('students.php', { method:'POST', body:fd })
                .then(r => r.json())
                .then(d => {
                    if (d.status==='success') {
                        Swal.fire({ icon:'success', title:'Deleted', text:d.message, confirmButtonColor:'#E2EAB1' })
                            .then(() => location.reload());
                    } else {
                        Swal.fire({ icon:'error', title:'Delete Failed', text:d.message||'Failed.', confirmButtonColor:'#E2EAB1' });
                    }
                })
                .catch(() => Swal.fire({ icon:'error', title:'Connection Error', confirmButtonColor:'#E2EAB1' }));
        });
    }

    function printStudents() {
        const table  = document.getElementById('studentsTable');
        const grade  = '<?php echo htmlspecialchars($grade); ?>';
        const q      = '<?php echo htmlspecialchars(addslashes($q)); ?>';
        const gradeLabel = grade === 'g11' ? 'Grade 11' : (grade === 'g12' ? 'Grade 12' : 'All Grades');

        let rows = '';
        table.querySelectorAll('tbody tr').forEach(tr => {
            const tds = tr.querySelectorAll('td');
            if (tds.length < 9) return;
            rows += `<tr>
                <td>${tds[1].textContent.trim()}</td>
                <td>${tds[2].textContent.trim()}</td>
                <td>${tds[3].textContent.trim()}</td>
                <td>${tds[4].textContent.trim()}</td>
                <td>${tds[5].textContent.trim()}</td>
                <td>${tds[6].textContent.trim()}</td>
                <td>${tds[7].textContent.trim()}</td>
            </tr>`;
        });

        const win = window.open('', '_blank');
        win.document.write(`<!DOCTYPE html>
<html><head>
    <title>Students List — GuardianLink</title>
    <style>
        * { font-family: Arial, sans-serif; margin:0; padding:0; box-sizing:border-box; }
        body { padding:30px; color:#333; }
        .header { text-align:center; margin-bottom:20px; border-bottom:2px solid #E2EAB1; padding-bottom:14px; }
        .header h1 { font-size:20px; color:#2d5016; }
        .header p  { font-size:12px; color:#888; margin-top:4px; }
        table { width:100%; border-collapse:collapse; margin-top:10px; font-size:12px; }
        th { background:#E2EAB1; color:#2d5016; padding:9px 10px; text-align:left; font-size:11px; text-transform:uppercase; letter-spacing:0.4px; }
        td { padding:8px 10px; border-bottom:1px solid #f0f0f0; }
        tr:last-child td { border-bottom:none; }
        .footer { margin-top:20px; text-align:center; font-size:10px; color:#bbb; }
        @media print { body { padding:12px; } }
    </style>
</head><body>
    <div class="header">
        <h1>Student List — ${gradeLabel}${q?' | Search: '+q:''}</h1>
        <p>GuardianLink — ACNHS-SHS &nbsp;|&nbsp; Printed: ${new Date().toLocaleString()}</p>
    </div>
    <table>
        <thead><tr><th>Name</th><th>Grade</th><th>LRN</th><th>Section</th><th>Guardian</th><th>Contact</th><th>RFID UID</th></tr></thead>
        <tbody>${rows}</tbody>
    </table>
    <div class="footer">GuardianLink Attendance System — ACNHS-SHS</div>
    <script>window.onload=function(){window.print();}<\/script>
</body></html>`);
        win.document.close();
    }
</script>

</div>
</div>

</body>
</html>
