<?php
require_once 'db_config.php';
require_once 'auth.php';
requireLogin(false);
requireNotGuard();

mysqli_query($connection,
    "CREATE TABLE IF NOT EXISTS sections (
        id          INT AUTO_INCREMENT PRIMARY KEY,
        name        VARCHAR(100) NOT NULL,
        strand      VARCHAR(20) DEFAULT NULL,
        year_level  ENUM('Grade 11','Grade 12') NOT NULL,
        created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_section (name, year_level)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

mysqli_query($connection,
    "ALTER TABLE sections CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
mysqli_query($connection,
    "ALTER TABLE sections ADD COLUMN IF NOT EXISTS strand VARCHAR(20) DEFAULT NULL");

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'];

    if ($action === 'add') {
        $name   = trim(mysqli_real_escape_string($connection, $_POST['name'] ?? ''));
        $grade  = $_POST['year_level'] ?? '';
        $strand = mysqli_real_escape_string($connection, trim($_POST['strand'] ?? ''));
        if ($name === '' || !in_array($grade, ['Grade 11','Grade 12'])) {
            echo json_encode(['status'=>'error','message'=>'Name and grade level are required.']);
            exit();
        }
        $strand_sql = $strand !== '' ? "'$strand'" : 'NULL';
        $r = mysqli_query($connection,
            "INSERT INTO sections (name, strand, year_level) VALUES ('$name',$strand_sql,'$grade')");
        echo json_encode($r
            ? ['status'=>'success','message'=>"Section \"$name\" added."]
            : ['status'=>'error','message'=>'Section already exists or DB error.']);
        exit();
    }

    if ($action === 'edit') {
        $id     = (int)($_POST['id'] ?? 0);
        $name   = trim(mysqli_real_escape_string($connection, $_POST['name'] ?? ''));
        $grade  = $_POST['year_level'] ?? '';
        $strand = mysqli_real_escape_string($connection, trim($_POST['strand'] ?? ''));
        if ($id <= 0 || $name === '' || !in_array($grade, ['Grade 11','Grade 12'])) {
            echo json_encode(['status'=>'error','message'=>'Invalid data.']);
            exit();
        }
        $strand_sql = $strand !== '' ? "'$strand'" : 'NULL';
        $r = mysqli_query($connection,
            "UPDATE sections SET name='$name', strand=$strand_sql, year_level='$grade' WHERE id=$id");
        echo json_encode($r
            ? ['status'=>'success','message'=>'Section updated.']
            : ['status'=>'error','message'=>'Update failed or duplicate name.']);
        exit();
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);

        $row = mysqli_fetch_assoc(mysqli_query($connection,
            "SELECT name, year_level FROM sections WHERE id=$id LIMIT 1"));
        if (!$row) {
            echo json_encode(['status'=>'error','message'=>'Section not found.']);
            exit();
        }
        $n = mysqli_real_escape_string($connection, $row['name']);
        $g = mysqli_real_escape_string($connection, $row['year_level']);
        $cnt = (int)(mysqli_fetch_assoc(mysqli_query($connection,
            "SELECT COUNT(*) AS c FROM students WHERE section='$n' AND year_level='$g'"))['c'] ?? 0);
        if ($cnt > 0) {
            echo json_encode(['status'=>'error',
                'message'=>"Cannot delete: $cnt student(s) are assigned to this section."]);
            exit();
        }
        $r = mysqli_query($connection, "DELETE FROM sections WHERE id=$id");
        echo json_encode($r
            ? ['status'=>'success','message'=>'Section deleted.']
            : ['status'=>'error','message'=>'Delete failed.']);
        exit();
    }

    echo json_encode(['status'=>'error','message'=>'Invalid action.']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'get_section_students') {
    requireLogin(true);
    header('Content-Type: application/json');
    $sn = mysqli_real_escape_string($connection, trim($_GET['section'] ?? ''));
    $sg = mysqli_real_escape_string($connection, trim($_GET['year_level'] ?? ''));
    if ($sn === '' || !in_array($sg, ['Grade 11', 'Grade 12'])) {
        echo json_encode(['status'=>'error','message'=>'Invalid parameters.']); exit();
    }
    $rows = [];
    $sr = mysqli_query($connection,
        "SELECT id, name, lrn, photo, guardian_name, contact_number, is_suspended
         FROM students
         WHERE section COLLATE utf8mb4_unicode_ci = '$sn' COLLATE utf8mb4_unicode_ci
           AND year_level = '$sg'
         ORDER BY name ASC");
    if ($sr) while ($r = mysqli_fetch_assoc($sr)) {
        $p = $r['photo'] ?? '';
        $r['photo_src'] = (!empty($p) && file_exists("uploads/students/$p"))
            ? 'uploads/students/' . htmlspecialchars($p)
            : 'assets/images/default-student.png';
        $rows[] = $r;
    }
    echo json_encode(['status'=>'success','students'=>$rows]);
    exit();
}

$sections11 = $sections12 = [];
$res = mysqli_query($connection,
    "SELECT s.id, s.name, s.strand, s.year_level,
            (SELECT COUNT(*) FROM students st
             WHERE st.section COLLATE utf8mb4_unicode_ci = s.name COLLATE utf8mb4_unicode_ci
               AND st.year_level = s.year_level) AS student_count
     FROM sections s ORDER BY s.year_level ASC, s.strand ASC, s.name ASC");
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        if ($row['year_level'] === 'Grade 11') $sections11[] = $row;
        else                                    $sections12[] = $row;
    }
}

$pageTitleText = 'Manage Sections';
include_once 'header.php';
?>

<style>
    .section-card {
        border:none; border-radius:14px;
        box-shadow:0 2px 12px rgba(0,0,0,0.06);
        margin-bottom:28px;
    }
    .section-card-header {
        padding:16px 22px;
        border-radius:14px 14px 0 0;
        font-weight:800; font-size:15px;
        display:flex; align-items:center; gap:10px;
    }
    .g11-header { background:linear-gradient(135deg,rgba(226,234,177,0.7),rgba(226,234,177,0.3)); color:var(--primary-dark); }
    .g12-header { background:linear-gradient(135deg,rgba(33,150,243,0.15),rgba(33,150,243,0.05)); color:#1565c0; }
    .section-row {
        display:flex; align-items:center; justify-content:space-between;
        padding:12px 22px; border-bottom:1px solid #f5f5f5;
        transition:background 0.15s;
    }
    .section-row:last-child { border-bottom:none; }
    .section-row:hover { background:rgba(0,0,0,0.02); }
    .section-name { font-weight:700; font-size:14px; }
    .student-count {
        font-size:12px; font-weight:600; padding:3px 10px;
        border-radius:20px; background:rgba(0,0,0,0.06); color:#555;
    }
    .add-btn {
        background:var(--jasmine-green); color:var(--primary-dark);
        border:none; border-radius:10px; padding:9px 20px;
        font-weight:800; font-size:13px; cursor:pointer;
        display:inline-flex; align-items:center; gap:7px;
        transition:all 0.2s;
    }
    .add-btn:hover { background:#d4e0a1; transform:translateY(-1px); }
    .empty-state { padding:24px; text-align:center; color:#bbb; font-size:13px; }
</style>

<div class="card border-0 shadow-sm">
    <div class="card-body">

        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h5 class="mb-0" style="color:var(--primary-dark);font-weight:800;">Manage Sections</h5>
                <div class="text-muted" style="font-size:13px;margin-top:4px;">
                    Add, edit, or remove sections by grade level.
                </div>
            </div>
            <div class="d-flex gap-2">
                <button class="add-btn" onclick="openAddModal('Grade 11')">
                    <i class="fas fa-plus"></i> Add Grade 11 Section
                </button>
                <button class="add-btn" style="background:rgba(33,150,243,0.12);color:#1565c0;"
                        onclick="openAddModal('Grade 12')">
                    <i class="fas fa-plus"></i> Add Grade 12 Section
                </button>
            </div>
        </div>

        <div class="row g-4">
            <!-- Grade 11 -->
            <div class="col-md-6">
                <div class="section-card">
                    <div class="section-card-header g11-header">
                        <i class="fas fa-layer-group"></i>
                        Grade 11 Sections
                        <span style="margin-left:auto;font-size:12px;font-weight:600;
                               background:rgba(45,80,22,0.15);padding:3px 10px;border-radius:20px;">
                            <?php echo count($sections11); ?> section<?php echo count($sections11)!==1?'s':''; ?>
                        </span>
                    </div>
                    <?php if (empty($sections11)): ?>
                        <div class="empty-state">No Grade 11 sections yet. Click "Add Grade 11 Section" to start.</div>
                    <?php else: ?>
                        <?php foreach ($sections11 as $sec): ?>
                        <div class="section-row">
                            <div class="d-flex align-items-center gap-3">
                                <span class="section-name"
                                      style="cursor:pointer;"
                                      onclick="viewSectionStudents('<?php echo htmlspecialchars(addslashes($sec['name'])); ?>', '<?php echo htmlspecialchars($sec['year_level']); ?>', <?php echo (int)$sec['student_count']; ?>)"
                                      title="View students in this section">
                                    <?php echo htmlspecialchars($sec['name']); ?>
                                </span>
                                <?php if (!empty($sec['strand'])): ?>
                                <span style="font-size:11px;font-weight:700;padding:2px 8px;border-radius:20px;background:rgba(45,80,22,0.12);color:var(--primary-dark);">
                                    <?php echo htmlspecialchars($sec['strand']); ?>
                                </span>
                                <?php endif; ?>
                                <span class="student-count">
                                    <i class="fas fa-user" style="font-size:10px;"></i>
                                    <?php echo $sec['student_count']; ?>
                                </span>
                            </div>
                            <div class="d-flex gap-2">
                                <button class="btn btn-sm btn-outline-secondary" style="border-radius:8px;font-size:12px;"
                                    onclick='openEditModal(<?php echo json_encode($sec, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>)'>
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="btn btn-sm btn-outline-danger" style="border-radius:8px;font-size:12px;"
                                    onclick="deleteSection(<?php echo (int)$sec['id']; ?>, '<?php echo htmlspecialchars(addslashes($sec['name'])); ?>')">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Grade 12 -->
            <div class="col-md-6">
                <div class="section-card">
                    <div class="section-card-header g12-header">
                        <i class="fas fa-layer-group"></i>
                        Grade 12 Sections
                        <span style="margin-left:auto;font-size:12px;font-weight:600;
                               background:rgba(33,150,243,0.12);padding:3px 10px;border-radius:20px;">
                            <?php echo count($sections12); ?> section<?php echo count($sections12)!==1?'s':''; ?>
                        </span>
                    </div>
                    <?php if (empty($sections12)): ?>
                        <div class="empty-state">No Grade 12 sections yet. Click "Add Grade 12 Section" to start.</div>
                    <?php else: ?>
                        <?php foreach ($sections12 as $sec): ?>
                        <div class="section-row">
                            <div class="d-flex align-items-center gap-3">
                                <span class="section-name"
                                      style="cursor:pointer;"
                                      onclick="viewSectionStudents('<?php echo htmlspecialchars(addslashes($sec['name'])); ?>', '<?php echo htmlspecialchars($sec['year_level']); ?>', <?php echo (int)$sec['student_count']; ?>)"
                                      title="View students in this section">
                                    <?php echo htmlspecialchars($sec['name']); ?>
                                </span>
                                <?php if (!empty($sec['strand'])): ?>
                                <span style="font-size:11px;font-weight:700;padding:2px 8px;border-radius:20px;background:rgba(33,150,243,0.12);color:#1565c0;">
                                    <?php echo htmlspecialchars($sec['strand']); ?>
                                </span>
                                <?php endif; ?>
                                <span class="student-count">
                                    <i class="fas fa-user" style="font-size:10px;"></i>
                                    <?php echo $sec['student_count']; ?>
                                </span>
                            </div>
                            <div class="d-flex gap-2">
                                <button class="btn btn-sm btn-outline-secondary" style="border-radius:8px;font-size:12px;"
                                    onclick='openEditModal(<?php echo json_encode($sec, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>)'>
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="btn btn-sm btn-outline-danger" style="border-radius:8px;font-size:12px;"
                                    onclick="deleteSection(<?php echo (int)$sec['id']; ?>, '<?php echo htmlspecialchars(addslashes($sec['name'])); ?>')">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    </div>
</div>

<!-- Add Modal -->
<div class="modal fade" id="addModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm">
        <div class="modal-content" style="border-radius:14px;overflow:hidden;">
            <div class="modal-header" style="background:linear-gradient(135deg,var(--jasmine-green),#d4e0a1);">
                <h5 class="modal-title" style="color:var(--primary-dark);font-weight:800;">
                    <i class="fas fa-plus-circle me-2"></i>Add Section
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="addForm">
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="year_level" id="add_grade">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Grade Level</label>
                        <div id="add_grade_display" class="form-control-plaintext fw-bold" style="color:var(--primary-dark);"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Strand <span style="color:#888;font-size:12px;font-weight:400;">(optional)</span></label>
                        <select class="form-select" name="strand" id="add_strand">
                            <option value="">— None —</option>
                            <option value="ABM">ABM</option>
                            <option value="STEM">STEM</option>
                            <option value="HUMSS">HUMSS</option>
                            <option value="TVL">TVL</option>
                        </select>
                    </div>
                    <div class="mb-1">
                        <label class="form-label fw-semibold">Section Name <span style="color:#d32f2f">*</span></label>
                        <input type="text" class="form-control" name="name" id="add_name"
                               placeholder="e.g. STEM-A, TVL-B" required>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm"
                        style="border-radius:10px;font-weight:700;" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm"
                        style="background:var(--jasmine-green);color:var(--primary-dark);font-weight:800;border-radius:10px;"
                        onclick="submitAdd()">
                    <i class="fas fa-plus me-1"></i> Add Section
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Edit Modal -->
<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm">
        <div class="modal-content" style="border-radius:14px;overflow:hidden;">
            <div class="modal-header" style="background:linear-gradient(135deg,var(--jasmine-green),#d4e0a1);">
                <h5 class="modal-title" style="color:var(--primary-dark);font-weight:800;">
                    <i class="fas fa-edit me-2"></i>Edit Section
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="editForm">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" id="edit_id">
                    <input type="hidden" name="year_level" id="edit_grade">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Grade Level</label>
                        <div id="edit_grade_display" class="form-control-plaintext fw-bold" style="color:var(--primary-dark);"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Strand <span style="color:#888;font-size:12px;font-weight:400;">(optional)</span></label>
                        <select class="form-select" name="strand" id="edit_strand">
                            <option value="">— None —</option>
                            <option value="ABM">ABM</option>
                            <option value="STEM">STEM</option>
                            <option value="HUMSS">HUMSS</option>
                            <option value="TVL">TVL</option>
                        </select>
                    </div>
                    <div class="mb-1">
                        <label class="form-label fw-semibold">Section Name <span style="color:#d32f2f">*</span></label>
                        <input type="text" class="form-control" name="name" id="edit_name" required>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm"
                        style="border-radius:10px;font-weight:700;" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm"
                        style="background:var(--jasmine-green);color:var(--primary-dark);font-weight:800;border-radius:10px;"
                        onclick="submitEdit()">
                    <i class="fas fa-save me-1"></i> Save Changes
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Section Students Modal -->
<div class="modal fade" id="sectionStudentsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content" style="border-radius:14px;overflow:hidden;">
            <div class="modal-header" style="background:linear-gradient(135deg,var(--jasmine-green),#d4e0a1);">
                <div>
                    <h5 class="modal-title" style="color:var(--primary-dark);font-weight:800;margin:0;">
                        <i class="fas fa-users me-2"></i><span id="secModalTitle">Section Students</span>
                    </h5>
                    <div id="secModalSub" style="font-size:12px;color:var(--primary-dark);opacity:0.75;margin-top:2px;"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="padding:20px;">
                <div id="secLoadingSpinner" style="text-align:center;padding:40px;">
                    <div class="spinner-border text-success" role="status"></div>
                    <div style="margin-top:10px;color:#888;font-size:13px;">Loading students...</div>
                </div>
                <div id="secContent" style="display:none;">
                    <div style="overflow-x:auto;">
                        <table class="table table-sm table-hover" style="font-size:13px;">
                            <thead style="background:#f8f9fa;">
                                <tr>
                                    <th style="width:48px;"></th>
                                    <th>Name</th>
                                    <th>LRN</th>
                                    <th>Guardian</th>
                                    <th>Contact</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody id="secTableBody"></tbody>
                        </table>
                    </div>
                    <div id="secEmpty" style="display:none;text-align:center;padding:30px;color:#bbb;">
                        <i class="fas fa-user-slash" style="font-size:28px;margin-bottom:8px;"></i>
                        <div>No students in this section yet.</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer" style="justify-content:space-between;align-items:center;">
                <span id="secStudentCount" style="font-size:12px;color:#888;"></span>
                <button type="button" class="btn btn-outline-secondary btn-sm"
                        style="border-radius:10px;font-weight:700;" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
    function viewSectionStudents(secName, yearLevel, count) {
        document.getElementById('secModalTitle').textContent = secName;
        document.getElementById('secModalSub').textContent   = yearLevel + ' — ' + count + ' student' + (count !== 1 ? 's' : '');
        document.getElementById('secLoadingSpinner').style.display = 'block';
        document.getElementById('secContent').style.display         = 'none';
        document.getElementById('secEmpty').style.display           = 'none';
        document.getElementById('secStudentCount').textContent      = '';
        new bootstrap.Modal(document.getElementById('sectionStudentsModal')).show();

        fetch('sections.php?action=get_section_students&section=' + encodeURIComponent(secName) + '&year_level=' + encodeURIComponent(yearLevel))
            .then(r => r.json())
            .then(d => {
                document.getElementById('secLoadingSpinner').style.display = 'none';
                document.getElementById('secContent').style.display         = 'block';
                if (d.status !== 'success' || d.students.length === 0) {
                    document.getElementById('secEmpty').style.display = 'block';
                    return;
                }
                const students = d.students;
                document.getElementById('secTableBody').innerHTML = students.map(s => {
                    const susp = parseInt(s.is_suspended) === 1;
                    const statusBadge = susp
                        ? `<span style="background:#d32f2f;color:#fff;padding:2px 8px;border-radius:20px;font-size:11px;font-weight:700;">SUSPENDED</span>`
                        : `<span style="background:#e8f5e9;color:#2e7d32;padding:2px 8px;border-radius:20px;font-size:11px;font-weight:700;">Active</span>`;
                    return `<tr style="${susp ? 'background:rgba(211,47,47,0.05);' : ''}">
                        <td><img src="${s.photo_src}" style="width:36px;height:36px;border-radius:8px;object-fit:cover;"></td>
                        <td style="font-weight:700;${susp ? 'color:#d32f2f;' : ''}">${s.name}</td>
                        <td style="color:#888;font-size:12px;">${s.lrn || '—'}</td>
                        <td>${s.guardian_name || '—'}</td>
                        <td>${s.contact_number || '—'}</td>
                        <td>${statusBadge}</td>
                    </tr>`;
                }).join('');
                document.getElementById('secStudentCount').textContent =
                    students.length + ' student' + (students.length !== 1 ? 's' : '') + ' in this section';
            })
            .catch(() => {
                document.getElementById('secLoadingSpinner').style.display = 'none';
                document.getElementById('secContent').style.display         = 'block';
                document.getElementById('secEmpty').style.display           = 'block';
            });
    }

    function openAddModal(grade) {
        document.getElementById('add_grade').value = grade;
        document.getElementById('add_grade_display').textContent = grade;
        document.getElementById('add_name').value  = '';
        document.getElementById('add_strand').value = '';
        new bootstrap.Modal(document.getElementById('addModal')).show();
    }

    function submitAdd() {
        const fd = new FormData(document.getElementById('addForm'));
        fetch('sections.php', { method:'POST', body:fd })
            .then(r => r.json())
            .then(d => {
                if (d.status === 'success') {
                    bootstrap.Modal.getInstance(document.getElementById('addModal')).hide();
                    Swal.fire({ icon:'success', title:'Added!', text:d.message, confirmButtonColor:'#E2EAB1' })
                        .then(() => location.reload());
                } else {
                    Swal.fire({ icon:'error', title:'Error', text:d.message, confirmButtonColor:'#E2EAB1' });
                }
            });
    }

    function openEditModal(sec) {
        document.getElementById('edit_id').value    = sec.id;
        document.getElementById('edit_grade').value = sec.year_level;
        document.getElementById('edit_grade_display').textContent = sec.year_level;
        document.getElementById('edit_name').value  = sec.name;
        document.getElementById('edit_strand').value = sec.strand || '';
        new bootstrap.Modal(document.getElementById('editModal')).show();
    }

    function submitEdit() {
        const fd = new FormData(document.getElementById('editForm'));
        fetch('sections.php', { method:'POST', body:fd })
            .then(r => r.json())
            .then(d => {
                if (d.status === 'success') {
                    bootstrap.Modal.getInstance(document.getElementById('editModal')).hide();
                    Swal.fire({ icon:'success', title:'Updated!', text:d.message, confirmButtonColor:'#E2EAB1' })
                        .then(() => location.reload());
                } else {
                    Swal.fire({ icon:'error', title:'Error', text:d.message, confirmButtonColor:'#E2EAB1' });
                }
            });
    }

    function deleteSection(id, name) {
        Swal.fire({
            icon:'warning', title:'Delete Section?',
            text:`"${name}" will be permanently removed.`,
            showCancelButton:true, confirmButtonText:'Yes, Delete',
            cancelButtonText:'Cancel', confirmButtonColor:'#d32f2f'
        }).then(result => {
            if (!result.isConfirmed) return;
            const fd = new FormData();
            fd.append('action','delete'); fd.append('id', id);
            fetch('sections.php', { method:'POST', body:fd })
                .then(r => r.json())
                .then(d => {
                    if (d.status === 'success') {
                        Swal.fire({ icon:'success', title:'Deleted!', text:d.message, confirmButtonColor:'#E2EAB1' })
                            .then(() => location.reload());
                    } else {
                        Swal.fire({ icon:'error', title:'Cannot Delete', text:d.message, confirmButtonColor:'#E2EAB1' });
                    }
                });
        });
    }
</script>

