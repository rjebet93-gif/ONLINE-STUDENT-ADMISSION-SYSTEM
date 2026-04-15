<?php
require_once '../config.php';
requireLogin('admin');

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) redirect('admin/dashboard.php?page=applications');

$stmt = $conn->prepare("
    SELECT a.*, u.full_name, u.email, u.phone
    FROM applications a
    JOIN users u ON a.user_id = u.id
    WHERE a.id = ?
");
$stmt->bind_param('i', $id);
$stmt->execute();
$app = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$app) {
    flash('error', 'Application not found.');
    redirect('admin/dashboard.php?page=applications');
}

$ds = $conn->prepare("SELECT * FROM documents WHERE application_id = ? ORDER BY uploaded_at DESC");
$ds->bind_param('i', $id);
$ds->execute();
$docs = $ds->get_result()->fetch_all(MYSQLI_ASSOC);
$ds->close();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newStatus = $_POST['new_status'] ?? 'Pending';
    if (!in_array($newStatus, ['Approved', 'Rejected', 'Pending'], true)) {
        $newStatus = 'Pending';
    }
    $comment = sanitize($_POST['admin_comment'] ?? '');

    $upd = $conn->prepare("UPDATE applications SET status = ?, admin_comment = ? WHERE id = ?");
    $upd->bind_param('ssi', $newStatus, $comment, $id);
    if ($upd->execute()) {
        flash('success', 'Application status updated to ' . $newStatus . '.');
    } else {
        flash('error', 'Update failed.');
    }
    $upd->close();
    redirect('admin/view.php?id=' . $id);
}

$flash = getFlash();
$pillClass = $app['status'] === 'Approved' ? 'badge-approved' : ($app['status'] === 'Rejected' ? 'badge-rejected' : 'badge-pending');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Application #<?= $id ?> - OSAS Admin</title>
    <link rel="stylesheet" href="<?= h(url('css/style.css')) ?>">
</head>
<body>
<header class="topbar">
    <a href="<?= h(url('admin/dashboard.php?page=applications')) ?>" class="topbar-brand">
        <div class="topbar-logo">KU</div>
        <div>
            <div class="topbar-title">OSAS Admin</div>
            <div class="topbar-subtitle">Kabarak University</div>
        </div>
    </a>
    <nav class="topbar-nav">
        <div class="topbar-user">
            <div class="topbar-avatar"><?= initials($_SESSION['full_name']) ?></div>
            Administrator
        </div>
        <a href="<?= h(url('admin/dashboard.php?page=applications')) ?>">Dashboard</a>
        <a href="<?= h(url('logout.php')) ?>" class="btn-logout">Sign Out</a>
    </nav>
</header>

<main class="main" style="max-width:1100px;">
    <?php if ($flash): ?>
        <div class="alert alert-<?= h($flash['type']) ?>"><?= h($flash['message']) ?></div>
    <?php endif; ?>

    <div class="page-header" style="display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;flex-wrap:wrap;">
        <div>
            <div class="breadcrumb"><a href="<?= h(url('admin/dashboard.php?page=applications')) ?>">Applications</a> &rsaquo; Application #<?= $id ?></div>
            <h2>Application #<?= $id ?> - <?= h($app['first_name'] . ' ' . $app['last_name']) ?></h2>
            <p>Submitted: <?= date('d M Y, g:i A', strtotime($app['submitted_at'])) ?></p>
        </div>
        <div><span class="badge <?= $pillClass ?>" style="font-size:.9rem;padding:6px 18px;"><?= h($app['status']) ?></span></div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 320px;gap:1.5rem;align-items:start;">
        <div>
            <div class="card" style="margin-bottom:1.2rem;">
                <div class="card-header"><h3>Personal Information</h3></div>
                <div class="card-body">
                    <div class="detail-grid">
                        <div class="detail-item"><div class="detail-label">Full Name</div><div class="detail-value"><?= h($app['first_name'] . ' ' . $app['last_name']) ?></div></div>
                        <div class="detail-item"><div class="detail-label">Date of Birth</div><div class="detail-value"><?= date('d M Y', strtotime($app['dob'])) ?></div></div>
                        <div class="detail-item"><div class="detail-label">Gender</div><div class="detail-value"><?= h($app['gender']) ?></div></div>
                        <div class="detail-item"><div class="detail-label">Nationality</div><div class="detail-value"><?= h($app['nationality']) ?></div></div>
                        <div class="detail-item"><div class="detail-label">ID / BC Number</div><div class="detail-value"><?= h($app['id_number'] ?: '-') ?></div></div>
                        <div class="detail-item"><div class="detail-label">Address</div><div class="detail-value"><?= h($app['address'] ?: '-') ?></div></div>
                        <div class="detail-item"><div class="detail-label">Email</div><div class="detail-value"><?= h($app['email']) ?></div></div>
                        <div class="detail-item"><div class="detail-label">Phone</div><div class="detail-value"><?= h($app['phone']) ?></div></div>
                    </div>
                </div>
            </div>

            <div class="card" style="margin-bottom:1.2rem;">
                <div class="card-header"><h3>Academic and Programme</h3></div>
                <div class="card-body">
                    <div class="detail-grid">
                        <div class="detail-item"><div class="detail-label">Secondary School</div><div class="detail-value"><?= h($app['school_name']) ?></div></div>
                        <div class="detail-item"><div class="detail-label">KCSE Year</div><div class="detail-value"><?= h($app['kcse_year']) ?></div></div>
                        <div class="detail-item"><div class="detail-label">KCSE Grade</div><div class="detail-value"><strong style="font-size:1.3rem;color:var(--primary);"><?= h($app['kcse_grade']) ?></strong></div></div>
                        <div class="detail-item"><div class="detail-label">Programme</div><div class="detail-value"><?= h($app['program']) ?></div></div>
                        <div class="detail-item"><div class="detail-label">Intake</div><div class="detail-value"><?= h($app['intake']) ?></div></div>
                    </div>
                </div>
            </div>

            <div class="card" style="margin-bottom:1.2rem;">
                <div class="card-header"><h3>Guardian</h3></div>
                <div class="card-body">
                    <div class="detail-grid">
                        <div class="detail-item"><div class="detail-label">Name</div><div class="detail-value"><?= h($app['guardian_name'] ?: '-') ?></div></div>
                        <div class="detail-item"><div class="detail-label">Phone</div><div class="detail-value"><?= h($app['guardian_phone'] ?: '-') ?></div></div>
                        <div class="detail-item"><div class="detail-label">Relationship</div><div class="detail-value"><?= h($app['guardian_rel'] ?: '-') ?></div></div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h3>Documents</h3></div>
                <div class="card-body">
                    <?php if ($docs): ?>
                        <?php foreach ($docs as $doc): ?>
                            <div style="display:flex;align-items:center;gap:10px;padding:10px;background:var(--bg);border-radius:8px;margin-bottom:8px;">
                                <div>
                                    <div style="font-weight:600;font-size:.88rem;"><?= h($doc['doc_type']) ?></div>
                                    <div style="font-size:.78rem;color:var(--muted);"><?= h($doc['file_name']) ?></div>
                                </div>
                                <a href="<?= h(uploadUrl($doc['file_path'])) ?>" target="_blank" class="btn btn-outline btn-sm" style="margin-left:auto;">View</a>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p style="color:var(--muted);font-size:.88rem;">No documents uploaded.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div>
            <div class="card" style="position:sticky;top:80px;">
                <div class="card-header" style="background:linear-gradient(135deg,var(--primary),var(--primary-light));color:white;">
                    <h3 style="color:white;">Decision Panel</h3>
                </div>
                <div class="card-body">
                    <form method="POST" action="">
                        <div class="form-group">
                            <label>Current Status</label>
                            <div style="margin-bottom:1rem;">
                                <span class="badge <?= $pillClass ?>" style="font-size:1rem;padding:8px 20px;"><?= h($app['status']) ?></span>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Comment to Applicant</label>
                            <textarea name="admin_comment" rows="4" placeholder="Optional note for the applicant"><?= h($app['admin_comment']) ?></textarea>
                        </div>

                        <div style="display:flex;flex-direction:column;gap:8px;">
                            <button type="submit" name="new_status" value="Approved" class="btn btn-success">Approve Application</button>
                            <button type="submit" name="new_status" value="Pending" class="btn btn-outline">Move to Pending</button>
                            <button type="submit" name="new_status" value="Rejected" class="btn btn-danger">Reject Application</button>
                        </div>
                    </form>

                    <div class="divider"></div>
                    <a href="<?= h(url('admin/dashboard.php?page=applications')) ?>" class="btn btn-outline btn-block" style="font-size:.85rem;">Back to Applications</a>
                </div>
            </div>
        </div>
    </div>
</main>

<script>
document.querySelectorAll('.btn-danger').forEach(btn => {
    btn.addEventListener('click', function(e) {
        if (!confirm('Are you sure you want to reject this application?')) e.preventDefault();
    });
});
</script>
</body>
</html>
