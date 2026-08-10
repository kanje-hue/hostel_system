<?php
require_once '../../config/database.php';
session_start();

header('Content-Type: application/json');

$search = isset($_GET['q']) ? trim($_GET['q']) : '';

if(strlen($search) < 2) {
    echo json_encode([]);
    exit();
}

try {
    $stmt = $pdo->prepare("
        SELECT s.id, s.full_name, s.reg_number, s.national_id, s.phone, 
               s.guardian_name, s.guardian_phone, s.gender,
               r.room_number, r.floor, 
               s.is_blocked, s.has_health_complications, s.physical_disability
        FROM students s
        LEFT JOIN rooms r ON s.room_id = r.id
        WHERE s.full_name LIKE ? 
           OR s.reg_number LIKE ? 
           OR s.national_id LIKE ? 
           OR s.phone LIKE ?
           OR s.guardian_phone LIKE ?
           OR s.guardian_name LIKE ?
        ORDER BY s.full_name
        LIMIT 20
    ");
    $search_param = "%$search%";
    $stmt->execute([$search_param, $search_param, $search_param, $search_param, $search_param, $search_param]);
    $results = $stmt->fetchAll();
    
    echo json_encode($results);
} catch(PDOException $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
?>