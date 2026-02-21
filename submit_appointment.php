<?php
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: book-appointment.html');
    exit;
}

$full_name = trim($_POST['full_name'] ?? '');
$email = trim($_POST['email'] ?? '');
$phone = trim($_POST['phone'] ?? '');
$preferred_date = trim($_POST['preferred_date'] ?? '');
$preferred_time = trim($_POST['preferred_time'] ?? '');
$message = trim($_POST['message'] ?? '');

if ($full_name === '' || $email === '' || $phone === '' || $preferred_date === '' || $preferred_time === '') {
    http_response_code(422);
    echo 'Please complete all required fields.';
    exit;
}

$stmt = $mysqli->prepare(
    'INSERT INTO appointments (full_name, email, phone, preferred_date, preferred_time, message, mode, status)
     VALUES (?, ?, ?, ?, ?, ?, "online", "pending")'
);

if (!$stmt) {
    http_response_code(500);
    echo 'Failed to prepare database statement.';
    exit;
}

$stmt->bind_param('ssssss', $full_name, $email, $phone, $preferred_date, $preferred_time, $message);

if (!$stmt->execute()) {
    http_response_code(500);
    echo 'Failed to save appointment request.';
    $stmt->close();
    exit;
}

$stmt->close();
$mysqli->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Appointment Submitted</title>
  <link rel="stylesheet" href="styles.css?v=5.0" />
</head>
<body>
  <main class="section">
    <div class="container" style="max-width:680px;">
      <article class="panel">
        <h1 class="section-title">Appointment Request Submitted</h1>
        <p>Your request has been saved successfully. Diccion Cabral Dental Clinic will review your selected schedule and contact you soon.</p>
        <p style="margin-top:1rem;"><a href="book-appointment.html" class="btn btn-primary">Back to Booking Page</a></p>
      </article>
    </div>
  </main>
</body>
</html>