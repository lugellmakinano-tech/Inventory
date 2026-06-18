<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*
|-------------------------------------------------
| REQUIRE LOGIN
|-------------------------------------------------
*/
function requireLogin() {
    if (!isset($_SESSION['loggedInUser'])) {
        header("Location: ../Login/login.php");
        exit();
    }
}

/*
|-------------------------------------------------
| REQUIRE ROLE (OWNER / ADMIN / ANY ROLE)
|-------------------------------------------------
*/
function requireRole($allowedRoles = []) {
    if (!isset($_SESSION['role'])) {
        header("Location: ../Login/login.php");
        exit();
    }

    if (!empty($allowedRoles) && !in_array($_SESSION['role'], $allowedRoles)) {
        header("Location: ../unauthorized.php");
        exit();
    }
}
?>