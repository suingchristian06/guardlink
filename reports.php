<?php
require_once 'db_config.php';
require_once 'auth.php';

requireLogin(false);
requireNotGuard();

$action = $_GET['action'] ?? '';

$from = $_GET['from'] ?? date('Y-m-d');
$to = $_GET['to'] ?? date('Y-m-d');
$year_level = $_GET['year_level'] ?? '';
$section = $_GET['section'] ?? '';

$from_safe = mysqli_real_escape_string($connection, $from);
$to_safe = mysqli_real_escape_string($connection, $to);
$year_safe = mysqli_real_escape_string($connection, $year_level);
$section_safe = mysqli_real_escape_string($connection, $section);

$where = "a.attendance_date BETWEEN '{$from_safe}' AND '{$to_safe}'";
if ($year_level !== '') {
    $where .= " AND s.year_level = '{$year_safe}'";
}
if ($section !== '') {
    $where .= " AND s.section = '{$section_safe}'";
}

$sql = "
    SELECT a.attendance_date, a.time_in, a.time_out, a.status, s.lrn, s.name, s.year_level, s.section, s.guardian_name, s.contact_number
    FROM attendance a
    JOIN students s ON s.id = a.student_id
    WHERE {$where}
    ORDER BY a.attendance_date DESC, a.id DESC
";

$summary = [
    'total' => 0,
    'present' => 0,
    'late' => 0
];

$summary_sql = "
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) AS present,
        SUM(CASE WHEN a.status = 'Late' THEN 1 ELSE 0 END) AS late
    FROM attendance a
    JOIN students s ON s.id = a.student_id
    WHERE {$where}
";

$summary_res = mysqli_query($connection, $summary_sql);
if ($summary_res && mysqli_num_rows($summary_res) > 0) {
    $summary_row = mysqli_fetch_assoc($summary_res);
    $summary['total'] = (int)($summary_row['total'] ?? 0);
    $summary['present'] = (int)($summary_row['present'] ?? 0);
    $summary['late'] = (int)($summary_row['late'] ?? 0);
}

$breakdown = [];
$breakdown_sql = "
    SELECT
        s.section AS section,
        COUNT(*) AS total,
        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) AS present,
        SUM(CASE WHEN a.status = 'Late' THEN 1 ELSE 0 END) AS late
    FROM attendance a
    JOIN students s ON s.id = a.student_id
    WHERE {$where}
    GROUP BY s.section
    ORDER BY s.section ASC
";

$breakdown_res = mysqli_query($connection, $breakdown_sql);
if ($breakdown_res) {
    while ($row = mysqli_fetch_assoc($breakdown_res)) {
        $breakdown[] = $row;
    }
}

if ($action === 'export') {
    requireLogin(false);
requireNotGuard();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="guardianlink_attendance_' . $from_safe . '_to_' . $to_safe . '.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'LRN', 'Name', 'Year Level', 'Section', 'Time In', 'Time Out', 'Status', 'Guardian', 'Contact Number']);

    $res = mysqli_query($connection, $sql);
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            fputcsv($out, [
                $row['attendance_date'],
                $row['lrn'],
                $row['name'],
                $row['year_level'],
                $row['section'],
                $row['time_in'],
                $row['time_out'],
                $row['status'],
                $row['guardian_name'],
                $row['contact_number']
            ]);
        }
    }
    fclose($out);
    exit();
}

include_once 'header.php';

$rows = [];
$res = mysqli_query($connection, $sql);
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $rows[] = $row;
    }
}

?>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0" style="color: var(--primary-dark); font-weight: 800;">Attendance Reports</h5>
            <div class="d-flex gap-2">
                <button onclick="window.print()" class="btn btn-sm btn-outline-secondary" style="border-radius: 10px; font-weight: 700;">
                    <i class="fas fa-print"></i> Print
                </button>
                <a href="reports.php?action=export&from=<?php echo urlencode($from); ?>&to=<?php echo urlencode($to); ?>&year_level=<?php echo urlencode($year_level); ?>&section=<?php echo urlencode($section); ?>" class="btn btn-sm" style="background: var(--jasmine-green); color: var(--primary-dark); font-weight: 700; border-radius: 10px;">
                    <i class="fas fa-file-csv"></i> Export CSV
                </a>
            </div>
        </div>

        <div class="row g-3 mb-3 no-print">
            <div class="col-md-4">
                <div class="card border-0" style="background: rgba(226, 234, 177, 0.35); border-radius: 14px;">
                    <div class="card-body">
                        <div class="text-muted fw-semibold" style="font-size: 12px; letter-spacing: 0.5px;">TOTAL RECORDS</div>
                        <div class="display-6 fw-bold" style="color: var(--primary-dark); margin-top: 6px;"><?php echo (int)$summary['total']; ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border-0" style="background: rgba(226, 234, 177, 0.35); border-radius: 14px;">
                    <div class="card-body">
                        <div class="text-muted fw-semibold" style="font-size: 12px; letter-spacing: 0.5px;">PRESENT</div>
                        <div class="display-6 fw-bold" style="color: var(--primary-dark); margin-top: 6px;"><?php echo (int)$summary['present']; ?></div>
                    </div>
                </div>
            </div>

        </div>

        <form method="GET" class="row g-3 align-items-end">
            <div class="col-sm-6 col-md-3">
                <label class="form-label fw-semibold">From</label>
                <input type="date" name="from" class="form-control" value="<?php echo htmlspecialchars($from); ?>" required>
            </div>
            <div class="col-sm-6 col-md-3">
                <label class="form-label fw-semibold">To</label>
                <input type="date" name="to" class="form-control" value="<?php echo htmlspecialchars($to); ?>" required>
            </div>
            <div class="col-sm-6 col-md-3">
                <label class="form-label fw-semibold">Year Level</label>
                <select name="year_level" id="rptYearLevel" class="form-select" onchange="updateReportSections()">
                    <option value="" <?php echo $year_level === '' ? 'selected' : ''; ?>>All</option>
                    <option value="Grade 11" <?php echo $year_level === 'Grade 11' ? 'selected' : ''; ?>>Grade 11</option>
                    <option value="Grade 12" <?php echo $year_level === 'Grade 12' ? 'selected' : ''; ?>>Grade 12</option>
                </select>
            </div>
            <div class="col-sm-6 col-md-3">
                <label class="form-label fw-semibold">Section</label>
                <select name="section" id="rptSection" class="form-select">
                    <option value="">All</option>
                </select>
            </div>
            <div class="col-12">
                <button type="submit" class="btn btn-sm btn-outline-secondary" style="border-radius: 10px; font-weight: 700;">
                    <i class="fas fa-filter"></i> Apply Filter
                </button>
                <a href="reports.php" class="btn btn-sm btn-outline-secondary" style="border-radius: 10px; font-weight: 700;">
                    Reset
                </a>
            </div>
        </form>

        <hr class="my-4">

        <div class="row g-3 mb-4">
            <div class="col-12">
                <h6 class="mb-2" style="color: var(--primary-dark); font-weight: 800;">Per-Section Breakdown</h6>
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead>
                            <tr class="text-muted" style="font-size: 12px; letter-spacing: 0.4px;">
                                <th>Section</th>
                                <th>Total</th>
                                <th>Present</th>

                                <th>Rate</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($breakdown) === 0): ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted" style="padding: 16px;">No breakdown available for the selected filter.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($breakdown as $b): ?>
                                    <?php
                                    $rate = $b['total'] > 0 ? round(($b['present'] / $b['total']) * 100) : 0;
                                    ?>
                                    <tr>
                                        <td class="fw-semibold"><?php echo htmlspecialchars($b['section'] ?? ''); ?></td>
                                        <td><?php echo (int)($b['total'] ?? 0); ?></td>
                                        <td style="color:#2e7d32; font-weight:600;"><?php echo (int)($b['present'] ?? 0); ?></td>

                                        <td>
                                            <div style="display:flex; align-items:center; gap:8px;">
                                                <div style="flex:1; background:#f0f0f0; border-radius:4px; height:6px; overflow:hidden;">
                                                    <div style="width:<?php echo $rate; ?>%; background: var(--jasmine-green); height:100%;"></div>
                                                </div>
                                                <span style="font-size:12px; font-weight:700; color:var(--primary-dark); min-width:36px;"><?php echo $rate; ?>%</span>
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

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr class="text-muted" style="font-size: 12px; letter-spacing: 0.4px;">
                        <th>Date</th>
                        <th>Student</th>
                        <th>LRN</th>
                        <th>Year</th>
                        <th>Section</th>
                        <th>Time In</th>
                        <th>Time Out</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($rows) === 0): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted" style="padding: 24px;">No records found for the selected filter.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="fw-semibold"><?php echo htmlspecialchars($r['attendance_date']); ?></td>
                                <td><?php echo htmlspecialchars($r['name']); ?></td>
                                <td><?php echo htmlspecialchars($r['lrn']); ?></td>
                                <td><?php echo htmlspecialchars($r['year_level']); ?></td>
                                <td><?php echo htmlspecialchars($r['section']); ?></td>
                                <td><?php echo $r['time_in']  ? htmlspecialchars(date('h:i A', strtotime($r['time_in'])))  : '—'; ?></td>
                                <td><?php echo $r['time_out'] ? htmlspecialchars(date('h:i A', strtotime($r['time_out']))) : '—'; ?></td>
                                <td>
                                    <?php
                                    $s = $r['status'] ?? '';
                                    $sc = ($s === 'Present' || $s === 'Late') ? 'rpt-present' : 'rpt-other';
                                    ?>
                                    <span class="rpt-badge <?php echo $sc; ?>"><?php echo htmlspecialchars($s); ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

</div>
</div>

<style>
    .rpt-badge { display: inline-block; padding: 3px 10px; border-radius: 6px; font-size: 11px; font-weight: 700; text-transform: uppercase; }
    .rpt-present { background: rgba(76,175,80,0.15); color: #2e7d32; }
    .rpt-late    { background: rgba(255,152,0,0.18);  color: #e65100; }
    .rpt-other   { background: rgba(0,0,0,0.06);      color: #666; }
    @media print {
        .sidebar, .top-navbar, .card > .card-body > .d-flex:first-child button,
        .card > .card-body > .d-flex:first-child a,
        .no-print, form, hr { display: none !important; }
        body, .main-content { margin: 0 !important; padding: 0 !important; }
        .card { box-shadow: none !important; border: none !important; }
    }
</style>
<script>
    // Same section map as the registration form
    const reportSectionMap = {
        'ABM':   ['ABM-A','ABM-B','ABM-C'],
        'STEM':  ['STEM-A','STEM-B','STEM-C','STEM-D'],
        'HUMSS': ['HUMSS-A','HUMSS-B','HUMSS-C'],
        'TVL':   ['TVL-A','TVL-B','TVL-C']
    };
    const allSections = Object.values(reportSectionMap).flat();

    // Currently selected section from PHP (to restore after JS population)
    const preSelectedSection = <?php echo json_encode($section); ?>;

    function updateReportSections() {
        const secSel = document.getElementById('rptSection');
        secSel.innerHTML = '<option value="">All</option>';
        allSections.forEach(s => {
            const opt = document.createElement('option');
            opt.value = s;
            opt.textContent = s;
            if (s === preSelectedSection) opt.selected = true;
            secSel.appendChild(opt);
        });
    }

    document.addEventListener('DOMContentLoaded', function() {
        const el = document.getElementById('pageTitle');
        if (el) el.textContent = 'Reports';

        // Populate sections on page load (restores filter after form submit)
        updateReportSections();
    });
</script>

</body>
</html>
