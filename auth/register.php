<?php
// ============================================
// OLD REGISTER.PHP - Now redirects to new flow
// ============================================
session_start();

// Send users to the new verify identity step
header('Location: verify_identity.php');
exit();
