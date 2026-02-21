<?php
session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/ai_recommendation.php';

header('Content-Type: application/json');

// Check authentication
function requireAuthAPI() {
    if (!checkAuth()) {
        echo json_encode(['authenticated' => false, 'error' => 'Not authenticated']);
        exit;
    }
}

// Get request
$action = $_GET['action'] ?? $_POST['action'] ?? '';

// Check auth status
if ($action === 'check_auth') {
    if (checkAuth()) {
        $stmt = $mysqli->prepare('SELECT id, email, full_name, role FROM users WHERE id = ?');
        $stmt->bind_param('i', $_SESSION['user_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();
        echo json_encode(['authenticated' => true, 'user' => $user]);
    } else {
        echo json_encode(['authenticated' => false]);
    }
    exit;
}

// Get procedures
if ($action === 'get_procedures') {
    $stmt = $mysqli->prepare('SELECT id, name, description, duration_minutes, fee FROM procedures WHERE is_active = 1 ORDER BY name');
    $stmt->execute();
    $result = $stmt->get_result();
    $procedures = [];
    while ($row = $result->fetch_assoc()) {
        $procedures[] = $row;
    }
    $stmt->close();
    echo json_encode(['success' => true, 'procedures' => $procedures]);
    exit;
}

// Get availability
if ($action === 'get_availability') {
    $date = $_GET['date'] ?? date('Y-m-d');
    
    // Get availability settings
    $stmt = $mysqli->prepare('SELECT * FROM clinic_availability WHERE date = ?');
    $stmt->bind_param('s', $date);
    $stmt->execute();
    $result = $stmt->get_result();
    $availability = $result->fetch_assoc();
    
    if (!$availability) {
        // Create default availability
        $defaultSlots = json_encode(['09:00', '09:30', '10:00', '10:30', '11:00', '11:30', '14:00', '14:30', '15:00', '15:30', '16:00', '16:30', '17:00', '17:30']);
        $stmt2 = $mysqli->prepare('INSERT INTO clinic_availability (date, max_patients, available_slots) VALUES (?, 10, ?)');
        $stmt2->bind_param('ss', $date, $defaultSlots);
        $stmt2->execute();
        $availability = ['date' => $date, 'max_patients' => 10, 'available_slots' => $defaultSlots, 'is_available' => true];
    }
    
    // Get booked slots
    $stmt3 = $mysqli->prepare('SELECT appointment_time FROM appointments WHERE appointment_date = ? AND status IN ("pending", "confirmed")');
    $stmt3->bind_param('s', $date);
    $stmt3->execute();
    $bookedResult = $stmt3->get_result();
    $bookedSlots = [];
    while ($row = $bookedResult->fetch_assoc()) {
        $bookedSlots[] = $row['appointment_time'];
    }
    $stmt3->close();
    
    $availability['booked_slots'] = $bookedSlots;
    echo json_encode(['success' => true, 'availability' => $availability]);
    exit;
}

// Submit health questionnaire
if ($action === 'submit_questionnaire') {
    requireAuthAPI();
    $data = json_decode(file_get_contents('php://input'), true);
    
    $stmt = $mysqli->prepare('INSERT INTO health_questionnaires (user_id, fever, cough_shortness_breath, loss_taste_smell, covid_positive_10days, around_symptoms_14days) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->bind_param('iiiiii', $_SESSION['user_id'], 
        $data['fever'] ? 1 : 0,
        $data['cough_shortness_breath'] ? 1 : 0,
        $data['loss_taste_smell'] ? 1 : 0,
        $data['covid_positive_10days'] ? 1 : 0,
        $data['around_symptoms_14days'] ? 1 : 0
    );
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to save questionnaire']);
    }
    $stmt->close();
    exit;
}

// Book appointment
if ($action === 'book_appointment') {
    requireAuthAPI();
    $data = json_decode(file_get_contents('php://input'), true);
    
    $procedureId = $data['procedure_id'] ?? 0;
    $appointmentDate = $data['appointment_date'] ?? '';
    $appointmentTime = $data['appointment_time'] ?? '';
    
    if (!$procedureId || !$appointmentDate || !$appointmentTime) {
        echo json_encode(['success' => false, 'message' => 'Missing required fields']);
        exit;
    }
    
    // Check if slot is available
    $checkStmt = $mysqli->prepare('SELECT id FROM appointments WHERE appointment_date = ? AND appointment_time = ? AND status IN ("pending", "confirmed")');
    $checkStmt->bind_param('ss', $appointmentDate, $appointmentTime);
    $checkStmt->execute();
    if ($checkStmt->get_result()->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Time slot already booked']);
        $checkStmt->close();
        exit;
    }
    $checkStmt->close();
    
    $createdBy = $_SESSION['user_id'];
    $stmt = $mysqli->prepare('INSERT INTO appointments (user_id, procedure_id, appointment_date, appointment_time, status, created_by) VALUES (?, ?, ?, ?, "pending", ?)');
    $stmt->bind_param('iissi', $_SESSION['user_id'], $procedureId, $appointmentDate, $appointmentTime, $createdBy);
    
    if ($stmt->execute()) {
        $appointmentId = $mysqli->insert_id;
        audit_log($_SESSION['user_id'], 'appointment_created', 'appointment', $appointmentId, json_encode(['procedure_id' => $procedureId, 'date' => $appointmentDate, 'time' => $appointmentTime]));
        // In-app notification for patient
        $notifStmt = $mysqli->prepare('INSERT INTO notifications (user_id, appointment_id, type, title, message, status, sent_at) VALUES (?, ?, "appointment_booked", "Appointment Booked", ?, "unread", NOW())');
        $msg = "Your appointment on $appointmentDate at $appointmentTime has been booked and is pending confirmation.";
        $notifStmt->bind_param('iis', $_SESSION['user_id'], $appointmentId, $msg);
        @$notifStmt->execute();
        @$notifStmt->close();
        echo json_encode(['success' => true, 'appointment_id' => $appointmentId]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to book appointment']);
    }
    $stmt->close();
    exit;
}

// Admin: Get all appointments
if ($action === 'admin_get_appointments') {
    requireAuthAPI();
    if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'staff') {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    
    $stmt = $mysqli->prepare('SELECT a.*, u.full_name, u.email, u.phone, p.name as procedure_name FROM appointments a JOIN users u ON a.user_id = u.id JOIN procedures p ON a.procedure_id = p.id ORDER BY a.appointment_date DESC, a.appointment_time DESC');
    $stmt->execute();
    $result = $stmt->get_result();
    $appointments = [];
    while ($row = $result->fetch_assoc()) {
        $appointments[] = $row;
    }
    $stmt->close();
    echo json_encode(['success' => true, 'appointments' => $appointments]);
    exit;
}

// Admin: Update appointment status
if ($action === 'admin_update_appointment') {
    requireAuthAPI();
    if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'staff') {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    
    $data = json_decode(file_get_contents('php://input'), true);
    $appointmentId = $data['appointment_id'] ?? 0;
    $status = $data['status'] ?? '';
    
    $stmt = $mysqli->prepare('UPDATE appointments SET status = ? WHERE id = ?');
    $stmt->bind_param('si', $status, $appointmentId);
    
    if ($stmt->execute()) {
        audit_log($_SESSION['user_id'], 'appointment_status_updated', 'appointment', $appointmentId, json_encode(['status' => $status]));
        // Notify patient
        $getUser = $mysqli->prepare('SELECT user_id FROM appointments WHERE id = ?');
        $getUser->bind_param('i', $appointmentId);
        $getUser->execute();
        $ru = $getUser->get_result()->fetch_assoc();
        $getUser->close();
        if ($ru) {
            $title = $status === 'confirmed' ? 'Appointment Confirmed' : ($status === 'cancelled' ? 'Appointment Cancelled' : 'Appointment Updated');
            $nStmt = $mysqli->prepare('INSERT INTO notifications (user_id, appointment_id, type, title, message, status, sent_at) VALUES (?, ?, ?, ?, ?, "unread", NOW())');
            $nType = 'appointment_' . $status;
            $nMsg = "Your appointment status has been updated to: " . $status;
            $nStmt->bind_param('iisss', $ru['user_id'], $appointmentId, $nType, $title, $nMsg);
            @$nStmt->execute();
            @$nStmt->close();
        }
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update appointment']);
    }
    $stmt->close();
    exit;
}

// Admin: Update availability
if ($action === 'admin_update_availability') {
    requireAuthAPI();
    if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'staff') {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    
    $data = json_decode(file_get_contents('php://input'), true);
    $date = $data['date'] ?? '';
    $maxPatients = $data['max_patients'] ?? 10;
    $availableSlots = json_encode($data['available_slots'] ?? []);
    $isAvailable = $data['is_available'] ?? true;
    
    $stmt = $mysqli->prepare('INSERT INTO clinic_availability (date, max_patients, available_slots, is_available) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE max_patients = ?, available_slots = ?, is_available = ?');
    $stmt->bind_param('sisiisi', $date, $maxPatients, $availableSlots, $isAvailable, $maxPatients, $availableSlots, $isAvailable);
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update availability']);
    }
    $stmt->close();
    exit;
}

// Admin: Get all patients
if ($action === 'admin_get_patients') {
    requireAuthAPI();
    if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'staff') {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    
    $stmt = $mysqli->prepare('SELECT id, email, full_name, phone, date_of_birth, created_at FROM users WHERE role = "patient" ORDER BY full_name');
    $stmt->execute();
    $result = $stmt->get_result();
    $patients = [];
    while ($row = $result->fetch_assoc()) {
        $patients[] = $row;
    }
    $stmt->close();
    echo json_encode(['success' => true, 'patients' => $patients]);
    exit;
}

// Patient: Get patient data
if ($action === 'get_patient_data') {
    requireAuthAPI();
    if ($_SESSION['role'] !== 'patient') {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    
    $stmt = $mysqli->prepare('SELECT id, email, full_name, phone, date_of_birth, profile_picture FROM users WHERE id = ?');
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $patient = $result->fetch_assoc();
    $stmt->close();
    
    // Get removed teeth
    $stmt2 = $mysqli->prepare('SELECT removed_teeth FROM patient_dental_chart WHERE user_id = ?');
    $stmt2->bind_param('i', $_SESSION['user_id']);
    $stmt2->execute();
    $result2 = $stmt2->get_result();
    $removedTeeth = [];
    if ($row = $result2->fetch_assoc()) {
        $removedTeeth = json_decode($row['removed_teeth'] ?? '[]', true);
    }
    $stmt2->close();
    
    echo json_encode(['success' => true, 'patient' => $patient, 'removed_teeth' => $removedTeeth]);
    exit;
}

// Patient: Get health questionnaire
if ($action === 'get_health_questionnaire') {
    requireAuthAPI();
    if ($_SESSION['role'] !== 'patient') {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    
    $stmt = $mysqli->prepare('SELECT * FROM health_questionnaires WHERE user_id = ? ORDER BY submitted_at DESC LIMIT 1');
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $questionnaire = $result->fetch_assoc();
    $stmt->close();
    
    echo json_encode(['success' => true, 'questionnaire' => $questionnaire]);
    exit;
}

// Patient: Get appointments
if ($action === 'get_patient_appointments') {
    requireAuthAPI();
    if ($_SESSION['role'] !== 'patient') {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    
    $stmt = $mysqli->prepare('SELECT a.*, p.name as procedure_name FROM appointments a JOIN procedures p ON a.procedure_id = p.id WHERE a.user_id = ? ORDER BY a.appointment_date DESC, a.appointment_time DESC');
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $appointments = [];
    while ($row = $result->fetch_assoc()) {
        $appointments[] = $row;
    }
    $stmt->close();
    echo json_encode(['success' => true, 'appointments' => $appointments]);
    exit;
}

// Patient: Upload profile picture
if ($action === 'upload_profile_picture') {
    requireAuthAPI();
    if ($_SESSION['role'] !== 'patient') {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    
    if (!isset($_FILES['profile_picture'])) {
        echo json_encode(['success' => false, 'message' => 'No file uploaded']);
        exit;
    }
    
    $file = $_FILES['profile_picture'];
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    if (!in_array($file['type'], $allowedTypes)) {
        echo json_encode(['success' => false, 'message' => 'Invalid file type']);
        exit;
    }
    
    if ($file['size'] > 5 * 1024 * 1024) {
        echo json_encode(['success' => false, 'message' => 'File too large']);
        exit;
    }
    
    $uploadDir = 'uploads/profiles/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    
    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = 'user_' . $_SESSION['user_id'] . '_' . time() . '.' . $extension;
    $filepath = $uploadDir . $filename;
    
    if (move_uploaded_file($file['tmp_name'], $filepath)) {
        $stmt = $mysqli->prepare('UPDATE users SET profile_picture = ? WHERE id = ?');
        $stmt->bind_param('si', $filepath, $_SESSION['user_id']);
        $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => true, 'url' => $filepath]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Upload failed']);
    }
    exit;
}

// Patient: Save removed teeth
if ($action === 'save_removed_teeth') {
    requireAuthAPI();
    if ($_SESSION['role'] !== 'patient') {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    
    $data = json_decode(file_get_contents('php://input'), true);
    $removedTeeth = json_encode($data['removed_teeth'] ?? []);
    
    $stmt = $mysqli->prepare('INSERT INTO patient_dental_chart (user_id, removed_teeth) VALUES (?, ?) ON DUPLICATE KEY UPDATE removed_teeth = ?');
    $stmt->bind_param('iss', $_SESSION['user_id'], $removedTeeth, $removedTeeth);
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to save']);
    }
    $stmt->close();
    exit;
}

// --- AI recommendation (patient only) ---
if ($action === 'get_recommended_slots') {
    requireAuthAPI();
    if ($_SESSION['role'] !== 'patient') {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    $procedureId = (int)($_GET['procedure_id'] ?? 0);
    if (!$procedureId) {
        echo json_encode(['success' => false, 'message' => 'procedure_id required']);
        exit;
    }
    $preferredDate = $_GET['preferred_date'] ?? null;
    $preferredDays = isset($_GET['preferred_days']) ? json_decode($_GET['preferred_days'], true) : null;
    $slots = get_recommended_slots($mysqli, $_SESSION['user_id'], $procedureId, $preferredDate, $preferredDays);
    echo json_encode(['success' => true, 'recommended_slots' => $slots]);
    exit;
}

// --- Reports (admin/staff) ---
if ($action === 'report_daily') {
    requireAuthAPI();
    if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'staff') {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    $date = $_GET['date'] ?? date('Y-m-d');
    $stmt = $mysqli->prepare('SELECT a.*, u.full_name, u.email, p.name as procedure_name FROM appointments a JOIN users u ON a.user_id = u.id JOIN procedures p ON a.procedure_id = p.id WHERE a.appointment_date = ? ORDER BY a.appointment_time');
    $stmt->bind_param('s', $date);
    $stmt->execute();
    $list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $stmt2 = $mysqli->prepare('SELECT status, COUNT(*) as cnt FROM appointments WHERE appointment_date = ? GROUP BY status');
    $stmt2->bind_param('s', $date);
    $stmt2->execute();
    $counts = [];
    foreach ($stmt2->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $counts[$r['status']] = (int)$r['cnt'];
    }
    $stmt2->close();
    echo json_encode(['success' => true, 'date' => $date, 'appointments' => $list, 'counts' => $counts]);
    exit;
}

if ($action === 'report_weekly') {
    requireAuthAPI();
    if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'staff') {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    $start = $_GET['start'] ?? date('Y-m-d', strtotime('monday this week'));
    $end = $_GET['end'] ?? date('Y-m-d', strtotime('sunday this week'));
    $stmt = $mysqli->prepare('SELECT a.*, u.full_name, u.email, p.name as procedure_name FROM appointments a JOIN users u ON a.user_id = u.id JOIN procedures p ON a.procedure_id = p.id WHERE a.appointment_date BETWEEN ? AND ? ORDER BY a.appointment_date, a.appointment_time');
    $stmt->bind_param('ss', $start, $end);
    $stmt->execute();
    $list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $stmt2 = $mysqli->prepare('SELECT status, COUNT(*) as cnt FROM appointments WHERE appointment_date BETWEEN ? AND ? GROUP BY status');
    $stmt2->bind_param('ss', $start, $end);
    $stmt2->execute();
    $counts = [];
    foreach ($stmt2->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $counts[$r['status']] = (int)$r['cnt'];
    }
    $stmt2->close();
    echo json_encode(['success' => true, 'start' => $start, 'end' => $end, 'appointments' => $list, 'counts' => $counts]);
    exit;
}

if ($action === 'report_trends') {
    requireAuthAPI();
    if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'staff') {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    $days = (int)($_GET['days'] ?? 30);
    $since = date('Y-m-d', strtotime("-$days days"));
    $stmt = $mysqli->prepare('SELECT DAYOFWEEK(appointment_date) as dow, COUNT(*) as cnt FROM appointments WHERE appointment_date >= ? AND status IN ("pending", "confirmed", "completed") GROUP BY dow ORDER BY cnt DESC');
    $stmt->bind_param('s', $since);
    $stmt->execute();
    $busiestDays = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $stmt = $mysqli->prepare('SELECT p.name, COUNT(*) as cnt FROM appointments a JOIN procedures p ON a.procedure_id = p.id WHERE a.appointment_date >= ? AND a.status IN ("pending", "confirmed", "completed") GROUP BY a.procedure_id ORDER BY cnt DESC LIMIT 10');
    $stmt->bind_param('s', $since);
    $stmt->execute();
    $commonProcedures = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    echo json_encode(['success' => true, 'since' => $since, 'busiest_days' => $busiestDays, 'common_procedures' => $commonProcedures]);
    exit;
}

// --- Audit log (admin only) ---
if ($action === 'get_audit_log') {
    requireAuthAPI();
    if ($_SESSION['role'] !== 'admin') {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    $actor = $_GET['actor_user_id'] ?? null;
    $entity = $_GET['entity'] ?? null;
    $from = $_GET['from'] ?? null;
    $to = $_GET['to'] ?? null;
    $limit = min(500, (int)($_GET['limit'] ?? 100));
    $sql = 'SELECT l.*, u.email as actor_email FROM audit_logs l LEFT JOIN users u ON l.actor_user_id = u.id WHERE 1=1';
    $params = []; $types = '';
    if ($actor !== null && $actor !== '') {
        $sql .= ' AND l.actor_user_id = ?';
        $params[] = $actor;
        $types .= 'i';
    }
    if ($entity !== null && $entity !== '') {
        $sql .= ' AND l.entity = ?';
        $params[] = $entity;
        $types .= 's';
    }
    if ($from) {
        $sql .= ' AND l.created_at >= ?';
        $params[] = $from;
        $types .= 's';
    }
    if ($to) {
        $sql .= ' AND l.created_at <= ?';
        $params[] = $to;
        $types .= 's';
    }
    $sql .= ' ORDER BY l.created_at DESC LIMIT ' . $limit;
    $stmt = $mysqli->prepare($sql);
    if ($params) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $logs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    echo json_encode(['success' => true, 'logs' => $logs]);
    exit;
}

// --- Reschedule appointment ---
if ($action === 'reschedule_appointment') {
    requireAuthAPI();
    $data = json_decode(file_get_contents('php://input'), true);
    $appointmentId = (int)($data['appointment_id'] ?? 0);
    $newDate = $data['appointment_date'] ?? '';
    $newTime = $data['appointment_time'] ?? '';
    if (!$appointmentId || !$newDate || !$newTime) {
        echo json_encode(['success' => false, 'message' => 'Missing appointment_id, appointment_date, or appointment_time']);
        exit;
    }
    $stmt = $mysqli->prepare('SELECT user_id FROM appointments WHERE id = ? AND status IN ("pending", "confirmed")');
    $stmt->bind_param('i', $appointmentId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        echo json_encode(['success' => false, 'message' => 'Appointment not found or cannot be rescheduled']);
        exit;
    }
    $isOwner = ($_SESSION['role'] === 'patient' && (int)$row['user_id'] === (int)$_SESSION['user_id']);
    $isStaff = in_array($_SESSION['role'], ['admin', 'staff']);
    if (!$isOwner && !$isStaff) {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    $check = $mysqli->prepare('SELECT id FROM appointments WHERE appointment_date = ? AND appointment_time = ? AND status IN ("pending", "confirmed") AND id != ?');
    $check->bind_param('ssi', $newDate, $newTime, $appointmentId);
    $check->execute();
    if ($check->get_result()->num_rows > 0) {
        $check->close();
        echo json_encode(['success' => false, 'message' => 'Time slot already booked']);
        exit;
    }
    $check->close();
    $stmt = $mysqli->prepare('UPDATE appointments SET appointment_date = ?, appointment_time = ? WHERE id = ?');
    $stmt->bind_param('ssi', $newDate, $newTime, $appointmentId);
    if ($stmt->execute()) {
        audit_log($_SESSION['user_id'], 'appointment_rescheduled', 'appointment', $appointmentId, json_encode(['date' => $newDate, 'time' => $newTime]));
        $nStmt = $mysqli->prepare('INSERT INTO notifications (user_id, appointment_id, type, title, message, status, sent_at) VALUES (?, ?, "appointment_rescheduled", "Appointment Rescheduled", ?, "unread", NOW())');
        $msg = "Your appointment has been rescheduled to $newDate at $newTime.";
        $nStmt->bind_param('iis', $row['user_id'], $appointmentId, $msg);
        @$nStmt->execute();
        @$nStmt->close();
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to reschedule']);
    }
    $stmt->close();
    exit;
}

// --- Cancel appointment ---
if ($action === 'cancel_appointment') {
    requireAuthAPI();
    $data = json_decode(file_get_contents('php://input'), true);
    $appointmentId = (int)($data['appointment_id'] ?? 0);
    $reason = $data['reason'] ?? '';
    if (!$appointmentId) {
        echo json_encode(['success' => false, 'message' => 'appointment_id required']);
        exit;
    }
    $stmt = $mysqli->prepare('SELECT user_id FROM appointments WHERE id = ? AND status IN ("pending", "confirmed")');
    $stmt->bind_param('i', $appointmentId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        echo json_encode(['success' => false, 'message' => 'Appointment not found or already cancelled/completed']);
        exit;
    }
    $isOwner = ($_SESSION['role'] === 'patient' && (int)$row['user_id'] === (int)$_SESSION['user_id']);
    $isStaff = in_array($_SESSION['role'], ['admin', 'staff']);
    if (!$isOwner && !$isStaff) {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    $note = $reason ? "\nCancel reason: " . $reason : '';
    $stmt = $mysqli->prepare('UPDATE appointments SET status = "cancelled", notes = CONCAT(IFNULL(notes,""), ?) WHERE id = ?');
    $stmt->bind_param('si', $note, $appointmentId);
    if ($stmt->execute()) {
        audit_log($_SESSION['user_id'], 'appointment_cancelled', 'appointment', $appointmentId, $reason ? json_encode(['reason' => $reason]) : null);
        $nStmt = $mysqli->prepare('INSERT INTO notifications (user_id, appointment_id, type, title, message, status, sent_at) VALUES (?, ?, "appointment_cancelled", "Appointment Cancelled", ?, "unread", NOW())');
        $msg = "Your appointment has been cancelled." . ($reason ? " Reason: " . $reason : '');
        $nStmt->bind_param('iis', $row['user_id'], $appointmentId, $msg);
        @$nStmt->execute();
        @$nStmt->close();
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to cancel']);
    }
    $stmt->close();
    exit;
}

// --- Notifications ---
if ($action === 'get_notifications') {
    requireAuthAPI();
    $stmt = $mysqli->prepare('SELECT id, appointment_id, type, title, message, status, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 50');
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    echo json_encode(['success' => true, 'notifications' => $list]);
    exit;
}

if ($action === 'mark_notification_read') {
    requireAuthAPI();
    $data = json_decode(file_get_contents('php://input'), true);
    $id = (int)($data['notification_id'] ?? 0);
    if (!$id) {
        echo json_encode(['success' => false, 'message' => 'notification_id required']);
        exit;
    }
    $stmt = $mysqli->prepare('UPDATE notifications SET status = "read" WHERE id = ? AND user_id = ?');
    $stmt->bind_param('ii', $id, $_SESSION['user_id']);
    if ($stmt->execute() && $stmt->affected_rows) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Notification not found']);
    }
    $stmt->close();
    exit;
}

// --- Treatment records (dentist / staff / admin) ---
if ($action === 'add_treatment_record') {
    requireAuthAPI();
    if (!in_array($_SESSION['role'], ['admin', 'dentist', 'staff'])) {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    $data = json_decode(file_get_contents('php://input'), true);
    $patientId = (int)($data['patient_id'] ?? 0);
    $procedureId = !empty($data['procedure_id']) ? (int)$data['procedure_id'] : null;
    $recordDate = $data['record_date'] ?? date('Y-m-d');
    $procedureName = $data['procedure_name'] ?? '';
    $toothArea = $data['tooth_area'] ?? '';
    $notes = $data['notes'] ?? '';
    if (!$patientId) {
        echo json_encode(['success' => false, 'message' => 'patient_id required']);
        exit;
    }
    $dentistId = $_SESSION['role'] === 'dentist' ? $_SESSION['user_id'] : ($data['dentist_id'] ?? $_SESSION['user_id']);
    if ($procedureId !== null) {
        $stmt = $mysqli->prepare('INSERT INTO treatment_records (patient_id, dentist_id, procedure_id, record_date, procedure_name, tooth_area, notes) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('iiissss', $patientId, $dentistId, $procedureId, $recordDate, $procedureName, $toothArea, $notes);
    } else {
        $stmt = $mysqli->prepare('INSERT INTO treatment_records (patient_id, dentist_id, record_date, procedure_name, tooth_area, notes) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('iissss', $patientId, $dentistId, $recordDate, $procedureName, $toothArea, $notes);
    }
    if ($stmt->execute()) {
        $tid = $mysqli->insert_id;
        audit_log($_SESSION['user_id'], 'treatment_added', 'treatment_record', $tid, json_encode(['patient_id' => $patientId]));
        echo json_encode(['success' => true, 'treatment_id' => $tid]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to add treatment record']);
    }
    $stmt->close();
    exit;
}

if ($action === 'get_patient_profile') {
    requireAuthAPI();
    if (!in_array($_SESSION['role'], ['admin', 'dentist', 'staff'])) {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    $patientId = (int)($_GET['patient_id'] ?? 0);
    if (!$patientId) {
        echo json_encode(['success' => false, 'message' => 'patient_id required']);
        exit;
    }
    $stmt = $mysqli->prepare('SELECT id, email, full_name, phone, date_of_birth, profile_picture, created_at FROM users WHERE id = ? AND role = "patient"');
    $stmt->bind_param('i', $patientId);
    $stmt->execute();
    $patient = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$patient) {
        echo json_encode(['success' => false, 'message' => 'Patient not found']);
        exit;
    }
    $stmt = $mysqli->prepare('SELECT * FROM treatment_records WHERE patient_id = ? ORDER BY record_date DESC, id DESC');
    $stmt->bind_param('i', $patientId);
    $stmt->execute();
    $treatments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $stmt = $mysqli->prepare('SELECT * FROM health_questionnaires WHERE user_id = ? ORDER BY submitted_at DESC LIMIT 1');
    $stmt->bind_param('i', $patientId);
    $stmt->execute();
    $questionnaire = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $stmt = $mysqli->prepare('SELECT removed_teeth FROM patient_dental_chart WHERE user_id = ?');
    $stmt->bind_param('i', $patientId);
    $stmt->execute();
    $chart = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $removedTeeth = $chart ? json_decode($chart['removed_teeth'] ?? '[]', true) : [];
    $stmt = $mysqli->prepare('SELECT a.*, p.name as procedure_name FROM appointments a JOIN procedures p ON a.procedure_id = p.id WHERE a.user_id = ? ORDER BY a.appointment_date DESC, a.appointment_time DESC LIMIT 50');
    $stmt->bind_param('i', $patientId);
    $stmt->execute();
    $appointments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    echo json_encode(['success' => true, 'patient' => $patient, 'treatments' => $treatments, 'questionnaire' => $questionnaire, 'removed_teeth' => $removedTeeth, 'appointments' => $appointments]);
    exit;
}

// --- Admin: user management ---
if ($action === 'admin_get_users') {
    requireAuthAPI();
    if ($_SESSION['role'] !== 'admin') {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    $stmt = $mysqli->prepare('SELECT id, email, full_name, phone, role, created_at FROM users ORDER BY role, full_name');
    $stmt->execute();
    $users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    echo json_encode(['success' => true, 'users' => $users]);
    exit;
}

if ($action === 'admin_create_user') {
    requireAuthAPI();
    if ($_SESSION['role'] !== 'admin') {
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    $data = json_decode(file_get_contents('php://input'), true);
    $email = trim($data['email'] ?? '');
    $password = $data['password'] ?? '';
    $fullName = trim($data['full_name'] ?? '');
    $role = $data['role'] ?? 'staff';
    if (!in_array($role, ['staff', 'dentist'])) {
        echo json_encode(['success' => false, 'message' => 'Role must be staff or dentist']);
        exit;
    }
    if (!$email || !$password || !$fullName) {
        echo json_encode(['success' => false, 'message' => 'Email, password, and full name required']);
        exit;
    }
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $mysqli->prepare('INSERT INTO users (email, password_hash, full_name, role) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('ssss', $email, $passwordHash, $fullName, $role);
    if ($stmt->execute()) {
        $uid = $mysqli->insert_id;
        audit_log($_SESSION['user_id'], 'user_created', 'user', $uid, json_encode(['email' => $email, 'role' => $role]));
        echo json_encode(['success' => true, 'user_id' => $uid]);
    } else {
        if ($mysqli->errno === 1062) echo json_encode(['success' => false, 'message' => 'Email already registered']);
        else echo json_encode(['success' => false, 'message' => 'Failed to create user']);
    }
    $stmt->close();
    exit;
}

echo json_encode(['success' => false, 'error' => 'Invalid action']);
?>
