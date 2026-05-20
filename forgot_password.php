<?php

require_once 'db_config.php';
require_once 'vendor/autoload.php';
require_once 'mail_config.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

mysqli_query($connection,
    "CREATE TABLE IF NOT EXISTS password_resets (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        user_id    INT NOT NULL,
        token      VARCHAR(10) NOT NULL,
        expires_at DATETIME NOT NULL,
        used       TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (user_id),
        INDEX (token)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$step    = 1;
$error   = '';
$success = '';
$userId  = 0;
$email   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {


    if (isset($_POST['step']) && $_POST['step'] === '1') {
        $username = trim($_POST['username'] ?? '');
        if ($username === '') {
            $error = 'Please enter your username.';
            $step  = 1;
        } else {
            $uname_s = mysqli_real_escape_string($connection, $username);
            $u = mysqli_fetch_assoc(mysqli_query($connection,
                "SELECT id, email, full_name FROM users WHERE username='$uname_s' AND is_active=1 LIMIT 1"));

            if (!$u || empty($u['email'])) {
                $error = 'No account found for that username, or no email is on file.';
                $step  = 1;
            } else {

                mysqli_query($connection,
                    "UPDATE password_resets SET used=1 WHERE user_id={$u['id']}");


                $code    = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $expires = date('Y-m-d H:i:s', time() + 900);

                mysqli_query($connection,
                    "INSERT INTO password_resets (user_id, token, expires_at)
                     VALUES ({$u['id']}, '$code', '$expires')");


                $mail = new PHPMailer(true);
                try {
                    $mail->isSMTP();
                    $mail->Host       = MAIL_HOST;
                    $mail->SMTPAuth   = true;
                    $mail->Username   = MAIL_USERNAME;
                    $mail->Password   = MAIL_PASSWORD;
                    $mail->SMTPSecure = MAIL_ENCRYPTION;
                    $mail->Port       = MAIL_PORT;

                    $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
                    $mail->addAddress($u['email'], $u['full_name']);
                    $mail->isHTML(true);
                    $mail->Subject = 'GuardianLink — Password Reset Code';
                    $mail->Body    = "
                        <div style='font-family:Arial,sans-serif;max-width:480px;margin:auto;'>
                            <div style='background:#E2EAB1;padding:20px 24px;border-radius:12px 12px 0 0;'>
                                <h2 style='color:#2d5016;margin:0;font-size:20px;'>
                                    🔑 Password Reset Code
                                </h2>
                            </div>
                            <div style='padding:24px;border:1px solid #e0e0e0;border-top:0;border-radius:0 0 12px 12px;'>
                                <p style='color:#333;'>Hi <strong>{$u['full_name']}</strong>,</p>
                                <p style='color:#333;'>Your password reset code is:</p>
                                <div style='font-size:40px;font-weight:900;letter-spacing:10px;
                                            color:#2d5016;text-align:center;
                                            background:#f9fbe7;border-radius:12px;padding:20px;
                                            margin:20px 0;'>
                                    $code
                                </div>
                                <p style='color:#888;font-size:13px;'>
                                    This code expires in <strong>15 minutes</strong>.
                                    If you did not request this, you can safely ignore this email.
                                </p>
                            </div>
                        </div>";
                    $mail->AltBody = "Your GuardianLink password reset code is: $code\n(expires in 15 minutes)";
                    $mail->send();


                    session_start();
                    $_SESSION['pr_user_id'] = $u['id'];
                    $_SESSION['pr_email']   = substr_replace($u['email'],
                        str_repeat('*', max(0, strpos($u['email'],'@') - 2)), 2,
                        max(0, strpos($u['email'],'@') - 2));

                    $step = 2;
                } catch (Exception $e) {
                    $error = 'Failed to send email. Please contact your administrator. ('.$mail->ErrorInfo.')';
                    $step  = 1;
                }
            }
        }
    }


    elseif (isset($_POST['step']) && $_POST['step'] === '2') {
        session_start();
        $uid  = (int)($_SESSION['pr_user_id'] ?? 0);
        $code = trim($_POST['code'] ?? '');

        if ($uid <= 0 || $code === '') {
            $error = 'Session expired. Please start again.'; $step = 1;
        } else {
            $code_s = mysqli_real_escape_string($connection, $code);
            $pr = mysqli_fetch_assoc(mysqli_query($connection,
                "SELECT id FROM password_resets
                  WHERE user_id=$uid AND token='$code_s' AND used=0
                    AND expires_at >= NOW()
                  LIMIT 1"));

            if (!$pr) {
                $error = 'Invalid or expired code. Please try again.';
                $step  = 2;
            } else {
                $_SESSION['pr_reset_id'] = $pr['id'];
                $step = 3;
            }
        }
    }


    elseif (isset($_POST['step']) && $_POST['step'] === '3') {
        session_start();
        $uid      = (int)($_SESSION['pr_user_id'] ?? 0);
        $reset_id = (int)($_SESSION['pr_reset_id'] ?? 0);
        $pass     = $_POST['new_password']    ?? '';
        $confirm  = $_POST['confirm_password'] ?? '';

        if ($uid <= 0 || $reset_id <= 0) {
            $error = 'Session expired. Please start again.'; $step = 1;
        } elseif (strlen($pass) < 6) {
            $error = 'Password must be at least 6 characters.'; $step = 3;
        } elseif ($pass !== $confirm) {
            $error = 'Passwords do not match.'; $step = 3;
        } else {
            $hash = password_hash($pass, PASSWORD_BCRYPT);
            $hash_s = mysqli_real_escape_string($connection, $hash);
            mysqli_query($connection,
                "UPDATE users SET password='$hash_s' WHERE id=$uid");
            mysqli_query($connection,
                "UPDATE password_resets SET used=1 WHERE id=$reset_id");

            unset($_SESSION['pr_user_id'], $_SESSION['pr_email'],
                  $_SESSION['pr_reset_id']);

            $success = 'Password reset successfully! You can now log in.';
            $step    = 0;
        }
    }
} else {

    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    unset($_SESSION['pr_user_id'], $_SESSION['pr_email'], $_SESSION['pr_reset_id']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password — GuardianLink</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            min-height: 100vh; margin: 0;
            background: linear-gradient(135deg, #2d5016 0%, #4a7a2a 40%, #6aaa2a 100%);
            display: flex; align-items: center; justify-content: center;
            padding: 20px;
        }
        .card {
            position: relative; z-index: 1; border: 0;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.45);
            overflow: hidden; max-width: 440px; width: 100%;
            background: rgba(255,255,255,0.92);
            backdrop-filter: blur(12px);
        }
        .card-header {
            background: linear-gradient(135deg,#E2EAB1 0%,#d4e0a1 100%);
            color: #2d5016; padding: 22px 24px; border: 0;
        }
        .brand { display:flex; align-items:center; gap:12px; font-weight:800; font-size:22px; }
        .brand i { font-size:26px; }
        .sub { font-size:12px; opacity:0.85; margin-top:6px; }
        .btn-primary {
            background:#E2EAB1; color:#2d5016; border:0;
            font-weight:700; border-radius:10px; padding:10px;
            transition: background .2s, transform .1s; width:100%;
        }
        .btn-primary:hover { background:#d4e0a1; color:#2d5016; transform:translateY(-1px); }
        .form-control { border-radius:10px; }
        .step-indicator {
            display:flex; gap:8px; justify-content:center; margin-bottom:20px;
        }
        .step-dot {
            width:10px; height:10px; border-radius:50%;
            background:#ddd; transition:background .3s;
        }
        .step-dot.active { background:#2d5016; }
        .step-dot.done   { background:#6aaa2a; }
        .code-input {
            letter-spacing:12px; font-size:28px; font-weight:800;
            text-align:center; font-family:monospace;
        }
        .back-link {
            display:block; text-align:center; margin-top:16px;
            font-size:13px; color:#888; text-decoration:none;
        }
        .back-link:hover { color:#2d5016; }
    </style>
</head>
<body>
<div class="card">
    <div class="card-header">
        <div class="brand"><i class="fas fa-id-card"></i> GuardianLink</div>
        <div class="sub">
            <?php
            $stepLabels = [1=>'Reset Password',2=>'Enter Code',3=>'New Password',0=>'Done'];
            echo htmlspecialchars($stepLabels[$step] ?? 'Reset Password');
            ?>
        </div>
    </div>
    <div class="card-body p-4">

        <?php if ($step > 0 && $step <= 3): ?>
        <div class="step-indicator">
            <?php for ($i = 1; $i <= 3; $i++): ?>
            <div class="step-dot <?php
                if ($i < $step)  echo 'done';
                elseif ($i === $step) echo 'active';
            ?>"></div>
            <?php endfor; ?>
        </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <?php if ($success !== ''): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>

        <!-- STEP 0: Done -->
        <?php if ($step === 0): ?>
            <div style="text-align:center;padding:10px 0 16px;">
                <i class="fas fa-check-circle" style="font-size:48px;color:#2e7d32;"></i>
                <p style="margin-top:14px;color:#555;">Your password has been reset.</p>
            </div>
            <a href="login.php" class="btn btn-primary">
                <i class="fas fa-sign-in-alt me-2"></i>Back to Login
            </a>

        <!-- STEP 1: Enter username -->
        <?php elseif ($step === 1): ?>
            <p style="font-size:13px;color:#666;margin-bottom:18px;">
                Enter your username and we'll send a reset code to your registered email.
            </p>
            <form method="POST">
                <input type="hidden" name="step" value="1">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Username</label>
                    <input type="text" name="username" class="form-control"
                           placeholder="Enter your username" autofocus required>
                </div>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-paper-plane me-2"></i>Send Reset Code
                </button>
            </form>
            <a href="login.php" class="back-link">
                <i class="fas fa-arrow-left me-1"></i>Back to Login
            </a>

        <!-- STEP 2: Enter code -->
        <?php elseif ($step === 2): ?>
            <?php
            if (session_status() !== PHP_SESSION_ACTIVE) session_start();
            $masked = htmlspecialchars($_SESSION['pr_email'] ?? 'your email');
            ?>
            <p style="font-size:13px;color:#666;margin-bottom:18px;">
                A 6-digit code was sent to <strong><?php echo $masked; ?></strong>.
                Enter it below. The code expires in 15 minutes.
            </p>
            <form method="POST">
                <input type="hidden" name="step" value="2">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Reset Code</label>
                    <input type="text" name="code" class="form-control code-input"
                           maxlength="6" placeholder="000000" autofocus
                           inputmode="numeric" pattern="[0-9]{6}" required>
                </div>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-check me-2"></i>Verify Code
                </button>
            </form>
            <a href="forgot_password.php" class="back-link">
                <i class="fas fa-redo me-1"></i>Resend / Start over
            </a>

        <!-- STEP 3: New password -->
        <?php elseif ($step === 3): ?>
            <p style="font-size:13px;color:#666;margin-bottom:18px;">
                Code verified! Enter your new password below.
            </p>
            <form method="POST">
                <input type="hidden" name="step" value="3">
                <div class="mb-3">
                    <label class="form-label fw-semibold">New Password</label>
                    <div style="position:relative;">
                        <input type="password" name="new_password" id="np"
                               class="form-control" style="padding-right:44px;"
                               minlength="6" placeholder="At least 6 characters" required>
                        <button type="button"
                                onclick="const i=document.getElementById('np');const ic=document.getElementById('ni');if(i.type==='password'){i.type='text';ic.className='fas fa-eye-slash';}else{i.type='password';ic.className='fas fa-eye';}"
                                tabindex="-1"
                                style="position:absolute;top:50%;right:12px;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:#888;padding:0;">
                            <i id="ni" class="fas fa-eye"></i>
                        </button>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Confirm Password</label>
                    <input type="password" name="confirm_password"
                           class="form-control" minlength="6" required>
                </div>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-lock me-2"></i>Reset Password
                </button>
            </form>
        <?php endif; ?>

    </div>
</div>
</body>
</html>
