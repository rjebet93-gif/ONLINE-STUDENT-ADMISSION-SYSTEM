<?php
require_once 'config.php';
requireLogin('student');

$userId = $_SESSION['user_id'];
$existing = $conn->prepare("SELECT id FROM applications WHERE user_id = ?");
$existing->bind_param('i', $userId);
$existing->execute();
$existing->store_result();

if ($existing->num_rows > 0) {
    $existing->close();
    redirect('status.php');
}
$existing->close();

$errors = [];
$data = [];

$programs = [
    'Diploma in Information Technology',
    'Diploma in Computer Science',
    'Diploma in Business Administration',
    'Diploma in Accounting',
    'Diploma in Nursing',
    'Diploma in Education (Arts)',
    'Diploma in Education (Science)',
    'Diploma in Community Development',
    'Diploma in Journalism & Mass Communication',
    'Diploma in Electrical Engineering',
];

$grades = ['A', 'A-', 'B+', 'B', 'B-', 'C+', 'C', 'C-', 'D+', 'D', 'D-', 'E'];
$defaultIntake = appSetting('default_intake', 'September 2026');
$intakeOptions = [$defaultIntake, 'January 2027', 'May 2027'];
$intakeOptions = array_values(array_unique($intakeOptions));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = array_map('sanitize', [
        'first_name' => $_POST['first_name'] ?? '',
        'last_name' => $_POST['last_name'] ?? '',
        'dob' => $_POST['dob'] ?? '',
        'gender' => $_POST['gender'] ?? '',
        'nationality' => $_POST['nationality'] ?? 'Kenyan',
        'id_number' => $_POST['id_number'] ?? '',
        'address' => $_POST['address'] ?? '',
        'school_name' => $_POST['school_name'] ?? '',
        'kcse_year' => $_POST['kcse_year'] ?? '',
        'kcse_grade' => $_POST['kcse_grade'] ?? '',
        'program' => $_POST['program'] ?? '',
        'intake' => $_POST['intake'] ?? $defaultIntake,
        'guardian_name' => $_POST['guardian_name'] ?? '',
        'guardian_phone' => $_POST['guardian_phone'] ?? '',
        'guardian_rel' => $_POST['guardian_rel'] ?? '',
    ]);

    if ($data['first_name'] === '') $errors[] = 'First name is required.';
    if ($data['last_name'] === '') $errors[] = 'Last name is required.';
    if ($data['dob'] === '') $errors[] = 'Date of birth is required.';
    if ($data['gender'] === '') $errors[] = 'Gender is required.';
    if ($data['school_name'] === '') $errors[] = 'Secondary school name is required.';
    if ($data['kcse_year'] === '') $errors[] = 'KCSE year is required.';
    if ($data['kcse_grade'] === '') $errors[] = 'KCSE grade is required.';
    if ($data['program'] === '') $errors[] = 'Programme of study is required.';
    if (!isset($_POST['agree'])) $errors[] = 'You must accept the declaration before submitting.';

    $docs = [];
    $fileFields = [
        'cert' => ['label' => 'KCSE Certificate', 'photo' => false],
        'id_doc' => ['label' => 'National ID / Birth Cert', 'photo' => false],
        'photo' => ['label' => 'Passport Photo', 'photo' => true],
    ];

    foreach ($fileFields as $field => $meta) {
        $file = $_FILES[$field] ?? null;
        if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $error = validateUploadedFile($file, allowedUploadMap($meta['photo']));
            if ($error) {
                $errors[] = $meta['label'] . ': ' . $error;
            } else {
                [$savedName, $saveError] = saveUploadedFile($file, $field);
                if ($saveError) {
                    $errors[] = $meta['label'] . ': ' . $saveError;
                } else {
                    $docs[] = [
                        'type' => $meta['label'],
                        'name' => $file['name'],
                        'path' => $savedName,
                    ];
                }
            }
        }
    }

    if (!$errors) {
        $stmt = $conn->prepare("
            INSERT INTO applications
            (user_id, first_name, last_name, dob, gender, nationality, id_number, address,
             school_name, kcse_year, kcse_grade, program, intake,
             guardian_name, guardian_phone, guardian_rel)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ");
        $stmt->bind_param(
            'isssssssssssssss',
            $userId,
            $data['first_name'],
            $data['last_name'],
            $data['dob'],
            $data['gender'],
            $data['nationality'],
            $data['id_number'],
            $data['address'],
            $data['school_name'],
            $data['kcse_year'],
            $data['kcse_grade'],
            $data['program'],
            $data['intake'],
            $data['guardian_name'],
            $data['guardian_phone'],
            $data['guardian_rel']
        );

        if ($stmt->execute()) {
            $appId = $stmt->insert_id;

            foreach ($docs as $doc) {
                $ds = $conn->prepare("INSERT INTO documents (application_id, doc_type, file_name, file_path) VALUES (?,?,?,?)");
                $ds->bind_param('isss', $appId, $doc['type'], $doc['name'], $doc['path']);
                $ds->execute();
                $ds->close();
            }

            flash('success', 'Application submitted successfully! We will review it shortly.');
            $stmt->close();
            redirect('status.php');
        } else {
            foreach ($docs as $doc) {
                deleteUploadedFile($doc['path']);
            }
            $errors[] = 'Submission failed. Please try again.';
            $stmt->close();
        }
    } else {
        foreach ($docs as $doc) {
            deleteUploadedFile($doc['path']);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Apply - OSAS | Kabarak University</title>
    <link rel="stylesheet" href="<?= h(url('css/style.css')) ?>">
</head>
<body>
<header class="topbar">
    <a href="<?= h(url('apply.php')) ?>" class="topbar-brand">
        <div class="topbar-logo">KU</div>
        <div>
            <div class="topbar-title">OSAS</div>
            <div class="topbar-subtitle">Kabarak University</div>
        </div>
    </a>
    <nav class="topbar-nav">
        <div class="topbar-user">
            <div class="topbar-avatar"><?= initials($_SESSION['full_name']) ?></div>
            <?= h($_SESSION['full_name']) ?>
        </div>
        <a href="<?= h(url('status.php')) ?>">My Status</a>
        <a href="<?= h(url('logout.php')) ?>" class="btn-logout">Sign Out</a>
    </nav>
</header>

<main class="main">
    <div class="page-header">
        <div class="breadcrumb">Home &rsaquo; Application Form</div>
        <h2>Student Application Form</h2>
        <p>Complete all sections carefully. Fields marked with * are required.</p>
    </div>

    <?php if ($errors): ?>
        <div class="alert alert-error">
            <strong>Please correct the following errors:</strong>
            <ul style="margin:8px 0 0 16px;">
                <?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="" enctype="multipart/form-data" novalidate>
        <div class="form-section">
            <div class="form-section-header">1. Personal Information</div>
            <div class="form-section-body">
                <div class="form-row">
                    <div class="form-group">
                        <label>First Name *</label>
                        <input type="text" name="first_name" placeholder="e.g. Ruth"
                               value="<?= h($data['first_name'] ?? '') ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Last Name *</label>
                        <input type="text" name="last_name" placeholder="e.g. Jebet"
                               value="<?= h($data['last_name'] ?? '') ?>" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Date of Birth *</label>
                        <input type="date" name="dob" value="<?= h($data['dob'] ?? '') ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Gender *</label>
                        <select name="gender" required>
                            <option value="">-- Select --</option>
                            <?php foreach (['Male', 'Female', 'Other'] as $g): ?>
                                <option value="<?= h($g) ?>" <?= ($data['gender'] ?? '') === $g ? 'selected' : '' ?>><?= h($g) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Nationality</label>
                        <input type="text" name="nationality" placeholder="Kenyan"
                               value="<?= h($data['nationality'] ?? 'Kenyan') ?>">
                    </div>
                    <div class="form-group">
                        <label>National ID / Birth Cert. No.</label>
                        <input type="text" name="id_number" placeholder="e.g. 12345678"
                               value="<?= h($data['id_number'] ?? '') ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label>Postal Address</label>
                    <input type="text" name="address" placeholder="e.g. P.O. Box 100, Nakuru"
                           value="<?= h($data['address'] ?? '') ?>">
                </div>
            </div>
        </div>

        <div class="form-section">
            <div class="form-section-header">2. Academic Background</div>
            <div class="form-section-body">
                <div class="form-group">
                    <label>Secondary School Name *</label>
                    <input type="text" name="school_name" placeholder="e.g. Nakuru High School"
                           value="<?= h($data['school_name'] ?? '') ?>" required>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>KCSE Year *</label>
                        <select name="kcse_year" required>
                            <option value="">-- Select Year --</option>
                            <?php for ($y = (int) date('Y'); $y >= 2015; $y--): ?>
                                <option value="<?= $y ?>" <?= ($data['kcse_year'] ?? '') == $y ? 'selected' : '' ?>><?= $y ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>KCSE Overall Grade *</label>
                        <select name="kcse_grade" required>
                            <option value="">-- Select Grade --</option>
                            <?php foreach ($grades as $g): ?>
                                <option value="<?= h($g) ?>" <?= ($data['kcse_grade'] ?? '') === $g ? 'selected' : '' ?>><?= h($g) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <div class="form-section">
            <div class="form-section-header">3. Programme of Study</div>
            <div class="form-section-body">
                <div class="form-row">
                    <div class="form-group">
                        <label>Preferred Programme *</label>
                        <select name="program" required>
                            <option value="">-- Select Programme --</option>
                            <?php foreach ($programs as $p): ?>
                                <option value="<?= h($p) ?>" <?= ($data['program'] ?? '') === $p ? 'selected' : '' ?>><?= h($p) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Intake</label>
                        <select name="intake">
                            <?php foreach ($intakeOptions as $option): ?>
                                <option value="<?= h($option) ?>" <?= ($data['intake'] ?? $defaultIntake) === $option ? 'selected' : '' ?>><?= h($option) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <div class="form-section">
            <div class="form-section-header">4. Parent / Guardian Information</div>
            <div class="form-section-body">
                <div class="form-row">
                    <div class="form-group">
                        <label>Guardian Full Name</label>
                        <input type="text" name="guardian_name" placeholder="Full name"
                               value="<?= h($data['guardian_name'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Guardian Phone</label>
                        <input type="tel" name="guardian_phone" placeholder="07XXXXXXXX"
                               value="<?= h($data['guardian_phone'] ?? '') ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label>Relationship to Applicant</label>
                    <select name="guardian_rel">
                        <option value="">-- Select --</option>
                        <?php foreach (['Father', 'Mother', 'Guardian', 'Sibling', 'Spouse', 'Other'] as $r): ?>
                            <option value="<?= h($r) ?>" <?= ($data['guardian_rel'] ?? '') === $r ? 'selected' : '' ?>><?= h($r) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <div class="form-section">
            <div class="form-section-header">5. Supporting Documents <span style="font-weight:400;opacity:.75;">(PDF/JPG/PNG - max 2MB each)</span></div>
            <div class="form-section-body">
                <div class="form-row" style="grid-template-columns:repeat(3,1fr);">
                    <div class="form-group">
                        <label>KCSE Certificate</label>
                        <label class="upload-zone" id="z1">
                            <input type="file" name="cert" accept=".pdf,.jpg,.jpeg,.png" onchange="showFile(this,'p1','z1')">
                            <div class="upload-zone-icon">File</div>
                            <div class="upload-zone-text"><span>Choose file</span> or drag here</div>
                            <div class="file-preview" id="p1"></div>
                        </label>
                    </div>
                    <div class="form-group">
                        <label>National ID / Birth Certificate</label>
                        <label class="upload-zone" id="z2">
                            <input type="file" name="id_doc" accept=".pdf,.jpg,.jpeg,.png" onchange="showFile(this,'p2','z2')">
                            <div class="upload-zone-icon">ID</div>
                            <div class="upload-zone-text"><span>Choose file</span> or drag here</div>
                            <div class="file-preview" id="p2"></div>
                        </label>
                    </div>
                    <div class="form-group">
                        <label>Passport Photo</label>
                        <label class="upload-zone" id="z3">
                            <input type="file" name="photo" accept=".jpg,.jpeg,.png" onchange="showFile(this,'p3','z3')">
                            <div class="upload-zone-icon">Photo</div>
                            <div class="upload-zone-text"><span>Choose file</span> or drag here</div>
                            <div class="file-preview" id="p3"></div>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <div class="form-section">
            <div class="form-section-header">Declaration</div>
            <div class="form-section-body">
                <div class="form-group" style="display:flex;align-items:flex-start;gap:10px;">
                    <input type="checkbox" id="agree" name="agree" value="1" <?= isset($_POST['agree']) ? 'checked' : '' ?>
                           style="width:auto;margin-top:4px;accent-color:var(--primary);">
                    <label for="agree" style="text-transform:none;font-size:0.88rem;font-weight:400;color:var(--text);">
                        I declare that all information I have provided in this application is accurate and
                        complete to the best of my knowledge. I understand that providing false information
                        may lead to disqualification of my application.
                    </label>
                </div>
            </div>
        </div>

        <div style="display:flex;gap:1rem;justify-content:flex-end;margin-top:1rem;">
            <a href="<?= h(url('index.php')) ?>" class="btn btn-outline">Cancel</a>
            <button type="submit" class="btn btn-gold btn-lg">
                Submit Application
            </button>
        </div>
    </form>
</main>

<script>
function showFile(input, previewId, zoneId) {
    const file = input.files[0];
    if (!file) return;

    const size = (file.size / 1024 / 1024).toFixed(2);
    const preview = document.getElementById(previewId);
    preview.textContent = file.name + ' (' + size + ' MB)';
    preview.style.color = size > 2 ? 'var(--danger)' : 'var(--success)';
    document.getElementById(zoneId).style.borderColor = size > 2 ? 'var(--danger)' : 'var(--success)';
}

document.querySelectorAll('.upload-zone').forEach(zone => {
    zone.addEventListener('dragover', e => {
        e.preventDefault();
        zone.classList.add('drag-over');
    });
    zone.addEventListener('dragleave', () => zone.classList.remove('drag-over'));
    zone.addEventListener('drop', () => zone.classList.remove('drag-over'));
});
</script>
</body>
</html>
