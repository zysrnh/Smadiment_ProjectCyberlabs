@extends('mk.layouts.app')

@section('title', 'X Emotion Analysis - SMADIMENT')

@section('styles')
<style>
:root {
    --primary: #038047; --primary-rgb: 3,128,71; --primary-lt: rgba(3,128,71,.10);
    --dark: #273B4A; --white: #FFFFFF; --bg: #F1F5F8;
    --green: #038047; --red: #EF4444;
    --amber: #F59E0B; --cyan: #06B6D4; --violet: #8B5CF6;
    --orange: #F97316; --indigo: #6366F1; --blue: #3B82F6; --purple: #A855F7; --emerald: #10B981;
    --slate-50: #F8FAFC; --slate-100: #F1F5F9; --slate-200: #E2E8F0; --slate-300: #CBD5E1;
    --slate-400: #94A3B8; --slate-500: #64748B; --slate-600: #475569; --slate-700: #334155;
    --slate-800: #1E293B; --slate-900: #0F172A;
    --radius: 8px; --radius-sm: 5px;
    --shadow-sm: 0 1px 3px rgba(15,23,42,.06), 0 1px 2px rgba(15,23,42,.04);
    --shadow-lg: 0 10px 30px rgba(15,23,42,.12);
}
@keyframes fadeUp { from{opacity:0;transform:translateY(12px)} to{opacity:1;transform:translateY(0)} }
@keyframes shimmer { 0%{background-position:-200% 0} 100%{background-position:200% 0} }
@keyframes spin { to{transform:rotate(360deg)} }
@keyframes slideInRight { from{transform:translateX(100%);opacity:0} to{transform:translateX(0);opacity:1} }
@keyframes slideOutRight { from{transform:translateX(0);opacity:1} to{transform:translateX(100%);opacity:0} }
@keyframes overlayIn { from{opacity:0} to{opacity:1} }
@keyframes overlayOut { from{opacity:1} to{opacity:0} }
@keyframes kpiShimmer { 0%{left:-100%} 100%{left:150%} }
@keyframes kpiIconBounce { 0%,100%{transform:scale(1) rotate(0)} 30%{transform:scale(1.25) rotate(-10deg)} 60%{transform:scale(1.1) rotate(6deg)} }

.kpi-icon-bg { width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:rgba(255,255,255,.2);font-size:24px;color:#fff;flex-shrink:0; }
.sk-block { border-radius:4px;background:linear-gradient(90deg,var(--slate-100) 25%,var(--slate-200) 50%,var(--slate-100) 75%);background-size:200% 100%;animation:shimmer 1.4s infinite; }
.spin-ring { width:26px;height:26px;border:2.5px solid var(--slate-100);border-top-color:var(--primary);border-radius:50%;animation:spin .65s linear infinite; }
.spinner-state { display:flex;flex-direction:column;align-items:center;justify-content:center;padding:48px 20px;gap:12px;color:var(--slate-400);font-size:12px;font-weight:600; }

.fea-tabs { display:flex;gap:2px;background:var(--slate-100);border:1px solid var(--slate-200);border-radius:var(--radius-sm);padding:2px;margin-bottom:16px;overflow-x:auto;scrollbar-width:none; }
.fea-tabs::-webkit-scrollbar { display:none; }
.fea-tab-btn { flex:1;display:flex;align-items:center;justify-content:center;gap:6px;padding:7px 12px;border-radius:4px;border:none;background:transparent;font-size:12px;font-weight:600;color:var(--slate-500);cursor:pointer;transition:background .13s,color .13s;white-space:nowrap;min-width:fit-content; }
.fea-tab-btn:hover { background:#fff;color:var(--slate-800); }
.fea-tab-btn.active { background:#fff;color:var(--primary);box-shadow:0 1px 4px rgba(0,0,0,.08); }
.fea-tab-chip { display:inline-flex;align-items:center;justify-content:center;min-width:20px;height:16px;padding:0 5px;border-radius:3px;font-size:9px;font-weight:800;background:var(--primary-lt);color:var(--primary); }
.fea-tab-btn:not(.active) .fea-tab-chip { background:var(--slate-100);color:var(--slate-400); }

.fea-toggle-group { display:flex;background:var(--slate-50);border-radius:var(--radius-sm);padding:2px;gap:2px;border:1px solid var(--slate-200); }
.fea-toggle-btn { display:flex;align-items:center;gap:4px;padding:4px 10px;border-radius:3px;border:none;background:transparent;font-size:11px;font-weight:600;color:var(--slate-500);cursor:pointer;transition:background .12s,color .12s; }
.fea-toggle-btn:hover { background:#fff;color:var(--slate-800); }
.fea-toggle-btn.active { background:#fff;color:var(--primary);box-shadow:0 1px 3px rgba(0,0,0,.07); }

.fea-post-list { display:flex;flex-direction:column; }
.fea-post { display:flex;align-items:flex-start;gap:12px;padding:12px 16px;border-bottom:1px solid var(--slate-100);transition:background .12s;cursor:pointer; }
.fea-post:last-child { border-bottom:none; }
.fea-post:hover { background:var(--slate-50); }
.fea-post-rank { width:22px;height:22px;border-radius:50%;background:var(--slate-100);border:1px solid var(--slate-200);display:flex;align-items:center;justify-content:center;font-size:9px;font-weight:800;color:var(--slate-400);flex-shrink:0;margin-top:8px; }
.fea-post-rank--1 { background:linear-gradient(135deg,#ffd700,#F59E0B);color:#7c5900;border-color:#ffd700; }
.fea-post-rank--2 { background:linear-gradient(135deg,#c0c0c0,#9ca3af);color:#3d3d3d;border-color:#c0c0c0; }
.fea-post-rank--3 { background:linear-gradient(135deg,#cd7f32,#b06820);color:#fff;border-color:#cd7f32; }
.fea-post-av { width:36px;height:36px;border-radius:50%;flex-shrink:0;color:#fff;font-weight:700;font-size:12px;display:flex;align-items:center;justify-content:center;border:1.5px solid var(--slate-200);overflow:hidden; }
.fea-post-av img { width:100%;height:100%;object-fit:cover;border-radius:50%; }
.fea-post-body { flex:1;min-width:0; }
.fea-post-author { font-size:12.5px;font-weight:700;color:var(--slate-900);white-space:nowrap;overflow:hidden;text-overflow:ellipsis; }
.fea-post-date { font-size:10px;color:var(--slate-400);margin-top:1px;margin-bottom:4px; }
.fea-post-text { font-size:11.5px;color:var(--slate-500);line-height:1.55;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;margin-bottom:6px;word-break:break-word; }
.fea-post-stats { display:flex;align-items:center;gap:4px;flex-wrap:wrap; }
.fea-metric { display:inline-flex;align-items:center;gap:3px;padding:2px 6px;border-radius:3px;font-size:10px;font-weight:700;background:var(--slate-100);color:var(--slate-500);white-space:nowrap; }
.fea-metric--amber { background:rgba(245,158,11,.1);color:#92400e; }
.fea-metric--cyan { background:rgba(6,182,212,.1);color:#164e63; }
.fea-metric--blue { background:rgba(59,130,246,.1);color:#1e40af; }
.fea-sent { display:inline-flex;align-items:center;padding:2px 6px;border-radius:3px;font-size:9px;font-weight:800;text-transform:uppercase;letter-spacing:.3px; }
.fea-sent--pos { background:#d1fae5;color:#065f46; }
.fea-sent--neg { background:#fee2e2;color:#991b1b; }
.fea-sent--neu { background:var(--slate-100);color:var(--slate-500); }
.fea-emo-badge { display:inline-flex;align-items:center;gap:4px;padding:2px 7px;border-radius:3px;font-size:9px;font-weight:800;text-transform:capitalize;border:1px solid transparent; }
.fea-emo-badge .emo-dot { width:6px;height:6px;border-radius:50%;flex-shrink:0; }
.fea-view-link { display:inline-flex;align-items:center;gap:3px;font-size:9.5px;font-weight:700;color:var(--primary);text-decoration:none;padding:2px 6px;border-radius:3px;background:var(--primary-lt);border:1px solid rgba(3,128,71,.2);transition:background .12s,color .12s;margin-left:auto; }
.fea-view-link:hover { background:var(--primary);color:#fff; }

.fea-pagination { display:flex;align-items:center;justify-content:space-between;padding:10px 16px;border-top:1px solid var(--slate-100);flex-wrap:wrap;gap:8px; }
.fea-pag-info { font-size:11px;color:var(--slate-400);font-weight:500; }
.fea-pag-controls { display:flex;align-items:center;gap:3px; }
.fea-pag-btn { min-width:28px;height:28px;display:inline-flex;align-items:center;justify-content:center;padding:0 6px;border-radius:var(--radius-sm);border:1px solid var(--slate-200);background:#fff;font-size:11px;font-weight:600;color:var(--slate-500);cursor:pointer;transition:all .12s;user-select:none; }
.fea-pag-btn:hover:not(:disabled):not(.is-active) { border-color:var(--primary);color:var(--primary);background:var(--primary-lt); }
.fea-pag-btn.is-active { background:var(--primary);border-color:var(--primary);color:#fff; }
.fea-pag-btn:disabled { opacity:.35;cursor:not-allowed; }

.chart-loading { position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;background:#fff;z-index:2;transition:opacity .3s; }
.chart-loading.hidden { opacity:0;pointer-events:none; }
.chart-loading span { font-size:11px;font-weight:600;color:var(--slate-400); }
.chart-empty { height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;color:var(--slate-400);font-size:12px;font-weight:600; }
.chart-empty i { font-size:34px;color:var(--slate-300);display:block; }

.donut-legend { display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:4px; }
.donut-leg-item { display:flex;align-items:center;gap:5px;font-size:11px;font-weight:600;color:var(--slate-500);padding:3px 8px;background:var(--slate-50);border-radius:3px;border:1px solid var(--slate-200);cursor:pointer;transition:border-color .12s,background .12s,color .12s; }
.donut-leg-item:hover { border-color:var(--primary);background:var(--primary-lt);color:var(--primary); }
.donut-dot { width:8px;height:8px;border-radius:50%;flex-shrink:0; }

.kpi-card-hover { will-change:transform,box-shadow;cursor:default;position:relative !important;overflow:hidden !important;transition:transform .25s cubic-bezier(.34,1.56,.64,1),box-shadow .25s ease,filter .25s ease; }
.kpi-card-hover::before { content:'';position:absolute;top:0;bottom:0;left:-100%;width:60%;background:linear-gradient(90deg,transparent,rgba(255,255,255,.22),transparent);pointer-events:none;z-index:1; }
.kpi-card-hover:hover { transform:translateY(-6px) scale(1.025);box-shadow:0 20px 40px rgba(0,0,0,.25);filter:brightness(1.07); }
.kpi-card-hover:hover::before { animation:kpiShimmer .6s ease forwards; }
.kpi-card-hover:hover .kpi-icon-bg { background:rgba(255,255,255,.35) !important; }
.kpi-card-hover:hover .kpi-icon-bg i { animation:kpiIconBounce .5s cubic-bezier(.34,1.56,.64,1) both;display:inline-block; }

.page-export-bar { display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;background:#fff;border:1px solid var(--slate-200);border-radius:var(--radius);padding:9px 14px;margin-bottom:20px;box-shadow:var(--shadow-sm); }
.page-export-bar-left { display:flex;align-items:center;gap:8px;font-size:12px;font-weight:700;color:var(--slate-600); }
.page-export-bar-left i { font-size:15px;color:var(--primary); }
.page-export-bar-right { display:flex;gap:8px; }
.page-export-btn { display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;border-radius:var(--radius-sm);font-size:16px;cursor:pointer;transition:all .15s ease;border:1.5px solid transparent;font-family:inherit; }
.page-export-btn-pdf { background:#fff3f3;color:#dc2626;border-color:#fca5a5; }
.page-export-btn-pdf:hover { background:#dc2626;color:#fff;border-color:#dc2626; }
.page-export-btn-img { background:var(--primary-lt);color:var(--primary);border-color:rgba(3,128,71,.3); }
.page-export-btn-img:hover { background:var(--primary);color:#fff;border-color:var(--primary); }
.page-export-btn:disabled { opacity:.55;cursor:not-allowed;pointer-events:none; }
.page-export-btn .export-spinner { width:13px;height:13px;border:2px solid currentColor;border-top-color:transparent;border-radius:50%;animation:spin .65s linear infinite;display:none; }
.page-export-btn.exporting .export-spinner { display:inline-block; }
.page-export-btn.exporting .export-icon { display:none; }
.card-exp-btn { display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:var(--radius-sm);font-size:14px;cursor:pointer;flex-shrink:0;transition:all .14s ease;border:1px solid transparent;font-family:inherit;background:transparent; }
.card-exp-btn-pdf { color:#dc2626;border-color:#fca5a5;background:#fff3f3; }
.card-exp-btn-pdf:hover { background:#dc2626;color:#fff;border-color:#dc2626; }
.card-exp-btn-img { color:var(--primary);border-color:rgba(3,128,71,.3);background:var(--primary-lt); }
.card-exp-btn-img:hover { background:var(--primary);color:#fff;border-color:var(--primary); }
.card-exp-btn:disabled { opacity:.45;cursor:not-allowed;pointer-events:none; }
.card-exp-btn .export-spinner { width:11px;height:11px;border:2px solid currentColor;border-top-color:transparent;border-radius:50%;animation:spin .65s linear infinite;display:none; }
.card-exp-btn.exporting .export-spinner { display:inline-block; }
.card-exp-btn.exporting .export-icon { display:none; }

.export-toast { position:fixed;bottom:24px;left:50%;transform:translateX(-50%) translateY(20px);background:var(--slate-900);color:#fff;border-radius:var(--radius);padding:10px 18px;font-size:12px;font-weight:600;box-shadow:var(--shadow-lg);z-index:99999;opacity:0;pointer-events:none;transition:opacity .22s ease,transform .22s ease;display:flex;align-items:center;gap:8px;white-space:nowrap; }
.export-toast.show { opacity:1;transform:translateX(-50%) translateY(0); }
.export-toast.success { background:#065f46; }
.export-toast.error { background:#991b1b; }

.do-panel-overlay { position:fixed;inset:0;z-index:9000;background:rgba(15,23,42,.45);backdrop-filter:blur(4px);display:none; }
.do-panel-overlay.show { display:block;animation:overlayIn .22s ease-out; }
.do-panel-overlay.hiding { animation:overlayOut .22s ease-out forwards; }
.do-panel { position:fixed;top:0;right:0;bottom:0;z-index:9001;width:480px;max-width:100vw;background:#fff;display:none;flex-direction:column;border-left:1px solid var(--slate-200);box-shadow:-8px 0 40px rgba(15,23,42,.16); }
.do-panel.show { display:flex;animation:slideInRight .28s cubic-bezier(.4,0,.2,1); }
.do-panel.hiding { animation:slideOutRight .24s cubic-bezier(.4,0,.2,1) forwards; }
.do-panel-header { display:flex;align-items:center;gap:10px;padding:14px 16px;border-bottom:1px solid var(--slate-200);background:var(--slate-50);flex-shrink:0; }
.do-panel-dot { width:9px;height:9px;border-radius:50%;flex-shrink:0; }
.do-panel-title { font-size:13px;font-weight:700;color:var(--slate-900);flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap; }
.do-panel-count { background:var(--primary);color:#fff;border-radius:10px;padding:1px 9px;font-size:11px;font-weight:800;flex-shrink:0; }
.do-panel-close { width:28px;height:28px;border-radius:var(--radius-sm);border:1px solid var(--slate-200);background:#fff;cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--slate-500);font-size:16px;transition:all .14s;flex-shrink:0; }
.do-panel-close:hover { background:var(--red);border-color:var(--red);color:#fff; }
.do-panel-actions { display:flex;align-items:center;gap:7px;padding:7px 12px;border-bottom:1px solid var(--slate-200);background:#fff;flex-shrink:0; }
.do-panel-meta { flex:1;font-size:10px;font-weight:700;color:var(--slate-400);text-transform:uppercase;letter-spacing:.5px;display:flex;align-items:center;gap:5px; }
.do-panel-list { overflow-y:auto;flex:1;padding:2px 0;min-height:0; }
.do-panel-list::-webkit-scrollbar { width:4px; }
.do-panel-list::-webkit-scrollbar-thumb { background:var(--slate-200);border-radius:99px; }
.do-panel-item { display:flex;gap:10px;padding:10px 14px;border-bottom:1px solid var(--slate-50);cursor:pointer;transition:background .1s;align-items:flex-start; }
.do-panel-item:hover { background:#f0f9ff; }
.do-panel-item:last-child { border-bottom:none; }
.do-panel-avatar { width:36px;height:36px;border-radius:50%;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:12px;color:#fff;border:1.5px solid var(--slate-200);overflow:hidden; }
.do-panel-avatar img { width:100%;height:100%;object-fit:cover;border-radius:50%; }
.do-panel-item-body { flex:1;min-width:0; }
.do-panel-author { font-size:12px;font-weight:700;color:var(--slate-900);white-space:nowrap;overflow:hidden;text-overflow:ellipsis; }
.do-panel-text { font-size:11px;color:var(--slate-600);line-height:1.5;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;margin-bottom:4px; }
.do-panel-footer { display:flex;align-items:center;gap:5px;font-size:10px;color:var(--slate-400);flex-wrap:wrap; }
.do-sent-badge { padding:1px 6px;border-radius:3px;font-size:9px;font-weight:800;text-transform:uppercase; }
.do-sent-badge--pos { background:#dbeafe;color:#1d4ed8; }
.do-sent-badge--neg { background:#fee2e2;color:#991b1b; }
.do-sent-badge--neu { background:var(--slate-100);color:var(--slate-500); }
.do-detail-panel { position:absolute;inset:0;background:#fff;z-index:5;display:none;flex-direction:column; }
.do-detail-panel.show { display:flex;animation:slideInRight .2s cubic-bezier(.4,0,.2,1); }
.do-dp2-header { display:flex;align-items:center;gap:8px;padding:12px 14px;background:var(--slate-50);border-bottom:1px solid var(--slate-200);flex-shrink:0; }
.do-dp2-back { width:28px;height:28px;border-radius:var(--radius-sm);border:1px solid var(--slate-200);background:#fff;cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--slate-500);transition:all .13s;font-size:14px; }
.do-dp2-back:hover { background:var(--primary-lt);color:var(--primary);border-color:var(--primary); }
.do-dp2-title { font-size:13px;font-weight:700;color:var(--slate-900);flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap; }
.do-dp2-body { overflow-y:auto;flex:1;padding:16px; }
.do-dp2-body::-webkit-scrollbar { width:4px; }
.do-dp2-body::-webkit-scrollbar-thumb { background:var(--slate-200);border-radius:99px; }
.do-dp2-avatar-row { display:flex;align-items:center;gap:10px;margin-bottom:12px; }
.do-dp2-avatar-lg { width:46px;height:46px;border-radius:50%;color:#fff;font-weight:700;font-size:16px;display:flex;align-items:center;justify-content:center;border:2px solid var(--slate-200);overflow:hidden;flex-shrink:0; }
.do-dp2-avatar-lg img { width:100%;height:100%;object-fit:cover;border-radius:50%; }
.do-dp2-name { font-size:14px;font-weight:700;color:var(--slate-900); }
.do-dp2-handle { font-size:11px;color:var(--slate-400);font-weight:500; }
.do-dp2-plat-badge { display:inline-block;padding:2px 8px;border-radius:3px;font-size:10px;font-weight:700;margin-top:3px; }
.do-dp2-meta { font-size:11px;color:var(--slate-400);font-weight:500;margin-bottom:10px; }
.do-dp2-sent { display:inline-flex;align-items:center;gap:4px;padding:4px 10px;border-radius:3px;font-size:11px;font-weight:700;margin-bottom:10px; }
.do-dp2-sent--pos { background:#dbeafe;color:#1d4ed8; }
.do-dp2-sent--neg { background:#fee2e2;color:#991b1b; }
.do-dp2-sent--neu { background:var(--slate-100);color:var(--slate-500); }
.do-dp2-content { font-size:12px;color:var(--slate-700);line-height:1.7;margin-bottom:12px;background:var(--slate-50);border-radius:var(--radius-sm);padding:10px 12px;border:1px solid var(--slate-200);word-break:break-word; }
.do-dp2-stats { display:grid;grid-template-columns:repeat(3,1fr);gap:6px;margin-bottom:10px; }
.do-dp2-stat { background:var(--slate-50);border-radius:var(--radius-sm);padding:8px 10px;border:1px solid var(--slate-200);text-align:center; }
.do-dp2-stat-val { font-size:14px;font-weight:700;color:var(--slate-900); }
.do-dp2-stat-lbl { font-size:9px;font-weight:700;color:var(--slate-400);text-transform:uppercase;letter-spacing:.4px;margin-top:1px; }
.do-dp2-link { display:flex;align-items:center;justify-content:center;gap:6px;padding:9px 14px;background:var(--primary);color:#fff;border-radius:var(--radius-sm);font-size:12px;font-weight:700;text-decoration:none;transition:filter .14s;margin-top:4px; }
.do-dp2-link:hover { filter:brightness(1.1);color:#fff; }

.emo-dist-bar { display:flex;align-items:center;gap:10px;margin-bottom:6px; }
.emo-dist-label { font-size:11px;font-weight:600;color:var(--slate-800);width:90px;text-transform:capitalize;display:flex;align-items:center;gap:5px; }
.emo-dist-dot { width:8px;height:8px;border-radius:50%;flex-shrink:0; }
.emo-dist-track { flex:1;height:8px;background:var(--slate-100);border-radius:4px;overflow:hidden; }
.emo-dist-fill { height:100%;border-radius:4px;transition:width .5s ease; }
.emo-dist-count { font-size:11px;font-weight:700;color:var(--slate-700);width:32px;text-align:right; }
.apx-click-hint { display:flex;align-items:center;gap:5px;font-size:10px;font-weight:600;color:var(--slate-400);margin-top:6px; }

/* ── Trends note banner ── */
.trends-note { display:flex;align-items:center;gap:7px;padding:7px 12px;background:#fffbeb;border:1px solid #fcd34d;border-radius:var(--radius-sm);font-size:11px;font-weight:600;color:#92400e;margin-top:8px; }
.trends-note i { font-size:14px;flex-shrink:0; }

@media(max-width:640px) { .do-panel{width:100vw;} .fea-tabs{flex-wrap:wrap;} }
</style>
@endsection

@section('page-title', 'X (Twitter) Emotion Analysis')

@section('content')
@php
    $projectId = $projectId ?? request()->get('project_id');
    if (!$projectId && !empty($projects)) {
        $projectId = $projects[0]['id'] ?? null;
    }
    $startDate = $startDate ?? request()->get('start_date', now()->subDays(6)->format('Y-m-d'));
    $endDate   = $endDate ?? request()->get('end_date', now()->format('Y-m-d'));
    $projects  = $projects ?? [];
@endphp

<script>
    const FEA_PID = {{ $projectId ? (int)$projectId : 'null' }};
    const FEA_SD  = '{{ $startDate }}';
    const FEA_ED  = '{{ $endDate }}';
</script>

@include('mk.layouts.partials.filter-datepicker')

@if(!$projectId)
<div class="alert alert-warning d-flex align-items-center gap-2">
    <i class="ph ph-warning-circle f-20"></i>
    <span>Tidak ada project yang dipilih. Pilih project dari sidebar untuk melihat emotion analysis.</span>
</div>
@endif

<div id="pageExportArea">

{{-- KPI — 4 Rotating Cards (8 emotions, 2 sets × 4) --}}
<style>
.kpi-rot-wrap { position:relative; overflow:hidden; }
.kpi-rot-set  { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; transition:opacity .4s ease, transform .4s ease; }
.kpi-rot-set.hidden { position:absolute; top:0; left:0; width:100%; opacity:0; pointer-events:none; transform:translateY(8px); }
.kpi-rot-set.visible { opacity:1; transform:translateY(0); }
.kpi-rot-dots { display:flex; justify-content:center; gap:6px; margin-top:8px; }
.kpi-rot-dot {
    width:6px; height:6px; border-radius:50%;
    background:var(--slate-300); transition:background .3s, width .3s;
    cursor:pointer; border:none; padding:0;
}
.kpi-rot-dot.active { background:var(--primary); width:18px; border-radius:3px; }
.kpi-rot-progress {
    position:absolute; bottom:0; left:0; height:2px;
    background:rgba(255,255,255,.55); border-radius:0 0 var(--radius) 0;
    transition:none; animation:kpiRotProg 3s linear forwards;
}
@keyframes kpiRotProg { from{width:0} to{width:100%} }
@media(max-width:768px) { .kpi-rot-set { grid-template-columns:repeat(2,1fr); } }
</style>

<div class="kpi-rot-wrap mb-3" id="kpiRotWrap">
    {{-- Set 1: Joy, Trust, Fear, Surprise --}}
    <div class="kpi-rot-set visible" id="kpiSet0">
        @php
        $rotCards = [
            [0, 'kpiJoy',          'Joy',          '#06B6D4', 'ph-smiley',       'Emosi paling positif'],
            [0, 'kpiTrust',        'Trust',        '#F59E0B', 'ph-shield-check',  'Kepercayaan & aman'],
            [0, 'kpiFear',         'Fear',         '#4CAF50', 'ph-smiley-nervous','Kekhawatiran & takut'],
            [0, 'kpiSurprise',     'Surprise',     '#038047', 'ph-smiley-wink',   'Ekspresi terkejut'],
            [1, 'kpiSadness',      'Sadness',      '#06B6D4', 'ph-smiley-sad',    'Rasa sedih & kecewa'],
            [1, 'kpiDisgust',      'Disgust',      '#F59E0B', 'ph-smiley-meh',    'Ketidaksukaan/jijik'],
            [1, 'kpiAnger',        'Anger',        '#dc2626', 'ph-smiley-x-eyes', 'Ekspresi amarah'],
            [1, 'kpiAnticipation', 'Anticipation', '#038047', 'ph-smiley-blank',  'Ekspektasi & harap'],
        ];
        @endphp
        @foreach($rotCards as $rc)
            @if($rc[0] === 0)
            <div class="card h-100 text-white kpi-card-hover" style="background:{{ $rc[3] }};animation:fadeUp .38s ease-out {{ $loop->index * 0.05 }}s both;position:relative;overflow:hidden;">
                <div class="kpi-rot-progress" id="kpiProg{{ $loop->index }}"></div>
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-grow-1">
                            <p class="mb-1 text-white text-opacity-75 f-12">{{ $rc[2] }}</p>
                            <h3 class="mb-0 text-white f-w-300" id="{{ $rc[1] }}">-</h3>
                            <p class="mb-0 mt-2 text-white text-opacity-75 f-12"><i class="ph {{ $rc[4] }} me-1"></i>{{ $rc[5] }}</p>
                        </div>
                        <div class="flex-shrink-0 ms-3"><div class="kpi-icon-bg"><i class="ph {{ $rc[4] }}"></i></div></div>
                    </div>
                </div>
            </div>
            @endif
        @endforeach
    </div>

    {{-- Set 2: Sadness, Disgust, Anger, Anticipation --}}
    <div class="kpi-rot-set hidden" id="kpiSet1">
        @foreach($rotCards as $rc)
            @if($rc[0] === 1)
            <div class="card h-100 text-white kpi-card-hover" style="background:{{ $rc[3] }};position:relative;overflow:hidden;">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-grow-1">
                            <p class="mb-1 text-white text-opacity-75 f-12">{{ $rc[2] }}</p>
                            <h3 class="mb-0 text-white f-w-300" id="{{ $rc[1] }}">-</h3>
                            <p class="mb-0 mt-2 text-white text-opacity-75 f-12"><i class="ph {{ $rc[4] }} me-1"></i>{{ $rc[5] }}</p>
                        </div>
                        <div class="flex-shrink-0 ms-3"><div class="kpi-icon-bg"><i class="ph {{ $rc[4] }}"></i></div></div>
                    </div>
                </div>
            </div>
            @endif
        @endforeach
    </div>
</div>

{{-- Dot indicators --}}
<div class="kpi-rot-dots mb-3">
    <button class="kpi-rot-dot active" onclick="KPIRot.goTo(0)" id="kpiDot0" title="Joy · Trust · Fear · Surprise"></button>
    <button class="kpi-rot-dot" onclick="KPIRot.goTo(1)" id="kpiDot1" title="Sadness · Disgust · Anger · Anticipation"></button>
</div>

<script>
const KPIRot = (() => {
    const SETS = 2, INTERVAL = 3000;
    let cur = 0, timer = null;

    function goTo(idx) {
        const sets = document.querySelectorAll('.kpi-rot-set');
        sets.forEach((s, i) => {
            s.classList.toggle('visible', i === idx);
            s.classList.toggle('hidden',  i !== idx);
        });
        document.querySelectorAll('.kpi-rot-dot').forEach((d, i) => d.classList.toggle('active', i === idx));
        cur = idx;
        /* restart progress bars in active set */
        sets[idx].querySelectorAll('.kpi-rot-progress').forEach(p => {
            p.style.animation = 'none';
            p.offsetHeight; /* reflow */
            p.style.animation = `kpiRotProg ${INTERVAL}ms linear forwards`;
        });
    }

    function next() { goTo((cur + 1) % SETS); }

    function start() {
        stop();
        timer = setInterval(next, INTERVAL);
        /* kick initial progress */
        goTo(0);
    }

    function stop() { clearInterval(timer); }

    // pause on hover
    const wrap = document.getElementById('kpiRotWrap');
    if (wrap) {
        wrap.addEventListener('mouseenter', stop);
        wrap.addEventListener('mouseleave', () => { timer = setInterval(next, INTERVAL); });
    }

    document.addEventListener('DOMContentLoaded', start);
    return { goTo, start, stop };
})();
</script>

{{-- Page Export Toolbar --}}
<div class="page-export-bar" data-html2canvas-ignore="true">
    <div class="page-export-bar-left">
        <i class="ph ph-export"></i>
        <span>Export Halaman</span>
        <span class="badge bg-light-secondary text-muted ms-1" style="font-size:10px;">KPI + Charts + Tweet List</span>
    </div>
    <div class="page-export-bar-right">
        <button type="button" class="page-export-btn page-export-btn-pdf" id="pageExportPdfBtn"
                onclick="XExport.run('pdf',this)" title="Export PDF">
            <i class="ph ph-file-pdf export-icon"></i><span class="export-spinner"></span>
        </button>
        <button type="button" class="page-export-btn page-export-btn-img" id="pageExportImgBtn"
                onclick="XExport.run('image',this)" title="Export PNG">
            <i class="ph ph-image export-icon"></i><span class="export-spinner"></span>
        </button>
    </div>
</div>

{{-- Donut --}}
<div class="row mb-3"><div class="col-12">
    <div class="card" style="animation:fadeUp .38s ease-out .18s both;">
        <div id="card-export-donut">
            <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <div class="avtar avtar-xs bg-light-primary rounded"><i class="ph ph-chart-donut f-18 text-primary"></i></div>
                    <div><h6 class="mb-0">Distribusi Emosi — Top 5</h6><small class="text-muted">Proporsi Plutchik wheel dari semua tweet</small></div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <div id="donutLegend" class="donut-legend"></div>
                    <div class="d-flex gap-1" data-html2canvas-ignore="true">
                        <button class="card-exp-btn card-exp-btn-pdf" onclick="XExport.runCard('card-export-donut','donut','pdf',this)"><i class="ph ph-file-pdf export-icon"></i><span class="export-spinner"></span></button>
                        <button class="card-exp-btn card-exp-btn-img" onclick="XExport.runCard('card-export-donut','donut','image',this)"><i class="ph ph-image export-icon"></i><span class="export-spinner"></span></button>
                    </div>
                </div>
            </div>
            <div class="card-body">
                <div style="height:420px;position:relative;">
                    <div class="chart-loading" id="donutLoading"><div class="spin-ring"></div><span>Loading chart…</span></div>
                    <div id="donutChart" style="width:100%;height:420px;display:none;"></div>
                    <div id="donutEmpty" style="display:none;" class="chart-empty"><i class="ph ph-chart-donut"></i><span>No data</span></div>
                </div>
            </div>
        </div>
    </div>
</div></div>

{{-- Radar + Bar --}}
<div class="row mb-3">
    <div class="col-xl-5">
        <div class="card" style="animation:fadeUp .38s ease-out .20s both;">
            <div id="card-export-radar">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <div class="d-flex align-items-center gap-2">
                        <div class="avtar avtar-xs bg-light-primary rounded"><i class="ph ph-polygon f-18 text-primary"></i></div>
                        <div><h6 class="mb-0">Emotion Radar</h6><small class="text-muted">Plutchik wheel distribution</small></div>
                    </div>
                    <div class="d-flex align-items-center gap-1">
                        <span class="badge bg-light-secondary text-muted me-1">Radar</span>
                        <div data-html2canvas-ignore="true" class="d-flex gap-1">
                            <button class="card-exp-btn card-exp-btn-pdf" onclick="XExport.runCard('card-export-radar','radar','pdf',this)"><i class="ph ph-file-pdf export-icon"></i><span class="export-spinner"></span></button>
                            <button class="card-exp-btn card-exp-btn-img" onclick="XExport.runCard('card-export-radar','radar','image',this)"><i class="ph ph-image export-icon"></i><span class="export-spinner"></span></button>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <div style="height:300px;position:relative;">
                        <div class="chart-loading" id="radarLoading"><div class="spin-ring"></div><span>-</span></div>
                        <div id="radarChart" style="width:100%;height:300px;display:none;"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-7">
        <div class="card" style="animation:fadeUp .38s ease-out .22s both;">
            <div id="card-export-bar">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <div class="d-flex align-items-center gap-2">
                        <div class="avtar avtar-xs bg-light-primary rounded"><i class="ph ph-chart-bar f-18 text-primary"></i></div>
                        <div><h6 class="mb-0">Distribusi Emosi</h6><small class="text-muted">Jumlah tweet per emosi — klik bar untuk lihat tweets</small></div>
                    </div>
                    <div class="d-flex align-items-center gap-1">
                        <span class="badge bg-light-primary text-primary me-1" id="barBadge">-</span>
                        <div data-html2canvas-ignore="true" class="d-flex gap-1">
                            <button class="card-exp-btn card-exp-btn-pdf" onclick="XExport.runCard('card-export-bar','bar','pdf',this)"><i class="ph ph-file-pdf export-icon"></i><span class="export-spinner"></span></button>
                            <button class="card-exp-btn card-exp-btn-img" onclick="XExport.runCard('card-export-bar','bar','image',this)"><i class="ph ph-image export-icon"></i><span class="export-spinner"></span></button>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <div style="height:300px;position:relative;">
                        <div class="chart-loading" id="barLoading"><div class="spin-ring"></div><span>-</span></div>
                        <div id="barChart" style="width:100%;height:300px;display:none;"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Trends --}}
<div class="row mb-3"><div class="col-12">
    <div class="card" style="animation:fadeUp .38s ease-out .24s both;">
        <div id="card-export-trends">
            <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <div class="avtar avtar-xs bg-light-primary rounded"><i class="ph ph-trend-up f-18 text-primary"></i></div>
                    <div>
                        <h6 class="mb-0">Tren Emosi Harian (Engagement)</h6>
                        <small class="text-muted">Berdasarkan tanggal interaksi tertinggi (Likes + RTs + Replies)</small>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="badge bg-light-primary text-primary" id="trendsBadge">-</span>
                    <div class="fea-toggle-group" id="trendsTypeToggle">
                        <button class="fea-toggle-btn" data-type="line" onclick="FEAChart.setTrendsType('line')">Line</button>
                        <button class="fea-toggle-btn active" data-type="area" onclick="FEAChart.setTrendsType('area')">Area</button>
                    </div>
                    <div data-html2canvas-ignore="true" class="d-flex gap-1">
                        <button class="card-exp-btn card-exp-btn-pdf" onclick="XExport.runCard('card-export-trends','trends','pdf',this)"><i class="ph ph-file-pdf export-icon"></i><span class="export-spinner"></span></button>
                        <button class="card-exp-btn card-exp-btn-img" onclick="XExport.runCard('card-export-trends','trends','image',this)"><i class="ph ph-image export-icon"></i><span class="export-spinner"></span></button>
                    </div>
                </div>
            </div>
            <div class="card-body">
                <div style="height:300px;position:relative;">
                    <div class="chart-loading" id="trendsLoading"><div class="spin-ring"></div><span>-</span></div>
                    <div id="trendsChart" style="width:100%;height:300px;display:none;"></div>
                </div>
                {{-- Note banner: ditampilkan oleh JS jika fallback aktif --}}
                <div class="trends-note" id="trendsNote" style="display:none; padding: 10px; background: #fffbe6; border: 1px solid #ffe58f; border-radius: 4px; color: #856404; font-size: 11px; margin-top: 10px;" data-html2canvas-ignore="true">
                    <i class="ph ph-info-circle" style="vertical-align: middle; margin-right: 5px; font-size: 14px;"></i>
                    <span id="trendsNoteText">Data tren dibangun ulang berdasarkan timestamp tweet paling populer.</span>
                </div>
                <div class="apx-click-hint" data-html2canvas-ignore="true">
                    <i class="ph ph-cursor-click"></i>
                    <span>Klik titik data atau nama legend untuk lihat tweets per emosi</span>
                </div>
            </div>
        </div>
    </div>
</div></div>


{{-- Emotion Tabs --}}
<div class="fea-tabs mb-2">
    <button class="fea-tab-btn active" id="tab-all" onclick="FEATab.show('all',this)"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:4px;"><rect width="7" height="7" x="3" y="3" rx="1"/><rect width="7" height="7" x="14" y="3" rx="1"/><rect width="7" height="7" x="14" y="14" rx="1"/><rect width="7" height="7" x="3" y="14" rx="1"/></svg>Semua <span class="fea-tab-chip" id="chip-all">-</span></button>
    <button class="fea-tab-btn" id="tab-joy" onclick="FEATab.show('joy',this)"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:4px;"><circle cx="12" cy="12" r="10"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><line x1="9" y1="9" x2="9.01" y2="9"/><line x1="15" y1="9" x2="15.01" y2="9"/></svg>Joy <span class="fea-tab-chip" id="chip-joy">-</span></button>
    <button class="fea-tab-btn" id="tab-trust" onclick="FEATab.show('trust',this)"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:4px;"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/><path d="m9 12 2 2 4-4"/></svg>Trust <span class="fea-tab-chip" id="chip-trust">-</span></button>
    <button class="fea-tab-btn" id="tab-fear" onclick="FEATab.show('fear',this)"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:4px;"><circle cx="12" cy="12" r="10"/><path d="M16 16s-1.5-2-4-2-4 2-4 2"/><line x1="9" y1="9" x2="9.01" y2="9"/><line x1="15" y1="9" x2="15.01" y2="9"/><path d="M8 12s2-2 4-2 4 2 4 2"/></svg>Fear <span class="fea-tab-chip" id="chip-fear">-</span></button>
    <button class="fea-tab-btn" id="tab-surprise" onclick="FEATab.show('surprise',this)"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:4px;"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="16" r="3"/><line x1="9" y1="9" x2="9.01" y2="9"/><line x1="15" y1="9" x2="15.01" y2="9"/></svg>Surprise <span class="fea-tab-chip" id="chip-surprise">-</span></button>
    <button class="fea-tab-btn" id="tab-sadness" onclick="FEATab.show('sadness',this)"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:4px;"><circle cx="12" cy="12" r="10"/><path d="M16 16s-1.5-2-4-2-4 2-4 2"/><line x1="9" y1="9" x2="9.01" y2="9"/><line x1="15" y1="9" x2="15.01" y2="9"/></svg>Sadness <span class="fea-tab-chip" id="chip-sadness">-</span></button>
    <button class="fea-tab-btn" id="tab-disgust" onclick="FEATab.show('disgust',this)"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:4px;"><circle cx="12" cy="12" r="10"/><path d="m16 16-1.5-2-1.5 2-1.5-2-1.5 2"/><line x1="9" y1="9" x2="9.01" y2="9"/><line x1="15" y1="9" x2="15.01" y2="9"/></svg>Disgust <span class="fea-tab-chip" id="chip-disgust">-</span></button>
    <button class="fea-tab-btn" id="tab-anger" onclick="FEATab.show('anger',this)"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:4px;"><circle cx="12" cy="12" r="10"/><path d="M16 16s-1.5-2-4-2-4 2-4 2"/><line x1="9" y1="9" x2="9.01" y2="9"/><line x1="15" y1="9" x2="15.01" y2="9"/><path d="m8 9 2-1"/><path d="m16 9-2-1"/></svg>Anger <span class="fea-tab-chip" id="chip-anger">-</span></button>
    <button class="fea-tab-btn" id="tab-anticipation" onclick="FEATab.show('anticipation',this)"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:4px;"><circle cx="12" cy="12" r="10"/><path d="M9 15h6"/><path d="M8 9s1.5-2 4-2 4 2 4 2"/><line x1="11" y1="10" x2="11.01" y2="10"/><line x1="13" y1="10" x2="13.01" y2="10"/></svg>Anticipation <span class="fea-tab-chip" id="chip-anticipation">-</span></button>
</div>


{{-- Tweet List --}}
<div class="card mb-3" style="animation:fadeUp .38s ease-out .26s both;">
    <div id="card-export-posts">
        <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <div class="avtar avtar-xs bg-light-primary rounded"><i class="ph ph-brain f-18 text-primary"></i></div>
                <div><h6 class="mb-0">Data Tweet</h6><small class="text-muted">Klik tweet untuk lihat detail</small></div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-light-primary text-primary" id="listBadge">-</span>
                <div data-html2canvas-ignore="true" class="d-flex gap-1">
                    <button class="card-exp-btn card-exp-btn-pdf" onclick="XExport.runCard('card-export-posts','posts','pdf',this)"><i class="ph ph-file-pdf export-icon"></i><span class="export-spinner"></span></button>
                    <button class="card-exp-btn card-exp-btn-img" onclick="XExport.runCard('card-export-posts','posts','image',this)"><i class="ph ph-image export-icon"></i><span class="export-spinner"></span></button>
                </div>
            </div>
        </div>
        <div id="listEl" class="p-0">
            <div class="spinner-state"><div class="spin-ring"></div>Memuat data…</div>
        </div>
        <div id="pagEl"></div>
    </div>
</div>

</div>{{-- /pageExportArea --}}

<div class="export-toast" id="exportToast">
    <i class="ph ph-check-circle" id="exportToastIcon"></i>
    <span id="exportToastMsg">Exporting…</span>
</div>

<div class="do-panel-overlay" id="feaPanelOverlay" onclick="FEAPanel.close()"></div>
<div class="do-panel" id="feaSntPanel">
    <div class="do-panel-header">
        <div class="do-panel-dot" id="feaPanelDot" style="background:var(--primary);"></div>
        <span class="do-panel-title" id="feaPanelTitle">Emotion Tweets</span>
        <span class="do-panel-count" id="feaPanelCount">0</span>
        <button class="do-panel-close" onclick="FEAPanel.close()"><i class="ph ph-x"></i></button>
    </div>
    <div class="do-panel-actions">
        <div class="do-panel-meta"><i class="ph ph-brain" style="font-size:11px;"></i><span id="feaPanelMeta">—</span></div>
    </div>
    <div class="do-panel-list" id="feaPanelList"></div>
    <div class="do-detail-panel" id="feaDetailPanel">
        <div class="do-dp2-header">
            <button class="do-dp2-back" onclick="FEADetail.close()"><i class="ph ph-caret-left"></i></button>
            <span class="do-dp2-title" id="feaDetailTitle">Detail</span>
            <button class="do-panel-close" onclick="FEAPanel.close()"><i class="ph ph-x"></i></button>
        </div>
        <div class="do-dp2-body" id="feaDetailBody"></div>
    </div>
</div>
@endsection

@section('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script src="{{ asset('assets/js/plugins/apexcharts.min.js') }}"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/echarts/5.4.3/echarts.min.js"></script>

<script>
'use strict';

const EMOTIONS = ['joy','trust','fear','surprise','sadness','disgust','anger','anticipation'];
const EMO_COLORS = {
    joy:'#F59E0B', trust:'#10B981', fear:'#6366F1', surprise:'#3B82F6',
    sadness:'#8B5CF6', disgust:'#A855F7', anger:'#EF4444', anticipation:'#F97316'
};
const EMO_COLORS_ARR = EMOTIONS.map(e => EMO_COLORS[e]);
const DONUT_COLORS   = ['#038047','#273B4A','#F59E0B','#06B6D4','#EF4444','#10B981','#8B5CF6','#F97316'];
const FEACfg = { pid: FEA_PID, sd: FEA_SD, ed: FEA_ED, perPage: 15 };

const _$    = id => document.getElementById(id);
const numF  = n  => parseInt(n||0).toLocaleString('id-ID');
const numK  = n  => { n=parseInt(n||0); return n>=1e6?(n/1e6).toFixed(1)+'M':n>=1000?(n/1000).toFixed(1)+'k':String(n); };
const esc   = s  => (s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
const hideLd= id => { const e=_$(id); if(e) e.classList.add('hidden'); };
const getIni=n=>{const p=String(n||'X').trim().split(/\s+/);return((p[0]?.[0]||'')+(p[1]?.[0]||p[0]?.[1]||'')).toUpperCase()||'X';};
const avHtml=tw=>{
    if(!tw) return 'X';
    const ini=esc(getIni(getName(tw)));
    let av=(tw.avatar_url||tw.author?.image||'').replace(/_normal\./g,'.').trim();
    if(!av||av.startsWith('/external')||av.includes('twitteravatar')||av.includes('dummy')){
        const scr=(typeof tw.author==='string'?tw.author:(tw.author?.scr_name||tw.author_scr_name||'')).replace(/^@/,'').trim();
        av=scr?`https://unavatar.io/twitter/${encodeURIComponent(scr)}`:'';
    }
    return av?`<img src="${esc(av)}" onerror="this.style.display='none';this.parentElement.textContent='${ini}';">`:ini;
};
const emptyHtml = msg => `<div class="chart-empty" style="padding:40px 20px;"><i class="ph ph-folder-open"></i><span>${esc(msg)}</span></div>`;

const _ApxInst = {};
function makeApex(id, opts) {
    if(_ApxInst[id]) { try{ _ApxInst[id].destroy(); }catch(e){} }
    const el = _$(id); if(!el) return null;
    el.style.display = 'block';
    _ApxInst[id] = new ApexCharts(el, opts);
    _ApxInst[id].render();
    return _ApxInst[id];
}
window.addEventListener('resize', () => Object.values(_ApxInst).forEach(c=>{ try{c.updateOptions({});}catch(e){} }));

const _EcInst = {};
function makeEChart(id) {
    if(_EcInst[id]) { try{_EcInst[id].dispose();}catch(e){} }
    const el = _$(id); if(!el) return null;
    el.style.display = 'block';
    const c = echarts.init(el, null, {renderer:'svg'});
    _EcInst[id] = c;
    window.addEventListener('resize', () => { try{c.resize();}catch(e){} });
    return c;
}

let allData={}, allTweets=[], filteredTweets=[], currentFilter='all', currentPage=1;

function getEmoCounts() {
    if (allData && allData.emotions) {
        const c = {};
        EMOTIONS.forEach(e => {
            const val = allData.emotions[e];
            c[e] = (typeof val === 'object' && val !== null) ? (val.count || 0) : (parseInt(val) || 0);
        });
        if (Object.values(c).some(v => v > 0)) {
            return c;
        }
    }
    const c={}; EMOTIONS.forEach(e=>c[e]=0);
    allTweets.forEach(t=>{ const e=(t.emotion||'').toLowerCase(); if(EMOTIONS.includes(e)) c[e]=(c[e]||0)+1; });
    return c;
}
function getTotalPosts() {
    if (allData && allData.summary && allData.summary.total_posts) {
        return allData.summary.total_posts;
    }
    const c = getEmoCounts();
    const sum = Object.values(c).reduce((a,b)=>a+b,0);
    return sum || allTweets.length;
}
function getName(t)  { return t.author_name||t.author||t.screen_name||'X User'; }
function getHandle(t){ return t.author||t.screen_name||''; }
function normSent(t) { const s=(t.sentiment||'').toLowerCase(); return s.includes('pos')?'pos':s.includes('neg')?'neg':'neu'; }
function getColor(t) {
    const seed=t.author||t.author_name||'x';
    const palette=['#1DA1F2','#14171A','#657786','#AAB8C2','#038047','#F59E0B','#8B5CF6','#EF4444'];
    let h=0; for(let i=0;i<seed.length;i++) h=(h*31+seed.charCodeAt(i))&0xffffffff;
    return palette[Math.abs(h)%palette.length];
}

const FEATab = {
    show(filter, btn) {
        currentFilter=filter; currentPage=1;
        document.querySelectorAll('.fea-tab-btn').forEach(b=>b.classList.remove('active'));
        if(btn) btn.classList.add('active');
        filteredTweets = filter==='all' ? [...allTweets] : allTweets.filter(t=>(t.emotion||'').toLowerCase()===filter);
        FEAData.renderList();
        const lb=_$('listBadge'); if(lb) lb.textContent=numK(filteredTweets.length)+' tweets';
    }
};

const FEAData = {
    _abort: null,
    async loadAll() {
        if(!FEACfg.pid) {
            ['kpiJoy','kpiTrust','kpiAnger','kpiTotal'].forEach(id=>{ const el=_$(id); if(el) el.textContent='—'; });
            if(_$('listEl')) _$('listEl').innerHTML = emptyHtml('Pilih project terlebih dahulu');
            ['barLoading','radarLoading','donutLoading','trendsLoading'].forEach(hideLd);
            return;
        }
        if(this._abort) this._abort.abort();
        this._abort = new AbortController();
        const url = `/mk/api/x/emotion-analysis?project_id=${FEACfg.pid}&start_date=${FEACfg.sd}&end_date=${FEACfg.ed}`;
        try {
            const res  = await fetch(url, {signal: this._abort.signal});
            const json = await res.json();
            if(!json.success) throw new Error(json.error||'Failed');
            allData        = json.data||{};
            allTweets      = allData.tweets||[];
            filteredTweets = [...allTweets];
            currentPage    = 1;
            this._updateKPIs();
            this._updateChips();
            this.renderList();
            requestAnimationFrame(()=>{
                FEAChart.renderBar();
                requestAnimationFrame(()=>{
                    FEAChart.renderRadar();
                    requestAnimationFrame(()=>{
                        FEAChart.renderDonut();
                        requestAnimationFrame(()=> FEAChart.renderTrends());
                    });
                });
            });
        } catch(err) {
            if(err.name==='AbortError') return;
            console.error('[FEA]', err);
            if(_$('listEl')) _$('listEl').innerHTML = emptyHtml('Gagal memuat: '+err.message);
            ['barLoading','radarLoading','donutLoading','trendsLoading'].forEach(hideLd);
        }
    },
    reload() {
        allData={}; allTweets=[]; filteredTweets=[]; currentFilter='all'; currentPage=1;
        document.querySelectorAll('.fea-tab-btn').forEach(b=>b.classList.remove('active'));
        _$('tab-all')?.classList.add('active');
        this.loadAll();
    },
    _updateKPIs() {
        const c = getEmoCounts();
        EMOTIONS.forEach(e => {
            const el = _$('kpi' + e.charAt(0).toUpperCase() + e.slice(1));
            if(el) el.textContent = numF(c[e]||0);
        });
    },
    _updateChips() {
        const listCounts = { all: allTweets.length };
        EMOTIONS.forEach(e => {
            listCounts[e] = allTweets.filter(t => (t.emotion || '').toLowerCase() === e).length;
        });
        const el = _$('chip-all'); if(el) el.textContent = numK(listCounts.all);
        EMOTIONS.forEach(e=>{ const chip=_$('chip-'+e); if(chip) chip.textContent=numK(listCounts[e]||0); });
    },
    renderList() {
        const listEl=_$('listEl'), pagEl=_$('pagEl'); if(!listEl) return;
        if(!filteredTweets.length) {
            listEl.innerHTML = emptyHtml('Tidak ada tweet untuk filter ini');
            if(pagEl) pagEl.innerHTML = '';
            return;
        }
        const pp=FEACfg.perPage, total=filteredTweets.length, pages=Math.ceil(total/pp),
              start=(currentPage-1)*pp, page=filteredTweets.slice(start, start+pp);
        listEl.innerHTML = `<div class="fea-post-list">${page.map((t,i)=>this._tweetHtml(t,start+i)).join('')}</div>`;
        if(pagEl) pagEl.innerHTML = pages>1 ? this._pagHtml(currentPage,pages,total,start+1,Math.min(start+pp,total)) : '';
        listEl.querySelectorAll('.fea-post').forEach(el=>{
            el.addEventListener('click',()=>{
                try {
                    const item = JSON.parse(decodeURIComponent(el.dataset.item));
                    const emo  = (item.emotion||'joy').toLowerCase();
                    const pool = allTweets.filter(t=>(t.emotion||'').toLowerCase()===emo);
                    FEAPanel.open(pool, emo);
                    FEADetail.open(item);
                } catch(e){ console.warn(e); }
            });
        });
    },
    _tweetHtml(tw, gi) {
        const rank=gi+1, rkCls=rank<=3?'--'+rank:'', name=getName(tw), handle=getHandle(tw),
              color=getColor(tw), sent=normSent(tw);
        const text    = (tw.text||'').substring(0,200);
        const rawTs   = tw.timestamp||tw.created_at||'';
        let dt=''; if(rawTs){try{dt=new Date(rawTs).toISOString().split('T')[0];}catch(e){dt=rawTs.substring(0,10);}}
        const url     = tw.url||'';
        const likes   = parseInt(tw.likes||tw.num_likes||0);
        const rts     = parseInt(tw.retweets||tw.num_shares||0);
        const replies = parseInt(tw.replies||tw.num_comments||0);
        const total   = likes+rts+replies;
        const emo     = (tw.emotion||'joy').toLowerCase();
        const ec      = EMO_COLORS[emo]||'#64748b';
        const sentLbl = {pos:'Positive',neg:'Negative',neu:'Neutral'}[sent];
        const enc     = encodeURIComponent(JSON.stringify(tw));
        return `<div class="fea-post" data-item="${esc(enc)}">
            <div class="fea-post-rank fea-post-rank${rkCls}">${rank}</div>
            <div class="fea-post-av" style="background:linear-gradient(135deg,${color},${color}99);">${avHtml(tw)}</div>
            <div class="fea-post-body">
                <div class="fea-post-author">${esc(name)}${handle?` <span style="font-weight:400;color:var(--slate-400);font-size:11px;">@${esc(handle)}</span>`:''}</div>
                ${dt?`<div class="fea-post-date">${dt}</div>`:''}
                <div class="fea-post-text">${esc(text)}</div>
                <div class="fea-post-stats">
                    <span class="fea-emo-badge" style="background:${ec}18;color:${ec};border-color:${ec}40;">
                        <span class="emo-dot" style="background:${ec};"></span>${emo.charAt(0).toUpperCase()+emo.slice(1)}
                    </span>
                    <span class="fea-metric fea-metric--amber"><i class="ph ph-heart me-1"></i>${numF(likes)}</span>
                    <span class="fea-metric fea-metric--blue"><i class="ph ph-repeat me-1"></i>${numF(rts)}</span>
                    <span class="fea-metric fea-metric--cyan"><i class="ph ph-chat-circle me-1"></i>${numF(replies)}</span>
                    <span class="fea-metric" style="font-weight:800;">∑ ${numF(total)}</span>
                    <span class="fea-sent fea-sent--${sent}">${sentLbl}</span>
                    ${url&&url!=='#'?`<a href="${esc(url)}" target="_blank" rel="noopener" class="fea-view-link" onclick="event.stopPropagation()"><i class="ph ph-arrow-square-out me-1"></i>X</a>`:''}
                </div>
            </div>
        </div>`;
    },
    _pagHtml(page, pages, total, from, to) {
        let btns='', r=2;
        btns += `<button class="fea-pag-btn" ${page<=1?'disabled':''} onclick="FEAData.goPage(${page-1})"><i class="ph ph-caret-left"></i></button>`;
        for(let i=1;i<=pages;i++){
            if(i===1||i===pages||(i>=page-r&&i<=page+r))
                btns += `<button class="fea-pag-btn${i===page?' is-active':''}" onclick="FEAData.goPage(${i})">${i}</button>`;
            else if(i===page-r-1||i===page+r+1)
                btns += `<span class="fea-pag-btn" style="cursor:default;opacity:.4;">…</span>`;
        }
        btns += `<button class="fea-pag-btn" ${page>=pages?'disabled':''} onclick="FEAData.goPage(${page+1})"><i class="ph ph-caret-right"></i></button>`;
        return `<div class="fea-pagination">
            <span class="fea-pag-info">Menampilkan ${from}–${to} dari ${total} tweets</span>
            <div class="fea-pag-controls">${btns}</div>
        </div>`;
    },
    goPage(p) {
        const pages = Math.ceil(filteredTweets.length/FEACfg.perPage);
        if(p<1||p>pages) return;
        currentPage = p; this.renderList();
        _$('listEl')?.scrollIntoView({behavior:'smooth',block:'start'});
    }
};

const FEAChart = {
    _trendsType: 'area',

    setTrendsType(t) {
        this._trendsType = t;
        document.querySelectorAll('#trendsTypeToggle .fea-toggle-btn').forEach(b=>b.classList.toggle('active',b.dataset.type===t));
        this.renderTrends();
    },

    renderBar() {
        hideLd('barLoading');
        const counts=getEmoCounts(), totalPosts=getTotalPosts();
        if(!totalPosts) return;
        const labels = EMOTIONS.map(e=>e.charAt(0).toUpperCase()+e.slice(1));
        const data   = EMOTIONS.map(e=>counts[e]||0);
        const colors = EMOTIONS.map(e=>EMO_COLORS[e]);
        const el=_$('barBadge'); if(el) el.textContent=numK(totalPosts)+' tweets';

        makeApex('barChart', {
            chart:{
                type:'bar', height:300, fontFamily:'inherit', background:'transparent',
                toolbar:{show:false}, zoom:{enabled:false},
                events:{
                    dataPointSelection:(ev,ctx,cfg)=>{
                        const emo=EMOTIONS[cfg.dataPointIndex];
                        if(emo) FEAPanel.open(allTweets.filter(t=>(t.emotion||'').toLowerCase()===emo), emo);
                    },
                    click:(_,ctx,cfg)=>{
                        if(cfg.dataPointIndex<0) return;
                        const emo=EMOTIONS[cfg.dataPointIndex];
                        if(emo) FEAPanel.open(allTweets.filter(t=>(t.emotion||'').toLowerCase()===emo), emo);
                    },
                    mouseMove:(ev,ctx,cfg)=>{ const el=ctx?.el; if(el) el.style.cursor=cfg.dataPointIndex>=0?'pointer':'default'; },
                    mounted:()=>hideLd('barLoading')
                }
            },
            series:[{name:'Tweets', data}],
            colors,
            plotOptions:{ bar:{ borderRadius:6, columnWidth:'58%', distributed:true, dataLabels:{position:'top'} } },
            fill:{ type:'solid', opacity:1 },
            dataLabels:{
                enabled:true, formatter:v=>numK(v), offsetY:-20,
                style:{ fontSize:'10px', fontWeight:'800', colors:EMOTIONS.map(e=>EMO_COLORS[e]) },
                background:{ enabled:false }
            },
            xaxis:{
                categories:labels, axisBorder:{show:false}, axisTicks:{show:false},
                labels:{ style:{fontSize:window.innerWidth<576?'9.5px':'10px',fontWeight:600,colors:'#94A3B8'}, rotate:window.innerWidth<576?-35:-20 }
            },
            yaxis:{
                labels:{ formatter:v=>numK(v), style:{fontSize:'10px',fontWeight:600,colors:'#94A3B8'} },
                axisBorder:{show:false}, axisTicks:{show:false}
            },
            grid:{ borderColor:'rgba(226,232,240,.55)', strokeDashArray:3, xaxis:{lines:{show:false}}, padding:{top:26,right:18,bottom:4,left:8} },
            tooltip:{
                shared:false, intersect:true,
                style:{fontFamily:'inherit',fontSize:'12px'},
                y:{ formatter:v=>`${numF(v)} tweets (${totalPosts?Math.round(v/totalPosts*100):0}%)` }
            },
            legend:{ show:false },
            states:{ hover:{filter:{type:'lighten',value:0.05}}, active:{filter:{type:'darken',value:0.1}} }
        });
    },

    renderRadar() {
        hideLd('radarLoading');
        const counts=getEmoCounts(), max=Math.max(...Object.values(counts),1);
        const chart=makeEChart('radarChart'); if(!chart) return;
        window._feaRadarChart = chart;
        chart.setOption({
            animation:true, animationDuration:800, backgroundColor:'transparent',
            tooltip:{
                show:true, backgroundColor:'#1e293b', borderColor:'#334155', borderWidth:1,
                padding:[10,14], textStyle:{color:'#fff',fontFamily:'inherit',fontSize:12},
                formatter:params=>{
                    if(!params.data) return '';
                    const vals=params.data.value||[];
                    return `<div style="min-width:160px;"><div style="font-weight:700;font-size:12px;margin-bottom:7px;padding-bottom:5px;border-bottom:1px solid rgba(255,255,255,.12);">Emotion Distribution</div>
                    ${EMOTIONS.map((e,i)=>`<div style="display:flex;align-items:center;justify-content:space-between;gap:14px;padding:2px 0;">
                        <div style="display:flex;align-items:center;gap:6px;">
                            <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:${EMO_COLORS[e]};"></span>
                            <span style="font-size:11px;color:#94a3b8;">${e.charAt(0).toUpperCase()+e.slice(1)}</span>
                        </div>
                        <span style="font-size:12px;font-weight:700;">${numF(vals[i]||0)}</span>
                    </div>`).join('')}</div>`;
                }
            },
            radar:{
                indicator:EMOTIONS.map(e=>({name:e.charAt(0).toUpperCase()+e.slice(1),max})),
                shape:'polygon', radius:'54%', center:['50%','50%'],
                axisName:{ fontFamily:'inherit', fontSize:11, fontWeight:'700', color:'#475569' },
                splitLine:{ lineStyle:{color:'#e2e8f0'} },
                axisLine:{ lineStyle:{color:'#e2e8f0'} },
                splitArea:{ show:true, areaStyle:{color:['rgba(248,250,252,0.8)','#fff']} }
            },
            series:[{
                type:'radar',
                data:[{
                    value:EMOTIONS.map(e=>counts[e]||0), name:'Emotion',
                    areaStyle:{ color:{type:'linear',x:0,y:0,x2:1,y2:1,colorStops:[{offset:0,color:'rgba(3,128,71,0.2)'},{offset:1,color:'rgba(3,128,71,0.05)'}]} },
                    lineStyle:{ color:'#038047', width:2.5 },
                    symbol:'circle', symbolSize:6,
                    itemStyle:{ color:'#038047', borderColor:'#fff', borderWidth:2 }
                }]
            }]
        });
        chart.on('click', params=>{
            if(!params.name) return;
            const emo=params.name.toLowerCase();
            if(EMOTIONS.includes(emo)) FEAPanel.open(allTweets.filter(t=>(t.emotion||'').toLowerCase()===emo), emo);
        });
    },

    renderDonut() {
        const loadEl=_$('donutLoading'), chartEl=_$('donutChart'), emptyEl=_$('donutEmpty');
        if(!loadEl||!chartEl) return;
        const counts = getEmoCounts();
        const sorted = EMOTIONS.map(e=>({emo:e,count:counts[e]||0})).sort((a,b)=>b.count-a.count);
        const top5   = sorted.slice(0,5).filter(x=>x.count>0);
        if(!top5.length){ loadEl.style.display='none'; if(emptyEl) emptyEl.style.display='flex'; return; }
        const total = (allData && allData.summary && allData.summary.total_posts) ? allData.summary.total_posts : top5.reduce((s,x)=>s+x.count,0);
        const top5Sum = top5.reduce((s,x)=>s+x.count,0);
        const othersCount = Math.max(0, total - top5Sum);
        const pieItems = [
            ...top5.map((x,i)=>({ name:x.emo.charAt(0).toUpperCase()+x.emo.slice(1), count:x.count, emo:x.emo, color:DONUT_COLORS[i] })),
            ...(othersCount > 0 ? [{ name:'Others', count:othersCount, emo:null, color:'#94A3B8' }] : [])
        ];
        const legEl = _$('donutLegend');
        if(legEl) legEl.innerHTML = pieItems.map(x=>
            `<div class="donut-leg-item" onclick="${x.emo ? `FEAPanel.open(allTweets.filter(t=>(t.emotion||'').toLowerCase()==='${x.emo}'),'${x.emo}')` : `FEAPanel.open(allTweets.filter(t=>!top5.some(tp=>tp.emo===(t.emotion||'').toLowerCase())),'others')`}">
                <span class="donut-dot" style="background:${x.color};"></span>
                ${x.name} · ${numF(x.count)}
            </div>`).join('');
        loadEl.style.display='none';
        if(emptyEl) emptyEl.style.display='none';
        if(window.__feaDonut){ try{window.__feaDonut.dispose();}catch(e){} }
        chartEl.style.display='block';
        const chart = echarts.init(chartEl, null, {renderer:'canvas'});
        window.__feaDonut = chart;
        window.addEventListener('resize',()=>{ try{chart.resize();}catch(e){} });
        chart.setOption({
            backgroundColor:'transparent', animation:true, animationDuration:1000,
            series:[{
                type:'pie', radius:['28%','44%'], center:['50%','50%'],
                avoidLabelOverlap:true, minAngle:8,
                itemStyle:{ borderColor:'#fff', borderWidth:3 },
                label:{
                    show:true, position:'outside', alignTo:'edge', edgeDistance:8,
                    width:92, overflow:'truncate', ellipsis:'…',
                    lineHeight:15, fontSize:11, fontFamily:'inherit', color:'#334155', fontWeight:'500',
                    formatter: p => `{title|${p.name}}\n{val|${numF(p.value)}} · {pct|${p.percent.toFixed(1)}%}`,
                    rich:{
                        title:{ fontSize:11, fontWeight:'700', color:'#1e293b', lineHeight:15 },
                        val:{ fontSize:10.5, fontWeight:'700', color:'#038047' },
                        pct:{ fontSize:10.5, fontWeight:'600', color:'#64748b' }
                    }
                },
                labelLine:{ show:true, length:8, length2:10, smooth:.3, lineStyle:{width:1.4,color:'#94A3B8'} },
                emphasis:{ scale:false, itemStyle:{borderWidth:3,borderColor:'#fff'} },
                data:pieItems.map(x=>({
                    name:x.name,
                    value:x.count, _emo:x.emo,
                    itemStyle:{ color:x.color }
                }))
            }],
            graphic:[
                {type:'text',left:'center',top:'45%',z:100,style:{text:numK(total),fill:'#0f172a',font:'800 22px inherit',textAlign:'center'}},
                {type:'text',left:'center',top:'55%',z:100,style:{text:'TOTAL TWEETS',fill:'#94a3b8',font:'600 8.5px inherit',textAlign:'center'}}
            ]
        });
        /* hover tooltip */
        let _tt = document.getElementById('feaDonutTT');
        if (!_tt) {
            _tt = document.createElement('div'); _tt.id = 'feaDonutTT';
            _tt.style.cssText = 'position:fixed;z-index:9999;pointer-events:none;background:#1e293b;color:#fff;border:1px solid #334155;border-radius:6px;padding:10px 14px;max-width:240px;font-size:12px;line-height:1.5;display:none;box-shadow:0 8px 24px rgba(0,0,0,.32);font-family:inherit;opacity:0;transform:translateY(6px) scale(.97);transition:opacity .18s ease,transform .18s ease;';
            document.body.appendChild(_tt);
        }
        let _ttTimer = null;
        chart.on('mouseover', p => {
            if (p.componentType !== 'series') return;
            const color = pieItems[p.dataIndex]?.color || DONUT_COLORS[p.dataIndex] || '#94A3B8'; clearTimeout(_ttTimer);
            _tt.innerHTML = `<div style="display:flex;align-items:center;gap:6px;margin-bottom:5px;"><span style="width:9px;height:9px;border-radius:50%;background:${color};display:inline-block;"></span><b>${esc(p.name)}</b></div><div style="display:flex;align-items:center;gap:8px;"><b style="font-size:13px;">${numF(p.value)} tweets</b><span style="color:${color};font-weight:700;">${p.percent.toFixed(1)}%</span></div>`;
            _tt.style.display = 'block';
            requestAnimationFrame(() => { _tt.style.opacity='1'; _tt.style.transform='translateY(0) scale(1)'; });
        });
        chart.on('mouseout', () => {
            _tt.style.opacity='0'; _tt.style.transform='translateY(6px) scale(.97)';
            _ttTimer = setTimeout(() => { _tt.style.display='none'; }, 180);
        });
        chartEl.addEventListener('mousemove', e => {
            if (_tt.style.display==='none') return;
            const vw=window.innerWidth, vh=window.innerHeight, tw=_tt.offsetWidth+16, th=_tt.offsetHeight+16;
            let x=e.clientX+18, y=e.clientY-10;
            if (x+tw>vw) x=e.clientX-tw; if (y+th>vh) y=e.clientY-th;
            _tt.style.left=x+'px'; _tt.style.top=y+'px';
        });
        chart.on('click', p=>{
            const x=pieItems[p.dataIndex];
            if(!x) return;
            if(x.emo) FEAPanel.open(allTweets.filter(t=>(t.emotion||'').toLowerCase()===x.emo), x.emo);
            else FEAPanel.open(allTweets.filter(t=>!top5.some(tp=>tp.emo===(t.emotion||'').toLowerCase())), 'others');
        });
    },

    /* ════════════════════════════════════════════════════════════════
       renderTrends — FIXED
       1. Fallback rebuild dateMap dari allTweets jika API sparse (< 2 tanggal)
       2. Fill semua tanggal dalam date range (tidak ada gap)
       3. Single-point: gunakan bar chart vertikal, bukan line (butuh ≥2 titik)
       4. Xaxis label rotation adaptif
    ════════════════════════════════════════════════════════════════ */
    renderTrends() {
        hideLd('trendsLoading');

        const tb = _$('trendsBadge');
        if(tb) tb.textContent = numK(getTotalPosts()) + ' tweets';

        const noteEl     = _$('trendsNote');
        const noteTextEl = _$('trendsNoteText');

        /* ── 1. Build dateMap dari API trend ── */
        const apiTrend = allData.trend || [];
        let dateMap    = {};
        let usedFallback = false;

        if(apiTrend.length > 0) {
            apiTrend.forEach(t => {
                const d = t.date; if(!d) return;
                if(!dateMap[d]) { dateMap[d] = {}; EMOTIONS.forEach(e => dateMap[d][e] = 0); }
                const emo = (t.emotion||'').toLowerCase();
                if(EMOTIONS.includes(emo)) dateMap[d][emo] = (dateMap[d][emo]||0) + (t.count||0);
            });
        }

        /* ── 2. Fallback dari allTweets jika API trend sparse ── */
        const uniqueDatesFromApi = Object.keys(dateMap).length;
        if(uniqueDatesFromApi < 2 && allTweets.length > 0) {
            console.warn('[FEA] Trend API sparse (' + uniqueDatesFromApi + ' dates). Rebuilding from allTweets timestamps...');
            dateMap      = {};
            usedFallback = true;

            allTweets.forEach(t => {
                const rawTs = t.timestamp || t.created_at || '';
                if(!rawTs) return;
                let d = '';
                try { d = new Date(rawTs).toISOString().split('T')[0]; }
                catch(e) { d = String(rawTs).substring(0, 10); }
                if(!d || !/^\d{4}-\d{2}-\d{2}$/.test(d)) return;
                if(!dateMap[d]) { dateMap[d] = {}; EMOTIONS.forEach(e => dateMap[d][e] = 0); }
                const emo = (t.emotion||'').toLowerCase();
                if(EMOTIONS.includes(emo)) dateMap[d][emo] = (dateMap[d][emo]||0) + 1;
            });
        }

        /* ── 3. Fill semua tanggal dalam range (tidak ada gap) ── */
        const rangeStart = FEACfg.sd;
        const rangeEnd   = FEACfg.ed;
        let filledDates  = 0;

        if(rangeStart && rangeEnd) {
            const s = new Date(rangeStart), e = new Date(rangeEnd);
            /* Batas max 366 hari untuk menghindari infinite loop */
            for(let cur = new Date(s); cur <= e && filledDates < 366; cur.setDate(cur.getDate()+1), filledDates++) {
                const dk = cur.toISOString().split('T')[0];
                if(!dateMap[dk]) { dateMap[dk] = {}; EMOTIONS.forEach(em => dateMap[dk][em] = 0); }
            }
        }

        const dates = Object.keys(dateMap).sort();

        /* ── 4. Tidak ada data sama sekali ── */
        if(!dates.length) {
            hideLd('trendsLoading');
            const chartEl = _$('trendsChart');
            if(chartEl) {
                chartEl.style.display = 'flex';
                chartEl.style.alignItems = 'center';
                chartEl.style.justifyContent = 'center';
                chartEl.innerHTML = '<div style="color:var(--slate-400);font-size:12px;font-weight:600;">Tidak ada data tren untuk rentang tanggal ini</div>';
            }
            return;
        }

        /* ── 5. Tampilkan/sembunyikan note banner ── */
        if(noteEl) {
            if(usedFallback) {
                const tweetDates = Object.keys(dateMap).filter(d => EMOTIONS.some(e => dateMap[d][e] > 0));
                if(noteTextEl) {
                    noteTextEl.textContent = tweetDates.length < 2
                        ? 'Semua data tweet terkonsentrasi pada 1 hari (' + (tweetDates[0]||'-') + '). Chart menampilkan bar distribusi emosi per tanggal.'
                        : 'Data tren dibangun dari timestamp tweet karena API tidak mengembalikan tren harian lengkap.';
                }
                noteEl.style.display = 'flex';
            } else {
                noteEl.style.display = 'none';
            }
        }

        /* ── 6. Cek single-point (semua data di 1 hari atau ≤ 1 hari punya data) ── */
        const datesWithData = dates.filter(d => EMOTIONS.some(e => dateMap[d][e] > 0));
        const isSinglePoint = datesWithData.length <= 1;

        const type       = this._trendsType;
        const chartType  = isSinglePoint ? 'bar' : (type === 'area' ? 'area' : 'line');

        /* Untuk single point: hanya tampilkan tanggal yang punya data */
        const displayDates = isSinglePoint ? (datesWithData.length > 0 ? datesWithData : dates.slice(0,1)) : dates;

        const seriesData = EMOTIONS.map(e => ({
            name: e.charAt(0).toUpperCase() + e.slice(1),
            data: displayDates.map(d => dateMap[d][e]||0)
        }));

        /* Label rotation adaptif */
        const isMobTrend  = window.innerWidth < 768;
        const labelRotate = isMobTrend ? -30 : (displayDates.length > 14 ? -45 : displayDates.length > 7 ? -20 : 0);

        makeApex('trendsChart', {
            chart: {
                type: chartType,
                height: 300,
                fontFamily: 'inherit',
                background: 'transparent',
                toolbar: { show: false },
                zoom: { enabled: false },
                events: {
                    dataPointSelection: (ev, chartCtx, config) => {
                        const si = config.seriesIndex;
                        if(si < 0 || si >= EMOTIONS.length) return;
                        const emo  = EMOTIONS[si];
                        const dpi  = config.dataPointIndex;
                        const targetDate = (dpi >= 0 && displayDates && displayDates[dpi]) ? displayDates[dpi] : null;
                        let pool = allTweets.filter(t => (t.emotion||'').toLowerCase() === emo);
                        if (targetDate) {
                            pool = pool.filter(t => {
                                const dt = (t.timestamp || t.created_at || t.date || '').slice(0, 10);
                                return dt === targetDate;
                            });
                        }
                        FEAPanel.open(pool, emo + (targetDate ? ` (${targetDate})` : ''));
                    },
                    legendClick: (chartCtx, seriesIndex) => {
                        if(seriesIndex < 0 || seriesIndex >= EMOTIONS.length) return;
                        const emo  = EMOTIONS[seriesIndex];
                        const pool = allTweets.filter(t => (t.emotion||'').toLowerCase() === emo);
                        FEAPanel.open(pool, emo);
                    },
                    mouseMove: (ev, chartCtx, config) => {
                        const el = chartCtx?.el;
                        if(el) el.style.cursor = (config.dataPointIndex >= 0 || config.seriesIndex >= 0) ? 'pointer' : 'default';
                    },
                    mounted: () => hideLd('trendsLoading')
                }
            },
            series: seriesData,
            colors: EMO_COLORS_ARR,
            xaxis: {
                categories: displayDates,
                axisBorder: { show: false },
                axisTicks: { show: false },
                labels: {
                    show: true,
                    rotate: labelRotate,
                    hideOverlappingLabels: isMobTrend,
                    style: { fontSize: isMobTrend ? '9.5px' : '10px', fontWeight: 600, colors: '#94A3B8' }
                }
            },
            yaxis: {
                labels: {
                    formatter: v => numK(v),
                    style: { fontSize: '10px', fontWeight: 600, colors: '#94A3B8' }
                },
                axisBorder: { show: false },
                axisTicks: { show: false },
                min: 0
            },
            stroke: isSinglePoint ? { show: false } : { curve: 'smooth', width: 2 },
            fill: isSinglePoint
                ? { type: 'solid', opacity: 1 }
                : type === 'area'
                    ? { type: 'gradient', gradient: { opacityFrom: .25, opacityTo: .03, shadeIntensity: .1 } }
                    : { type: 'solid', opacity: 1 },
            markers: isSinglePoint
                ? { size: 0 }
                : { size: isMobTrend ? 2.5 : 4, strokeWidth: 2, strokeColors: '#fff', hover: { size: 7 } },
            /* Bar options / DataLabels */
            ...(isSinglePoint ? {
                plotOptions: {
                    bar: {
                        borderRadius: 5,
                        columnWidth: '55%',
                        distributed: false,
                        dataLabels: { position: 'top' }
                    }
                },
                dataLabels: { enabled: false }
            } : {
                dataLabels: {
                    enabled: type === 'area' && !isMobTrend,
                    offsetY: -6,
                    style: { fontSize: '9px', fontWeight: '800', colors: EMO_COLORS_ARR },
                    background: {
                        enabled: true,
                        foreColor: '#fff',
                        padding: 3,
                        borderRadius: 2,
                        borderWidth: 1,
                        borderColor: '#fff',
                        opacity: 1
                    },
                    formatter: v => v > 0 ? numF(v) : ''
                }
            }),
            grid: {
                borderColor: 'rgba(226,232,240,.55)',
                strokeDashArray: 3,
                xaxis: { lines: { show: false } },
                padding: { top: 14, right: 18, bottom: 4, left: 8 }
            },
            legend: {
                position: 'bottom',
                horizontalAlign: 'left',
                fontSize: '11px',
                fontFamily: 'inherit',
                fontWeight: 600,
                markers: { width: 8, height: 8, radius: 4 },
                itemMargin: { horizontal: 12, vertical: 4 },
                offsetY: 4,
                onItemClick:  { toggleDataSeries: false },
                onItemHover:  { highlightDataSeries: true }
            },
            tooltip: {
                shared: false,
                intersect: true,
                style: { fontFamily: 'inherit', fontSize: '12px' },
                x: { show: true },
                y: { formatter: v => numF(v) + ' tweets' }
            }
        });
    }
};

/* ══ SLIDE PANEL ══ */
const FEAPanel = {
    _posts:[], _emo:null,
    open(posts, emo) {
        this._posts = posts||[]; this._emo = emo;
        FEADetail.close();
        const cleanEmo = (emo || '').split(' ')[0].toLowerCase();
        const color = EMO_COLORS[cleanEmo]||'#038047';
        _$('feaPanelDot').style.background    = color;
        _$('feaPanelTitle').textContent        = emo ? 'Emotion: '+emo.charAt(0).toUpperCase()+emo.slice(1) : 'All Emotions';
        _$('feaPanelCount').textContent        = numF((posts||[]).length);
        _$('feaPanelMeta').textContent         = FEACfg.sd+' – '+FEACfg.ed;
        const ov=_$('feaPanelOverlay'), pn=_$('feaSntPanel');
        ov.classList.remove('hiding'); pn.classList.remove('hiding');
        ov.classList.add('show');      pn.classList.add('show');
        this._render();
    },
    close() {
        FEADetail.close();
        const ov=_$('feaPanelOverlay'), pn=_$('feaSntPanel');
        pn.classList.add('hiding'); ov.classList.add('hiding');
        setTimeout(()=>{ pn.classList.remove('show','hiding'); ov.classList.remove('show','hiding'); }, 240);
    },
    _render() {
        const list=_$('feaPanelList'); if(!list) return;
        const tweets=this._posts;
        if(!tweets.length){ list.innerHTML=emptyHtml('Tidak ada data tweet untuk emosi dan periode/tanggal ini'); return; }
        const cleanEmo = (this._emo || '').split(' ')[0].toLowerCase();
        const ec = EMO_COLORS[cleanEmo]||'#038047';
        list.innerHTML = tweets.slice(0,100).map(tw=>{
            const name   = getName(tw), handle=getHandle(tw), color2=getColor(tw);
            const text   = (tw.text||'').substring(0,130);
            const rawTs  = tw.timestamp||tw.created_at||'';
            let dt=''; if(rawTs){try{dt=new Date(rawTs).toISOString().split('T')[0];}catch(e){dt='';}}
            const sent   = normSent(tw);
            const sentLbl= {pos:'Pos',neg:'Neg',neu:'Neu'}[sent];
            const emo    = (tw.emotion||'joy').toLowerCase();
            const likes  = parseInt(tw.likes||0);
            const url    = (tw.url||'').trim();
            const enc    = encodeURIComponent(JSON.stringify(tw));
            const linkBtn= url&&url!=='#'
                ? `<a href="${esc(url)}" target="_blank" rel="noopener" onclick="event.stopPropagation()"
                      style="display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;
                      border-radius:4px;background:${ec}18;color:${ec};border:1px solid ${ec}40;text-decoration:none;flex-shrink:0;"
                      title="Buka di X"><i class="ph ph-arrow-square-out" style="font-size:12px;pointer-events:none;"></i></a>` : '';
            return `<div class="do-panel-item" data-item="${esc(enc)}" onclick="FEAPanel._click(this)">
                <div class="do-panel-avatar" style="background:linear-gradient(135deg,${color2},${color2}99);">${avHtml(tw)}</div>
                <div class="do-panel-item-body">
                    <div class="do-panel-author">${esc(name)}${handle?` <span style="font-weight:400;color:var(--slate-400);font-size:10px;">@${esc(handle)}</span>`:''}</div>
                    <div class="do-panel-text">${esc(text||'(tidak ada konten)')}</div>
                    <div class="do-panel-footer" style="justify-content:space-between;flex-wrap:nowrap;">
                        <div style="display:flex;align-items:center;gap:5px;flex-wrap:wrap;min-width:0;">
                            <span style="display:inline-flex;align-items:center;gap:3px;padding:1px 6px;border-radius:3px;
                                font-size:9px;font-weight:800;background:${ec}18;color:${ec};border:1px solid ${ec}40;">
                                ${emo.charAt(0).toUpperCase()+emo.slice(1)}
                            </span>
                            <span class="do-sent-badge do-sent-badge--${sent}">${sentLbl}</span>
                            <span><i class="ph ph-heart" style="font-size:9px;"></i> ${numK(likes)}</span>
                            ${dt?`<span>${dt}</span>`:''}
                        </div>
                        ${linkBtn}
                    </div>
                </div>
            </div>`;
        }).join('');
        if(tweets.length>100) {
            list.insertAdjacentHTML('beforeend',
                `<div style="padding:9px 14px;text-align:center;font-size:11px;font-weight:600;color:#94a3b8;
                    background:#F8FAFC;border-top:1px dashed #E2E8F0;">
                    +${(tweets.length-100).toLocaleString()} tweets lainnya
                </div>`);
        }
    },
    _click(el) {
        try {
            const raw  = el.dataset.item.replace(/&amp;/g,'&').replace(/&lt;/g,'<').replace(/&gt;/g,'>').replace(/&quot;/g,'"');
            const item = JSON.parse(decodeURIComponent(raw));
            FEADetail.open(item);
        } catch(e){ console.warn(e); }
    }
};

/* ══ DETAIL SUB-PANEL ══ */
const FEADetail = {
    open(tw) {
        const panel=_$('feaDetailPanel'), body=_$('feaDetailBody'), title=_$('feaDetailTitle');
        if(!panel||!body) return;
        const emo  = (tw.emotion||'joy').toLowerCase();
        const ec   = EMO_COLORS[emo]||'#038047';
        const name = getName(tw), handle=getHandle(tw), color2=getColor(tw);
        const text = tw.text||'';
        const url  = tw.url||'';
        const rawTs= tw.timestamp||tw.created_at||'';
        let dtFmt='';
        if(rawTs){ try{dtFmt=new Date(rawTs).toLocaleDateString('id-ID',{weekday:'long',day:'2-digit',month:'long',year:'numeric',hour:'2-digit',minute:'2-digit'});}catch(e){dtFmt=rawTs.substring(0,10);} }
        const likes   = parseInt(tw.likes||0);
        const rts     = parseInt(tw.retweets||0);
        const replies = parseInt(tw.replies||0);
        const sent    = normSent(tw);
        const sentLbl = {pos:'Positif',neg:'Negatif',neu:'Netral'}[sent];
        const sentCls = {pos:'do-dp2-sent--pos',neg:'do-dp2-sent--neg',neu:'do-dp2-sent--neu'}[sent];
        const counts  = getEmoCounts(), maxC=Math.max(...Object.values(counts),1);
        const emoBars = EMOTIONS.map(e=>{
            const cc=counts[e]||0, w=Math.round(cc/maxC*100), ecc=EMO_COLORS[e];
            return `<div class="emo-dist-bar">
                <div class="emo-dist-label"><span class="emo-dist-dot" style="background:${ecc};"></span>${e.charAt(0).toUpperCase()+e.slice(1)}</div>
                <div class="emo-dist-track"><div class="emo-dist-fill" style="width:${w}%;background:${ecc};"></div></div>
                <div class="emo-dist-count">${numK(cc)}</div>
            </div>`;
        }).join('');
        title.textContent = '@'+(handle||name);
        body.innerHTML = `
            <div class="do-dp2-avatar-row">
                <div class="do-dp2-avatar-lg" style="background:linear-gradient(135deg,${color2},${color2}99);">${avHtml(tw)}</div>
                <div>
                    <div class="do-dp2-name">${esc(name)}</div>
                    ${handle?`<div class="do-dp2-handle">@${esc(handle)}</div>`:''}
                    <span class="do-dp2-plat-badge" style="background:${ec}18;color:${ec};">${emo.charAt(0).toUpperCase()+emo.slice(1)}</span>
                </div>
            </div>
            ${dtFmt?`<div class="do-dp2-meta"><i class="ph ph-calendar me-1"></i>${dtFmt}</div>`:''}
            <div class="do-dp2-sent ${sentCls}">${sentLbl}</div>
            ${text?`<div class="do-dp2-content">${esc(text)}</div>`:''}
            <div class="do-dp2-stats">
                <div class="do-dp2-stat"><div class="do-dp2-stat-val">${numF(likes)}</div><div class="do-dp2-stat-lbl">Likes</div></div>
                <div class="do-dp2-stat"><div class="do-dp2-stat-val">${numF(rts)}</div><div class="do-dp2-stat-lbl">Retweets</div></div>
                <div class="do-dp2-stat"><div class="do-dp2-stat-val">${numF(replies)}</div><div class="do-dp2-stat-lbl">Replies</div></div>
            </div>
            <div style="margin-bottom:12px;">
                <div style="font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.5px;color:var(--slate-400);margin-bottom:8px;">Distribusi Emosi (semua tweet)</div>
                ${emoBars}
            </div>
            ${url&&url!=='#'?`<a href="${esc(url)}" target="_blank" rel="noopener noreferrer" class="do-dp2-link"><i class="ph ph-arrow-square-out me-1"></i>Buka di X</a>`:''}
        `;
        panel.classList.add('show');
    },
    close() { _$('feaDetailPanel')?.classList.remove('show'); }
};

/* ══ EXPORT ══ */
const XExport = (() => {
    'use strict';
    let _toastTimer=null;
    function _toast(msg,type='default',dur=3200){
        const t=_$('exportToast'),m=_$('exportToastMsg'),ico=_$('exportToastIcon');
        if(!t||!m) return;
        m.textContent=msg; t.className='export-toast show '+(type!=='default'?type:'');
        ico.className='ph '+({success:'ph-check-circle',error:'ph-x-circle',default:'ph-spinner'}[type]||'ph-spinner');
        clearTimeout(_toastTimer); _toastTimer=setTimeout(()=>t.classList.remove('show'),dur);
    }
    function _btnState(btn,loading){ if(!btn)return; btn.disabled=loading; btn.classList.toggle('exporting',loading); }
    function _freeze(){
        if(document.getElementById('__xf')) return;
        const s=document.createElement('style'); s.id='__xf';
        s.textContent='*,*::before,*::after{animation:none!important;transition:none!important;}.kpi-card-hover{opacity:1!important;transform:none!important;}.sk-block{animation:none!important;background:#e2e8f0!important;}';
        document.head.appendChild(s);
    }
    function _unfreeze(){ document.getElementById('__xf')?.remove(); }
    function _resizeCharts(){
        try{if(window.__feaDonut&&!window.__feaDonut.isDisposed()) window.__feaDonut.resize();}catch(e){}
        try{if(window._feaRadarChart&&!window._feaRadarChart.isDisposed()) window._feaRadarChart.resize();}catch(e){}
        Object.values(_ApxInst).forEach(c=>{ try{c.updateOptions({});}catch(e){} });
    }
    async function _swapEChartsIn(el){
        const swaps=[];
        /* ── Map: chart DOM id → ECharts instance ── */
        const ecMap = {
            donutChart: window.__feaDonut,
            radarChart: window._feaRadarChart,
        };
        for(const [id, inst] of Object.entries(ecMap)){
            const container=document.getElementById(id);
            if(!container||!el.contains(container)||container.style.display==='none') continue;
            try{
                const rect=container.getBoundingClientRect();
                const w=Math.round(rect.width)||container.offsetWidth||400;
                const h=Math.round(rect.height)||container.offsetHeight||300;
                let dataUrl=null;

                /* Canvas renderer → getDataURL() langsung */
                const canvasEl=container.querySelector('canvas');
                if(canvasEl && inst && !inst.isDisposed?.()) {
                    try{
                        dataUrl = inst.getDataURL({ type:'png', pixelRatio:2, backgroundColor:'#ffffff', excludeComponents:['toolbox'] });
                        if(dataUrl==='data:,') dataUrl=null;
                    }catch(e){ dataUrl=null; }
                }

                /* SVG renderer → blob → canvas fallback */
                if(!dataUrl){
                    const svgEl=container.querySelector('svg');
                    if(svgEl){
                        const svgStr=new XMLSerializer().serializeToString(svgEl);
                        const blob=new Blob([svgStr],{type:'image/svg+xml;charset=utf-8'});
                        const blobUrl=URL.createObjectURL(blob);
                        dataUrl=await new Promise(resolve=>{
                            const img=new Image();
                            img.onload=()=>{
                                const c2=document.createElement('canvas'); c2.width=w*2; c2.height=h*2;
                                const ctx=c2.getContext('2d'); ctx.scale(2,2);
                                ctx.fillStyle='#fff'; ctx.fillRect(0,0,w,h);
                                ctx.drawImage(img,0,0,w,h);
                                URL.revokeObjectURL(blobUrl); resolve(c2.toDataURL('image/png'));
                            };
                            img.onerror=()=>{ URL.revokeObjectURL(blobUrl); resolve(null); };
                            img.src=blobUrl; setTimeout(()=>resolve(null),3000);
                        });
                    }
                }

                if(!dataUrl) continue;
                const ph=document.createElement('div'); ph.dataset.swapFor=id; ph.style.display='none';
                const imgEl=document.createElement('img');
                imgEl.src=dataUrl; imgEl.style.cssText=`width:100%;height:${h}px;object-fit:contain;display:block;background:#fff;`;
                container.parentNode.insertBefore(ph,container);
                container.parentNode.insertBefore(imgEl,ph);
                container.style.display='none';
                swaps.push({container,ph,imgEl});
            }catch(e){ console.warn('[XExport] swap failed:',id,e); }
        }
        return swaps;
    }
    function _swapEChartsOut(swaps){
        swaps.forEach(({container,ph,imgEl})=>{
            try{imgEl.remove();}catch(e){} try{ph.remove();}catch(e){}
            container.style.display='block';
        });
    }
    function _onClone(clonedDoc){
        const s=clonedDoc.createElement('style');
        s.textContent='*,*::before,*::after{animation:none!important;transition:none!important;}[data-html2canvas-ignore]{display:none!important;}.kpi-card-hover{transform:none!important;filter:none!important;}';
        clonedDoc.head.appendChild(s);
        clonedDoc.querySelectorAll('.do-panel-overlay,.do-panel,.do-detail-panel,#feaPanelOverlay,#feaSntPanel,.spin-ring,.spinner-state,.export-toast,.chart-loading,[data-html2canvas-ignore]')
            .forEach(e=>{ e.style.cssText+='display:none!important;visibility:hidden!important;'; });
        clonedDoc.querySelectorAll('.card,.card-body,.card-header,.row,[class*="col-"],.fea-post-list,.fea-post,#pageExportArea,.kpi-card-hover')
            .forEach(e=>{ e.style.opacity='1'; e.style.transform='none'; e.style.visibility='visible'; });
    }
    async function _doCapture(el,isCard){
        el.querySelectorAll('.kpi-card-hover,.fea-post,.card').forEach(e=>{
            e.style.opacity='1'; e.style.transform='none'; e.style.visibility='visible';
        });
        _resizeCharts();
        await new Promise(r=>setTimeout(r,200));
        const swaps=await _swapEChartsIn(el);
        await new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)));
        await new Promise(r=>setTimeout(r,150));
        _freeze();
        await new Promise(r=>setTimeout(r,200));
        let canvas;
        try {
            canvas=await html2canvas(el,{
                scale:2, useCORS:true, allowTaint:false,
                backgroundColor:isCard?'#ffffff':'#f1f5f9',
                logging:false, removeContainer:true, imageTimeout:15000,
                scrollX:0, scrollY:-window.scrollY,
                width:el.offsetWidth, height:el.scrollHeight,
                onclone:d=>_onClone(d),
                ignoreElements:e=>e.hasAttribute('data-html2canvas-ignore'),
            });
        } finally { _unfreeze(); _swapEChartsOut(swaps); }
        return canvas;
    }
    function _drawHeader(pdf,pW,pH,label,page,total){
        pdf.setFillColor(3,128,71); pdf.rect(0,0,pW,11,'F');
        pdf.setTextColor(255,255,255); pdf.setFontSize(9); pdf.setFont('helvetica','bold');
        pdf.text('SMADIMENT — '+(label||'X Emotion Analysis'),10,7.5);
        const now=new Date().toLocaleDateString('id-ID',{day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'});
        pdf.setFontSize(7); pdf.setFont('helvetica','normal');
        pdf.text('Generated: '+now,pW-10,7.5,{align:'right'});
        pdf.setFontSize(7); pdf.setTextColor(148,163,184);
        pdf.text(`Halaman ${page} / ${total}`,pW/2,pH-3,{align:'center'});
    }
    function _fitCanvas(pdf,canvas,margin,pW,pH,label){
        const uw=pW-margin*2, uh=pH-14-10;
        const r=Math.min(uw/canvas.width, uh/canvas.height);
        _drawHeader(pdf,pW,pH,label,1,1);
        pdf.addImage(canvas.toDataURL('image/png'),'PNG',margin+(uw-canvas.width*r)/2,14+(uh-canvas.height*r)/2,canvas.width*r,canvas.height*r);
        pdf.setFontSize(7); pdf.setTextColor(148,163,184);
        pdf.text('Halaman 1 / 1',pW/2,pH-3,{align:'center'});
    }
    function _sliceCanvas(pdf,canvas,margin,pW,pH,label){
        const uw=pW-margin*2, uh=pH-14-10;
        const ratio=uw/canvas.width, sliceH=uh/ratio;
        const total=Math.max(1,Math.ceil(canvas.height*ratio/uh));
        let srcY=0, page=1;
        while(srcY<canvas.height){
            if(page>1) pdf.addPage();
            _drawHeader(pdf,pW,pH,label,page,total);
            const srcSlice=Math.min(sliceH,canvas.height-srcY), dstH=srcSlice*ratio;
            const slice=document.createElement('canvas');
            slice.width=canvas.width; slice.height=Math.ceil(srcSlice);
            slice.getContext('2d').drawImage(canvas,0,srcY,canvas.width,srcSlice,0,0,canvas.width,srcSlice);
            pdf.addImage(slice.toDataURL('image/png'),'PNG',margin,14,uw,dstH);
            srcY+=srcSlice; page++;
        }
    }
    async function run(type,btn){
        if(!window.html2canvas){ _toast('html2canvas tidak tersedia','error'); return; }
        if(type==='pdf'&&!window.jspdf?.jsPDF){ _toast('jsPDF tidak tersedia','error'); return; }
        const btnPdf=_$('pageExportPdfBtn'), btnImg=_$('pageExportImgBtn');
        _btnState(btnPdf,true); _btnState(btnImg,true);
        _toast(type==='pdf'?'Menyiapkan PDF…':'Mengambil gambar…','default',99999);
        try{
            const area=_$('pageExportArea');
            const canvas=await _doCapture(area,false);
            const stamp=new Date().toISOString().slice(0,10).replace(/-/g,'');
            if(type==='image'){
                const link=document.createElement('a');
                link.download=`x_emotion_${FEA_PID}_${stamp}.png`;
                link.href=canvas.toDataURL('image/png'); link.click();
                _toast('Gambar berhasil diunduh!','success');
            }else{
                const{jsPDF}=window.jspdf;
                const pdf=new jsPDF({orientation:'portrait',unit:'mm',format:'a4'});
                const pW=pdf.internal.pageSize.getWidth(), pH=pdf.internal.pageSize.getHeight();
                const uw=pW-20, uh=pH-14-10;
                if(canvas.height*(uw/canvas.width)<=uh) _fitCanvas(pdf,canvas,10,pW,pH,'X (Twitter) Emotion Analysis');
                else _sliceCanvas(pdf,canvas,10,pW,pH,'X (Twitter) Emotion Analysis');
                pdf.save(`x_emotion_${FEA_PID}_${stamp}.pdf`);
                _toast('PDF berhasil diunduh!','success');
            }
        }catch(err){
            console.error('[XExport.run]',err); _unfreeze();
            _toast('Export gagal: '+err.message,'error');
        }finally{
            _btnState(btnPdf,false); _btnState(btnImg,false);
        }
    }
    const _cardLabels={ donut:'Distribusi Emosi — Top 5', radar:'Emotion Radar', bar:'Distribusi Emosi Bar', trends:'Tren Emosi Harian', posts:'Data Tweet' };
    function _cardFilename(k){
        const map={donut:'distribusi-emosi-top5',radar:'emotion-radar',bar:'distribusi-emosi-bar',trends:'tren-emosi-harian',posts:'data-tweet'};
        return `x_${map[k]||k}_${FEA_PID}_${new Date().toISOString().slice(0,10).replace(/-/g,'')}`;
    }
    async function runCard(areaId,cardKey,type,btn){
        if(!window.html2canvas){ _toast('html2canvas tidak tersedia','error'); return; }
        if(type==='pdf'&&!window.jspdf?.jsPDF){ _toast('jsPDF tidak tersedia','error'); return; }
        _btnState(btn,true);
        _toast(type==='pdf'?'Menyiapkan PDF…':'Mengambil gambar…','default',99999);
        try{
            const area=document.getElementById(areaId);
            if(!area) throw new Error('Area #'+areaId+' tidak ditemukan');
            const canvas=await _doCapture(area,true);
            const fname=_cardFilename(cardKey), label=_cardLabels[cardKey]||cardKey;
            if(type==='image'){
                const link=document.createElement('a');
                link.download=fname+'.png'; link.href=canvas.toDataURL('image/png'); link.click();
                _toast('Gambar berhasil diunduh!','success');
            }else{
                const{jsPDF}=window.jspdf;
                const landscape=canvas.width>canvas.height*1.2;
                const pdf=new jsPDF({orientation:landscape?'landscape':'portrait',unit:'mm',format:'a4'});
                const pW=pdf.internal.pageSize.getWidth(), pH=pdf.internal.pageSize.getHeight();
                const uw=pW-20, uh=pH-14-10;
                if(canvas.height*(uw/canvas.width)<=uh) _fitCanvas(pdf,canvas,10,pW,pH,label);
                else _sliceCanvas(pdf,canvas,10,pW,pH,label);
                pdf.save(fname+'.pdf');
                _toast('PDF berhasil diunduh!','success');
            }
        }catch(err){
            console.error('[XExport.runCard]',err);
            _toast('Export gagal: '+err.message,'error');
        }finally{
            _btnState(btn,false);
        }
    }
    return{run,runCard};
})();

document.addEventListener('DOMContentLoaded',()=>{
    FEAData.loadAll();
    document.addEventListener('keydown',e=>{ if(e.key==='Escape') FEAPanel.close(); });
});
</script>
@endsection