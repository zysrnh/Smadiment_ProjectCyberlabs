<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Admin Login - SMADIMENT</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">

  <style>
    *, *::before, *::after {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
    }

    :root {
      --green: #038047;
      --green-dark: #025a34;
      --navy: #1E3A5F;
      --white: #FFFFFF;
      --slate-100: #F1F5F9;
      --slate-200: #E2E8F0;
      --slate-500: #64748B;
      --slate-900: #0F172A;
    }

    html, body {
      height: 100%;
      font-family: 'Poppins', sans-serif;
    }

    body {
      display: flex;
      min-height: 100vh;
      background: #F8FAFC;
    }

    .left-side {
      flex: 1 1 50%;
      background: var(--white);
      border-right: 1px solid var(--slate-200);
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 40px;
    }

    .logo-container {
      text-align: center;
      width: 100%;
      max-width: 420px;
    }

    .logo-icon {
      width: 100%;
      max-width: 340px;
      margin: 0 auto 20px;
    }

    .logo-icon img {
      width: 100%;
      height: auto;
      display: block;
    }

    .admin-badge {
      display: inline-block;
      padding: 5px 12px;
      background: #E8F5EE;
      color: var(--green);
      border: 1px solid #A7F3D0;
      border-radius: 4px;
      font-size: 12px;
      font-weight: 700;
      letter-spacing: 0.4px;
      margin-bottom: 10px;
    }

    .powered-by {
      font-size: 13px;
      color: var(--slate-500);
      font-weight: 500;
    }

    .right-side {
      flex: 1 1 50%;
      background: var(--navy);
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 40px;
    }

    .login-box {
      width: 100%;
      max-width: 420px;
      background: var(--green);
      border-radius: 6px;
      padding: 36px 32px;
      border: 1px solid rgba(255, 255, 255, 0.14);
    }

    .login-header {
      text-align: center;
      margin-bottom: 24px;
    }

    .login-header h2 {
      font-size: 24px;
      font-weight: 800;
      color: var(--white);
      margin-bottom: 4px;
    }

    .login-header p {
      font-size: 13px;
      color: rgba(255, 255, 255, 0.85);
    }

    .alert {
      padding: 12px 14px;
      border-radius: 6px;
      font-size: 13px;
      font-weight: 600;
      margin-bottom: 18px;
    }

    .alert-success {
      background: #ECFDF5;
      color: #065F46;
      border: 1px solid #A7F3D0;
    }

    .alert-error {
      background: #FEF2F2;
      color: #991B1B;
      border: 1px solid #FECACA;
    }

    .alert-warning {
      background: #FFFBEB;
      color: #92400E;
      border: 1px solid #FDE68A;
    }

    .form-group {
      margin-bottom: 16px;
    }

    .form-label {
      display: block;
      font-size: 12px;
      font-weight: 600;
      color: rgba(255, 255, 255, 0.9);
      margin-bottom: 6px;
    }

    .password-wrap {
      position: relative;
    }

    .form-input {
      width: 100%;
      padding: 11px 14px;
      border: 1px solid #CBD5E1;
      border-radius: 6px;
      font-family: 'Poppins', sans-serif;
      font-size: 13px;
      color: var(--slate-900);
      background: var(--white);
      outline: none;
    }

    .form-input:focus {
      border-color: var(--navy);
    }

    .form-input.is-invalid {
      border-color: #DC2626;
    }

    .toggle-pw {
      position: absolute;
      right: 10px;
      top: 50%;
      transform: translateY(-50%);
      background: transparent;
      border: none;
      color: var(--slate-500);
      font-family: 'Poppins', sans-serif;
      font-size: 11px;
      font-weight: 600;
      cursor: pointer;
    }

    .error-message {
      display: block;
      margin-top: 5px;
      font-size: 12px;
      color: #FEE2E2;
      font-weight: 500;
    }

    .remember-section {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-bottom: 20px;
    }

    .checkbox-wrapper {
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .checkbox-input {
      width: 15px;
      height: 15px;
    }

    .checkbox-label {
      font-size: 12px;
      color: rgba(255, 255, 255, 0.9);
      cursor: pointer;
    }

    .btn-submit {
      width: 100%;
      padding: 12px;
      background: var(--navy);
      color: var(--white);
      border: none;
      border-radius: 6px;
      font-family: 'Poppins', sans-serif;
      font-size: 13px;
      font-weight: 700;
      letter-spacing: 0.4px;
      cursor: pointer;
    }

    .btn-submit:hover {
      background: #152D47;
    }

    @media (max-width: 900px) {
      body { flex-direction: column; }
      .left-side { border-right: none; border-bottom: 1px solid var(--slate-200); padding: 28px 20px; }
      .right-side { padding: 28px 20px; }
    }
  </style>
</head>
<body>

  <div class="left-side">
    <div class="logo-container">
      <div class="logo-icon">
        <img src="{{ asset('images/SMADIMENT 2025- warna.png') }}" alt="SMADIMENT Logo">
      </div>
      <div class="admin-badge">Administrator Access</div>
      <div class="powered-by">Powered by Alcomedia.id</div>
    </div>
  </div>

  <div class="right-side">
    <div class="login-box">
      <div class="login-header">
        <h2>Admin Login</h2>
        <p>Secure Dashboard Access</p>
      </div>

      @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
      @endif

      @if($errors->any())
        @if(str_contains($errors->first(), '419'))
          <div class="alert alert-warning">Session kadaluarsa. Silakan refresh dan login ulang.</div>
        @else
          <div class="alert alert-error">{{ $errors->first() }}</div>
        @endif
      @endif

      <form method="POST" action="{{ route('admin.login.submit') }}" id="loginForm">
        @csrf

        <div class="form-group">
          <label for="email" class="form-label">Email Address</label>
          <input
            type="email"
            id="email"
            name="email"
            class="form-input @error('email') is-invalid @enderror"
            value="{{ old('email') }}"
            required
            autofocus
            placeholder="admin@smadiment.com"
          >
          @error('email')
            <span class="error-message">{{ $message }}</span>
          @enderror
        </div>

        <div class="form-group">
          <label for="password" class="form-label">Password</label>
          <div class="password-wrap">
            <input
              type="password"
              id="password"
              name="password"
              class="form-input @error('password') is-invalid @enderror"
              required
              placeholder="Password"
              style="padding-right: 54px;"
            >
            <button type="button" class="toggle-pw" onclick="toggleAdminPw(this)">Show</button>
          </div>
          @error('password')
            <span class="error-message">{{ $message }}</span>
          @enderror
        </div>

        <div class="remember-section">
          <div class="checkbox-wrapper">
            <input type="checkbox" id="remember" name="remember" class="checkbox-input">
            <label for="remember" class="checkbox-label">Remember me</label>
          </div>
        </div>

        <button type="submit" class="btn-submit" id="submitBtn">LOGIN TO DASHBOARD</button>
      </form>
    </div>
  </div>

  <script>
    function toggleAdminPw(btn) {
      const pw = document.getElementById('password');
      if (pw.type === 'password') {
        pw.type = 'text';
        btn.textContent = 'Hide';
      } else {
        pw.type = 'password';
        btn.textContent = 'Show';
      }
    }

    document.getElementById('loginForm').addEventListener('submit', function () {
      const btn = document.getElementById('submitBtn');
      btn.disabled = true;
      btn.textContent = 'LOGGING IN...';
    });

    window.addEventListener('pageshow', function (event) {
      if (event.persisted) window.location.reload();
    });
  </script>

</body>
</html>
