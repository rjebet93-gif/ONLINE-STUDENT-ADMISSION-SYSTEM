<?php
require_once 'config.php';
requireLogin('student');

$userId = $_SESSION['user_id'];
$stmt = $conn->prepare("
    SELECT a.*, u.full_name, u.email, u.phone
    FROM applications a
    JOIN users u ON a.user_id = u.id
    WHERE a.user_id = ?
    ORDER BY a.submitted_at DESC
    LIMIT 1
");
$stmt->bind_param('i', $userId);
$stmt->execute();
$app = $stmt->get_result()->fetch_assoc();
$stmt->close();

$docs = [];
if ($app) {
    $ds = $conn->prepare("SELECT * FROM documents WHERE application_id = ? ORDER BY uploaded_at DESC");
    $ds->bind_param('i', $app['id']);
    $ds->execute();
    $docs = $ds->get_result()->fetch_all(MYSQLI_ASSOC);
    $ds->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $app) {
    $action = $_POST['action'] ?? '';
    $appId = (int) $app['id'];

    if ($action === 'upload_doc') {
        $docType = sanitize($_POST['doc_type'] ?? '');
        $docId = (int) ($_POST['doc_id'] ?? 0);
        $isPhoto = $docType === 'Passport Photo';
        $file = $_FILES['doc_file'] ?? null;

        if (!$file) {
            flash('error', 'Please select a file.');
        } else {
            $error = validateUploadedFile($file, allowedUploadMap($isPhoto));
            if ($error) {
                flash('error', $docType . ': ' . $error);
            } else {
                [$savedName, $saveError] = saveUploadedFile($file, 'doc');
                if ($saveError) {
                    flash('error', $docType . ': ' . $saveError);
                } else {
                    if ($docId > 0) {
                        $owned = $conn->prepare("SELECT id, file_path FROM documents WHERE id = ? AND application_id = ?");
                        $owned->bind_param('ii', $docId, $appId);
                        $owned->execute();
                        $existingDoc = $owned->get_result()->fetch_assoc();
                        $owned->close();

                        if ($existingDoc) {
                            $update = $conn->prepare("UPDATE documents SET file_name = ?, file_path = ?, uploaded_at = NOW() WHERE id = ? AND application_id = ?");
                            $update->bind_param('ssii', $file['name'], $savedName, $docId, $appId);
                            if ($update->execute()) {
                                deleteUploadedFile($existingDoc['file_path']);
                                flash('success', $docType . ' updated successfully.');
                            } else {
                                deleteUploadedFile($savedName);
                                flash('error', 'Could not update the document.');
                            }
                            $update->close();
                        } else {
                            deleteUploadedFile($savedName);
                            flash('error', 'Document not found.');
                        }
                    } else {
                        $insert = $conn->prepare("INSERT INTO documents (application_id, doc_type, file_name, file_path) VALUES (?,?,?,?)");
                        $insert->bind_param('isss', $appId, $docType, $file['name'], $savedName);
                        if ($insert->execute()) {
                            flash('success', $docType . ' uploaded successfully.');
                        } else {
                            deleteUploadedFile($savedName);
                            flash('error', 'Could not save the document.');
                        }
                        $insert->close();
                    }
                }
            }
        }

        redirect('status.php');
    }

    if ($action === 'delete_doc') {
        $docId = (int) ($_POST['doc_id'] ?? 0);
        $owned = $conn->prepare("SELECT id, file_path FROM documents WHERE id = ? AND application_id = ?");
        $owned->bind_param('ii', $docId, $appId);
        $owned->execute();
        $existingDoc = $owned->get_result()->fetch_assoc();
        $owned->close();

        if ($existingDoc) {
            $delete = $conn->prepare("DELETE FROM documents WHERE id = ? AND application_id = ?");
            $delete->bind_param('ii', $docId, $appId);
            if ($delete->execute()) {
                deleteUploadedFile($existingDoc['file_path']);
                flash('success', 'Document removed.');
            } else {
                flash('error', 'Could not remove the document.');
            }
            $delete->close();
        } else {
            flash('error', 'Document not found.');
        }

        redirect('status.php');
    }
}

$docSlots = [
    'cert' => 'KCSE Certificate',
    'id_doc' => 'National ID / Birth Cert',
    'photo' => 'Passport Photo',
];

$docsByType = [];
foreach ($docs as $doc) {
    foreach ($docSlots as $field => $label) {
        if ($doc['doc_type'] === $label) {
            $docsByType[$field] = $doc;
        }
    }
}

$status = $app['status'] ?? 'Pending';
$fullName = $_SESSION['full_name'];
$firstName = explode(' ', trim($fullName))[0];
$docCount = count($docsByType);
$totalDocs = count($docSlots);
$flash = getFlash();

$chipClass = 'badge-pending';
$statusText = 'Under Review';
if ($status === 'Approved') {
    $chipClass = 'badge-approved';
    $statusText = 'Approved';
} elseif ($status === 'Rejected') {
    $chipClass = 'badge-rejected';
    $statusText = 'Not Successful';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Student Dashboard - OSAS | Kabarak University</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'Poppins', sans-serif; background: #f0f4f8; color: #0d1b3e; min-height: 100vh; }
a { color: inherit; }
.layout { display: flex; min-height: 100vh; }
.sidebar { width: 220px; background: linear-gradient(180deg, #0d1b3e 0%, #122b5c 100%); color: white; padding: 22px 0; }
.brand { padding: 0 20px 18px; border-bottom: 1px solid rgba(255,255,255,.08); display: flex; gap: 12px; align-items: center; }
.brand-logo, .avatar { width: 40px; height: 40px; border-radius: 10px; background: linear-gradient(135deg, #c9a227, #f0d97a); color: #0d1b3e; display: flex; align-items: center; justify-content: center; font-weight: 700; }
.brand h1 { font-size: 14px; }
.brand p { font-size: 10px; color: rgba(255,255,255,.6); }
.menu { padding: 12px 0; }
.menu button, .menu a { width: 100%; border: none; background: none; color: rgba(255,255,255,.75); padding: 12px 20px; text-align: left; cursor: pointer; font: inherit; text-decoration: none; display: flex; justify-content: space-between; align-items: center; }
.menu button:hover, .menu button.active, .menu a:hover { background: rgba(255,255,255,.08); color: white; }
.sidebar-footer { margin-top: auto; padding: 16px 20px 0; border-top: 1px solid rgba(255,255,255,.08); }
.user-card { display: flex; gap: 10px; align-items: center; margin-bottom: 10px; }
.user-role { font-size: 11px; color: rgba(255,255,255,.55); }
.signout { display: block; padding: 10px 12px; border-radius: 8px; background: rgba(255,255,255,.08); text-align: center; text-decoration: none; }
.main { flex: 1; padding: 24px; }
.topbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
.page-title { font-size: 24px; font-weight: 700; }
.subtitle { color: #64748b; font-size: 13px; }
.tab-content { display: none; }
.tab-content.active { display: block; }
.flash-ok, .flash-er { padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-size: 14px; }
.flash-ok { background: #f0fdf4; border: 1px solid #86efac; color: #166534; }
.flash-er { background: #fff1f2; border: 1px solid #fda4af; color: #9f1239; }
.hero { background: linear-gradient(120deg, #0d1b3e, #1e40af); color: white; border-radius: 16px; padding: 28px; margin-bottom: 20px; }
.hero.approved { background: linear-gradient(120deg, #065f46, #059669); }
.hero.rejected { background: linear-gradient(120deg, #7f1d1d, #b91c1c); }
.hero h2 { font-size: 22px; margin-bottom: 8px; }
.hero p { font-size: 14px; line-height: 1.7; max-width: 640px; color: rgba(255,255,255,.82); }
.stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; margin-bottom: 20px; }
.stat { background: white; border: 1px solid #e2e8f0; border-radius: 14px; padding: 18px; }
.stat-value { font-size: 24px; font-weight: 700; margin-bottom: 4px; }
.stat-label { color: #64748b; font-size: 12px; }
.grid { display: grid; grid-template-columns: 1.2fr .8fr; gap: 18px; }
.card { background: white; border: 1px solid #e2e8f0; border-radius: 14px; overflow: hidden; margin-bottom: 18px; }
.card-head { padding: 14px 18px; border-bottom: 1px solid #e2e8f0; font-weight: 600; display: flex; justify-content: space-between; align-items: center; }
.card-body { padding: 18px; }
.row { display: flex; justify-content: space-between; gap: 16px; padding: 10px 0; border-bottom: 1px solid #f1f5f9; }
.row:last-child { border-bottom: none; }
.row span:first-child { color: #64748b; }
.row span:last-child { text-align: right; font-weight: 600; }
.comment { background: #eff6ff; border: 1px solid #bfdbfe; color: #1d4ed8; border-radius: 10px; padding: 14px 16px; margin-bottom: 16px; }
.progress-step { display: flex; gap: 12px; padding: 10px 0; }
.dot { width: 30px; height: 30px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; }
.done { background: #dcfce7; color: #166534; }
.active-step { background: #fef3c7; color: #92400e; }
.waiting { background: #e2e8f0; color: #64748b; }
.failed { background: #fee2e2; color: #991b1b; }
.badge-pending, .badge-approved, .badge-rejected { display: inline-block; padding: 4px 12px; border-radius: 999px; font-size: 12px; font-weight: 700; }
.badge-pending { background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; }
.badge-approved { background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }
.badge-rejected { background: #fff1f2; color: #9f1239; border: 1px solid #fecdd3; }
.doc-row { border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px; margin-bottom: 12px; }
.doc-name { font-weight: 600; margin-bottom: 4px; }
.doc-meta { font-size: 12px; color: #64748b; margin-bottom: 10px; }
.doc-actions { display: flex; gap: 8px; flex-wrap: wrap; }
.btn, .btn-link { display: inline-flex; align-items: center; justify-content: center; padding: 8px 14px; border-radius: 8px; border: none; cursor: pointer; font: inherit; font-size: 12px; text-decoration: none; }
.btn-primary { background: #0d1b3e; color: white; }
.btn-outline { background: white; color: #0d1b3e; border: 1px solid #cbd5e1; }
.btn-danger { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }
.upload-panel { display: none; margin-top: 12px; padding: 14px; border: 1px solid #cbd5e1; border-radius: 10px; background: #f8fafc; }
.upload-panel.open { display: block; }
.upload-panel input[type=file] { width: 100%; margin-bottom: 10px; }
.muted { color: #64748b; font-size: 12px; }
@media (max-width: 960px) {
  .layout { display: block; }
  .sidebar { width: 100%; }
  .main { padding: 16px; }
  .stats { grid-template-columns: 1fr; }
  .grid { grid-template-columns: 1fr; }
}
</style>
</head>
<body>
<div class="layout">
    <aside class="sidebar">
        <div class="brand">
            <div class="brand-logo">KU</div>
            <div>
                <h1>Kabarak University</h1>
                <p>Online Admission System</p>
            </div>
        </div>

        <div class="menu">
            <button class="active" id="btn-dashboard" onclick="showTab('dashboard')">Dashboard</button>
            <button id="btn-documents" onclick="showTab('documents')">My Documents <span><?= $docCount ?>/<?= $totalDocs ?></span></button>
            <button id="btn-profile" onclick="showTab('profile')">My Profile</button>
            <button id="btn-academic" onclick="showTab('academic')">Academic Info</button>
        </div>

        <div class="sidebar-footer">
            <div class="user-card">
                <div class="avatar"><?= initials($fullName) ?></div>
                <div>
                    <div><?= h($firstName) ?></div>
                    <div class="user-role">Student Applicant</div>
                </div>
            </div>
            <a class="signout" href="<?= h(url('logout.php')) ?>">Sign Out</a>
        </div>
    </aside>

    <main class="main">
        <div class="topbar">
            <div>
                <div class="page-title" id="page-title">Dashboard</div>
                <div class="subtitle">Kabarak University - Student Admission Portal</div>
            </div>
            <?php if ($app): ?>
                <span class="<?= $chipClass ?>"><?= h($statusText) ?></span>
            <?php endif; ?>
        </div>

        <?php if ($flash): ?>
            <div class="<?= $flash['type'] === 'success' ? 'flash-ok' : 'flash-er' ?>"><?= h($flash['message']) ?></div>
        <?php endif; ?>

        <?php if (!$app): ?>
            <div class="card">
                <div class="card-body" style="text-align:center;padding:48px 24px;">
                    <h2 style="margin-bottom:8px;">No Application Found</h2>
                    <p class="muted" style="margin-bottom:20px;">You have not submitted an application yet.</p>
                    <a href="<?= h(url('apply.php')) ?>" class="btn btn-primary">Start My Application</a>
                </div>
            </div>
        <?php else: ?>

        <section id="tab-dashboard" class="tab-content active">
            <div class="hero <?= $status === 'Approved' ? 'approved' : ($status === 'Rejected' ? 'rejected' : '') ?>">
                <h2>
                    <?php if ($status === 'Approved'): ?>
                        Congratulations, <?= h($firstName) ?>!
                    <?php elseif ($status === 'Rejected'): ?>
                        Application Update
                    <?php else: ?>
                        Welcome back, <?= h($firstName) ?>!
                    <?php endif; ?>
                </h2>
                <p>
                    <?php if ($status === 'Approved'): ?>
                        Your application for <strong><?= h($app['program']) ?></strong> has been approved for the <strong><?= h($app['intake']) ?></strong> intake.
                    <?php elseif ($status === 'Rejected'): ?>
                        Your application was not successful at this time. Please contact the admissions office for guidance on the next steps.
                    <?php else: ?>
                        Your application has been received and is currently being reviewed by the admissions team.
                    <?php endif; ?>
                </p>
            </div>

            <?php if (!empty($app['admin_comment'])): ?>
                <div class="comment"><?= h($app['admin_comment']) ?></div>
            <?php endif; ?>

            <div class="stats">
                <div class="stat">
                    <div class="stat-value">#<?= (int) $app['id'] ?></div>
                    <div class="stat-label">Application ID</div>
                </div>
                <div class="stat">
                    <div class="stat-value"><?= h($app['kcse_grade']) ?></div>
                    <div class="stat-label">KCSE Grade</div>
                </div>
                <div class="stat">
                    <div class="stat-value"><?= $docCount ?>/<?= $totalDocs ?></div>
                    <div class="stat-label">Documents Uploaded</div>
                </div>
            </div>

            <div class="grid">
                <div>
                    <div class="card">
                        <div class="card-head">Application Summary</div>
                        <div class="card-body">
                            <div class="row"><span>Programme</span><span><?= h($app['program']) ?></span></div>
                            <div class="row"><span>Intake</span><span><?= h($app['intake']) ?></span></div>
                            <div class="row"><span>Status</span><span><span class="<?= $chipClass ?>"><?= h($status) ?></span></span></div>
                            <div class="row"><span>Submitted</span><span><?= date('d M Y, g:i A', strtotime($app['submitted_at'])) ?></span></div>
                        </div>
                    </div>
                </div>

                <div>
                    <div class="card">
                        <div class="card-head">Progress Tracker</div>
                        <div class="card-body">
                            <div class="progress-step"><div class="dot done">1</div><div><strong>Account Created</strong><div class="muted">Registration complete</div></div></div>
                            <div class="progress-step"><div class="dot done">2</div><div><strong>Application Submitted</strong><div class="muted">Received by admissions</div></div></div>
                            <div class="progress-step">
                                <div class="dot <?= $status === 'Rejected' ? 'failed' : ($status === 'Pending' ? 'active-step' : 'done') ?>">3</div>
                                <div>
                                    <strong>Decision Stage</strong>
                                    <div class="muted">
                                        <?php if ($status === 'Approved'): ?>Approved
                                        <?php elseif ($status === 'Rejected'): ?>Not successful
                                        <?php else: ?>Under review<?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="progress-step">
                                <div class="dot <?= $status === 'Approved' ? 'done' : 'waiting' ?>">4</div>
                                <div><strong>Enrollment</strong><div class="muted"><?= $status === 'Approved' ? 'Proceed with admission steps' : 'Awaiting approval' ?></div></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section id="tab-documents" class="tab-content">
            <div class="card">
                <div class="card-head">
                    <span>My Documents</span>
                    <span class="muted"><?= $docCount ?> / <?= $totalDocs ?> uploaded</span>
                </div>
                <div class="card-body">
                    <?php foreach ($docSlots as $field => $label): $existingDoc = $docsByType[$field] ?? null; ?>
                        <div class="doc-row">
                            <div class="doc-name"><?= h($label) ?></div>
                            <div class="doc-meta">
                                <?php if ($existingDoc): ?>
                                    <?= h($existingDoc['file_name']) ?> | Uploaded <?= date('d M Y', strtotime($existingDoc['uploaded_at'])) ?>
                                <?php else: ?>
                                    Not uploaded yet
                                <?php endif; ?>
                            </div>

                            <div class="doc-actions">
                                <?php if ($existingDoc): ?>
                                    <a class="btn btn-outline" href="<?= h(uploadUrl($existingDoc['file_path'])) ?>" target="_blank">View</a>
                                <?php endif; ?>
                                <button type="button" class="btn btn-primary" onclick="togglePanel('<?= h($field) ?>')"><?= $existingDoc ? 'Replace' : 'Upload' ?></button>
                                <?php if ($existingDoc): ?>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Remove this document?');">
                                        <input type="hidden" name="action" value="delete_doc">
                                        <input type="hidden" name="doc_id" value="<?= (int) $existingDoc['id'] ?>">
                                        <button type="submit" class="btn btn-danger">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </div>

                            <div class="upload-panel" id="panel_<?= h($field) ?>">
                                <form method="POST" enctype="multipart/form-data">
                                    <input type="hidden" name="action" value="upload_doc">
                                    <input type="hidden" name="doc_type" value="<?= h($label) ?>">
                                    <input type="hidden" name="doc_id" value="<?= $existingDoc ? (int) $existingDoc['id'] : 0 ?>">
                                    <input type="file" name="doc_file" accept="<?= $field === 'photo' ? '.jpg,.jpeg,.png' : '.pdf,.jpg,.jpeg,.png' ?>" required>
                                    <div class="muted" style="margin-bottom:10px;">Allowed types: <?= $field === 'photo' ? 'JPG, JPEG, PNG' : 'PDF, JPG, JPEG, PNG' ?>. Max 2MB.</div>
                                    <div class="doc-actions">
                                        <button type="submit" class="btn btn-primary">Save Document</button>
                                        <button type="button" class="btn btn-outline" onclick="togglePanel('<?= h($field) ?>', false)">Cancel</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section id="tab-profile" class="tab-content">
            <div class="card">
                <div class="card-head">Personal Information</div>
                <div class="card-body">
                    <div class="row"><span>Full Name</span><span><?= h($app['first_name'] . ' ' . $app['last_name']) ?></span></div>
                    <div class="row"><span>Date of Birth</span><span><?= date('d M Y', strtotime($app['dob'])) ?></span></div>
                    <div class="row"><span>Gender</span><span><?= h($app['gender']) ?></span></div>
                    <div class="row"><span>Nationality</span><span><?= h($app['nationality']) ?></span></div>
                    <div class="row"><span>ID / BC Number</span><span><?= h($app['id_number'] ?: '-') ?></span></div>
                    <div class="row"><span>Postal Address</span><span><?= h($app['address'] ?: '-') ?></span></div>
                    <div class="row"><span>Email</span><span><?= h($app['email']) ?></span></div>
                    <div class="row"><span>Phone</span><span><?= h($app['phone']) ?></span></div>
                    <div class="row"><span>Guardian</span><span><?= h($app['guardian_name'] ?: '-') ?></span></div>
                    <div class="row"><span>Guardian Phone</span><span><?= h($app['guardian_phone'] ?: '-') ?></span></div>
                    <div class="row"><span>Relationship</span><span><?= h($app['guardian_rel'] ?: '-') ?></span></div>
                </div>
            </div>
        </section>

        <section id="tab-academic" class="tab-content">
            <div class="card">
                <div class="card-head">Academic and Programme Details</div>
                <div class="card-body">
                    <div class="row"><span>Secondary School</span><span><?= h($app['school_name']) ?></span></div>
                    <div class="row"><span>KCSE Year</span><span><?= h($app['kcse_year']) ?></span></div>
                    <div class="row"><span>KCSE Grade</span><span><?= h($app['kcse_grade']) ?></span></div>
                    <div class="row"><span>Programme Applied</span><span><?= h($app['program']) ?></span></div>
                    <div class="row"><span>Intake</span><span><?= h($app['intake']) ?></span></div>
                    <div class="row"><span>Status</span><span><span class="<?= $chipClass ?>"><?= h($status) ?></span></span></div>
                </div>
            </div>
        </section>

        <?php endif; ?>
    </main>
</div>

<script>
const titles = {
    dashboard: 'Dashboard',
    documents: 'My Documents',
    profile: 'My Profile',
    academic: 'Academic Info'
};

function showTab(name) {
    document.querySelectorAll('.tab-content').forEach(tab => tab.classList.remove('active'));
    document.querySelectorAll('.menu button').forEach(button => button.classList.remove('active'));

    const tab = document.getElementById('tab-' + name);
    const button = document.getElementById('btn-' + name);
    if (tab) tab.classList.add('active');
    if (button) button.classList.add('active');
    document.getElementById('page-title').textContent = titles[name] || 'Dashboard';
}

function togglePanel(field, shouldOpen = true) {
    document.querySelectorAll('.upload-panel').forEach(panel => panel.classList.remove('open'));
    if (!shouldOpen) return;
    const panel = document.getElementById('panel_' + field);
    if (panel) panel.classList.add('open');
}
</script>
</body>
</html>
