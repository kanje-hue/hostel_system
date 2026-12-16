<?php
require_once __DIR__ . '/../config/auth_check.php';
protectPage('matron');
header('Location: /hostel_system/admin/appoint_leaders.php');
exit();
