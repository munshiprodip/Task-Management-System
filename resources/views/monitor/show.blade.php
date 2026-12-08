@php
    $isDark = ($settings['monitor_theme'] ?? 'dark') === 'dark';
    $resMode = $settings['monitor_resolution'] ?? 'auto';
    $refreshSec = max(5, (int) ($settings['monitor_refresh_seconds'] ?? 15));
    $rotationSec = max(5, (int) ($settings['monitor_rotation_seconds'] ?? 10));
    $animEnabled = !empty($settings['monitor_animations_enabled']) && empty($settings['monitor_tv_compat_mode']);
    $animIntensity = $settings['monitor_animation_intensity'] ?? 'standard';
    $highlightNew = $animEnabled && !empty($settings['monitor_highlight_new']);
    $animatedStats = $animEnabled && !empty($settings['monitor_animated_stats']);
    $showTicker = !empty($settings['monitor_show_ticker']) && !empty($settings['monitor_show_activity']);
@endphp
<!DOCTYPE html>
<html lang="en" class="{{ $isDark ? 'dark' : '' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $settings['monitor_title'] ?? 'Department Operations Monitor' }} — {{ $settings['app_name'] ?? 'KYAMCH TMS' }}</title>
    @vite(['resources/css/app.css'])
    <style>
        :root {
            --cc-bg: {{ $isDark ? '#080F19' : '#EEF2F6' }};
            --cc-panel: {{ $isDark ? '#111E2D' : '#FFFFFF' }};
            --cc-surface: {{ $isDark ? '#162536' : '#F8FAFC' }};
            --cc-border: {{ $isDark ? '#263649' : '#CBD5E1' }};
            --cc-text: {{ $isDark ? '#F1F5F9' : '#0F172A' }};
            --cc-muted: {{ $isDark ? '#94A3B8' : '#475569' }};
            --cc-cyan: #38BDF8;
            --cc-emerald: #34D399;
            --cc-amber: #FBBF24;
            --cc-lavender: #A78BFA;
            --cc-orange: #FB923C;
            --cc-rose: #FB7185;
            --cc-font-head: 'Space Grotesk', 'Manrope', 'Plus Jakarta Sans', 'Inter', 'Noto Sans Bengali', system-ui, -apple-system, sans-serif;
            --cc-font-body: 'Inter', 'Plus Jakarta Sans', 'Noto Sans Bengali', system-ui, -apple-system, sans-serif;
            --cc-font-mono: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, monospace;
        }

        html, body {
            margin: 0;
            padding: 0;
            width: 100%;
            height: 100%;
            overflow: hidden;
            background-color: var(--cc-bg);
            color: var(--cc-text);
            font-family: var(--cc-font-body);
            -webkit-font-smoothing: antialiased;
        }

        @if($resMode === '720p')
            html { font-size: 11.5px; }
        @elseif($resMode === '1080p')
            html { font-size: 16px; }
        @elseif($resMode === '4k')
            html { font-size: 31px; }
        @else
            html { font-size: clamp(11px, 0.84vw, 32px); }
        @endif

        .cc-shell {
            width: 100vw;
            height: 100vh;
            padding: 1.4vh 1.5vw;
            box-sizing: border-box;
            display: -webkit-flex;
            display: flex;
            -webkit-flex-direction: column;
            flex-direction: column;
            gap: 1.1vh;
            background: {{ $isDark
                ? 'radial-gradient(ellipse at top right, rgba(56,189,248,0.07), transparent 45%), radial-gradient(ellipse at bottom left, rgba(167,139,250,0.05), transparent 45%), #080F19'
                : '#EEF2F6' }};
        }

        /* 8% Header */
        .cc-header {
            height: 7.5vh;
            min-height: 3.4rem;
            display: -webkit-flex;
            display: flex;
            -webkit-align-items: center;
            align-items: center;
            -webkit-justify-content: space-between;
            justify-content: space-between;
            padding: 0 0.35rem;
            flex-shrink: 0;
        }

        .cc-title {
            font-family: var(--cc-font-head);
            font-size: 1.95rem;
            font-weight: 700;
            letter-spacing: -0.025em;
            line-height: 1.1;
        }

        .cc-clock {
            font-family: var(--cc-font-mono);
            font-size: 2.35rem;
            font-weight: 700;
            letter-spacing: -0.03em;
            line-height: 1;
        }

        /* 14% KPI Strip */
        .cc-kpi-strip {
            display: -webkit-flex;
            display: flex;
            gap: 0.75vw;
            flex-shrink: 0;
        }

        .cc-kpi {
            -webkit-flex: 1 1 0%;
            flex: 1 1 0%;
            background: var(--cc-panel);
            border: 1px solid var(--cc-border);
            border-radius: 0.85rem;
            padding: 0.7rem 0.95rem;
            display: -webkit-flex;
            display: flex;
            -webkit-align-items: center;
            align-items: center;
            -webkit-justify-content: space-between;
            justify-content: space-between;
            gap: 0.6rem;
            position: relative;
            overflow: hidden;
        }

        .cc-kpi-val {
            font-family: var(--cc-font-head);
            font-size: 2.9rem;
            font-weight: 700;
            line-height: 1;
            letter-spacing: -0.03em;
        }

        .cc-kpi-label {
            font-size: 0.78rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--cc-muted);
            margin-top: 0.25rem;
        }

        /* 70% Main Bento Area */
        .cc-main {
            -webkit-flex: 1 1 0%;
            flex: 1 1 0%;
            min-height: 0;
            display: -webkit-flex;
            display: flex;
            gap: 0.85vw;
        }

        .cc-panel {
            background: var(--cc-panel);
            border: 1px solid var(--cc-border);
            border-radius: 0.9rem;
            padding: 0.85rem 1.05rem;
            display: -webkit-flex;
            display: flex;
            -webkit-flex-direction: column;
            flex-direction: column;
            min-height: 0;
            min-width: 0;
            overflow: hidden;
        }

        .cc-sec-head {
            display: -webkit-flex;
            display: flex;
            -webkit-align-items: center;
            align-items: center;
            -webkit-justify-content: space-between;
            justify-content: space-between;
            margin-bottom: 0.55rem;
            flex-shrink: 0;
        }

        .cc-sec-title {
            font-family: var(--cc-font-head);
            font-size: 1.38rem;
            font-weight: 700;
            letter-spacing: -0.015em;
        }

        .cc-list-body {
            -webkit-flex: 1 1 0%;
            flex: 1 1 0%;
            min-height: 0;
            overflow: hidden;
            display: -webkit-flex;
            display: flex;
            -webkit-flex-direction: column;
            flex-direction: column;
            gap: 0.38rem;
        }

        /* Compact Workstream Rows */
        .cc-work-row {
            display: -webkit-flex;
            display: flex;
            -webkit-align-items: center;
            align-items: center;
            -webkit-justify-content: space-between;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.52rem 0.75rem;
            border-radius: 0.55rem;
            background: var(--cc-surface);
            border-left: 4px solid var(--cc-cyan);
            border-bottom: 1px solid rgba(38, 54, 73, 0.35);
            flex-shrink: 0;
        }

        .cc-work-row.is-prog {
            border-left-color: var(--cc-orange);
        }

        .cc-task-title {
            font-size: 1.15rem;
            font-weight: 600;
            line-height: 1.25;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .cc-sub {
            font-size: 0.9rem;
            color: var(--cc-muted);
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .cc-mono-id {
            font-family: var(--cc-font-mono);
            font-size: 0.85rem;
            font-weight: 700;
            flex-shrink: 0;
        }

        /* 8% Bottom Ticker & Footer */
        .cc-footer {
            height: 6.2vh;
            min-height: 2.7rem;
            background: var(--cc-panel);
            border: 1px solid var(--cc-border);
            border-radius: 0.85rem;
            padding: 0 1rem;
            display: -webkit-flex;
            display: flex;
            -webkit-align-items: center;
            align-items: center;
            -webkit-justify-content: space-between;
            justify-content: space-between;
            gap: 1rem;
            flex-shrink: 0;
        }

        /* Page progress bar */
        .cc-progress-track {
            height: 2px;
            width: 3.5rem;
            background: var(--cc-border);
            border-radius: 9999px;
            overflow: hidden;
            display: inline-block;
            vertical-align: middle;
        }

        .cc-progress-fill {
            height: 100%;
            width: 0%;
            background: var(--cc-cyan);
        }

        /* Toast notifications */
        .cc-toasts {
            position: fixed;
            right: 1.8vw;
            bottom: 8.5vh;
            z-index: 60;
            display: flex;
            flex-direction: column;
            gap: 0.45rem;
            pointer-events: none;
            max-width: 24rem;
        }

        .cc-toast {
            background: var(--cc-surface);
            border: 1px solid var(--cc-border);
            border-left: 4px solid var(--cc-cyan);
            border-radius: 0.65rem;
            padding: 0.55rem 0.85rem;
            font-size: 0.85rem;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.35);
        }

        /* Animations */
        .cc-anim .cc-pulse-dot {
            animation: ccPulse 2s ease-in-out infinite;
        }
        .cc-anim .cc-enter {
            animation: ccSlideIn {{ $animIntensity === 'enhanced' ? '450ms' : ($animIntensity === 'minimal' ? '220ms' : '350ms') }} cubic-bezier(0.16, 1, 0.3, 1);
        }
        .cc-anim .cc-highlight {
            animation: ccFlash 1.6s ease-out;
        }
        .cc-anim .cc-page-fade {
            animation: ccFade 360ms ease-out;
        }
        .cc-anim .cc-bar-fill {
            transition: width 550ms cubic-bezier(0.16, 1, 0.3, 1);
        }
        .cc-anim .cc-ticker-item {
            animation: ccTickerSlide 420ms cubic-bezier(0.16, 1, 0.3, 1);
        }

        @keyframes ccPulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.45; transform: scale(0.85); }
        }
        @keyframes ccSlideIn {
            from { opacity: 0; transform: translateY(8px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @keyframes ccFlash {
            0% { box-shadow: 0 0 0 2px rgba(56, 189, 248, 0.65); }
            100% { box-shadow: 0 0 0 0 rgba(56, 189, 248, 0); }
        }
        @keyframes ccFade {
            from { opacity: 0.35; }
            to { opacity: 1; }
        }
        @keyframes ccTickerSlide {
            from { opacity: 0; transform: translateY(6px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @media (prefers-reduced-motion: reduce) {
            .cc-anim .cc-pulse-dot,
            .cc-anim .cc-enter,
            .cc-anim .cc-highlight,
            .cc-anim .cc-page-fade,
            .cc-anim .cc-ticker-item {
                animation: none !important;
            }
            .cc-anim .cc-bar-fill {
                transition: none !important;
            }
        }

        .cc-fs-btn {
            opacity: 0.35;
            transition: opacity 200ms;
        }
        .cc-fs-btn:hover {
            opacity: 1;
        }
    </style>
</head>
<body class="{{ $animEnabled ? 'cc-anim' : '' }}">
<div class="cc-shell" id="cc-shell">
    {{-- 8% Header --}}
    <header class="cc-header">
        <div style="display: flex; align-items: center; gap: 0.9rem; min-width: 0;">
            @if(!empty($settings['monitor_show_logo']))
                @if(!empty($settings['logo_path']))
                    <img src="{{ route('monitor.logo', ['token' => $token]) }}" alt="Logo"
                         style="height: 2.9rem; width: 2.9rem; object-fit: contain; border-radius: 0.65rem; background: #FFFFFF; padding: 3px; flex-shrink: 0;">
                @else
                    <div style="height: 2.8rem; width: 2.8rem; border-radius: 0.65rem; background: linear-gradient(135deg, #0EA5E9, #244C43); color: #F1F5F9; display: flex; align-items: center; justify-content: center; font-family: var(--cc-font-head); font-weight: 800; font-size: 1.15rem; flex-shrink: 0;">
                        KY
                    </div>
                @endif
            @endif
            <div style="min-width: 0;">
                <div class="cc-title truncate-1" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                    {{ $settings['monitor_title'] ?? 'Department Operations Monitor' }}
                </div>
                <div style="font-size: 0.92rem; color: var(--cc-muted); overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                    {{ $settings['organization_name'] ?? 'Khwaja Yunus Ali Medical College & Hospital' }}
                </div>
            </div>
        </div>

        <div style="display: flex; align-items: center; gap: 1.35rem; flex-shrink: 0;">
            <div id="cc-conn-pill" style="display: flex; align-items: center; gap: 0.5rem; padding: 0.4rem 0.85rem; border-radius: 9999px; background: rgba(52, 211, 153, 0.14); border: 1px solid rgba(52, 211, 153, 0.35); color: #34D399; font-size: 0.82rem; font-weight: 700;">
                <span id="cc-conn-dot" class="cc-pulse-dot" style="height: 0.6rem; width: 0.6rem; border-radius: 9999px; background: #34D399;"></span>
                <span id="cc-conn-label">LIVE &middot; Synced <span id="cc-sync-time">{{ $initialData['generated_at_label'] }}</span></span>
            </div>

            @if(!empty($settings['monitor_show_clock']))
                <div style="text-align: right;">
                    <div id="cc-clock" class="cc-clock">{{ $initialData['generated_at_label'] }}</div>
                    <div id="cc-date" style="font-size: 0.85rem; color: var(--cc-muted); margin-top: 2px;">{{ $initialData['day_label'] }}, {{ $initialData['date_label'] }} &middot; Asia/Dhaka</div>
                </div>
            @endif

            <button type="button" id="cc-fs-btn" class="cc-fs-btn" onclick="toggleCommandFullscreen()"
                    style="display: none; border: 1px solid var(--cc-border); background: var(--cc-panel); color: var(--cc-text); border-radius: 0.5rem; padding: 0.4rem 0.65rem; font-size: 0.75rem; font-weight: 600; cursor: pointer;">
                Fullscreen
            </button>
        </div>
    </header>

    {{-- 14% Animated KPI Strip --}}
    @if(!empty($settings['monitor_show_summary']))
        <section class="cc-kpi-strip">
            <div class="cc-kpi" style="border-top: 3px solid var(--cc-amber);">
                <div>
                    <div id="kpi-open" class="cc-kpi-val" style="color: var(--cc-amber);">{{ $initialData['summary']['open'] }}</div>
                    <div class="cc-kpi-label">Open / Queue</div>
                </div>
                <svg style="height:2rem;width:2rem;color:var(--cc-amber);opacity:0.75;" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 12h16.5m-16.5 3.75h16.5M3.75 19.5h16.5M5.625 4.5h12.75a1.875 1.875 0 010 3.75H5.625a1.875 1.875 0 010-3.75z" /></svg>
            </div>

            <div class="cc-kpi" style="border-top: 3px solid var(--cc-cyan);">
                <div>
                    <div id="kpi-assigned" class="cc-kpi-val" style="color: var(--cc-cyan);">{{ $initialData['summary']['assigned'] }}</div>
                    <div class="cc-kpi-label">Assigned</div>
                </div>
                <svg style="height:2rem;width:2rem;color:var(--cc-cyan);opacity:0.75;" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" /></svg>
            </div>

            <div class="cc-kpi" style="border-top: 3px solid var(--cc-orange);">
                <div>
                    <div id="kpi-in-progress" class="cc-kpi-val" style="color: var(--cc-orange);">{{ $initialData['summary']['in_progress'] }}</div>
                    <div class="cc-kpi-label">In Progress</div>
                </div>
                <svg style="height:2rem;width:2rem;color:var(--cc-orange);opacity:0.75;" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 13.5l10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75z" /></svg>
            </div>

            <div class="cc-kpi" style="border-top: 3px solid var(--cc-lavender);">
                <div>
                    <div id="kpi-resolved" class="cc-kpi-val" style="color: var(--cc-lavender);">{{ $initialData['summary']['resolved'] }}</div>
                    <div class="cc-kpi-label">Awaiting Review</div>
                </div>
                <svg style="height:2rem;width:2rem;color:var(--cc-lavender);opacity:0.75;" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
            </div>

            <div class="cc-kpi" style="border-top: 3px solid var(--cc-emerald);">
                <div>
                    <div id="kpi-completed" class="cc-kpi-val" style="color: var(--cc-emerald);">{{ $initialData['summary']['completed_today'] }}</div>
                    <div class="cc-kpi-label">Completed Today</div>
                </div>
                <svg style="height:2rem;width:2rem;color:var(--cc-emerald);opacity:0.75;" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" /></svg>
            </div>

            @if(!empty($settings['monitor_show_reassignments']))
                <div class="cc-kpi" style="border-top: 3px solid var(--cc-rose);">
                    <div>
                        <div id="kpi-reassign" class="cc-kpi-val" style="color: var(--cc-rose);">{{ $initialData['summary']['pending_reassignments'] }}</div>
                        <div class="cc-kpi-label">Reassignments</div>
                    </div>
                    <svg style="height:2rem;width:2rem;color:var(--cc-rose);opacity:0.75;" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" /></svg>
                </div>
            @endif
        </section>
    @endif

    {{-- 70% Main Bento Area --}}
    <main class="cc-main">
        {{-- Primary Left: Live Workstream (Active Tasks) --}}
        @if(!empty($settings['monitor_show_active_tasks']))
            <section class="cc-panel" style="-webkit-flex: 5.5 1 0%; flex: 5.5 1 0%;">
                <div class="cc-sec-head">
                    <div style="display:flex;align-items:center;gap:0.6rem;">
                        <span class="cc-pulse-dot" style="height:0.55rem;width:0.55rem;border-radius:9999px;background:var(--cc-orange);"></span>
                        <span class="cc-sec-title">Live Workstream</span>
                    </div>
                    <div style="display:flex;align-items:center;gap:0.6rem;">
                        <span id="pg-active-label" style="font-size:0.8rem;font-weight:600;color:var(--cc-muted);"></span>
                        <span class="cc-progress-track"><span id="pg-active-bar" class="cc-progress-fill"></span></span>
                    </div>
                </div>
                <div id="list-active" class="cc-list-body"></div>
            </section>
        @endif

        {{-- Middle: Staff Workload + Waiting Queue --}}
        @if(!empty($settings['monitor_show_workload']) || !empty($settings['monitor_show_queue']))
            <div style="-webkit-flex: 3.8 1 0%; flex: 3.8 1 0%; display:flex; flex-direction:column; gap:1.1vh; min-width:0; min-height:0;">
                @if(!empty($settings['monitor_show_workload']))
                    <section class="cc-panel" style="-webkit-flex: 1.15 1 0%; flex: 1.15 1 0%;">
                        <div class="cc-sec-head">
                            <span class="cc-sec-title">Staff Workload</span>
                            <span id="pg-workload-label" style="font-size:0.8rem;font-weight:600;color:var(--cc-muted);"></span>
                        </div>
                        <div id="list-workload" class="cc-list-body"></div>
                    </section>
                @endif

                @if(!empty($settings['monitor_show_queue']))
                    <section class="cc-panel" style="-webkit-flex: 1 1 0%; flex: 1 1 0%;">
                        <div class="cc-sec-head">
                            <div style="display:flex;align-items:center;gap:0.5rem;">
                                <span class="cc-sec-title">Waiting Queue</span>
                                <span id="queue-pill" style="padding:0.15rem 0.55rem;border-radius:9999px;background:rgba(251,191,36,0.16);color:var(--cc-amber);font-size:0.82rem;font-weight:700;">{{ $initialData['summary']['open'] }}</span>
                            </div>
                            <span id="pg-queue-label" style="font-size:0.8rem;font-weight:600;color:var(--cc-muted);"></span>
                        </div>
                        <div id="list-queue" class="cc-list-body"></div>
                    </section>
                @endif
            </div>
        @endif

        {{-- Right: Awaiting Review + Upcoming Schedules --}}
        @if(!empty($settings['monitor_show_resolved']) || !empty($settings['monitor_show_schedules']))
            <div style="-webkit-flex: 3.2 1 0%; flex: 3.2 1 0%; display:flex; flex-direction:column; gap:1.1vh; min-width:0; min-height:0;">
                @if(!empty($settings['monitor_show_resolved']))
                    <section class="cc-panel" style="-webkit-flex: 1 1 0%; flex: 1 1 0%;">
                        <div class="cc-sec-head">
                            <span class="cc-sec-title" style="color: var(--cc-lavender);">Awaiting Review</span>
                            <span id="resolved-pill" style="font-size:0.8rem;font-weight:700;color:var(--cc-lavender);"></span>
                        </div>
                        <div id="list-resolved" class="cc-list-body"></div>
                    </section>
                @endif

                @if(!empty($settings['monitor_show_schedules']))
                    <section class="cc-panel" style="-webkit-flex: 1 1 0%; flex: 1 1 0%;">
                        <div class="cc-sec-head">
                            <span class="cc-sec-title">Upcoming Schedules</span>
                            <span id="next-sched-countdown" style="font-family:var(--cc-font-mono);font-size:0.78rem;font-weight:700;color:var(--cc-cyan);"></span>
                        </div>
                        <div id="list-schedules" class="cc-list-body"></div>
                    </section>
                @endif
            </div>
        @endif
    </main>

    {{-- 8% Live Activity Ticker & Status Footer --}}
    <footer class="cc-footer">
        @if($showTicker)
            <div style="display:flex;align-items:center;gap:0.75rem;min-width:0;flex:1;">
                <span style="flex-shrink:0;padding:0.2rem 0.6rem;border-radius:0.4rem;background:rgba(56,189,248,0.14);color:var(--cc-cyan);font-size:0.75rem;font-weight:700;text-transform:uppercase;letter-spacing:0.06em;">
                    Live Feed
                </span>
                <div id="cc-ticker" style="min-width:0;flex:1;overflow:hidden;font-size:0.95rem;"></div>
            </div>
        @else
            <div style="font-size:0.85rem;color:var(--cc-muted);">
                {{ $settings['footer_text'] ?? 'KYAMCH Internal Task Management System' }}
            </div>
        @endif
        <div style="flex-shrink:0;font-size:0.78rem;color:var(--cc-muted);">
            Auto-refresh {{ $refreshSec }}s &middot; Rotate {{ $rotationSec }}s
        </div>
    </footer>
</div>

<div id="cc-toasts" class="cc-toasts"></div>

<script>
(function () {
    var DATA_URL = @json(route('monitor.data', ['token' => $token]));
    var REFRESH_MS = {{ $refreshSec * 1000 }};
    var ROTATE_MS = {{ $rotationSec * 1000 }};
    var ANIM_ENABLED = {{ $animEnabled ? 'true' : 'false' }};
    var HIGHLIGHT_NEW = {{ $highlightNew ? 'true' : 'false' }};
    var ANIMATED_STATS = {{ $animatedStats ? 'true' : 'false' }};

    var state = {
        data: @json($initialData),
        prev: null,
        inFlight: false,
        pages: { active: 0, queue: 0, workload: 0 },
        tickerIdx: 0,
        pageSizes: { active: 6, queue: 4, workload: 5 },
        serverOffsetMs: Date.parse(@json($initialData['generated_at_iso'])) - Date.now(),
        shownToasts: {}
    };

    function esc(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function setText(id, val) {
        var el = document.getElementById(id);
        if (el) el.textContent = String(val);
    }

    function animateKpi(id, nextVal) {
        var el = document.getElementById(id);
        if (!el) return;
        var prevVal = parseInt(el.textContent, 10);
        if (isNaN(prevVal)) prevVal = 0;
        if (prevVal === nextVal) return;

        if (!ANIMATED_STATS || !window.requestAnimationFrame) {
            el.textContent = String(nextVal);
            return;
        }

        var start = performance.now();
        var duration = 500;
        function step(now) {
            var p = Math.min(1, (now - start) / duration);
            var eased = 1 - Math.pow(1 - p, 3);
            el.textContent = String(Math.round(prevVal + (nextVal - prevVal) * eased));
            if (p < 1) requestAnimationFrame(step);
        }
        requestAnimationFrame(step);
    }

    function computePageSizes() {
        var activeEl = document.getElementById('list-active');
        var queueEl = document.getElementById('list-queue');
        var workEl = document.getElementById('list-workload');
        var rootFs = parseFloat(getComputedStyle(document.documentElement).fontSize) || 16;

        if (activeEl && activeEl.clientHeight > 0) {
            state.pageSizes.active = Math.max(2, Math.floor(activeEl.clientHeight / (rootFs * 3.85)));
        }
        if (queueEl && queueEl.clientHeight > 0) {
            state.pageSizes.queue = Math.max(2, Math.floor(queueEl.clientHeight / (rootFs * 3.4)));
        }
        if (workEl && workEl.clientHeight > 0) {
            state.pageSizes.workload = Math.max(2, Math.floor(workEl.clientHeight / (rootFs * 3.1)));
        }
    }

    function paginate(items, key) {
        var list = Array.isArray(items) ? items : [];
        var perPage = state.pageSizes[key] || 4;
        var totalPages = Math.max(1, Math.ceil(list.length / perPage));
        if (state.pages[key] >= totalPages) state.pages[key] = 0;
        var start = state.pages[key] * perPage;
        return {
            slice: list.slice(start, start + perPage),
            page: state.pages[key] + 1,
            totalPages: totalPages,
            total: list.length
        };
    }

    function indexById(arr) {
        var map = {};
        if (!Array.isArray(arr)) return map;
        for (var i = 0; i < arr.length; i++) {
            if (arr[i] && arr[i].id !== undefined) map[arr[i].id] = arr[i];
        }
        return map;
    }

    function pushToast(title, accent) {
        if (!ANIM_ENABLED) return;
        var container = document.getElementById('cc-toasts');
        if (!container) return;
        while (container.children.length >= 3) {
            container.removeChild(container.firstChild);
        }
        var div = document.createElement('div');
        div.className = 'cc-toast cc-enter';
        div.style.borderLeftColor = accent || 'var(--cc-cyan)';
        div.textContent = title;
        container.appendChild(div);
        setTimeout(function () {
            if (div.parentNode) div.parentNode.removeChild(div);
        }, 4200);
    }

    function detectChanges(prev, curr) {
        if (!prev || !curr) return { newActive: {}, changedActive: {}, newQueue: {}, newResolved: {} };
        var prevActive = indexById(prev.active_tasks);
        var prevQueue = indexById(prev.queue_tasks);
        var prevResolved = indexById(prev.resolved_tasks);

        var newActive = {}, changedActive = {}, newQueue = {}, newResolved = {};
        var i, item;

        for (i = 0; i < (curr.active_tasks || []).length; i++) {
            item = curr.active_tasks[i];
            if (!prevActive[item.id]) {
                newActive[item.id] = true;
            } else if (prevActive[item.id].status !== item.status) {
                changedActive[item.id] = true;
            }
        }

        for (i = 0; i < (curr.queue_tasks || []).length; i++) {
            item = curr.queue_tasks[i];
            if (!prevQueue[item.id]) {
                newQueue[item.id] = true;
                pushToast('Queue: ' + item.task_no + ' — ' + item.title, 'var(--cc-amber)');
            }
        }

        for (i = 0; i < (curr.resolved_tasks || []).length; i++) {
            item = curr.resolved_tasks[i];
            if (!prevResolved[item.id]) {
                newResolved[item.id] = true;
                pushToast('Resolved: ' + item.task_no + ' awaiting review', 'var(--cc-lavender)');
            }
        }

        if (curr.summary && prev.summary && curr.summary.completed_today > prev.summary.completed_today) {
            pushToast('Task verified and completed', 'var(--cc-emerald)');
        }

        return { newActive: newActive, changedActive: changedActive, newQueue: newQueue, newResolved: newResolved };
    }

    function renderAll(diff, isPageTurn) {
        var d = state.data || {};
        var sum = d.summary || {};

        animateKpi('kpi-open', sum.open || 0);
        animateKpi('kpi-assigned', sum.assigned || 0);
        animateKpi('kpi-in-progress', sum.in_progress || 0);
        animateKpi('kpi-resolved', sum.resolved || 0);
        animateKpi('kpi-completed', sum.completed_today || 0);
        animateKpi('kpi-reassign', sum.pending_reassignments || 0);
        setText('queue-pill', sum.open || 0);

        renderActive(d.active_tasks || [], diff, isPageTurn);
        renderQueue(d.queue_tasks || [], diff, isPageTurn);
        renderWorkload(d.workload || [], isPageTurn);
        renderResolved(d.resolved_tasks || [], diff);
        renderSchedules(d.upcoming_schedules || []);
        renderTicker(d.recent_activity || []);
    }

    function renderActive(items, diff, isPageTurn) {
        var box = document.getElementById('list-active');
        if (!box) return;
        var pg = paginate(items, 'active');
        setText('pg-active-label', pg.totalPages > 1 ? ('Page ' + pg.page + ' / ' + pg.totalPages) : (pg.total + ' active'));

        if (pg.slice.length === 0) {
            box.innerHTML = '<div style="color:var(--cc-muted);font-size:1rem;padding:1.5rem 0;">No active assigned or in-progress tasks.</div>';
            return;
        }

        var html = '';
        for (var i = 0; i < pg.slice.length; i++) {
            var t = pg.slice[i];
            var isProg = t.status === 'in_progress';
            var cls = 'cc-work-row' + (isProg ? ' is-prog' : '');
            if (isPageTurn) cls += ' cc-page-fade';
            else if (HIGHLIGHT_NEW && diff && diff.newActive[t.id]) cls += ' cc-enter cc-highlight';
            else if (HIGHLIGHT_NEW && diff && diff.changedActive[t.id]) cls += ' cc-highlight';

            var assignees = (t.assignees && t.assignees.length) ? t.assignees.join(', ') : '—';
            var badgeStyle = isProg
                ? 'background:rgba(251,146,60,0.16);color:var(--cc-orange);border:1px solid rgba(251,146,60,0.38);'
                : 'background:rgba(56,189,248,0.14);color:var(--cc-cyan);border:1px solid rgba(56,189,248,0.35);';

            var dot = isProg ? '<span class="cc-pulse-dot" style="display:inline-block;height:0.45rem;width:0.45rem;border-radius:9999px;background:var(--cc-orange);margin-right:0.35rem;"></span>' : '';

            html += '<div class="' + cls + '">' +
                '<div style="min-width:0;flex:1;">' +
                    '<div style="display:flex;align-items:center;gap:0.55rem;">' +
                        '<span class="cc-mono-id" style="color:' + (isProg ? 'var(--cc-orange)' : 'var(--cc-cyan)') + ';">' + esc(t.task_no) + '</span>' +
                        '<span class="cc-task-title">' + esc(t.title) + '</span>' +
                    '</div>' +
                    '<div class="cc-sub" style="margin-top:0.15rem;">' + esc(t.department) + ' &middot; ' + esc(assignees) + '</div>' +
                '</div>' +
                '<span style="flex-shrink:0;border-radius:9999px;padding:0.25rem 0.65rem;font-size:0.78rem;font-weight:700;display:inline-flex;align-items:center;' + badgeStyle + '">' +
                    dot + esc(t.status_label) +
                '</span>' +
            '</div>';
        }
        box.innerHTML = html;
    }

    function renderQueue(items, diff, isPageTurn) {
        var box = document.getElementById('list-queue');
        if (!box) return;
        var pg = paginate(items, 'queue');
        setText('pg-queue-label', pg.totalPages > 1 ? ('Page ' + pg.page + ' / ' + pg.totalPages) : '');

        if (pg.slice.length === 0) {
            box.innerHTML = '<div style="color:var(--cc-muted);font-size:0.95rem;padding:1rem 0;">Queue is clear.</div>';
            return;
        }

        var html = '';
        for (var i = 0; i < pg.slice.length; i++) {
            var t = pg.slice[i];
            var cls = isPageTurn ? 'cc-page-fade' : ((HIGHLIGHT_NEW && diff && diff.newQueue[t.id]) ? 'cc-enter cc-highlight' : '');
            html += '<div class="' + cls + '" style="background:var(--cc-surface);border-left:3px solid var(--cc-amber);border-radius:0.5rem;padding:0.45rem 0.7rem;flex-shrink:0;">' +
                '<div style="display:flex;align-items:center;gap:0.45rem;">' +
                    '<span class="cc-mono-id" style="color:var(--cc-amber);font-size:0.8rem;">' + esc(t.task_no) + '</span>' +
                    '<span class="cc-task-title" style="font-size:1.02rem;">' + esc(t.title) + '</span>' +
                '</div>' +
                '<div class="cc-sub" style="font-size:0.82rem;margin-top:2px;">' + esc(t.department) + ' &middot; ' + esc(t.category) + '</div>' +
            '</div>';
        }
        box.innerHTML = html;
    }

    function renderWorkload(items, isPageTurn) {
        var box = document.getElementById('list-workload');
        if (!box) return;
        var pg = paginate(items, 'workload');
        setText('pg-workload-label', pg.totalPages > 1 ? ('Page ' + pg.page + ' / ' + pg.totalPages) : '');

        if (pg.slice.length === 0) {
            box.innerHTML = '<div style="color:var(--cc-muted);font-size:0.95rem;padding:1rem 0;">No active users.</div>';
            return;
        }

        var maxTotal = 1;
        for (var m = 0; m < items.length; m++) {
            if (items[m].total > maxTotal) maxTotal = items[m].total;
        }

        var html = '';
        for (var i = 0; i < pg.slice.length; i++) {
            var u = pg.slice[i];
            var pctAssigned = Math.round((u.assigned / maxTotal) * 100);
            var pctProg = Math.round((u.in_progress / maxTotal) * 100);
            var cls = isPageTurn ? 'cc-page-fade' : '';

            html += '<div class="' + cls + '" style="background:var(--cc-surface);border-radius:0.5rem;padding:0.42rem 0.7rem;flex-shrink:0;">' +
                '<div style="display:flex;align-items:center;justify-content:space-between;gap:0.5rem;font-size:0.95rem;">' +
                    '<span style="font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' + esc(u.name) + ' <span style="color:var(--cc-muted);font-weight:400;font-size:0.78rem;">(' + esc(u.role) + ')</span></span>' +
                    '<span style="font-family:var(--cc-font-mono);font-size:0.88rem;font-weight:700;flex-shrink:0;">' + u.total + ' <span style="color:var(--cc-muted);font-weight:400;font-size:0.76rem;">(' + u.assigned + 'A/' + u.in_progress + 'P)</span></span>' +
                '</div>' +
                '<div style="height:6px;border-radius:9999px;margin-top:5px;background:var(--cc-border);display:flex;overflow:hidden;">' +
                    '<div class="cc-bar-fill" style="height:100%;width:' + pctAssigned + '%;background:var(--cc-cyan);"></div>' +
                    '<div class="cc-bar-fill" style="height:100%;width:' + pctProg + '%;background:var(--cc-orange);"></div>' +
                '</div>' +
            '</div>';
        }
        box.innerHTML = html;
    }

    function renderResolved(items, diff) {
        var box = document.getElementById('list-resolved');
        if (!box) return;
        setText('resolved-pill', items.length > 0 ? (items.length + ' pending') : '');

        if (items.length === 0) {
            box.innerHTML = '<div style="color:var(--cc-muted);font-size:0.92rem;padding:0.75rem 0;">No tasks awaiting verification.</div>';
            return;
        }

        var limit = Math.min(items.length, 4);
        var html = '';
        for (var i = 0; i < limit; i++) {
            var t = items[i];
            var cls = (HIGHLIGHT_NEW && diff && diff.newResolved[t.id]) ? 'cc-enter cc-highlight' : '';
            html += '<div class="' + cls + '" style="background:var(--cc-surface);border-left:3px solid var(--cc-lavender);border-radius:0.5rem;padding:0.42rem 0.65rem;flex-shrink:0;">' +
                '<div style="display:flex;align-items:center;gap:0.45rem;">' +
                    '<span class="cc-mono-id" style="color:var(--cc-lavender);font-size:0.78rem;">' + esc(t.task_no) + '</span>' +
                    '<span class="cc-task-title" style="font-size:0.96rem;">' + esc(t.title) + '</span>' +
                '</div>' +
                '<div class="cc-sub" style="font-size:0.78rem;margin-top:2px;">By ' + esc(t.resolved_by) + ' &rarr; Verify: ' + esc(t.owner) + '</div>' +
            '</div>';
        }
        box.innerHTML = html;
    }

    function renderSchedules(items) {
        var box = document.getElementById('list-schedules');
        if (!box) return;
        if (items.length === 0) {
            setText('next-sched-countdown', '');
            box.innerHTML = '<div style="color:var(--cc-muted);font-size:0.92rem;padding:0.75rem 0;">No upcoming schedules.</div>';
            return;
        }

        updateScheduleCountdown();
        var limit = Math.min(items.length, 4);
        var html = '';
        for (var i = 0; i < limit; i++) {
            var s = items[i];
            var isNearest = i === 0;
            html += '<div style="background:var(--cc-surface);border-left:3px solid ' + (isNearest ? 'var(--cc-cyan)' : 'var(--cc-border)') + ';border-radius:0.5rem;padding:0.42rem 0.65rem;flex-shrink:0;">' +
                '<div style="display:flex;align-items:center;justify-content:space-between;gap:0.4rem;">' +
                    '<span class="cc-task-title" style="font-size:0.95rem;">' + esc(s.title) + '</span>' +
                    '<span style="font-size:0.72rem;font-weight:700;color:var(--cc-cyan);flex-shrink:0;">' + esc(s.frequency) + '</span>' +
                '</div>' +
                '<div class="cc-sub" style="font-size:0.78rem;margin-top:2px;">' + esc(s.day) + ' ' + esc(s.date) + ' ' + esc(s.time) + ' &middot; ' + esc((s.assignees || []).join(', ')) + '</div>' +
            '</div>';
        }
        box.innerHTML = html;
    }

    function updateScheduleCountdown() {
        var el = document.getElementById('next-sched-countdown');
        var list = (state.data && state.data.upcoming_schedules) || [];
        if (!el || list.length === 0 || !list[0].next_run_iso) return;
        var target = Date.parse(list[0].next_run_iso);
        var now = Date.now() + state.serverOffsetMs;
        var diffMin = Math.max(0, Math.round((target - now) / 60000));
        if (diffMin < 60) {
            el.textContent = 'Next in ' + diffMin + 'm';
        } else {
            var h = Math.floor(diffMin / 60);
            var m = diffMin % 60;
            el.textContent = 'Next in ' + h + 'h ' + m + 'm';
        }
    }

    function renderTicker(items) {
        var box = document.getElementById('cc-ticker');
        if (!box) return;
        if (!items || items.length === 0) {
            box.innerHTML = '<span style="color:var(--cc-muted);">Waiting for operational events...</span>';
            return;
        }
        if (state.tickerIdx >= items.length) state.tickerIdx = 0;
        var a = items[state.tickerIdx];
        var color = 'var(--cc-cyan)';
        if (a.event_type === 'completed') color = 'var(--cc-emerald)';
        else if (a.event_type === 'started') color = 'var(--cc-orange)';
        else if (a.event_type === 'resolved') color = 'var(--cc-lavender)';
        else if (a.event_type === 'reassignment_requested') color = 'var(--cc-rose)';
        else if (a.event_type === 'created') color = 'var(--cc-amber)';

        box.innerHTML = '<div class="cc-ticker-item" style="display:flex;align-items:center;gap:0.65rem;overflow:hidden;white-space:nowrap;">' +
            '<span class="cc-mono-id" style="color:' + color + ';">' + esc(a.task_no) + '</span>' +
            '<span style="font-weight:600;">' + esc(a.actor) + '</span>' +
            '<span style="color:var(--cc-muted);overflow:hidden;text-overflow:ellipsis;">' + esc(a.summary) + '</span>' +
            '<span style="color:var(--cc-muted);font-size:0.8rem;flex-shrink:0;">&middot; ' + esc(a.time) + '</span>' +
        '</div>';
    }

    function setConnectionStatus(ok, label) {
        var pill = document.getElementById('cc-conn-pill');
        var dot = document.getElementById('cc-conn-dot');
        var lbl = document.getElementById('cc-conn-label');
        if (!pill || !dot || !lbl) return;

        if (ok) {
            pill.style.background = 'rgba(52, 211, 153, 0.14)';
            pill.style.borderColor = 'rgba(52, 211, 153, 0.35)';
            pill.style.color = '#34D399';
            dot.style.background = '#34D399';
            lbl.innerHTML = 'LIVE &middot; Synced ' + esc(label);
        } else {
            pill.style.background = 'rgba(251, 113, 133, 0.16)';
            pill.style.borderColor = 'rgba(251, 113, 133, 0.4)';
            pill.style.color = '#FB7185';
            dot.style.background = '#FB7185';
            lbl.innerHTML = 'CONNECTION LOST &middot; Last: ' + esc(label);
        }
    }

    function fetchSnapshot() {
        if (state.inFlight) return;
        state.inFlight = true;

        var xhr = new XMLHttpRequest();
        xhr.open('GET', DATA_URL, true);
        xhr.timeout = 10000;
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.onreadystatechange = function () {
            if (xhr.readyState !== 4) return;
            state.inFlight = false;
            if (xhr.status >= 200 && xhr.status < 300) {
                try {
                    var payload = JSON.parse(xhr.responseText);
                    var diff = detectChanges(state.data, payload);
                    state.prev = state.data;
                    state.data = payload;
                    if (payload.generated_at_iso) {
                        var parsed = Date.parse(payload.generated_at_iso);
                        if (!isNaN(parsed)) state.serverOffsetMs = parsed - Date.now();
                    }
                    renderAll(diff, false);
                    setConnectionStatus(true, payload.generated_at_label || '');
                } catch (e) {
                    setConnectionStatus(false, (state.data && state.data.generated_at_label) || '—');
                }
            } else {
                setConnectionStatus(false, (state.data && state.data.generated_at_label) || '—');
            }
        };
        xhr.ontimeout = function () {
            state.inFlight = false;
            setConnectionStatus(false, (state.data && state.data.generated_at_label) || '—');
        };
        xhr.onerror = function () {
            state.inFlight = false;
            setConnectionStatus(false, (state.data && state.data.generated_at_label) || '—');
        };
        xhr.send();
    }

    function updateClock() {
        var clockEl = document.getElementById('cc-clock');
        if (!clockEl) return;
        var now = new Date(Date.now() + state.serverOffsetMs);
        var utcMs = now.getTime() + (now.getTimezoneOffset() * 60000);
        var bdt = new Date(utcMs + (6 * 3600000));
        var h = bdt.getHours();
        var m = bdt.getMinutes();
        var s = bdt.getSeconds();
        var ampm = h >= 12 ? 'PM' : 'AM';
        h = h % 12;
        if (h === 0) h = 12;
        clockEl.textContent = (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s + ' ' + ampm;
        updateScheduleCountdown();
    }

    function rotateContent() {
        state.pages.active++;
        state.pages.queue++;
        state.pages.workload++;
        state.tickerIdx++;
        renderActive((state.data && state.data.active_tasks) || [], null, true);
        renderQueue((state.data && state.data.queue_tasks) || [], null, true);
        renderWorkload((state.data && state.data.workload) || [], true);
        renderTicker((state.data && state.data.recent_activity) || []);
    }

    window.toggleCommandFullscreen = function () {
        var doc = document;
        var el = doc.documentElement;
        if (!doc.fullscreenElement && el.requestFullscreen) {
            el.requestFullscreen().catch(function () {});
        } else if (doc.exitFullscreen) {
            doc.exitFullscreen().catch(function () {});
        }
    };

    var fsBtn = document.getElementById('cc-fs-btn');
    if (fsBtn && document.documentElement.requestFullscreen) {
        fsBtn.style.display = 'inline-block';
    }

    var resizeTimer = null;
    window.addEventListener('resize', function () {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(function () {
            computePageSizes();
            renderAll(null, false);
        }, 150);
    });

    computePageSizes();
    renderAll(null, false);
    updateClock();
    setInterval(updateClock, 1000);
    setInterval(fetchSnapshot, REFRESH_MS);
    setInterval(rotateContent, ROTATE_MS);
})();
</script>
</body>
</html>
