<?php /* Login view - vars from AuthController::showLogin() */ ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KimFresh - Admin Login</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/php-web/public/css/theme.css">
    
    <style>
        :root {
            --primary: #C34200;
            --primary-dark: #9a3400;
            --text-dark: #111;
            --text-gray: #666;
        }
        
        * { box-sizing: border-box; }
        
        body {
            margin: 0;
            padding: 0;
            font-family: 'Nunito Sans', sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f7ede2;
            position: relative;
            overflow: hidden;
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

        .login-container {
            display: flex;
            width: 1000px;
            max-width: 95%;
            background: #fff;
            border-radius: 24px;
            overflow: hidden;
            box-shadow: 0 25px 60px rgba(0,0,0,0.12), 0 8px 20px rgba(0,0,0,0.06);
            min-height: 600px;
            position: relative;
            z-index: 1;
        }

        /* Left Side (Branding) */
        .login-left {
            width: 45%;
            background: linear-gradient(165deg, #d94a00 0%, #cf561a 40%, #c96a3a 100%);
            padding: 60px 50px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            color: #fff;
            position: relative;
            overflow: hidden;
        }
        /* Decorative circles on branding side */
        .login-left::before {
            content: '';
            position: absolute;
            width: 200px;
            height: 200px;
            border-radius: 50%;
            background: rgba(255,255,255,0.08);
            top: -60px;
            right: -60px;
        }
        .login-left::after {
            content: '';
            position: absolute;
            width: 150px;
            height: 150px;
            border-radius: 50%;
            background: rgba(255,255,255,0.05);
            bottom: -40px;
            left: 10%;
        }
        .login-left .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 48px;
            position: relative;
            z-index: 1;
        }
        .login-left .logo-mark {
            width: 48px;
            height: 48px;
            background: #fff;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 22px;
            color: var(--primary);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        .login-left .logo-text {
            font-size: 20px;
            font-weight: 800;
            letter-spacing: 2px;
        }
        .login-left img {
            width: 140px;
            margin-bottom: 40px;
            position: relative;
            z-index: 1;
        }
        .login-left h1 {
            font-size: 36px;
            font-weight: 800;
            line-height: 1.2;
            margin: 0 0 20px;
            position: relative;
            z-index: 1;
        }
        .login-left p {
            font-size: 16px;
            opacity: 0.9;
            line-height: 1.5;
            margin: 0;
            position: relative;
            z-index: 1;
        }

        /* Right Side (Form) */
        .login-right {
            width: 55%;
            padding: 60px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: #fff;
        }
        .login-right .form-header {
            margin-bottom: 32px;
        }
        .login-right h2 {
            font-size: 32px;
            font-weight: 800;
            color: var(--primary);
            margin: 0 0 10px;
        }
        .login-right p.subtitle {
            color: var(--text-gray);
            margin: 0;
            font-size: 15px;
        }

        .form-group {
            margin-bottom: 22px;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-size: 13px;
            font-weight: 700;
            color: #333;
            letter-spacing: 0.3px;
        }
        .form-group input {
            width: 100%;
            padding: 14px 16px;
            border: 1.5px solid #e8e4e0;
            border-radius: 10px;
            font-size: 15px;
            font-family: inherit;
            box-sizing: border-box;
            outline: none;
            transition: all 0.2s;
            background: #fafafa;
        }
        .form-group input:focus {
            border-color: var(--primary);
            background: #fff;
            box-shadow: 0 0 0 3px rgba(195, 66, 0, 0.08);
        }

        .btn-login {
            width: 100%;
            padding: 16px;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 800;
            cursor: pointer;
            transition: all 0.2s;
            margin-top: 12px;
            letter-spacing: 0.5px;
        }
        .btn-login:hover {
            background: var(--primary-dark);
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(195, 66, 0, 0.3);
        }
        .btn-login:active {
            transform: translateY(0);
        }

        .back-link {
            display: block;
            text-align: center;
            margin-top: 28px;
            color: var(--text-gray);
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            transition: color 0.2s;
        }
        .back-link:hover {
            color: var(--primary);
        }

        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            padding: 12px 16px;
            border-radius: 10px;
            margin-bottom: 24px;
            font-size: 14px;
            font-weight: 600;
            border: 1px solid #f87171;
        }

        @media (max-width: 768px) {
            .login-container {
                flex-direction: column;
            }
            .login-left, .login-right {
                width: 100%;
                padding: 40px 30px;
            }
            .login-left {
                padding: 40px 30px;
            }
            .login-left h1 {
                font-size: 28px;
            }
            .login-right {
                padding: 40px 30px;
            }
        }
    </style>
</head>
<body>

    <div class="login-container">
        <!-- Left Side: Branding -->
        <div class="login-left" style="background: #C34200 !important; background-image: none !important;">
            <img src="/php-web/public/logo.png" alt="KimFresh">
            <h1>Control everything from one dashboard</h1>
            <p>Monitor users, manage products, and monitor real-time delivery fulfillment.</p>
        </div>

        <!-- Right Side: Login Form -->
        <div class="login-right">
            <h2>Admin Login</h2>
            <p class="subtitle">Enter your credentials to access the admin dashboard.</p>

            <?php if (!empty($loginError)): ?>
                <div class="alert-error">
                    <?= htmlspecialchars($loginError) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="/php-web/public/login">
                <?= csrf_field() ?>
                <input type="hidden" name="role" value="<?= htmlspecialchars($role ?? 'admin') ?>">
                
                <div class="form-group">
                    <label>Email Address</label>
                    <input type="email" name="email" placeholder="admin@kimfresh.com" required autofocus>
                </div>

                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="password" placeholder="Enter your password" required>
                </div>

                <button type="submit" class="btn-login">Sign In</button>

                <a href="/php-web/public/welcome" class="back-link">&larr; Back to role selection</a>
            </form>
        </div>
    </div>

</body>
</html>


