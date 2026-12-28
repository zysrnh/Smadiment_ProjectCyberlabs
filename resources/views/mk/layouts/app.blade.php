<!doctype html>
<html lang="id">

<head>
    <title>@yield('title', 'SMADIMENT - Analytics Platform')</title>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=0, minimal-ui" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/images/favicon.svg') }}?v=3" />

 
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet" />

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/regular/style.css" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.19.0/dist/tabler-icons.min.css" />
    <link rel="stylesheet" href="/assets/css/style.css" id="main-style-link" />
    <link rel="stylesheet" href="/assets/css/style-preset.css" />
    <link rel="stylesheet" href="/assets/css/custom-theme.css" />

    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

    <style>
        #gdpTriggerLabel {
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
            max-width: 150px; display: inline-block; vertical-align: middle; font-size: 12px;
        }
        /* Date picker modal - smooth fade + slide */
        .gdp-modal {
            display: flex !important;
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.22s ease;
        }
        .gdp-modal.show {
            opacity: 1;
            pointer-events: auto;
        }
        .gdp-modal .gdp-container {
            transform: translateY(16px) scale(0.97);
            transition: transform 0.22s cubic-bezier(0.34, 1.2, 0.64, 1);
        }
        .gdp-modal.show .gdp-container {
            transform: translateY(0) scale(1);
        }

        /* Breadcrumb - lebih tebal dan keliatan */
        #autoBreadcrumb .breadcrumb-item a {
            font-weight: 600;
            font-size: 13.5px;
            color: #475569;
            text-decoration: none;
            cursor: pointer;
        }
        #autoBreadcrumb .breadcrumb-item a:hover { color: #038047; }
        #autoBreadcrumb .breadcrumb-item.active {
            font-weight: 700;
            font-size: 13.5px;
            color: #1e293b;
        }
        #autoBreadcrumb .breadcrumb-item + .breadcrumb-item::before {
            font-weight: 600;
            color: #94a3b8;
        }

        /* Breadcrumb dropdown - smooth animation */
        .bc-dropdown-menu {
            position: absolute; top: calc(100% + 6px); left: 0;
            min-width: 190px; background: #fff;
            border: 1px solid #e2e8f0; border-radius: 12px;
            box-shadow: 0 12px 32px rgba(0,0,0,0.12);
            z-index: 9999; padding: 6px;
            /* animasi */
            opacity: 0;
            transform: translateY(-6px) scale(0.97);
            pointer-events: none;
            transition: opacity 0.18s ease, transform 0.18s ease;
        }
        .bc-dropdown-menu.show {
            opacity: 1;
            transform: translateY(0) scale(1);
            pointer-events: auto;
        }
        .bc-dropdown-menu a, .bc-dropdown-menu span.bc-dd-item {
            display: block; padding: 7px 12px; border-radius: 7px;
            font-size: 13px; color: #1e293b; text-decoration: none; cursor: pointer;
            transition: background 0.15s;
        }
        .bc-dropdown-menu a:hover, .bc-dropdown-menu span.bc-dd-item:hover { background: #f1f5f9; color: #038047; }
        .bc-dropdown-menu .bc-dd-active { background: #038047 !important; color: #fff !important; border-radius: 7px; }
        .bc-dropdown-menu .bc-dd-label {
            font-size: 10px; font-weight: 700; color: #94a3b8;
            text-transform: uppercase; letter-spacing: 1px;
            padding: 6px 12px 3px; display: block;
        }
        .breadcrumb-item.bc-has-dropdown { position: relative; }
        .breadcrumb-item.bc-has-dropdown > a,
        .breadcrumb-item.bc-has-dropdown > span {
            cursor: pointer;
        }

        /* Responsive & horizontal overflow protection across all dashboard pages
           Use overflow-x: clip (NOT hidden) so CSS never auto-converts overflow-y to auto
           and never creates a duplicate inner vertical scrollbar inside .pc-container or body */
        html {
            overflow-x: clip;
            color-scheme: light;
        }
        /* Clean slim scrollbar for light theme (hides bulky dark Chrome track and arrows) */
        ::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }
        ::-webkit-scrollbar-button {
            display: none;
            width: 0;
            height: 0;
        }
        ::-webkit-scrollbar-track {
            background: transparent;
        }
        ::-webkit-scrollbar-thumb {
            background: rgba(148, 163, 184, 0.55);
            border-radius: 999px;
        }
        ::-webkit-scrollbar-thumb:hover {
            background: rgba(100, 116, 139, 0.8);
        }
        @supports not selector(::-webkit-scrollbar) {
            html, * {
                scrollbar-width: thin;
                scrollbar-color: rgba(148, 163, 184, 0.55) transparent;
            }
        }
        body {
            overflow-x: clip;
            overflow-y: visible;
            max-width: 100%;
        }
        .pc-container, .pc-content {
            min-width: 0;
            max-width: 100%;
            box-sizing: border-box;
        }
        .pc-container {
            overflow-x: clip;
            overflow-y: visible !important;
        }
        .pc-content .card,
        .pc-content .card-body,
        .pc-content .card-header {
            min-width: 0;
            max-width: 100%;
        }
        .pc-content .card:has([_echarts_instance_]) {
            overflow: hidden;
        }
        @media (max-width: 1024.98px) {
            .pc-sidebar:not(.mob-sidebar-active) {
                left: -264px !important;
            }
            .pc-header {
                left: 0 !important;
                width: 100% !important;
            }
            .page-header {
                left: 0 !important;
            }
            .pc-container, .pc-footer {
                margin-left: 0 !important;
                width: 100% !important;
            }
            .pc-container .pc-content {
                padding-left: 20px !important;
                padding-right: 20px !important;
            }
        }
        @media (max-width: 767.98px) {
            .pc-container {
                top: 74px !important;
            }
            .pc-container .pc-content {
                padding: 12px 12px 24px !important;
            }
            .page-header {
                margin-bottom: 14px !important;
                min-height: auto !important;
            }
            .page-header-title h2, #autoPageTitle {
                font-size: 1.25rem !important;
            }
            .page-header .breadcrumb {
                flex-wrap: wrap !important;
                row-gap: 4px;
                font-size: 11.5px !important;
            }
            .pc-content .card {
                overflow-x: clip;
            }
            .pc-content .card-header {
                flex-wrap: wrap !important;
                gap: 8px !important;
                padding: 12px 14px !important;
            }
            .pc-content .card-body {
                padding: 14px !important;
            }
            .pc-content .badge {
                max-width: 100%;
                white-space: normal !important;
                word-break: break-word;
                text-align: left;
            }
            .pc-content [style*="grid-template-columns"] {
                grid-template-columns: 1fr !important;
            }
            .pc-footer {
                margin-top: 24px !important;
                padding: 16px 0 !important;
            }
            .pc-footer .footer-wrapper {
                flex-direction: column !important;
                gap: 8px !important;
                text-align: center !important;
                padding-left: 12px !important;
                padding-right: 12px !important;
            }
            .pc-footer .footer-links {
                gap: 16px !important;
                justify-content: center !important;
                flex-wrap: wrap !important;
            }
        }
    </style>

    @yield('styles')
</head>

<body data-pc-preset="preset-1" data-pc-sidebar-caption="true" data-pc-direction="ltr" data-pc-theme="light">

    <div class="loader-bg"><div class="loader-track"><div class="loader-fill"></div></div></div>

    @include('mk.layouts.partials.sidebar')
    @include('mk.layouts.partials.header')

    <div class="pc-container">
        <div class="pc-content">

            <div class="page-header" style="margin-bottom: 24px;">
                <div class="page-block">
                    <div class="row align-items-center">
                        <div class="col-md-12">
                            <ul class="breadcrumb" id="autoBreadcrumb"></ul>
                        </div>
                        <div class="col-md-12">
                            <div class="page-header-title">
                                <h2 class="mb-0" id="autoPageTitle">@yield('page-title', '')</h2>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            @if(session('date_out_of_range_warning'))
            <div id="mkDateRangeAlert" style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 14px;margin-bottom:16px;background:#FEF2F2;border:1px solid #FECACA;border-radius:6px;color:#B91C1C;font-size:12.5px;font-weight:600;">
                <span><i class="ph ph-warning-circle" style="margin-right:6px;"></i>{{ session('date_out_of_range_warning') }}</span>
                <button type="button" onclick="this.parentElement.remove()" style="background:none;border:none;color:#B91C1C;font-size:16px;cursor:pointer;line-height:1;" aria-label="Tutup">&times;</button>
            </div>
            @endif

            @yield('content')

            @include('mk.layouts.partials.footer')
        </div>
    </div>

    {{-- -
    @include('mk.layouts.partials.customizer')
 --}}
    <script src="/assets/js/plugins/popper.min.js"></script>
    <script src="/assets/js/plugins/simplebar.min.js"></script>
    <script src="/assets/js/plugins/bootstrap.min.js"></script>
    <script src="/assets/js/script.js"></script>
    <script src="/assets/js/theme.js?v=2"></script>

    <script>
        layout_change('light');
        change_box_container('false');
        layout_caption_change('true');
        layout_rtl_change('false');
        preset_change('preset-1');
        layout_theme_sidebar_change('false');
    </script>

    {{-- Re-apply sidebar active state after script.js wipes pc-trigger --}}
    <script>
    (function(){
        var activeItem = document.querySelector('.pc-navbar > li.pc-hasmenu > .pc-submenu .pc-item.active');
        if (activeItem) {
            var parent = activeItem.closest('li.pc-hasmenu');
            if (parent) {
                parent.classList.add('pc-trigger');
                parent.classList.add('active');
                var sub = parent.querySelector('.pc-submenu');
                if (sub) sub.style.display = 'block';
            }
        }
    })();
    </script>

    <script>
    (function () {
        // ── ROUTE MAP: { match, group, section, page }
        // group   = label sidebar section (Project / Main / News / Social Media)
        // section = sub-group jika ada (Statistic / X (Twitter) / dll), null jika tidak ada
        // page    = nama halaman aktif
        const ROUTE_MAP = [
            // Main
            { match: /\/dashboard$/,              group: 'Main', section: null,           page: 'Dashboard' },
            { match: /\/data-overview$/,           group: 'Main', section: null,           page: 'Data Overview' },
            { match: /\/media-statistic$/,         group: 'Main', section: 'Statistic',    page: 'Media' },
            { match: /\/sentiment$/,               group: 'Main', section: 'Statistic',    page: 'Sentiment' },
            { match: /\/net-sentiment-score$/,     group: 'Main', section: 'Statistic',    page: 'Net Sentiment Score' },
            { match: /\/compare/,                  group: 'Main', section: null,           page: 'Compare Projects' },
            { match: /\/mk\/topic-map$/,           group: 'Main', section: null,           page: 'Word Cloud' },
            { match: /\/x\/geographic$/,           group: 'Main', section: null,           page: 'Location Map' },
            { match: /\/all-ai-analysis$/,         group: 'Main', section: null,           page: 'AI Analysis' },
            { match: /\/trending-topic$/,          group: 'Project', section: 'Hot Topic', page: 'Trending Topics' },
            { match: /\/search-topic$/,            group: 'Project', section: 'Hot Topic', page: 'Search Topic' },
            { match: /\/x\/post-with-location$/,   group: 'Main', section: null,           page: 'Posts with Location' },
            // News
            { match: /\/news\/word-cloud$/,        group: 'News', section: null,           page: 'Word Cloud' },
            { match: /\/news\/top-publishers$/,    group: 'News', section: null,           page: 'Top Publishers' },
            { match: /\/news\/timeline$/,          group: 'News', section: null,           page: 'Mention' },
            { match: /\/news\/topic-map$/,         group: 'News', section: null,           page: 'Topic Map' },
            { match: /\/news\/ai-analysis$/,       group: 'News', section: null,           page: 'AI Analysis' },
            // Social Media → X
            { match: /\/x\/overview$/,             group: 'Social Media', section: 'X (Twitter)', page: 'Overview' },
            { match: /\/x\/trending-topics$/,      group: 'Social Media', section: 'X (Twitter)', page: 'Top Hashtags' },
            { match: /\/x\/most-status$/,          group: 'Social Media', section: 'X (Twitter)', page: 'Most Viewed Posts' },
            { match: /\/x\/most-retweets$/,        group: 'Social Media', section: 'X (Twitter)', page: 'Most Retweets' },
            { match: /\/x\/most-engagement$/,      group: 'Social Media', section: 'X (Twitter)', page: 'Most Engagement' },
            { match: /\/x\/authors/,               group: 'Social Media', section: 'X (Twitter)', page: 'Author Profiles' },
            { match: /\/x\/trending-word-cloud$/,  group: 'Social Media', section: 'X (Twitter)', page: 'Word Cloud' },
            { match: /\/x\/shared-urls$/,          group: 'Social Media', section: 'X (Twitter)', page: 'Shared URLs' },
            { match: /\/x\/most-active-users$/,    group: 'Social Media', section: 'X (Twitter)', page: 'Most Active Users' },
            { match: /\/x\/top-influencers$/,      group: 'Social Media', section: 'X (Twitter)', page: 'Top Influencers' },
            { match: /\/x\/emotion-analysis$/,     group: 'Social Media', section: 'X (Twitter)', page: 'Emotion Analysis' },
            { match: /\/x\/ai-analysis$/,          group: 'Social Media', section: 'X (Twitter)', page: 'AI Analysis' },
            // Facebook
            { match: /\/facebook\/overview$/,           group: 'Social Media', section: 'Facebook', page: 'Overview' },
            { match: /\/facebook\/trending-topics$/,    group: 'Social Media', section: 'Facebook', page: 'Top Hashtags' },
            { match: /\/facebook\/trending-word-cloud$/,group: 'Social Media', section: 'Facebook', page: 'Word Cloud' },
            { match: /\/facebook\/most-engagement$/,    group: 'Social Media', section: 'Facebook', page: 'Most Engagement' },
            { match: /\/facebook\/emotion-analysis$/,   group: 'Social Media', section: 'Facebook', page: 'Emotion Analysis' },
            { match: /\/facebook\/ai-analysis$/,        group: 'Social Media', section: 'Facebook', page: 'AI Analysis' },
            // Instagram
            { match: /\/instagram\/overview$/,           group: 'Social Media', section: 'Instagram', page: 'Overview' },
            { match: /\/instagram\/trending-topics$/,    group: 'Social Media', section: 'Instagram', page: 'Top Hashtags' },
            { match: /\/instagram\/trending-word-cloud$/,group: 'Social Media', section: 'Instagram', page: 'Word Cloud' },
            { match: /\/instagram\/most-engagement$/,    group: 'Social Media', section: 'Instagram', page: 'Most Engagement' },
            { match: /\/instagram\/emotion-analysis$/,   group: 'Social Media', section: 'Instagram', page: 'Emotion Analysis' },
            { match: /\/instagram\/ai-analysis$/,        group: 'Social Media', section: 'Instagram', page: 'AI Analysis' },
            // YouTube
            { match: /\/youtube\/overview$/,            group: 'Social Media', section: 'YouTube', page: 'Overview' },
            { match: /\/youtube\/trending-topics$/,     group: 'Social Media', section: 'YouTube', page: 'Top Hashtags' },
            { match: /\/youtube\/trending-word-cloud$/, group: 'Social Media', section: 'YouTube', page: 'Word Cloud' },
            { match: /\/youtube\/most-engagement$/,     group: 'Social Media', section: 'YouTube', page: 'Most Engagement' },
            { match: /\/youtube\/emotion-analysis$/,    group: 'Social Media', section: 'YouTube', page: 'Emotion Analysis' },
            { match: /\/youtube\/ai-analysis$/,         group: 'Social Media', section: 'YouTube', page: 'AI Analysis' },
            // TikTok
            { match: /\/tiktok\/overview$/,            group: 'Social Media', section: 'TikTok', page: 'Overview' },
            { match: /\/tiktok\/trending-topics$/,     group: 'Social Media', section: 'TikTok', page: 'Top Hashtags' },
            { match: /\/tiktok\/trending-word-cloud$/, group: 'Social Media', section: 'TikTok', page: 'Word Cloud' },
            { match: /\/tiktok\/most-engagement$/,     group: 'Social Media', section: 'TikTok', page: 'Most Engagement' },
            { match: /\/tiktok\/emotion-analysis$/,    group: 'Social Media', section: 'TikTok', page: 'Emotion Analysis' },
            { match: /\/tiktok\/ai-analysis$/,         group: 'Social Media', section: 'TikTok', page: 'AI Analysis' },
        ];

        // ── Sub-pages per group/section untuk dropdown
        const GROUP_PAGES = {
            'Main': [
                { label: 'Dashboard',        path: '/mk/dashboard' },
                { label: 'Data Overview',    path: '/mk/data-overview' },
                { label: 'Statistic',        path: '/mk/media-statistic' },
                { label: 'Compare Projects', path: '/mk/compare-projects' },
                { label: 'Word Cloud',       path: '/mk/topic-map' },
                { label: 'Location Map',     path: '/mk/x/geographic' },
                { label: 'AI Analysis',      path: '/mk/all-ai-analysis' },
                { label: 'Posts with Location', path: '/mk/x/post-with-location' },
            ],
            'Project': [
                { label: 'Trending Topics', path: '/mk/trending-topic' },
                { label: 'Search Topic',    path: '/mk/search-topic' },
            ],
            'News': [
                { label: 'Word Cloud',     path: '/mk/news/word-cloud' },
                { label: 'Top Publishers', path: '/mk/news/top-publishers' },
                { label: 'Mention',        path: '/mk/news/timeline' },
                { label: 'Topic Map',      path: '/mk/news/topic-map' },
                { label: 'AI Analysis',    path: '/mk/news/ai-analysis' },
            ],
            'Social Media': [
                { label: 'X (Twitter)', path: '/mk/x/overview' },
                { label: 'Facebook',    path: '/mk/facebook/overview' },
                { label: 'Instagram',   path: '/mk/instagram/overview' },
                { label: 'YouTube',     path: '/mk/youtube/overview' },
                { label: 'TikTok',      path: '/mk/tiktok/overview' },
            ],
        };

        const SECTION_PAGES = {
            'Statistic': [
                { label: 'Media',              path: '/mk/media-statistic' },
                { label: 'Sentiment',          path: '/mk/sentiment' },
                { label: 'Net Sentiment Score',path: '/mk/net-sentiment-score' },
            ],
            'X (Twitter)': [
                { label: 'Overview',          path: '/mk/x/overview' },
                { label: 'Top Hashtags',      path: '/mk/x/trending-topics' },
                { label: 'Most Viewed Posts', path: '/mk/x/most-status' },
                { label: 'Most Retweets',     path: '/mk/x/most-retweets' },
                { label: 'Most Engagement',   path: '/mk/x/most-engagement' },
                { label: 'Author Profiles',   path: '/mk/x/authors/demographics' },
                { label: 'Word Cloud',        path: '/mk/x/trending-word-cloud' },
                { label: 'Shared URLs',       path: '/mk/x/shared-urls' },
                { label: 'Most Active Users', path: '/mk/x/most-active-users' },
                { label: 'Top Influencers',   path: '/mk/x/top-influencers' },
                { label: 'Emotion Analysis',  path: '/mk/x/emotion-analysis' },
                { label: 'AI Analysis',       path: '/mk/x/ai-analysis' },
            ],
            'Facebook': [
                { label: 'Overview',         path: '/mk/facebook/overview' },
                { label: 'Top Hashtags',     path: '/mk/facebook/trending-topics' },
                { label: 'Word Cloud',       path: '/mk/facebook/trending-word-cloud' },
                { label: 'Most Engagement',  path: '/mk/facebook/most-engagement' },
                { label: 'Emotion Analysis', path: '/mk/facebook/emotion-analysis' },
                { label: 'AI Analysis',      path: '/mk/facebook/ai-analysis' },
            ],
            'Instagram': [
                { label: 'Overview',         path: '/mk/instagram/overview' },
                { label: 'Top Hashtags',     path: '/mk/instagram/trending-topics' },
                { label: 'Word Cloud',       path: '/mk/instagram/trending-word-cloud' },
                { label: 'Most Engagement',  path: '/mk/instagram/most-engagement' },
                { label: 'Emotion Analysis', path: '/mk/instagram/emotion-analysis' },
                { label: 'AI Analysis',      path: '/mk/instagram/ai-analysis' },
            ],
            'YouTube': [
                { label: 'Overview',         path: '/mk/youtube/overview' },
                { label: 'Top Hashtags',     path: '/mk/youtube/trending-topics' },
                { label: 'Word Cloud',       path: '/mk/youtube/trending-word-cloud' },
                { label: 'Most Engagement',  path: '/mk/youtube/most-engagement' },
                { label: 'Emotion Analysis', path: '/mk/youtube/emotion-analysis' },
                { label: 'AI Analysis',      path: '/mk/youtube/ai-analysis' },
            ],
            'TikTok': [
                { label: 'Overview',         path: '/mk/tiktok/overview' },
                { label: 'Top Hashtags',     path: '/mk/tiktok/trending-topics' },
                { label: 'Word Cloud',       path: '/mk/tiktok/trending-word-cloud' },
                { label: 'Most Engagement',  path: '/mk/tiktok/most-engagement' },
                { label: 'Emotion Analysis', path: '/mk/tiktok/emotion-analysis' },
                { label: 'AI Analysis',      path: '/mk/tiktok/ai-analysis' },
            ],
        };

        const path   = window.location.pathname;
        const params = new URLSearchParams(window.location.search);
        
        // Ensure dates are in the query string for breadcrumb links
        if (!params.get('start_date') && sessionStorage.getItem('smadiment_start_date')) {
            params.set('start_date', sessionStorage.getItem('smadiment_start_date'));
        }
        if (!params.get('end_date') && sessionStorage.getItem('smadiment_end_date')) {
            params.set('end_date', sessionStorage.getItem('smadiment_end_date'));
        }
        const qs     = params.toString() ? '?' + params.toString() : '';
        const route  = ROUTE_MAP.find(r => r.match.test(path));
        if (!route) return;

        function makeDropdown(id, items, currentPath) {
            let html = `<div class="bc-dropdown-menu" id="${id}">`;
            items.forEach(item => {
                const isActive = currentPath.startsWith(item.path);
                html += `<a href="${item.path}${qs}" class="${isActive ? 'bc-dd-active' : ''}">${item.label}</a>`;
            });
            html += `</div>`;
            return html;
        }

        function toggleDropdown(btnId, menuId) {
            // close others
            document.querySelectorAll('.bc-dropdown-menu.show').forEach(m => {
                if (m.id !== menuId) m.classList.remove('show');
            });
            const menu = document.getElementById(menuId);
            if (menu) menu.classList.toggle('show');
        }

        document.addEventListener('click', function(e) {
            if (!e.target.closest('.bc-has-dropdown')) {
                document.querySelectorAll('.bc-dropdown-menu.show').forEach(m => m.classList.remove('show'));
            }
        });

        // ── Build breadcrumb HTML
        const bc = document.getElementById('autoBreadcrumb');
        if (!bc) return;

        // Get project name & items dari sidebar (lebih reliable pakai data-* atau text langsung)
        const projectTrigger = document.querySelector('.pc-navbar .pc-hasmenu');
        const projectName = projectTrigger
            ? projectTrigger.querySelector('.pc-mtext').textContent.trim()
            : 'Project';

        // Kumpulkan project list dari submenu sidebar
        const projectItems = [];
        if (projectTrigger) {
            projectTrigger.querySelectorAll('.pc-submenu .pc-item .pc-link').forEach(a => {
                projectItems.push({
                    label: a.textContent.trim(),
                    onclick: a.getAttribute('onclick') || ''
                });
            });
        }

        let projectDropdownHtml = `<div class="bc-dropdown-menu" id="bcDdProject">`;
        if (projectItems.length) {
            projectItems.forEach(item => {
                const isActive = item.label === projectName;
                projectDropdownHtml += `<span class="bc-dd-item ${isActive ? 'bc-dd-active' : ''}" onclick="${item.onclick}; document.querySelectorAll('.bc-dropdown-menu').forEach(m=>m.classList.remove('show'))">${item.label}</span>`;
            });
        } else {
            projectDropdownHtml += `<span style="padding:8px 12px;color:#94a3b8;font-size:12px;display:block">No projects</span>`;
        }
        projectDropdownHtml += `</div>`;

        // Segment: Monitoring (static, link ke dashboard)
        const monitoringHtml = `<li class="breadcrumb-item"><a href="/mk/dashboard${qs}">Monitoring</a></li>`;

        // Segment: Group (Main / News / Social Media) dengan dropdown
        const groupPages = GROUP_PAGES[route.group] || [];
        const groupDropdown = makeDropdown('bcDdGroup', groupPages, path);

        // Segment: Section (Statistic / X (Twitter) / dll) — hanya jika ada
        let sectionHtml = '';
        if (route.section) {
            const sectionPages = SECTION_PAGES[route.section] || [];
            const sectionDropdown = makeDropdown('bcDdSection', sectionPages, path);
            sectionHtml = `
                <li class="breadcrumb-item bc-has-dropdown">
                    <a onclick="toggleDropdown('bcBtnSection','bcDdSection')">${route.section}</a>
                    ${sectionDropdown}
                </li>`;
        }

        bc.innerHTML = `
            <li class="breadcrumb-item bc-has-dropdown">
                <a onclick="toggleDropdown('bcBtnProject','bcDdProject')">${projectName}</a>
                ${projectDropdownHtml}
            </li>
            ${monitoringHtml}
            <li class="breadcrumb-item bc-has-dropdown">
                <a onclick="toggleDropdown('bcBtnGroup','bcDdGroup')">${route.group}</a>
                ${groupDropdown}
            </li>
            ${sectionHtml}
            <li class="breadcrumb-item active">${route.page}</li>
        `;

        // Set page title
        const titleEl = document.getElementById('autoPageTitle');
        if (titleEl && !titleEl.textContent.trim()) {
            titleEl.textContent = route.page;
        }

        // expose toggle globally
        window.toggleDropdown = toggleDropdown;
    })();
    </script>

    {{-- Auto-resize all ECharts instances cleanly when containers or mobile viewports resize --}}
    <script>
    (function () {
        if (typeof ResizeObserver === 'undefined') return;
        const observed = new WeakSet();
        const ro = new ResizeObserver(entries => {
            if (typeof echarts === 'undefined') return;
            for (const entry of entries) {
                const target = entry.target;
                const charts = target.matches('[_echarts_instance_]') ? [target] : Array.from(target.querySelectorAll('[_echarts_instance_]'));
                charts.forEach(dom => {
                    try {
                        const inst = echarts.getInstanceByDom(dom);
                        if (inst && !inst.isDisposed() && dom.clientWidth > 0 && dom.clientHeight > 0) {
                            inst.resize({ width: 'auto', height: 'auto' });
                        }
                    } catch (e) {}
                });
            }
        });
        function scanECharts() {
            document.querySelectorAll('[_echarts_instance_]').forEach(dom => {
                const target = dom.parentElement || dom;
                if (!observed.has(target)) {
                    observed.add(target);
                    ro.observe(target);
                }
            });
        }
        const mo = new MutationObserver(scanECharts);
        mo.observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['_echarts_instance_'] });
        window.addEventListener('resize', () => {
            if (typeof echarts === 'undefined') return;
            document.querySelectorAll('[_echarts_instance_]').forEach(dom => {
                try {
                    const inst = echarts.getInstanceByDom(dom);
                    if (inst && !inst.isDisposed()) inst.resize({ width: 'auto', height: 'auto' });
                } catch (e) {}
            });
        });
        document.addEventListener('transitionend', e => {
            if (typeof echarts === 'undefined' || !e.target) return;
            if (e.target.classList?.contains('pc-container') || e.target.classList?.contains('pc-sidebar')) {
                document.querySelectorAll('[_echarts_instance_]').forEach(dom => {
                    try {
                        const inst = echarts.getInstanceByDom(dom);
                        if (inst && !inst.isDisposed()) inst.resize({ width: 'auto', height: 'auto' });
                    } catch (err) {}
                });
            }
        });
        document.addEventListener('DOMContentLoaded', scanECharts);
    })();
    </script>

    {{-- Shared fetch/error/retry helper for slide panels so network/timeout failures never appear as "empty data" --}}
    <script>
    window.MKPanelFetch = (function () {
        function escHtml(s) {
            return String(s == null ? '' : s)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        async function fetchJson(url, opts) {
            const cfg = opts || {};
            const timeoutMs = cfg.timeoutMs || 45000;
            const extSignal = cfg.signal || null;
            if (extSignal && extSignal.aborted) {
                const e = new Error('Request dibatalkan');
                e.isSuperseded = true;
                throw e;
            }

            const ctrl = new AbortController();
            let reason = '';
            const tid = setTimeout(() => { reason = 'timeout'; ctrl.abort(); }, timeoutMs);
            const onExtAbort = () => { reason = 'superseded'; ctrl.abort(); };
            if (extSignal) extSignal.addEventListener('abort', onExtAbort, { once: true });

            try {
                const res = await fetch(url, { signal: ctrl.signal });
                if (!res.ok) {
                    throw new Error('Server mengembalikan HTTP ' + res.status);
                }
                return await res.json();
            } catch (err) {
                if (reason === 'superseded' || (extSignal && extSignal.aborted)) {
                    const e = new Error('Request dibatalkan');
                    e.isSuperseded = true;
                    throw e;
                }
                if (reason === 'timeout' || (err && err.name === 'AbortError')) {
                    throw new Error('Koneksi lambat / server sibuk (timeout ' + Math.round(timeoutMs / 1000) + 's)');
                }
                throw err instanceof Error ? err : new Error(String(err || 'Gagal memuat data'));
            } finally {
                clearTimeout(tid);
                if (extSignal) extSignal.removeEventListener('abort', onExtAbort);
            }
        }

        async function collectTasks(tasks) {
            const settled = await Promise.all(tasks.map(p =>
                Promise.resolve(p).then(
                    items => ({ ok: true, items: Array.isArray(items) ? items : [] }),
                    err => ({ ok: false, err: err })
                )
            ));
            for (const s of settled) {
                if (!s.ok && s.err && s.err.isSuperseded) throw s.err;
            }
            const items = settled.filter(s => s.ok).reduce((acc, s) => acc.concat(s.items), []);
            const failed = settled.filter(s => !s.ok);
            if (!items.length && failed.length) {
                throw failed[0].err || new Error('Gagal memuat mentions');
            }
            return items;
        }

        function errorHtml(err, retryExpr) {
            const msg = escHtml((err && err.message) ? err.message : 'Terjadi kesalahan saat mengambil data.');
            const btn = retryExpr
                ? `<button type="button" onclick="${escHtml(retryExpr)}" style="margin-top:12px;display:inline-flex;align-items:center;gap:6px;padding:7px 16px;background:var(--bs-primary,#038047);color:#fff;border:none;border-radius:6px;font-size:12px;font-weight:700;cursor:pointer;font-family:inherit;"><i class="ph ph-arrows-clockwise" style="font-size:14px;"></i>Coba Lagi</button>`
                : '';
            return `<div style="padding:48px 20px;text-align:center;color:#64748b;font-size:12px;">
                <i class="ph ph-warning-circle" style="font-size:28px;color:#ef4444;display:block;margin-bottom:8px;"></i>
                <div style="font-weight:700;color:#1e293b;margin-bottom:4px;">Gagal memuat mentions</div>
                <div style="color:#64748b;font-size:11.5px;">${msg}</div>
                ${btn}
            </div>`;
        }

        return { fetchJson: fetchJson, collectTasks: collectTasks, errorHtml: errorHtml };
    })();

    window.MKSourceUrl = (function () {
        function parseObj(v) {
            if (v && typeof v === 'object') return v;
            if (typeof v === 'string' && v.trim()) {
                try { return JSON.parse(v); } catch (e) { return {}; }
            }
            return {};
        }

        function cleanUrl(v) {
            if (typeof v !== 'string') return '';
            const s = v.trim();
            if (!s || s === 'null' || s === 'undefined' || s === '#' || !/^https?:\/\//i.test(s)) return '';
            const low = s.toLowerCase();
            if (low.includes('localhost') || low.includes('127.0.0.1') || low.includes('/mk/api/') ||
                low.includes('ui-avatars.com') || low.includes('news.google.com') ||
                low.includes('tw-mock') || low.includes('fb-mock') || low.includes('yt-mock') ||
                low.includes('mixkit.co') || low.includes('/status/1839') ||
                low.includes('facebook.com/search/top') || /^https?:\/\/t\.co(\/|$)/i.test(s)) {
                return '';
            }
            if (/^https?:\/\/([^\/]*\.)?(pbs\.twimg\.com|scontent[-.][^\/]+|fbcdn\.net|cdninstagram\.com)\//i.test(s)) return '';
            if (/\.(jpe?g|png|webp|gif)(\?|$)/i.test(s) && !/instagram\.com\/(?:[^\/]+\/)?(p|reel|tv)\//i.test(s)) return '';
            if (/^https?:\/\/(www\.|m\.)?(instagram\.com|facebook\.com|fb\.com|tiktok\.com|twitter\.com|x\.com|youtube\.com)\/?$/i.test(s)) return '';
            const igProf = s.match(/^https?:\/\/(?:www\.)?instagram\.com\/([^\/?#]+)/i);
            if (igProf && !/instagram\.com\/(?:[^\/]+\/)?(?:p|reel|tv|explore|stories|accounts)(?:\/|$)/i.test(s)) {
                const seg = igProf[1];
                if (seg.includes('%') || seg.includes(':') || /\s/.test(seg) || seg.length > 30 || !/^[A-Za-z0-9._]{1,30}$/.test(seg)) {
                    return '';
                }
            }
            return s;
        }

        function normalizePlatform(plat, item) {
            const p = String(plat || '').toLowerCase().trim();
            if (p === 'ig' || p === 'instagram') return 'instagram';
            if (p === 'tw' || p === 'twit' || p === 'twitter' || p === 'x') return 'twit';
            if (p === 'fb' || p === 'facebook') return 'fb';
            if (p === 'yt' || p === 'youtube') return 'youtube';
            if (p === 'tiktok' || p === 'tt') return 'tiktok';
            if (p === 'doc' || p === 'news' || p === 'web' || p === 'online') return 'doc';
            if (item) {
                const u = String(item.url || item.link || item.permalink || '').toLowerCase();
                if (u.includes('instagram.com')) return 'instagram';
                if (u.includes('tiktok.com')) return 'tiktok';
                if (u.includes('youtube.com') || u.includes('youtu.be')) return 'youtube';
                if (u.includes('facebook.com') || u.includes('fb.watch')) return 'fb';
                if (u.includes('twitter.com') || u.includes('x.com')) return 'twit';
            }
            return p || 'doc';
        }

        function pickHandle(candidates, pattern) {
            for (const c of candidates) {
                if (typeof c !== 'string' && typeof c !== 'number') continue;
                const s = String(c).trim().replace(/^@+/, '');
                if (!s || s.toLowerCase() === 'unknown' || s.toLowerCase() === 'i') continue;
                if (pattern.test(s)) return s;
            }
            return '';
        }

        function extractYtId(item) {
            if (!item || typeof item !== 'object') return '';
            const u = String(item.url || item.link || item.permalink || item.original_url || '');
            const um = u.match(/(?:[?&]v=|youtu\.be\/|embed\/|shorts\/|\/vi\/)([a-zA-Z0-9_-]{11})/);
            if (um) return um[1];
            const flds = ['video_id', 'youtube_id', 'yt_id', 'id_str', 'post_id', 'sub_id', 'docid', 'id'];
            for (const f of flds) {
                if (!item[f]) continue;
                const s = String(item[f]).replace(/^(yt[-_])/i, '').trim();
                if (/^[a-zA-Z0-9_-]{11}$/.test(s)) return s;
            }
            if (item.snippet && typeof item.snippet === 'object') {
                const sv = item.snippet.videoId || (item.snippet.resourceId && item.snippet.resourceId.videoId) || '';
                if (/^[a-zA-Z0-9_-]{11}$/.test(String(sv))) return String(sv);
            }
            return '';
        }

        function resolve(item, platform, opts) {
            if (!item || typeof item !== 'object') return '';
            const cfg = opts || {};
            const ao = parseObj(item.author || item.author_object);
            const cj = parseObj(item.contentJson || item.content_json);
            const plat = normalizePlatform(platform, item);

            const urlFields = [
                item.url, item.link, item.post_url, item.article_url, item.source_url,
                item.permalink, item.news_url, item.article_link, item.full_url,
                item.web_url, item.share_url, item.source, item.original_url,
                item.reference, item.href, item.canonical_url,
                cj.permalink_url, cj.share_url, cj.url
            ];
            let rawUrl = '';
            for (const f of urlFields) {
                const c = cleanUrl(f);
                if (c) { rawUrl = c; break; }
            }

            if (plat === 'instagram') {
                if (rawUrl && /instagram\.com\/(?:[^\/]+\/)?(p|reel|tv)\/[A-Za-z0-9_-]+/i.test(rawUrl)) {
                    return rawUrl;
                }
                let parsedHandle = '';
                let code = '';
                for (const rawSc of [item.shortcode, item.code, item.media_shortcode]) {
                    const s = String(rawSc || '').trim();
                    if (/^[A-Za-z0-9_-]{8,15}$/.test(s) && !/^\d+$/.test(s)) { code = s; break; }
                }
                if (!code) {
                    for (const rawId of [item.id, item.docid, item.sub_id, item.post_id_s]) {
                        const m = String(rawId || '').trim().match(/^(?:in-)?([A-Za-z0-9._]{1,30})_([A-Za-z0-9_-]{8,15})$/);
                        if (m && !/^\d+$/.test(m[2])) {
                            parsedHandle = parsedHandle || m[1];
                            code = m[2];
                            break;
                        }
                    }
                }
                if (code) return 'https://www.instagram.com/p/' + code + '/';
                const igUser = pickHandle(
                    [item.author_handle, item.username, item.author_scr_name, item.screen_name, ao.username, ao.scr_name, parsedHandle, item.author_name],
                    /^[A-Za-z0-9._]{1,30}$/
                );
                if (igUser) return 'https://www.instagram.com/' + encodeURIComponent(igUser) + '/';
                if (rawUrl && /instagram\.com/i.test(rawUrl)) return rawUrl;
                return '';
            }

            if (plat === 'tiktok') {
                if (rawUrl && /tiktok\.com\/@[^\/\s]+\/video\/\d{15,21}/i.test(rawUrl)) {
                    return rawUrl;
                }
                let vidId = '';
                const vm = rawUrl.match(/\/(?:video|v)\/(\d{15,21})/);
                if (vm) {
                    vidId = vm[1];
                } else {
                    for (const f of [item.video_id, item.aweme_id, item.sub_id, item.post_id_s, item.docid, item.id]) {
                        const s = String(f || '').replace(/^(tiktok|tt)[-_]/i, '').trim();
                        if (/^\d{15,21}$/.test(s)) { vidId = s; break; }
                    }
                }
                const ttHandle = pickHandle(
                    [item.author_handle, item.author_scr_name, item.unique_id, item.screen_name, ao.unique_id, ao.scr_name, ao.username, item.author_nickname, item.nickname, item.author_name, item.name],
                    /^(?!\d+$)[A-Za-z0-9._]{2,32}$/
                );
                if (vidId && ttHandle) return 'https://www.tiktok.com/@' + encodeURIComponent(ttHandle) + '/video/' + vidId;
                if (rawUrl && /tiktok\.com/i.test(rawUrl)) return rawUrl;
                if (vidId) return 'https://www.tiktok.com/@tiktok/video/' + vidId;
                if (ttHandle) return 'https://www.tiktok.com/@' + encodeURIComponent(ttHandle);
                return '';
            }

            if (plat === 'youtube') {
                const ytId = extractYtId(item);
                if (ytId) return 'https://www.youtube.com/watch?v=' + ytId;
                if (rawUrl && /(youtube\.com|youtu\.be)/i.test(rawUrl)) return rawUrl;
                const ch = String(item.channel_id || '').trim();
                if (/^UC[A-Za-z0-9_-]{18,}$/.test(ch)) return 'https://www.youtube.com/channel/' + ch;
                return '';
            }

            if (plat === 'twit') {
                if (rawUrl && /(x\.com|twitter\.com)\/.+\/status\/\d+/i.test(rawUrl)) {
                    return rawUrl;
                }
                let tid = '';
                for (const f of [item.sub_id, item.tweet_id, item.id_str, item.docid, item.id, cj.rt_status && cj.rt_status.id]) {
                    const s = String(f || '').replace(/^tw[-_]/i, '').trim();
                    if (/^\d{15,20}$/.test(s) && !s.startsWith('1839')) { tid = s; break; }
                }
                const scr = pickHandle(
                    [item.author_scr_name, item.screen_name, ao.scr_name, ao.username, item.username],
                    /^[A-Za-z0-9_]{1,30}$/
                );
                if (scr && tid) return 'https://x.com/' + encodeURIComponent(scr) + '/status/' + tid;
                if (tid) return 'https://x.com/i/web/status/' + tid;
                if (rawUrl && /(x\.com|twitter\.com)/i.test(rawUrl)) return rawUrl;
                if (scr) return 'https://x.com/' + encodeURIComponent(scr);
                return '';
            }

            if (plat === 'fb') {
                if (rawUrl && /(facebook\.com|fb\.com|fb\.watch)\//i.test(rawUrl)) {
                    return rawUrl;
                }
                let postId = '';
                for (const f of [item.post_id, item.story_id, item.post_id_s, item.sub_id]) {
                    const s = String(f || '').trim();
                    if (/^\d+(_\d+)?$/.test(s)) { postId = s; break; }
                }
                const page = pickHandle(
                    [item.page_name, item.author_handle, item.author_scr_name, ao.username],
                    /^[A-Za-z0-9._-]{2,60}$/
                );
                if (page && postId) return 'https://www.facebook.com/' + encodeURIComponent(page) + '/posts/' + postId;
                if (postId) return 'https://www.facebook.com/' + postId;
                if (page) return 'https://www.facebook.com/' + encodeURIComponent(page);
                const aid = String(item.author_id || '').trim();
                if (/^\d{5,}$/.test(aid)) return 'https://www.facebook.com/' + aid;
                return '';
            }

            if (rawUrl) return rawUrl;
            if (plat === 'doc' && cfg.googleSearchFallback) {
                const titleTxt = String(item.title || item.content || '').replace(/<[^>]*>/g, '').replace(/ - [A-Za-z0-9\s.\-]+$/, '').trim().slice(0, 80);
                const pubTxt = String(item.publisher || item.source_name || item.author_name || '').trim();
                const q = (titleTxt + (pubTxt ? ' ' + pubTxt : '')).trim();
                if (q) return 'https://www.google.com/search?q=' + encodeURIComponent(q);
            }
            return '';
        }

        return {
            cleanUrl: cleanUrl,
            extractYtId: extractYtId,
            resolve: resolve
        };
    })();

    (function () {
        const MAX_DAYS = 93;

        function parseIsoUtc(s) {
            const m = String(s || '').trim().match(/^(\d{4})-(\d{2})-(\d{2})$/);
            return m ? Date.UTC(+m[1], +m[2] - 1, +m[3]) : null;
        }

        function spanDays(s1, s2) {
            const u1 = parseIsoUtc(s1);
            const u2 = parseIsoUtc(s2);
            if (u1 === null || u2 === null) return null;
            return Math.round((u2 - u1) / 86400000) + 1;
        }

        // Purge stale multi-month >93d entries in browser storage so sidebar/breadcrumbs never inject out-of-range dates
        try {
            const gs = localStorage.getItem('smadiment_g_start');
            const ge = localStorage.getItem('smadiment_g_end');
            if (gs && ge) {
                const d = spanDays(gs, ge);
                if (d === null || d < 1 || d > MAX_DAYS) {
                    localStorage.removeItem('smadiment_g_start');
                    localStorage.removeItem('smadiment_g_end');
                }
            }
            const ss = sessionStorage.getItem('smadiment_start_date');
            const se = sessionStorage.getItem('smadiment_end_date');
            if (ss && se) {
                const d = spanDays(ss, se);
                if (d === null || d < 1 || d > MAX_DAYS) {
                    sessionStorage.removeItem('smadiment_start_date');
                    sessionStorage.removeItem('smadiment_end_date');
                }
            }
        } catch (e) {}

        function syncInlineModal(modal) {
            if (!modal) return false;
            const span = modal.querySelector('.date-picker-display span, #selectedRangeText, #trDpRangeText');
            const btn = modal.querySelector('.apply-date-btn');
            if (!span) return false;
            const m = (span.textContent || '').match(/(\d{4}-\d{2}-\d{2})\s*[–-]\s*(\d{4}-\d{2}-\d{2})/);
            if (!m) return false;
            const days = spanDays(m[1], m[2]);
            const invalid = days !== null && (days < 1 || days > MAX_DAYS);

            let warn = modal.querySelector('.mk-inline-range-warn');
            if (!warn) {
                warn = document.createElement('div');
                warn.className = 'mk-inline-range-warn';
                warn.style.cssText = 'display:none;background:#FEF2F2;border:1px solid #FECACA;color:#B91C1C;border-radius:6px;padding:8px 12px;font-size:12px;font-weight:600;margin-bottom:10px;';
                const footer = modal.querySelector('.date-picker-footer');
                if (footer && footer.parentNode) {
                    footer.parentNode.insertBefore(warn, footer);
                }
            }
            if (invalid) {
                warn.textContent = 'Out of range: rentang ' + days + ' hari melebihi batas maksimal 1–3 bulan (' + MAX_DAYS + ' hari).';
                warn.style.display = 'block';
            } else {
                warn.style.display = 'none';
            }
            if (btn) {
                btn.disabled = invalid;
                btn.style.opacity = invalid ? '0.45' : '1';
                btn.style.cursor = invalid ? 'not-allowed' : 'pointer';
            }
            return invalid;
        }

        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.date-picker-modal').forEach(function (modal) {
                syncInlineModal(modal);
                const target = modal.querySelector('.date-picker-display');
                if (target && typeof MutationObserver !== 'undefined') {
                    new MutationObserver(function () { syncInlineModal(modal); }).observe(target, { childList: true, subtree: true, characterData: true });
                }
            });
        });

        // Capture-phase guard intercepts inline onclick / click listeners on page-specific modals
        document.addEventListener('click', function (e) {
            const applyBtn = e.target.closest('.date-picker-modal .apply-date-btn');
            if (!applyBtn) return;
            const modal = applyBtn.closest('.date-picker-modal');
            if (syncInlineModal(modal)) {
                e.preventDefault();
                e.stopImmediatePropagation();
            }
        }, true);

        document.addEventListener('submit', function (e) {
            const form = e.target;
            if (!form || !form.querySelector) return;
            const sIn = form.querySelector('input[name="start_date"], #startDate');
            const eIn = form.querySelector('input[name="end_date"], #endDate');
            if (sIn && eIn && sIn.value && eIn.value) {
                const days = spanDays(sIn.value, eIn.value);
                if (days !== null && (days < 1 || days > MAX_DAYS)) {
                    e.preventDefault();
                    alert('Out of range: rentang ' + days + ' hari melebihi batas maksimal 1–3 bulan (' + MAX_DAYS + ' hari).');
                }
            }
        }, true);
    })();
    </script>

    @stack('scripts')
    @yield('scripts')

</body>
</html>