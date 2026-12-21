<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>SMADIMENT — Analytic Platform</title>
  <link rel="icon" type="image/svg+xml" href="{{ asset('assets/images/favicon.svg') }}?v=3" />
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:ital,wght@0,400;0,500;0,600;0,700;0,800;1,700&display=swap" rel="stylesheet">
  <style>
    :root {
      --navy:         #0d1f35;
      --navy-card:    #13253d;
      --navy-mid:     #1e3a5f;
      --green:        #038047;
      --green-dark:   #025a34;
      --green-glow:   rgba(3, 128, 71, 0.22);
      --gold:         #c9a84c;
      --danger:       #e05c5c;
      --white:        #ffffff;
      --text-muted:   rgba(255, 255, 255, 0.68);
      --text-subtle:  rgba(255, 255, 255, 0.52);
      --border:       rgba(255, 255, 255, 0.08);
      --border-hover: rgba(3, 128, 71, 0.4);
      --nav-height:   68px;
    }

    *, *::before, *::after {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
    }

    html {
      scroll-behavior: smooth;
    }

    @media (min-width: 1024px) {
      html {
        scroll-snap-type: y proximity;
      }
    }

    body {
      font-family: 'Poppins', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
      background: var(--navy);
      color: var(--white);
      line-height: 1.65;
      font-size: 15px;
      font-weight: 400;
      overflow-x: hidden;
      -webkit-font-smoothing: antialiased;
    }

    /* ── CONTAINER & SECTION BASE ── */
    .wrap {
      width: 100%;
      max-width: 1240px;
      margin: 0 auto;
      padding-left: 24px;
      padding-right: 24px;
    }

    .sec-screen {
      position: relative;
      width: 100%;
      background: var(--navy);
    }

    @media (min-width: 1024px) {
      .sec-screen {
        min-height: 100svh;
        scroll-snap-align: start;
        display: flex;
        flex-direction: column;
        justify-content: center;
        padding-top: calc(var(--nav-height) + clamp(16px, 3vh, 36px));
        padding-bottom: clamp(16px, 3vh, 36px);
        box-sizing: border-box;
      }
    }

    @media (max-width: 1023px) {
      .sec-screen {
        padding: 80px 0 60px;
      }
      .sec-hero {
        padding-top: calc(var(--nav-height) + 40px);
      }
    }

    /* ── TYPOGRAPHY ── */
    h1, h2, h3 {
      color: var(--white);
      line-height: 1.2;
      font-weight: 700;
    }

    .sec-title {
      font-size: clamp(26px, 2.5vw, 36px);
      font-weight: 700;
      letter-spacing: -0.5px;
      margin-bottom: 8px;
    }

    .sec-desc {
      font-size: 15px;
      color: var(--text-muted);
      max-width: 580px;
      line-height: 1.65;
    }

    /* ── BUTTONS & LINKS ── */
    .btn-primary {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 10px;
      min-height: 44px;
      padding: 11px 24px;
      background: var(--green);
      color: var(--white);
      font-size: 13.5px;
      font-weight: 600;
      text-decoration: none;
      border-radius: 6px;
      border: 1px solid transparent;
      transition: background 0.2s ease, transform 0.2s ease, box-shadow 0.2s ease;
      cursor: pointer;
    }

    .btn-primary:hover {
      background: var(--green-dark);
      transform: translateY(-1px);
      box-shadow: 0 8px 24px var(--green-glow);
    }

    .btn-primary:focus-visible {
      outline: 2px solid var(--gold);
      outline-offset: 2px;
    }

    .btn-primary svg {
      transition: transform 0.2s ease;
      flex-shrink: 0;
    }

    .btn-primary:hover svg {
      transform: translateX(3px);
    }

    .link-secondary {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      min-height: 44px;
      padding: 8px 12px;
      color: var(--text-muted);
      font-size: 13.5px;
      font-weight: 500;
      text-decoration: none;
      transition: color 0.2s ease;
    }

    .link-secondary:hover {
      color: var(--white);
    }

    .link-secondary:focus-visible {
      outline: 2px solid var(--gold);
      outline-offset: 2px;
      border-radius: 4px;
    }

    /* ── NAVBAR ── */
    nav {
      position: fixed;
      top: 0;
      left: 0;
      right: 0;
      height: var(--nav-height);
      z-index: 1000;
      display: flex;
      align-items: center;
      transition: background 0.25s ease, border-color 0.25s ease, backdrop-filter 0.25s ease;
      border-bottom: 1px solid transparent;
    }

    nav.scrolled {
      background: rgba(13, 31, 53, 0.94);
      backdrop-filter: blur(14px);
      border-bottom-color: var(--border);
    }

    .nav-inner {
      display: flex;
      align-items: center;
      justify-content: space-between;
    }

    .nav-logo {
      display: flex;
      align-items: center;
      text-decoration: none;
    }

    .nav-logo img {
      height: 36px;
      width: auto;
      display: block;
    }

    .nav-menu {
      display: flex;
      align-items: center;
      gap: 32px;
    }

    .nav-link {
      font-size: 13.5px;
      font-weight: 500;
      color: var(--text-muted);
      text-decoration: none;
      position: relative;
      padding: 6px 2px;
      transition: color 0.2s ease;
    }

    .nav-link:hover {
      color: var(--white);
    }

    .nav-link.active {
      color: var(--white);
      font-weight: 600;
    }

    .nav-link.active::after {
      content: '';
      position: absolute;
      bottom: -4px;
      left: 0;
      right: 0;
      height: 2px;
      background: var(--green);
      border-radius: 2px;
    }

    .nav-btn {
      padding: 9px 20px;
      font-size: 12.5px;
      min-height: 40px;
    }

    /* ── HERO ── */
    .sec-hero {
      position: relative;
      overflow: hidden;
    }

    .sec-hero::before {
      content: '';
      position: absolute;
      inset: 0;
      background:
        radial-gradient(ellipse 60% 50% at 75% 35%, rgba(3, 128, 71, 0.12) 0%, transparent 65%),
        radial-gradient(ellipse 50% 50% at 20% 70%, rgba(30, 58, 95, 0.35) 0%, transparent 70%);
      pointer-events: none;
    }

    .hero-grid {
      display: grid;
      grid-template-columns: 1.05fr 0.95fr;
      gap: 48px;
      align-items: center;
      position: relative;
      z-index: 2;
    }

    .hero-left {
      max-width: 560px;
      animation: heroIn 0.75s ease-out both;
    }

    .hero-title {
      font-size: clamp(38px, 4.4vw, 56px);
      font-weight: 800;
      line-height: 1.08;
      letter-spacing: -1.2px;
      margin-bottom: 18px;
    }

    .hero-title em {
      font-style: italic;
      color: var(--green);
    }

    .hero-desc {
      font-size: 15px;
      color: var(--text-muted);
      line-height: 1.65;
      margin-bottom: 28px;
      max-width: 520px;
    }

    .hero-actions {
      display: flex;
      align-items: center;
      gap: 16px;
      flex-wrap: wrap;
    }

    /* Mockup Dashboard */
    .hero-right {
      animation: heroIn 0.85s ease-out 0.1s both;
    }

    .mockup {
      background: rgba(19, 37, 61, 0.8);
      border: 1px solid var(--border);
      border-radius: 12px;
      overflow: hidden;
      box-shadow: 0 20px 48px rgba(0, 0, 0, 0.45);
      backdrop-filter: blur(10px);
    }

    .mock-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 10px 16px;
      background: rgba(255, 255, 255, 0.035);
      border-bottom: 1px solid var(--border);
    }

    .mock-dots {
      display: flex;
      align-items: center;
      gap: 6px;
    }

    .mock-dot {
      width: 9px;
      height: 9px;
      border-radius: 50%;
    }

    .mock-dot.dr { background: #ff5f56; }
    .mock-dot.dy { background: #ffbd2e; }
    .mock-dot.dg { background: #27c93f; }

    .mock-title {
      font-size: 11px;
      font-weight: 500;
      color: var(--text-muted);
      letter-spacing: 0.5px;
    }

    .mock-badge {
      font-size: 9.5px;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 1px;
      color: var(--gold);
      background: rgba(201, 168, 76, 0.12);
      border: 1px solid rgba(201, 168, 76, 0.25);
      padding: 2px 8px;
      border-radius: 20px;
    }

    .mock-body {
      padding: 16px;
      display: flex;
      flex-direction: column;
      gap: 12px;
    }

    .mock-kpis {
      display: grid;
      grid-template-columns: 1.3fr 1fr 1fr;
      gap: 8px;
    }

    .mock-kpi-card {
      background: rgba(255, 255, 255, 0.03);
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 10px 12px;
    }

    .kpi-lbl {
      font-size: 9px;
      font-weight: 600;
      letter-spacing: 1.2px;
      text-transform: uppercase;
      color: var(--text-muted);
      margin-bottom: 4px;
      display: block;
    }

    .kpi-val {
      font-size: 19px;
      font-weight: 700;
      line-height: 1.1;
      color: var(--white);
    }

    .kpi-val.green { color: var(--green); }
    .kpi-val.gold  { color: var(--gold); }

    .mock-chart-card {
      background: rgba(255, 255, 255, 0.03);
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 12px 14px;
    }

    .chart-top {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 10px;
    }

    .chart-lbl {
      font-size: 9px;
      font-weight: 600;
      letter-spacing: 1.2px;
      text-transform: uppercase;
      color: var(--text-muted);
    }

    .chart-sub {
      font-size: 9.5px;
      color: var(--text-subtle);
    }

    .bar-chart {
      display: flex;
      align-items: flex-end;
      gap: 6px;
      height: 72px;
      padding-bottom: 2px;
      border-bottom: 1px solid rgba(255, 255, 255, 0.07);
    }

    .bar-col {
      flex: 1;
      background: linear-gradient(180deg, var(--green) 0%, rgba(3, 128, 71, 0.25) 100%);
      border-radius: 3px 3px 0 0;
      height: var(--h, 50%);
      transition: opacity 0.2s;
    }

    .bar-col:hover {
      opacity: 0.85;
    }

    .mock-sent-card {
      background: rgba(255, 255, 255, 0.03);
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 10px 12px;
    }

    .sent-top {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 8px;
    }

    .sent-lbl {
      font-size: 9px;
      font-weight: 600;
      letter-spacing: 1.2px;
      text-transform: uppercase;
      color: var(--text-muted);
    }

    .sent-bar {
      display: flex;
      height: 6px;
      border-radius: 6px;
      overflow: hidden;
      gap: 2px;
      margin-bottom: 8px;
    }

    .sb-pos { background: var(--green); }
    .sb-neu { background: var(--gold); }
    .sb-neg { background: var(--danger); }

    .sent-legend {
      display: flex;
      gap: 14px;
    }

    .sent-item {
      display: flex;
      align-items: center;
      gap: 5px;
      font-size: 10.5px;
      color: var(--text-muted);
    }

    .s-dot {
      width: 6px;
      height: 6px;
      border-radius: 50%;
    }

    /* ── FITUR ── */
    .sec-head-row {
      display: flex;
      justify-content: space-between;
      align-items: flex-end;
      gap: 32px;
      margin-bottom: 32px;
      flex-wrap: wrap;
    }

    .fitur-grid {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 20px;
    }

    .card-fitur {
      background: var(--navy-card);
      border: 1px solid var(--border);
      border-radius: 10px;
      padding: 22px 24px;
      transition: border-color 0.2s ease, background 0.2s ease, transform 0.2s ease;
      min-height: 180px;
      display: flex;
      flex-direction: column;
    }

    .card-fitur:hover {
      border-color: var(--border-hover);
      background: rgba(30, 58, 95, 0.45);
      transform: translateY(-2px);
    }

    .card-icon {
      width: 40px;
      height: 40px;
      border-radius: 8px;
      background: rgba(3, 128, 71, 0.12);
      border: 1px solid rgba(3, 128, 71, 0.24);
      display: flex;
      align-items: center;
      justify-content: center;
      margin-bottom: 14px;
      flex-shrink: 0;
    }

    .card-icon svg {
      width: 20px;
      height: 20px;
      color: var(--green);
    }

    .card-title {
      font-size: 16px;
      font-weight: 600;
      color: var(--white);
      margin-bottom: 6px;
      line-height: 1.3;
    }

    .card-desc {
      font-size: 13.5px;
      color: var(--text-muted);
      line-height: 1.6;
    }

    /* ── CARA KERJA ── */
    .sec-cara-kerja .sec-head-row {
      margin-bottom: 40px;
    }

    .steps-grid {
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 20px;
      position: relative;
    }

    @media (min-width: 1024px) {
      .steps-grid::before {
        content: '';
        position: absolute;
        top: 20px;
        left: 36px;
        right: 36px;
        height: 2px;
        background: linear-gradient(90deg, rgba(3, 128, 71, 0.45) 0%, rgba(3, 128, 71, 0.15) 100%);
        z-index: 1;
      }
    }

    .card-step {
      background: var(--navy-card);
      border: 1px solid var(--border);
      border-radius: 10px;
      padding: 24px 20px;
      position: relative;
      z-index: 2;
      transition: border-color 0.2s ease, transform 0.2s ease;
      display: flex;
      flex-direction: column;
    }

    .card-step:hover {
      border-color: var(--border-hover);
      transform: translateY(-2px);
    }

    .step-num {
      width: 40px;
      height: 40px;
      border-radius: 50%;
      background: var(--navy);
      border: 2px solid var(--green);
      color: var(--green);
      font-size: 15px;
      font-weight: 700;
      display: flex;
      align-items: center;
      justify-content: center;
      margin-bottom: 16px;
      flex-shrink: 0;
    }

    .step-title {
      font-size: 16px;
      font-weight: 600;
      color: var(--white);
      margin-bottom: 8px;
      line-height: 1.3;
    }

    .step-desc {
      font-size: 13.5px;
      color: var(--text-muted);
      line-height: 1.6;
    }

    .chips-group {
      display: flex;
      flex-wrap: wrap;
      gap: 5px;
      margin-top: 12px;
    }

    .chip {
      font-size: 10.5px;
      font-weight: 500;
      padding: 3px 7px;
      border-radius: 4px;
      background: rgba(255, 255, 255, 0.05);
      border: 1px solid rgba(255, 255, 255, 0.1);
      color: rgba(255, 255, 255, 0.85);
      line-height: 1.2;
    }

    /* ── MENGAPA SMADIMENT ── */
    .why-layout {
      display: grid;
      grid-template-columns: 1fr 1.25fr;
      gap: 48px;
      align-items: center;
    }

    .why-info {
      max-width: 480px;
    }

    .why-grid {
      display: grid;
      grid-template-columns: repeat(2, 1fr);
      gap: 18px;
    }

    .card-why {
      background: var(--navy-card);
      border: 1px solid var(--border);
      border-radius: 10px;
      padding: 20px 22px;
      transition: border-color 0.2s ease, transform 0.2s ease;
      display: flex;
      flex-direction: column;
    }

    .card-why:hover {
      border-color: var(--border-hover);
      transform: translateY(-2px);
    }

    .card-why .card-icon {
      margin-bottom: 12px;
    }

    .card-why .card-title {
      font-size: 15.5px;
      margin-bottom: 6px;
    }

    /* ── CTA + FOOTER SCREEN ── */
    .sec-cta-footer {
      display: flex;
      flex-direction: column;
      justify-content: space-between;
    }

    .cta-center {
      margin: auto 0;
      text-align: center;
      padding: 40px 0;
    }

    .cta-inner {
      max-width: 680px;
      margin: 0 auto;
    }

    .cta-title {
      font-size: clamp(28px, 3.4vw, 44px);
      font-weight: 700;
      letter-spacing: -0.8px;
      line-height: 1.2;
      margin-bottom: 14px;
    }

    .cta-desc {
      font-size: 15.5px;
      color: var(--text-muted);
      line-height: 1.65;
      margin-bottom: 28px;
    }

    /* FOOTER */
    footer {
      margin-top: auto;
      border-top: 1px solid var(--border);
      background: rgba(9, 21, 37, 0.7);
      padding: 24px 0;
    }

    .foot-top {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding-bottom: 16px;
      border-bottom: 1px solid var(--border);
      flex-wrap: wrap;
      gap: 20px;
    }

    .foot-logo img {
      height: 32px;
      width: auto;
      display: block;
    }

    .foot-links {
      display: flex;
      gap: 28px;
      list-style: none;
      flex-wrap: wrap;
    }

    .foot-links a {
      font-size: 13px;
      color: var(--text-muted);
      text-decoration: none;
      transition: color 0.2s ease;
    }

    .foot-links a:hover {
      color: var(--white);
    }

    .foot-bottom {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding-top: 14px;
      flex-wrap: wrap;
      gap: 12px;
    }

    .foot-copy {
      font-size: 12.5px;
      color: var(--text-subtle);
    }

    .foot-powered {
      font-size: 11.5px;
      font-weight: 500;
      letter-spacing: 1.2px;
      text-transform: uppercase;
      color: var(--text-subtle);
    }

    .foot-powered b {
      color: var(--gold);
      font-weight: 600;
    }

    /* ── ANIMATION (Hero load only) ── */
    @keyframes heroIn {
      from {
        opacity: 0;
        transform: translateY(18px);
      }
      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    @media (prefers-reduced-motion: reduce) {
      *, *::before, *::after {
        animation-duration: 0.01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: 0.01ms !important;
        scroll-behavior: auto !important;
      }
    }

    /* ── HEIGHT BUDGET MEDIA QUERY (max-height: 760px) ── */
    @media (min-width: 1024px) and (max-height: 760px) {
      :root {
        --nav-height: 60px;
      }
      .sec-screen {
        padding-top: calc(var(--nav-height) + 16px);
        padding-bottom: 16px;
      }
      .hero-title {
        font-size: 38px;
        margin-bottom: 12px;
      }
      .hero-desc {
        font-size: 14px;
        margin-bottom: 20px;
      }
      .sec-title {
        font-size: 28px;
        margin-bottom: 6px;
      }
      .sec-desc {
        font-size: 14px;
      }
      .sec-head-row {
        margin-bottom: 20px;
      }
      .card-fitur {
        padding: 16px 18px;
        min-height: 160px;
      }
      .card-fitur .card-icon,
      .card-why .card-icon {
        width: 34px;
        height: 34px;
        margin-bottom: 10px;
      }
      .card-desc, .step-desc {
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
        font-size: 13px;
      }
      .card-step {
        padding: 18px 16px;
      }
      .step-num {
        width: 34px;
        height: 34px;
        font-size: 13px;
        margin-bottom: 12px;
      }
      .steps-grid::before {
        top: 17px;
      }
      .card-why {
        padding: 16px 18px;
      }
      .mock-body {
        padding: 12px;
        gap: 8px;
      }
      .bar-chart {
        height: 56px;
      }
      .cta-center {
        padding: 24px 0;
      }
      .cta-title {
        font-size: 30px;
        margin-bottom: 10px;
      }
      .cta-desc {
        font-size: 14px;
        margin-bottom: 20px;
      }
      footer {
        padding: 16px 0;
      }
    }

    /* ── RESPONSIVE MOBILE (< 1024px) ── */
    @media (max-width: 1023px) {
      nav {
        padding: 0 16px;
      }
      .nav-menu a:not(.nav-btn) {
        display: none;
      }
      .hero-grid,
      .why-layout {
        grid-template-columns: 1fr;
        gap: 36px;
      }
      .fitur-grid {
        grid-template-columns: repeat(2, 1fr);
      }
      .steps-grid {
        grid-template-columns: repeat(2, 1fr);
      }
      .why-grid {
        grid-template-columns: repeat(2, 1fr);
      }
    }

    @media (max-width: 640px) {
      .wrap {
        padding-left: 18px;
        padding-right: 18px;
      }
      .hero-title {
        font-size: 32px;
      }
      .fitur-grid,
      .steps-grid,
      .why-grid {
        grid-template-columns: 1fr;
      }
      .mock-kpis {
        grid-template-columns: 1fr;
      }
      .foot-top,
      .foot-bottom {
        flex-direction: column;
        align-items: flex-start;
      }
    }
  </style>
</head>
<body>

<!-- NAVBAR -->
<nav id="nav">
  <div class="wrap nav-inner">
    <a href="#" class="nav-logo" aria-label="SMADIMENT Home">
      <img src="{{ asset('images/SMADIMENT 2025-Putih.png') }}" alt="SMADIMENT Logo">
    </a>
    <div class="nav-menu">
      <a href="#fitur" class="nav-link">Fitur</a>
      <a href="#cara-kerja" class="nav-link">Cara Kerja</a>
      <a href="#mengapa" class="nav-link">Mengapa</a>
      <a href="{{ route('user.login') }}" class="btn-primary nav-btn">Masuk ke platform</a>
    </div>
  </div>
</nav>

<!-- SECTION 1: HERO -->
<section class="sec-screen sec-hero" id="hero">
  <div class="wrap">
    <div class="hero-grid">
      <!-- Left Column -->
      <div class="hero-left">
        <h1 class="hero-title">
          Understanding People,<br><em>Empowering Decisions.</em>
        </h1>
        <p class="hero-desc">
          Platform analitik media sosial berbasis AI untuk memantau tren real-time, mengukur sentimen publik, dan menghasilkan insight strategis yang presisi.
        </p>
        <div class="hero-actions">
          <a href="{{ route('user.login') }}" class="btn-primary" aria-label="Masuk ke platform SMADIMENT">
            Masuk ke platform
            <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
              <path d="M3 8h10M9 4l4 4-4 4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </a>
          <a href="#cara-kerja" class="link-secondary">
            Lihat cara kerja
            <svg width="14" height="14" viewBox="0 0 16 16" fill="none" aria-hidden="true">
              <path d="M6 12l4-4-4-4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </a>
        </div>
      </div>

      <!-- Right Column: Interactive CSS Mockup Dashboard -->
      <div class="hero-right">
        <div class="mockup" aria-label="Contoh tampilan dashboard SMADIMENT">
          <div class="mock-header">
            <div class="mock-dots">
              <span class="mock-dot dr"></span>
              <span class="mock-dot dy"></span>
              <span class="mock-dot dg"></span>
            </div>
            <span class="mock-title">SMADIMENT Dashboard</span>
            <span class="mock-badge">Contoh tampilan</span>
          </div>
          <div class="mock-body">
            <!-- 3 KPI Cards -->
            <div class="mock-kpis">
              <div class="mock-kpi-card">
                <span class="kpi-lbl">Total Mention</span>
                <div class="kpi-val">24,891</div>
              </div>
              <div class="mock-kpi-card">
                <span class="kpi-lbl">Positif</span>
                <div class="kpi-val green">68%</div>
              </div>
              <div class="mock-kpi-card">
                <span class="kpi-lbl">Reach</span>
                <div class="kpi-val gold">2.4M</div>
              </div>
            </div>

            <!-- Bar Chart -->
            <div class="mock-chart-card">
              <div class="chart-top">
                <span class="chart-lbl">Tren Percakapan Harian</span>
                <span class="chart-sub">12 Hari Terakhir</span>
              </div>
              <div class="bar-chart" aria-label="Grafik volume percakapan">
                <div class="bar-col" style="--h: 38%;" title="38%"></div>
                <div class="bar-col" style="--h: 62%;" title="62%"></div>
                <div class="bar-col" style="--h: 48%;" title="48%"></div>
                <div class="bar-col" style="--h: 76%;" title="76%"></div>
                <div class="bar-col" style="--h: 58%;" title="58%"></div>
                <div class="bar-col" style="--h: 92%;" title="92%"></div>
                <div class="bar-col" style="--h: 68%;" title="68%"></div>
                <div class="bar-col" style="--h: 52%;" title="52%"></div>
                <div class="bar-col" style="--h: 74%;" title="74%"></div>
                <div class="bar-col" style="--h: 86%;" title="86%"></div>
                <div class="bar-col" style="--h: 64%;" title="64%"></div>
                <div class="bar-col" style="--h: 96%;" title="96%"></div>
              </div>
            </div>

            <!-- Sentiment Bar -->
            <div class="mock-sent-card">
              <div class="sent-top">
                <span class="sent-lbl">Distribusi Sentimen</span>
              </div>
              <div class="sent-bar">
                <div class="sb-pos" style="width: 68%;" title="Positif: 68%"></div>
                <div class="sb-neu" style="width: 21%;" title="Netral: 21%"></div>
                <div class="sb-neg" style="width: 11%;" title="Negatif: 11%"></div>
              </div>
              <div class="sent-legend">
                <div class="sent-item"><span class="s-dot sb-pos"></span>Positif 68%</div>
                <div class="sent-item"><span class="s-dot sb-neu"></span>Netral 21%</div>
                <div class="sent-item"><span class="s-dot sb-neg"></span>Negatif 11%</div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- SECTION 2: FITUR -->
<section class="sec-screen" id="fitur">
  <div class="wrap">
    <div class="sec-head-row">
      <div>
        <h2 class="sec-title">Semua yang Anda butuhkan, satu platform</h2>
      </div>
      <p class="sec-desc">Dirancang untuk tim analis dan komunikator yang membutuhkan data media sosial yang akurat, terstruktur, dan siap digunakan.</p>
    </div>

    <div class="fitur-grid">
      <!-- Card 1 -->
      <div class="card-fitur">
        <div class="card-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="3"/>
            <path d="M2 12h3M19 12h3M12 2v3M12 19v3"/>
            <path d="M4.9 4.9l2.1 2.1M16.9 16.9l2.1 2.1M4.9 19.1l2.1-2.1M16.9 7.1l2.1-2.1"/>
          </svg>
        </div>
        <h3 class="card-title">Monitoring Real-Time</h3>
        <p class="card-desc">Pantau percakapan di berbagai saluran media sosial secara langsung dan sinkron dalam satu dasbor terpusat.</p>
      </div>

      <!-- Card 2 -->
      <div class="card-fitur">
        <div class="card-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="10"/>
            <path d="M12 2v20M2 12h20"/>
          </svg>
        </div>
        <h3 class="card-title">Plutchik Emotion Analysis</h3>
        <p class="card-desc">AI menganalisis 8 spektrum emosi manusia secara mendalam untuk menangkap nuansa respons publik secara presisi.</p>
      </div>

      <!-- Card 3 -->
      <div class="card-fitur">
        <div class="card-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="3" width="18" height="18" rx="2"/>
            <path d="M3 9h18M9 21V9"/>
            <path d="M14 14l2 2 4-4"/>
          </svg>
        </div>
        <h3 class="card-title">Visualisasi SOV & Radar</h3>
        <p class="card-desc">Sajikan Share of Voice (SOV), Emotion Radar, dan pergerakan tren harian melalui grafik interaktif yang mudah dibaca.</p>
      </div>

      <!-- Card 4 -->
      <div class="card-fitur">
        <div class="card-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M3 3h18v18H3zM3 9h18M9 21V9"/>
          </svg>
        </div>
        <h3 class="card-title">Data Overview</h3>
        <p class="card-desc">Ringkasan menyeluruh metrik performa project, akumulasi total mention, dan jangkauan audiens dalam sekejap.</p>
      </div>

      <!-- Card 5 -->
      <div class="card-fitur">
        <div class="card-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
            <polyline points="14 2 14 8 20 8"/>
            <line x1="16" y1="13" x2="8" y2="13"/>
            <line x1="16" y1="17" x2="8" y2="17"/>
          </svg>
        </div>
        <h3 class="card-title">Export PDF & PNG</h3>
        <p class="card-desc">Unduh laporan analitik instan per widget maupun seluruh halaman dengan template visual yang siap dipresentasikan.</p>
      </div>

      <!-- Card 6 -->
      <div class="card-fitur">
        <div class="card-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
            <circle cx="9" cy="7" r="4"/>
            <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
            <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
          </svg>
        </div>
        <h3 class="card-title">Author Analytic</h3>
        <p class="card-desc">Identifikasi influencer kunci dan akun paling berpengaruh yang menggerakkan opini serta narasi utama di tiap platform.</p>
      </div>
    </div>
  </div>
</section>

<!-- SECTION 3: CARA KERJA -->
<section class="sec-screen sec-cara-kerja" id="cara-kerja">
  <div class="wrap">
    <div class="sec-head-row">
      <div>
        <h2 class="sec-title">Dari data mentah ke insight strategis</h2>
      </div>
      <p class="sec-desc">Alur pemrosesan data end-to-end yang berjalan otomatis tanpa membebani pekerjaan manual tim Anda.</p>
    </div>

    <div class="steps-grid">
      <!-- Step 1 -->
      <div class="card-step">
        <div class="step-num">1</div>
        <h3 class="step-title">Project & Boolean Query</h3>
        <p class="step-desc">Tentukan parameter monitoring melalui Boolean Query presisi untuk memfilter topik atau isu tertentu secara spesifik.</p>
      </div>

      <!-- Step 2 (with chips) -->
      <div class="card-step">
        <div class="step-num">2</div>
        <h3 class="step-title">Multi-Platform Crawler</h3>
        <p class="step-desc">Crawler kami mengumpulkan data percakapan publik secara otomatis, terstruktur, dan berkala.</p>
        <div class="chips-group" aria-label="Platform yang didukung">
          <span class="chip">X</span>
          <span class="chip">Facebook</span>
          <span class="chip">Instagram</span>
          <span class="chip">YouTube</span>
          <span class="chip">TikTok</span>
          <span class="chip">Media Online</span>
        </div>
      </div>

      <!-- Step 3 -->
      <div class="card-step">
        <div class="step-num">3</div>
        <h3 class="step-title">NLP & Emotion Engine</h3>
        <p class="step-desc">Setiap konten diproses melalui Natural Language Processing (NLP) untuk klasifikasi polaritas sentimen dan 8 spektrum emosi.</p>
      </div>

      <!-- Step 4 -->
      <div class="card-step">
        <div class="step-num">4</div>
        <h3 class="step-title">Analytic Output & Export</h3>
        <p class="step-desc">Visualisasi komprehensif disajikan di dasbor interaktif dan siap diekspor ke format laporan PDF/PNG seketika.</p>
      </div>
    </div>
  </div>
</section>

<!-- SECTION 4: MENGAPA SMADIMENT -->
<section class="sec-screen" id="mengapa">
  <div class="wrap">
    <div class="why-layout">
      <!-- Left Column -->
      <div class="why-info">
        <h2 class="sec-title">Platform yang dirancang untuk hasil</h2>
        <p class="sec-desc">
          Dibangun dengan teknologi kecerdasan buatan mutakhir dan pemahaman mendalam tentang lanskap komunikasi publik di Indonesia.
        </p>
      </div>

      <!-- Right Column: 2x2 Grid -->
      <div class="why-grid">
        <!-- Card 1 -->
        <div class="card-why">
          <div class="card-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
              <circle cx="12" cy="12" r="10"/>
              <path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>
            </svg>
          </div>
          <h3 class="card-title">Optimasi Bahasa Indonesia</h3>
          <p class="card-desc">Model NLP dilatih mengenali ragam bahasa gaul, singkatan, slang daerah, dan konteks percakapan lokal Indonesia.</p>
        </div>

        <!-- Card 2 -->
        <div class="card-why">
          <div class="card-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
              <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
              <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
          </div>
          <h3 class="card-title">Keamanan Data Terjamin</h3>
          <p class="card-desc">Standar perlindungan data ketat dengan enkripsi menyeluruh untuk menjaga kerahasiaan analitik organisasi Anda.</p>
        </div>

        <!-- Card 3 -->
        <div class="card-why">
          <div class="card-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
              <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>
            </svg>
          </div>
          <h3 class="card-title">Skalabel & Andal</h3>
          <p class="card-desc">Infrastruktur cloud berkinerja tinggi yang siap menangani lonjakan data besar saat topik mendadak viral.</p>
        </div>

        <!-- Card 4 -->
        <div class="card-why">
          <div class="card-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
              <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
              <polyline points="22 4 12 14.01 9 11.01"/>
            </svg>
          </div>
          <h3 class="card-title">Insight yang Actionable</h3>
          <p class="card-desc">Bukan sekadar deretan angka mentah, melainkan sinyal jelas untuk tindakan mitigasi dan strategi komunikasi.</p>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- SECTION 5: CTA + FOOTER (1 LAYAR 100SVH) -->
<section class="sec-screen sec-cta-footer" id="cta">
  <div class="wrap cta-center">
    <div class="cta-inner">
      <h2 class="cta-title">Siap memulai<br>analitik yang lebih cerdas?</h2>
      <p class="cta-desc">Mulai pantau isu dan sentimen publik hari ini untuk pengambilan keputusan strategis yang lebih cepat dan terukur.</p>
      <div class="cta-actions">
        <a href="{{ route('user.login') }}" class="btn-primary" aria-label="Masuk ke platform SMADIMENT">
          Masuk ke platform
          <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
            <path d="M3 8h10M9 4l4 4-4 4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
        </a>
      </div>
    </div>
  </div>

  <!-- FOOTER -->
  <footer>
    <div class="wrap">
      <div class="foot-top">
        <div class="foot-logo">
          <img src="{{ asset('images/SMADIMENT 2025- warna.png') }}" alt="SMADIMENT Logo">
        </div>
        <ul class="foot-links">
          <li><a href="#fitur">Fitur</a></li>
          <li><a href="#cara-kerja">Cara Kerja</a></li>
          <li><a href="#mengapa">Mengapa</a></li>
          <li><a href="{{ route('user.login') }}">Masuk ke platform</a></li>
        </ul>
      </div>
      <div class="foot-bottom">
        <p class="foot-copy">&copy; {{ date('Y') }} SMADIMENT. Seluruh hak cipta dilindungi.</p>
        <p class="foot-powered">Powered by <b>Alcomedia.id</b></p>
      </div>
    </div>
  </footer>
</section>

<script>
  // Navbar scroll background toggle
  const nav = document.getElementById('nav');
  window.addEventListener('scroll', () => {
    nav.classList.toggle('scrolled', window.scrollY > 30);
  }, { passive: true });

  // Active Nav Link Spy via IntersectionObserver
  const sections = document.querySelectorAll('section[id]');
  const navLinks = document.querySelectorAll('.nav-link');

  const navObserver = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        const id = entry.target.getAttribute('id');
        navLinks.forEach(link => {
          const href = link.getAttribute('href');
          if (href === `#${id}`) {
            link.classList.add('active');
          } else {
            link.classList.remove('active');
          }
        });
      }
    });
  }, {
    rootMargin: '-30% 0px -50% 0px',
    threshold: 0.1
  });

  sections.forEach(sec => navObserver.observe(sec));
</script>
</body>
</html>
