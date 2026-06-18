<?php
session_start();

// Harden session cookies
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');
// Only set secure if you are using HTTPS
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    ini_set('session.cookie_secure', '1');
}

require_once __DIR__ . '/../config/db.php';

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST['username'] ?? '');
    $password = (string)($_POST['password'] ?? '');
    $role     = trim($_POST['role'] ?? '');

    $allowed_roles = ["admin", "owner"];

    // Basic validation
    if ($username === '' || $password === '' || $role === '') {
        $error = "Please fill in all fields.";
    } elseif (!in_array($role, $allowed_roles, true)) {
        $error = "Invalid role.";
    } else {
        // Rate limit (simple per-IP, per-session fallback)
        $rateKey = 'login_attempts_' . md5($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $now = time();
        $windowSeconds = 15 * 60; // 15 minutes
        $maxAttempts = 10;

        if (!isset($_SESSION[$rateKey])) {
            $_SESSION[$rateKey] = ['count' => 0, 'first' => $now];
        }
        if ($now - (int)$_SESSION[$rateKey]['first'] > $windowSeconds) {
            $_SESSION[$rateKey] = ['count' => 0, 'first' => $now];
        }
        if ((int)$_SESSION[$rateKey]['count'] >= $maxAttempts) {
            $error = "Too many login attempts. Please try again later.";
        } else {
            // Fetch user
            $sql = "SELECT username, role, password FROM admin_accounts WHERE username = ? AND role = ? LIMIT 1";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                $error = "Database error. Please try again later.";
            } else {
                $stmt->bind_param("ss", $username, $role);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($row = $result->fetch_assoc()) {
                    $stored = $row['password'];

                    // Support both legacy plaintext and proper hashes.
                    $passwordOk = false;
                    if (is_string($stored) && $stored !== '' && preg_match('/^\$2y\$|^\$2b\$|^\$2a\$/', $stored)) {
                        $passwordOk = password_verify($password, $stored);
                        // Optional: upgrade hash if needed handled by password_needs_rehash()
                        if ($passwordOk && password_needs_rehash($stored, PASSWORD_DEFAULT)) {
                            $newHash = password_hash($password, PASSWORD_DEFAULT);
                            $upd = $conn->prepare("UPDATE admin_accounts SET password = ? WHERE username = ? AND role = ?");
                            if ($upd) {
                                $upd->bind_param("sss", $newHash, $row['username'], $row['role']);
                                $upd->execute();
                                $upd->close();
                            }
                        }
                    } else {
                        // Legacy: exact match (will be replaced once you migrate to hashes)
                        $passwordOk = hash_equals((string)$stored, $password);
                        // If legacy matches, upgrade to hash
                        if ($passwordOk) {
                            $newHash = password_hash($password, PASSWORD_DEFAULT);
                            $upd = $conn->prepare("UPDATE admin_accounts SET password = ? WHERE username = ? AND role = ?");
                            if ($upd) {
                                $upd->bind_param("sss", $newHash, $row['username'], $row['role']);
                                $upd->execute();
                                $upd->close();
                            }
                        }
                    }

                    if ($passwordOk) {
                        // Prevent session fixation
                        session_regenerate_id(true);

                        $_SESSION['loggedInUser'] = $row['username'];
                        $_SESSION['role'] = $row['role'];

                        // reset attempts on success
                        $_SESSION[$rateKey] = ['count' => 0, 'first' => $now];

                        // --- LOG TIME IN ---
                        $logUser      = $row['username'];
                        $logRole      = $row['role'];
                        $logAction    = 'TIME_IN';
                        $logDetails   = ucfirst($row['role']) . ' "' . $row['username'] . '" logged in.';
                        $logTimestamp = date('Y-m-d H:i:s');

                        $ensureLog = $conn->query("CREATE TABLE IF NOT EXISTS activity_logs (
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
                        // --- END LOG TIME IN ---

                        if ($row['role'] === 'owner') {
                            header("Location: ../Owner/Monitoring.html");
                        } else {
                            header("Location: ../Dashboard/Dashboard.php");
                        }
                        exit();
                    }

                    $error = "Invalid username or password.";
                } else {
                    $error = "Invalid username or password.";
                }

                $stmt->close();
            }

            // count attempts on failure
            $_SESSION[$rateKey]['count'] = (int)$_SESSION[$rateKey]['count'] + 1;
        }
    }
}

?>


<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Palag Group Login</title>
  <link rel="stylesheet" href="login_stylesheet.css">
  <link rel="stylesheet" href="../admin-theme.css">
</head>
<body class="login-body">
  <div class="page">
    <svg class="waves-bg" viewBox="0 0 1440 900" preserveAspectRatio="xMidYMid slice">
      <defs>
        <linearGradient id="wg0" x1="0%" y1="0%" x2="100%" y2="0%">
          <stop offset="0%" stop-color="hsl(43,90%,60%)" stop-opacity="0"/>
          <stop offset="20%" stop-color="hsl(43,90%,60%)" stop-opacity="0.55"/>
          <stop offset="50%" stop-color="hsl(43,85%,55%)" stop-opacity="0.7"/>
          <stop offset="80%" stop-color="hsl(43,90%,60%)" stop-opacity="0.55"/>
          <stop offset="100%" stop-color="hsl(43,90%,60%)" stop-opacity="0"/>
        </linearGradient> 
        <linearGradient id="wg1" x1="0%" y1="0%" x2="100%" y2="0%">
          <stop offset="0%" stop-color="hsl(43,90%,60%)" stop-opacity="0"/>
          <stop offset="20%" stop-color="hsl(43,90%,60%)" stop-opacity="0.4"/>
          <stop offset="50%" stop-color="hsl(43,85%,55%)" stop-opacity="0.52"/>
          <stop offset="80%" stop-color="hsl(43,90%,60%)" stop-opacity="0.4"/>
          <stop offset="100%" stop-color="hsl(43,90%,60%)" stop-opacity="0"/>
        </linearGradient>
        <linearGradient id="wg2" x1="0%" y1="0%" x2="100%" y2="0%">
          <stop offset="0%" stop-color="hsl(43,90%,60%)" stop-opacity="0"/>
          <stop offset="20%" stop-color="hsl(43,90%,60%)" stop-opacity="0.3"/>
          <stop offset="50%" stop-color="hsl(43,85%,55%)" stop-opacity="0.39"/>
          <stop offset="80%" stop-color="hsl(43,90%,60%)" stop-opacity="0.3"/>
          <stop offset="100%" stop-color="hsl(43,90%,60%)" stop-opacity="0"/>
        </linearGradient>
        <linearGradient id="wg3" x1="0%" y1="0%" x2="100%" y2="0%">
          <stop offset="0%" stop-color="hsl(43,90%,60%)" stop-opacity="0"/>
          <stop offset="20%" stop-color="hsl(43,90%,60%)" stop-opacity="0.45"/>
          <stop offset="50%" stop-color="hsl(43,85%,55%)" stop-opacity="0.585"/>
          <stop offset="80%" stop-color="hsl(43,90%,60%)" stop-opacity="0.45"/>
          <stop offset="100%" stop-color="hsl(43,90%,60%)" stop-opacity="0"/>
        </linearGradient>
        <linearGradient id="wg4" x1="0%" y1="0%" x2="100%" y2="0%">
          <stop offset="0%" stop-color="hsl(43,90%,60%)" stop-opacity="0"/>
          <stop offset="20%" stop-color="hsl(43,90%,60%)" stop-opacity="0.6"/>
          <stop offset="50%" stop-color="hsl(43,85%,55%)" stop-opacity="0.78"/>
          <stop offset="80%" stop-color="hsl(43,90%,60%)" stop-opacity="0.6"/>
          <stop offset="100%" stop-color="hsl(43,90%,60%)" stop-opacity="0"/>
        </linearGradient>
      </defs>
      <path class="wave w1" fill="none" stroke="url(#wg0)" stroke-width="1.8" d="M0,72 C180,36 180,36 360,72 C540,108 540,108 720,72 C900,36 900,36 1080,72 C1260,108 1260,108 1440,72 C1620,36 1620,36 1800,72 C1980,108 1980,108 2160,72 C2340,36 2340,36 2520,72 C2700,108 2700,108 2880,72"/>
      <path class="wave w2" fill="none" stroke="url(#wg1)" stroke-width="1" d="M0,144 C200,100 200,100 400,144 C600,188 600,188 800,144 C1000,100 1000,100 1200,144 C1400,188 1400,188 1600,144 C1800,100 1800,100 2000,144 C2200,188 2200,188 2400,144 C2600,100 2600,100 2800,144 C3000,188 3000,188 3200,144"/>
      <path class="wave w3" fill="none" stroke="url(#wg2)" stroke-width="1" d="M0,225 C160,197 160,197 320,225 C480,253 480,253 640,225 C800,197 800,197 960,225 C1120,253 1120,253 1280,225 C1440,197 1440,197 1600,225 C1760,253 1760,253 1920,225 C2080,197 2080,197 2240,225 C2400,253 2400,253 2560,225"/>
      <path class="wave w4" fill="none" stroke="url(#wg3)" stroke-width="1.8" d="M0,432 C260,406 260,406 520,432 C780,458 780,458 1040,432 C1300,406 1300,406 1560,432 C1820,458 1820,458 2080,432 C2340,406 2340,406 2600,432 C2860,458 2860,458 3120,432"/>
      <path class="wave w5" fill="none" stroke="url(#wg1)" stroke-width="1" d="M0,522 C220,496 220,496 440,522 C660,548 660,548 880,522 C1100,496 1100,496 1320,522 C1540,548 1540,548 1760,522 C1980,496 1980,496 2200,522 C2420,548 2420,548 2640,522"/>
      <path class="wave w6" fill="none" stroke="url(#wg2)" stroke-width="1" d="M0,612 C180,578 180,578 360,612 C540,646 540,646 720,612 C900,578 900,578 1080,612 C1260,646 1260,646 1440,612 C1620,578 1620,578 1800,612 C1980,646 1980,646 2160,612"/>
      <path class="wave w7" fill="none" stroke="url(#wg3)" stroke-width="1" d="M0,702 C240,674 240,674 480,702 C720,730 720,730 960,702 C1200,674 1200,674 1440,702 C1680,730 1680,730 1920,702 C2160,674 2160,674 2400,702"/>
      <path class="wave w8" fill="none" stroke="url(#wg1)" stroke-width="1.8" d="M0,792 C200,766 200,766 400,792 C600,818 600,818 800,792 C1000,766 1000,766 1200,792 C1400,818 1400,818 1600,792 C1800,766 1800,766 2000,792"/>
      <path class="wave w9" fill="none" stroke="url(#wg4)" stroke-width="1" d="M0,864 C160,850 160,850 320,864 C480,878 480,878 640,864 C800,850 800,850 960,864 C1120,878 1120,878 1280,864 C1440,850 1440,850 1600,864 C1760,878 1760,878 1920,864"/>
    </svg>

    <div class="container-fluid">
      <div class="row g-0 min-vh-100">  
        <section class="col-12 col-lg-7 login-overview d-flex align-items-center justify-content-center position-relative overflow-hidden">

        <div class="text-center position-relative z-1 px-3 px-lg-5">
          <img src="palag-logo-transparent-v2.png" alt="The Palag Group Inc. logo" class="img-fluid company-logo">
        </div>
      </section>

      <section class="col-12 col-lg-5 d-flex align-items-center justify-content-center p-4 p-lg-5">
        <div class="card border-0 shadow-lg login-card w-100">
          <div class="card-body p-4 p-lg-5">
            <h1 class="h2 fw-bold login-title mb-2">Sign In</h1>
            <p class="text-secondary mb-4">Enter your username and password to continue.</p>

            <form method="POST" action="login.php">

            <?php if (isset($error)) { ?>
            <div class="alert alert-danger py-2 px-3 mb-3">
            <?php echo $error; ?>
            </div>
            <?php } ?>


              <div class="mb-3">
                <label for="loginRole" class="form-label fw-semibold">Login As</label>
                <select name="role" id="loginRole"class="form-select form-select-lg">
                  <option value="admin">Admin</option>
                  <option value="owner">Owner</option>
                </select>
              </div>

              <div class="mb-3">
                <label for="loginUsername" class="form-label fw-semibold">Username</label>
                <input
                  type="text"
                  name="username"
                  id="loginUsername"
                  class="form-control form-control-lg"
                  placeholder="Username"
                  autocomplete="username"
                >
              </div>

              <div class="mb-4">
                <label for="loginPassword" class="form-label fw-semibold">Password</label>
                <input
                  type="password"
                  name="password"
                  id="loginPassword"
                  class="form-control form-control-lg"
                  placeholder="Password"
                  autocomplete="current-password"
                >
              </div>

              <button type="submit" class="btn btn-login btn-lg w-100 rounded-pill">Log In</button>
            </form>

            <p class="small text-secondary text-center mt-4 mb-0">Need help? Contact the administrator.</p>
          </div>
        </div>
      </section>
    </div>
  </div>
  </div>

</body>
</html>
