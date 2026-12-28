@extends('mk.layouts.app')

@section('title', 'Word Cloud - SMADIMENT')

@section('styles')
  <style>
    /* ══ Design Tokens ══ */
    :root {
      --tm-primary: var(--bs-primary, #4361EE);
      --tm-primary-rgb: var(--bs-primary-rgb, 67, 97, 238);
      --tm-primary-lt: rgba(var(--tm-primary-rgb, 67, 97, 238), .10);
      --tm-green: #10B981;
      --tm-red: #EF4444;
      --slate-50: #F8FAFC;
      --slate-100: #F1F5F9;
      --slate-200: #E2E8F0;
      --slate-300: #CBD5E1;
      --slate-400: #94A3B8;
      --slate-500: #64748B;
      --slate-600: #475569;
      --slate-700: #334155;
      --slate-800: #1E293B;
      --slate-900: #0F172A;
      --radius: 8px;
      --radius-sm: 5px;
      --shadow-sm: 0 1px 3px rgba(15, 23, 42, .06), 0 1px 2px rgba(15, 23, 42, .04);
      --shadow-md: 0 4px 14px rgba(15, 23, 42, .08);
      --shadow-lg: 0 10px 30px rgba(15, 23, 42, .12);
    }

    /* ══ Animations ══ */
    @keyframes fadeUp { from{opacity:0;transform:translateY(12px)} to{opacity:1;transform:translateY(0)} }
    @keyframes spin { to{transform:rotate(360deg)} }
    @keyframes shimmer { 0%{background-position:-200% 0} 100%{background-position:200% 0} }
    @keyframes slideUp { from{opacity:0;transform:translateY(30px)} to{opacity:1;transform:translateY(0)} }

    .fade-up { animation: fadeUp .38s ease-out both; }
    .fade-up-d1 { animation-delay: .05s }
    .fade-up-d2 { animation-delay: .10s }
    .fade-up-d3 { animation-delay: .15s }

    /* ══ KPI Cards ══ */
    .kpi-icon-bg { width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:rgba(255,255,255,.2);font-size:24px;color:#fff;flex-shrink:0; }

    /* ══ Chart Container ══ */
    .tm-chart-wrap { position:relative;min-height:460px; }
    .wordcloud-container { min-height:490px;height:490px;position:relative;background:linear-gradient(135deg,#ffffff 0%,#f8fafc 100%);border-radius:var(--radius);display:flex;align-items:center;justify-content:center;overflow:hidden; }
    #wordCloudChart { width:100%!important;height:100%!important;cursor:pointer;position:absolute;top:0;left:0;z-index:1; }
    .wordcloud-hint { position:absolute;bottom:12px;right:16px;z-index:2;display:none;align-items:center;gap:5px;font-size:11px;color:var(--slate-400);pointer-events:none; }
    .wordcloud-hint i { font-size:13px; }
    .bar-chart-wrapper { position:relative;height:500px; }
    .pie-chart-wrapper { position:relative;height:500px;display:flex;align-items:center;justify-content:center; }

    /* ══ Chart switcher tabs ══ */
    .tm-switcher { display:flex;background:var(--slate-100);border:1px solid var(--slate-200);border-radius:var(--radius-sm);padding:2px;gap:2px; }
    .tm-switch-btn { padding:5px 14px;border-radius:3px;border:none;background:transparent;font-size:12px;font-weight:600;color:var(--slate-500);cursor:pointer;transition:all .13s;font-family:inherit; }
    .tm-switch-btn:hover { background:#fff;color:var(--slate-800); }
    .tm-switch-btn.active { background:#fff;color:var(--tm-primary);box-shadow:0 1px 4px rgba(0,0,0,.08); }
    .chart-view { display:none; }
    .chart-view.active { display:block; }

    /* ══ Topic list ══ */
    .topic-item { display:flex;align-items:center;gap:12px;padding:12px 16px;border-bottom:1px solid var(--slate-100);transition:background .12s,padding-left .12s;cursor:default; }
    .topic-item:last-child { border-bottom:none; }
    .topic-item:hover { background:var(--slate-50);padding-left:22px; }
    .topic-rank { font-size:12px;font-weight:800;color:var(--slate-400);min-width:28px;flex-shrink:0; }
    .topic-rank.top-3 { color:var(--tm-primary);font-size:13px; }
    .topic-name { flex:1;font-size:13px;font-weight:600;color:var(--slate-800); }
    .topic-count { background:var(--tm-primary-lt);color:var(--tm-primary);padding:3px 10px;border-radius:20px;font-size:12px;font-weight:700;white-space:nowrap; }

    /* ══ Skeleton / Spinner ══ */
    .sk-block { border-radius:4px;background:linear-gradient(90deg,var(--slate-100) 25%,var(--slate-200) 50%,var(--slate-100) 75%);background-size:200% 100%;animation:shimmer 1.4s infinite; }
    .tm-spinner { width:32px;height:32px;border:3px solid var(--slate-100);border-top-color:var(--tm-primary);border-radius:50%;animation:spin .7s linear infinite; }
    .tm-loading { display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;padding:60px 20px;color:var(--slate-400);font-size:12px;font-weight:600; }
    .tm-empty { display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;padding:60px 20px;color:var(--slate-400);font-size:12px;font-weight:600;text-align:center; }
    .tm-empty i { font-size:40px;color:var(--slate-300);display:block; }

    /* ══ Modal ══ */
    .tm-modal-overlay { display:none;position:fixed;inset:0;z-index:9000;background:rgba(15,23,42,.55);backdrop-filter:blur(6px);align-items:center;justify-content:center; }
    .tm-modal-overlay.active { display:flex; }
    .tm-modal-box { background:#fff;border-radius:var(--radius);width:90%;max-width:600px;max-height:80vh;display:flex;flex-direction:column;box-shadow:var(--shadow-lg);animation:slideUp .28s cubic-bezier(.4,0,.2,1); }
    .tm-modal-head { display:flex;justify-content:space-between;align-items:center;padding:14px 20px;border-bottom:1px solid var(--slate-200);background:var(--slate-50); }
    .tm-modal-head h5 { font-size:14px;font-weight:700;color:var(--slate-900);margin:0; }
    .tm-modal-close { width:28px;height:28px;border-radius:var(--radius-sm);background:#fff;border:1px solid var(--slate-200);cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--slate-500);font-size:16px;transition:all .14s; }
    .tm-modal-close:hover { background:var(--tm-red);border-color:var(--tm-red);color:#fff; }
    .tm-modal-body { padding:16px 20px 20px;overflow-y:auto;flex:1; }
    .tm-modal-body::-webkit-scrollbar { width:4px; }
    .tm-modal-body::-webkit-scrollbar-thumb { background:var(--slate-200);border-radius:99px; }
    .tm-modal-search { width:100%;padding:8px 12px;margin-bottom:14px;border:1px solid var(--slate-200);border-radius:var(--radius-sm);font-size:12px;font-family:inherit;outline:none;transition:border-color .14s; }
    .tm-modal-search:focus { border-color:var(--tm-primary);box-shadow:0 0 0 3px var(--tm-primary-lt); }

    /* ════════════════════════════════════════
       EXPORT STYLES
    ════════════════════════════════════════ */
    .page-export-bar{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;background:#fff;border:1px solid var(--slate-200);border-radius:var(--radius);padding:9px 14px;margin-bottom:20px;box-shadow:var(--shadow-sm)}
    .page-export-bar-left{display:flex;align-items:center;gap:8px;font-size:12px;font-weight:700;color:var(--slate-600)}
    .page-export-bar-left i{font-size:15px;color:var(--tm-primary)}
    .page-export-bar-right{display:flex;gap:8px}
    .page-export-btn{display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;border-radius:var(--radius-sm);font-size:16px;cursor:pointer;transition:all .15s ease;border:1.5px solid transparent;font-family:inherit}
    .page-export-btn-pdf{background:#fff3f3;color:#dc2626;border-color:#fca5a5}
    .page-export-btn-pdf:hover{background:#dc2626;color:#fff;border-color:#dc2626}
    .page-export-btn-img{background:var(--tm-primary-lt);color:var(--tm-primary);border-color:rgba(67,97,238,.3)}
    .page-export-btn-img:hover{background:var(--tm-primary);color:#fff;border-color:var(--tm-primary)}
    .page-export-btn:disabled{opacity:.55;cursor:not-allowed;pointer-events:none}
    .page-export-btn .export-spinner{width:13px;height:13px;border:2px solid currentColor;border-top-color:transparent;border-radius:50%;animation:spin .65s linear infinite;display:none}
    .page-export-btn.exporting .export-spinner{display:inline-block}
    .page-export-btn.exporting .export-icon{display:none}
    .card-exp-btn{display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:var(--radius-sm);font-size:14px;cursor:pointer;flex-shrink:0;transition:all .14s ease;border:1px solid transparent;font-family:inherit;background:transparent}
    .card-exp-btn-pdf{color:#dc2626;border-color:#fca5a5;background:#fff3f3}
    .card-exp-btn-pdf:hover{background:#dc2626;color:#fff;border-color:#dc2626}
    .card-exp-btn-img{color:var(--tm-primary);border-color:rgba(67,97,238,.3);background:var(--tm-primary-lt)}
    .card-exp-btn-img:hover{background:var(--tm-primary);color:#fff;border-color:var(--tm-primary)}
    .card-exp-btn:disabled{opacity:.45;cursor:not-allowed;pointer-events:none}
    .card-exp-btn .export-spinner{width:11px;height:11px;border:2px solid currentColor;border-top-color:transparent;border-radius:50%;animation:spin .65s linear infinite;display:none}
    .card-exp-btn.exporting .export-spinner{display:inline-block}
    .card-exp-btn.exporting .export-icon{display:none}
    .export-toast{position:fixed;bottom:24px;left:50%;transform:translateX(-50%) translateY(20px);background:var(--slate-900);color:#fff;border-radius:var(--radius);padding:10px 18px;font-size:12px;font-weight:600;box-shadow:var(--shadow-lg);z-index:99999;opacity:0;pointer-events:none;transition:opacity .22s ease,transform .22s ease;display:flex;align-items:center;gap:8px;white-space:nowrap}
    .export-toast.show{opacity:1;transform:translateX(-50%) translateY(0)}
    .export-toast.success{background:#065f46}
    .export-toast.error{background:#991b1b}

    @media(max-width:768px) {
      .wordcloud-container { min-height:380px;height:380px; }
      .bar-chart-wrapper, .pie-chart-wrapper { height:360px; }
      .tm-switch-btn { padding:5px 10px;font-size:11px; }
    }
  </style>
  {{-- ══ Slide Drawer for Topic Articles ══ --}}
  <div id="wcDrawerOverlay" onclick="TMApp.closeDrawer()" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,.42);backdrop-filter:blur(3px);z-index:9000;"></div>
  <div id="wcDrawer" style="display:none;position:fixed;top:0;right:0;bottom:0;width:460px;max-width:100vw;background:#fff;z-index:9001;box-shadow:-8px 0 32px rgba(15,23,42,.18);flex-direction:column;border-left:1px solid #e2e8f0;">
    <div style="display:flex;align-items:center;gap:10px;padding:14px 16px;border-bottom:1px solid #e2e8f0;background:#f8fafc;">
      <div class="avtar avtar-xs bg-light-primary rounded-circle"><i class="ph ph-newspaper f-16 text-primary"></i></div>
      <div style="flex:1;min-width:0;">
        <div id="wcDrawerTitle" style="font-size:14px;font-weight:700;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">Topic</div>
        <div id="wcDrawerSub" style="font-size:11px;color:#64748b;">Memuat artikel…</div>
      </div>
      <button onclick="TMApp.closeDrawer()" style="width:28px;height:28px;border-radius:4px;border:1px solid #e2e8f0;background:#fff;cursor:pointer;display:flex;align-items:center;justify-content:center;color:#64748b;"><i class="ph ph-x"></i></button>
    </div>
    <div id="wcDrawerBody" style="flex:1;overflow-y:auto;padding:12px 16px;"></div>
  </div>

@endsection

@section('page-title', 'Word Cloud')

@section('content')

  {{-- ══ Filter ══ --}}
  @include('mk.layouts.partials.filter-datepicker')

  {{-- ════ PAGE EXPORT WRAPPER ════ --}}
  <div id="pageExportArea">

   {{-- ══ KPI Cards ══ --}}
<div class="row g-3 mb-3">
  <div class="col-md-4">
    <div class="card h-100 text-white kpi-card-hover fade-up fade-up-d1" style="background:#06B6D4;">
      <div class="card-body">
        <div class="d-flex align-items-center">
          <div class="flex-grow-1">
            <p class="mb-1 text-white text-opacity-75 f-12">Total Topics</p>
            <h3 class="mb-0 text-white f-w-300" id="statTotalTopics">—</h3>
            <p class="mb-0 mt-2 text-white text-opacity-75 f-12"><i class="ph ph-circle-dashed me-1"></i>Unique topics</p>
          </div>
          <div class="flex-shrink-0 ms-3"><div class="kpi-icon-bg"><i class="ph ph-hash"></i></div></div>
        </div>
      </div>
    </div>
  </div>
   <div class="col-md-4">
    <div class="card h-100 text-white kpi-card-hover fade-up fade-up-d3" style="background:#F59E0B;">
      <div class="card-body">
        <div class="d-flex align-items-center">
          <div class="flex-grow-1">
            <p class="mb-1 text-white text-opacity-75 f-12">Total Mentions</p>
            <h3 class="mb-0 text-white f-w-300" id="statTotalMentions">—</h3>
            <p class="mb-0 mt-2 text-white text-opacity-75 f-12"><i class="ph ph-chat-dots me-1"></i>Across all topics</p>
          </div>
          <div class="flex-shrink-0 ms-3"><div class="kpi-icon-bg"><i class="ph ph-activity"></i></div></div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="card h-100 text-white kpi-card-hover fade-up fade-up-d2" style="background:#4CAF50;">
      <div class="card-body">
        <div class="d-flex align-items-center">
          <div class="flex-grow-1" style="min-width:0;">
            <p class="mb-1 text-white text-opacity-75 f-12">Top Topic</p>
            <h3 class="mb-0 text-white f-w-300" id="statTopTopic" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">—</h3>
            <p class="mb-0 mt-2 text-white text-opacity-75 f-12"><i class="ph ph-trend-up me-1"></i>Most mentioned</p>
          </div>
          <div class="flex-shrink-0 ms-3"><div class="kpi-icon-bg"><i class="ph ph-star"></i></div></div>
        </div>
      </div>
    </div>
  </div>
</div>
  {{-- ══ Page Export Toolbar ══ --}}
  <div class="page-export-bar" data-html2canvas-ignore="true">
    <div class="page-export-bar-left">
      <i class="ph ph-export"></i>
      <span>Export Halaman</span>
      <span class="badge bg-light-secondary text-muted ms-1" style="font-size:10px;">KPI + Chart + Topic List</span>
    </div>
    <div class="page-export-bar-right">
      <button type="button" class="page-export-btn page-export-btn-pdf" id="pageExportPdfBtn"
              onclick="WCExport.run('pdf', this)" title="Export halaman sebagai PDF">
        <i class="ph ph-file-pdf export-icon"></i>
        <span class="export-spinner"></span>
      </button>
      <button type="button" class="page-export-btn page-export-btn-img" id="pageExportImgBtn"
              onclick="WCExport.run('image', this)" title="Export halaman sebagai PNG">
        <i class="ph ph-image export-icon"></i>
        <span class="export-spinner"></span>
      </button>
    </div>
  </div>

  {{-- ══ Chart Card ══ --}}
  <div class="card mb-3">
    <div id="card-export-chart">
    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
      <div class="d-flex align-items-center gap-2">
        <div class="avtar avtar-xs bg-light-primary rounded-circle"><i class="ph ph-cloud f-18 text-primary"></i></div>
        <div>
          <h6 class="mb-0" id="chartTitle">Topic Word Cloud</h6>
          <small class="text-muted">Visualisasi topik berdasarkan frekuensi mention</small>
        </div>
      </div>
      <div class="d-flex align-items-center gap-2 flex-wrap">
        <div class="tm-switcher">
          <button class="tm-switch-btn active" onclick="TMApp.switchChart('wordcloud')" id="btnWordCloud">
            <i class="ph ph-cloud me-1"></i>Word Cloud
          </button>
          <button class="tm-switch-btn" onclick="TMApp.switchChart('bar')" id="btnBar">
            <i class="ph ph-chart-bar me-1"></i>Bar Chart
          </button>
          <button class="tm-switch-btn" onclick="TMApp.switchChart('pie')" id="btnPie">
            <i class="ph ph-chart-donut me-1"></i>Pie Chart
          </button>
        </div>
        {{-- Card export buttons --}}
        <div class="d-flex gap-1" data-html2canvas-ignore="true">
          <button class="card-exp-btn card-exp-btn-pdf"
                  onclick="WCExport.runCard('card-export-chart','chart','pdf',this)"
                  title="Export PDF"><i class="ph ph-file-pdf export-icon"></i><span class="export-spinner"></span></button>
          <button class="card-exp-btn card-exp-btn-img"
                  onclick="WCExport.runCard('card-export-chart','chart','image',this)"
                  title="Export PNG"><i class="ph ph-image export-icon"></i><span class="export-spinner"></span></button>
        </div>
      </div>
    </div>
    <div class="card-body p-3">

      {{-- Word Cloud --}}
      <div class="chart-view active" id="wordCloudView">
        <div class="wordcloud-container">
          <div class="tm-loading" id="wordCloudLoading"><div class="tm-spinner"></div><span>Loading topics…</span></div>
          <div id="wordCloudChart" style="display:none;"></div>
          <div class="wordcloud-hint" id="wordCloudHint"><i class="ph ph-cursor-click"></i> Klik kata untuk melihat berita terkait</div>
        </div>
      </div>

      {{-- Bar Chart --}}
      <div class="chart-view" id="barChartView">
        <div class="bar-chart-wrapper"><canvas id="barChart"></canvas></div>
      </div>

      {{-- Pie Chart --}}
      <div class="chart-view" id="pieChartView">
        <div class="pie-chart-wrapper"><canvas id="pieChart"></canvas></div>
      </div>

    </div>
    </div>{{-- /card-export-chart --}}
  </div>

  {{-- ══ Topic List Card ══ --}}
  <div class="card mb-3">
    <div id="card-export-topiclist">
    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
      <div class="d-flex align-items-center gap-2">
        <div class="avtar avtar-xs bg-light-primary rounded-circle"><i class="ph ph-list-numbers f-18 text-primary"></i></div>
        <div>
          <h6 class="mb-0">Topic Details</h6>
          <small class="text-muted">Daftar topik beserta jumlah mention</small>
        </div>
      </div>
      <div class="d-flex align-items-center gap-2">
        <span class="badge bg-light-primary text-primary rounded-pill" id="topicCountBadge">Loading…</span>
        {{-- Card export buttons --}}
        <div class="d-flex gap-1" data-html2canvas-ignore="true">
          <button class="card-exp-btn card-exp-btn-pdf"
                  onclick="WCExport.runCard('card-export-topiclist','topiclist','pdf',this)"
                  title="Export PDF"><i class="ph ph-file-pdf export-icon"></i><span class="export-spinner"></span></button>
          <button class="card-exp-btn card-exp-btn-img"
                  onclick="WCExport.runCard('card-export-topiclist','topiclist','image',this)"
                  title="Export PNG"><i class="ph ph-image export-icon"></i><span class="export-spinner"></span></button>
        </div>
      </div>
    </div>
    <div class="card-body p-0" id="topicList">
      <div class="tm-loading"><div class="tm-spinner"></div><span>Memuat data…</span></div>
    </div>
<div class="card-footer bg-transparent border-top" id="viewAllWrap" style="display:none;" data-html2canvas-ignore="true">
      <button class="btn btn-primary btn-sm w-100" onclick="TMApp.openModal()">
        <i class="ph ph-list me-1"></i>View All Topics
      </button>
    </div>
    </div>{{-- /card-export-topiclist --}}
  </div>

  {{-- /pageExportArea --}}
  </div>

  {{-- Export Toast --}}
  <div class="export-toast" id="exportToast">
    <i class="ph ph-check-circle" id="exportToastIcon"></i>
    <span id="exportToastMsg">Exporting…</span>
  </div>

  {{-- ══ Modal ══ --}}
  <div class="tm-modal-overlay" id="tmModalOverlay" onclick="TMApp.closeModalOnOverlay(event)">
    <div class="tm-modal-box" onclick="event.stopPropagation()">
      <div class="tm-modal-head">
        <h5>All Topics</h5>
        <button class="tm-modal-close" onclick="TMApp.closeModal()"><i class="ph ph-x"></i></button>
      </div>
      <div class="tm-modal-body">
        <input type="text" class="tm-modal-search" id="modalSearch" placeholder="Search topics…">
        <div id="modalTopicList"></div>
      </div>
    </div>
  </div>

  {{-- ══ Slide Drawer for Topic Articles ══ --}}
  <div id="wcDrawerOverlay" onclick="TMApp.closeDrawer()" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,.42);backdrop-filter:blur(3px);z-index:9000;"></div>
  <div id="wcDrawer" style="display:none;position:fixed;top:0;right:0;bottom:0;width:460px;max-width:100vw;background:#fff;z-index:9001;box-shadow:-8px 0 32px rgba(15,23,42,.18);flex-direction:column;border-left:1px solid #e2e8f0;">
    <div style="display:flex;align-items:center;gap:10px;padding:14px 16px;border-bottom:1px solid #e2e8f0;background:#f8fafc;">
      <div class="avtar avtar-xs bg-light-primary rounded-circle"><i class="ph ph-newspaper f-16 text-primary"></i></div>
      <div style="flex:1;min-width:0;">
        <div id="wcDrawerTitle" style="font-size:14px;font-weight:700;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">Topic</div>
        <div id="wcDrawerSub" style="font-size:11px;color:#64748b;">Memuat artikel…</div>
      </div>
      <button onclick="TMApp.closeDrawer()" style="width:28px;height:28px;border-radius:4px;border:1px solid #e2e8f0;background:#fff;cursor:pointer;display:flex;align-items:center;justify-content:center;color:#64748b;"><i class="ph ph-x"></i></button>
    </div>
    <div id="wcDrawerBody" style="flex:1;overflow-y:auto;padding:12px 16px;"></div>
  </div>

@endsection

@section('scripts')
  {{-- Export dependencies --}}
  <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"
          crossorigin="anonymous" referrerpolicy="no-referrer"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"
          crossorigin="anonymous" referrerpolicy="no-referrer"></script>
  <script src="https://cdn.jsdelivr.net/npm/echarts@5.4.3/dist/echarts.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/echarts-wordcloud@2.1.0/dist/echarts-wordcloud.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

  <script>
    'use strict';

    /* ══════════════════════════════════════════════════
       TMApp — core logic (tidak berubah)
    ══════════════════════════════════════════════════ */
    const TMApp = (() => {
      const _urlP = new URLSearchParams(window.location.search);
      const projectId = _urlP.get('project_id');
      const startDate = _urlP.get('start_date') || '{{ $startDate }}';
      const endDate   = _urlP.get('end_date')   || '{{ $endDate }}';

      let topicsData      = [];
      let barChartInst    = null;
      let pieChartInst    = null;
      let wordCloudInst   = null;
      let currentChart    = 'wordcloud';

      const $ = id => document.getElementById(id);
      const nF = n => parseInt(n || 0).toLocaleString('id-ID');
      function getPrimary() { return getComputedStyle(document.documentElement).getPropertyValue('--bs-primary').trim() || '#4361EE'; }

      function init() {
        if (!projectId) { _showEmpty('Pilih project dari sidebar terlebih dahulu.'); return; }
        _load();
        const search = $('modalSearch');
        if (search) search.addEventListener('input', e => {
          const q = e.target.value.toLowerCase();
          document.querySelectorAll('#modalTopicList .topic-item').forEach(el => {
            el.style.display = (el.dataset.name || '').includes(q) ? '' : 'none';
          });
        });
      }

      async function _load() {
        try {
          const r = await fetch(`/mk/api/news/word-cloud?project_id=${projectId}&start_date=${startDate}&end_date=${endDate}`);
          const j = await r.json();
          let list = [];
          if (Array.isArray(j.topics) && j.topics.length) {
            list = j.topics;
          } else if (Array.isArray(j.data) && j.data.length) {
            list = j.data;
          } else if (j.data?.data?.phrases && typeof j.data.data.phrases === 'object') {
            list = Object.entries(j.data.data.phrases).map(([name, count]) => ({ name, count: Number(count || 0) }));
          }
          if (!j.success || !list.length) { _showEmpty('Tidak ada topik untuk periode ini.'); return; }
          topicsData = list;
          _updateStats(topicsData);
          _renderWordCloud(topicsData);
          _renderList(topicsData);
        } catch (e) {
          console.error(e);
          _showEmpty('Gagal memuat data. Silakan coba lagi.');
        }
      }

      function _updateStats(topics) {
        const total    = topics.length;
        const topTopic = topics[0]?.name || '-';
        const mentions = topics.reduce((s, t) => s + t.count, 0);
        $('statTotalTopics').textContent  = nF(total);
        $('statTopTopic').textContent     = topTopic;
        $('statTotalMentions').textContent= nF(mentions);
        $('topicCountBadge').textContent  = total + ' topics';
      }

      function switchChart(type) {
        document.querySelectorAll('.tm-switch-btn').forEach(b => b.classList.remove('active'));
        document.querySelectorAll('.chart-view').forEach(v => v.classList.remove('active'));
        currentChart = type;
        const titleMap = { wordcloud:'Topic Word Cloud', bar:'Topic Bar Chart', pie:'Topic Distribution' };
        $('chartTitle').textContent = titleMap[type];
        if (type === 'wordcloud') {
          $('btnWordCloud').classList.add('active');
          $('wordCloudView').classList.add('active');
          if (topicsData.length) _renderWordCloud(topicsData);
        } else if (type === 'bar') {
          $('btnBar').classList.add('active');
          $('barChartView').classList.add('active');
          if (!barChartInst && topicsData.length) _renderBar(topicsData);
        } else if (type === 'pie') {
          $('btnPie').classList.add('active');
          $('pieChartView').classList.add('active');
          if (!pieChartInst && topicsData.length) _renderPie(topicsData);
        }
      }

      function _cleanWord(str) {
        if (!str) return '';
        if (/ð(?:Ÿ|[\u0080-\u02FF])|â[^\p{L}\p{N}\s]|ï¸|\uFFFD/u.test(str)) return '';
        const txt = document.createElement('textarea');
        txt.innerHTML = str;
        let val = txt.value || str;
        val = val.replace(/&[a-zA-Z0-9#]+;/g, ' ')
                 .replace(/<[^>]*>/g, ' ')
                 .replace(/[\p{So}\p{Cs}\uFE0E\uFE0F\u200D]+/gu, ' ')
                 .replace(/[#@_]/g, ' ')
                 .replace(/^[\s\-–—,.;:!?_"'`()\[\]{}]+|[\s\-–—,.;:!?_"'`()\[\]{}]+$/g, '')
                 .replace(/\s+/g, ' ')
                 .trim();
        if (!val || val.length < 2) return '';
        if (!val.includes(' ') && /^(?=.{7,18}$)(?=.*[a-z])(?=.*[A-Z])(?:.*[A-Z].*[a-z].*[A-Z].*[a-z]*[A-Z]|.*\d.*[A-Za-z]|.*[A-Za-z].*\d)/.test(val) && !/^[A-Z][a-z]+[A-Z]{2,}$/.test(val)) {
          return '';
        }
        return val;
      }

      function _renderWordCloud(topics) {
        const chartDiv  = $('wordCloudChart');
        const loadingEl = $('wordCloudLoading');
        const hintEl    = $('wordCloudHint');
        if (!chartDiv || typeof echarts === 'undefined') return;
        if (!topics.length) { _showEmpty('Tidak ada topik.'); return; }
        loadingEl.style.display = 'none';
        chartDiv.style.display  = 'block';
        hintEl.style.display    = 'flex';
        const top      = topics.slice(0, 120);
        const primary  = getPrimary();
        const isMobile = window.innerWidth < 640;
        const colors   = [primary,'#0284c7','#10B981','#8b5cf6','#f59e0b','#ef4444','#06b6d4','#6366f1','#ec4899','#14b8a6','#f97316'];
        const wordData = top.map(t => {
          const cleanName = _cleanWord(t.name);
          if (!cleanName || /^[\d\W_]+$/.test(cleanName)) return null;
          return {
            name  : cleanName,
            value : Math.pow(Math.max(1, t.count), 0.45),
            _topic: t,
          };
        }).filter(Boolean);

        if (!wordData.length) { _showEmpty('Tidak ada topik bersih untuk periode ini.'); return; }

        if (wordCloudInst) wordCloudInst.dispose();
        wordCloudInst = echarts.init(chartDiv, null, { renderer:'canvas', devicePixelRatio:window.devicePixelRatio || 1 });
        wordCloudInst.setOption({
          tooltip: {
            show:true, trigger:'item',
            backgroundColor:'#fff', borderColor:'#E2E8F0', borderWidth:1, padding:12,
            textStyle:{ color:'#0F172A', fontSize:12, fontFamily:'inherit' },
            shadowBlur:16, shadowColor:'rgba(0,0,0,.08)', shadowOffsetY:4,
            formatter: p => `<div style="font-family:inherit;min-width:140px;">
                              <div style="font-weight:700;font-size:13px;color:#0F172A;margin-bottom:4px;text-align:center;">${p.name}</div>
                              <div style="font-size:12px;color:#64748B;text-align:center;"><strong>${nF(p.data._topic?.count || 0)}</strong> mentions</div>
                            </div>`,
          },
          series:[{
            type:'wordCloud', shape:'circle', keepAspect:false, left:'center', top:'center',
            width:'96%', height:'94%', right:null, bottom:null,
            sizeRange: isMobile ? [12, 42] : [14, 62],
            rotationRange:[-15, 15], rotationStep:15, gridSize: isMobile ? 5 : 6,
            drawOutOfBound:false, shrinkToFit:true, layoutAnimation:false,
            textStyle:{ fontFamily:'Poppins, Inter, sans-serif', fontWeight:'600', color:()=>colors[Math.floor(Math.random()*colors.length)] },
            emphasis:{ focus:'self', textStyle:{ textShadowBlur:10, textShadowColor:'rgba(0,0,0,0.3)', fontWeight:'bold' } },
            data:wordData,
          }],
        }, true);
        wordCloudInst.on('click', p => {
          if (p && p.name) openDrawer(p.name);
        });
        let rtimer;
        window.addEventListener('resize', () => { clearTimeout(rtimer); rtimer=setTimeout(()=>{ if(wordCloudInst) wordCloudInst.resize(); }, 250); });
      }

      function _renderBar(topics) {
        const ctx = $('barChart')?.getContext('2d');
        if (!ctx) return;
        if (barChartInst) barChartInst.destroy();
        const top     = topics.slice(0, 20);
        const primary = getPrimary();
        barChartInst = new Chart(ctx, {
          type:'bar',
          data:{ labels:top.map(t=>t.name), datasets:[{ label:'Mentions', data:top.map(t=>t.count), backgroundColor:primary+'CC', borderColor:primary, borderWidth:2, borderRadius:6 }] },
          options:{
            indexAxis:'y', responsive:true, maintainAspectRatio:false,
            plugins:{
              legend:{ display:false },
              tooltip:{ backgroundColor:'rgba(15,23,42,.95)', padding:12, titleFont:{size:13,weight:'bold',family:'inherit'}, bodyFont:{size:12,family:'inherit'}, borderColor:primary, borderWidth:1, callbacks:{ label:c=>`Mentions: ${nF(c.parsed.x)}` } }
            },
            scales:{
              x:{ beginAtZero:true, grid:{color:'rgba(226,232,240,.6)'}, ticks:{font:{weight:'600',family:'inherit',size:11}} },
              y:{ grid:{display:false}, ticks:{font:{weight:'600',size:12,family:'inherit'}} }
            }
          }
        });
      }

      function _renderPie(topics) {
        const ctx = $('pieChart')?.getContext('2d');
        if (!ctx) return;
        if (pieChartInst) pieChartInst.destroy();
        const top    = topics.slice(0, 10);
        const others = topics.slice(10).reduce((s,t)=>s+t.count,0);
        const labels = [...top.map(t=>t.name)];
        const data   = [...top.map(t=>t.count)];
        if (others > 0) { labels.push('Others'); data.push(others); }
        const colors = ['#4361EE','#10B981','#2FC6F6','#8b5cf6','#f59e0b','#ef4444','#06b6d4','#3b82f6','#ec4899','#6366f1','#94a3b8'];
        pieChartInst = new Chart(ctx, {
          type:'doughnut',
          data:{ labels, datasets:[{ data, backgroundColor:colors, borderColor:'#fff', borderWidth:3, hoverOffset:14 }] },
          options:{
            responsive:true, maintainAspectRatio:false,
            plugins:{
              legend:{ position:'right', labels:{ padding:18, font:{size:12,weight:'600',family:'inherit'}, generateLabels:c=>c.data.labels.map((l,i)=>({ text:`${l} (${nF(c.data.datasets[0].data[i])})`, fillStyle:c.data.datasets[0].backgroundColor[i], hidden:false, index:i })) } },
              tooltip:{ backgroundColor:'rgba(15,23,42,.95)', padding:12, titleFont:{size:13,weight:'bold',family:'inherit'}, bodyFont:{size:12,family:'inherit'}, borderColor:'#4361EE', borderWidth:1, callbacks:{ label:c=>{ const tot=c.dataset.data.reduce((a,b)=>a+b,0); return `${c.label}: ${nF(c.parsed)} (${((c.parsed/tot)*100).toFixed(1)}%)`; } } }
            }
          }
        });
      }

      function _renderList(topics) {
        const listEl      = $('topicList');
        const viewAllWrap = $('viewAllWrap');
        if (!listEl) return;
        if (!topics.length) { listEl.innerHTML=`<div class="tm-empty"><i class="ph ph-folder-open"></i><span>Tidak ada topik</span></div>`; viewAllWrap.style.display='none'; return; }
        listEl.innerHTML = topics.slice(0, 10).map((t,i) => {
          const rank = i + 1;
          return `<div class="topic-item" style="cursor:pointer;" onclick="TMApp.openDrawer('${t.name.replace(/'/g, "\\'")}')"><span class="topic-rank${rank<=3?' top-3':''}">#${rank}</span><span class="topic-name">${t.name}</span><span class="topic-count">${nF(t.count)}</span></div>`;
        }).join('');
        viewAllWrap.style.display = topics.length > 10 ? '' : 'none';
      }

      function openModal() {
        const overlay = $('tmModalOverlay'), listEl = $('modalTopicList');
        listEl.innerHTML = topicsData.map((t,i) => {
          const rank = i + 1;
          return `<div class="topic-item" style="cursor:pointer;" data-name="${t.name.toLowerCase()}" onclick="TMApp.closeModal();TMApp.openDrawer('${t.name.replace(/'/g, "\\'")}')"><span class="topic-rank${rank<=3?' top-3':''}">#${rank}</span><span class="topic-name">${t.name}</span><span class="topic-count">${nF(t.count)}</span></div>`;
        }).join('');
        overlay.classList.add('active');
        document.body.style.overflow = 'hidden';
        setTimeout(() => $('modalSearch')?.focus(), 100);
      }
      function closeModal() { $('tmModalOverlay').classList.remove('active'); document.body.style.overflow=''; if($('modalSearch'))$('modalSearch').value=''; }
      function closeModalOnOverlay(e) { if (e.target.id==='tmModalOverlay') closeModal(); }

      function _showEmpty(msg) {
        const html = `<div class="tm-empty"><i class="ph ph-warning-circle"></i><span>${msg}</span></div>`;
        $('wordCloudLoading').innerHTML = html;
        $('topicList').innerHTML        = html;
        $('statTotalTopics').textContent  = '0';
        $('statTopTopic').textContent     = '—';
        $('statTotalMentions').textContent= '0';
        $('topicCountBadge').textContent  = '0 topics';
        $('viewAllWrap').style.display    = 'none';
      }

      function _esc(s) {
        return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
      }

      async function openDrawer(topic) {
        const ov = $('wcDrawerOverlay'), dr = $('wcDrawer'), body = $('wcDrawerBody');
        if (!ov || !dr || !body) return;
        $('wcDrawerTitle').textContent = `Topic: "${topic}"`;
        $('wcDrawerSub').textContent = 'Memuat artikel berita…';
        body.innerHTML = '<div class="tm-loading"><div class="tm-spinner"></div><span>Memuat…</span></div>';
        ov.style.display = 'block';
        dr.style.display = 'flex';
        try {
          const url = `/mk/api/topic-mentions?project_id=${projectId}&media=doc&start_date=${startDate}&end_date=${endDate}&keyword=${encodeURIComponent(topic)}`;
          const r = await fetch(url);
          const j = await r.json();
          const items = j.data || [];
          $('wcDrawerSub').textContent = `${items.length} artikel berita ditemukan`;
          if (!items.length) {
            body.innerHTML = '<div class="tm-empty"><i class="ph ph-newspaper"></i><span>Tidak ada artikel ditemukan untuk topik ini.</span></div>';
            return;
          }
          body.innerHTML = items.map(it => {
            const title = _esc(it.title || it.content || 'Untitled');
            const snip = _esc((it.snippet || it.content || '').slice(0, 180));
            const pub = _esc(it.publisher || it.author || 'Online News');
            const dt = _esc((it.date || '').slice(0, 10));
            const link = it.url || `https://www.google.com/search?q=${encodeURIComponent(it.title || topic)}`;
            return `<div style="border:1px solid #e2e8f0;border-radius:6px;padding:12px;margin-bottom:10px;background:#fff;">
              <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:6px;">
                <span style="font-size:10px;font-weight:700;color:#038047;background:#e6f4ed;padding:2px 7px;border-radius:3px;">${pub}</span>
                ${dt ? `<span style="font-size:11px;color:#94a3b8;">${dt}</span>` : ''}
              </div>
              <div style="font-size:13px;font-weight:700;color:#0f172a;line-height:1.4;margin-bottom:5px;">${title}</div>
              ${snip && snip !== title ? `<div style="font-size:12px;color:#64748b;line-height:1.45;margin-bottom:8px;">${snip}</div>` : ''}
              <a href="${_esc(link)}" target="_blank" rel="noopener noreferrer" style="font-size:11px;font-weight:600;color:#038047;text-decoration:none;"><i class="ph ph-arrow-square-out me-1"></i>Buka Berita Asli</a>
            </div>`;
          }).join('');
        } catch (e) {
          body.innerHTML = '<div class="tm-empty"><i class="ph ph-warning-circle"></i><span>Gagal memuat artikel.</span></div>';
        }
      }

      function closeDrawer() {
        const ov = $('wcDrawerOverlay'), dr = $('wcDrawer');
        if (ov) ov.style.display = 'none';
        if (dr) dr.style.display = 'none';
      }

      /* expose wordCloudInst & barChartInst for export resize */
      function getInsts() { return { wordCloudInst, barChartInst, pieChartInst, currentChart }; }

      document.addEventListener('DOMContentLoaded', init);
      return { switchChart, openModal, closeModal, closeModalOnOverlay, openDrawer, closeDrawer, getInsts };
    })();

  /* ════════════════════════════════════════════════════════
   EXPORT MODULE — Word Cloud (FIXED)
════════════════════════════════════════════════════════ */
const WCExport = (() => {
    const _urlP     = new URLSearchParams(window.location.search);
    const _pid      = _urlP.get('project_id') || '';
    let _toastTimer = null;

    function _toast(msg, type='default', duration=3200) {
        const t=document.getElementById('exportToast'), m=document.getElementById('exportToastMsg'), ico=document.getElementById('exportToastIcon');
        if(!t||!m) return;
        m.textContent = msg;
        t.className   = 'export-toast show '+(type!=='default'?type:'');
        const icons   = { success:'ph-check-circle', error:'ph-x-circle', default:'ph-spinner' };
        ico.className = 'ph '+(icons[type]||icons.default);
        clearTimeout(_toastTimer);
        _toastTimer   = setTimeout(()=>t.classList.remove('show'), duration);
    }

    function _btnState(btn, loading) {
        if(!btn) return;
        btn.disabled = loading;
        btn.classList.toggle('exporting', loading);
    }

    /* ── Freeze / unfreeze semua animasi ── */
    let _freezeStyle = null;
    function _freezeAnimations() {
        if (_freezeStyle) return;
        _freezeStyle = document.createElement('style');
        _freezeStyle.id = '__export_freeze__';
        _freezeStyle.textContent = `
            *, *::before, *::after {
                animation-play-state: paused !important;
                animation-duration: 0s !important;
                animation-delay: 0s !important;
                transition-duration: 0s !important;
                transition-delay: 0s !important;
            }
            /* Paksa semua elemen visible (fix fadeUp opacity:0) */
            .fade-up, .fade-up-d1, .fade-up-d2, .fade-up-d3 {
                opacity: 1 !important;
                transform: none !important;
                animation: none !important;
            }
            /* Fix skeleton shimmer */
            .sk-block {
                animation: none !important;
                background: #e2e8f0 !important;
            }
        `;
        document.head.appendChild(_freezeStyle);
    }

    function _unfreezeAnimations() {
        if (_freezeStyle) {
            _freezeStyle.remove();
            _freezeStyle = null;
        }
    }

    /* Resize semua chart aktif sebelum capture */
    function _resizeAll() {
        const { wordCloudInst, barChartInst, pieChartInst } = TMApp.getInsts();
        if(wordCloudInst) { try{ wordCloudInst.resize(); }catch(e){} }
        if(barChartInst)  { try{ barChartInst.resize();  }catch(e){} }
        if(pieChartInst)  { try{ pieChartInst.resize();  }catch(e){} }
    }

    async function _capture() {
        const area = document.getElementById('pageExportArea');
        if(!area) throw new Error('pageExportArea tidak ditemukan');

        /* 1. Scroll ke atas */
        window.scrollTo({ top: 0 });

        /* 2. Freeze semua animasi */
        _freezeAnimations();

        /* 3. Resize chart */
        _resizeAll();

        /* 4. Tunggu browser selesai repaint */
        await new Promise(r => setTimeout(r, 600));

        try {
            const canvas = await html2canvas(area, {
                scale           : 2,
                useCORS         : true,
                allowTaint      : false,
                backgroundColor : '#f1f5f9',
                logging         : false,
                removeContainer : true,
                windowWidth     : document.documentElement.scrollWidth,
                windowHeight    : area.scrollHeight,
                height          : area.scrollHeight,
                onclone         : (clonedDoc) => {
                    /* Pada dokumen clone: matikan semua animasi + fix opacity */
                    const s = clonedDoc.createElement('style');
                    s.textContent = `
                        *, *::before, *::after {
                            animation: none !important;
                            transition: none !important;
                        }
                        .fade-up, .fade-up-d1, .fade-up-d2, .fade-up-d3 {
                            opacity: 1 !important;
                            transform: none !important;
                        }
                        [data-html2canvas-ignore] { display: none !important; }
                    `;
                    clonedDoc.head.appendChild(s);

                    /* Sembunyikan tombol export di clone */
                    ['pageExportPdfBtn','pageExportImgBtn'].forEach(id => {
                        const el = clonedDoc.getElementById(id);
                        if(el) el.style.display = 'none';
                    });
                },
            });
            return canvas;
        } finally {
            /* 5. Unfreeze animasi setelah capture selesai */
            _unfreezeAnimations();
        }
    }

    /* Per-card capture */
    async function _captureCard(areaId, cardKey) {
        const area = document.getElementById(areaId);
        if(!area) throw new Error('Area #'+areaId+' tidak ditemukan');

        if(cardKey === 'chart') {
            const { wordCloudInst, barChartInst, pieChartInst, currentChart } = TMApp.getInsts();
            if(currentChart==='wordcloud' && wordCloudInst) { try{ wordCloudInst.resize(); }catch(e){} }
            if(currentChart==='bar'       && barChartInst)  { try{ barChartInst.resize();  }catch(e){} }
            if(currentChart==='pie'       && pieChartInst)  { try{ pieChartInst.resize();  }catch(e){} }
        }

        _freezeAnimations();
        await new Promise(r => setTimeout(r, 400));

        try {
            return await html2canvas(area, {
                scale           : 2,
                useCORS         : true,
                allowTaint      : false,
                backgroundColor : '#ffffff',
                logging         : false,
                removeContainer : true,
                onclone         : (clonedDoc) => {
                    const s = clonedDoc.createElement('style');
                    s.textContent = `
                        *, *::before, *::after { animation: none !important; transition: none !important; }
                        .fade-up, .fade-up-d1, .fade-up-d2, .fade-up-d3 { opacity: 1 !important; transform: none !important; }
                        [data-html2canvas-ignore] { display: none !important; }
                    `;
                    clonedDoc.head.appendChild(s);
                },
            });
        } finally {
            _unfreezeAnimations();
        }
    }

    function _drawHeader(doc, pW, margin, subtitle) {
        doc.setFillColor(67, 97, 238);
        doc.rect(0, 0, pW, 11, 'F');
        doc.setTextColor(255,255,255); doc.setFontSize(9); doc.setFont('helvetica','bold');
        doc.text('SMADIMENT — Word Cloud'+(subtitle?' · '+subtitle:''), margin, 7.5);
        const now = new Date().toLocaleDateString('id-ID',{ day:'2-digit', month:'short', year:'numeric', hour:'2-digit', minute:'2-digit' });
        doc.setFontSize(7); doc.setFont('helvetica','normal');
        doc.text('Generated: '+now, pW-margin, 7.5, { align:'right' });
    }

    async function _paginate(pdf, canvas, margin) {
        const pW = pdf.internal.pageSize.getWidth();
        const pH = pdf.internal.pageSize.getHeight();
        const usableW = pW - margin*2;
        const usableH = pH - margin*2 - 14;
        const ratio   = usableW / canvas.width;
        const sliceH  = usableH / ratio;
        let srcY=0, pageNum=0;
        while(srcY < canvas.height) {
            if(pageNum > 0) { pdf.addPage(); _drawHeader(pdf, pW, margin); }
            const srcSlice = Math.min(sliceH, canvas.height-srcY);
            const dstH     = srcSlice * ratio;
            const slice    = document.createElement('canvas');
            slice.width=canvas.width; slice.height=Math.ceil(srcSlice);
            slice.getContext('2d').drawImage(canvas,0,srcY,canvas.width,srcSlice,0,0,canvas.width,srcSlice);
            pdf.addImage(slice.toDataURL('image/png'),'PNG',margin,14,usableW,dstH);
            pdf.setFontSize(7); pdf.setTextColor(148,163,184);
            pdf.text(`Halaman ${pageNum+1}`, pW/2, pH-3, { align:'center' });
            srcY+=srcSlice; pageNum++;
        }
    }

    async function _exportPdf() {
        const canvas = await _capture();
        const { jsPDF } = window.jspdf;
        const pdf = new jsPDF({ orientation:'portrait', unit:'mm', format:'a4' });
        _drawHeader(pdf, pdf.internal.pageSize.getWidth(), 10);
        await _paginate(pdf, canvas, 10);
        const stamp = new Date().toISOString().slice(0,10).replace(/-/g,'');
        pdf.save(`wordcloud_${_pid}_${stamp}.pdf`);
    }

    async function _exportImage() {
        const canvas = await _capture();
        const stamp  = new Date().toISOString().slice(0,10).replace(/-/g,'');
        const link   = document.createElement('a');
        link.download = `wordcloud_${_pid}_${stamp}.png`;
        link.href     = canvas.toDataURL('image/png');
        link.click();
    }

    const _cardLabels = { chart:'Topic Visualization', topiclist:'Topic Details' };
    const _cardFiles  = { chart:'topic-chart',         topiclist:'topic-list'   };

    async function runCard(areaId, cardKey, type, btn) {
        if(!window.html2canvas)                  { _toast('html2canvas tidak tersedia','error'); return; }
        if(type==='pdf' && !window.jspdf?.jsPDF) { _toast('jsPDF tidak tersedia','error'); return; }
        _btnState(btn, true);
        _toast(type==='pdf' ? 'Menyiapkan PDF card…' : 'Mengambil gambar card…', 'default', 99999);
        try {
            const canvas = await _captureCard(areaId, cardKey);
            const label  = _cardLabels[cardKey] || cardKey;
            const file   = _cardFiles[cardKey]  || cardKey;
            const stamp  = new Date().toISOString().slice(0,10).replace(/-/g,'');
            const fname  = `wordcloud_${file}_${_pid}_${stamp}`;
            if(type === 'image') {
                const link = document.createElement('a');
                link.download = fname+'.png';
                link.href     = canvas.toDataURL('image/png');
                link.click();
                _toast('Gambar berhasil diunduh!', 'success');
            } else {
                const { jsPDF } = window.jspdf;
                const landscape = canvas.width > canvas.height;
                const pdf = new jsPDF({ orientation:landscape?'landscape':'portrait', unit:'mm', format:'a4' });
                const pW  = pdf.internal.pageSize.getWidth();
                _drawHeader(pdf, pW, 10, label);
                await _paginate(pdf, canvas, 10);
                pdf.save(fname+'.pdf');
                _toast('PDF berhasil diunduh!', 'success');
            }
        } catch(err) {
            console.error('[WCExport.runCard]', err);
            _toast('Export gagal: '+err.message, 'error');
        } finally {
            _btnState(btn, false);
        }
    }

    async function run(type, btn) {
        if(!window.html2canvas)                  { _toast('html2canvas tidak tersedia','error'); return; }
        if(type==='pdf' && !window.jspdf?.jsPDF) { _toast('jsPDF tidak tersedia','error'); return; }
        const btnPdf = document.getElementById('pageExportPdfBtn');
        const btnImg = document.getElementById('pageExportImgBtn');
        _btnState(btnPdf, true); _btnState(btnImg, true);
        _toast(type==='pdf' ? 'Menyiapkan PDF…' : 'Mengambil gambar…', 'default', 99999);
        try {
            if(type==='pdf') { await _exportPdf();   _toast('PDF berhasil diunduh!',   'success'); }
            else             { await _exportImage(); _toast('Gambar berhasil diunduh!','success'); }
        } catch(err) {
            console.error('[WCExport]', err);
            _toast('Export gagal: '+err.message, 'error');
        } finally {
            _btnState(btnPdf, false); _btnState(btnImg, false);
        }
    }

    return { run, runCard };
})();
  </script>
  {{-- ══ Slide Drawer for Topic Articles ══ --}}
  <div id="wcDrawerOverlay" onclick="TMApp.closeDrawer()" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,.42);backdrop-filter:blur(3px);z-index:9000;"></div>
  <div id="wcDrawer" style="display:none;position:fixed;top:0;right:0;bottom:0;width:460px;max-width:100vw;background:#fff;z-index:9001;box-shadow:-8px 0 32px rgba(15,23,42,.18);flex-direction:column;border-left:1px solid #e2e8f0;">
    <div style="display:flex;align-items:center;gap:10px;padding:14px 16px;border-bottom:1px solid #e2e8f0;background:#f8fafc;">
      <div class="avtar avtar-xs bg-light-primary rounded-circle"><i class="ph ph-newspaper f-16 text-primary"></i></div>
      <div style="flex:1;min-width:0;">
        <div id="wcDrawerTitle" style="font-size:14px;font-weight:700;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">Topic</div>
        <div id="wcDrawerSub" style="font-size:11px;color:#64748b;">Memuat artikel…</div>
      </div>
      <button onclick="TMApp.closeDrawer()" style="width:28px;height:28px;border-radius:4px;border:1px solid #e2e8f0;background:#fff;cursor:pointer;display:flex;align-items:center;justify-content:center;color:#64748b;"><i class="ph ph-x"></i></button>
    </div>
    <div id="wcDrawerBody" style="flex:1;overflow-y:auto;padding:12px 16px;"></div>
  </div>

@endsection