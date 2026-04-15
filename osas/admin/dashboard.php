<?php
require_once '../config.php';
requireLogin('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bulk_update' && !empty($_POST['app_ids'])) {
    $newStatus = $_POST['bulk_status'] ?? 'Pending';
    if (!in_array($newStatus, ['Approved', 'Rejected', 'Pending'], true)) $newStatus = 'Pending';
    $stmt = $conn->prepare("UPDATE applications SET status=? WHERE id=?");
    $count = 0;
    foreach ((array) $_POST['app_ids'] as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $stmt->bind_param('si', $newStatus, $id);
            if ($stmt->execute()) $count++;
        }
    }
    $stmt->close();
    flash('success', $count . ' application(s) updated to ' . $newStatus . '.');
    redirect('admin/dashboard.php?page=applications');
}

$activePage = $_GET['page'] ?? 'dashboard';
$filter = $_GET['status'] ?? '';
if (!in_array($filter, ['Pending', 'Approved', 'Rejected'], true)) $filter = '';
$search = sanitize($_GET['q'] ?? '');

$stats = [];
$r = $conn->query("SELECT COUNT(*) c FROM applications"); $stats['total'] = (int) $r->fetch_assoc()['c'];
$r = $conn->query("SELECT COUNT(*) c FROM applications WHERE status='Pending'"); $stats['pending'] = (int) $r->fetch_assoc()['c'];
$r = $conn->query("SELECT COUNT(*) c FROM applications WHERE status='Approved'"); $stats['approved'] = (int) $r->fetch_assoc()['c'];
$r = $conn->query("SELECT COUNT(*) c FROM applications WHERE status='Rejected'"); $stats['rejected'] = (int) $r->fetch_assoc()['c'];
$r = $conn->query("SELECT COUNT(*) c FROM users WHERE role='student'"); $stats['students'] = (int) $r->fetch_assoc()['c'];
$r = $conn->query("SELECT COUNT(*) c FROM applications WHERE DATE(submitted_at)=CURDATE()"); $stats['today'] = (int) $r->fetch_assoc()['c'];

$where = [];
$params = [];
$types = '';
if ($filter !== '') { $where[] = 'a.status=?'; $params[] = $filter; $types .= 's'; }
if ($search !== '') {
    $like = '%' . $search . '%';
    $where[] = '(a.first_name LIKE ? OR a.last_name LIKE ? OR a.program LIKE ? OR u.email LIKE ? OR a.school_name LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like);
    $types .= 'sssss';
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$sql = "SELECT a.id,a.first_name,a.last_name,a.program,a.kcse_grade,a.intake,a.status,a.submitted_at,u.email,u.phone FROM applications a JOIN users u ON a.user_id=u.id $whereSql ORDER BY a.submitted_at DESC";
$stmt = $conn->prepare($sql);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$apps = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$recent = $conn->query("SELECT id,first_name,last_name,program,status,submitted_at FROM applications ORDER BY submitted_at DESC LIMIT 5")->fetch_all(MYSQLI_ASSOC);
$progStats = $conn->query("SELECT program,COUNT(*) cnt FROM applications GROUP BY program ORDER BY cnt DESC LIMIT 5")->fetch_all(MYSQLI_ASSOC);
$students = $conn->query("SELECT u.id,u.full_name,u.email,u.phone,u.created_at,a.status app_status,a.program FROM users u LEFT JOIN applications a ON a.user_id=u.id WHERE u.role='student' ORDER BY u.created_at DESC")->fetch_all(MYSQLI_ASSOC);
$gradeStats = $conn->query("SELECT kcse_grade,COUNT(*) cnt FROM applications GROUP BY kcse_grade ORDER BY cnt DESC")->fetch_all(MYSQLI_ASSOC);
$tableStatus = $conn->query("SHOW TABLE STATUS FROM osas_db");
$tables = $tableStatus ? $tableStatus->fetch_all(MYSQLI_ASSOC) : [];
$defaultIntake = appSetting('default_intake', 'September 2026');
$flash = getFlash();
$titles = ['dashboard' => 'Dashboard', 'applications' => 'Applications', 'students' => 'Students', 'reports' => 'Reports', 'settings' => 'Settings'];
function status_pill($status) { return $status === 'Approved' ? 'pill-approved' : ($status === 'Rejected' ? 'pill-rejected' : 'pill-pending'); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Admin Dashboard - OSAS | Kabarak University</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0;padding:0}body{font-family:'Poppins',sans-serif;background:#f0f4f8;color:#0d1b3e}a{text-decoration:none}.layout{display:flex;min-height:100vh}.sidebar{width:235px;background:linear-gradient(180deg,#0d1b3e 0%,#122b5c 100%);color:#fff;padding:22px 0}.brand{padding:0 20px 18px;border-bottom:1px solid rgba(255,255,255,.08);display:flex;gap:12px;align-items:center}.logo,.avatar,.top-avatar{width:40px;height:40px;border-radius:10px;background:linear-gradient(135deg,#c9a227,#f0d97a);color:#0d1b3e;display:flex;align-items:center;justify-content:center;font-weight:700}.brand-title{font-size:14px;font-weight:700}.brand-sub{font-size:10px;color:rgba(255,255,255,.6)}.nav{padding-top:12px}.nav a{display:flex;justify-content:space-between;align-items:center;padding:11px 20px;color:rgba(255,255,255,.78)}.nav a:hover,.nav a.active{background:rgba(255,255,255,.08);color:#fff}.count{background:rgba(255,255,255,.15);padding:2px 8px;border-radius:999px;font-size:11px}.sidebar-footer{margin-top:auto;padding:16px 20px 0;border-top:1px solid rgba(255,255,255,.08)}.user-card{display:flex;gap:10px;align-items:center;margin-bottom:12px}.role{font-size:11px;color:rgba(255,255,255,.55)}.signout{display:block;text-align:center;padding:10px 12px;border-radius:8px;background:rgba(255,255,255,.08);color:#fff}.main{flex:1;padding:24px}.topbar{display:flex;justify-content:space-between;align-items:center;margin-bottom:20px}.title{font-size:24px;font-weight:700}.subtitle,.muted{font-size:12px;color:#64748b}.flash-ok,.flash-er{padding:12px 16px;border-radius:10px;margin-bottom:16px;font-size:14px}.flash-ok{background:#f0fdf4;border:1px solid #86efac;color:#166534}.flash-er{background:#fff1f2;border:1px solid #fda4af;color:#9f1239}.stats{display:grid;grid-template-columns:repeat(6,1fr);gap:14px;margin-bottom:18px}.stat{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:18px}.val{font-size:24px;font-weight:700}.label{font-size:12px;color:#64748b}.grid{display:grid;grid-template-columns:1.2fr .8fr;gap:18px}.card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;margin-bottom:18px}.card-head{padding:14px 18px;border-bottom:1px solid #e2e8f0;font-weight:600;display:flex;justify-content:space-between;align-items:center}.card-body{padding:18px}.item,.quick{display:flex;justify-content:space-between;align-items:center;padding:12px 0;border-bottom:1px solid #f1f5f9}.item:last-child,.quick:last-child{border-bottom:none}.pill-pending,.pill-approved,.pill-rejected{display:inline-block;padding:4px 12px;border-radius:999px;font-size:11px;font-weight:700}.pill-pending{background:#fff7ed;color:#c2410c;border:1px solid #fed7aa}.pill-approved{background:#f0fdf4;color:#166534;border:1px solid #bbf7d0}.pill-rejected{background:#fff1f2;color:#9f1239;border:1px solid #fecdd3}.filter-bar{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:16px}.chip{padding:7px 14px;border-radius:999px;border:1px solid #cbd5e1;background:#fff;color:#334155;font-size:12px}.chip.active{background:#0d1b3e;color:#fff;border-color:#0d1b3e}.search-form{display:flex;gap:8px;margin-left:auto}.search-form input,.setting-input input,.setting-input select,.bulk-select{padding:8px 12px;border:1px solid #cbd5e1;border-radius:8px;font:inherit;font-size:12px}.button,.button-link{display:inline-flex;align-items:center;justify-content:center;padding:8px 14px;border-radius:8px;border:none;background:#0d1b3e;color:#fff;font:inherit;font-size:12px;cursor:pointer}.button.secondary,.button-link.secondary{background:#fff;color:#0d1b3e;border:1px solid #cbd5e1}.button.gold{background:#c9a227;color:#0d1b3e}.table-wrap{overflow:auto}table{width:100%;border-collapse:collapse}th,td{padding:12px 14px;border-bottom:1px solid #f1f5f9;text-align:left;font-size:12px}th{background:#f8fafc;color:#64748b;text-transform:uppercase;font-size:10px;letter-spacing:.06em}.bulk-bar{display:none;gap:8px;align-items:center;background:#0d1b3e;color:#fff;padding:12px 14px;border-radius:10px;margin-bottom:14px}.bulk-bar.show{display:flex}.setting-row{display:flex;justify-content:space-between;gap:18px;padding:18px 0;border-bottom:1px solid #f1f5f9}.setting-row:last-child{border-bottom:none}.setting-label{font-weight:600;margin-bottom:4px}.setting-desc{font-size:12px;color:#64748b;max-width:480px}.setting-input{min-width:260px}.bar{height:8px;background:#e2e8f0;border-radius:999px;overflow:hidden;margin-top:6px}.fill{height:100%;background:linear-gradient(90deg,#0d1b3e,#1e40af)}@media(max-width:1100px){.stats{grid-template-columns:repeat(3,1fr)}}@media(max-width:900px){.layout{display:block}.sidebar{width:100%}.main{padding:16px}.stats{grid-template-columns:repeat(2,1fr)}.grid{grid-template-columns:1fr}.search-form{margin-left:0;width:100%}.search-form input{flex:1}}
</style>
</head>
<body>
<div class="layout">
<aside class="sidebar">
<div class="brand"><div class="logo">KU</div><div><div class="brand-title">Kabarak University</div><div class="brand-sub">Admin Control Panel</div></div></div>
<nav class="nav">
<a class="<?= $activePage === 'dashboard' ? 'active' : '' ?>" href="<?= h(url('admin/dashboard.php')) ?>">Dashboard</a>
<a class="<?= $activePage === 'applications' ? 'active' : '' ?>" href="<?= h(url('admin/dashboard.php?page=applications')) ?>">Applications <span class="count"><?= $stats['pending'] ?></span></a>
<a class="<?= $activePage === 'students' ? 'active' : '' ?>" href="<?= h(url('admin/dashboard.php?page=students')) ?>">Students <span class="count"><?= $stats['students'] ?></span></a>
<a class="<?= $activePage === 'reports' ? 'active' : '' ?>" href="<?= h(url('admin/dashboard.php?page=reports')) ?>">Reports</a>
<a class="<?= $activePage === 'settings' ? 'active' : '' ?>" href="<?= h(url('admin/dashboard.php?page=settings')) ?>">Settings</a>
</nav>
<div class="sidebar-footer"><div class="user-card"><div class="avatar"><?= initials($_SESSION['full_name']) ?></div><div><div><?= h($_SESSION['full_name']) ?></div><div class="role">Administrator</div></div></div><a class="signout" href="<?= h(url('logout.php')) ?>">Sign Out</a></div>
</aside>
<main class="main">
<div class="topbar"><div><div class="title"><?= h($titles[$activePage] ?? 'Dashboard') ?></div><div class="subtitle">Kabarak University - Administration Panel</div></div><div style="display:flex;gap:12px;align-items:center;"><div class="muted"><?= date('d M Y') ?></div><div class="top-avatar"><?= initials($_SESSION['full_name']) ?></div></div></div>
<?php if ($flash): ?><div class="<?= $flash['type'] === 'success' ? 'flash-ok' : 'flash-er' ?>"><?= h($flash['message']) ?></div><?php endif; ?>
<?php if ($activePage === 'dashboard'): ?>
<div class="stats">
<div class="stat"><div class="val"><?= $stats['total'] ?></div><div class="label">Total Applications</div></div>
<div class="stat"><div class="val"><?= $stats['pending'] ?></div><div class="label">Pending Review</div></div>
<div class="stat"><div class="val"><?= $stats['approved'] ?></div><div class="label">Approved</div></div>
<div class="stat"><div class="val"><?= $stats['rejected'] ?></div><div class="label">Rejected</div></div>
<div class="stat"><div class="val"><?= $stats['students'] ?></div><div class="label">Registered Students</div></div>
<div class="stat"><div class="val"><?= $stats['today'] ?></div><div class="label">Today's Applications</div></div>
</div>
<div class="grid">
<div>
<div class="card"><div class="card-head">Recent Applications <a class="muted" href="<?= h(url('admin/dashboard.php?page=applications')) ?>">View all</a></div><div class="card-body">
<?php if (!$recent): ?><div class="muted">No applications yet.</div><?php else: foreach ($recent as $item): ?>
<div class="item"><div><div style="font-weight:600;"><?= h($item['first_name'] . ' ' . $item['last_name']) ?></div><div class="muted"><?= h($item['program']) ?></div></div><div style="text-align:right;"><div class="<?= status_pill($item['status']) ?>"><?= h($item['status']) ?></div><div class="muted" style="margin-top:4px;"><?= date('d M Y', strtotime($item['submitted_at'])) ?></div></div></div>
<?php endforeach; endif; ?>
</div></div>
</div>
<div>
<div class="card"><div class="card-head">Top Programmes</div><div class="card-body">
<?php if (!$progStats): ?><div class="muted">No data yet.</div><?php else: foreach ($progStats as $prog): ?>
<div style="margin-bottom:14px;"><div style="display:flex;justify-content:space-between;gap:12px;"><span style="font-size:12px;"><?= h($prog['program']) ?></span><span style="font-size:12px;font-weight:600;"><?= (int) $prog['cnt'] ?></span></div><div class="bar"><div class="fill" style="width:<?= $stats['total'] > 0 ? min(100, round($prog['cnt'] / $stats['total'] * 100)) : 0 ?>%;"></div></div></div>
<?php endforeach; endif; ?>
</div></div>
<div class="card"><div class="card-head">Quick Actions</div><div class="card-body">
<a class="quick" href="<?= h(url('admin/dashboard.php?page=applications&status=Pending')) ?>"><span>Review pending applications</span><span><?= $stats['pending'] ?></span></a>
<a class="quick" href="<?= h(url('admin/dashboard.php?page=students')) ?>"><span>View registered students</span><span><?= $stats['students'] ?></span></a>
<a class="quick" href="<?= h(url('admin/dashboard.php?page=settings')) ?>"><span>Update system settings</span><span>Open</span></a>
</div></div>
</div>
</div>
<?php elseif ($activePage === 'applications'): ?>
<div class="card"><div class="card-head"><span>All Applications</span><span class="muted"><?= count($apps) ?> result(s)</span></div><div class="card-body">
<form method="GET" action="<?= h(url('admin/dashboard.php')) ?>">
<input type="hidden" name="page" value="applications">
<div class="filter-bar">
<a class="chip <?= $filter === '' ? 'active' : '' ?>" href="<?= h(url('admin/dashboard.php?page=applications')) ?>">All</a>
<a class="chip <?= $filter === 'Pending' ? 'active' : '' ?>" href="<?= h(url('admin/dashboard.php?page=applications&status=Pending')) ?>">Pending</a>
<a class="chip <?= $filter === 'Approved' ? 'active' : '' ?>" href="<?= h(url('admin/dashboard.php?page=applications&status=Approved')) ?>">Approved</a>
<a class="chip <?= $filter === 'Rejected' ? 'active' : '' ?>" href="<?= h(url('admin/dashboard.php?page=applications&status=Rejected')) ?>">Rejected</a>
<div class="search-form">
<?php if ($filter !== ''): ?><input type="hidden" name="status" value="<?= h($filter) ?>"><?php endif; ?>
<input type="text" name="q" value="<?= h($search) ?>" placeholder="Search applicant, programme, email">
<button type="submit" class="button">Search</button>
<?php if ($search !== ''): ?><a class="button-link secondary" href="<?= h(url('admin/dashboard.php?page=applications' . ($filter !== '' ? '&status=' . urlencode($filter) : ''))) ?>">Clear</a><?php endif; ?>
</div></div></form>
<form method="POST">
<input type="hidden" name="action" value="bulk_update">
<div class="bulk-bar" id="bulkBar"><span><strong id="bulkCount">0</strong> selected</span><select class="bulk-select" name="bulk_status"><option value="Approved">Approve</option><option value="Rejected">Reject</option><option value="Pending">Set Pending</option></select><button type="submit" class="button gold" onclick="return confirm('Apply this status to all selected applications?')">Apply</button><button type="button" class="button secondary" onclick="clearSelection()">Cancel</button></div>
<?php if (!$apps): ?><div class="muted">No applications found for the current filters.</div><?php else: ?>
<div class="table-wrap"><table><thead><tr><th><input type="checkbox" id="selectAll" onchange="toggleAll(this)"></th><th>#</th><th>Applicant</th><th>Programme</th><th>Grade</th><th>Intake</th><th>Submitted</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach ($apps as $app): ?>
<tr><td><input type="checkbox" class="row-chk" name="app_ids[]" value="<?= (int) $app['id'] ?>" onchange="updateBulkBar()"></td><td>#<?= (int) $app['id'] ?></td><td><div style="font-weight:600;"><?= h($app['first_name'] . ' ' . $app['last_name']) ?></div><div class="muted"><?= h($app['email']) ?></div></td><td><?= h($app['program']) ?></td><td><?= h($app['kcse_grade']) ?></td><td><?= h($app['intake']) ?></td><td><?= date('d M Y', strtotime($app['submitted_at'])) ?></td><td><span class="<?= status_pill($app['status']) ?>"><?= h($app['status']) ?></span></td><td><a class="button-link secondary" href="<?= h(url('admin/view.php?id=' . (int) $app['id'])) ?>">Review</a></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
</form></div></div>
<?php elseif ($activePage === 'students'): ?>
<div class="card"><div class="card-head"><span>Registered Students</span><span class="muted"><?= count($students) ?> student(s)</span></div><div class="card-body">
<div class="table-wrap"><table><thead><tr><th>#</th><th>Student</th><th>Phone</th><th>Programme</th><th>Application Status</th><th>Registered</th></tr></thead><tbody>
<?php foreach ($students as $student): ?>
<tr><td><?= (int) $student['id'] ?></td><td><div style="font-weight:600;"><?= h($student['full_name']) ?></div><div class="muted"><?= h($student['email']) ?></div></td><td><?= h($student['phone']) ?></td><td><?= h($student['program'] ?: 'No application') ?></td><td><?php if ($student['app_status']): ?><span class="<?= status_pill($student['app_status']) ?>"><?= h($student['app_status']) ?></span><?php else: ?><span class="muted">-</span><?php endif; ?></td><td><?= date('d M Y', strtotime($student['created_at'])) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div></div></div>
<?php elseif ($activePage === 'reports'): ?>
<div class="grid">
<div><div class="card"><div class="card-head">Application Summary</div><div class="card-body"><div class="stats" style="grid-template-columns:repeat(2,1fr);margin-bottom:0;"><div class="stat"><div class="val"><?= $stats['approved'] ?></div><div class="label">Approved</div></div><div class="stat"><div class="val"><?= $stats['pending'] ?></div><div class="label">Pending</div></div><div class="stat"><div class="val"><?= $stats['rejected'] ?></div><div class="label">Rejected</div></div><div class="stat"><div class="val"><?= $stats['total'] ?></div><div class="label">Total</div></div></div><?php if ($stats['total'] > 0): ?><div style="margin-top:16px;"><div class="muted">Approval Rate</div><div class="bar"><div class="fill" style="width:<?= round($stats['approved'] / $stats['total'] * 100) ?>%;"></div></div><div style="margin-top:6px;font-weight:600;"><?= round($stats['approved'] / $stats['total'] * 100) ?>%</div></div><?php endif; ?></div></div></div>
<div><div class="card"><div class="card-head">Top Programmes</div><div class="card-body"><?php foreach ($progStats as $prog): ?><div style="margin-bottom:14px;"><div style="display:flex;justify-content:space-between;gap:12px;"><span style="font-size:12px;"><?= h($prog['program']) ?></span><span style="font-size:12px;font-weight:600;"><?= (int) $prog['cnt'] ?> apps</span></div><div class="bar"><div class="fill" style="width:<?= $stats['total'] > 0 ? min(100, round($prog['cnt'] / $stats['total'] * 100)) : 0 ?>%;"></div></div></div><?php endforeach; ?></div></div></div>
</div>
<div class="card"><div class="card-head">Applications by KCSE Grade</div><div class="card-body" style="display:flex;gap:10px;flex-wrap:wrap;"><?php foreach ($gradeStats as $grade): ?><div class="stat" style="min-width:90px;"><div class="val"><?= h($grade['kcse_grade']) ?></div><div class="label"><?= (int) $grade['cnt'] ?> student(s)</div></div><?php endforeach; ?></div></div>
<?php elseif ($activePage === 'settings'): ?>
<div class="card"><div class="card-head">System Settings</div><div class="card-body">
<form method="POST" action="<?= h(url('admin/settings_save.php')) ?>">
<div class="setting-row"><div><div class="setting-label">Administrator Password</div><div class="setting-desc">Change the password for the current admin account.</div></div><div class="setting-input"><input type="password" name="new_password" placeholder="New password"><input type="password" name="confirm_password" placeholder="Confirm new password" style="margin-top:8px;"><button type="submit" name="action" value="change_password" class="button" style="margin-top:8px;">Update Password</button></div></div>
<div class="setting-row"><div><div class="setting-label">Default Intake Period</div><div class="setting-desc">This value appears as the default intake on the student application form.</div></div><div class="setting-input"><select name="default_intake"><?php foreach (['September 2026', 'January 2027', 'May 2027'] as $option): ?><option value="<?= h($option) ?>" <?= $defaultIntake === $option ? 'selected' : '' ?>><?= h($option) ?></option><?php endforeach; ?></select><button type="submit" name="action" value="save_intake" class="button" style="margin-top:8px;">Save Intake</button></div></div>
<div class="setting-row"><div><div class="setting-label">Admin Email</div><div class="setting-desc">Update the email address used by the current admin account.</div></div><div class="setting-input"><input type="email" name="admin_email" value="<?= h($_SESSION['email'] ?? 'admin@osas.ac.ke') ?>"><button type="submit" name="action" value="update_email" class="button" style="margin-top:8px;">Update Email</button></div></div>
</form></div></div>
<div class="card"><div class="card-head">Database Info</div><div class="card-body"><div class="table-wrap"><table><thead><tr><th>Table</th><th>Rows</th><th>Engine</th></tr></thead><tbody><?php foreach ($tables as $table): ?><tr><td><?= h($table['Name']) ?></td><td><?= number_format((int) $table['Rows']) ?></td><td><?= h($table['Engine']) ?></td></tr><?php endforeach; ?></tbody></table></div></div></div>
<?php endif; ?>
</main>
</div>
<script>
function toggleAll(source){document.querySelectorAll('.row-chk').forEach(cb=>cb.checked=source.checked);updateBulkBar();}
function updateBulkBar(){const checked=document.querySelectorAll('.row-chk:checked').length;const bar=document.getElementById('bulkBar');if(!bar)return;document.getElementById('bulkCount').textContent=checked;if(checked>0)bar.classList.add('show');else bar.classList.remove('show');}
function clearSelection(){document.querySelectorAll('.row-chk').forEach(cb=>cb.checked=false);const selectAll=document.getElementById('selectAll');if(selectAll)selectAll.checked=false;updateBulkBar();}
</script>
</body>
</html>
