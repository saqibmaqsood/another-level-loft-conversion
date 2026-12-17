<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../panel/includes/db.php';

try {
    $db = getDB();
    $siteId = 1;

    // 1. Fetch all active booked slots (excluding cancelled/lost/spam) across the central system
    $stmt = $db->query("
        SELECT preferred_date, preferred_slot
        FROM bookings 
        WHERE LOWER(status) NOT IN ('cancelled', 'lost', 'spam') 
          AND preferred_date IS NOT NULL 
          AND preferred_date != ''
        GROUP BY preferred_date, preferred_slot
    ");
    $slots = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $bookedList = [];
    foreach ($slots as $row) {
        $bookedList[] = [
            'date' => $row['preferred_date'],
            'slot' => $row['preferred_slot']
        ];
    }

    // 2. Include admin-blocked holidays / vacation dates (site_id = 0 means All Websites)
    try {
        $blkStmt = $db->prepare("
            SELECT block_date, slot
            FROM blocked_dates
            WHERE site_id = 0 OR site_id = ?
        ");
        $blkStmt->execute([$siteId]);
        foreach ($blkStmt->fetchAll(PDO::FETCH_ASSOC) as $blk) {
            if (strcasecmp($blk['slot'], 'All Day') === 0) {
                $bookedList[] = ['date' => $blk['block_date'], 'slot' => 'Morning'];
                $bookedList[] = ['date' => $blk['block_date'], 'slot' => 'Afternoon'];
            } else {
                $bookedList[] = ['date' => $blk['block_date'], 'slot' => $blk['slot']];
            }
        }
    } catch (Throwable $e) {
        // Ignore if blocked_dates table does not exist yet
    }

    echo json_encode([
        'success' => true,
        'booked_slots' => $bookedList
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Unable to fetch availability at this time.'
    ]);
}
