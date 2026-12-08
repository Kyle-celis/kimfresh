<?php
// app/Views/welcome/index.php
$base = '/php-web/public';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>KimFresh - Select Account Type</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400;600;700;800&display=swap">
  <style>
    :root {
      --primary: #C34200;
      --primary-dark: #9a3400;
      --text-dark: #111;
      --text-gray: #666;
    }

    * { box-sizing: border-box; margin: 0; padding: 0; font-family: "Nunito Sans", Arial, sans-serif; }

    body {
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 20px;
      position: relative;
      overflow: hidden;
      background: #f7ede2;
    }

    /* Subtle background pattern */
    body::before {
      content: '';
      position: fixed;
      top: 0; left: 0; right: 0; bottom: 0;
      background:
        radial-gradient(ellipse at 20% 50%, rgba(195, 66, 0, 0.08) 0%, transparent 50%),
        radial-gradient(ellipse at 80% 20%, rgba(195, 66, 0, 0.05) 0%, transparent 50%),
        radial-gradient(ellipse at 50% 80%, rgba(195, 66, 0, 0.06) 0%, transparent 50%);
      pointer-events: none;
      z-index: 0;
    }

    .split-container {
      display: flex;
      width: 100%;
      max-width: 1000px;
      min-height: 600px;
      background: #fff;
      border-radius: 24px;
      overflow: hidden;
      box-shadow: 0 25px 60px rgba(0,0,0,0.12), 0 8px 20px rgba(0,0,0,0.06);
      position: relative;
      z-index: 1;
    }

    /* Left Panel (Branding) */
    .left-panel {
      width: 45%;
      background: #C34200;
      padding: 60px 50px;
      display: flex;
      flex-direction: column;
      justify-content: center;
      color: #fff;
      position: relative;
      overflow: hidden;
    }
    /* Decorative circles */
    .left-panel::before {
      content: '';
      position: absolute;
      width: 200px;
      height: 200px;
      border-radius: 50%;
      background: rgba(255,255,255,0.08);
      top: -60px;
      right: -60px;
    }
    .left-panel::after {
      content: '';
      position: absolute;
      width: 150px;
      height: 150px;
      border-radius: 50%;
      background: rgba(255,255,255,0.05);
      bottom: -40px;
      left: 10%;
    }
    .left-panel .logo {
      width: 140px;
      margin-bottom: 40px;
      position: relative;
      z-index: 1;
    }
    .left-panel h1 {
      font-size: 36px;
      font-weight: 800;
      line-height: 1.2;
      margin: 0 0 20px;
      position: relative;
      z-index: 1;
    }
    .left-panel p {
      font-size: 16px;
      opacity: 0.9;
      line-height: 1.5;
      margin: 0;
      position: relative;
      z-index: 1;
    }

    /* Right Panel */
    .right-panel {
      width: 55%;
      padding: 60px;
      display: flex;
      flex-direction: column;
      justify-content: center;
      background: #fff;
    }
    .right-panel h2 {
      font-size: 32px;
      font-weight: 800;
      color: var(--primary);
      margin: 0 0 10px;
    }
    .right-panel .subtitle {
      color: var(--text-gray);
      margin: 0 0 32px;
      font-size: 15px;
      line-height: 1.5;
    }

    /* Role Cards */
    .role-options {
      display: flex;
      gap: 16px;
      margin-bottom: 28px;
    }
    .role-card {
      flex: 1;
      border: 1.5px solid #e8e4e0;
      border-radius: 12px;
      padding: 20px;
      cursor: pointer;
      position: relative;
      background: #fafafa;
      transition: all 0.2s;
    }
    .role-card:hover {
      border-color: #f0b48f;
      background: #fff;
    }
    .role-card.selected {
      border-color: var(--primary);
      background: #fff;
      box-shadow: 0 4px 12px rgba(195, 66, 0, 0.1);
    }
    .role-card input[type="radio"] {
      position: absolute;
      top: 20px;
      right: 20px;
      accent-color: var(--primary);
      width: 18px;
      height: 18px;
      cursor: pointer;
    }
    .role-card h3 {
      font-size: 18px;
      font-weight: 800;
      color: var(--text-dark);
      margin-bottom: 8px;
      padding-right: 26px;
      pointer-events: none;
    }
    .role-card p {
      font-size: 12px;
      color: var(--text-gray);
      line-height: 1.5;
      pointer-events: none;
    }

    .btn-continue {
      width: 100%;
      padding: 16px;
      background: var(--primary);
      color: #fff;
      border: none;
      border-radius: 10px;
      font-size: 16px;
      font-weight: 800;
      cursor: pointer;
      letter-spacing: 0.5px;
      transition: all 0.2s;
    }
    .btn-continue:hover {
      background: var(--primary-dark);
      transform: translateY(-1px);
      box-shadow: 0 6px 16px rgba(195, 66, 0, 0.3);
    }
    .btn-continue:active {
      transform: translateY(0);
    }

    .footer-text {
      margin-top: 40px;
      text-align: center;
      font-size: 12px;
      color: #a0a3af;
    }

    /* Responsive */
    @media (max-width: 768px) {
      .split-container { flex-direction: column; max-width: 520px; }
      .left-panel, .right-panel { width: 100%; padding: 40px 30px; }
      .left-panel h1 { font-size: 28px; }
      .role-options { flex-direction: column; gap: 12px; }
    }
  </style>
</head>
<body>

  <div class="split-container">
    <!-- Left Side (Branding) -->
    <div class="left-panel">
      <img src="<?= $base ?>/logo.png" alt="KimFresh" class="logo">

      <h1>Control everything from one dashboard</h1>
      <p>Monitor users, manage products, and monitor real-time delivery fulfillment.</p>
    </div>

    <!-- Right Side (Role Selection) -->
    <div class="right-panel">
      <h2>Select Your Account Type</h2>
      <p class="subtitle">Please choose your user role to access your personalized workspace.</p>

      <form action="<?= $base ?>/login" method="GET" id="roleForm">
        <div class="role-options">
          <!-- Admin Card -->
          <label class="role-card selected" onclick="selectCard(this)">
            <input type="radio" name="role" value="admin" checked>
            <h3>Admin</h3>
            <p>Monitors inventory, manage orders and products, and monitor driver fulfillment.</p>
          </label>

          <!-- Super Admin Card -->
          <label class="role-card" onclick="selectCard(this)">
            <input type="radio" name="role" value="superadmin">
            <h3>Super Admin</h3>
            <p>Monitors admin accounts. View, edit, deactivate, and audit other admin accounts.</p>
          </label>
        </div>

        <button type="submit" class="btn-continue">Continue</button>
      </form>

      <div class="footer-text">
        &copy; <?= date('Y') ?> KimFresh. All rights reserved.
      </div>
    </div>
  </div>

  <script>
    function selectCard(selectedLabel) {
      document.querySelectorAll('.role-card').forEach(card => card.classList.remove('selected'));
      selectedLabel.classList.add('selected');
      selectedLabel.querySelector('input[type="radio"]').checked = true;
    }
  </script>
</body>
</html>
