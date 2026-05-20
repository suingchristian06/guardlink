<?php
require_once 'db_config.php';

require_once 'auth.php';

$yearLevel = 'Grade 12';

$pageTitle = 'Grade 12 Students';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    requireLogin(true);
    header('Content-Type: application/json');

    $action = $_POST['action'];

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid student.']);
            exit();
        }


        $stu_res = mysqli_query($connection, "SELECT * FROM students WHERE id = {$id} AND year_level = '{$yearLevel}' LIMIT 1");
        if (!$stu_res || mysqli_num_rows($stu_res) === 0) {
            echo json_encode(['status' => 'error', 'message' => 'Student not found.']);
            exit();
        }
        $stu = mysqli_fetch_assoc($stu_res);


        $deleted_by = '';
        if (function_exists('currentUser')) {
            $cu = currentUser();
            $deleted_by = mysqli_real_escape_string($connection, (string)($cu['full_name'] ?? $cu['username'] ?? ''));
        }

        $arch_lrn        = mysqli_real_escape_string($connection, $stu['lrn']);
        $arch_name       = mysqli_real_escape_string($connection, $stu['name']);
        $arch_year       = mysqli_real_escape_string($connection, $stu['year_level']);
        $arch_section    = mysqli_real_escape_string($connection, $stu['section']);
        $arch_guardian   = mysqli_real_escape_string($connection, $stu['guardian_name'] ?? '');
        $arch_contact    = mysqli_real_escape_string($connection, $stu['contact_number'] ?? '');
        $arch_rfid       = $stu['rfid_uid'] ? "'" . mysqli_real_escape_string($connection, $stu['rfid_uid']) . "'" : "NULL";
        $arch_photo      = $stu['photo']    ? "'" . mysqli_real_escape_string($connection, $stu['photo'])    . "'" : "NULL";
        $arch_created_at = $stu['created_at'] ? "'" . mysqli_real_escape_string($connection, $stu['created_at']) . "'" : "NOW()";

        mysqli_query($connection, "
            INSERT INTO deleted_students
                (original_id, lrn, name, year_level, section, guardian_name, contact_number, rfid_uid, photo, created_at, deleted_by)
            VALUES
                ({$id}, '{$arch_lrn}', '{$arch_name}', '{$arch_year}', '{$arch_section}',
                 '{$arch_guardian}', '{$arch_contact}', {$arch_rfid}, {$arch_photo}, {$arch_created_at}, '{$deleted_by}')
        ");

        $del = mysqli_query($connection, "DELETE FROM students WHERE id = {$id} AND year_level = '{$yearLevel}'");
        if ($del) {
            echo json_encode(['status' => 'success', 'message' => 'Student deleted and moved to history.']);
            exit();
        }

        echo json_encode(['status' => 'error', 'message' => 'Failed to delete student.']);
        exit();
    }

    if ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $name = mysqli_real_escape_string($connection, trim($_POST['name'] ?? ''));
        $lrn = mysqli_real_escape_string($connection, trim($_POST['lrn'] ?? ''));
        $section = mysqli_real_escape_string($connection, trim($_POST['section'] ?? ''));
        $guardian_name = mysqli_real_escape_string($connection, trim($_POST['guardian_name'] ?? ''));
        $contact_number = mysqli_real_escape_string($connection, trim($_POST['contact_number'] ?? ''));
        $rfid_uid = mysqli_real_escape_string($connection, trim($_POST['rfid_uid'] ?? ''));

        $photo_filename = null;
        if (isset($_FILES['photo']) && is_array($_FILES['photo']) && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if (($_FILES['photo']['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                echo json_encode(['status' => 'error', 'message' => 'Photo upload failed.']);
                exit();
            }

            $tmp = $_FILES['photo']['tmp_name'] ?? '';
            $size = (int)($_FILES['photo']['size'] ?? 0);
            $original = (string)($_FILES['photo']['name'] ?? '');
            $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));

            if ($size <= 0 || $size > 2 * 1024 * 1024) {
                echo json_encode(['status' => 'error', 'message' => 'Photo must be less than 2MB.']);
                exit();
            }

            if (!in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
                echo json_encode(['status' => 'error', 'message' => 'Invalid photo format. Please upload JPG or PNG.']);
                exit();
            }

            $imgInfo = @getimagesize($tmp);
            if ($imgInfo === false) {
                echo json_encode(['status' => 'error', 'message' => 'Invalid image file.']);
                exit();
            }

            $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'students' . DIRECTORY_SEPARATOR;
            if (!is_dir($uploadDir)) {
                @mkdir($uploadDir, 0755, true);
            }

            $photo_filename = 'student_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
            $dest = $uploadDir . $photo_filename;

            if (!move_uploaded_file($tmp, $dest)) {
                echo json_encode(['status' => 'error', 'message' => 'Failed to save uploaded photo.']);
                exit();
            }
        }

        if ($id <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid student.']);
            exit();
        }

        if ($name === '' || strlen($name) < 3 || strlen($name) > 100) {
            echo json_encode(['status' => 'error', 'message' => 'Name must be between 3 and 100 characters.']);
            exit();
        }

        if (!preg_match('/^\d{12}$/', $lrn)) {
            echo json_encode(['status' => 'error', 'message' => 'LRN must be exactly 12 digits.']);
            exit();
        }

        if ($section === '' || strlen($section) < 2 || strlen($section) > 50) {
            echo json_encode(['status' => 'error', 'message' => 'Section must be between 2 and 50 characters.']);
            exit();
        }

        if ($contact_number !== '' && !preg_match('/^09\d{9}$|^\+639\d{9}$/', $contact_number)) {
            echo json_encode(['status' => 'error', 'message' => 'Contact Number must be in format: 09123456789 or +639123456789.']);
            exit();
        }

        $dup_lrn = mysqli_query($connection, "SELECT id FROM students WHERE lrn = '{$lrn}' AND id <> {$id} LIMIT 1");
        if ($dup_lrn && mysqli_num_rows($dup_lrn) > 0) {
            echo json_encode(['status' => 'error', 'message' => 'This LRN is already used by another student.']);
            exit();
        }

        if ($rfid_uid !== '') {
            $dup_rfid = mysqli_query($connection, "SELECT id FROM students WHERE rfid_uid = '{$rfid_uid}' AND id <> {$id} LIMIT 1");
            if ($dup_rfid && mysqli_num_rows($dup_rfid) > 0) {
                echo json_encode(['status' => 'error', 'message' => 'This RFID UID is already mapped to another student.']);
                exit();
            }
        }

        $photo_sql = $photo_filename ? ", photo = '" . mysqli_real_escape_string($connection, $photo_filename) . "'" : "";
        $upd = mysqli_query($connection, "
            UPDATE students SET
                name = '{$name}',
                lrn = '{$lrn}',
                section = '{$section}',
                guardian_name = '{$guardian_name}',
                contact_number = '{$contact_number}',
                rfid_uid = " . ($rfid_uid === '' ? "NULL" : "'{$rfid_uid}'") . ",
                updated_at = NOW()
                {$photo_sql}
            WHERE id = {$id} AND year_level = '{$yearLevel}'
        ");

        if ($upd) {
            echo json_encode(['status' => 'success', 'message' => 'Student updated successfully.']);
            exit();
        }

        echo json_encode(['status' => 'error', 'message' => 'Failed to update student.']);
        exit();
    }

    echo json_encode(['status' => 'error', 'message' => 'Invalid action.']);
    exit();
}

$q = trim($_GET['q'] ?? '');
$q_safe = mysqli_real_escape_string($connection, $q);

requireLogin(false);
requireNotGuard();

$where = "year_level = '{$yearLevel}'";
if ($q !== '') {
    $like = "%{$q_safe}%";
    $where .= " AND (name LIKE '{$like}' OR lrn LIKE '{$like}' OR section LIKE '{$like}' OR rfid_uid LIKE '{$like}')";
}

$students = [];
$res = mysqli_query($connection, "SELECT id, lrn, name, year_level, section, guardian_name, contact_number, rfid_uid, photo, created_at, updated_at FROM students WHERE {$where} ORDER BY name ASC");
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $students[] = $row;
    }
}

include_once 'header.php';
?>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h5 class="mb-0" style="color: var(--primary-dark); font-weight: 800;">Grade 12 Students</h5>
                <div class="text-muted" style="font-size: 13px; margin-top: 6px;">Total: <strong><?php echo count($students); ?></strong></div>
            </div>
            <a href="register.php" class="btn btn-sm" style="background: var(--jasmine-green); color: var(--primary-dark); font-weight: 700; border-radius: 10px;">
                <i class="fas fa-plus"></i> Register New
            </a>
        </div>

        <form method="GET" class="row g-2 align-items-end mb-3">
            <div class="col-md-6">
                <label class="form-label fw-semibold">Search</label>
                <input type="text" name="q" class="form-control" value="<?php echo htmlspecialchars($q); ?>" placeholder="Search by name, LRN, section, RFID UID">
            </div>
            <div class="col-md-6 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-secondary" style="border-radius: 10px; font-weight: 700;">
                    <i class="fas fa-search"></i> Search
                </button>
                <a href="grade12-students.php" class="btn btn-sm btn-outline-secondary" style="border-radius: 10px; font-weight: 700;">Reset</a>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr class="text-muted" style="font-size: 12px; letter-spacing: 0.4px;">
                        <th style="width: 56px;">Photo</th>
                        <th>Name</th>
                        <th>LRN</th>
                        <th>Section</th>
                        <th>Guardian</th>
                        <th>Contact</th>
                        <th>RFID UID</th>
                        <th style="width: 160px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($students) === 0): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted" style="padding: 24px;">No students found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($students as $s): ?>
                            <?php
                                $isNew     = !empty($s['created_at']) && (time() - strtotime($s['created_at'])) < 86400;
                                $isUpdated = !empty($s['updated_at'])
                                    && (time() - strtotime($s['updated_at'])) < 86400
                                    && abs(strtotime($s['updated_at']) - strtotime($s['created_at'])) > 60;
                            ?>
                            <tr style="<?php echo $isUpdated
                                ? 'background:rgba(21,101,192,0.06);border-left:3px solid #1565c0;'
                                : ($isNew ? 'background:linear-gradient(90deg,rgba(226,234,177,0.35) 0%,transparent 60%);border-left:3px solid #6aaa2e;' : ''); ?>">
                                <td>
                                    <?php
                                        $p = $s['photo'] ?? '';
                                        $src = (!empty($p) && file_exists(__DIR__ . '/uploads/students/' . $p)) ? ('uploads/students/' . $p) : 'assets/images/default-student.png';
                                    ?>
                                    <img src="<?php echo htmlspecialchars($src); ?>" alt="Photo" style="width: 42px; height: 42px; border-radius: 10px; object-fit: cover; border: 2px solid rgba(226, 234, 177, 0.8);">
                                </td>
                                <td class="fw-semibold">
                                    <?php echo htmlspecialchars($s['name']); ?>
                                    <?php if ($isNew): ?>
                                        <span style="background:#2e7d32;color:#fff;border-radius:20px;padding:2px 8px;font-size:10px;font-weight:800;margin-left:6px;vertical-align:middle;letter-spacing:0.5px;">NEW</span>
                                    <?php endif; ?>
                                    <?php if ($isUpdated): ?>
                                        <span style="background:#1565c0;color:#fff;border-radius:20px;padding:2px 8px;font-size:10px;font-weight:800;margin-left:6px;vertical-align:middle;letter-spacing:0.5px;">UPDATED</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($s['lrn']); ?></td>
                                <td><?php echo htmlspecialchars($s['section']); ?></td>
                                <td><?php echo htmlspecialchars($s['guardian_name'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($s['contact_number'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($s['rfid_uid'] ?? ''); ?></td>
                                <td>
                                    <div class="d-flex gap-2">
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-secondary"
                                            style="border-radius: 10px; font-weight: 700;"
                                            onclick='openEditModal(<?php echo json_encode($s, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                                        >
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-danger"
                                            style="border-radius: 10px; font-weight: 700;"
                                            onclick="deleteStudent(<?php echo (int)$s['id']; ?>)"
                                        >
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

<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="border-radius: 14px; overflow: hidden;">
            <div class="modal-header" style="background: linear-gradient(135deg, var(--jasmine-green) 0%, #d4e0a1 100%);">
                <h5 class="modal-title" style="color: var(--primary-dark); font-weight: 800;">Edit Student</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="editForm">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="id" id="edit_id">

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
                            <input type="text" class="form-control" name="contact_number" id="edit_contact_number" placeholder="09123456789 or +639123456789">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Update Photo (Optional)</label>
                            <input type="file" class="form-control" name="photo" id="edit_photo" accept="image/png, image/jpeg">
                            <div class="text-muted" style="font-size: 12px; margin-top: 6px;">Accepted formats: JPG, PNG (max 2MB)</div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" style="border-radius: 10px; font-weight: 700;" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm" style="background: var(--jasmine-green); color: var(--primary-dark); font-weight: 800; border-radius: 10px;" onclick="submitEdit()">Save Changes</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const el = document.getElementById('pageTitle');
        if (el) el.textContent = 'Grade 12 Students';
    });

    function openEditModal(student) {
        document.getElementById('edit_id').value = student.id || '';
        document.getElementById('edit_name').value = student.name || '';
        document.getElementById('edit_lrn').value = student.lrn || '';
        document.getElementById('edit_section').value = student.section || '';
        document.getElementById('edit_guardian_name').value = student.guardian_name || '';
        document.getElementById('edit_contact_number').value = student.contact_number || '';
        document.getElementById('edit_rfid_uid').value = student.rfid_uid || '';

        const modal = new bootstrap.Modal(document.getElementById('editModal'));
        modal.show();
    }

    function submitEdit() {
        const form = document.getElementById('editForm');
        const formData = new FormData(form);

        fetch('grade12-students.php', {
            method: 'POST',
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            if (data.status === 'success') {
                Swal.fire({
                    icon: 'success',
                    title: 'Saved',
                    text: data.message,
                    confirmButtonColor: '#E2EAB1'
                }).then(() => location.reload());
            } else {
                Swal.fire({
                    icon: 'error',
                    title: 'Update Failed',
                    text: data.message || 'Failed to update student.',
                    confirmButtonColor: '#E2EAB1'
                });
            }
        })
        .catch(() => {
            Swal.fire({
                icon: 'error',
                title: 'Connection Error',
                text: 'Please try again.',
                confirmButtonColor: '#E2EAB1'
            });
        });
    }

    function deleteStudent(id) {
        Swal.fire({
            icon: 'warning',
            title: 'Delete this student?',
            text: 'The student will be moved to History and can be restored later.',
            showCancelButton: true,
            confirmButtonText: 'Delete',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#d32f2f'
        }).then(result => {
            if (!result.isConfirmed) return;

            const formData = new FormData();
            formData.append('action', 'delete');
            formData.append('id', id);

            fetch('grade12-students.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    Swal.fire({
                        icon: 'success',
                        title: 'Deleted',
                        text: data.message,
                        confirmButtonColor: '#E2EAB1'
                    }).then(() => location.reload());
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Delete Failed',
                        text: data.message || 'Failed to delete student.',
                        confirmButtonColor: '#E2EAB1'
                    });
                }
            })
            .catch(() => {
                Swal.fire({
                    icon: 'error',
                    title: 'Connection Error',
                    text: 'Please try again.',
                    confirmButtonColor: '#E2EAB1'
                });
            });
        });
    }
</script>

</div>
</div>

</body>
</html>
