<?php
/**
 * Audit logging for RA 10173 compliance.
 * Call audit_log() after key actions (appointment create/update, treatment add, etc.).
 */
require_once __DIR__ . '/db.php';

/**
 * Log an action to audit_logs.
 * @param int|null $actor_user_id User who performed the action (null if system)
 * @param string $action e.g. 'appointment_created', 'appointment_cancelled', 'treatment_added'
 * @param string $entity e.g. 'appointment', 'patient', 'treatment_record'
 * @param int|null $entity_id ID of the affected record
 * @param string|null $details Optional JSON or text details
 */
function audit_log($actor_user_id, $action, $entity, $entity_id = null, $details = null) {
    global $mysqli;
    $stmt = $mysqli->prepare('INSERT INTO audit_logs (actor_user_id, action, entity, entity_id, details) VALUES (?, ?, ?, ?, ?)');
    $stmt->bind_param('issis', $actor_user_id, $action, $entity, $entity_id, $details);
    @$stmt->execute();
    @$stmt->close();
}
