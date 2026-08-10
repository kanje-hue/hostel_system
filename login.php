<?php
require_once 'config/database.php';
session_start();

$error = '';

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = $_POST['username'];
    $password = $_POST['password'];

    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if($user && password_verify($password, $user['password'])) {
        $_SESSION['user_id']    = $user['id'];
        $_SESSION['username']   = $user['username'];
        $_SESSION['role']       = $user['role'];
        $_SESSION['login_time'] = time();

        if($user['role'] == 'admin')         header('Location: admin/dashboard.php');
        elseif($user['role'] == 'matron')    header('Location: matron/dashboard.php');
        elseif($user['role'] == 'patron')    header('Location: patron/dashboard.php');
        else                                 header('Location: student/dashboard.php');
        exit();
    } else {
        $error = 'Invalid username or password';
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Login — Hostel Management System</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />

  <style>
    /* ════════════════════════════════════════════
       DARK MODE TOKENS  (default)
    ════════════════════════════════════════════ */
    :root,
    [data-theme="dark"] {
      --grad-dark:         linear-gradient(135deg, #2D0A6B 0%, #6B2FD9 100%);
      --grad-left-panel:   linear-gradient(135deg, #2D0A6B 0%, #6B2FD9 100%);
      --purple-main:       #7B3FE4;
      --purple-soft:       #B57BEE;
      --purple-light:      #D4ADFF;

      /* glow */
      --glow-strong:       rgba(123,63,228,0.72);
      --glow-soft:         rgba(123,63,228,0.26);
      --glow-outer:        rgba(75,26,158,0.18);

      /* page */
      --bg-page:           #0C0818;
      --bg-right:          #110D20;
      --orb-1:             rgba(75,26,158,0.42);
      --orb-2:             rgba(123,63,228,0.30);

      /* inputs */
      --bg-input:          rgba(255,255,255,0.05);
      --border-input:      rgba(255,255,255,0.11);
      --input-text:        #ffffff;
      --placeholder:       rgba(255,255,255,0.36);

      /* text */
      --text-heading:      #ffffff;
      --text-muted:        rgba(255,255,255,0.42);
      --text-link:         #B57BEE;
      --text-link-hover:   #D4ADFF;

      /* misc */
      --divider:           rgba(255,255,255,0.08);
      --demo-bg:           rgba(123,63,228,0.09);
      --demo-border:       rgba(123,63,228,0.22);
      --demo-text:         rgba(255,255,255,0.42);
      --demo-strong:       #B57BEE;

      /* toggle pill */
      --toggle-bg:         rgba(255,255,255,0.08);
      --toggle-border:     rgba(255,255,255,0.14);
      --toggle-text:       rgba(255,255,255,0.78);
      --toggle-hover:      rgba(123,63,228,0.26);

      /* left panel decorative */
      --tag-bg:            rgba(255,255,255,0.11);
      --tag-border:        rgba(212,173,255,0.28);
      --tag-text:          #D4ADFF;
      --deco:              rgba(255,255,255,0.06);
      --deco-b:            rgba(255,255,255,0.11);
    }

    /* ════════════════════════════════════════════
       LIGHT MODE TOKENS
    ════════════════════════════════════════════ */
    [data-theme="light"] {
      --grad-dark:         linear-gradient(135deg, #2D0A6B 0%, #6B2FD9 100%);
      --grad-left-panel:   linear-gradient(135deg, #3D12A0 0%, #7B3FE4 100%);

      --glow-strong:       rgba(123,63,228,0.40);
      --glow-soft:         rgba(123,63,228,0.16);
      --glow-outer:        rgba(75,26,158,0.08);

      --bg-page:           #F0EEF8;
      --bg-right:          #FFFFFF;
      --orb-1:             rgba(123,63,228,0.09);
      --orb-2:             rgba(181,123,238,0.09);

      --bg-input:          #F7F4FD;
      --border-input:      #DDD6F5;
      --input-text:        #1A1A2E;
      --placeholder:       #AAA0CC;

      --text-heading:      #1A1A2E;
      --text-muted:        #8888AA;
      --text-link:         #7B3FE4;
      --text-link-hover:   #4A1A9E;

      --divider:           #E8E2F5;
      --demo-bg:           #F3EEFF;
      --demo-border:       #D4ADFF;
      --demo-text:         #8888AA;
      --demo-strong:       #7B3FE4;

      --toggle-bg:         #FFFFFF;
      --toggle-border:     #D4ADFF;
      --toggle-text:       #4A1A9E;
      --toggle-hover:      #EDD9FF;

      --tag-bg:            rgba(255,255,255,0.20);
      --tag-border:        rgba(255,255,255,0.38);
      --tag-text:          #FFFFFF;
      --deco:              rgba(255,255,255,0.12);
      --deco-b:            rgba(255,255,255,0.20);
    }

    /* ════════════════════════════════════════════
       RESET
    ════════════════════════════════════════════ */
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    body {
      font-family: 'Poppins', sans-serif;
      background: var(--bg-page);
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      overflow: hidden;
      position: relative;
      transition: background 0.45s;
    }

    /* Ambient orbs */
    body::before {
      content: '';
      position: fixed;
      top: -170px; left: -170px;
      width: 520px; height: 520px;
      background: radial-gradient(circle, var(--orb-1) 0%, transparent 70%);
      border-radius: 50%;
      pointer-events: none;
      transition: background 0.45s;
    }
    body::after {
      content: '';
      position: fixed;
      bottom: -190px; right: -190px;
      width: 580px; height: 580px;
      background: radial-gradient(circle, var(--orb-2) 0%, transparent 70%);
      border-radius: 50%;
      pointer-events: none;
      transition: background 0.45s;
    }

    /* ════════════════════════════════════════════
       THEME TOGGLE — fixed top right
    ════════════════════════════════════════════ */
    .theme-toggle {
      position: fixed;
      top: 22px; right: 26px;
      z-index: 9999;
      display: flex;
      align-items: center;
      gap: 9px;
      background: var(--toggle-bg);
      border: 1.5px solid var(--toggle-border);
      border-radius: 999px;
      padding: 9px 18px 9px 14px;
      color: var(--toggle-text);
      font-size: 12.5px;
      font-weight: 600;
      font-family: 'Poppins', sans-serif;
      cursor: pointer;
      backdrop-filter: blur(14px);
      -webkit-backdrop-filter: blur(14px);
      transition: background 0.25s, border-color 0.25s, color 0.25s, box-shadow 0.25s;
      box-shadow: 0 2px 14px rgba(123,63,228,0.12);
    }
    .theme-toggle:hover {
      background: var(--toggle-hover);
      box-shadow: 0 4px 22px rgba(123,63,228,0.24);
    }
    .theme-toggle .t-icon {
      font-size: 14px;
      transition: transform 0.45s ease;
    }
    .theme-toggle:hover .t-icon { transform: rotate(22deg); }

    /* ════════════════════════════════════════════
       GLOW WRAPPER
    ════════════════════════════════════════════ */
    .card-glow {
      border-radius: 30px;
      padding: 3px;
      background: linear-gradient(135deg, #7B3FE4, #2D0A6B, #B57BEE);
      animation: pulse-glow 3.8s ease-in-out infinite alternate;
      transition: box-shadow 0.45s;
    }

    @keyframes pulse-glow {
      from {
        box-shadow:
          0 0 28px  6px var(--glow-strong),
          0 0 65px 14px var(--glow-soft),
          0 0 110px 28px var(--glow-outer);
      }
      to {
        box-shadow:
          0 0 46px 11px var(--glow-strong),
          0 0 96px 24px var(--glow-soft),
          0 0 170px 44px var(--glow-outer);
      }
    }

    /* ════════════════════════════════════════════
       CARD
    ════════════════════════════════════════════ */
    .login-card {
      width: 880px;
      max-width: 96vw;
      min-height: 490px;
      border-radius: 27px;
      overflow: hidden;
      display: grid;
      grid-template-columns: 1fr 1fr;
    }

    /* ── LEFT PANEL ── */
    .panel-left {
      background: var(--grad-left-panel);
      display: flex;
      flex-direction: column;
      justify-content: center;
      padding: 54px 46px 54px 44px;
      position: relative;
      overflow: hidden;
      clip-path: polygon(0 0, 87% 0, 100% 100%, 0 100%);
      z-index: 1;
      transition: background 0.45s;
    }

    .panel-left::before {
      content: '';
      position: absolute;
      top: -65px; right: -65px;
      width: 230px; height: 230px;
      background: var(--deco);
      border-radius: 50%;
    }
    .panel-left::after {
      content: '';
      position: absolute;
      bottom: -85px; left: -45px;
      width: 270px; height: 270px;
      background: var(--deco);
      border-radius: 50%;
    }

    /* Hostel icon block */
    .hostel-block {
      display: flex;
      flex-direction: column;
      align-items: flex-start;
      margin-bottom: 36px;
    }
    .hostel-icon {
      width: 58px; height: 58px;
      background: rgba(255,255,255,0.14);
      border-radius: 16px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 25px;
      color: #fff;
      border: 1.5px solid rgba(255,255,255,0.22);
      backdrop-filter: blur(10px);
      margin-bottom: 13px;
      box-shadow: 0 4px 18px rgba(0,0,0,0.18);
    }
    .hostel-title {
      font-size: 12.5px;
      font-weight: 700;
      color: rgba(255,255,255,0.90);
      letter-spacing: 0.7px;
      text-transform: uppercase;
      line-height: 1;
    }
    .hostel-subtitle {
      font-size: 10px;
      color: rgba(255,255,255,0.50);
      margin-top: 4px;
      letter-spacing: 0.3px;
    }

    /* Tag */
    .welcome-tag {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background: var(--tag-bg);
      color: var(--tag-text);
      font-size: 10px;
      font-weight: 600;
      letter-spacing: 1.4px;
      text-transform: uppercase;
      padding: 5px 14px;
      border-radius: 999px;
      margin-bottom: 18px;
      border: 1px solid var(--tag-border);
    }

    .panel-left h1 {
      font-size: 38px;
      font-weight: 800;
      color: #fff;
      line-height: 1.12;
      letter-spacing: -0.5px;
      margin-bottom: 16px;
    }
    .panel-left h1 span { color: var(--purple-light); }

    .panel-left .panel-desc {
      font-size: 13px;
      color: rgba(255,255,255,0.64);
      line-height: 1.75;
      max-width: 265px;
    }

    /* Feature pills */
    .feature-pills {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      margin-top: 26px;
    }
    .feature-pill {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      background: rgba(255,255,255,0.10);
      border: 1px solid rgba(255,255,255,0.16);
      border-radius: 999px;
      padding: 5px 12px;
      font-size: 10px;
      font-weight: 500;
      color: rgba(255,255,255,0.80);
    }

    /* Floating shapes */
    .shape-d1 {
      position: absolute;
      bottom: 28px; right: 6px;
      width: 72px; height: 72px;
      background: var(--deco);
      border-radius: 16px;
      transform: rotate(28deg);
      border: 1px solid var(--deco-b);
    }
    .shape-d2 {
      position: absolute;
      top: 22px; left: 18px;
      width: 40px; height: 40px;
      background: var(--deco);
      border-radius: 8px;
      transform: rotate(15deg);
      border: 1px solid var(--deco-b);
    }

    /* ── RIGHT PANEL ── */
    .panel-right {
      background: var(--bg-right);
      display: flex;
      flex-direction: column;
      justify-content: center;
      padding: 50px 46px;
      position: relative;
      z-index: 2;
      transition: background 0.45s;
    }

    .panel-right h2 {
      font-size: 27px;
      font-weight: 800;
      color: var(--text-heading);
      margin-bottom: 5px;
      letter-spacing: -0.3px;
      transition: color 0.3s;
    }
    .panel-right .subtitle {
      font-size: 12px;
      color: var(--text-muted);
      margin-bottom: 28px;
      transition: color 0.3s;
    }

    /* Error */
    .error-box {
      background: rgba(233,69,96,0.10);
      border: 1px solid rgba(233,69,96,0.32);
      border-radius: 12px;
      padding: 10px 14px;
      color: #FF6B88;
      font-size: 12.5px;
      display: flex;
      align-items: center;
      gap: 8px;
      margin-bottom: 16px;
    }

    /* Input group */
    .input-group { margin-bottom: 16px; }
    .input-group label {
      display: block;
      font-size: 11px;
      font-weight: 600;
      color: var(--text-muted);
      letter-spacing: 0.6px;
      text-transform: uppercase;
      margin-bottom: 7px;
      transition: color 0.3s;
    }
    .input-wrap {
      position: relative;
      display: flex;
      align-items: center;
    }
    .input-icon {
      position: absolute;
      left: 15px;
      color: var(--text-muted);
      font-size: 14px;
      pointer-events: none;
      transition: color 0.2s;
    }
    .input-wrap input {
      width: 100%;
      padding: 13px 44px 13px 42px;
      background: var(--bg-input);
      border: 1.5px solid var(--border-input);
      border-radius: 14px;
      color: var(--input-text);
      font-size: 14px;
      font-family: 'Poppins', sans-serif;
      transition: border-color 0.25s, background 0.25s, box-shadow 0.25s, color 0.25s;
    }
    .input-wrap input::placeholder { color: var(--placeholder); }
    .input-wrap input:focus {
      outline: none;
      border-color: var(--purple-main);
      background: rgba(123,63,228,0.06);
      box-shadow: 0 0 0 3px rgba(123,63,228,0.15);
    }
    .input-wrap:focus-within .input-icon { color: var(--purple-soft); }

    /* Eye toggle */
    .eye-toggle {
      position: absolute;
      right: 13px;
      background: none;
      border: none;
      color: var(--text-muted);
      font-size: 14px;
      cursor: pointer;
      padding: 4px 6px;
      border-radius: 6px;
      transition: color 0.2s;
    }
    .eye-toggle:hover { color: var(--purple-soft); }

    /* Forgot */
    .forgot-row {
      display: flex;
      justify-content: flex-end;
      margin: -6px 0 20px;
    }
    .forgot-row a {
      font-size: 11.5px;
      color: var(--text-link);
      text-decoration: none;
      font-weight: 500;
      transition: color 0.2s;
    }
    .forgot-row a:hover { color: var(--text-link-hover); }

    /* Login button */
    .btn-login {
      width: 100%;
      padding: 14px;
      background: var(--grad-dark);
      color: #fff;
      border: none;
      border-radius: 999px;
      font-size: 15px;
      font-weight: 700;
      font-family: 'Poppins', sans-serif;
      cursor: pointer;
      letter-spacing: 0.3px;
      position: relative;
      overflow: hidden;
      box-shadow: 0 4px 22px rgba(75,26,158,0.46);
      transition: opacity 0.2s, transform 0.2s, box-shadow 0.2s;
    }
    .btn-login::before {
      content: '';
      position: absolute;
      inset: 0;
      background: linear-gradient(135deg, rgba(255,255,255,0.13) 0%, transparent 55%);
      border-radius: inherit;
    }
    .btn-login:hover {
      opacity: 0.91;
      transform: translateY(-2px);
      box-shadow: 0 8px 30px rgba(123,63,228,0.54);
    }
    .btn-login:active { transform: translateY(0); }

    /* Divider */
    .divider {
      display: flex;
      align-items: center;
      gap: 12px;
      margin: 20px 0;
    }
    .divider::before, .divider::after {
      content: '';
      flex: 1;
      height: 1px;
      background: var(--divider);
      transition: background 0.3s;
    }
    .divider span {
      font-size: 11px;
      color: var(--text-muted);
    }

    /* Create account */
    .create-account { text-align: center; }
    .create-account p {
      font-size: 12.5px;
      color: var(--text-muted);
      transition: color 0.3s;
    }
    .create-account a {
      color: var(--text-link);
      font-weight: 600;
      text-decoration: none;
      transition: color 0.2s;
    }
    .create-account a:hover { color: var(--text-link-hover); }

    /* Demo block */
    .demo-block {
      margin-top: 16px;
      background: var(--demo-bg);
      border: 1px solid var(--demo-border);
      border-radius: 12px;
      padding: 10px 14px;
      font-size: 11px;
      color: var(--demo-text);
      line-height: 1.85;
      text-align: center;
      transition: background 0.3s, border-color 0.3s, color 0.3s;
    }
    .demo-block strong { color: var(--demo-strong); }

    /* ════════════════════════════════════════════
       RESPONSIVE
    ════════════════════════════════════════════ */
    @media (max-width: 700px) {
      .login-card { grid-template-columns: 1fr; }
      .panel-left {
        clip-path: none;
        padding: 34px 30px 28px;
      }
      .panel-left h1 { font-size: 28px; }
      .feature-pills { display: none; }
      .panel-right { padding: 34px 30px; }
    }
  </style>
</head>
<body>

  <!-- ══ THEME TOGGLE ══ -->
  <button class="theme-toggle" id="themeBtn" onclick="toggleTheme()" aria-label="Toggle dark/light mode">
    <i class="fa-solid fa-moon t-icon" id="themeIcon"></i>
    <span id="themeLabel">Dark Mode</span>
  </button>

  <!-- ══ CARD ══ -->
  <div class="card-glow">
    <div class="login-card">

      <!-- LEFT PANEL -->
      <div class="panel-left">
        <div class="hostel-block">
          <div class="hostel-icon">
            <i class="fa-solid fa-building-columns"></i>
          </div>
          <div class="hostel-title">Hostel Management System</div>
          <div class="hostel-subtitle">Residential Operations Platform</div>
        </div>

        <span class="welcome-tag">
          <i class="fa-solid fa-circle-check" style="font-size:9px"></i>
          Welcome Back
        </span>

        <h1>MANAGE<br><span>SMARTER.</span></h1>

        <p class="panel-desc">
          Streamline rooms, students, staff, and hostel operations all from one powerful hub.
        </p>

        <div class="feature-pills">
          <span class="feature-pill"><i class="fa-solid fa-bed" style="font-size:9px"></i> Room Allocation</span>
          <span class="feature-pill"><i class="fa-solid fa-users" style="font-size:9px"></i> Student Records</span>
          <span class="feature-pill"><i class="fa-solid fa-shield-halved" style="font-size:9px"></i> Secure Access</span>
        </div>

        <div class="shape-d1"></div>
        <div class="shape-d2"></div>
      </div>

      <!-- RIGHT PANEL -->
      <div class="panel-right">
        <h2>Sign In</h2>
        <p class="subtitle">Enter your credentials to access your account</p>

        <?php if($error): ?>
          <div class="error-box">
            <i class="fa-solid fa-circle-exclamation"></i>
            <?php echo htmlspecialchars($error); ?>
          </div>
        <?php endif; ?>

        <form method="POST" autocomplete="off">

          <!-- Username -->
          <div class="input-group">
            <label for="username">Username</label>
            <div class="input-wrap">
              <i class="fa-regular fa-user input-icon"></i>
              <input type="text" id="username" name="username"
                placeholder="Enter your username" required
                value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>" />
            </div>
          </div>

          <!-- Password -->
          <div class="input-group">
            <label for="password">Password</label>
            <div class="input-wrap">
              <i class="fa-solid fa-lock input-icon"></i>
              <input type="password" id="password" name="password"
                placeholder="Enter your password" required />
              <button type="button" class="eye-toggle"
                onclick="togglePassword()" title="Show / Hide password"
                aria-label="Toggle password visibility">
                <i class="fa-regular fa-eye" id="eye-icon"></i>
              </button>
            </div>
          </div>

          <!-- Forgot password -->
          <div class="forgot-row">
            <a href="forgot_password.php">
              <i class="fa-regular fa-circle-question" style="margin-right:4px"></i>Forgot Password?
            </a>
          </div>

          <button type="submit" class="btn-login">
            <i class="fa-solid fa-right-to-bracket" style="margin-right:8px"></i>Login
          </button>

        </form>

        <div class="divider"><span>or</span></div>

        <div class="create-account">
          <p>Don't have an account?
            <a href="register.php">
              <i class="fa-solid fa-user-plus" style="margin-right:3px"></i>Create Account
            </a>
          </p>
        </div>

        <div class="demo-block">
          <strong>Demo Accounts</strong><br>
          admin / admin123 &nbsp;|&nbsp; matron / admin123<br>
          patron / admin123 &nbsp;|&nbsp; student1 / admin123
        </div>

      </div><!-- /panel-right -->
    </div><!-- /login-card -->
  </div><!-- /card-glow -->

  <script>
    /* ── Password visibility ── */
    function togglePassword() {
      const input = document.getElementById('password');
      const icon  = document.getElementById('eye-icon');
      if (input.type === 'password') {
        input.type = 'text';
        icon.className = 'fa-regular fa-eye-slash';
      } else {
        input.type = 'password';
        icon.className = 'fa-regular fa-eye';
      }
    }

    /* ── Theme toggle ── */
    const html       = document.documentElement;
    const themeIcon  = document.getElementById('themeIcon');
    const themeLabel = document.getElementById('themeLabel');

    // Restore saved preference on load
    const saved = localStorage.getItem('hms_theme') || 'dark';
    applyTheme(saved, false);

    function toggleTheme() {
      const current = html.getAttribute('data-theme');
      applyTheme(current === 'dark' ? 'light' : 'dark', true);
    }

    function applyTheme(mode, save) {
      html.setAttribute('data-theme', mode);
      if (save) localStorage.setItem('hms_theme', mode);
      if (mode === 'dark') {
        themeIcon.className  = 'fa-solid fa-moon t-icon';
        themeLabel.textContent = 'Dark Mode';
      } else {
        themeIcon.className  = 'fa-solid fa-sun t-icon';
        themeLabel.textContent = 'Light Mode';
      }
    }
  </script>

</body>
</html>
