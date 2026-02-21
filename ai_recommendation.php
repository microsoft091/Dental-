<?php
/**
 * AI-assisted appointment slot recommendation (rule-based, explainable).
 * No medical diagnosis or treatment advice. Inputs: patient history, preferences, clinic availability.
 * Output: top 3–5 slots with reasons.
 */
require_once __DIR__ . '/db.php';

/**
 * Get recommended time slots for a patient and procedure.
 * @param object $mysqli
 * @param int $userId Patient user_id
 * @param int $procedureId
 * @param string|null $preferredDate Y-m-d (optional)
 * @param array|null $preferredDaysOfWeek 0-6 (optional)
 * @return array [ ['date' => '', 'time' => '', 'score' => int, 'reasons' => []], ... ]
 */
function get_recommended_slots($mysqli, $userId, $procedureId, $preferredDate = null, $preferredDaysOfWeek = null) {
    $candidates = [];
    
    // Get procedure duration
    $stmt = $mysqli->prepare('SELECT duration_minutes FROM procedures WHERE id = ?');
    $stmt->bind_param('i', $procedureId);
    $stmt->execute();
    $proc = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $duration = $proc['duration_minutes'] ?? 30;
    
    // Patient history: past appointment days and times
    $stmt = $mysqli->prepare('SELECT appointment_date, appointment_time, status FROM appointments WHERE user_id = ? AND status IN ("completed", "confirmed") ORDER BY appointment_date DESC LIMIT 20');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $history = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    $preferredTimes = [];
    $preferredDays = [];
    foreach ($history as $h) {
        $preferredTimes[] = date('H:i', strtotime($h['appointment_time']));
        $preferredDays[] = (int)date('w', strtotime($h['appointment_date']));
    }
    
    // No-show pattern (avoid slots similar to when patient no-showed)
    $stmt = $mysqli->prepare('SELECT appointment_date, appointment_time FROM appointments WHERE user_id = ? AND status = "no_show"');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $noShows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    $noShowTimes = array_map(function ($n) { return date('H:i', strtotime($n['appointment_time'])); }, $noShows);
    
    // Build candidate slots: next 14 days from today or from preferred date
    $start = $preferredDate ? new DateTime($preferredDate) : new DateTime();
    if ($start < new DateTime('today')) {
        $start = new DateTime('today');
    }
    $end = (clone $start)->modify('+14 days');
    
    $defaultSlots = ['09:00', '09:30', '10:00', '10:30', '11:00', '11:30', '14:00', '14:30', '15:00', '15:30', '16:00', '16:30', '17:00', '17:30'];
    
    for ($d = clone $start; $d < $end; $d->modify('+1 day')) {
        $dateStr = $d->format('Y-m-d');
        $dayOfWeek = (int)$d->format('w');
        
        // Get availability for this date
        $stmt = $mysqli->prepare('SELECT available_slots FROM clinic_availability WHERE date = ? AND is_available = 1');
        $stmt->bind_param('s', $dateStr);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        $slots = $row ? json_decode($row['available_slots'], true) : $defaultSlots;
        if (!is_array($slots)) $slots = $defaultSlots;
        
        // Booked slots for this date
        $stmt = $mysqli->prepare('SELECT appointment_time FROM appointments WHERE appointment_date = ? AND status IN ("pending", "confirmed")');
        $stmt->bind_param('s', $dateStr);
        $stmt->execute();
        $booked = [];
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $b) {
            $booked[] = date('H:i', strtotime($b['appointment_time']));
        }
        $stmt->close();
        
        foreach ($slots as $time) {
            $timeStr = is_string($time) ? $time : date('H:i', strtotime($time));
            if (in_array($timeStr, $booked)) continue;
            
            $score = 50; // base
            $reasons = [];
            
            // Prefer same time as past visits
            if (in_array($timeStr, $preferredTimes)) {
                $score += 20;
                $reasons[] = 'Matches your usual appointment time';
            }
            // Prefer same day of week
            if (in_array($dayOfWeek, $preferredDays)) {
                $score += 15;
                $reasons[] = 'Matches your preferred weekday';
            }
            if ($preferredDaysOfWeek && in_array($dayOfWeek, $preferredDaysOfWeek)) {
                $score += 10;
                $reasons[] = 'Matches your selected preferred day';
            }
            // Avoid no-show times
            if (in_array($timeStr, $noShowTimes)) {
                $score -= 25;
                $reasons[] = 'Previously missed a similar time';
            }
            // Prefer morning (often more available)
            if (strtotime($timeStr) < strtotime('12:00')) {
                $score += 5;
                if (empty($reasons)) $reasons[] = 'Morning slot';
            }
            
            $candidates[] = [
                'date' => $dateStr,
                'time' => $timeStr,
                'score' => max(0, $score),
                'reasons' => $reasons ?: ['Available slot']
            ];
        }
    }
    
    // Sort by score desc, then date, then time
    usort($candidates, function ($a, $b) {
        if ($b['score'] !== $a['score']) return $b['score'] - $a['score'];
        if ($a['date'] !== $b['date']) return strcmp($a['date'], $b['date']);
        return strcmp($a['time'], $b['time']);
    });
    
    return array_slice($candidates, 0, 5);
}
