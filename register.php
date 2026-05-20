<?php
ob_start();




require_once 'db_config.php';

require_once 'auth.php';


if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_stats') {
    requireLogin(true);
    header('Content-Type: application/json');

    
    $total_query = "SELECT COUNT(*) as total FROM students";
    $total_result = mysqli_query($connection, $total_query);
    $total_count = mysqli_fetch_assoc($total_result)['total'];

    
    $today_query = "SELECT COUNT(*) as today FROM students WHERE DATE(created_at) = CURDATE()";
    $today_result = mysqli_query($connection, $today_query);
    $today_count = mysqli_fetch_assoc($today_result)['today'];

    echo json_encode([
        'total_students' => $total_count,
        'registered_today' => $today_count
    ]);
    exit();
}


$pageTitle = 'Student Registration (RFID Mapping)';


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'import_batch') {
    requireLogin(true);
    ob_clean();
    header('Content-Type: application/json');

    $rows = json_decode($_POST['rows'] ?? '[]', true);
    $valid = ['ABM', 'STEM', 'HUMSS', 'TVL'];
    $ok = $skip = $errors_list = [];

    foreach ($rows as $i => $row) {
        $name = trim($row['name'] ?? '');
        $lrn = preg_replace('/\D/', '', trim($row['lrn'] ?? ''));
        $yr = trim($row['year_level'] ?? '');
        $strand = strtoupper(trim($row['strand'] ?? ''));
        $section = trim($row['section'] ?? '');
        $guardian = trim($row['guardian_name'] ?? '');
        $contact = trim($row['contact_number'] ?? '');
        $rfid = trim($row['rfid_uid'] ?? '');

        
        if (strlen($name) < 3) {
            $errors_list[] = "Row " . ($i + 1) . ": Name too short ($name)";
            continue;
        }
        if (!preg_match('/^\d{12}$/', $lrn)) {
            $errors_list[] = "Row " . ($i + 1) . ": Invalid LRN ($lrn)";
            continue;
        }
        if (!in_array($yr, ['Grade 11', 'Grade 12'])) {
            $errors_list[] = "Row " . ($i + 1) . ": Invalid Year Level ($yr)";
            continue;
        }
        if (!in_array($strand, $valid)) {
            $errors_list[] = "Row " . ($i + 1) . ": Invalid Strand ($strand)";
            continue;
        }
        if (strlen($section) < 2) {
            $errors_list[] = "Row " . ($i + 1) . ": Section required";
            continue;
        }

        $name_s = mysqli_real_escape_string($connection, $name);
        $lrn_s = mysqli_real_escape_string($connection, $lrn);
        $yr_s = mysqli_real_escape_string($connection, $yr);
        $strand_s = mysqli_real_escape_string($connection, $strand);
        $section_s = mysqli_real_escape_string($connection, $section);
        $guardian_s = mysqli_real_escape_string($connection, $guardian);
        $contact_s = mysqli_real_escape_string($connection, $contact);
        $rfid_s = mysqli_real_escape_string($connection, $rfid);

        
        $rfid_cond = ($rfid_s !== '') ? " OR rfid_uid='$rfid_s'" : '';
        $dup = mysqli_query(
            $connection,
            "SELECT id FROM students WHERE lrn='$lrn_s'$rfid_cond LIMIT 1"
        );
        if ($dup && mysqli_num_rows($dup) > 0) {
            $skip[] = $name;
            continue;
        }

        $rfid_val = $rfid_s !== '' ? "'$rfid_s'" : 'NULL';
        mysqli_query($connection, "INSERT INTO students
            (lrn,name,year_level,section,strand,guardian_name,contact_number,rfid_uid)
            VALUES ('$lrn_s','$name_s','$yr_s','$section_s','$strand_s','$guardian_s','$contact_s',$rfid_val)");
        $ok[] = $name;
    }

    echo json_encode([
        'status' => 'success',
        'imported' => count($ok),
        'skipped' => count($skip),
        'errors' => $errors_list,
        'ok_names' => $ok,
        'sk_names' => $skip
    ]);
    exit();
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'check_duplicates') {
    requireLogin(true);
    ob_clean();
    header('Content-Type: application/json');
    $rows = json_decode($_POST['rows'] ?? '[]', true);
    $result = [];
    foreach ($rows as $i => $row) {
        $lrn = preg_replace('/\D/', '', trim($row['lrn'] ?? ''));
        $name = trim($row['name'] ?? '');
        $rfid = trim($row['rfid_uid'] ?? '');
        $lrn_s = mysqli_real_escape_string($connection, $lrn);
        $name_s = mysqli_real_escape_string($connection, $name);
        $rfid_s = mysqli_real_escape_string($connection, $rfid);
        $rfid_cond = ($rfid_s !== '') ? " OR rfid_uid='$rfid_s'" : '';
        $q = "SELECT lrn, rfid_uid FROM students
                WHERE lrn='$lrn_s'$rfid_cond LIMIT 1";
        $res = mysqli_query($connection, $q);
        if ($res && mysqli_num_rows($res) > 0) {
            $ex = mysqli_fetch_assoc($res);
            $reasons = [];
            if ($ex['lrn'] === $lrn)
                $reasons[] = 'LRN';
            if ($rfid !== '' && $ex['rfid_uid'] === $rfid)
                $reasons[] = 'RFID UID';
            $result[$i] = implode(', ', $reasons) ?: 'LRN/RFID';
        } else {
            $result[$i] = null;
        }
    }
    echo json_encode(['duplicates' => $result]);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'register') {
    requireLogin(true);
    
    header('Content-Type: application/json');

    
    $full_name = mysqli_real_escape_string($connection, trim($_POST['full_name'] ?? ''));
    $lrn = mysqli_real_escape_string($connection, trim($_POST['lrn'] ?? ''));
    $year_level = mysqli_real_escape_string($connection, trim($_POST['year_level'] ?? ''));
    $strand = mysqli_real_escape_string($connection, trim($_POST['strand'] ?? ''));
    $section = mysqli_real_escape_string($connection, trim($_POST['section'] ?? ''));
    $guardian_name = mysqli_real_escape_string($connection, trim($_POST['guardian_name'] ?? ''));
    $contact_number = mysqli_real_escape_string($connection, trim($_POST['contact_number'] ?? ''));
    $rfid_uid = mysqli_real_escape_string($connection, trim($_POST['rfid_uid'] ?? ''));

    
    $errors = [];

    
    if (empty($full_name)) {
        $errors[] = 'Full Name is required.';
    } elseif (strlen($full_name) < 3 || strlen($full_name) > 100) {
        $errors[] = 'Full Name must be between 3 and 100 characters.';
    }

    
    if (empty($lrn)) {
        $errors[] = 'LRN is required.';
    } elseif (!preg_match('/^\d{12}$/', $lrn)) {
        $errors[] = 'LRN must be exactly 12 digits.';
    }

    
    if (empty($year_level) || !in_array($year_level, ['Grade 11', 'Grade 12'])) {
        $errors[] = 'Invalid Year Level selected.';
    }

    
    if (empty($section)) {
        $errors[] = 'Section is required.';
    } elseif (strlen($section) < 2 || strlen($section) > 50) {
        $errors[] = 'Section must be between 2 and 50 characters.';
    }

    
    if (empty($strand) || !in_array($strand, ['ABM', 'STEM', 'HUMSS', 'TVL'])) {
        $errors[] = 'Invalid Strand selected.';
    }

    
    if (empty($guardian_name)) {
        $errors[] = 'Guardian Name is required.';
    } elseif (strlen($guardian_name) < 3 || strlen($guardian_name) > 100) {
        $errors[] = 'Guardian Name must be between 3 and 100 characters.';
    }

    
    if (empty($_POST['eula_agreed']) || $_POST['eula_agreed'] !== '1') {
        $errors[] = 'You must confirm the Data Privacy consent for the guardian\'s contact number.';
    }

    
    if (empty($contact_number)) {
        $errors[] = 'Contact Number is required.';
    } elseif (!preg_match('/^09\d{9}$|^\+639\d{9}$/', $contact_number)) {
        $errors[] = 'Contact Number must be in format: 09123456789 or +639123456789.';
    }

    
    if (empty($rfid_uid)) {
        $errors[] = 'RFID UID is required. Please scan the RFID card.';
    } elseif (strlen($rfid_uid) < 4 || strlen($rfid_uid) > 50) {
        $errors[] = 'RFID UID appears to be invalid. Please scan again.';
    }

    
    if (!empty($errors)) {
        echo json_encode([
            'status' => 'error',
            'message' => implode(' ', $errors),
            'errors' => $errors
        ]);
        exit();
    }

    
    $photo_filename = null;
    if (isset($_FILES['photo']) && is_array($_FILES['photo']) && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if (($_FILES['photo']['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Photo upload failed. Please try again.'
            ]);
            exit();
        }

        $tmp = $_FILES['photo']['tmp_name'] ?? '';
        $size = (int) ($_FILES['photo']['size'] ?? 0);
        $original = (string) ($_FILES['photo']['name'] ?? '');
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));

        if ($size <= 0 || $size > 2 * 1024 * 1024) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Photo must be less than 2MB.'
            ]);
            exit();
        }

        if (!in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Invalid photo format. Please upload JPG or PNG.'
            ]);
            exit();
        }

        $imgInfo = @getimagesize($tmp);
        if ($imgInfo === false) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Invalid image file.'
            ]);
            exit();
        }

        $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'students' . DIRECTORY_SEPARATOR;
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }

        $photo_filename = 'student_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $dest = $uploadDir . $photo_filename;

        if (!move_uploaded_file($tmp, $dest)) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to save uploaded photo.'
            ]);
            exit();
        }
    }

    
    $check_lrn_query = "SELECT id FROM students WHERE lrn = '$lrn' LIMIT 1";
    $check_lrn_result = mysqli_query($connection, $check_lrn_query);

    if (mysqli_num_rows($check_lrn_result) > 0) {
        echo json_encode([
            'status' => 'error',
            'message' => 'This LRN is already registered in the system.',
            'field' => 'lrn'
        ]);
        exit();
    }

    
    $check_rfid_query = "SELECT id FROM students WHERE rfid_uid = '$rfid_uid' LIMIT 1";
    $check_rfid_result = mysqli_query($connection, $check_rfid_query);

    if (mysqli_num_rows($check_rfid_result) > 0) {
        echo json_encode([
            'status' => 'error',
            'message' => 'This RFID card is already registered to another student. Please use a different card.',
            'field' => 'rfid_uid'
        ]);
        exit();
    }

    
    $photo_value = $photo_filename ? "'" . mysqli_real_escape_string($connection, $photo_filename) . "'" : "NULL";
    $insert_query = "INSERT INTO students (lrn, name, year_level, section, strand, guardian_name, contact_number, rfid_uid, photo) 
                     VALUES ('$lrn', '$full_name', '$year_level', '$section', '$strand', '$guardian_name', '$contact_number', '$rfid_uid', $photo_value)";

    if (mysqli_query($connection, $insert_query)) {
        $student_id = mysqli_insert_id($connection);

        echo json_encode([
            'status' => 'success',
            'message' => 'Student registered successfully!',
            'student_id' => $student_id,
            'student_name' => $full_name
        ]);
        exit();
    } else {
        echo json_encode([
            'status' => 'error',
            'message' => 'Database error: ' . mysqli_error($connection)
        ]);
        exit();
    }
}


requireLogin(false);
requireNotGuard();


$dbSections = ['Grade 11' => [], 'Grade 12' => []];
$sec_res = mysqli_query(
    $connection,
    "SELECT name, strand, year_level FROM sections ORDER BY year_level ASC, strand ASC, name ASC"
);
if ($sec_res) {
    while ($sr = mysqli_fetch_assoc($sec_res)) {
        $key = $sr['strand'] ?: '__none__';
        $dbSections[$sr['year_level']][$key][] = $sr['name'];
    }
}
$dbSectionsJson = json_encode($dbSections, JSON_HEX_TAG | JSON_HEX_AMP);

include_once 'header.php';
?>

<!-- Page Content -->
<div class="container-fluid">
    <div class="row justify-content-center">
        <div class="col-lg-8 col-md-10">
            <!-- Registration Card -->
            <div class="registration-card">
                <div class="card-header-custom">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h2 class="card-title">
                                <i class="fas fa-id-card"></i>
                                Student Registration &amp; RFID Mapping
                            </h2>
                            <p class="card-subtitle">Register new students and map their RFID cards</p>
                        </div>
                        <button onclick="openImportModal()" class="btn btn-sm" style="background:rgba(255,255,255,0.85);color:var(--primary-dark);font-weight:700;
                                       border-radius:10px;border:2px solid rgba(45,80,22,0.25);
                                       display:flex;align-items:center;gap:6px;padding:8px 16px;">
                            <i class="fas fa-file-excel"></i> Import Excel
                        </button>
                    </div>
                </div>

                <form id="registrationForm" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="register">

                    <!-- Full Name: Last, First, Middle -->
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-user"></i>
                            Student Name
                            <span class="required">*</span>
                        </label>
                        <div class="row g-2">
                            <div class="col-md-4">
                                <input type="text" id="lastName" class="form-control" placeholder="Last Name" required
                                    oninput="combineName()">
                                <small class="form-text">Last Name</small>
                            </div>
                            <div class="col-md-4">
                                <input type="text" id="firstName" class="form-control" placeholder="First Name" required
                                    oninput="combineName()">
                                <small class="form-text">First Name</small>
                            </div>
                            <div class="col-md-4">
                                <input type="text" id="middleName" class="form-control"
                                    placeholder="Middle Name (optional)" oninput="combineName()">
                                <small class="form-text">Middle Name</small>
                            </div>
                        </div>
                        <!-- Hidden combined field sent to PHP -->
                        <input type="hidden" id="fullName" name="full_name">
                        <small class="form-text mt-1" id="namePreview"
                            style="color:var(--primary-dark);font-weight:600;"></small>
                    </div>

                    <!-- Photo (Optional) -->
                    <div class="form-group">
                        <label for="photo" class="form-label">
                            <i class="fas fa-image"></i>
                            Student Photo
                        </label>
                        <input type="file" id="photo" name="photo" class="form-control" accept="image/png, image/jpeg">
                        <small class="form-text">Accepted formats: JPG, PNG (max 2MB)</small>
                    </div>

                    <!-- LRN -->
                    <div class="form-group">
                        <label for="lrn" class="form-label">
                            <i class="fas fa-hash"></i>
                            LRN (Learner Reference Number)
                            <span class="required">*</span>
                        </label>
                        <input type="text" id="lrn" name="lrn" class="form-control" placeholder="e.g., 123456789012"
                            pattern="\d{12}" maxlength="12" required>
                        <small class="form-text">Must be exactly 12 digits</small>
                    </div>

                    <!-- Year Level, Strand, Section (Row) -->
                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="yearLevel" class="form-label">
                                    <i class="fas fa-graduation-cap"></i>
                                    Year Level
                                    <span class="required">*</span>
                                </label>
                                <select id="yearLevel" name="year_level" class="form-select" required>
                                    <option value="">Select Year Level</option>
                                    <option value="Grade 11">Grade 11</option>
                                    <option value="Grade 12">Grade 12</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="strand" class="form-label">
                                    <i class="fas fa-bookmark"></i>
                                    Strand
                                    <span class="required">*</span>
                                </label>
                                <select id="strand" name="strand" class="form-select" required
                                    onchange="updateSections()">
                                    <option value="">Select Strand</option>
                                    <option value="ABM">ABM</option>
                                    <option value="STEM">STEM</option>
                                    <option value="HUMSS">HUMSS</option>
                                    <option value="TVL">TVL</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="section" class="form-label">
                                    <i class="fas fa-layer-group"></i>
                                    Section
                                    <span class="required">*</span>
                                </label>
                                <select id="section" name="section" class="form-select" required>
                                    <option value="">Select strand first</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Guardian Information -->
                    <div class="form-group">
                        <label for="guardianName" class="form-label">
                            <i class="fas fa-user-shield"></i>
                            Guardian Name
                            <span class="required">*</span>
                        </label>
                        <input type="text" id="guardianName" name="guardian_name" class="form-control"
                            placeholder="e.g., Maria Dela Cruz" required>
                        <small class="form-text">Parent or legal guardian's name</small>
                    </div>

                    <!-- Contact Number -->
                    <div class="form-group">
                        <label for="contactNumber" class="form-label">
                            <i class="fas fa-phone"></i>
                            Contact Number
                            <span class="required">*</span>
                        </label>
                        <input type="tel" id="contactNumber" name="contact_number" class="form-control"
                            placeholder="e.g., 09123456789" pattern="09\d{9}|\+639\d{9}" required>
                        <small class="form-text">Format: 09XXXXXXXXX or +639XXXXXXXXX</small>

                        <!-- EULA / Data Privacy Consent -->
                        <div style="margin-top:12px;background:rgba(226,234,177,0.3);
                                    border:1.5px solid rgba(45,80,22,0.2);border-radius:10px;padding:12px 14px;">
                            <div style="display:flex;align-items:flex-start;gap:10px;">
                                <input type="checkbox" id="eulaCheckbox" name="eula_agreed" value="1"
                                       style="margin-top:3px;width:16px;height:16px;
                                              accent-color:#2d5016;flex-shrink:0;"
                                       onchange="toggleSubmitByEula(this)">
                                <label for="eulaCheckbox"
                                       style="font-size:12px;color:#555;cursor:pointer;margin:0;line-height:1.6;">
                                    I confirm that the guardian has been informed and <strong>consents</strong> to the
                                    collection and use of their contact number for SMS attendance notifications,
                                    in compliance with the
                                    <strong>Philippine Data Privacy Act of 2012 (R.A. 10173)</strong>.
                                    &nbsp;<a href="#" id="viewEulaLink"
                                       style="color:#2d5016;font-weight:700;text-decoration:underline;"
                                       onclick="document.getElementById('eulaModal').style.display='flex';return false;">
                                        View Full Agreement
                                    </a>
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- EULA Modal Overlay -->
                    <div id="eulaModal"
                         style="display:none;position:fixed;inset:0;z-index:9999;
                                background:rgba(0,0,0,0.55);align-items:center;justify-content:center;padding:20px;">
                        <div style="background:#fff;border-radius:16px;max-width:600px;width:100%;
                                    max-height:85vh;display:flex;flex-direction:column;
                                    box-shadow:0 20px 60px rgba(0,0,0,0.3);overflow:hidden;">
                            <!-- Modal Header -->
                            <div style="background:linear-gradient(135deg,#E2EAB1,#d4e0a1);
                                        padding:18px 24px;display:flex;align-items:center;justify-content:space-between;">
                                <div>
                                    <div style="font-weight:800;font-size:16px;color:#2d5016;">
                                        <i class="fas fa-shield-alt" style="margin-right:8px;"></i>
                                        Data Privacy Consent Agreement
                                    </div>
                                    <div style="font-size:11px;color:#4a7a2a;margin-top:2px;">
                                        GuardianLink — ACNHS-SHS Attendance System
                                    </div>
                                </div>
                                <button onclick="document.getElementById('eulaModal').style.display='none';"
                                        style="background:none;border:none;font-size:20px;cursor:pointer;
                                               color:#2d5016;line-height:1;">&times;</button>
                            </div>
                            <!-- Modal Body -->
                            <div style="padding:24px;overflow-y:auto;font-size:13px;line-height:1.8;color:#444;">
                                <p><strong>Effective Date:</strong> <?php echo date('F d, Y'); ?><br>
                                <strong>System:</strong> GuardianLink RFID Attendance System<br>
                                <strong>Institution:</strong> Abucay Convergence National High School — Senior High School (ACNHS-SHS)</p>

                                <hr style="border-color:#e9ecef;margin:14px 0;">

                                <h6 style="color:#2d5016;font-weight:800;">1. Purpose of Data Collection</h6>
                                <p>The guardian's mobile contact number is collected solely for the purpose of sending
                                <strong>automated SMS notifications</strong> regarding the student's attendance —
                                specifically upon <em>Time In</em> and <em>Time Out</em> events at the school premises.</p>

                                <h6 style="color:#2d5016;font-weight:800;">2. Data Usage</h6>
                                <p>The collected contact number will be used exclusively to:</p>
                                <ul>
                                    <li>Send real-time SMS alerts when the student arrives at school.</li>
                                    <li>Send SMS alerts when the student exits the school premises.</li>
                                    <li>Notify guardians of any attendance-related concerns.</li>
                                </ul>
                                <p>The contact number will <strong>not</strong> be shared with third parties, sold,
                                or used for marketing purposes.</p>

                                <h6 style="color:#2d5016;font-weight:800;">3. Data Storage &amp; Security</h6>
                                <p>The contact number is stored in a secured local database managed by the school.
                                Access is restricted to authorized personnel only. The school implements reasonable
                                security measures to protect the data from unauthorized access.</p>

                                <h6 style="color:#2d5016;font-weight:800;">4. Legal Basis</h6>
                                <p>This data collection is in accordance with the
                                <strong>Philippine Data Privacy Act of 2012 (Republic Act No. 10173)</strong>
                                and its Implementing Rules and Regulations (IRR), which require that personal data
                                be collected for a <em>specified, explicit, and legitimate purpose</em> and that
                                the data subject be informed prior to collection.</p>

                                <h6 style="color:#2d5016;font-weight:800;">5. Rights of the Data Subject</h6>
                                <p>The guardian retains the right to:</p>
                                <ul>
                                    <li><strong>Access</strong> — Request to view the data stored about them.</li>
                                    <li><strong>Correction</strong> — Request correction of inaccurate data.</li>
                                    <li><strong>Erasure</strong> — Request deletion of their data from the system.</li>
                                    <li><strong>Objection</strong> — Withdraw consent at any time by contacting the school administration.</li>
                                </ul>

                                <h6 style="color:#2d5016;font-weight:800;">6. Consent</h6>
                                <p>By checking the consent box during student registration, the authorized school
                                personnel confirms that the guardian has been <strong>duly informed</strong> of the
                                above terms and has given their <strong>express consent</strong> to the collection
                                and use of their contact number as described herein.</p>

                                <div style="background:#f9fbe7;border-radius:8px;padding:12px;
                                            border-left:3px solid #2d5016;font-size:12px;color:#555;margin-top:8px;">
                                    <i class="fas fa-info-circle" style="color:#2d5016;margin-right:6px;"></i>
                                    For inquiries regarding data privacy, contact the school's Data Protection Officer
                                    at the ACNHS-SHS administration office.
                                </div>
                            </div>
                            <!-- Modal Footer -->
                            <div style="padding:14px 24px;border-top:1px solid #f0f0f0;
                                        display:flex;justify-content:flex-end;gap:10px;">
                                <button onclick="
                                    document.getElementById('eulaCheckbox').checked = true;
                                    toggleSubmitByEula(document.getElementById('eulaCheckbox'));
                                    document.getElementById('eulaModal').style.display='none';"
                                    style="background:#E2EAB1;color:#2d5016;border:none;
                                           border-radius:10px;padding:9px 22px;font-weight:800;
                                           font-size:13px;cursor:pointer;">
                                    <i class="fas fa-check me-1"></i> I Understand &amp; Agree
                                </button>
                                <button onclick="document.getElementById('eulaModal').style.display='none';"
                                    style="background:none;border:1px solid #ddd;border-radius:10px;
                                           padding:9px 18px;font-weight:700;font-size:13px;cursor:pointer;color:#888;">
                                    Close
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- RFID UID (Autofocus) -->
                    <div class="form-group">
                        <label for="rfidUid" class="form-label">
                            <i class="fas fa-qrcode"></i>
                            RFID Card UID
                            <span class="required">*</span>
                        </label>
                        <input type="text" id="rfidUid" name="rfid_uid" class="form-control form-control-rfid"
                            placeholder="Scan RFID card here..." autofocus required>
                        <small class="form-text">
                            <i class="fas fa-info-circle"></i>
                            Scan the RFID card with the USB reader. This field is auto-focused.
                        </small>
                    </div>

                    <!-- Form Actions -->
                    <div class="form-actions">
                        <button type="submit" class="btn btn-register">
                            <i class="fas fa-save"></i>
                            Register Student
                        </button>
                        <button type="reset" class="btn btn-reset">
                            <i class="fas fa-redo"></i>
                            Clear Fields
                        </button>
                    </div>
                </form>

                <!-- Statistics -->
                <div class="registration-stats">
                    <div class="stat-item">
                        <i class="fas fa-users"></i>
                        <div class="stat-info">
                            <span class="stat-label">Total Students</span>
                            <span class="stat-value" id="totalStudents">0</span>
                        </div>
                    </div>
                    <div class="stat-item">
                        <i class="fas fa-qrcode"></i>
                        <div class="stat-info">
                            <span class="stat-label">Registered Today</span>
                            <span class="stat-value" id="registeredToday">0</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Custom Styles for Registration Page -->
<style>
    .registration-card {
        background: white;
        border-radius: 16px;
        box-shadow: var(--shadow-medium);
        overflow: hidden;
        margin-bottom: 40px;
        animation: slideIn 0.3s ease-out;
    }

    @keyframes slideIn {
        from {
            opacity: 0;
            transform: translateY(20px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .card-header-custom {
        background: linear-gradient(135deg, var(--jasmine-green) 0%, #d4e0a1 100%);
        padding: 30px;
        border-bottom: 3px solid var(--jasmine-green);
    }

    .card-title {
        color: var(--primary-dark);
        font-size: 24px;
        font-weight: 700;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .card-title i {
        font-size: 28px;
    }

    .card-subtitle {
        color: rgba(45, 80, 22, 0.7);
        font-size: 14px;
        margin: 8px 0 0 0;
        font-weight: 500;
    }

    /* Form Styling */
    form {
        padding: 30px;
    }

    .form-group {
        margin-bottom: 24px;
    }

    .form-label {
        display: block;
        font-size: 14px;
        font-weight: 600;
        color: var(--primary-dark);
        margin-bottom: 8px;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .form-label i {
        font-size: 16px;
        color: var(--jasmine-green);
    }

    .required {
        color: #d32f2f;
        font-weight: 700;
    }

    .form-control,
    .form-select {
        border: 2px solid var(--border-light);
        border-radius: 10px;
        padding: 12px 15px;
        font-size: 15px;
        font-family: 'Poppins', sans-serif;
        transition: all 0.3s ease;
        background-color: #f9f9f9;
    }

    .form-control:focus,
    .form-select:focus {
        border-color: var(--jasmine-green);
        background-color: white;
        box-shadow: 0 0 0 3px rgba(226, 234, 177, 0.2);
        outline: none;
    }

    .form-control::placeholder {
        color: #999;
    }

    .form-control-rfid {
        background-color: #fffacd;
        border: 2px solid var(--jasmine-green);
        padding: 15px;
        font-size: 16px;
        font-weight: 600;
        text-transform: uppercase;
    }

    .form-control-rfid:focus {
        box-shadow: 0 0 0 4px rgba(226, 234, 177, 0.3);
    }

    .form-text {
        display: block;
        margin-top: 6px;
        font-size: 13px;
        color: #666;
        font-weight: 400;
    }

    /* Form Actions */
    .form-actions {
        display: flex;
        gap: 12px;
        margin-top: 30px;
        padding-top: 20px;
        border-top: 2px solid var(--border-light);
    }

    .btn-register {
        background: linear-gradient(135deg, var(--jasmine-green) 0%, #d4e0a1 100%);
        color: var(--primary-dark);
        border: none;
        padding: 12px 30px;
        border-radius: 10px;
        font-size: 15px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s ease;
        display: flex;
        align-items: center;
        gap: 8px;
        flex: 1;
    }

    .btn-register:hover {
        transform: translateY(-2px);
        box-shadow: var(--shadow-medium);
    }

    .btn-register:active {
        transform: translateY(0);
    }

    .btn-reset {
        background-color: #f0f0f0;
        color: #666;
        border: 2px solid var(--border-light);
        padding: 12px 30px;
        border-radius: 10px;
        font-size: 15px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s ease;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .btn-reset:hover {
        background-color: #e8e8e8;
        border-color: #ccc;
    }

    /* Statistics Section */
    .registration-stats {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        padding: 20px 30px;
        background-color: #f9f9f9;
        border-top: 2px solid var(--border-light);
    }

    .stat-item {
        display: flex;
        align-items: center;
        gap: 15px;
    }

    .stat-item i {
        font-size: 28px;
        color: var(--jasmine-green);
        background: rgba(226, 234, 177, 0.2);
        padding: 12px;
        border-radius: 10px;
        width: 50px;
        text-align: center;
    }

    .stat-info {
        display: flex;
        flex-direction: column;
    }

    .stat-label {
        font-size: 12px;
        font-weight: 600;
        color: #999;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .stat-value {
        font-size: 24px;
        font-weight: 700;
        color: var(--primary-dark);
    }

    /* Responsive */
    @media (max-width: 768px) {
        .form-actions {
            flex-direction: column;
        }

        .btn-register,
        .btn-reset {
            width: 100%;
        }

        .registration-stats {
            grid-template-columns: 1fr;
        }

        .card-title {
            font-size: 20px;
        }
    }
</style>

<!-- JavaScript for Form Handling -->
<script>
    // Combine name parts into hidden full_name field
    function combineName() {
        const last = document.getElementById('lastName').value.trim();
        const first = document.getElementById('firstName').value.trim();
        const middle = document.getElementById('middleName').value.trim();

        let combined = '';
        if (last && first) {
            combined = last + ', ' + first;
            if (middle) combined += ' ' + middle;
        } else if (last) {
            combined = last;
        } else if (first) {
            combined = first;
        }

        document.getElementById('fullName').value = combined;

        const preview = document.getElementById('namePreview');
        preview.textContent = combined ? 'Preview: ' + combined : '';
    }

    // Initialize Page
    document.addEventListener('DOMContentLoaded', function () {
        loadStatistics();
        setupFormHandling();
    });

    // Load Statistics
    function loadStatistics() {
        fetch('register.php?action=get_stats', {
            method: 'GET'
        })
            .then(response => response.json())
            .then(data => {
                document.getElementById('totalStudents').textContent = data.total_students || 0;
                document.getElementById('registeredToday').textContent = data.registered_today || 0;
            })
            .catch(error => console.error('Error loading statistics:', error));
    }

    // Form Submission Handler
    function toggleSubmitByEula(cb) {
        // Optional visual feedback — does not disable submit (PHP also validates)
        const box = cb.closest('div[style]');
        if (box) box.style.borderColor = cb.checked ? 'rgba(45,80,22,0.5)' : 'rgba(45,80,22,0.2)';
    }

    function setupFormHandling() {
        const form = document.getElementById('registrationForm');

        form.addEventListener('submit', function (e) {
            e.preventDefault();

            // Ensure name is combined before submit
            combineName();

            // EULA consent check
            if (!document.getElementById('eulaCheckbox').checked) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Consent Required',
                    text: 'Please confirm the Data Privacy consent for the guardian\'s contact number before registering.',
                    confirmButtonColor: '#E2EAB1'
                });
                document.getElementById('eulaCheckbox').scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }

            // Collect values for confirmation
            const name = document.getElementById('fullName').value.trim();

            if (!name) {
                Swal.fire({ icon: 'warning', title: 'Name Required', text: 'Please enter at least Last Name and First Name.', confirmButtonColor: '#E2EAB1' });
                document.getElementById('lastName').focus();
                return;
            }

            const lrn = document.getElementById('lrn').value.trim();
            const yr = document.getElementById('yearLevel').value;
            const strand = document.getElementById('strand').value;
            const section = document.getElementById('section').value;
            const guardian = document.getElementById('guardianName').value.trim();
            const contact = document.getElementById('contactNumber').value.trim();
            const rfid = document.getElementById('rfidUid').value.trim();
            const photoEl = document.getElementById('photo');
            const photoName = (photoEl.files && photoEl.files.length > 0) ? photoEl.files[0].name : '(No photo)';

            // Show confirmation dialog
            Swal.fire({
                icon: 'info',
                title: '<span style="color:#2d5016;">Confirm Registration</span>',
                html: `
                        <p style="font-size:13px;color:#888;margin-bottom:12px;">Please verify all information before registering.</p>
                        <table style="width:100%;border-collapse:collapse;font-size:14px;text-align:left;">
                            <tr style="background:#f9f9f9;"><td style="padding:8px 12px;font-weight:700;color:#999;font-size:11px;text-transform:uppercase;width:38%;">Full Name</td><td style="padding:8px 12px;font-weight:600;color:#2d5016;">${name}</td></tr>
                            <tr><td style="padding:8px 12px;font-weight:700;color:#999;font-size:11px;text-transform:uppercase;">LRN</td><td style="padding:8px 12px;font-weight:600;">${lrn}</td></tr>
                            <tr style="background:#f9f9f9;"><td style="padding:8px 12px;font-weight:700;color:#999;font-size:11px;text-transform:uppercase;">Year Level</td><td style="padding:8px 12px;font-weight:600;">${yr}</td></tr>
                            <tr><td style="padding:8px 12px;font-weight:700;color:#999;font-size:11px;text-transform:uppercase;">Strand</td><td style="padding:8px 12px;font-weight:600;">${strand}</td></tr>
                            <tr style="background:#f9f9f9;"><td style="padding:8px 12px;font-weight:700;color:#999;font-size:11px;text-transform:uppercase;">Section</td><td style="padding:8px 12px;font-weight:600;">${section}</td></tr>
                            <tr><td style="padding:8px 12px;font-weight:700;color:#999;font-size:11px;text-transform:uppercase;">Guardian</td><td style="padding:8px 12px;font-weight:600;">${guardian}</td></tr>
                            <tr style="background:#f9f9f9;"><td style="padding:8px 12px;font-weight:700;color:#999;font-size:11px;text-transform:uppercase;">Contact</td><td style="padding:8px 12px;font-weight:600;">${contact}</td></tr>
                            <tr><td style="padding:8px 12px;font-weight:700;color:#999;font-size:11px;text-transform:uppercase;">RFID UID</td><td style="padding:8px 12px;font-weight:600;font-family:monospace;">${rfid}</td></tr>
                            <tr style="background:#f9f9f9;"><td style="padding:8px 12px;font-weight:700;color:#999;font-size:11px;text-transform:uppercase;">Photo</td><td style="padding:8px 12px;font-weight:500;color:#888;">${photoName}</td></tr>
                        </table>
                    `,
                showCancelButton: true,
                confirmButtonText: '<i class="fas fa-check"></i>&nbsp; Approve & Register',
                cancelButtonText: '<i class="fas fa-times"></i>&nbsp; Cancel',
                confirmButtonColor: '#2d5016',
                cancelButtonColor: '#aaa',
                width: '520px',
                allowOutsideClick: false,
                reverseButtons: true
            }).then(result => {
                if (!result.isConfirmed) return;

                // Proceed with registration
                const submitBtn = form.querySelector('.btn-register');
                const originalText = submitBtn.innerHTML;
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
                submitBtn.disabled = true;

                const formData = new FormData(form);

                fetch('register.php', {
                    method: 'POST',
                    body: formData
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.status === 'success') {
                            // Success Alert
                            Swal.fire({
                                icon: 'success',
                                title: 'Student Registered!',
                                html: `
                                <p style="margin: 15px 0;"><strong>${data.student_name}</strong> has been successfully registered.</p>
                                <p style="margin: 10px 0; font-size: 13px; color: #666;">
                                    <i class="fas fa-check-circle" style="color: #4caf50; margin-right: 5px;"></i>
                                    RFID card mapped successfully
                                </p>
                            `,
                                confirmButtonColor: '#E2EAB1',
                                confirmButtonText: 'Register Next Student',
                                allowOutsideClick: false
                            }).then(() => {
                                form.reset();
                                document.getElementById('rfidUid').focus();
                                loadStatistics();
                            });
                        } else {
                            // Error Alert
                            Swal.fire({
                                icon: 'error',
                                title: 'Registration Failed',
                                html: `
                                <p style="margin: 15px 0; font-weight: 500;">${data.message}</p>
                                ${data.errors ? `
                                    <ul style="text-align: left; margin: 10px 0; color: #d32f2f; font-size: 14px;">
                                        ${data.errors.map(error => `<li>${error}</li>`).join('')}
                                    </ul>
                                ` : ''}
                            `,
                                confirmButtonColor: '#E2EAB1',
                                confirmButtonText: 'Try Again'
                            });

                            // Highlight field with error if specified
                            if (data.field) {
                                const field = document.getElementById(
                                    data.field === 'lrn' ? 'lrn' : 'rfidUid'
                                );
                                if (field) {
                                    field.focus();
                                    field.classList.add('is-invalid');
                                    setTimeout(() => field.classList.remove('is-invalid'), 3000);
                                }
                            }
                        }
                    })
                    .catch(error => {
                        Swal.fire({
                            icon: 'error',
                            title: 'Connection Error',
                            text: 'Failed to register student. Please check your connection and try again.',
                            confirmButtonColor: '#E2EAB1'
                        });
                        console.error('Error:', error);
                    })
                    .finally(() => {
                        submitBtn.innerHTML = originalText;
                        submitBtn.disabled = false;
                    });
            });
        });
    }

    // Format LRN Input (auto-format to numbers only)
    document.getElementById('lrn').addEventListener('input', function (e) {
        e.target.value = e.target.value.replace(/\D/g, '').slice(0, 12);
    });

    // Section options from database, filtered by year level + strand
    const dbSections = <?php echo $dbSectionsJson; ?>;

    function updateSections() {
        const grade = document.getElementById('yearLevel').value;
        const strand = document.getElementById('strand').value;
        const secSel = document.getElementById('section');

        const gradeData = (grade && dbSections[grade]) ? dbSections[grade] : {};

        // Collect matching sections
        let sections = [];
        if (strand && gradeData[strand]) {
            // Exact strand match
            sections = gradeData[strand];
        } else if (strand) {
            // Strand selected but no sections tagged with it — show untagged
            sections = gradeData['__none__'] || [];
        } else {
            // No strand selected — show all sections for this grade
            Object.values(gradeData).forEach(arr => { sections = sections.concat(arr); });
        }

        if (sections.length === 0) {
            secSel.innerHTML = '<option value="">No sections found — add via Manage Sections</option>';
            return;
        }
        secSel.innerHTML = '<option value="">Select Section</option>';
        sections.forEach(s => {
            const opt = document.createElement('option');
            opt.value = s; opt.textContent = s;
            secSel.appendChild(opt);
        });
    }

    // Trigger on year level change too
    document.getElementById('yearLevel').addEventListener('change', updateSections);

    // Format Contact Number
    document.getElementById('contactNumber').addEventListener('input', function (e) {
        let value = e.target.value.replace(/\D/g, '');
        if (value.startsWith('63')) {
            e.target.value = '+63' + value.slice(2);
        } else if (value.startsWith('9')) {
            e.target.value = '0' + value;
        } else {
            e.target.value = value.slice(0, 11);
        }
    });
</script>

<!-- â”€â”€ Excel Import Modal â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<div class="modal fade" id="importModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content" style="border-radius:16px;overflow:hidden;">
            <div class="modal-header" style="background:linear-gradient(135deg,var(--jasmine-green) 0%,#d4e0a1 100%);">
                <h5 class="modal-title" style="color:var(--primary-dark);font-weight:800;">
                    <i class="fas fa-file-excel me-2"></i>Import Students from Excel
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="padding:28px;">

                <!-- Instructions -->
                <div style="background:#f9f9f9;border-radius:10px;padding:16px 20px;margin-bottom:20px;font-size:13px;">
                    <div class="d-flex justify-content-between align-items-start">
                        <strong style="color:var(--primary-dark);">ðŸ“‹ Required columns in your Excel / CSV
                            file:</strong>
                        <button onclick="downloadImportTemplate()" class="btn btn-sm"
                            style="background:#e8f5e9;color:#2d5016;border:1.5px solid #a5d6a7;border-radius:8px;font-weight:700;font-size:12px;white-space:nowrap;">
                            <i class="fas fa-download me-1"></i>Download Template
                        </button>
                    </div>
                    <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:10px;">
                        <?php foreach (['name', 'lrn', 'year_level', 'strand', 'section', 'guardian_name', 'contact_number', 'rfid_uid (optional)'] as $col): ?>
                            <span
                                style="background:white;border:1px solid #ddd;border-radius:6px;padding:3px 10px;font-family:monospace;font-size:12px;"><?php echo $col; ?></span>
                        <?php endforeach; ?>
                    </div>
                    <p style="margin:10px 0 0;color:#888;">Year Level: <strong>Grade 11</strong> or <strong>Grade
                            12</strong> &nbsp;|&nbsp; Strand: <strong>ABM, STEM, HUMSS, TVL</strong></p>
                </div>

                <!-- File Upload -->
                <div style="border:2px dashed #ddd;border-radius:12px;padding:24px;text-align:center;margin-bottom:20px;"
                    id="dropZone">
                    <i class="fas fa-cloud-upload-alt"
                        style="font-size:36px;color:#ccc;margin-bottom:10px;display:block;"></i>
                    <p style="margin:0 0 12px;color:#888;font-size:14px;">Drop your Excel (.xlsx) or CSV file here, or
                    </p>
                    <label class="btn btn-sm"
                        style="background:var(--jasmine-green);color:var(--primary-dark);font-weight:700;border-radius:8px;cursor:pointer;">
                        <i class="fas fa-folder-open me-1"></i> Browse File
                        <input type="file" id="importFile" accept=".xlsx,.xls,.csv" style="display:none;"
                            onchange="handleImportFile(this)">
                    </label>
                </div>

                <!-- Preview Table -->
                <div id="importPreview" style="display:none;">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <strong style="color:var(--primary-dark);">Preview â€” <span id="previewCount">0</span> students
                            found</strong>
                        <span style="font-size:12px;color:#aaa;">Review before importing</span>
                    </div>
                    <div style="max-height:320px;overflow-y:auto;border-radius:10px;border:1px solid #eee;">
                        <table class="table table-hover align-middle mb-0" id="previewTable" style="font-size:13px;">
                            <thead style="background:#f9f9f9;position:sticky;top:0;">
                                <tr class="text-muted" style="font-size:11px;letter-spacing:.4px;">
                                    <th>#</th>
                                    <th>Name</th>
                                    <th>LRN</th>
                                    <th>Year Level</th>
                                    <th>Strand</th>
                                    <th>Section</th>
                                    <th>Guardian</th>
                                    <th>Contact</th>
                                    <th>RFID</th>
                                </tr>
                            </thead>
                            <tbody id="previewBody"></tbody>
                        </table>
                    </div>
                </div>

                <!-- Import Result -->
                <div id="importResult" style="display:none;margin-top:16px;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm"
                    style="border-radius:10px;font-weight:700;" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-sm" id="doImportBtn"
                    style="background:var(--jasmine-green);color:var(--primary-dark);font-weight:800;border-radius:10px;display:none;"
                    onclick="doImport()">
                    <i class="fas fa-file-import me-1"></i> Import All Students
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Bootstrap JS (required for modal) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<!-- SheetJS -->
<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
<script>
    let importRows = [];
    let dupMap = {}; // index -> duplicate reason string or null
    let errorMap = {}; // index -> validation error string or null

    function downloadImportTemplate() {
        const headers = ['name', 'lrn', 'year_level', 'strand', 'section', 'guardian_name', 'contact_number', 'rfid_uid'];
        const samples = [
            ['Dela Cruz, Juan A.', '123456789012', 'Grade 11', 'STEM', 'STEM-A', 'Maria Dela Cruz', '09123456789', ''],
            ['Santos, Maria B.', '123456789013', 'Grade 12', 'ABM', 'ABM-A', 'Jose Santos', '09198765432', ''],
        ];

        const csvRows = [
            headers.join(','),
            ...samples.map(row => row.map(v => `"${v}"`).join(','))
        ];

        const blob = new Blob([csvRows.join('\n')], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'guardianlink_import_template.csv';
        a.click();
        URL.revokeObjectURL(url);
    }

    function openImportModal() {
        document.getElementById('importFile').value = '';
        document.getElementById('importPreview').style.display = 'none';
        document.getElementById('importResult').style.display = 'none';
        document.getElementById('doImportBtn').style.display = 'none';
        importRows = [];
        dupMap = {};
        errorMap = {};
        new bootstrap.Modal(document.getElementById('importModal')).show();

        // Wire up drag-and-drop after modal opens
        setTimeout(() => {
            const zone = document.getElementById('dropZone');
            if (!zone || zone._ddReady) return;
            zone._ddReady = true;

            zone.addEventListener('dragover', function (e) {
                e.preventDefault();
                zone.style.borderColor = 'var(--primary-dark)';
                zone.style.background = 'rgba(226,234,177,0.18)';
            });
            zone.addEventListener('dragleave', function () {
                zone.style.borderColor = '#ddd';
                zone.style.background = '';
            });
            zone.addEventListener('drop', function (e) {
                e.preventDefault();
                zone.style.borderColor = '#ddd';
                zone.style.background = '';
                const files = e.dataTransfer.files;
                if (files && files.length > 0) {
                    processFile(files[0]);
                }
            });
        }, 300);
    }

    // Shared file processor — used by both drag-drop and browse button
    function processFile(file) {
        if (!file) return;
        const allowed = ['xlsx', 'xls', 'csv'];
        const ext = file.name.split('.').pop().toLowerCase();
        if (!allowed.includes(ext)) {
            document.getElementById('importResult').innerHTML =
                '<div style="background:#fdecea;border:1px solid #f44336;border-radius:10px;padding:12px 16px;color:#c62828;">Only .xlsx, .xls, or .csv files are supported.</div>';
            document.getElementById('importResult').style.display = 'block';
            return;
        }
        // Show loading hint
        const zone = document.getElementById('dropZone');
        zone.style.borderColor = 'var(--primary-dark)';

        const reader = new FileReader();
        reader.onload = function (e) {
            zone.style.borderColor = '#ddd';
            const data = new Uint8Array(e.target.result);
            const wb = XLSX.read(data, { type: 'array' });
            const ws = wb.Sheets[wb.SheetNames[0]];
            const json = XLSX.utils.sheet_to_json(ws, { defval: '' });

            importRows = json.map(r => ({
                name: String(r['name'] || r['Name'] || r['full_name'] || r['Full Name'] || '').trim(),
                lrn: String(r['lrn'] || r['LRN'] || r['Lrn'] || '').replace(/\D/g, '').trim(),
                year_level: String(r['year_level'] || r['Year Level'] || r['yearlevel'] || '').trim(),
                strand: String(r['strand'] || r['Strand'] || '').trim().toUpperCase(),
                section: String(r['section'] || r['Section'] || '').trim(),
                guardian_name: String(r['guardian_name'] || r['Guardian Name'] || r['Guardian'] || '').trim(),
                contact_number: String(r['contact_number'] || r['Contact Number'] || r['Contact'] || '').trim(),
                rfid_uid: String(r['rfid_uid'] || r['RFID UID'] || r['RFID'] || r['rfid'] || '').trim()
            })).filter(r => r.name || r.lrn);

            if (importRows.length === 0) { renderPreview([], {}, {}); return; }

            // ── Step 0: Client-side row validation ──
            errorMap = {};
            importRows.forEach((r, i) => { errorMap[i] = validateRow(r); });

            // ── Step 1: Within-file duplicate check (instant, client-side) ──
            const seenLrn  = new Map();
            const seenRfid = new Map();
            const withinFile = {};

            importRows.forEach((r, i) => {
                const lrn  = r.lrn.trim();
                const rfid = r.rfid_uid.trim();
                const reasons = [];

                if (lrn  && seenLrn.has(lrn))   reasons.push('LRN same as row '  + (seenLrn.get(lrn)  + 1));
                else if (lrn)  seenLrn.set(lrn, i);

                if (rfid && seenRfid.has(rfid))  reasons.push('RFID same as row ' + (seenRfid.get(rfid) + 1));
                else if (rfid) seenRfid.set(rfid, i);

                withinFile[i] = reasons.length > 0 ? reasons.join(', ') : null;
            });

            // Show checking state
            document.getElementById('importResult').innerHTML =
                '<div style="background:#f0f4ff;border:1px solid #b0c0f0;border-radius:10px;padding:12px 16px;color:#3a5bd9;font-size:13px;">' +
                '<i class="fas fa-spinner fa-spin me-2"></i>Checking for duplicates against existing records...</div>';
            document.getElementById('importResult').style.display = 'block';

            // ── Step 2: DB duplicate check (server-side) ──
            const fd2 = new FormData();
            fd2.append('action', 'check_duplicates');
            fd2.append('rows', JSON.stringify(importRows));
            fetch('register.php', { method: 'POST', body: fd2 })
                .then(r => r.text())
                .then(text => {
                    let parsed;
                    try { parsed = JSON.parse(text); }
                    catch (e) {
                        console.error('[check_duplicates] bad response:', text);
                        // Fall back: still show within-file dups
                        dupMap = withinFile;
                        renderPreview(importRows, dupMap, errorMap);
                        return;
                    }
                    const dbDups = parsed.duplicates || {};

                    // ── Step 3: Merge within-file + DB results ──
                    dupMap = {};
                    importRows.forEach((_, i) => {
                        const wf = withinFile[i];
                        const db = dbDups[i];
                        if (wf && db) dupMap[i] = `In file: ${wf} | In DB: ${db}`;
                        else if (wf) dupMap[i] = `Duplicate in file (${wf})`;
                        else if (db) dupMap[i] = `Already in DB: ${db}`;
                        else dupMap[i] = null;
                    });
                    renderPreview(importRows, dupMap, errorMap);
                })
                .catch(() => {
                    // Network fail — still use within-file dups
                    dupMap = withinFile;
                    renderPreview(importRows, dupMap, errorMap);
                });
        };
        reader.onerror = function () {
            zone.style.borderColor = '#ddd';
            document.getElementById('importResult').innerHTML =
                '<div style="background:#fdecea;border:1px solid #f44336;border-radius:10px;padding:12px 16px;">Failed to read file. Please try again.</div>';
            document.getElementById('importResult').style.display = 'block';
        };
        reader.readAsArrayBuffer(file);
    }

    function handleImportFile(input) {
        const file = input.files[0];
        if (!file) return;
        processFile(file);
    }


    function validateRow(r) {
        const validStrands = ['ABM', 'STEM', 'HUMSS', 'TVL'];
        const validYearLevels = ['Grade 11', 'Grade 12'];
        const errs = [];
        if (!r.name || r.name.length < 3) errs.push('Name too short');
        if (!r.lrn || !/^\d{12}$/.test(r.lrn)) errs.push('LRN must be 12 digits');
        if (!validYearLevels.includes(r.year_level)) errs.push('Invalid Year Level');
        if (!validStrands.includes(r.strand)) errs.push('Invalid Strand');
        if (!r.section || r.section.length < 2) errs.push('Section required');
        return errs.length > 0 ? errs.join(', ') : null;
    }

    function renderPreview(rows, dups = {}, errs = {}) {
        const tbody = document.getElementById('previewBody');
        const dupCount = Object.values(dups).filter(v => v !== null).length;
        const errCount = Object.values(errs).filter(v => v !== null).length;
        const newCount = rows.length - dupCount - errCount;

        tbody.innerHTML = rows.map((r, i) => {
            const isErr = errs[i] != null;
            const isDup = !isErr && dups[i] != null; // Error takes priority over dup

            let rowBg = '', badge = '';
            if (isErr) {
                rowBg = 'background:#fdecea;';
                badge = `<span style="background:#c62828;color:white;border-radius:5px;padding:1px 7px;
                           font-size:10px;font-weight:700;margin-left:6px;vertical-align:middle;">
                       ✕ Error: ${errs[i]}
                     </span>`;
            } else if (isDup) {
                rowBg = 'background:#fff8e1;';
                badge = `<span style="background:#f57c00;color:white;border-radius:5px;padding:1px 7px;
                           font-size:10px;font-weight:700;margin-left:6px;vertical-align:middle;">
                       ⚠ Duplicate: ${dups[i]}
                     </span>`;
            }

            return `<tr style="${rowBg}">
            <td style="color:#aaa;">${i + 1}</td>
            <td class="fw-semibold">${r.name}${badge}</td>
            <td style="font-family:monospace;">${r.lrn}</td>
            <td>${r.year_level}</td>
            <td><span style="font-weight:700;color:var(--primary-dark);">${r.strand}</span></td>
            <td>${r.section}</td>
            <td>${r.guardian_name}</td>
            <td>${r.contact_number}</td>
            <td style="font-size:11px;color:#888;">${r.rfid_uid || '\u2014'}</td>
        </tr>`;
        }).join('');

        // Header count
        const parts = [];
        if (newCount > 0) parts.push(`${newCount} new`);
        if (dupCount > 0) parts.push(`${dupCount} duplicate`);
        if (errCount > 0) parts.push(`${errCount} invalid`);
        document.getElementById('previewCount').textContent =
            parts.length > 0 ? `${rows.length} found \u2014 ${parts.join(', ')}` : rows.length;

        document.getElementById('importPreview').style.display = rows.length ? 'block' : 'none';
        document.getElementById('doImportBtn').style.display = newCount > 0 ? '' : 'none';
        document.getElementById('doImportBtn').innerHTML =
            `<i class="fas fa-file-import me-1"></i> Import ${newCount} Student${newCount !== 1 ? 's' : ''}`;
        document.getElementById('importResult').style.display = 'none';

        // Summary banner
        if (dupCount > 0 || errCount > 0) {
            const msgs = [];
            if (dupCount > 0) msgs.push(
                `<span style="color:#b45309;"><strong>${dupCount}</strong> duplicate row${dupCount > 1 ? 's' : ''}</span> ` +
                `<span style="font-size:11px;">(orange &mdash; skipped)</span>`);
            if (errCount > 0) msgs.push(
                `<span style="color:#c62828;"><strong>${errCount}</strong> invalid row${errCount > 1 ? 's' : ''}</span> ` +
                `<span style="font-size:11px;">(red &mdash; skipped)</span>`);
            document.getElementById('importResult').innerHTML =
                `<div style="background:#fff8e1;border:1px solid #f9a825;border-radius:10px;padding:12px 16px;font-size:13px;">
                <i class="fas fa-exclamation-triangle me-2" style="color:#f57c00;"></i>
                ${msgs.join('&nbsp;&nbsp;|&nbsp;&nbsp;')}
                <br><small style="color:#777;margin-top:4px;display:block;">Only the <strong>${newCount} valid new row${newCount !== 1 ? 's' : ''}</strong> will be imported.</small>
            </div>`;
            document.getElementById('importResult').style.display = 'block';
        }
    }

    function doImport() {
        // Filter out duplicates AND invalid rows (client-side pre-filter)
        const preSkipped = Object.values(dupMap).filter(v => v != null).length;
        const preInvalid = Object.values(errorMap).filter(v => v != null).length;
        const rowsToImport = importRows.filter((_, i) => dupMap[i] == null && errorMap[i] == null);

        if (!rowsToImport || rowsToImport.length === 0) {
            document.getElementById('importResult').innerHTML =
                '<div style="background:#fff3cd;border:1px solid #ffc107;border-radius:10px;padding:14px;color:#856404;">No new rows to import. All rows are duplicates or no file was selected.</div>';
            document.getElementById('importResult').style.display = 'block';
            return;
        }

        const btn = document.getElementById('doImportBtn');
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Importing ' + rowsToImport.length + ' rows...';
        btn.disabled = true;

        const fd = new FormData();
        fd.append('action', 'import_batch');
        fd.append('rows', JSON.stringify(rowsToImport));

        fetch('register.php', { method: 'POST', body: fd })
            .then(r => r.text())
            .then(text => {
                btn.innerHTML = `<i class="fas fa-file-import me-1"></i> Import ${rowsToImport.length} Students`;
                btn.disabled = false;

                let d;
                try {
                    d = JSON.parse(text);
                } catch (e) {
                    document.getElementById('importResult').innerHTML =
                        '<div style="background:#fdecea;border:1px solid #f44336;border-radius:10px;padding:14px;font-size:13px;">' +
                        '<strong>Server returned unexpected response:</strong><br><pre style="margin:6px 0 0;font-size:11px;overflow:auto;max-height:120px;">' +
                        text.substring(0, 500) + '</pre></div>';
                    document.getElementById('importResult').style.display = 'block';
                    return;
                }

                // Total skipped = pre-filtered dups + server-side dups
                // Total errors  = pre-filtered invalid rows + server-side validation errors
                const totalSkipped = (d.skipped || 0) + preSkipped;
                const totalErrors = d.errors.length + preInvalid;
                const resultColor = d.imported > 0 ? '#f0faf0' : '#fff3cd';
                const borderColor = d.imported > 0 ? '#c8e6c9' : '#ffc107';

                let html = `
            <div style="background:${resultColor};border:1px solid ${borderColor};border-radius:10px;padding:16px 20px;">
                <div style="font-size:15px;font-weight:800;color:#2e7d32;margin-bottom:10px;">
                    <i class="fas fa-check-circle me-2"></i>Import Complete
                </div>
                <div style="display:flex;gap:24px;font-size:14px;flex-wrap:wrap;">
                    <span style="color:#2e7d32;"><strong>${d.imported}</strong> imported</span>
                    <span style="color:#e65100;"><strong>${totalSkipped}</strong> skipped (duplicate LRN / Name / RFID)</span>
                    <span style="color:#d32f2f;"><strong>${totalErrors}</strong> errors (invalid data)</span>
                </div>`;
                if (d.errors && d.errors.length) {
                    html += '<ul style="margin-top:10px;font-size:12px;color:#d32f2f;padding-left:20px;">' +
                        d.errors.map(e => `<li>${e}</li>`).join('') + '</ul>';
                }
                html += '</div>';
                document.getElementById('importResult').innerHTML = html;
                document.getElementById('importResult').style.display = 'block';
                document.getElementById('importPreview').style.display = 'none';
                if (d.imported > 0) loadStatistics();
            })
            .catch(err => {
                btn.innerHTML = `<i class="fas fa-file-import me-1"></i> Import ${rowsToImport.length} Students`;
                btn.disabled = false;
                document.getElementById('importResult').innerHTML =
                    '<div style="background:#fdecea;border:1px solid #f44336;border-radius:10px;padding:14px;">Network error: ' + err + '</div>';
                document.getElementById('importResult').style.display = 'block';
            });
    }


</script>

</body>

</html>