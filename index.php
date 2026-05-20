<?php
require_once 'db_config.php';
require_once 'auth.php';


if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'get_stats') {
    requireLogin(true);
    header('Content-Type: application/json');
    $today = date('Y-m-d');
    $total   = (int)(mysqli_fetch_assoc(mysqli_query($connection, "SELECT COUNT(*) AS c FROM students"))['c'] ?? 0);
    $taps    = (int)(mysqli_fetch_assoc(mysqli_query($connection, "SELECT COUNT(*) AS c FROM attendance WHERE attendance_date='$today'"))['c'] ?? 0);
    $inside  = (int)(mysqli_fetch_assoc(mysqli_query($connection, "SELECT COUNT(*) AS c FROM attendance WHERE attendance_date='$today' AND time_in IS NOT NULL AND time_out IS NULL"))['c'] ?? 0);
    $late    = (int)(mysqli_fetch_assoc(mysqli_query($connection, "SELECT COUNT(*) AS c FROM attendance WHERE attendance_date='$today' AND status='Late'"))['c'] ?? 0);
    $absent  = max(0, $total - $taps);
    echo json_encode(['inside' => $inside, 'late' => $late, 'absent' => $absent]);
    exit();
}


if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'chart_data') {
    requireLogin(true);
    header('Content-Type: application/json');
    $dates = $_GET['dates'] ?? [];
    $total_s = (int)(mysqli_fetch_assoc(mysqli_query($connection, "SELECT COUNT(*) AS c FROM students"))['c'] ?? 0);
    $result = [];
    foreach ($dates as $raw) {
        $d = preg_replace('/[^0-9\-]/', '', (string)$raw); 
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) continue;
        $day_res = mysqli_query($connection, "
            SELECT SUM(CASE WHEN status='Present' THEN 1 ELSE 0 END) AS present,
                   COUNT(DISTINCT student_id) AS tapped
            FROM attendance WHERE attendance_date='$d'
        ");
        $dr = mysqli_fetch_assoc($day_res);
        $result[] = [
            'label'   => date('D, M d', strtotime($d)),
            'present' => (int)($dr['present'] ?? 0),
            'absent'  => max(0, $total_s - (int)($dr['tapped'] ?? 0)),
        ];
    }
    echo json_encode($result);
    exit();
}

requireLogin(false);
requireNotGuard();

$pageTitle = 'Dashboard';
include_once 'header.php';

$today = date('Y-m-d');


$total_students   = (int)(mysqli_fetch_assoc(mysqli_query($connection, "SELECT COUNT(*) AS c FROM students"))['c'] ?? 0);
$grade11_students = (int)(mysqli_fetch_assoc(mysqli_query($connection, "SELECT COUNT(*) AS c FROM students WHERE year_level='Grade 11'"))['c'] ?? 0);
$grade12_students = (int)(mysqli_fetch_assoc(mysqli_query($connection, "SELECT COUNT(*) AS c FROM students WHERE year_level='Grade 12'"))['c'] ?? 0);


$currently_inside = (int)(mysqli_fetch_assoc(mysqli_query($connection, "SELECT COUNT(*) AS c FROM attendance WHERE attendance_date='$today' AND time_in IS NOT NULL AND time_out IS NULL"))['c'] ?? 0);


$today_taps = (int)(mysqli_fetch_assoc(mysqli_query($connection, "SELECT COUNT(*) AS c FROM attendance WHERE attendance_date='$today'"))['c'] ?? 0);


$late_today = (int)(mysqli_fetch_assoc(mysqli_query($connection, "SELECT COUNT(*) AS c FROM attendance WHERE attendance_date='$today' AND status='Late'"))['c'] ?? 0);


$absent_today = max(0, $total_students - $today_taps);


$recent_logs = [];
$logs_res = mysqli_query($connection, "
    SELECT a.attendance_date, a.time_in, a.time_out, a.status, s.name, s.lrn, s.year_level, s.section
    FROM attendance a
    JOIN students s ON s.id = a.student_id
    WHERE a.attendance_date = '$today'
    ORDER BY a.id DESC
    LIMIT 12
");
if ($logs_res) {
    while ($row = mysqli_fetch_assoc($logs_res)) {
        $recent_logs[] = $row;
    }
}


$chart_labels  = [];
$chart_present = [];
$chart_absent  = [];
$total_students_count = (int)(mysqli_fetch_assoc(mysqli_query($connection, "SELECT COUNT(*) AS c FROM students"))['c'] ?? 0);

$weekdays_collected = 0;
$check_date = strtotime('today');
while ($weekdays_collected < 5) {
    $dow = (int)date('N', $check_date); 
    if ($dow <= 5) { 
        $day   = date('Y-m-d', $check_date);
        $label = date('D, M d', $check_date); 

        $day_res = mysqli_query($connection, "
            SELECT
                SUM(CASE WHEN status='Present' THEN 1 ELSE 0 END) AS present,
                COUNT(DISTINCT student_id) AS tapped
            FROM attendance WHERE attendance_date='$day'
        ");
        $dr = mysqli_fetch_assoc($day_res);
        $present_count = (int)($dr['present'] ?? 0);
        $tapped_count  = (int)($dr['tapped']  ?? 0);

        
        array_unshift($chart_labels,  $label);
        array_unshift($chart_present, $present_count);
        array_unshift($chart_absent,  max(0, $total_students_count - $tapped_count));
        $weekdays_collected++;
    }
    $check_date = strtotime('-1 day', $check_date);
}
?>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<style>
    .stat-card {
        background: white;
        border-radius: 14px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.07);
        padding: 22px 24px;
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        transition: transform 0.2s, box-shadow 0.2s;
    }
    .stat-card:hover { transform: translateY(-3px); box-shadow: 0 6px 16px rgba(0,0,0,0.1); }
    .stat-card .stat-icon {
        width: 48px; height: 48px; border-radius: 12px;
        display: flex; align-items: center; justify-content: center;
        font-size: 20px;
    }
    .stat-card .stat-num {
        font-size: 38px; font-weight: 800; color: var(--primary-dark); line-height: 1;
    }
    .stat-card .stat-lbl { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.8px; color: #999; margin-bottom: 4px; }
    .stat-card .stat-sub { font-size: 12px; color: #aaa; margin-top: 6px; }
    .stat-card.danger .stat-num { color: #d32f2f; }
    .stat-card.warning .stat-num { color: #e65100; }
    .stat-card.success .stat-num { color: #2e7d32; }
    .stat-card.info .stat-num { color: var(--primary-dark); }

    .refresh-badge {
        font-size: 11px; color: #bbb; display: flex; align-items: center; gap: 5px;
    }
    .refresh-badge i { animation: spin 4s linear infinite; }
    @keyframes spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }

    .log-status {
        display: inline-block; padding: 3px 9px; border-radius: 6px;
        font-size: 11px; font-weight: 700; text-transform: uppercase;
    }
    .log-status.present { background: rgba(76,175,80,0.15); color: #2e7d32; }
    .log-status.late    { background: rgba(255,152,0,0.15);  color: #e65100; }
    .log-status.timeout { background: rgba(33,150,243,0.15); color: #1565c0; }
</style>

<!-- ─── Stat cards ──────────────────────────────────────────────────────── -->
<div class="row g-3 mb-4" id="statRow">
    <div class="col-6 col-lg-3">
        <div class="stat-card info">
            <div>
                <div class="stat-lbl">Total Students</div>
                <div class="stat-num"><?php echo $total_students; ?></div>
                <div class="stat-sub">G11: <strong><?php echo $grade11_students; ?></strong> &nbsp;|&nbsp; G12: <strong><?php echo $grade12_students; ?></strong></div>
            </div>
            <div class="stat-icon" style="background: rgba(226,234,177,0.4);">
                <i class="fas fa-users" style="color: var(--primary-dark);"></i>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card success">
            <div>
                <div class="stat-lbl">Campus Population</div>
                <div class="stat-num" id="stat-inside"><?php echo $currently_inside; ?></div>
                <div class="stat-sub">Students currently inside</div>
            </div>
            <div class="stat-icon" style="background: rgba(76,175,80,0.12);">
                <i class="fas fa-school" style="color: #2e7d32;"></i>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card danger">
            <div>
                <div class="stat-lbl">Absent Today</div>
                <div class="stat-num" id="stat-absent"><?php echo $absent_today; ?></div>
                <div class="stat-sub">Not yet scanned in</div>
            </div>
            <div class="stat-icon" style="background: rgba(211,47,47,0.1);">
                <i class="fas fa-user-slash" style="color: #d32f2f;"></i>
            </div>
        </div>
    </div>
</div>

<!-- ─── Chart ──────────────────────────────────────────────────────────────── -->
<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="mb-0" id="chartTitle" style="color: var(--primary-dark); font-weight: 800;">
                        <i class="fas fa-chart-bar me-2"></i>5-Day Weekday Attendance Trend
                    </h5>
                    <div class="d-flex align-items-center gap-3">
                        <span class="refresh-badge">
                            <i class="fas fa-sync-alt"></i> Auto-refreshes every 30s
                        </span>
                        <button id="clearSelBtn" onclick="clearBarSelection()" title="Clear selection"
                            style="display:none; background:#fff4f4; color:#c62828; border:1.5px solid #f0b0b0;
                                   border-radius:8px; padding:6px 14px; cursor:pointer; font-size:13px; font-weight:700;
                                   display:none; align-items:center; gap:6px;">
                            <i class="fas fa-times"></i> Clear
                        </button>
                        <button onclick="printChart()" title="Print Chart"
                            style="background: var(--jasmine-green); border: none; border-radius: 8px;
                                   padding: 6px 14px; cursor: pointer; font-size: 13px; font-weight: 700;
                                   color: var(--primary-dark); display: flex; align-items: center; gap: 6px;">
                            <i class="fas fa-print"></i> Print
                        </button>
                    </div>
                </div>

                <canvas id="attendanceChart" height="60" style="cursor:pointer;"></canvas>
                <p id="selectionHint" style="text-align:center;font-size:12px;color:#aaa;margin-top:8px;margin-bottom:0;">
                    <i class="fas fa-hand-pointer me-1"></i>Click any bar to select it for printing
                </p>

                <!-- Selection Comparison Panel -->
                <div id="selectionCompare" style="display:none; margin-top:16px; border-radius:12px; overflow:hidden; border:1.5px solid #E2EAB1;">
                    <div style="background:var(--jasmine-green); padding:10px 16px; display:flex; justify-content:space-between; align-items:center;">
                        <span style="font-weight:700; font-size:13px; color:var(--primary-dark);">
                            <i class="fas fa-table me-2"></i>Selected Days &mdash; Comparison
                        </span>
                        <span id="compareCount" style="font-size:12px; color:var(--primary-dark); opacity:0.7;"></span>
                    </div>
                    <div style="overflow-x:auto;">
                        <table style="width:100%; border-collapse:collapse; font-size:13px;">
                            <thead>
                                <tr style="background:#f5f9ee;">
                                    <th style="padding:10px 16px; text-align:left; color:#555; font-weight:700; font-size:11px; text-transform:uppercase; letter-spacing:0.5px; border-bottom:1px solid #E2EAB1;">Date</th>
                                    <th style="padding:10px 16px; text-align:center; color:#2d5016; font-weight:700; font-size:11px; text-transform:uppercase; letter-spacing:0.5px; border-bottom:1px solid #E2EAB1;">Present</th>
                                    <th style="padding:10px 16px; text-align:center; color:#c62828; font-weight:700; font-size:11px; text-transform:uppercase; letter-spacing:0.5px; border-bottom:1px solid #E2EAB1;">Absent</th>
                                    <th style="padding:10px 16px; text-align:center; color:#555; font-weight:700; font-size:11px; text-transform:uppercase; letter-spacing:0.5px; border-bottom:1px solid #E2EAB1;">Total</th>
                                    <th style="padding:10px 16px; text-align:center; color:#555; font-weight:700; font-size:11px; text-transform:uppercase; letter-spacing:0.5px; border-bottom:1px solid #E2EAB1;">Attendance Rate</th>
                                </tr>
                            </thead>
                            <tbody id="compareBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>


<!-- ─── Today's Recent Logs ────────────────────────────────────────────────── -->
<div class="card border-0 shadow-sm">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0" style="color: var(--primary-dark); font-weight: 700;">
                <i class="fas fa-history me-2"></i>Today's Recent Logs
            </h5>
            <div class="d-flex gap-2">
                <button onclick="printRecentLogs()" class="btn btn-sm" style="background:#f0f4ff; color:#3a5bd9; font-weight:600; border-radius:10px; border:1.5px solid #b0c0f0;">
                    <i class="fas fa-print me-1"></i> Print
                </button>
                <a href="terminal.php" class="btn btn-sm" style="background: var(--jasmine-green); color: var(--primary-dark); font-weight: 600; border-radius: 10px;">
                    Open Terminal
                </a>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                    <tr class="text-muted" style="font-size: 12px; letter-spacing: 0.4px;">
                        <th>Student</th>
                        <th>LRN</th>
                        <th>Year / Section</th>
                        <th>Time In</th>
                        <th>Time Out</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($recent_logs) === 0): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted" style="padding: 24px;">No logs recorded yet today.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recent_logs as $log): ?>
                            <tr>
                                <td class="fw-semibold"><?php echo htmlspecialchars($log['name']); ?></td>
                                <td><?php echo htmlspecialchars($log['lrn']); ?></td>
                                <td>
                                    <?php echo htmlspecialchars($log['year_level']); ?>
                                    <small class="text-muted d-block"><?php echo htmlspecialchars($log['section']); ?></small>
                                </td>
                                <td><?php echo $log['time_in'] ? htmlspecialchars(date('h:i A', strtotime($log['time_in']))) : '—'; ?></td>
                                <td><?php echo $log['time_out'] ? htmlspecialchars(date('h:i A', strtotime($log['time_out']))) : '—'; ?></td>
                                <td>
                                    <?php
                                    $sc = $log['status'] === 'Late' ? 'late' : ($log['time_out'] ? 'timeout' : 'present');
                                    $sl = $log['time_out'] ? 'Time Out' : htmlspecialchars($log['status']);
                                    ?>
                                    <span class="log-status <?php echo $sc; ?>"><?php echo $sl; ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    // ── Print Recent Logs ──
    const recentLogsData = <?php echo json_encode(array_map(function($log) {
        return [
            'name'       => htmlspecialchars($log['name']),
            'lrn'        => htmlspecialchars($log['lrn']),
            'year_level' => htmlspecialchars($log['year_level']),
            'section'    => htmlspecialchars($log['section']),
            'time_in'    => $log['time_in']  ? date('h:i A', strtotime($log['time_in']))  : '—',
            'time_out'   => $log['time_out'] ? date('h:i A', strtotime($log['time_out'])) : '—',
            'status'     => $log['time_out'] ? 'Time Out' : htmlspecialchars($log['status']),
        ];
    }, $recent_logs)); ?>;

    function printRecentLogs() {
        let rows = '';
        if (recentLogsData.length === 0) {
            rows = '<tr><td colspan="6" style="text-align:center;padding:24px;color:#999;">No logs recorded yet today.</td></tr>';
        } else {
            recentLogsData.forEach(r => {
                rows += `<tr>
                    <td style="font-weight:600;">${r.name}</td>
                    <td>${r.lrn}</td>
                    <td>${r.year_level}<br><small style="color:#888;">${r.section}</small></td>
                    <td>${r.time_in}</td>
                    <td>${r.time_out}</td>
                    <td><span style="padding:3px 10px;border-radius:20px;font-size:12px;font-weight:600;
                        background:${r.status==='Time Out'?'rgba(33,150,243,0.15)':'rgba(76,175,80,0.15)'};
                        color:${r.status==='Time Out'?'#1565c0':'#2e7d32'};">${r.status}</span></td>
                </tr>`;
            });
        }

        const today = new Date().toLocaleDateString('en-PH', { weekday:'long', year:'numeric', month:'long', day:'numeric' });
        const win = window.open('', '_blank');
        win.document.write(`<!DOCTYPE html>
<html>
<head>
    <title>Today's Attendance Log — GuardianLink</title>
    <style>
        * { font-family: Arial, sans-serif; margin: 0; padding: 0; box-sizing: border-box; }
        body { padding: 30px; color: #333; }
        .header { text-align: center; margin-bottom: 24px; border-bottom: 2px solid #E2EAB1; padding-bottom: 16px; }
        .header h1 { font-size: 22px; color: #2d5016; }
        .header p  { font-size: 13px; color: #888; margin-top: 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th { background: #E2EAB1; color: #2d5016; padding: 10px 14px; text-align: left; font-size: 12px; text-transform: uppercase; letter-spacing: 0.5px; }
        td { padding: 9px 14px; border-bottom: 1px solid #f0f0f0; font-size: 13px; vertical-align: middle; }
        tr:last-child td { border-bottom: none; }
        .footer { margin-top: 28px; text-align: center; font-size: 11px; color: #bbb; }
        @media print { body { padding: 16px; } }
    </style>
</head>
<body>
    <div class="header">
        <h1>Today's Attendance Log</h1>
        <p>GuardianLink — ACNHS-SHS &nbsp;|&nbsp; ${today}</p>
    </div>
    <table>
        <thead><tr><th>Student</th><th>LRN</th><th>Year / Section</th><th>Time In</th><th>Time Out</th><th>Status</th></tr></thead>
        <tbody>${rows}</tbody>
    </table>
    <div class="footer">GuardianLink Attendance System — ACNHS-SHS &nbsp;|&nbsp; Printed: ${new Date().toLocaleString()}</div>
    <script>window.onload = function() { window.print(); }<\/script>
</body>
</html>`);
        win.document.close();
    }

    document.addEventListener('DOMContentLoaded', function() {
        const el = document.getElementById('pageTitle');
        if (el) el.textContent = 'Dashboard';

        // ── Mutable chart data (updated by date picker or reset) ──
        // ── Chart ──
        const ctx = document.getElementById('attendanceChart').getContext('2d');
        attendanceChartInst = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: chartLabels,
                datasets: [
                    {
                        label: 'Present',
                        data: chartPresent,
                        backgroundColor: 'rgba(226,234,177,0.8)',
                        borderColor: '#2d5016',
                        borderWidth: 1.5,
                        borderRadius: 6
                    },
                    {
                        label: 'Absent',
                        data: chartAbsent,
                        backgroundColor: 'rgba(239,83,80,0.5)',
                        borderColor: '#c62828',
                        borderWidth: 1.5,
                        borderRadius: 6
                    }
                ]
            },
            options: {
                responsive: true,
                onClick: function(evt, elements) {
                    if (elements.length > 0) {
                        const idx = elements[0].index;
                        if (selectedBars.has(idx)) selectedBars.delete(idx);
                        else selectedBars.add(idx);
                        updateBarHighlights();
                    }
                },
                plugins: {
                    legend: { position: 'top', labels: { font: { family: 'Poppins', size: 12 } } }
                },
                scales: {
                    y: { beginAtZero: true, grid: { color: 'rgba(0,0,0,0.05)' }, ticks: { font: { family: 'Poppins' } } },
                    x: { grid: { display: false }, ticks: { font: { family: 'Poppins' } } }
                }
            }
        });

        // ── Auto-refresh stats every 30s ──
        setInterval(refreshStats, 30000);

        function refreshStats() {
            fetch('index.php?action=get_stats')
                .then(r => r.json())
                .then(d => {
                    document.getElementById('stat-inside').textContent  = d.inside  ?? '--';
    
                    document.getElementById('stat-absent').textContent  = d.absent  ?? '--';
                })
                .catch(() => {});
        }
    });

    // ── Chart state ──
    let attendanceChartInst;
    let chartLabels  = <?php echo json_encode($chart_labels); ?>;
    let chartPresent = <?php echo json_encode($chart_present); ?>;
    let chartAbsent  = <?php echo json_encode($chart_absent); ?>;
    const defaultLabels  = <?php echo json_encode($chart_labels); ?>;
    const defaultPresent = <?php echo json_encode($chart_present); ?>;
    const defaultAbsent  = <?php echo json_encode($chart_absent); ?>;
    // ── Click-to-select bars ──
    let selectedBars = new Set();

    function updateBarHighlights() {
        const n = chartLabels.length;
        const hasSel = selectedBars.size > 0;
        attendanceChartInst.data.datasets[0].backgroundColor = Array.from({length: n}, (_, i) =>
            !hasSel || selectedBars.has(i) ? 'rgba(226,234,177,0.9)' : 'rgba(226,234,177,0.18)'
        );
        attendanceChartInst.data.datasets[1].backgroundColor = Array.from({length: n}, (_, i) =>
            !hasSel || selectedBars.has(i) ? 'rgba(239,83,80,0.5)' : 'rgba(239,83,80,0.10)'
        );
        attendanceChartInst.update('none');

        const count        = selectedBars.size;
        const hint         = document.getElementById('selectionHint');
        const clearBtn     = document.getElementById('clearSelBtn');
        const comparePanel = document.getElementById('selectionCompare');
        const compareBody  = document.getElementById('compareBody');
        const compareCount = document.getElementById('compareCount');

        if (count > 0) {
            hint.innerHTML = `<i class="fas fa-check-circle me-1" style="color:#2d5016;"></i>
                <strong style="color:#2d5016;">${count} day${count > 1 ? 's' : ''} selected</strong>
                &nbsp;&mdash;&nbsp; click <strong>Print</strong> to print them`;
            hint.style.color = '#2d5016';
            clearBtn.style.display = 'flex';

            // Render comparison table
            const sorted = [...selectedBars].sort((a, b) => a - b);
            compareCount.textContent = count > 1 ? `${count} days compared` : '1 day selected';
            compareBody.innerHTML = sorted.map(i => {
                const totalStudents = chartPresent[i] + chartAbsent[i];
                const rate  = totalStudents > 0 ? ((chartPresent[i] / totalStudents) * 100).toFixed(1) : '0.0';
                const rateColor = rate >= 75 ? '#2e7d32' : rate >= 50 ? '#e65100' : '#c62828';
                const rateBg    = rate >= 75 ? 'rgba(46,125,50,0.1)' : rate >= 50 ? 'rgba(230,81,0,0.1)' : 'rgba(198,40,40,0.1)';
                return `<tr style="border-bottom:1px solid #f5f5f5;">
                    <td style="padding:10px 16px; font-weight:600; color:#333;">${chartLabels[i]}</td>
                    <td style="padding:10px 16px; text-align:center;">
                        <span style="background:rgba(226,234,177,0.7);color:#2d5016;font-weight:700;padding:3px 12px;border-radius:20px;">${chartPresent[i]}</span>
                    </td>
                    <td style="padding:10px 16px; text-align:center;">
                        <span style="background:rgba(239,83,80,0.12);color:#c62828;font-weight:700;padding:3px 12px;border-radius:20px;">${chartAbsent[i]}</span>
                    </td>
                    <td style="padding:10px 16px; text-align:center; color:#555; font-weight:600;">${totalStudents}</td>
                    <td style="padding:10px 16px; text-align:center;">
                        <span style="background:${rateBg};color:${rateColor};font-weight:700;padding:3px 12px;border-radius:20px;">${rate}%</span>
                    </td>
                </tr>`;
            }).join('');
            comparePanel.style.display = 'block';
        } else {
            hint.innerHTML = '<i class="fas fa-hand-pointer me-1"></i>Click any bar to select it for printing';
            hint.style.color = '#aaa';
            clearBtn.style.display = 'none';
            comparePanel.style.display = 'none';
        }
    }

    function clearBarSelection() {
        selectedBars.clear();
        updateBarHighlights();
    }

    function printChart() {
        const canvas  = document.getElementById('attendanceChart');
        const imgData = canvas.toDataURL('image/png');

        const labels  = chartLabels;
        const present = chartPresent;
        const absent  = chartAbsent;

        // Print selected bars, or all if nothing is selected
        const indices = selectedBars.size > 0
            ? [...selectedBars].sort((a, b) => a - b)
            : labels.map((_, i) => i);

        const isAll = indices.length === labels.length;
        const title = isAll
            ? '5-Day Weekday Attendance Trend'
            : `Attendance Trend — ${indices.map(i => labels[i]).join(', ')}`;

        let tableRows = '';
        indices.forEach(i => {
            tableRows += `<tr>
                <td>${labels[i]}</td>
                <td style="color:#2d5016; font-weight:700;">${present[i]}</td>
                <td style="color:#c62828; font-weight:700;">${absent[i]}</td>
                <td>${present[i]}</td>
            </tr>`;
        });

        const win = window.open('', '_blank');
        win.document.write(`<!DOCTYPE html>
<html>
<head>
    <title>${title} — GuardianLink</title>
    <style>
        * { font-family: Arial, sans-serif; margin: 0; padding: 0; box-sizing: border-box; }
        body { padding: 30px; color: #333; }
        .header { text-align: center; margin-bottom: 24px; border-bottom: 2px solid #E2EAB1; padding-bottom: 16px; }
        .header h1 { font-size: 22px; color: #2d5016; }
        .header p  { font-size: 13px; color: #888; margin-top: 4px; }
        .chart-img { width: 100%; max-width: 900px; display: block; margin: 0 auto 28px; border: 1px solid #eee; border-radius: 8px; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th { background: #E2EAB1; color: #2d5016; padding: 10px 14px; text-align: left; font-size: 12px; text-transform: uppercase; letter-spacing: 0.5px; }
        td { padding: 9px 14px; border-bottom: 1px solid #f0f0f0; font-size: 13px; }
        tr:last-child td { border-bottom: none; }
        .footer { margin-top: 28px; text-align: center; font-size: 11px; color: #bbb; }
        @media print { body { padding: 16px; } }
    </style>
</head>
<body>
    <div class="header">
        <h1>${title}</h1>
        <p>GuardianLink — ACNHS-SHS &nbsp;|&nbsp; Printed: ${new Date().toLocaleString()}</p>
    </div>
    <img src="${imgData}" class="chart-img" alt="Attendance Chart">
    <table>
        <thead><tr><th>Date</th><th>Present</th><th>Absent</th><th>Total Scans</th></tr></thead>
        <tbody>${tableRows}</tbody>
    </table>
    <div class="footer">GuardianLink Attendance System — ACNHS-SHS &nbsp;|&nbsp; Printed: ${new Date().toLocaleString()}</div>
    <script>window.onload = function() { window.print(); }<\/script>
</body>
</html>`);
        win.document.close();
    }
</script>

</div>
</div>


</body>
</html>
