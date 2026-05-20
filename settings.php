<?php
require_once 'db_config.php';
require_once 'auth.php';
requireLogin(false);

$pageTitle = 'System Settings';

$cu      = currentUser();
$isAdmin = (is_array($cu) && ($cu['role'] ?? '') === 'admin');

mysqli_query($connection, "CREATE TABLE IF NOT EXISTS system_settings (
    `key`   VARCHAR(80)  PRIMARY KEY,
    `value` VARCHAR(500) NOT NULL DEFAULT '',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$defaults = [
    'late_cutoff'        => '07:30',
    'school_name'        => 'ACNHS-SHS',
    'academic_year'      => '2025-2026',
    'sms_mobile_api_key' => '',
    'sms_timein_msg'     => 'GuardianLink: {name} has safely entered {school} at {time}.',
    'sms_timeout_msg'    => 'GuardianLink: {name} has exited {school} at {time}.',
];
foreach ($defaults as $k => $v) {
    $ks = mysqli_real_escape_string($connection, $k);
    $vs = mysqli_real_escape_string($connection, $v);
    mysqli_query($connection, "INSERT IGNORE INTO system_settings (`key`, `value`) VALUES ('$ks', '$vs')");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_settings') {
    requireAdmin(true);
    header('Content-Type: application/json');
    $allowed = array_keys($defaults);
    $saved   = 0;
    foreach ($allowed as $k) {
        if (!isset($_POST[$k])) continue;
        $val = mysqli_real_escape_string($connection, trim($_POST[$k]));
        $key = mysqli_real_escape_string($connection, $k);
        mysqli_query($connection,
            "INSERT INTO system_settings (`key`, `value`) VALUES ('$key', '$val')
             ON DUPLICATE KEY UPDATE `value`='$val'");
        $saved++;
    }
    echo json_encode(['status' => 'success', 'message' => "$saved setting(s) saved."]);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'test_sms') {
    requireAdmin(true);
    header('Content-Type: application/json');
    $number = trim($_POST['test_number'] ?? '');
    if (empty($number)) {
        echo json_encode(['status' => 'error', 'message' => 'Phone number is required.']);
        exit();
    }
    $msg  = 'GuardianLink Test SMS - System is working correctly. Time: ' . date('h:i A');
    $err  = null;
    $sent = dongleSendSms($number, $msg, $err);
    echo json_encode($sent
        ? ['status' => 'success', 'message' => "Test SMS queued for $number. It will arrive in a few moments."]
        : ['status' => 'error',   'message' => $err ?: 'SMS sending failed.']
    );
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'test_api_key') {
    requireAdmin(true);
    header('Content-Type: application/json');
    $apiKey = trim($_POST['sms_mobile_api_key'] ?? '');
    if (!$apiKey) {
        echo json_encode(['status' => 'error', 'message' => 'Please enter your API key first.']);
        exit();
    }
    $url = 'https://api.smsmobileapi.com/gateway/mobile/list/?apikey=' . urlencode($apiKey);
    $ch  = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT,        15);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);
    if ($cerr) {
        echo json_encode(['status' => 'error', 'message' => 'Network error: ' . $cerr]);
        exit();
    }
    $data = json_decode((string)$body, true);
    if ($code === 200 && is_array($data)) {
        $phones = $data['result']['phones'] ?? (is_array($data['result'] ?? null) ? $data['result'] : []);
        $count  = is_array($phones) ? count($phones) : 0;
        echo json_encode(['status' => 'ok', 'message' => '✅ API key valid! ' . $count . ' phone(s) connected.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => '❌ Invalid API key or phone not connected (HTTP ' . $code . ')']);
    }
    exit();
}

$settings = [];
$res = mysqli_query($connection, "SELECT `key`, `value` FROM system_settings");
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $settings[$row['key']] = $row['value'];
    }
}
$settings = array_merge($defaults, $settings);

include_once 'header.php';
?>

<style>
    .settings-section {
        background: white;
        border-radius: 14px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        margin-bottom: 24px;
        overflow: hidden;
    }
    .settings-section-header {
        background: linear-gradient(135deg, var(--jasmine-green) 0%, #d4e0a1 100%);
        padding: 16px 24px;
        display: flex;
        align-items: center;
        gap: 12px;
    }
    .settings-section-header h5 { margin: 0; font-weight: 800; color: var(--primary-dark); font-size: 16px; }
    .settings-section-header i  { font-size: 18px; color: var(--primary-dark); }
    .settings-body  { padding: 24px; }
    .settings-row {
        display: grid;
        grid-template-columns: 220px 1fr;
        gap: 20px;
        align-items: start;
        padding: 16px 0;
        border-bottom: 1px solid rgba(0,0,0,0.06);
    }
    .settings-row:last-child { border-bottom: none; }
    .settings-label { font-weight: 600; font-size: 14px; color: var(--primary-dark); }
    .settings-label small { display: block; font-weight: 400; color: #999; font-size: 12px; margin-top: 3px; }
    .settings-input input,
    .settings-input select,
    .settings-input textarea {
        font-family: 'Poppins', sans-serif; font-size: 14px;
        border: 2px solid #e9ecef; border-radius: 10px; padding: 10px 14px; width: 100%;
        transition: border-color 0.2s;
    }
    .settings-input input:focus,
    .settings-input select:focus,
    .settings-input textarea:focus {
        border-color: var(--jasmine-green); outline: none;
        box-shadow: 0 0 0 3px rgba(226,234,177,0.3);
    }
    .settings-input textarea { resize: vertical; min-height: 72px; }
    .save-bar {
        position: sticky; bottom: 24px;
        background: white; border-radius: 12px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.12);
        padding: 14px 24px;
        display: flex; align-items: center; justify-content: space-between; gap: 12px;
        z-index: 100; margin-top: 8px;
        border: 2px solid rgba(226,234,177,0.6);
    }
    .readonly-notice {
        background: rgba(211,47,47,0.07); border: 1px solid rgba(211,47,47,0.2);
        border-radius: 10px; padding: 12px 16px; font-size: 13px; color: #c62828; margin-bottom: 20px;
    }
    .tag-pill {
        display: inline-block; background: rgba(226,234,177,0.5); color: var(--primary-dark);
        border-radius: 6px; padding: 2px 8px; font-size: 11px; font-weight: 700;
        font-family: monospace; margin: 2px;
    }
</style>

<?php if (!$isAdmin): ?>
<div class="readonly-notice">
    <i class="fas fa-lock me-2"></i>
    You have <strong>read-only</strong> access. Only administrators can modify settings.
</div>
<?php endif; ?>

<form id="settingsForm">

<!-- ── School Information ─────────────────────────────────────────────────── -->
<div class="settings-section">
    <div class="settings-section-header">
        <i class="fas fa-school"></i>
        <h5>School Information</h5>
    </div>
    <div class="settings-body">
        <div class="settings-row">
            <div class="settings-label">School Name <small>Shown in SMS messages</small></div>
            <div class="settings-input">
                <input type="text" name="school_name"
                       value="<?php echo htmlspecialchars($settings['school_name']); ?>"
                       <?php echo !$isAdmin ? 'readonly' : ''; ?>>
            </div>
        </div>
        <div class="settings-row">
            <div class="settings-label">Academic Year <small>Current school year</small></div>
            <div class="settings-input">
                <input type="text" name="academic_year"
                       value="<?php echo htmlspecialchars($settings['academic_year']); ?>"
                       placeholder="e.g. 2025-2026"
                       <?php echo !$isAdmin ? 'readonly' : ''; ?>>
            </div>
        </div>
    </div>
</div>

<!-- ── Attendance Rules ───────────────────────────────────────────────────── -->
<div class="settings-section">
    <div class="settings-section-header">
        <i class="fas fa-clock"></i>
        <h5>Attendance Start Time</h5>
    </div>
    <div class="settings-body">
        <div class="settings-row">
            <div class="settings-label"> <strong>TIME:</strong></small>
            </div>
            <div class="settings-input">
                <input type="time" name="late_cutoff"
                       value="<?php echo htmlspecialchars($settings['late_cutoff']); ?>"
                       <?php echo !$isAdmin ? 'readonly' : ''; ?>>
            </div>
        </div>
    </div>
</div>

<!-- ── SMS Notifications ──────────────────────────────────────────────────── -->
<div class="settings-section">
    <div class="settings-section-header">
        <i class="fas fa-sms"></i>
        <h5>SMS Notifications</h5>
    </div>
    <div class="settings-body">



        <div class="settings-row">
            <div class="settings-label">API Key
                <small><a href="" target="_blank"></a></small>
            </div>
            <div class="settings-input">
                <input type="text" name="sms_mobile_api_key" id="smsApiKey"
                       value="<?php echo htmlspecialchars($settings['sms_mobile_api_key']); ?>"
                       placeholder="Paste your API key here..."
                       <?php echo !$isAdmin ? 'readonly' : ''; ?>>
                <?php if ($isAdmin): ?>
                <button type="button" onclick="testApiKey()"
                    style="margin-top:8px; background:#f0f4ff; color:#3a5bd9; font-weight:700; border-radius:8px; border:1.5px solid #b0c0f0; padding:6px 16px; font-size:12px; cursor:pointer;">
                    <i class="fas fa-plug me-1"></i> Test API Key
                </button>
                <div id="apiTestResult" style="display:none; margin-top:10px; background:#1a1a2e; border-radius:8px; padding:12px; font-family:monospace; font-size:12px; color:#e0e0e0;"></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="settings-row">
            <div class="settings-label">Time-In Message
                <small> <span class="tag-pill"></span> <span class="tag-pill"></span> <span class="tag-pill"></span></small>
            </div>
            <div class="settings-input">
                <textarea name="sms_timein_msg" <?php echo !$isAdmin ? 'readonly' : ''; ?>><?php echo htmlspecialchars($settings['sms_timein_msg']); ?></textarea>
            </div>
        </div>

        <div class="settings-row">
            <div class="settings-label">Time-Out Message <small></small></div>
            <div class="settings-input">
                <textarea name="sms_timeout_msg" <?php echo !$isAdmin ? 'readonly' : ''; ?>><?php echo htmlspecialchars($settings['sms_timeout_msg']); ?></textarea>
            </div>
        </div>

        <?php if ($isAdmin): ?>
        <div class="settings-row">
            <div class="settings-label">Test SMS <small>Send a test message to verify it's working</small></div>
            <div class="settings-input">
                <div class="d-flex gap-2">
                    <input type="text" id="testNumber" placeholder="09XXXXXXXXX" style="max-width:200px;">
                    <button type="button" class="btn btn-sm"
                        style="background:var(--jasmine-green); color:var(--primary-dark); font-weight:700; border-radius:10px; white-space:nowrap;"
                        onclick="sendTestSms()">
                        <i class="fas fa-paper-plane me-1"></i> Send Test SMS
                    </button>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($isAdmin): ?>
<!-- ── Save bar ───────────────────────────────────────────────────────────── -->
<div class="save-bar">
    <div style="font-size:13px; color:#999;">
        <i class="fas fa-info-circle me-1"></i>
        Changes take effect immediately on the next terminal scan.
    </div>
    <button type="button" class="btn"
        style="background:var(--jasmine-green); color:var(--primary-dark); font-weight:800; border-radius:10px; padding:10px 28px;"
        onclick="saveSettings()">
        <i class="fas fa-save me-2"></i> Save Settings
    </button>
</div>
<?php endif; ?>

</form>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const el = document.getElementById('pageTitle');
        if (el) el.textContent = 'System Settings';
    });

    function saveSettings() {
        const fd = new FormData(document.getElementById('settingsForm'));
        fd.append('action', 'save_settings');
        fetch('settings.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                Swal.fire({
                    icon: d.status === 'success' ? 'success' : 'error',
                    title: d.status === 'success' ? 'Settings Saved' : 'Error',
                    text: d.message,
                    confirmButtonColor: '#E2EAB1',
                    timer: 3000, timerProgressBar: true
                });
            })
            .catch(() => Swal.fire({ icon: 'error', title: 'Connection Error', confirmButtonColor: '#E2EAB1' }));
    }

    function sendTestSms() {
        const number = document.getElementById('testNumber').value.trim();
        if (!number) {
            Swal.fire({ icon: 'warning', title: 'Enter a phone number', confirmButtonColor: '#E2EAB1' });
            return;
        }
        const fd = new FormData();
        fd.append('action', 'test_sms');
        fd.append('test_number', number);
        Swal.fire({
            title: 'Sending SMS...', allowOutsideClick: false,
            text: 'Please wait — SMS Mobile API is processing your request.',
            didOpen: () => Swal.showLoading()
        });
        fetch('settings.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                Swal.fire({
                    icon: d.status === 'success' ? 'success' : 'error',
                    title: d.status === 'success' ? '✅ SMS Queued!' : '❌ SMS Failed',
                    text: d.message, confirmButtonColor: '#E2EAB1'
                });
            })
            .catch(() => Swal.fire({ icon: 'error', title: 'Connection Error', confirmButtonColor: '#E2EAB1' }));
    }

    function testApiKey() {
        const apiKey = document.getElementById('smsApiKey').value.trim();
        const box    = document.getElementById('apiTestResult');
        box.style.display = 'block';
        box.textContent   = '⏳ Testing API key...';
        const fd = new FormData();
        fd.append('action', 'test_api_key');
        fd.append('sms_mobile_api_key', apiKey);
        fetch('settings.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                const ok = d.status === 'ok';
                box.innerHTML = '<span style="color:' + (ok ? '#a5d6a7' : '#ef9a9a') + '">' + d.message + '</span>';
            })
            .catch(e => { box.textContent = '❌ Error: ' + e.message; });
    }
</script>
