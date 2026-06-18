<?php

require_once __DIR__ . '/../config/db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $name = $_POST['name'];
    $identifier = $_POST['identifier'];
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    if ($password != $confirm_password) {
        die("Passwords do not match");
    }

    $email = "";
    $phone = "";

    // detect if email or phone
    if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
    $email = $identifier;
    } else {
    $phone = $identifier;
    } 
    $sql = "INSERT INTO client_accounts (name, email, phone, password)
            VALUES (?, ?, ?, ?)";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ssss", $name, $email, $phone, $password);

    // ADD IT HERE ↓↓↓
    if ($stmt->execute()) {

        echo "
        <script>
            alert('Account created successfully!');
            window.location.href='LOGIN/login.php';
        </script>
        ";
        exit();

    } else {
        echo "Signup failed";
    }
}

$conn->close();

?>
