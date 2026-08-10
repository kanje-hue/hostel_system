<?php
$host = 'localhost';
$dbname = 'hostel_system';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    // Removed the echo statement that was displaying "Database connected successfully"
} catch(PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}
?>