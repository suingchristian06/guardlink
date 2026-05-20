<?php
require_once 'db_config.php';
require_once 'auth.php';

requireAdmin(false);

$pageTitle = 'Users';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    requireAdmin(true);
    header('Content-Type: application/json');

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create') {
        $username = mysqli_real_escape_string($connection, trim($_POST['username'] ?? ''));
        $email = mysqli_real_escape_string($connection, trim($_POST['email'] ?? ''));
        $full_name = mysqli_real_escape_string($connection, trim($_POST['full_name'] ?? ''));
        $role = mysqli_real_escape_string($connection, trim($_POST['role'] ?? 'staff'));
        $password = (string)($_POST['password'] ?? '');

        if ($username === '' || $email === '' || $full_name === '' || $password === '') {
            echo json_encode(['status' => 'error', 'message' => 'All fields are required.']);
            exit();
        }

        if (!in_array($role, ['admin', 'staff', 'guard'], true)) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid role.']);
            exit();
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid email address.']);
            exit();
        }

        if (strlen($password) < 6) {
            echo json_encode(['status' => 'error', 'message' => 'Password must be at least 6 characters.']);
            exit();
        }

        $dup_u = mysqli_query($connection, "SELECT id FROM users WHERE username = '{$username}' LIMIT 1");
        if ($dup_u && mysqli_num_rows($dup_u) > 0) {
            echo json_encode(['status' => 'error', 'message' => 'Username already exists.']);
            exit();
        }

        $dup_e = mysqli_query($connection, "SELECT id FROM users WHERE email = '{$email}' LIMIT 1");
        if ($dup_e && mysqli_num_rows($dup_e) > 0) {
            echo json_encode(['status' => 'error', 'message' => 'Email already exists.']);
            exit();
        }

        $hash = password_hash($password, PASSWORD_BCRYPT);
        $ins = mysqli_query($connection, "INSERT INTO users (username, email, full_name, password, role, is_active) VALUES ('{$username}', '{$email}', '{$full_name}', '" . mysqli_real_escape_string($connection, $hash) . "', '{$role}', 1)");

        if ($ins) {
            echo json_encode(['status' => 'success', 'message' => 'User created successfully.']);
            exit();
        }

        echo json_encode(['status' => 'error', 'message' => 'Failed to create user.']);
        exit();
    }

    if ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $email = mysqli_real_escape_string($connection, trim($_POST['email'] ?? ''));
        $full_name = mysqli_real_escape_string($connection, trim($_POST['full_name'] ?? ''));
        $role = mysqli_real_escape_string($connection, trim($_POST['role'] ?? 'staff'));
        $is_active = (int)($_POST['is_active'] ?? 1) ? 1 : 0;

        if ($id <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid user.']);
            exit();
        }

        if ($email === '' || $full_name === '') {
            echo json_encode(['status' => 'error', 'message' => 'Email and full name are required.']);
            exit();
        }

        if (!in_array($role, ['admin', 'staff', 'guard'], true)) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid role.']);
            exit();
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid email address.']);
            exit();
        }

        $dup_e = mysqli_query($connection, "SELECT id FROM users WHERE email = '{$email}' AND id <> {$id} LIMIT 1");
        if ($dup_e && mysqli_num_rows($dup_e) > 0) {
            echo json_encode(['status' => 'error', 'message' => 'Email already exists.']);
            exit();
        }

        $upd = mysqli_query($connection, "UPDATE users SET email = '{$email}', full_name = '{$full_name}', role = '{$role}', is_active = {$is_active} WHERE id = {$id}");
        if ($upd) {
            echo json_encode(['status' => 'success', 'message' => 'User updated successfully.']);
            exit();
        }

        echo json_encode(['status' => 'error', 'message' => 'Failed to update user.']);
        exit();
    }

    if ($action === 'reset_password') {
        $id = (int)($_POST['id'] ?? 0);
        $new_password = (string)($_POST['new_password'] ?? '');

        if ($id <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid user.']);
            exit();
        }

        if (strlen($new_password) < 6) {
            echo json_encode(['status' => 'error', 'message' => 'Password must be at least 6 characters.']);
            exit();
        }

        $hash = password_hash($new_password, PASSWORD_BCRYPT);
        $upd = mysqli_query($connection, "UPDATE users SET password = '" . mysqli_real_escape_string($connection, $hash) . "' WHERE id = {$id}");
        if ($upd) {
            echo json_encode(['status' => 'success', 'message' => 'Password reset successfully.']);
            exit();
        }

        echo json_encode(['status' => 'error', 'message' => 'Failed to reset password.']);
        exit();
    }

    echo json_encode(['status' => 'error', 'message' => 'Invalid action.']);
    exit();
}

$users = [];
$res = mysqli_query($connection, "SELECT id, username, email, full_name, role, is_active, created_at FROM users ORDER BY id DESC");
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $users[] = $row;
    }
}

include_once 'header.php';
?>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0" style="color: var(--primary-dark); font-weight: 800;">User Management</h5>
            <button type="button" class="btn btn-sm" style="background: var(--jasmine-green); color: var(--primary-dark); font-weight: 800; border-radius: 10px;" onclick="openCreateModal()">
                <i class="fas fa-user-plus"></i> Add User
            </button>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr class="text-muted" style="font-size: 12px; letter-spacing: 0.4px;">
                        <th>Username</th>
                        <th>Full Name</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th style="width: 210px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($users) === 0): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted" style="padding: 24px;">No users found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($users as $u): ?>
                            <tr>
                                <td class="fw-semibold"><?php echo htmlspecialchars($u['username']); ?></td>
                                <td><?php echo htmlspecialchars($u['full_name']); ?></td>
                                <td><?php echo htmlspecialchars($u['email']); ?></td>
                                <td><?php echo htmlspecialchars($u['role']); ?></td>
                                <td>
                                    <?php if ((int)$u['is_active']): ?>
                                        <span class="badge" style="background: rgba(45, 80, 22, 0.15); color: var(--primary-dark);">Active</span>
                                    <?php else: ?>
                                        <span class="badge" style="background: rgba(211, 47, 47, 0.15); color: #d32f2f;">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-sm btn-outline-secondary" style="border-radius: 10px; font-weight: 700;" onclick='openEditModal(<?php echo json_encode($u, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" style="border-radius: 10px; font-weight: 700;" onclick='openResetModal(<?php echo (int)$u['id']; ?>, <?php echo json_encode($u['username']); ?>)'>
                                            <i class="fas fa-key"></i>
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

<div class="modal fade" id="createModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="border-radius: 14px; overflow: hidden;">
            <div class="modal-header" style="background: linear-gradient(135deg, var(--jasmine-green) 0%, #d4e0a1 100%);">
                <h5 class="modal-title" style="color: var(--primary-dark); font-weight: 800;">Add User</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="createForm">
                    <input type="hidden" name="action" value="create">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Username</label>
                            <input type="text" class="form-control" name="username" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Email</label>
                            <input type="email" class="form-control" name="email" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Full Name</label>
                            <input type="text" class="form-control" name="full_name" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Role</label>
                            <select class="form-select" name="role" required>
                                <option value="admin">Admin</option>
                                <option value="staff">Staff</option>
                                <option value="guard">Guard</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Password</label>
                            <input type="password" class="form-control" name="password" required>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" style="border-radius: 10px; font-weight: 700;" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm" style="background: var(--jasmine-green); color: var(--primary-dark); font-weight: 800; border-radius: 10px;" onclick="submitCreate()">Create</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="border-radius: 14px; overflow: hidden;">
            <div class="modal-header" style="background: linear-gradient(135deg, var(--jasmine-green) 0%, #d4e0a1 100%);">
                <h5 class="modal-title" style="color: var(--primary-dark); font-weight: 800;">Edit User</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="editForm">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="id" id="edit_id">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Username</label>
                            <input type="text" class="form-control" id="edit_username" disabled>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Email</label>
                            <input type="email" class="form-control" name="email" id="edit_email" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Full Name</label>
                            <input type="text" class="form-control" name="full_name" id="edit_full_name" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Role</label>
                            <select class="form-select" name="role" id="edit_role" required>
                                <option value="admin">Admin</option>
                                <option value="staff">Staff</option>
                                <option value="guard">Guard</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Active</label>
                            <select class="form-select" name="is_active" id="edit_is_active" required>
                                <option value="1">Yes</option>
                                <option value="0">No</option>
                            </select>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" style="border-radius: 10px; font-weight: 700;" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm" style="background: var(--jasmine-green); color: var(--primary-dark); font-weight: 800; border-radius: 10px;" onclick="submitEdit()">Save</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="resetModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content" style="border-radius: 14px; overflow: hidden;">
            <div class="modal-header" style="background: linear-gradient(135deg, var(--jasmine-green) 0%, #d4e0a1 100%);">
                <h5 class="modal-title" style="color: var(--primary-dark); font-weight: 800;">Reset Password</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="resetForm">
                    <input type="hidden" name="action" value="reset_password">
                    <input type="hidden" name="id" id="reset_id">
                    <div class="mb-2 text-muted" style="font-size: 13px;">User: <span id="reset_username" class="fw-semibold"></span></div>
                    <label class="form-label fw-semibold">New Password</label>
                    <input type="password" class="form-control" name="new_password" id="reset_new_password" required>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" style="border-radius: 10px; font-weight: 700;" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm" style="background: var(--jasmine-green); color: var(--primary-dark); font-weight: 800; border-radius: 10px;" onclick="submitReset()">Reset</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function openCreateModal() {
        const modal = new bootstrap.Modal(document.getElementById('createModal'));
        modal.show();
    }

    function openEditModal(user) {
        document.getElementById('edit_id').value = user.id || '';
        document.getElementById('edit_username').value = user.username || '';
        document.getElementById('edit_email').value = user.email || '';
        document.getElementById('edit_full_name').value = user.full_name || '';
        document.getElementById('edit_role').value = user.role || 'staff';
        document.getElementById('edit_is_active').value = (parseInt(user.is_active, 10) ? '1' : '0');

        const modal = new bootstrap.Modal(document.getElementById('editModal'));
        modal.show();
    }

    function openResetModal(id, username) {
        document.getElementById('reset_id').value = id;
        document.getElementById('reset_username').textContent = username;
        document.getElementById('reset_new_password').value = '';

        const modal = new bootstrap.Modal(document.getElementById('resetModal'));
        modal.show();
    }

    function submitCreate() {
        const form = document.getElementById('createForm');
        const formData = new FormData(form);

        fetch('users.php', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    Swal.fire({ icon: 'success', title: 'Created', text: data.message, confirmButtonColor: '#E2EAB1' })
                        .then(() => location.reload());
                } else {
                    Swal.fire({ icon: 'error', title: 'Create Failed', text: data.message || 'Failed to create user.', confirmButtonColor: '#E2EAB1' });
                }
            })
            .catch(() => Swal.fire({ icon: 'error', title: 'Connection Error', text: 'Please try again.', confirmButtonColor: '#E2EAB1' }));
    }

    function submitEdit() {
        const form = document.getElementById('editForm');
        const formData = new FormData(form);

        fetch('users.php', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    Swal.fire({ icon: 'success', title: 'Saved', text: data.message, confirmButtonColor: '#E2EAB1' })
                        .then(() => location.reload());
                } else {
                    Swal.fire({ icon: 'error', title: 'Update Failed', text: data.message || 'Failed to update user.', confirmButtonColor: '#E2EAB1' });
                }
            })
            .catch(() => Swal.fire({ icon: 'error', title: 'Connection Error', text: 'Please try again.', confirmButtonColor: '#E2EAB1' }));
    }

    function submitReset() {
        const form = document.getElementById('resetForm');
        const formData = new FormData(form);

        fetch('users.php', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    Swal.fire({ icon: 'success', title: 'Reset', text: data.message, confirmButtonColor: '#E2EAB1' })
                        .then(() => location.reload());
                } else {
                    Swal.fire({ icon: 'error', title: 'Reset Failed', text: data.message || 'Failed to reset password.', confirmButtonColor: '#E2EAB1' });
                }
            })
            .catch(() => Swal.fire({ icon: 'error', title: 'Connection Error', text: 'Please try again.', confirmButtonColor: '#E2EAB1' }));
    }
</script>

</div>
</div>

</body>
</html>
