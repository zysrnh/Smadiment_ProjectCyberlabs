@extends('mk.layouts.app')

@section('title', 'Engagement - SMADIMENT')

@section('styles')
<style>
  :root {
    --primary-green: #038047;
    --primary-green-dark: #026738;
    --primary-green-light: rgba(3,128,71,0.08);
    --primary-green-border: rgba(3,128,71,0.2);

    --text-primary:   #1a202c;
    --text-secondary: #64748b;
    --text-muted:     #94a3b8;

    --bg-white:   #ffffff;
    --bg-body:    #f0f4f8;
    --bg-gray-50: #f8fafc;
    --bg-gray-100:#f1f5f9;

    --border-gray: #e2e8f0;
    --border-light:#f1f5f9;

    --shadow-sm: 0 1px 3px rgba(0,0,0,.07), 0 1px 2px rgba(0,0,0,.04);
    --shadow-md: 0 4px 12px rgba(0,0,0,.08), 0 2px 6px rgba(0,0,0,.04);
    --shadow-lg: 0 10px 15px -3px rgba(0,0,0,.1);
    --shadow-xl: 0 20px 40px -8px rgba(0,0,0,.18);

    --radius:    16px;
    --radius-sm: 12px;
    --radius-xs: 8px;
    --transition: all 0.2s cubic-bezier(0.4,0,0.2,1);
    --font: 'Poppins', -apple-system, sans-serif;
  }

  *, *::before, *::after { box-sizing: border-box; margin:0; padding:0; }
  body { font-family: var(--font); background: var(--bg-body); color: var(--text-primary); }

  /* ── PAGE WRAPPER ── */
  .eng-page { padding: 24px; max-width: 1600px; margin: 0 auto; }

  /* ── PAGE HEADER ── */
  .page-header {
    display: flex; align-items: flex-start; justify-content: space-between;
    margin-bottom: 28px; flex-wrap: wrap; gap: 12px;
  }
  .page-header-left h1 { font-size: 28px; font-weight: 700; color: var(--text-primary); letter-spacing: -.4px; }
  .page-header-left p  { font-size: 14px; color: var(--text-secondary); font-weight: 500; margin-top: 4px; }

  .eng-refresh-btn {
    display: flex; align-items: center; gap: 8px; padding: 10px 20px;
    background: linear-gradient(135deg,#1a202c,#2d3748);
    color: #fff; border: none; border-radius: var(--radius-sm);
    font-family: var(--font); font-size: 13px; font-weight: 600;
    cursor: pointer; transition: var(--transition); box-shadow: 0 4px 14px rgba(0,0,0,.2);
  }
  .eng-refresh-btn:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(0,0,0,.25); }
  .eng-refresh-btn svg { width: 15px; height: 15px; stroke: currentColor; fill: none; stroke-width: 2.5; stroke-linecap: round; stroke-linejoin: round; }

  /* ── FILTER CARD ── */
  .filter-card {
    background: var(--bg-white); border-radius: var(--radius);
    padding: 20px 24px; margin-bottom: 24px;
    box-shadow: var(--shadow-sm); border: 1px solid var(--border-gray);
  }
  .filter-content { display: flex; align-items: flex-end; gap: 16px; flex-wrap: wrap; }
  .filter-group   { display: flex; flex-direction: column; gap: 6px; }
  .filter-label   { font-size: 11px; font-weight: 700; color: var(--text-secondary); text-transform: uppercase; letter-spacing: .5px; }
  .filter-select  {
    padding: 10px 14px; border: 1px solid var(--border-gray);
    border-radius: var(--radius-sm); font-family: var(--font);
    font-size: 14px; font-weight: 500; color: var(--text-primary);
    background: var(--bg-gray-50); outline: none; transition: var(--transition); min-width: 200px; cursor: pointer;
  }
  .filter-select:focus { border-color: var(--primary-green); background: var(--bg-white); box-shadow: 0 0 0 3px var(--primary-green-light); }

  .apply-btn {
    display: flex; align-items: center; gap: 8px; padding: 10px 24px;
    background: linear-gradient(135deg,var(--primary-green),var(--primary-green-dark));
    color: #fff; border: none; border-radius: var(--radius-sm);
    font-family: var(--font); font-size: 14px; font-weight: 600;
    cursor: pointer; transition: var(--transition); box-shadow: 0 4px 12px rgba(3,128,71,.2); white-space: nowrap;
    margin-left: auto;
  }
  .apply-btn:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(3,128,71,.3); }
  .apply-btn svg { width: 16px; height: 16px; stroke: currentColor; fill: none; stroke-width: 2.5; stroke-linecap: round; }

  /* ── SECTION HEADER ── */
  .eng-section-header { display: flex; align-items: center; gap: 10px; margin-bottom: 16px; margin-top: 4px; }
  .eng-section-icon {
    width: 36px; height: 36px; border-radius: var(--radius-sm);
    background: var(--primary-green-light);
    display: flex; align-items: center; justify-content: center; flex-shrink: 0;
  }
  .eng-section-icon svg { width: 18px; height: 18px; stroke: var(--primary-green); fill: none; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
  .eng-section-title { font-size: 13px; font-weight: 700; color: var(--text-secondary); text-transform: uppercase; letter-spacing: .8px; }
  .eng-section-line  { flex: 1; height: 1.5px; background: var(--border-gray); border-radius: 1px; }

  /* ── STAT CARDS ── */
  .eng-stat-grid { display: grid; grid-template-columns: repeat(6,1fr); gap: 16px; margin-bottom: 24px; }

  .eng-stat-card {
    background: var(--bg-white); border: 1px solid var(--border-gray);
    border-radius: var(--radius); padding: 18px 20px;
    box-shadow: var(--shadow-sm); transition: var(--transition);
    position: relative; overflow: hidden; cursor: pointer;
  }
  .eng-stat-card::before {
    content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px;
    background: var(--bar-color, linear-gradient(90deg,var(--primary-green),var(--primary-green-dark)));
    opacity: 0; transition: opacity .25s;
  }
  .eng-stat-card:hover { box-shadow: var(--shadow-lg); transform: translateY(-2px); }
  .eng-stat-card:hover::before { opacity: 1; }

  .eng-stat-card--news   { --bar-color: linear-gradient(90deg,#0284c7,#0369a1); }
  .eng-stat-card--fb     { --bar-color: linear-gradient(90deg,#1877f2,#1558b0); }
  .eng-stat-card--twit   { --bar-color: linear-gradient(90deg,#1d9bf0,#0d8bd9); }
  .eng-stat-card--yt     { --bar-color: linear-gradient(90deg,#ff0000,#cc0000); }
  .eng-stat-card--ig     { --bar-color: linear-gradient(90deg,#e1306c,#c13584); }
  .eng-stat-card--tiktok { --bar-color: linear-gradient(90deg,#2dd4bf,#14b8a6); }
  .eng-stat-card--total  { --bar-color: linear-gradient(90deg,#7c3aed,#5b21b6); }

  .eng-stat-label {
    font-size: 11px; font-weight: 700; color: var(--text-muted);
    text-transform: uppercase; letter-spacing: .5px; margin-bottom: 8px;
    display: flex; align-items: center; gap: 6px;
  }
  .eng-stat-icon-sm { width: 18px; height: 18px; flex-shrink: 0; }
  .eng-stat-value {
    font-size: 22px; font-weight: 700; color: var(--text-primary);
    letter-spacing: -0.5px; line-height: 1; min-height: 30px;
    display: flex; align-items: center;
  }
  .eng-stat-sub   { font-size: 10px; color: var(--text-muted); font-weight: 500; margin-top: 6px; }
  .eng-stat-pct   {
    font-size: 11px; font-weight: 700; margin-top: 4px;
    display: inline-flex; align-items: center; gap: 3px;
    padding: 2px 7px; border-radius: 10px;
    background: var(--primary-green-light); color: var(--primary-green);
  }

  /* ── CARDS ── */
  .eng-card {
    background: var(--bg-white); border: 1px solid var(--border-gray);
    border-radius: var(--radius); overflow: hidden; display: flex;
    flex-direction: column; box-shadow: var(--shadow-sm); transition: var(--transition);
    position: relative;
  }
  .eng-card::before {
    content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px;
    background: linear-gradient(90deg,var(--primary-green),var(--primary-green-dark));
    opacity: 0; transition: opacity .3s;
  }
  .eng-card:hover { box-shadow: var(--shadow-lg); border-color: var(--primary-green-border); }
  .eng-card:hover::before { opacity: 1; }

  .eng-card-head {
    display: flex; align-items: center; justify-content: space-between;
    padding: 16px 20px; border-bottom: 1px solid var(--border-gray); flex-shrink: 0;
  }
  .eng-card-head-left { display: flex; align-items: center; gap: 12px; min-width: 0; }
  .eng-head-icon {
    width: 40px; height: 40px; border-radius: var(--radius-sm);
    background: var(--primary-green-light);
    display: flex; align-items: center; justify-content: center; flex-shrink: 0;
  }
  .eng-head-icon svg { width: 20px; height: 20px; fill: none; stroke: var(--primary-green); stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
  .eng-card-title    { font-size: 15px; font-weight: 700; color: var(--text-primary); }
  .eng-card-subtitle { font-size: 11px; color: var(--text-muted); font-weight: 500; margin-top: 2px; }
  .eng-badge {
    display: inline-flex; align-items: center; padding: 4px 12px; border-radius: 20px;
    font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .4px;
    background: var(--bg-gray-100); color: var(--text-secondary); white-space: nowrap; flex-shrink: 0;
  }
  .eng-card-body { padding: 20px; flex: 1; }

  /* ── CHART HEIGHTS ── */
  .eng-ch-280 { position: relative; height: 280px; }
  .eng-ch-320 { position: relative; height: 320px; }
  .eng-ch-360 { position: relative; height: 360px; }
  .eng-ch-400 { position: relative; height: 400px; }

  /* ── SKELETON ── */
  .eng-skel {
    background: linear-gradient(90deg,var(--bg-gray-50) 25%,#e2e8f0 50%,var(--bg-gray-50) 75%);
    background-size: 200% 100%; animation: shimmer 1.5s ease-in-out infinite; border-radius: var(--radius-xs);
  }
  @keyframes shimmer { 0%{background-position:200% 0} 100%{background-position:-200% 0} }
  .eng-skel-overlay { position: absolute; inset: 0; z-index: 3; border-radius: inherit; }

  /* ── EMPTY STATE ── */
  .eng-empty { display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 44px 20px; gap: 10px; }
  .eng-empty svg { width: 40px; height: 40px; stroke: var(--border-gray); fill: none; stroke-width: 1.5; }
  .eng-empty-text { font-size: 13px; font-weight: 600; color: var(--text-secondary); }

  /* ── GRID LAYOUTS ── */
  .eng-grid-2   { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px; }
  .eng-grid-3-2 { display: grid; grid-template-columns: 1.8fr 1fr; gap: 20px; margin-bottom: 20px; }
  .eng-mb20     { margin-bottom: 20px; }

  /* ── LEGEND ── */
  .eng-legend { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; }
  .eng-legend-item { display: flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 600; color: var(--text-secondary); }
  .eng-legend-dot  { width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0; }

  /* ── PLATFORM LIST (Right sidebar style) ── */
  .eng-plat-list { display: flex; flex-direction: column; gap: 0; }
  .eng-plat-row {
    display: flex; align-items: center; justify-content: space-between;
    padding: 13px 0; border-bottom: 1px solid var(--border-light);
    transition: var(--transition);
  }
  .eng-plat-row:last-child { border-bottom: none; padding-bottom: 0; }
  .eng-plat-row-left { display: flex; align-items: center; gap: 10px; }
  .eng-plat-icon-wrap {
    width: 34px; height: 34px; border-radius: var(--radius-xs);
    display: flex; align-items: center; justify-content: center; flex-shrink: 0;
  }
  .eng-plat-name { font-size: 13px; font-weight: 600; color: var(--text-primary); }
  .eng-plat-count { font-size: 16px; font-weight: 800; color: var(--text-primary); letter-spacing: -.5px; }
  .eng-plat-pct   { font-size: 10px; font-weight: 600; color: var(--text-muted); margin-top: 1px; text-align: right; }

  /* ── CSV BTN ── */
  .eng-csv-btn {
    display: flex; align-items: center; gap: 5px; padding: 6px 14px;
    background: var(--bg-gray-100); border: 1px solid var(--border-gray);
    border-radius: var(--radius-xs); font-family: var(--font);
    font-size: 12px; font-weight: 600; color: var(--text-secondary);
    cursor: pointer; transition: var(--transition);
  }
  .eng-csv-btn:hover { background: var(--primary-green); border-color: var(--primary-green); color: #fff; }
  .eng-csv-btn svg { width: 12px; height: 12px; stroke: currentColor; fill: none; stroke-width: 2; }

  /* ── ENGAGEMENT TYPE TABS ── */
  .eng-type-tabs {
    display: flex; gap: 6px; padding: 4px;
    background: var(--bg-gray-100); border-radius: var(--radius-sm);
    margin-bottom: 16px; flex-wrap: wrap;
  }
  .eng-type-tab {
    padding: 7px 14px; border-radius: var(--radius-xs); border: none;
    background: transparent; font-family: var(--font);
    font-size: 12px; font-weight: 600; cursor: pointer;
    transition: var(--transition); color: var(--text-secondary); white-space: nowrap;
  }
  .eng-type-tab:hover { background: var(--bg-white); }
  .eng-type-tab.active { background: var(--bg-white); color: var(--primary-green); box-shadow: 0 1px 4px rgba(0,0,0,.08); }

  /* ── TOTAL CARD (Grand Total) ── */
  .eng-total-card {
    background: linear-gradient(135deg, var(--primary-green), var(--primary-green-dark));
    border-radius: var(--radius); padding: 20px 24px; margin-bottom: 24px;
    color: #fff; display: flex; align-items: center; justify-content: space-between;
    gap: 16px; flex-wrap: wrap; box-shadow: 0 8px 24px rgba(3,128,71,.25);
  }
  .eng-total-card h2 { font-size: 32px; font-weight: 800; letter-spacing: -1px; }
  .eng-total-card p  { font-size: 13px; opacity: .85; margin-top: 4px; }
  .eng-total-badge {
    background: rgba(255,255,255,.2); border-radius: 12px;
    padding: 8px 18px; font-size: 13px; font-weight: 700; white-space: nowrap;
  }

  @media (max-width: 1280px) {
    .eng-stat-grid { grid-template-columns: repeat(3,1fr); }
    .eng-grid-2, .eng-grid-3-2 { grid-template-columns: 1fr; }
  }
  @media (max-width: 768px) {
    .eng-page { padding: 16px; }
    .eng-stat-grid { grid-template-columns: repeat(2,1fr); }
  }
</style>
@endsection

@section('content')
@php
  $projectId = request()->get('project_id');
  $startDate = request()->get('start_date', now()->startOfMonth()->format('Y-m-d'));
  $endDate   = request()->get('end_date',   now()->format('Y-m-d'));
  $media     = request()->get('media', 'all');
  $engType   = request()->get('eng_type', 'all');
  $projects  = $projects ?? [];
@endphp

<div class="eng-page">

  {{-- PAGE HEADER --}}
  <div class="page-header">
    <div class="page-header-left">
      <h1>Engagement</h1>
      <p>Total interaksi (likes, shares, comments, views, retweets) berdasarkan platform dan tipe media</p>
    </div>
    <button class="eng-refresh-btn" onclick="ENGPage.reload()">
      <svg viewBox="0 0 24 24"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
      Refresh
    </button>
  </div>

  {{-- FILTER --}}
  <div class="filter-card">
    <form id="engFilterForm" method="GET">
      <input type="hidden" name="project_id" id="hPid"  value="{{ $projectId }}">
      <input type="hidden" name="start_date" id="hSD"   value="{{ $startDate }}">
      <input type="hidden" name="end_date"   id="hED"   value="{{ $endDate }}">

      <div class="filter-content">
        @if(count($projects))
        <div class="filter-group">
          <label class="filter-label">Project</label>
          <select class="filter-select" onchange="document.getElementById('hPid').value=this.value">
            @foreach($projects as $p)
            <option value="{{ $p['id'] }}" {{ ($p['id'] == $projectId) ? 'selected' : '' }}>
              {{ $p['name'] ?? $p['title'] ?? 'Project #' . $p['id'] }}
            </option>
            @endforeach
          </select>
        </div>
        @endif

        <div class="filter-group">
          <label class="filter-label">Media</label>
          <select class="filter-select" name="media" id="mediaFilter">
            <option value="all"       {{ $media === 'all'       ? 'selected' : '' }}>All Media</option>
            <option value="doc"       {{ $media === 'doc'       ? 'selected' : '' }}>Mass Media (Online News)</option>
            <option value="twitter"   {{ $media === 'twitter'   ? 'selected' : '' }}>X / Twitter</option>
            <option value="facebook"  {{ $media === 'facebook'  ? 'selected' : '' }}>Facebook</option>
            <option value="instagram" {{ $media === 'instagram' ? 'selected' : '' }}>Instagram</option>
            <option value="youtube"   {{ $media === 'youtube'   ? 'selected' : '' }}>YouTube</option>
            <option value="tiktok"    {{ $media === 'tiktok'    ? 'selected' : '' }}>TikTok</option>
          </select>
        </div>

        <div class="filter-group">
          <label class="filter-label">Engagement Type</label>
          <select class="filter-select" name="eng_type" id="engTypeFilter">
            <option value="all"      {{ $engType === 'all'      ? 'selected' : '' }}>All Interactions</option>
            <option value="likes"    {{ $engType === 'likes'    ? 'selected' : '' }}>Likes</option>
            <option value="shares"   {{ $engType === 'shares'   ? 'selected' : '' }}>Shares / Retweets</option>
            <option value="comments" {{ $engType === 'comments' ? 'selected' : '' }}>Comments</option>
            <option value="views"    {{ $engType === 'views'    ? 'selected' : '' }}>Views / Plays</option>
          </select>
        </div>

        <button type="submit" class="apply-btn">
          <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
          Filter
        </button>
      </div>
    </form>
  </div>

  {{-- ═══════════════════════════════════════════════════════
       SECTION 1 — ALL INTERACTION
  ═══════════════════════════════════════════════════════ --}}
  <div class="eng-section-header">
    <div class="eng-section-icon">
      <svg viewBox="0 0 24 24"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
    </div>
    <span class="eng-section-title">All Interaction</span>
    <div class="eng-section-line"></div>
  </div>

  {{-- Grand Total Banner --}}
  <div class="eng-total-card">
    <div>
      <div style="font-size:13px;opacity:.85;font-weight:600;margin-bottom:4px;">Total Interaction</div>
      <div id="engGrandTotal" style="font-size:36px;font-weight:800;letter-spacing:-1px;">
        <span class="eng-skel" style="display:inline-block;height:40px;width:160px;border-radius:8px;"></span>
      </div>
      <div style="font-size:12px;opacity:.75;margin-top:4px;">
        {{ \Carbon\Carbon::parse($startDate)->format('d M Y') }} – {{ \Carbon\Carbon::parse($endDate)->format('d M Y') }}
      </div>
    </div>
    <div style="text-align:right;">
      <div id="engSourceLabel" style="font-size:12px;opacity:.8;margin-bottom:8px;">
        @php
          $engLabels = ['all'=>'All Interactions','likes'=>'Likes','shares'=>'Shares / Retweets','comments'=>'Comments','views'=>'Views / Plays'];
        @endphp
        Sample Top Posts · {{ $engLabels[$engType] ?? 'All Interactions' }}
      </div>
      <div class="eng-total-badge" id="engGrandBadge">Loading…</div>
    </div>
  </div>

  {{-- Stat Cards per Platform --}}
  <div class="eng-stat-grid" id="engStatGrid">
    @foreach([
      ['id'=>'statNews',  'label'=>'Online News (Ind)', 'class'=>'eng-stat-card--news',   'color'=>'#0284c7'],
      ['id'=>'statFb',    'label'=>'Facebook',          'class'=>'eng-stat-card--fb',     'color'=>'#1877f2'],
      ['id'=>'statTwit',  'label'=>'Twitter',           'class'=>'eng-stat-card--twit',   'color'=>'#1d9bf0'],
      ['id'=>'statYt',    'label'=>'YouTube',           'class'=>'eng-stat-card--yt',     'color'=>'#ff0000'],
      ['id'=>'statIg',    'label'=>'Instagram',         'class'=>'eng-stat-card--ig',     'color'=>'#e1306c'],
      ['id'=>'statTiktok','label'=>'TikTok',            'class'=>'eng-stat-card--tiktok', 'color'=>'#2dd4bf'],
    ] as $card)
    <div class="eng-stat-card {{ $card['class'] }}" id="{{ $card['id'] }}">
      <div class="eng-stat-label">
        <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:{{ $card['color'] }};flex-shrink:0;"></span>
        {{ $card['label'] }}
      </div>
      <div class="eng-stat-value">
        <div class="eng-skel" style="height:28px;width:90px;border-radius:6px;"></div>
      </div>
      <div class="eng-stat-sub">Total interaksi</div>
      <div class="eng-stat-pct" id="{{ $card['id'] }}Pct">—</div>
    </div>
    @endforeach
  </div>

  {{-- MAIN CHART — Bar + Pie --}}
  <div class="eng-grid-3-2 eng-mb20">

    {{-- Bar Chart: Total Interaction by Media Types --}}
    <div class="eng-card">
      <div class="eng-card-head">
        <div class="eng-card-head-left">
          <span class="eng-head-icon">
            <svg viewBox="0 0 24 24"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
          </span>
          <div>
            <div class="eng-card-title">Total Interaction by Media Types</div>
            <div class="eng-card-subtitle">Jumlah total interaksi per platform</div>
          </div>
        </div>
        <div style="display:flex;align-items:center;gap:10px;flex-shrink:0;">
          <button class="eng-csv-btn" onclick="ENGCsv.copyBar()" title="Copy CSV">
            <svg viewBox="0 0 24 24"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
            Copy CSV
          </button>
          <span class="eng-badge">Bar Chart</span>
        </div>
      </div>
      <div class="eng-card-body">
        <div class="eng-ch-360" id="chBarWrap">
          <div id="chBar" style="width:100%;height:100%;"></div>
          <div class="eng-skel eng-skel-overlay" id="skBar"></div>
        </div>
      </div>
    </div>

    {{-- Pie / Doughnut: Share of Interaction --}}
    <div class="eng-card">
      <div class="eng-card-head">
        <div class="eng-card-head-left">
          <span class="eng-head-icon">
            <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 2a10 10 0 0 1 10 10"/></svg>
          </span>
          <div>
            <div class="eng-card-title">Share of Interaction</div>
            <div class="eng-card-subtitle">Persentase per media types</div>
          </div>
        </div>
        <span class="eng-badge">SOI</span>
      </div>
      <div class="eng-card-body" style="display:flex;flex-direction:column;gap:16px;">
        <div style="position:relative;height:260px;">
          <div id="chPie" style="width:100%;height:100%;"></div>
          <div class="eng-skel" style="position:absolute;inset:0;border-radius:8px;" id="skPie"></div>
        </div>

        {{-- Platform list like reference image --}}
        <div class="eng-plat-list" id="engPlatList">
          @foreach([
            ['News','#0284c7'],['Facebook','#1877f2'],['Twitter','#1d9bf0'],
            ['YouTube','#ff0000'],['Instagram','#e1306c'],['TikTok','#2dd4bf'],
          ] as [$name,$color])
          <div class="eng-plat-row">
            <div class="eng-plat-row-left">
              <div class="eng-skel" style="width:34px;height:34px;border-radius:8px;"></div>
              <div class="eng-skel" style="width:70px;height:14px;border-radius:4px;margin-left:4px;"></div>
            </div>
            <div style="text-align:right;">
              <div class="eng-skel" style="width:60px;height:18px;border-radius:4px;margin-bottom:3px;"></div>
              <div class="eng-skel" style="width:40px;height:11px;border-radius:3px;"></div>
            </div>
          </div>
          @endforeach
        </div>
      </div>
    </div>
  </div>

  {{-- ═══════════════════════════════════════════════════════
       SECTION 2 — INTERACTION TREND
  ═══════════════════════════════════════════════════════ --}}
  <div class="eng-section-header">
    <div class="eng-section-icon">
      <svg viewBox="0 0 24 24"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
    </div>
    <span class="eng-section-title">Interaction Trends</span>
    <div class="eng-section-line"></div>
  </div>

  <div class="eng-card eng-mb20">
    <div class="eng-card-head">
      <div class="eng-card-head-left">
        <span class="eng-head-icon">
          <svg viewBox="0 0 24 24"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
        </span>
        <div>
          <div class="eng-card-title">Interaction Trend by Media Types</div>
          <div class="eng-card-subtitle">Tren harian total interaksi per platform</div>
        </div>
      </div>
      <div style="display:flex;align-items:center;gap:10px;flex-shrink:0;">
        <button class="eng-csv-btn" onclick="ENGCsv.copyTrend()">
          <svg viewBox="0 0 24 24"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
          Copy CSV
        </button>
        <span class="eng-badge" id="trendBadge">Loading…</span>
      </div>
    </div>
    <div class="eng-card-body">
      <div class="eng-ch-400" id="chTrendWrap">
        <div id="chTrend" style="width:100%;height:100%;"></div>
        <div class="eng-skel eng-skel-overlay" id="skTrend"></div>
      </div>
      <div class="eng-legend" style="margin-top:14px;justify-content:center;" id="trendLegend"></div>
    </div>
  </div>

  {{-- ═══════════════════════════════════════════════════════
       SECTION 3 — MASS MEDIA vs SOCIAL MEDIA
  ═══════════════════════════════════════════════════════ --}}
  <div class="eng-section-header">
    <div class="eng-section-icon">
      <svg viewBox="0 0 24 24"><rect x="2" y="2" width="20" height="8" rx="2"/><rect x="2" y="14" width="20" height="8" rx="2"/><line x1="6" y1="6" x2="6.01" y2="6"/><line x1="6" y1="18" x2="6.01" y2="18"/></svg>
    </div>
    <span class="eng-section-title">Mass Media vs Social Media</span>
    <div class="eng-section-line"></div>
  </div>

  <div class="eng-grid-2">
    {{-- Mass Media --}}
    <div class="eng-card">
      <div class="eng-card-head">
        <div class="eng-card-head-left">
          <span class="eng-head-icon">
            <svg viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
          </span>
          <div>
            <div class="eng-card-title">Mass Media Interaction</div>
            <div class="eng-card-subtitle">Online News / Artikel</div>
          </div>
        </div>
        <span class="eng-badge">Mass</span>
      </div>
      <div class="eng-card-body">
        <div class="eng-ch-280">
          <div id="chMass" style="width:100%;height:100%;"></div>
          <div class="eng-skel eng-skel-overlay" id="skMass"></div>
        </div>
      </div>
    </div>

    {{-- Social Media --}}
    <div class="eng-card">
      <div class="eng-card-head">
        <div class="eng-card-head-left">
          <span class="eng-head-icon">
            <svg viewBox="0 0 24 24"><path d="M17 2H7a5 5 0 0 0-5 5v10a5 5 0 0 0 5 5h10a5 5 0 0 0 5-5V7a5 5 0 0 0-5-5z"/><circle cx="12" cy="12" r="3"/><circle cx="17.5" cy="6.5" r="1.5"/></svg>
          </span>
          <div>
            <div class="eng-card-title">Social Media Interaction</div>
            <div class="eng-card-subtitle">Twitter · Facebook · Instagram · YouTube · TikTok</div>
          </div>
        </div>
        <span class="eng-badge">Social</span>
      </div>
      <div class="eng-card-body">
        <div class="eng-ch-280">
          <div id="chSocial" style="width:100%;height:100%;"></div>
          <div class="eng-skel eng-skel-overlay" id="skSocial"></div>
        </div>
      </div>
    </div>
  </div>

</div>{{-- /eng-page --}}
@endsection

@section('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/echarts/5.4.3/echarts.min.js"></script>
<script>
'use strict';

/* ══════════════════════════════════════════════════════
   CONFIG
══════════════════════════════════════════════════════ */
const ENGCfg = {
  pid:     {{ $projectId ? (int)$projectId : 'null' }},
  sd:      '{{ $startDate }}',
  ed:      '{{ $endDate }}',
  media:   '{{ $media }}',
  engType: '{{ $engType }}',
};

/* ── UTILS ── */
const numFmt = n => parseInt(n||0).toLocaleString('id-ID');
const numK   = n => { n=parseInt(n||0); return n>=1e9?(n/1e9).toFixed(1)+'B':n>=1e6?(n/1e6).toFixed(1)+'M':n>=1000?(n/1000).toFixed(1)+'k':String(n); };
const hideSk = id => { const e=document.getElementById(id); if(e) e.style.display='none'; };
const emptyHtml = msg => `<div class="eng-empty"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg><span class="eng-empty-text">${msg}</span></div>`;

/* ── PLATFORM META ── */
const PLAT_META = {
  doc:      { label:'Online News (Ind)', color:'#0284c7', bg:'rgba(2,132,199,.1)',   icon:'<svg viewBox="0 0 24 24" fill="none" stroke="#0284c7" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" style="width:18px;height:18px;"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>', statId:'statNews' },
  twitter:  { label:'Twitter',           color:'#1d9bf0', bg:'rgba(29,155,240,.1)',  icon:'<svg viewBox="0 0 24 24" fill="#1d9bf0" stroke="none" style="width:18px;height:18px;"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>', statId:'statTwit' },
  facebook: { label:'Facebook',          color:'#1877f2', bg:'rgba(24,119,242,.1)',  icon:'<svg viewBox="0 0 24 24" fill="none" stroke="#1877f2" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" style="width:18px;height:18px;"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg>', statId:'statFb' },
  instagram:{ label:'Instagram',         color:'#e1306c', bg:'rgba(225,48,108,.1)',  icon:'<svg viewBox="0 0 24 24" fill="none" stroke="#e1306c" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" style="width:18px;height:18px;"><rect x="2" y="2" width="20" height="20" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"/></svg>', statId:'statIg' },
  youtube:  { label:'YouTube',           color:'#ff0000', bg:'rgba(255,0,0,.08)',    icon:'<svg viewBox="0 0 24 24" fill="none" stroke="#ff0000" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" style="width:18px;height:18px;"><path d="M22.54 6.42a2.78 2.78 0 0 0-1.94-2C18.88 4 12 4 12 4s-6.88 0-8.6.46a2.78 2.78 0 0 0-1.94 2A29 29 0 0 0 1 11.75a29 29 0 0 0 .46 5.33A2.78 2.78 0 0 0 3.4 19c1.72.46 8.6.46 8.6.46s6.88 0 8.6-.46a2.78 2.78 0 0 0 1.94-2 29 29 0 0 0 .46-5.25 29 29 0 0 0-.46-5.33z"/><polygon points="9.75 15.02 15.5 11.75 9.75 8.48 9.75 15.02"/></svg>', statId:'statYt' },
  tiktok:   { label:'TikTok',            color:'#2dd4bf', bg:'rgba(45,212,191,.1)',  icon:'<svg viewBox="0 0 24 24" fill="#111827" stroke="none" style="width:18px;height:18px;"><path d="M19.59 6.69a4.83 4.83 0 0 1-3.77-4.25V2h-3.45v13.67a2.89 2.89 0 0 1-2.88 2.5 2.89 2.89 0 0 1-2.89-2.89 2.89 2.89 0 0 1 2.89-2.89c.28 0 .54.04.79.1V9.01a6.27 6.27 0 0 0-.79-.05 6.34 6.34 0 0 0-6.34 6.34 6.34 6.34 0 0 0 6.34 6.34 6.34 6.34 0 0 0 6.33-6.34V8.69a8.16 8.16 0 0 0 4.77 1.52V6.74a4.85 4.85 0 0 1-1-.05z"/></svg>', statId:'statTiktok' },
};

const PLAT_ORDER = ['doc','facebook','twitter','youtube','instagram','tiktok'];

/* ── ECHARTS REGISTRY ── */
const ENGCharts = {
  _i: {},
  make(id) {
    if (this._i[id]) { try { this._i[id].dispose(); } catch(e){} }
    const dom = document.getElementById(id);
    if (!dom) return null;
    const c = echarts.init(dom, null, { renderer:'canvas' });
    this._i[id] = c;
    return c;
  },
  disposeAll() { Object.values(this._i).forEach(c=>{ try{c.dispose();}catch(e){} }); this._i={}; }
};
window.addEventListener('resize', () => {
  Object.values(ENGCharts._i).forEach(c=>{ try{ if(!c.isDisposed()) c.resize(); }catch(e){} });
});

const EC_TIP = {
  backgroundColor:'#1a202c', borderColor:'#334155', borderWidth:1,
  padding:[10,14], textStyle:{color:'#fff',fontFamily:"'Poppins',sans-serif",fontSize:12},
  extraCssText:'border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.3);',
};

/* ══════════════════════════════════════════════════════
   DATA STORE
══════════════════════════════════════════════════════ */
const ENGData = {
  platforms: [],   // [{key, label, count, color}]
  trend:     [],   // from trendMentions
  grandTotal: 0,
};

/* ══════════════════════════════════════════════════════
   LOAD DATA
══════════════════════════════════════════════════════ */
async function loadEngagement() {
  if (!ENGCfg.pid) {
    ['skBar','skPie','skTrend','skMass','skSocial'].forEach(hideSk);
    return;
  }

  // Load platform interaction totals & trend
  try {
    const q    = `project_id=${ENGCfg.pid}&start_date=${ENGCfg.sd}&end_date=${ENGCfg.ed}&media=${ENGCfg.media}&eng_type=${encodeURIComponent(ENGCfg.engType)}&include_views=1`;
    const res  = await fetch(`/mk/api/sentiment/interaction-totals?${q}`);
    const data = await res.json();
    if (data.error) throw new Error(data.error);

    const engNames = { all:'All Interactions', likes:'Likes', shares:'Shares / Retweets', comments:'Comments', views:'Views / Plays' };
    const srcEl = document.getElementById('engSourceLabel');
    if (srcEl) srcEl.textContent = `Sample Top Posts · ${engNames[data.eng_type || ENGCfg.engType] || 'All Interactions'}`;

    const platMap = {};
    (data.platforms || []).forEach(p => { platMap[p.media] = p.count; });

    ENGData.platforms = PLAT_ORDER.map(key => ({
      key,
      label: PLAT_META[key]?.label || key,
      count: platMap[key] || 0,
      color: PLAT_META[key]?.color || '#038047',
    }));

    ENGData.grandTotal = ENGData.platforms.reduce((s,p)=>s+p.count, 0);
    ENGData.trend      = data.trend_by_platform || [];

    renderStatCards();
    renderBarChart();
    renderPieChart();
    renderPlatList();
    renderTrendChart();
    renderMassSocialCharts();
  } catch(err) {
    console.error('loadEngagement error:', err);
    ['skBar','skPie','skTrend','skMass','skSocial'].forEach(hideSk);
  }
}

/* ══════════════════════════════════════════════════════
   RENDER — STAT CARDS
══════════════════════════════════════════════════════ */
function renderStatCards() {
  const total = ENGData.grandTotal;

  // Grand total banner
  document.getElementById('engGrandTotal').textContent = numFmt(total);
  document.getElementById('engGrandBadge').textContent = `${PLAT_ORDER.length} Platforms`;

  ENGData.platforms.forEach(p => {
    const meta = PLAT_META[p.key];
    if (!meta) return;
    const el = document.getElementById(meta.statId);
    if (!el) return;
    el.querySelector('.eng-stat-value').textContent = numFmt(p.count);
    const pctEl = document.getElementById(meta.statId + 'Pct');
    if (pctEl) pctEl.textContent = total > 0 ? ((p.count/total)*100).toFixed(1)+'%' : '0%';
  });
}

/* ══════════════════════════════════════════════════════
   RENDER — BAR CHART
══════════════════════════════════════════════════════ */
function renderBarChart() {
  hideSk('skBar');
  if (!ENGData.platforms.length || ENGData.grandTotal === 0) {
    document.getElementById('chBar').innerHTML = emptyHtml('Tidak ada data engagement');
    return;
  }

  const chart = ENGCharts.make('chBar');
  if (!chart) return;

  const labels = ENGData.platforms.map(p => p.label);
  const values = ENGData.platforms.map(p => p.count);
  const colors = ENGData.platforms.map(p => p.color);

  chart.setOption({
    animation: true, animationDuration: 900, animationEasing: 'elasticOut',
    backgroundColor: '#fff',
    tooltip: {
      ...EC_TIP, trigger: 'axis',
      axisPointer: { type:'shadow', shadowStyle:{ color:'rgba(3,128,71,.06)' } },
      formatter: params => {
        const p = params[0];
        const pct = ENGData.grandTotal > 0 ? ((p.value/ENGData.grandTotal)*100).toFixed(1) : 0;
        return `<div style="font-weight:700;font-size:13px;margin-bottom:6px;">${p.name}</div>
                <div style="display:flex;justify-content:space-between;gap:20px;">
                  <span style="color:#94a3b8;">Interactions</span><span style="font-weight:700;">${numFmt(p.value)}</span>
                </div>
                <div style="display:flex;justify-content:space-between;gap:20px;margin-top:3px;">
                  <span style="color:#94a3b8;">Share</span><span style="font-weight:700;color:#34d399;">${pct}%</span>
                </div>`;
      }
    },
    grid: { top:24, right:16, bottom:20, left:12, containLabel:true },
    xAxis: {
      type: 'category', data: labels,
      axisLine: { show:false }, axisTick: { show:false },
      axisLabel: { fontFamily:"'Poppins',sans-serif", fontSize:11, fontWeight:'600', color:'#374151',
        rotate: labels.some(l=>l.length>8) ? 15 : 0, interval:0 }
    },
    yAxis: {
      type: 'value', axisLine:{show:false}, axisTick:{show:false},
      splitLine:{ lineStyle:{color:'#f1f5f9',type:'dashed'} },
      axisLabel:{ fontFamily:"'Poppins',sans-serif", fontSize:11, color:'#94a3b8', formatter:numK }
    },
    series: [{
      type: 'bar', barMaxWidth: 72,
      data: values.map((v, i) => ({
        value: v,
        itemStyle: {
          color: { type:'linear', x:0, y:0, x2:0, y2:1, colorStops:[
            { offset:0, color:colors[i] },
            { offset:1, color:colors[i]+'55' },
          ]},
          borderRadius: [8, 8, 0, 0],
        }
      })),
      label: {
        show: true, position:'top',
        fontFamily:"'Poppins',sans-serif", fontWeight:'700', fontSize:11, color:'#64748b',
        formatter: p => numK(p.value)
      }
    }]
  });

  chart.on('click', params => {
    const platform = ENGData.platforms[params.dataIndex];
    if (platform) highlightPlatform(platform.key);
  });
}

/* ══════════════════════════════════════════════════════
   RENDER — PIE CHART
══════════════════════════════════════════════════════ */
function renderPieChart() {
  hideSk('skPie');
  const total = ENGData.grandTotal;
  if (total === 0) {
    document.getElementById('chPie').innerHTML = emptyHtml('Tidak ada data');
    return;
  }

  const chart = ENGCharts.make('chPie');
  if (!chart) return;

  chart.setOption({
    animation: true, animationDuration: 800, animationEasing: 'cubicOut',
    backgroundColor: 'transparent',
    tooltip: {
      ...EC_TIP, trigger: 'item',
      formatter: p => {
        const pct = total > 0 ? ((p.value/total)*100).toFixed(1) : '0.0';
        return `<div style="font-weight:700;font-size:13px;margin-bottom:5px;">${p.name}</div>
                <div style="display:flex;justify-content:space-between;gap:20px;margin-top:4px;">
                  <span style="color:#94a3b8;">Interactions</span><span style="font-weight:700;">${numFmt(p.value)}</span>
                </div>
                <div style="display:flex;justify-content:space-between;gap:20px;margin-top:3px;">
                  <span style="color:#94a3b8;">Share</span><span style="font-weight:700;color:#34d399;">${pct}%</span>
                </div>`;
      }
    },
    legend: { show:false },
    series: [{
      type: 'pie', radius:['40%','60%'], center:['50%','50%'],
      avoidLabelOverlap: true, minAngle: 3,
      itemStyle: { borderColor:'#fff', borderWidth:3, borderRadius:5 },
      label: {
        show: true, alignTo:'edge', edgeDistance:8, lineHeight:18,
        fontFamily:"'Poppins',sans-serif", fontSize:10, color:'#374151',
        formatter: p => {
          const pc = total > 0 ? (p.value/total*100) : 0;
          if (pc < 2) return '';
          return `{name|${p.name}}\n{pct|${pc.toFixed(1)}%}`;
        },
        rich: {
          name: { fontWeight:'700', fontSize:10, color:'#1a202c', lineHeight:18 },
          pct:  { fontWeight:'700', fontSize:9, color:'#038047', lineHeight:16, backgroundColor:'#edf7f3', borderRadius:4, padding:[1,4] },
        }
      },
      labelLine: { show:true, length:10, length2:14, smooth:.4, lineStyle:{ color:'#c4cdd8', width:1.2 } },
      emphasis: { scale:true, scaleSize:5, itemStyle:{ shadowBlur:10, shadowColor:'rgba(0,0,0,.12)' } },
      data: ENGData.platforms.map(p => ({ name:p.label, value:p.count, itemStyle:{ color:p.color } }))
    }],
    graphic: [
      { type:'text', left:'center', top:'42%', z:100, style:{ text:numK(total), fill:'#0f172a', font:"800 20px 'Poppins',sans-serif", textAlign:'center' } },
      { type:'text', left:'center', top:'51%', z:100, style:{ text:'TOTAL', fill:'#94a3b8', font:"600 9px 'Poppins',sans-serif", textAlign:'center', letterSpacing:2 } },
    ]
  });
}

/* ══════════════════════════════════════════════════════
   RENDER — PLATFORM LIST (right side)
══════════════════════════════════════════════════════ */
function renderPlatList() {
  const el    = document.getElementById('engPlatList');
  const total = ENGData.grandTotal;
  if (!el) return;

  el.innerHTML = ENGData.platforms.map(p => {
    const meta = PLAT_META[p.key];
    const pct  = total > 0 ? ((p.count/total)*100).toFixed(1) : '0.0';
    return `<div class="eng-plat-row">
      <div class="eng-plat-row-left">
        <div class="eng-plat-icon-wrap" style="background:${meta?.bg||'#f1f5f9'};">${meta?.icon||''}</div>
        <div class="eng-plat-name" style="color:${p.color};">${p.label}</div>
      </div>
      <div style="text-align:right;">
        <div class="eng-plat-count" style="color:${p.color};">${numFmt(p.count)}</div>
        <div class="eng-plat-pct">${pct}%</div>
      </div>
    </div>`;
  }).join('');
}

/* ══════════════════════════════════════════════════════
   RENDER — TREND CHART
══════════════════════════════════════════════════════ */
function renderTrendChart() {
  hideSk('skTrend');
  const trendData = ENGData.trend;
  if (!trendData.length) {
    document.getElementById('trendBadge').textContent = 'No Data';
    document.getElementById('chTrend').innerHTML = emptyHtml('Data trend tidak tersedia');
    return;
  }

  // Get dates from first platform with data
  const firstPlt = trendData.find(p => p.data?.length) || trendData[0];
  const dates = (firstPlt?.data || []).map(d => d.date);

  const fmtB = d => { const dt=new Date(d+'T00:00:00'); return `${dt.getDate()} ${dt.toLocaleString('id-ID',{month:'short'})}`; };
  if (dates.length > 0) {
    document.getElementById('trendBadge').textContent = `${fmtB(dates[0])} – ${fmtB(dates[dates.length-1])}`;
  }

  const xLabels = dates.map(d => { const dt=new Date(d+'T00:00:00'); return `${dt.getDate()}.${dt.toLocaleString('id-ID',{month:'short'})}`; });

  // Render legend
  const legendEl = document.getElementById('trendLegend');
  if (legendEl) {
    legendEl.innerHTML = trendData.map(p =>
      `<div class="eng-legend-item"><span class="eng-legend-dot" style="background:${p.color};"></span>${p.label}</div>`
    ).join('');
  }

  const chart = ENGCharts.make('chTrend');
  if (!chart) return;

  const series = trendData.map(p => ({
    name: p.label,
    type: 'line',
    data: (p.data || []).map(d => d.count),
    smooth: .4,
    symbol: 'circle',
    symbolSize: dates.length <= 30 ? 5 : 0,
    showSymbol: dates.length <= 30,
    itemStyle: { color:p.color, borderColor:'#fff', borderWidth:2 },
    lineStyle: { color:p.color, width:2.5 },
    areaStyle: { color:{ type:'linear', x:0, y:0, x2:0, y2:1, colorStops:[
      { offset:0, color:p.color+'22' }, { offset:1, color:p.color+'02' }
    ]}},
    emphasis: { focus:'series', lineStyle:{ width:3.5 } },
  }));

  chart.setOption({
    animation: true, animationDuration:900, animationEasing:'cubicInOut',
    backgroundColor: '#fff',
    tooltip: {
      ...EC_TIP, trigger:'axis',
      axisPointer: { type:'line', lineStyle:{ color:'#e2e8f0', type:'dashed', width:1.5 } },
      formatter: params => {
        const di   = params[0]?.dataIndex ?? 0;
        const date = dates[di] || '';
        const fullDt = date ? new Date(date+'T00:00:00').toLocaleDateString('id-ID',{weekday:'long',day:'numeric',month:'long',year:'numeric'}) : '';
        const tot  = params.reduce((s,p)=>s+(p.value||0), 0);
        const rows = params.map(p =>
          `<div style="display:flex;align-items:center;justify-content:space-between;gap:14px;padding:2px 0;">
            <div style="display:flex;align-items:center;gap:6px;">
              <span style="display:inline-block;width:9px;height:9px;border-radius:50%;background:${p.color};"></span>
              <span style="font-size:12px;color:#94a3b8;">${p.seriesName}</span>
            </div>
            <span style="font-size:12px;font-weight:700;">${numFmt(p.value)}</span>
          </div>`).join('');
        return `<div style="font-weight:700;font-size:13px;margin-bottom:4px;padding-bottom:6px;border-bottom:1px solid rgba(255,255,255,.1);">${fullDt||date}</div>
                ${rows}
                <div style="border-top:1px solid rgba(255,255,255,.1);margin-top:6px;padding-top:6px;display:flex;justify-content:space-between;">
                  <span style="font-size:11px;color:#94a3b8;">Total</span><span style="font-weight:700;">${numFmt(tot)}</span>
                </div>`;
      }
    },
    legend: { show:false },
    grid: { top:28, right:16, bottom:16, left:12, containLabel:true },
    xAxis: {
      type: 'category', data:xLabels, boundaryGap:false,
      axisLine:{ lineStyle:{ color:'#e2e8f0' } }, axisTick:{ show:false },
      axisLabel:{ fontFamily:"'Poppins',sans-serif", fontSize:11, fontWeight:'600', color:'#64748b' }
    },
    yAxis: {
      type: 'value', axisLine:{show:false}, axisTick:{show:false},
      splitLine:{ lineStyle:{ color:'#f1f5f9', type:'solid', width:1 } },
      axisLabel:{ fontFamily:"'Poppins',sans-serif", fontSize:11, color:'#94a3b8', formatter:numK }
    },
    series,
  });
}

/* ══════════════════════════════════════════════════════
   RENDER — MASS vs SOCIAL CHARTS
══════════════════════════════════════════════════════ */
function renderMassSocialCharts() {
  const trendData = ENGData.trend;
  if (!trendData.length) {
    ['skMass','skSocial'].forEach(hideSk);
    return;
  }

  const firstPlt = trendData.find(p => p.data?.length) || trendData[0];
  const dates    = (firstPlt?.data || []).map(d => d.date);

  const massPlt   = trendData.filter(p => p.key === 'doc');
  const socialPlt = trendData.filter(p => p.key !== 'doc');

  renderGroupedBars('chMass', 'skMass', massPlt, dates, 'Mass Media');
  renderGroupedBars('chSocial', 'skSocial', socialPlt, dates, 'Social Media');
}

function renderGroupedBars(domId, skelId, platforms, dates, groupLabel) {
  hideSk(skelId);
  if (!platforms.length) {
    document.getElementById(domId).innerHTML = emptyHtml(`Tidak ada data ${groupLabel}`);
    return;
  }

  // Aggregate totals per platform
  const totals = platforms.map(p => ({
    label: p.label,
    color: p.color,
    total: (p.data || []).reduce((s,d)=>s+d.count, 0),
  })).filter(p => p.total > 0);

  if (!totals.length) {
    document.getElementById(domId).innerHTML = emptyHtml(`Tidak ada data ${groupLabel}`);
    return;
  }

  const chart = ENGCharts.make(domId);
  if (!chart) return;

  chart.setOption({
    animation: true, animationDuration:900, animationEasing:'elasticOut',
    backgroundColor: '#fff',
    tooltip: {
      ...EC_TIP, trigger:'axis',
      axisPointer: { type:'shadow', shadowStyle:{ color:'rgba(3,128,71,.06)' } },
      formatter: params => {
        const p   = params[0];
        const tot = totals.reduce((s,t)=>s+t.total,0);
        const pct = tot > 0 ? ((p.value/tot)*100).toFixed(1) : 0;
        return `<div style="font-weight:700;font-size:13px;margin-bottom:6px;">${p.name}</div>
                <div style="display:flex;justify-content:space-between;gap:20px;">
                  <span style="color:#94a3b8;">Interactions</span><span style="font-weight:700;">${numFmt(p.value)}</span>
                </div>
                <div style="display:flex;justify-content:space-between;gap:20px;margin-top:3px;">
                  <span style="color:#94a3b8;">Share</span><span style="font-weight:700;color:#34d399;">${pct}%</span>
                </div>`;
      }
    },
    grid: { top:24, right:16, bottom:16, left:12, containLabel:true },
    xAxis: {
      type: 'category', data: totals.map(p=>p.label),
      axisLine:{show:false}, axisTick:{show:false},
      axisLabel:{ fontFamily:"'Poppins',sans-serif", fontSize:11, fontWeight:'600', color:'#64748b',
        interval:0, formatter: v => v.length>12 ? v.slice(0,11)+'…' : v }
    },
    yAxis: {
      type: 'value', axisLine:{show:false}, axisTick:{show:false},
      splitLine:{ lineStyle:{ color:'#f1f5f9', type:'dashed' } },
      axisLabel:{ fontFamily:"'Poppins',sans-serif", fontSize:11, color:'#94a3b8', formatter:numK }
    },
    series: [{
      type: 'bar', barMaxWidth:64,
      data: totals.map(p => ({
        value: p.total,
        itemStyle: {
          color: { type:'linear', x:0, y:0, x2:0, y2:1, colorStops:[
            { offset:0, color:p.color },
            { offset:1, color:p.color+'55' },
          ]},
          borderRadius: [8,8,0,0],
        }
      })),
      label: {
        show:true, position:'top',
        fontFamily:"'Poppins',sans-serif", fontWeight:'700', fontSize:11, color:'#64748b',
        formatter: p => numK(p.value)
      }
    }]
  });
}

/* ══════════════════════════════════════════════════════
   HIGHLIGHT PLATFORM
══════════════════════════════════════════════════════ */
function highlightPlatform(key) {
  document.querySelectorAll('.eng-stat-card').forEach(c => c.style.opacity='0.5');
  const meta = PLAT_META[key];
  if (meta) {
    const el = document.getElementById(meta.statId);
    if (el) { el.style.opacity='1'; el.style.transform='translateY(-4px)'; el.style.boxShadow='var(--shadow-xl)'; }
  }
  setTimeout(() => {
    document.querySelectorAll('.eng-stat-card').forEach(c => { c.style.opacity='1'; c.style.transform=''; c.style.boxShadow=''; });
  }, 2000);
}

/* ══════════════════════════════════════════════════════
   CSV EXPORT
══════════════════════════════════════════════════════ */
const ENGCsv = {
  _copy(text) {
    navigator.clipboard?.writeText(text).catch(()=>{
      const ta=document.createElement('textarea'); ta.value=text;
      ta.style.cssText='position:fixed;opacity:0;'; document.body.appendChild(ta);
      ta.select(); document.execCommand('copy'); document.body.removeChild(ta);
    });
    alert('CSV data tersalin ke clipboard!');
  },
  copyBar() {
    const tot = ENGData.grandTotal;
    const lines = ['platform;count;percentage'];
    ENGData.platforms.forEach(p => {
      lines.push(`${p.label};${p.count};${tot>0?(p.count/tot*100).toFixed(1):0}`);
    });
    lines.push(`Total;${tot};100`);
    this._copy(lines.join('\n'));
  },
  copyTrend() {
    const trendData = ENGData.trend;
    if (!trendData.length) return;
    const dates   = (trendData[0]?.data || []).map(d => d.date);
    const headers = ['date', ...trendData.map(p=>p.label)].join(';');
    const rows    = dates.map((date, i) => {
      const vals = trendData.map(p => (p.data?.[i]?.count || 0));
      return [date, ...vals].join(';');
    });
    this._copy([headers,...rows].join('\n'));
  }
};

/* ══════════════════════════════════════════════════════
   PAGE CONTROLLER
══════════════════════════════════════════════════════ */
const ENGPage = {
  reload() {
    ENGCharts.disposeAll();
    ENGData.platforms = [];
    ENGData.trend     = [];
    ENGData.grandTotal = 0;
    loadEngagement();
  },
  init() {
    loadEngagement();
  }
};

document.addEventListener('DOMContentLoaded', () => ENGPage.init());
</script>
@endsection