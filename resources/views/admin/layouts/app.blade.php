<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>@yield('title', 'SMADIMENT - Admin Dashboard')</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

  <style>
    :root {
      --primary-green: #038047;
      --dark-blue: #273B4A;
      --white: #FFFFFF;
      --light-gray: #F1F5F8;
      --text-dark: #273B4A;
    }

    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
    }

    body {
      font-family: 'Poppins', sans-serif;
      background: #F8FAFC;
      color: var(--text-dark);
      line-height: 1.6;
      min-height: 100vh;
    }

    /* Sidebar Navigation */
    .sidebar {
      position: fixed;
      left: 0;
      top: 0;
      width: 260px;
      height: 100vh;
      background: var(--white);
      border-right: 1px solid #E2E8F0;
      padding: 24px 18px;
      z-index: 100;
      overflow-y: auto;
      display: flex;
      flex-direction: column;
    }

    .logo {
      margin-bottom: 28px;
      padding-bottom: 18px;
      border-bottom: 1px solid #E2E8F0;
    }

    .logo h1 {
      font-size: 24px;
      font-weight: 800;
      color: var(--primary-green);
      letter-spacing: -0.5px;
      margin-bottom: 2px;
    }

    .logo p {
      font-size: 12px;
      color: #64748B;
      font-weight: 600;
    }

    .nav-section {
      margin-bottom: 24px;
      flex: 1;
    }

    .nav-label {
      font-size: 11px;
      font-weight: 700;
      color: #94A3B8;
      text-transform: uppercase;
      letter-spacing: 0.8px;
      margin-bottom: 10px;
      padding-left: 10px;
    }

    .nav-item {
      padding: 10px 12px;
      margin-bottom: 4px;
      border-radius: 6px;
      font-size: 13px;
      font-weight: 600;
      color: #334155;
      text-decoration: none;
      display: flex;
      align-items: center;
      gap: 10px;
      transition: background 0.15s, color 0.15s;
    }

    .nav-item:hover {
      background: #F1F5F9;
      color: var(--primary-green);
    }

    .nav-item.active {
      background: var(--primary-green);
      color: var(--white);
    }

    .nav-icon {
      width: 28px;
      height: 28px;
      display: flex;
      align-items: center;
      justify-content: center;
      background: #F1F5F9;
      border-radius: 6px;
      color: var(--primary-green);
    }

    .nav-icon svg {
      width: 16px;
      height: 16px;
      stroke: currentColor;
      fill: none;
      stroke-width: 2;
      stroke-linecap: round;
      stroke-linejoin: round;
    }

    .nav-item.active .nav-icon {
      background: rgba(255, 255, 255, 0.2);
      color: var(--white);
    }

    /* User Profile Section */
    .user-profile {
      padding: 14px;
      background: #F8FAFC;
      border: 1px solid #E2E8F0;
      border-radius: 6px;
      margin-bottom: 12px;
    }

    .user-info {
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .user-avatar {
      width: 38px;
      height: 38px;
      background: var(--primary-green);
      border-radius: 6px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 16px;
      font-weight: 700;
      color: var(--white);
      flex-shrink: 0;
    }

    .user-details h4 {
      font-size: 13px;
      font-weight: 700;
      color: #0F172A;
      margin-bottom: 1px;
    }

    .user-details p {
      font-size: 11px;
      color: #64748B;
      font-weight: 500;
      word-break: break-all;
    }

    /* Logout Button */
    .logout-form {
      width: 100%;
    }

    .btn-logout {
      width: 100%;
      padding: 10px;
      background: transparent;
      color: #DC2626;
      border: 1px solid #FCA5A5;
      border-radius: 6px;
      font-family: 'Poppins', sans-serif;
      font-size: 13px;
      font-weight: 600;
      cursor: pointer;
      transition: background 0.15s, color 0.15s;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
    }

    .btn-logout:hover {
      background: #DC2626;
      border-color: #DC2626;
      color: var(--white);
    }

    /* Main Content */
    .main-content {
      margin-left: 260px;
      padding: 28px 32px;
      min-height: 100vh;
    }

    /* Top Bar */
    .top-bar {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 24px;
      gap: 20px;
    }

    .page-title {
      flex: 1;
    }

    .page-title h2 {
      font-size: 22px;
      font-weight: 800;
      color: #0F172A;
      margin-bottom: 2px;
    }

    .page-subtitle {
      font-size: 13px;
      color: #64748B;
      font-weight: 500;
    }

    /* Section */
    .section {
      background: var(--white);
      border-radius: 6px;
      border: 1px solid #E2E8F0;
      overflow: hidden;
      margin-bottom: 20px;
    }

    .section-header {
      padding: 16px 22px;
      background: #F8FAFC;
      border-bottom: 1px solid #E2E8F0;
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
    }

    .section-title {
      font-size: 15px;
      font-weight: 700;
      color: #0F172A;
    }

    .item-count {
      background: #E8F5EE;
      color: var(--primary-green);
      border: 1px solid #A7F3D0;
      padding: 4px 10px;
      border-radius: 4px;
      font-size: 12px;
      font-weight: 700;
    }

    .section-body {
      padding: 22px;
    }

    /* Project Cards Grid */
    .projects-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(380px, 1fr));
      gap: 18px;
    }

    /* Project Card */
    .project-card {
      background: var(--white);
      border: 1px solid #E2E8F0;
      border-radius: 6px;
      overflow: hidden;
      transition: border-color 0.15s;
    }

    .project-card:hover {
      border-color: var(--primary-green);
    }

    .project-header {
      padding: 16px 20px;
      background: #F8FAFC;
      border-bottom: 1px solid #E2E8F0;
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    .project-name {
      font-size: 15px;
      font-weight: 700;
      color: #0F172A;
      margin: 0;
    }

    .project-badge {
      background: var(--primary-green);
      color: var(--white);
      padding: 4px 12px;
      border-radius: 6px;
      font-size: 11px;
      font-weight: 800;
      text-transform: uppercase;
    }

    .project-body {
      padding: 20px 24px;
    }

    .project-id {
      font-size: 12px;
      font-weight: 700;
      color: #7A8B96;
      margin-bottom: 16px;
    }

    /* Mini Chart in Card */
    .project-chart {
      height: 120px;
      margin-bottom: 16px;
      background: #FAFBFC;
      border-radius: 8px;
      padding: 12px;
    }

    .project-stats {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 12px;
      margin-bottom: 16px;
    }

    .stat-mini {
      text-align: center;
      padding: 12px;
      background: #FAFBFC;
      border-radius: 8px;
      border: 1px solid var(--light-gray);
    }

    .stat-mini-label {
      font-size: 10px;
      font-weight: 700;
      color: #7A8B96;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      margin-bottom: 4px;
    }

    .stat-mini-value {
      font-size: 18px;
      font-weight: 900;
      color: var(--dark-blue);
    }

    .project-actions {
      display: flex;
      gap: 8px;
    }

    .btn-primary-custom {
      flex: 1;
      padding: 12px;
      background: var(--primary-green);
      color: var(--white);
      border: none;
      border-radius: 10px;
      font-family: 'Poppins', sans-serif;
      font-size: 13px;
      font-weight: 700;
      cursor: pointer;
      transition: all 0.2s;
      text-decoration: none;
      text-align: center;
    }

    .btn-primary-custom:hover {
      background: #025a34;
      transform: translateY(-2px);
    }

    .btn-icon {
      width: 44px;
      height: 44px;
      display: flex;
      align-items: center;
      justify-content: center;
      background: var(--light-gray);
      color: var(--primary-green);
      border: none;
      border-radius: 10px;
      font-size: 16px;
      cursor: pointer;
      transition: all 0.2s;
      text-decoration: none;
    }

    .btn-icon:hover {
      background: var(--primary-green);
      color: var(--white);
    }

    /* Empty State */
    .empty-state {
      text-align: center;
      padding: 80px 24px;
      background: var(--white);
      border-radius: 20px;
      border: 2px solid var(--light-gray);
    }

    .empty-icon {
      font-size: 72px;
      margin-bottom: 24px;
      opacity: 0.2;
      font-weight: 800;
      color: var(--dark-blue);
    }

    .empty-title {
      font-size: 24px;
      font-weight: 800;
      color: var(--dark-blue);
      margin-bottom: 8px;
    }

    .empty-text {
      font-size: 14px;
      font-weight: 600;
      color: #7A8B96;
    }

    /* Responsive */
    @media (max-width: 1200px) {
      .projects-grid {
        grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
      }
    }

    @media (max-width: 768px) {
      .sidebar {
        transform: translateX(-100%);
      }

      .main-content {
        margin-left: 0;
        padding: 20px;
      }

      .projects-grid {
        grid-template-columns: 1fr;
      }
    }

    @yield('styles')
  </style>
</head>

<body>

  <!-- Sidebar Navigation -->
  <div class="sidebar">
    <div class="logo">
      <h1>SMADIMENT</h1>
      <p>Admin Dashboard</p>
    </div>

    <div class="nav-section">
      <div class="nav-label">Main</div>
      <a href="{{ route('admin.dashboard') }}" class="nav-item {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
        <span class="nav-icon">
          <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
        </span>
        <span>Dashboard</span>
      </a>
      <a href="{{ route('admin.users.index') }}" class="nav-item {{ request()->routeIs('admin.users.*') ? 'active' : '' }}">
  <span class="nav-icon">
    <svg viewBox="0 0 24 24">
      <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
      <circle cx="9" cy="7" r="4"/>
      <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
      <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
    </svg>
  </span>
  <span>User Management</span>
</a>
    </div>

    <!-- User Profile & Logout -->
    <div>
      <div class="user-profile">
        <div class="user-info">
          <div class="user-avatar">
            {{ strtoupper(substr(Auth::guard('admin')->user()->name, 0, 1)) }}
          </div>
          <div class="user-details">
            <h4>{{ Auth::guard('admin')->user()->name }}</h4>
            <p>{{ Auth::guard('admin')->user()->email }}</p>
          </div>
        </div>
      </div>

      <form method="POST" action="{{ route('admin.logout') }}" class="logout-form">
        @csrf
        <button type="submit" class="btn-logout">
          <svg viewBox="0 0 24 24" style="width: 18px; height: 18px; stroke: currentColor; fill: none; stroke-width: 2;">
            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
            <polyline points="16 17 21 12 16 7"/>
            <line x1="21" y1="12" x2="9" y2="12"/>
          </svg>
          Logout
        </button>
      </form>
    </div>
  </div>

  <!-- Main Content -->
  <div class="main-content">
    @yield('content')
  </div>

  <script>
    // Global color palette
    const colors = {
      primaryGreen: '#038047',
      darkBlue: '#273B4A',
      white: '#FFFFFF',
      lightGray: '#F1F5F8',
      palette: [
        '#038047', '#273B4A', '#FFFFFF', '#F1F5F8', '#1a5a3a',
        '#3d5566', '#027037', '#1f4e5f', '#09b868', '#35576a'
      ]
    };
  </script>

  @yield('scripts')

</body>
</html>