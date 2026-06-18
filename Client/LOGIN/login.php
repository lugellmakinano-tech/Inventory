<?php
session_start();

require_once __DIR__ . '/../../config/db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $identifier = $_POST['identifier'];
    $password = $_POST['password'];

    $sql = "SELECT * FROM client_accounts WHERE email = ? OR phone = ? LIMIT 1";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ss", $identifier, $identifier);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {

        if ($password === $row['password']) {

            $_SESSION['user_id'] = $row['id'];
            $_SESSION['username'] = $row['name'];
            $_SESSION['email'] = $row['email'];

            // 👇 ALWAYS CLIENT
            $_SESSION['role'] = 'client';

            $returnTo = $_GET['returnTo'] ?? "../HOME PAGE/Homepage.html";
            if (!preg_match('/^(\/EME\/Client\/|https?:\/\/localhost\/EME\/Client\/|\.\.\/)/', $returnTo)) {
                $returnTo = "../HOME PAGE/Homepage.html";
            }

            $identifierForJs = json_encode($identifier);
            $nameForJs = json_encode($row['name']);
            $redirectTo = json_encode($returnTo);
            echo "<script>
                localStorage.setItem('userLoggedIn', 'true');
                localStorage.setItem('currentUser', $identifierForJs);
                localStorage.setItem('currentUserName', $nameForJs);
                sessionStorage.setItem('userLoggedIn', 'true');
                window.location.href = $redirectTo;
            </script>";
            exit();

        } else {
            $error = "Invalid password";
        }

    } else {
        $error = "Account not found";
    }
}

$conn->close();
?>





<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Client Login - The Palag Group</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Space+Grotesk:wght@500;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../global-styles.css">
  <link rel="stylesheet" href="login css.css">
</head>
<body>
  <header class="site-header no-header-logo">
    <nav class="site-nav auth-only-nav">
      <a href="./login.php?tab=login" class="login-btn">Login</a>
      <a href="./login.php?tab=signup" class="login-btn signup-btn">Sign Up</a>
    </nav>
  </header>

  <div class="auth-container">
    <!-- Left Side - Forms -->
    <div class="auth-left">
      <div class="form-wrapper">
        <div class="tabs">
          <button class="tab-btn active" data-tab="login">Login</button>
          <button class="tab-btn" data-tab="signup">Sign Up</button>
        </div>

        <!-- Login Form -->
        <div class="tab-content active" id="login-tab">
          <h2>Welcome Back</h2>
          <p class="tab-subtitle">Enter your credentials to access your account</p>

          <form class="auth-form" method="POST" action="login.php">

           <div class="error-message" style="color:red; margin-bottom:10px;">
             <?php if (isset($error)) echo $error; ?>
           </div>

            

            <div class="form-group">
                 <label>Email or Phone</label>
                 <input type="text" name="identifier" required placeholder="Enter your email or phone number">
            </div>

            <div class="form-group">
                 <label>Password</label>
                 <input type="password" name="password" required placeholder="Enter your password">
            </div>

            <div class="form-options">
              <label class="remember-me">
                <input type="checkbox">
                <span>Remember me</span>
              </label>
              <a href="#" class="forgot-password">Forgot Password?</a>
            </div>

            <button type="submit" class="submit-btn">Confirm Sign In</button>

          </form>


        </div>

        <!-- Sign Up Form -->
<div class="tab-content" id="signup-tab">

  <h2>Create Account</h2>
  <p class="tab-subtitle">Join The Palag Group community</p>

  <form class="auth-form" method="POST" action="../signup.php">

    <div class="form-group">
      <label>Full Name</label>
      <input type="text" name="name" required placeholder="Enter your full name">
    </div>

    <div class="form-group">
      <label>Email or Phone</label>
      <input type="text" name="identifier" required placeholder="Enter your email or phone number">
    </div>

    <div class="form-group">
      <label>Password</label>
      <input type="password" name="password" required placeholder="Create your password">
    </div>

    <div class="form-group">
      <label>Confirm Password</label>
      <input type="password" name="confirm_password" required placeholder="Confirm your password">
    </div>

    <button type="submit" class="submit-btn">Create Account</button>

  </form>

</div>
      </div>
    </div>

    <!-- Right Side - Logo -->
    <div class="auth-right">
      <div class="logo-section">
        <img src="../logo with line of golds.png" alt="The Palag Group Logo" class="logo-img">
        <h1>The PALAG Group Inc.</h1>
        <p>Smart Vending Solutions for Modern Business</p>
      </div>
    </div>
  </div>

  
  <script>
    const params = new URLSearchParams(window.location.search);
    const returnTo = params.get('returnTo') || '../HOME PAGE/Homepage.html';

    function showTab(tabName) {
      document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.tab === tabName);
      });
      document.querySelectorAll('.tab-content').forEach(content => {
        content.classList.toggle('active', content.id === `${tabName}-tab`);
      });
    }

    document.querySelectorAll('.tab-btn').forEach(btn => {
      btn.addEventListener('click', () => showTab(btn.dataset.tab));
    });

    if (params.get('tab') === 'signup') {
      showTab('signup');
    }

    

  </script>
</body>
</html>

