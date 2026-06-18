<?php
session_start();

// Log the logout before destroying the session
$logUser    = $_SESSION['loggedInUser'] ?? 'Unknown';
$logRole    = $_SESSION['role'] ?? 'unknown';

try {
    require_once __DIR__ . '/../config/db.php';
    $logAction  = 'LOGOUT';
    $logDetails = 'User logged out from the system';
    $logTime    = date('Y-m-d H:i:s');
    $logStmt = $conn->prepare("INSERT INTO activity_logs (user, role, action, details, timestamp) VALUES (?, ?, ?, ?, ?)");
    if ($logStmt) {
        $logStmt->bind_param("sssss", $logUser, $logRole, $logAction, $logDetails, $logTime);
        $logStmt->execute();
        $logStmt->close();
    }
} catch (Exception $e) {
    // If DB fails, still log out safely
}

session_unset();
session_destroy();

header("Location: login.php");
exit();
?>
