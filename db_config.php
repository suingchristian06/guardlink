<?php

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'guardianlink_db');

define('ATTENDANCE_LATE_CUTOFF', '07:30:00');

date_default_timezone_set('Asia/Manila');

$connection = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if (!$connection) {
    error_log('Database Connection Error: ' . mysqli_connect_error());
    http_response_code(500);
    ?>
    <!DOCTYPE html>
    <html lang="en">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Connection Error - GuardianLink</title>
        <style>
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
                font-family: 'Poppins', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            }

            body {
                background: linear-gradient(135deg, #E2EAB1 0%, #FFF8E7 100%);
                min-height: 100vh;
                display: flex;
                justify-content: center;
                align-items: center;
                padding: 20px;
            }

            .error-container {
                background: white;
                border-radius: 12px;
                box-shadow: 0 4px 12px rgba(0, 0, 0, .15);
                padding: 40px;
                max-width: 600px;
                text-align: center;
            }

            .error-icon {
                font-size: 60px;
                color: #d32f2f;
                margin-bottom: 20px;
            }

            h1 {
                color: #2d5016;
                font-size: 32px;
                margin-bottom: 15px;
                font-weight: 700;
            }

            .error-message {
                color: #666;
                font-size: 16px;
                line-height: 1.6;
                margin-bottom: 30px;
            }

            .error-details {
                background: #f5f5f5;
                padding: 20px;
                border-radius: 8px;
                text-align: left;
                margin: 20px 0;
                border-left: 4px solid #d32f2f;
            }

            .error-details p {
                color: #555;
                font-size: 14px;
                margin: 8px 0;
                font-family: 'Courier New', monospace;
            }

            .help-text {
                color: #999;
                font-size: 14px;
                margin-top: 20px;
            }

            .action-btn {
                display: inline-block;
                background-color: #E2EAB1;
                color: #2d5016;
                padding: 12px 30px;
                border-radius: 8px;
                text-decoration: none;
                font-weight: 600;
                margin-top: 20px;
                transition: all .3s ease;
                border: none;
                cursor: pointer;
                font-size: 16px;
            }

            .action-btn:hover {
                background-color: #d4e0a1;
                transform: translateY(-2px);
                box-shadow: 0 4px 8px rgba(0, 0, 0, .1);
            }
        </style>
    </head>

    <body>
        <div class="error-container">
            <div class="error-icon">⚠️</div>
            <h1>Database Connection Error</h1>
            <p class="error-message">GuardianLink is unable to connect to the database. Please contact your system
                administrator.</p>
            <div class="error-details">
                <p><strong>Status:</strong> Database Unavailable</p>
                <p><strong>Service:</strong> MySQL/MariaDB</p>
                <p><strong>Host:</strong> <?php echo htmlspecialchars(DB_HOST); ?></p>
            </div>
            <p class="help-text">
                <strong>Troubleshooting:</strong><br>
                • Ensure MySQL/MariaDB server is running<br>
                • Verify database credentials in db_config.php<br>
                • Check if the database has been created
            </p>
            <button class="action-btn" onclick="location.reload();">Retry Connection</button>
        </div>
    </body>

    </html>
    <?php
    exit();
}

mysqli_set_charset($connection, "utf8mb4");

mysqli_query($connection, "SET time_zone = '+08:00'");

function getConnection()
{
    global $connection;
    if (!$connection)
        die("Database connection has been lost.");
    return $connection;
}

function dongleSendSms($recipientNumber, $message, &$error = null, $dongleIp = null)
{
    $error = null;
    $recipientNumber = trim((string) $recipientNumber);
    $message = trim((string) $message);

    if ($recipientNumber === '' || $message === '') {
        $error = 'Recipient number or message is empty.';
        return false;
    }


    $intlNumber = $recipientNumber;
    if (preg_match('/^09\d{9}$/', $intlNumber)) {
        $intlNumber = '+63' . substr($intlNumber, 1);
    }


    $apiKey = '';
    global $connection;
    if ($connection) {
        $res = mysqli_query(
            $connection,
            "SELECT `value` FROM system_settings WHERE `key` = 'sms_mobile_api_key' LIMIT 1"
        );
        if ($res) {
            $row = mysqli_fetch_assoc($res);
            $apiKey = trim((string) ($row['value'] ?? ''));
        }
    }

    if (!$apiKey) {
        $error = 'SMS Mobile API key not set. Go to Settings → SMS and enter your API key from smsmobileapi.com.';
        return false;
    }


    $url = 'https://api.smsmobileapi.com/sendsms/?' . http_build_query([
        'apikey' => $apiKey,
        'recipients' => $intlNumber,
        'message' => $message,
    ]);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($curlErr) {
        $error = 'Network error connecting to smsmobileapi.com: ' . $curlErr;
        return false;
    }

    $resp = json_decode((string) $body, true);
    if (is_array($resp) && isset($resp['result'])) {
        $errCode = $resp['result']['error'] ?? 1;
        $sent = (string) ($resp['result']['sent'] ?? '0');
        if ($errCode === 0 && $sent === '1') {
            return true;
        }
        $note = $resp['result']['note'] ?? '';
        $error = 'SMSMobileAPI: ' . ($note ?: 'error code ' . $errCode);
        return false;
    }

    $error = 'Unexpected response (HTTP ' . $code . '): ' . substr((string) $body, 0, 150);
    return false;
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
?>