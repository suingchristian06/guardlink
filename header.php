<?php
$currentPage = basename($_SERVER['PHP_SELF'] ?? '');
$pageTitleText = isset($pageTitle) && is_string($pageTitle) && $pageTitle !== '' ? $pageTitle : 'Dashboard';
$kioskMode = isset($kioskMode) && $kioskMode ? true : false;
$isActive = function ($file) use ($currentPage) {
    return $currentPage === $file ? ' active' : '';
};

$userRole = '';
if (function_exists('currentUser')) {
    $cu = currentUser();
    if (is_array($cu)) {
        $userRole = (string)($cu['role'] ?? '');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="GuardianLink - RFID-based Student Attendance System for ACNHS-SHS">
    <meta name="author" content="ACNHS-SHS">
    <title>GuardianLink - Student Attendance System</title>

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap 5 JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Google Fonts - Poppins -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- FontAwesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">

    <!-- Custom Styles -->
    <style>
        * {
            font-family: 'Poppins', sans-serif;
        }

        :root {
            --jasmine-green: #E2EAB1;
            --ivory-cream: #FFF8E7;
            --primary-dark: #2d5016;
            --text-dark: #333333;
            --border-light: #e9ecef;
            --shadow-soft: 0 2px 8px rgba(0, 0, 0, 0.08);
            --shadow-medium: 0 4px 12px rgba(0, 0, 0, 0.12);
        }

        body {
            background-color: var(--ivory-cream);
            color: var(--text-dark);
            margin: 0;
            padding: 0;
            overflow-x: hidden;
        }

        /* Sidebar Styling */
        .sidebar {
            position: fixed;
            left: 0;
            top: 0;
            width: 280px;
            height: 100vh;
            background: linear-gradient(135deg, var(--jasmine-green) 0%, #d4e0a1 100%);
            box-shadow: var(--shadow-medium);
            overflow-y: auto;
            z-index: 1000;
            padding: 30px 20px;
        }

        .sidebar::-webkit-scrollbar {
            width: 6px;
        }

        .sidebar::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, 0.1);
        }

        .sidebar::-webkit-scrollbar-thumb {
            background: rgba(45, 80, 22, 0.3);
            border-radius: 3px;
        }

        .sidebar::-webkit-scrollbar-thumb:hover {
            background: rgba(45, 80, 22, 0.5);
        }

        /* Branding Section */
        .sidebar-brand {
            text-align: center;
            margin-bottom: 40px;
            padding-bottom: 25px;
            border-bottom: 2px solid rgba(45, 80, 22, 0.2);
        }

        .sidebar-brand .system-name {
            font-size: 28px;
            font-weight: 700;
            color: var(--primary-dark);
            margin: 0;
            letter-spacing: -0.5px;
            line-height: 1.2;
        }

        .sidebar-brand .school-name {
            font-size: 12px;
            font-weight: 600;
            color: rgba(45, 80, 22, 0.7);
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-top: 8px;
        }

        .sidebar-brand .logo-icon {
            font-size: 40px;
            color: var(--primary-dark);
            margin-bottom: 10px;
        }

        /* Navigation Links */
        .nav-section {
            margin-bottom: 10px;
        }

        .nav-section-title {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            color: rgba(45, 80, 22, 0.5);
            letter-spacing: 1px;
            padding: 15px 15px 10px 15px;
            margin: 0;
        }

        .nav-link {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            margin: 5px 0;
            color: var(--primary-dark);
            text-decoration: none;
            border-radius: 10px;
            transition: all 0.3s ease;
            font-size: 15px;
            font-weight: 500;
        }

        .nav-link:hover {
            background-color: rgba(45, 80, 22, 0.15);
            color: var(--primary-dark);
            transform: translateX(5px);
        }

        .nav-link.active {
            background-color: rgba(45, 80, 22, 0.25);
            color: var(--primary-dark);
            font-weight: 600;
            box-shadow: inset 3px 0 0 var(--primary-dark);
        }

        .nav-link i {
            width: 22px;
            margin-right: 12px;
            text-align: center;
            font-size: 16px;
        }

        .nav-sub-link {
            display: flex;
            align-items: center;
            padding: 8px 15px 8px 40px;
            margin: 2px 0;
            color: var(--primary-dark);
            text-decoration: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 500;
            opacity: 0.8;
            transition: all 0.2s;
        }
        .nav-sub-link:hover {
            background-color: rgba(45,80,22,0.12);
            opacity: 1;
            transform: translateX(4px);
        }
        .nav-sub-link.active {
            background-color: rgba(45,80,22,0.2);
            font-weight: 700;
            opacity: 1;
        }
        .nav-sub-link i {
            width: 16px;
            margin-right: 8px;
            font-size: 12px;
        }

        /* Main Content Area */
        .main-content {
            margin-left: 280px;
            min-height: 100vh;
            background-color: var(--ivory-cream);
            padding: 30px;
        }

        <?php if ($kioskMode): ?>
        .sidebar {
            display: none;
        }

        .main-content {
            margin-left: 0;
            padding: 0;
        }

        .top-navbar {
            display: none;
        }
        <?php endif; ?>

        /* Top Navigation Bar */
        .top-navbar {
            background-color: white;
            padding: 15px 30px;
            box-shadow: var(--shadow-soft);
            border-radius: 12px;
            margin-bottom: 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .top-navbar-title {
            font-size: 24px;
            font-weight: 600;
            color: var(--primary-dark);
            margin: 0;
        }

        .top-navbar-actions {
            display: flex;
            gap: 15px;
            align-items: center;
        }

        .nav-btn {
            background-color: var(--jasmine-green);
            color: var(--primary-dark);
            border: none;
            padding: 8px 16px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .nav-btn:hover {
            background-color: #d4e0a1;
            transform: translateY(-2px);
            box-shadow: var(--shadow-soft);
        }

        /* Container Styling */
        .content-wrapper {
            background-color: white;
            border-radius: 12px;
            padding: 30px;
            box-shadow: var(--shadow-soft);
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .sidebar {
                width: 250px;
                transform: translateX(-100%);
                transition: transform 0.3s ease;
            }

            .sidebar.active {
                transform: translateX(0);
            }

            .main-content {
                margin-left: 0;
                padding: 20px;
            }

            .top-navbar {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }

            .top-navbar-actions {
                width: 100%;
                justify-content: flex-end;
            }

            .content-wrapper {
                padding: 20px;
            }

            .sidebar-brand {
                margin-bottom: 30px;
            }
        }

        /* Utility Classes */
        .badge-success {
            background-color: var(--jasmine-green);
            color: var(--primary-dark);
            font-weight: 600;
        }

        .text-primary-dark {
            color: var(--primary-dark);
        }

        .border-top-accent {
            border-top: 3px solid var(--jasmine-green);
        }
    </style>
</head>
<body>

    <!-- Sidebar Navigation -->
    <nav class="sidebar" id="sidebar">
        <!-- Branding -->
        <div class="sidebar-brand">
            <div class="logo-icon">
                <i class="fas fa-id-card"></i>
            </div>
            <h1 class="system-name">GuardianLink</h1>
            <p class="school-name">ACNHS-SHS</p>
        </div>

        <!-- Main Navigation — hidden for guards -->
        <?php if ($userRole !== 'guard'): ?>
        <div class="nav-section">
            <h6 class="nav-section-title">Main Menu</h6>
            <a href="index.php" class="nav-link<?php echo $isActive('index.php'); ?>" title="Go to Dashboard">
                <i class="fas fa-th-large"></i>
                <span>Dashboard</span>
            </a>
        </div>

        <!-- Student Management — hidden for guards -->
        <div class="nav-section">
            <h6 class="nav-section-title">Student Management</h6>
            <a href="students.php" class="nav-link<?php echo $isActive('students.php'); ?>" title="View All Students">
                <i class="fas fa-users"></i>
                <span>Students</span>
            </a>
            <a href="history.php" class="nav-link<?php echo $isActive('history.php'); ?>" title="Deleted Students History">
                <i class="fas fa-history"></i>
                <span>History</span>
            </a>
            <?php if ($userRole === 'admin'): ?>
            <a href="sections.php" class="nav-sub-link<?php echo $isActive('sections.php'); ?>" title="Manage Sections">
                <i class="fas fa-layer-group"></i>
                <span>Manage Sections</span>
            </a>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Operations — guards only see Terminal -->
        <div class="nav-section">
            <h6 class="nav-section-title">Operations</h6>
            <?php if ($userRole !== 'guard'): ?>
            <a href="register.php" class="nav-link<?php echo $isActive('register.php'); ?>" title="RFID Tag Registration">
                <i class="fas fa-qrcode"></i>
                <span>Registration (RFID)</span>
            </a>
            <?php endif; ?>
            <a href="terminal.php" class="nav-link<?php echo $isActive('terminal.php'); ?>" title="Attendance Terminal">
                <i class="fas fa-clock"></i>
                <span>Attendance Terminal</span>
            </a>
        </div>

        <!-- Reports — hidden for guards -->
        <?php if ($userRole !== 'guard'): ?>
        <div class="nav-section">
            <h6 class="nav-section-title">Reports</h6>
            <a href="reports.php" class="nav-link<?php echo $isActive('reports.php'); ?>" title="View Attendance Reports">
                <i class="fas fa-chart-bar"></i>
                <span>Reports</span>
            </a>
        </div>
        <?php endif; ?>

        <?php if ($userRole === 'admin'): ?>
        <div class="nav-section">
            <h6 class="nav-section-title">Administration</h6>
            <a href="users.php" class="nav-link<?php echo $isActive('users.php'); ?>" title="Manage Users">
                <i class="fas fa-user-shield"></i>
                <span>Users</span>
            </a>
            <a href="settings.php" class="nav-link<?php echo $isActive('settings.php'); ?>" title="System Settings">
                <i class="fas fa-cog"></i>
                <span>Settings</span>
            </a>
        </div>
        <?php endif; ?>
    </nav>

    <!-- Main Content Area -->

    <div class="main-content">
        <!-- Top Navigation Bar -->
        <div class="top-navbar">
            <h2 class="top-navbar-title" id="pageTitle"><?php echo htmlspecialchars($pageTitleText); ?></h2>
            <div class="top-navbar-actions">
                <button class="nav-btn" id="userMenuBtn" title="User Menu">
                    <i class="fas fa-user-circle"></i>
                    <span>Profile</span>
                </button>
                <a href="logout.php" class="nav-btn" id="logoutBtn" title="Logout">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Logout</span>
                </a>
            </div>
        </div>

        <!-- Main Content Container -->
        <div class="content-wrapper">
