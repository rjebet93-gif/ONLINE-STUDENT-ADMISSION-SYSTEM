<?php
require_once '../config.php';
requireLogin('admin');

$action = $_POST['action'] ?? '';

if ($action === 'change_password') {
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (strlen($new) < 6) {
        flash('error', 'Password must be at least 6 characters.');
    } elseif ($new !== $confirm) {
        flash('error', 'Passwords do not match.');
    } else {
        $hash = password_hash($new, PASSWORD_BCRYPT);
        $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt->bind_param('si', $hash, $_SESSION['user_id']);
        if ($stmt->execute()) {
            flash('success', 'Password updated successfully.');
        } else {
            flash('error', 'Could not update the password.');
        }
        $stmt->close();
    }
}

if ($action === 'update_email') {
    $email = sanitize($_POST['admin_email'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('error', 'Invalid email address.');
    } else {
        $check = $conn->prepare("SELECT id FROM users WHERE email = ? AND id <> ?");
        $check->bind_param('si', $email, $_SESSION['user_id']);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            flash('error', 'That email address is already in use.');
        } else {
            $stmt = $conn->prepare("UPDATE users SET email = ? WHERE id = ?");
            $stmt->bind_param('si', $email, $_SESSION['user_id']);
            if ($stmt->execute()) {
                $_SESSION['email'] = $email;
                flash('success', 'Email updated successfully.');
            } else {
                flash('error', 'Could not update the email address.');
            }
            $stmt->close();
        }
        $check->close();
    }
}

if ($action === 'save_intake') {
    $defaultIntake = sanitize($_POST['default_intake'] ?? '');
    $allowed = ['September 2026', 'January 2027', 'May 2027'];
    if (!in_array($defaultIntake, $allowed, true)) {
        flash('error', 'Invalid intake selected.');
    } else {
        $stmt = $conn->prepare("
            INSERT INTO settings (setting_key, setting_value)
            VALUES ('default_intake', ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ");
        $stmt->bind_param('s', $defaultIntake);
        if ($stmt->execute()) {
            flash('success', 'Default intake updated successfully.');
        } else {
            flash('error', 'Could not save the default intake.');
        }
        $stmt->close();
    }
}

redirect('admin/dashboard.php?page=settings');
?>
