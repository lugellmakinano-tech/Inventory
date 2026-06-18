<?php
session_start();

// --- LOG TIME OUT ---
if (!empty($_SESSION['loggedInUser'])) {
    require_once __DIR__ . '/../config/db.php';

    $logUser      = $_SESSION['loggedInUser'];
    $logRole      = $_SESSION['role'] ?? 'admin';
    $logAction    = 'TIME_OUT';
    $logDetails   = ucfirst($logRole) . ' "' . $logUser . '" logged out.';
    $logTimestamp = date('Y-m-d H:i:s');

    $conn->query("CREATE TABLE IF NOT EXISTS activity_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user VARCHAR(255) NOT NULL,
        role VARCHAR(100) NOT NULL,
        action VARCHAR(200) NOT NULL,
        details TEXT,
        timestamp DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $logStmt = $conn->prepare("INSERT INTO activity_logs (user, role, action, details, timestamp) VALUES (?, ?, ?, ?, ?)");
    if ($logStmt) {
        $logStmt->bind_param("sssss", $logUser, $logRole, $logAction, $logDetails, $logTimestamp);
        $logStmt->execute();
        $logStmt->close();
    }
}
// --- END LOG TIME OUT ---

session_unset();
session_destroy();

header("Location: login.php");
exit();
?>