<?php
require_once 'db_config.php';
require_once 'auth.php';

requireLogin(false);
requireNotGuard();

$pageTitle = 'History';

mysqli_query($connection, "DELETE FROM deleted_students WHERE deleted_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");
mysqli_query($connection, "DELETE FROM attendance WHERE attendance_date < DATE_SUB(CURDATE(), INTERVAL 30 DAY)");

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    requireLogin(true);
    header('Content-Type: application/json');
    $action = (string)($_POST['action'] ?? '');
    $hid    = (int)($_POST['id'] ?? 0);

    if ($action === 'restore') {
        if ($hid <= 0) { echo json_encode(['status'=>'error','message'=>'Invalid record.']); exit(); }
        $row_res = mysqli_query($connection, "SELECT * FROM deleted_students WHERE id=$hid LIMIT 1");
        if (!$row_res || mysqli_num_rows($row_res)===0) { echo json_encode(['status'=>'error','message'=>'Record not found.']); exit(); }
        $r = mysqli_fetch_assoc($row_res);
        $dup = mysqli_query($connection, "SELECT id FROM students WHERE lrn='".mysqli_real_escape_string($connection,$r['lrn'])."' LIMIT 1");
        if ($dup && mysqli_num_rows($dup)>0) { echo json_encode(['status'=>'error','message'=>'LRN already exists in active students.']); exit(); }
        if (!empty($r['rfid_uid'])) {
            $dr = mysqli_query($connection, "SELECT id FROM students WHERE rfid_uid='".mysqli_real_escape_string($connection,$r['rfid_uid'])."' LIMIT 1");
            if ($dr && mysqli_num_rows($dr)>0) { echo json_encode(['status'=>'error','message'=>'RFID already assigned to another student.']); exit(); }
        }
        $lrn     = mysqli_real_escape_string($connection,$r['lrn']);
        $name    = mysqli_real_escape_string($connection,$r['name']);
        $yr      = mysqli_real_escape_string($connection,$r['year_level']);
        $sec     = mysqli_real_escape_string($connection,$r['section']);
        $grd     = mysqli_real_escape_string($connection,$r['guardian_name']??'');
        $con     = mysqli_real_escape_string($connection,$r['contact_number']??'');
        $rfid    = $r['rfid_uid'] ? "'".mysqli_real_escape_string($connection,$r['rfid_uid'])."'" : "NULL";
        $photo   = $r['photo']    ? "'".mysqli_real_escape_string($connection,$r['photo'])."'"    : "NULL";
        $cat     = $r['created_at'] ? "'".mysqli_real_escape_string($connection,$r['created_at'])."'" : "NOW()";
        $ins = mysqli_query($connection,"INSERT INTO students (lrn,name,year_level,section,guardian_name,contact_number,rfid_uid,photo,created_at) VALUES ('$lrn','$name','$yr','$sec','$grd','$con',$rfid,$photo,$cat)");
        if (!$ins) { echo json_encode(['status'=>'error','message'=>'Failed to restore.']); exit(); }
        mysqli_query($connection,"DELETE FROM deleted_students WHERE id=$hid");
        echo json_encode(['status'=>'success','message'=>"Student '{$r['name']}' restored successfully."]);
        exit();
    }

    if ($action === 'permanent_delete') {
        if ($hid <= 0) { echo json_encode(['status'=>'error','message'=>'Invalid.']); exit(); }
        $del = mysqli_query($connection,"DELETE FROM deleted_students WHERE id=$hid");
        echo json_encode($del ? ['status'=>'success','message'=>'Record permanently deleted.'] : ['status'=>'error','message'=>'Failed.']);
        exit();
    }

    echo json_encode(['status'=>'error','message'=>'Invalid action.']);
    exit();
}

$tab = ($_GET['tab'] ?? 'deleted') === 'attendance' ? 'attendance' : 'deleted';
$q   = trim($_GET['q'] ?? '');
$qs  = mysqli_real_escape_string($connection, $q);

$dWhere = '1=1';
if ($q !== '') {
    $like = "%$qs%";
    $dWhere .= " AND (name LIKE '$like' OR lrn LIKE '$like' OR section LIKE '$like' OR deleted_by LIKE '$like')";
}
$deleted = [];
$dRes = mysqli_query($connection,"SELECT *,
    DATEDIFF(DATE_ADD(deleted_at, INTERVAL 30 DAY), NOW()) AS days_left
    FROM deleted_students WHERE $dWhere ORDER BY deleted_at DESC");
if ($dRes) while ($r = mysqli_fetch_assoc($dRes)) $deleted[] = $r;

$dTotal = (int)(mysqli_fetch_assoc(mysqli_query($connection,"SELECT COUNT(*) AS c FROM deleted_students"))['c']??0);

$aWhere = 'a.attendance_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)';
if ($q !== '') {
    $like = "%$qs%";
    $aWhere .= " AND (s.name LIKE '$like' OR s.lrn LIKE '$like' OR s.section LIKE '$like')";
}
$attLogs = [];
$aRes = mysqli_query($connection,"SELECT a.id,a.attendance_date,a.time_in,a.time_out,a.status,
    s.name,s.lrn,s.year_level,s.section,
    DATEDIFF(DATE_ADD(a.attendance_date, INTERVAL 30 DAY), CURDATE()) AS days_left
    FROM attendance a JOIN students s ON s.id=a.student_id
    WHERE $aWhere ORDER BY a.attendance_date DESC, a.time_in DESC LIMIT 200");
if ($aRes) while ($r = mysqli_fetch_assoc($aRes)) $attLogs[] = $r;

$aTotal = (int)(mysqli_fetch_assoc(mysqli_query($connection,"SELECT COUNT(*) AS c FROM attendance WHERE attendance_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)"))['c']??0);

include_once 'header.php';
?>
<style>
    .hist-tabs{display:flex;gap:8px;margin-bottom:20px;}
    .hist-tab{padding:9px 22px;border-radius:10px;font-weight:700;font-size:13px;border:2px solid #e9ecef;background:white;color:#999;cursor:pointer;text-decoration:none;transition:all .2s;}
    .hist-tab.active,.hist-tab:hover{background:var(--jasmine-green);color:var(--primary-dark);border-color:var(--jasmine-green);}
    .days-badge{display:inline-block;padding:2px 8px;border-radius:12px;font-size:11px;font-weight:700;}
    .days-ok{background:rgba(76,175,80,.15);color:#2e7d32;}
    .days-warn{background:rgba(255,152,0,.15);color:#e65100;}
    .days-crit{background:rgba(211,47,47,.12);color:#d32f2f;}
    .log-badge{display:inline-block;padding:3px 9px;border-radius:6px;font-size:11px;font-weight:700;text-transform:uppercase;}
    .log-in{background:rgba(76,175,80,.15);color:#2e7d32;}
    .log-out{background:rgba(33,150,243,.15);color:#1565c0;}
    .log-late{background:rgba(255,152,0,.15);color:#e65100;}
    .purge-note{font-size:12px;color:#aaa;display:flex;align-items:center;gap:5px;}
    .action-btn-restore{background:rgba(45,80,22,.1);color:var(--primary-dark);border:1px solid rgba(45,80,22,.2);border-radius:8px;padding:5px 10px;font-size:13px;font-weight:600;cursor:pointer;transition:all .2s;}
    .action-btn-restore:hover{background:var(--jasmine-green);}
    .action-btn-perm{background:rgba(211,47,47,.08);color:#d32f2f;border:1px solid rgba(211,47,47,.2);border-radius:8px;padding:5px 10px;font-size:13px;font-weight:600;cursor:pointer;transition:all .2s;}
    .action-btn-perm:hover{background:rgba(211,47,47,.15);}
    .empty-state{display:flex;flex-direction:column;align-items:center;padding:60px 20px;color:rgba(45,80,22,.4);}
    .empty-state i{font-size:48px;margin-bottom:14px;}
</style>

<!-- Tabs -->
<div class="hist-tabs">
    <a href="history.php?tab=deleted&q=<?php echo urlencode($q); ?>"
       class="hist-tab <?php echo $tab==='deleted'?'active':''; ?>">
        <i class="fas fa-trash-restore me-1"></i> Deleted Students
        <span style="font-weight:400;">(<?php echo $dTotal; ?>)</span>
    </a>
    <a href="history.php?tab=attendance&q=<?php echo urlencode($q); ?>"
       class="hist-tab <?php echo $tab==='attendance'?'active':''; ?>">
        <i class="fas fa-clock me-1"></i> Attendance Logs
        <span style="font-weight:400;">(<?php echo $aTotal; ?>)</span>
    </a>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body">

        <!-- Header + Search -->
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <div>
                <?php if ($tab === 'deleted'): ?>
                    <h5 class="mb-0" style="color:var(--primary-dark);font-weight:800;"><i class="fas fa-trash-restore me-2"></i>Deleted Students</h5>
                    <div class="text-muted mt-1" style="font-size:13px;">Records auto-delete after <strong>30 days</strong> · Showing <strong><?php echo count($deleted); ?></strong></div>
                <?php else: ?>
                    <h5 class="mb-0" style="color:var(--primary-dark);font-weight:800;"><i class="fas fa-clock me-2"></i>Attendance Logs</h5>
                    <div class="text-muted mt-1" style="font-size:13px;">Last 30 days · Showing <strong><?php echo count($attLogs); ?></strong> records</div>
                <?php endif; ?>
            </div>
            <form method="GET" class="d-flex gap-2 align-items-center">
                <input type="hidden" name="tab" value="<?php echo htmlspecialchars($tab); ?>">
                <input type="text" name="q" class="form-control form-control-sm"
                       style="border-radius:10px;min-width:220px;"
                       value="<?php echo htmlspecialchars($q); ?>"
                       placeholder="Search…">
                <button type="submit" class="btn btn-sm btn-outline-secondary" style="border-radius:10px;font-weight:700;"><i class="fas fa-search"></i></button>
                <?php if ($q!==''): ?>
                    <a href="history.php?tab=<?php echo urlencode($tab); ?>" class="btn btn-sm btn-outline-secondary" style="border-radius:10px;font-weight:700;">Reset</a>
                <?php endif; ?>
            </form>
        </div>

        <!-- ─── DELETED STUDENTS TAB ─── -->
        <?php if ($tab === 'deleted'): ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr class="text-muted" style="font-size:12px;letter-spacing:.4px;">
                        <th>Name</th><th>LRN</th><th>Year / Section</th>
                        <th>Guardian</th><th>Contact</th><th>RFID</th>
                        <th>Deleted</th><th>Expires In</th><th style="width:150px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($deleted)===0): ?>
                        <tr><td colspan="9"><div class="empty-state"><i class="fas fa-inbox"></i><p>No deleted student records<?php echo $q!==''?' matching your search':''; ?>.</p></div></td></tr>
                    <?php else: foreach ($deleted as $s):
                        $dl = (int)($s['days_left']??0);
                        $dc = $dl <= 3 ? 'days-crit' : ($dl <= 7 ? 'days-warn' : 'days-ok');
                    ?>
                        <tr id="row-<?php echo (int)$s['id']; ?>">
                            <td class="fw-semibold"><?php echo htmlspecialchars($s['name']); ?></td>
                            <td><?php echo htmlspecialchars($s['lrn']); ?></td>
                            <td>
                                <span style="font-size:12px;font-weight:700;"><?php echo htmlspecialchars($s['year_level']); ?></span>
                                <small class="d-block text-muted"><?php echo htmlspecialchars($s['section']); ?></small>
                            </td>
                            <td><?php echo htmlspecialchars($s['guardian_name']??'—'); ?></td>
                            <td><?php echo htmlspecialchars($s['contact_number']??'—'); ?></td>
                            <td><?php echo !empty($s['rfid_uid']) ? '<code style="font-size:11px;">'.htmlspecialchars($s['rfid_uid']).'</code>' : '<span class="text-muted">—</span>'; ?></td>
                            <td>
                                <div style="font-size:11px;color:#999;"><?php echo date('M d, Y', strtotime($s['deleted_at'])); ?></div>
                                <div style="font-size:11px;color:#999;"><?php echo date('h:i A', strtotime($s['deleted_at'])); ?></div>
                                <?php if (!empty($s['deleted_by'])): ?>
                                    <div style="font-size:11px;font-weight:600;color:var(--primary-dark);"><i class="fas fa-user" style="font-size:9px;"></i> <?php echo htmlspecialchars($s['deleted_by']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td><span class="days-badge <?php echo $dc; ?>"><?php echo $dl; ?> day<?php echo $dl!==1?'s':''; ?></span></td>
                            <td>
                                <div class="d-flex gap-2">
                                    <button class="action-btn-restore" title="Restore"
                                        onclick="restoreStudent(<?php echo (int)$s['id']; ?>,'<?php echo htmlspecialchars(addslashes($s['name'])); ?>')">
                                        <i class="fas fa-undo"></i> Restore
                                    </button>
                                    <button class="action-btn-perm" title="Delete forever"
                                        onclick="permanentDelete(<?php echo (int)$s['id']; ?>,'<?php echo htmlspecialchars(addslashes($s['name'])); ?>')">
                                        <i class="fas fa-trash-alt"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <!-- ─── ATTENDANCE LOGS TAB ─── -->
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr class="text-muted" style="font-size:12px;letter-spacing:.4px;">
                        <th>Date</th><th>Student</th><th>LRN</th>
                        <th>Year / Section</th><th>Time In</th><th>Time Out</th><th>Status</th><th>Expires In</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($attLogs)===0): ?>
                        <tr><td colspan="7"><div class="empty-state"><i class="fas fa-calendar-times"></i><p>No attendance logs<?php echo $q!==''?' matching your search':''; ?> in the last 30 days.</p></div></td></tr>
                    <?php else: foreach ($attLogs as $a):
                        $sc = $a['time_out'] ? 'log-out' : 'log-in';
                        $sl = $a['time_out'] ? 'Time Out' : 'Time In';
                        $dl = (int)($a['days_left'] ?? 0);
                        $dc = $dl <= 3 ? 'days-crit' : ($dl <= 7 ? 'days-warn' : 'days-ok');
                    ?>
                        <tr>
                            <td style="font-size:13px;font-weight:600;color:var(--primary-dark);"><?php echo date('M d, Y', strtotime($a['attendance_date'])); ?></td>
                            <td class="fw-semibold"><?php echo htmlspecialchars($a['name']); ?></td>
                            <td><?php echo htmlspecialchars($a['lrn']); ?></td>
                            <td>
                                <span style="font-size:12px;font-weight:700;"><?php echo htmlspecialchars($a['year_level']); ?></span>
                                <small class="d-block text-muted"><?php echo htmlspecialchars($a['section']); ?></small>
                            </td>
                            <td><?php echo $a['time_in']  ? date('h:i A', strtotime($a['time_in']))  : '—'; ?></td>
                            <td><?php echo $a['time_out'] ? date('h:i A', strtotime($a['time_out'])) : '—'; ?></td>
                            <td><span class="log-badge <?php echo $sc; ?>"><?php echo $sl; ?></span></td>
                            <td><span class="days-badge <?php echo $dc; ?>"><?php echo $dl; ?> day<?php echo $dl !== 1 ? 's' : ''; ?></span></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

    </div>
</div>

<div class="mt-2 purge-note"><i class="fas fa-info-circle"></i> Records older than 30 days are automatically removed.</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded',function(){const el=document.getElementById('pageTitle');if(el)el.textContent='History';});

    function restoreStudent(id, name) {
        Swal.fire({icon:'question',title:'Restore Student?',html:`<strong>${name}</strong> will be moved back to active students.`,
            showCancelButton:true,confirmButtonText:'<i class="fas fa-undo"></i> Restore',confirmButtonColor:'#2d5016',cancelButtonColor:'#aaa'
        }).then(r=>{
            if(!r.isConfirmed)return;
            const fd=new FormData();fd.append('action','restore');fd.append('id',id);
            fetch('history.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
                if(d.status==='success'){
                    Swal.fire({icon:'success',title:'Restored!',text:d.message,confirmButtonColor:'#E2EAB1'}).then(()=>{
                        const row=document.getElementById('row-'+id);
                        if(row){row.style.transition='opacity .4s';row.style.opacity='0';setTimeout(()=>row.remove(),400);}
                    });
                } else Swal.fire({icon:'error',title:'Error',text:d.message,confirmButtonColor:'#E2EAB1'});
            }).catch(()=>Swal.fire({icon:'error',title:'Connection Error',confirmButtonColor:'#E2EAB1'}));
        });
    }

    function permanentDelete(id, name) {
        Swal.fire({icon:'warning',title:'Delete Forever?',html:`<strong>${name}</strong>'s record will be <strong>permanently erased</strong>.`,
            showCancelButton:true,confirmButtonText:'<i class="fas fa-trash-alt"></i> Delete Forever',confirmButtonColor:'#d32f2f',cancelButtonColor:'#aaa'
        }).then(r=>{
            if(!r.isConfirmed)return;
            const fd=new FormData();fd.append('action','permanent_delete');fd.append('id',id);
            fetch('history.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
                if(d.status==='success'){
                    Swal.fire({icon:'success',title:'Deleted',text:d.message,confirmButtonColor:'#E2EAB1'}).then(()=>{
                        const row=document.getElementById('row-'+id);
                        if(row){row.style.transition='opacity .4s';row.style.opacity='0';setTimeout(()=>row.remove(),400);}
                    });
                } else Swal.fire({icon:'error',title:'Error',text:d.message,confirmButtonColor:'#E2EAB1'});
            }).catch(()=>Swal.fire({icon:'error',title:'Connection Error',confirmButtonColor:'#E2EAB1'}));
        });
    }
</script>

</div>
</div>

</body>
</html>
