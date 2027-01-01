{{-- Dashboard banners made by Nexora (App\Support\DashboardBanners). No close button. --}}
@php($dashboardBanners = \App\Support\DashboardBanners::forUser(auth()->user()))
@if ($dashboardBanners)
    @once
        <style>
            .nxb { position: relative; overflow: hidden; border-radius: 18px; padding: 22px 26px; margin-bottom: 20px; color: #fff;
                   font-family: inherit; box-shadow: 0 10px 30px -12px rgba(15, 23, 42, .45); isolation: isolate; }
            .nxb[lang="si"] { font-family: "Noto Sans Sinhala", "Iskoola Pota", "Nirmala UI", inherit; }
            .nxb-body { position: relative; z-index: 2; display: flex; gap: 18px; align-items: center; flex-wrap: wrap; }
            .nxb-icon { font-size: 2.6rem; line-height: 1; filter: drop-shadow(0 4px 10px rgba(0,0,0,.25)); }
            .nxb-text { flex: 1; min-width: 220px; }
            .nxb-title { margin: 0; font-size: 1.55rem; font-weight: 800; letter-spacing: .2px; text-shadow: 0 2px 12px rgba(0,0,0,.25); }
            .nxb-msg { margin: 6px 0 0; font-size: 1rem; opacity: .95; line-height: 1.55; }
            .nxb-from { margin-top: 8px; font-size: .8rem; opacity: .8; }
            .nxb-link { display: inline-block; background: rgba(255,255,255,.95); color: #0f172a !important; font-weight: 700; padding: 9px 18px;
                        border-radius: 999px; text-decoration: none; white-space: nowrap; }
            .nxb-link:hover { background: #fff; }
            .nxb-deco { position: absolute; inset: 0; z-index: 1; pointer-events: none; }

            /* New Year: night sky with bursts */
            .nxb-new_year { background: radial-gradient(circle at 20% 0%, #3b2a8a 0%, #1e1b4b 45%, #0b1026 100%); }
            .nxb-new_year .nxb-title { background: linear-gradient(90deg, #fde68a, #fbbf24, #f9a8d4); -webkit-background-clip: text; background-clip: text; color: transparent; }
            .nxb-new_year .nxb-deco i { position: absolute; width: 6px; height: 6px; border-radius: 50%; opacity: 0;
                box-shadow: 0 -28px 0 #fde68a, 20px -20px 0 #f472b6, 28px 0 0 #60a5fa, 20px 20px 0 #34d399, 0 28px 0 #fbbf24, -20px 20px 0 #f472b6, -28px 0 0 #a78bfa, -20px -20px 0 #fde68a;
                animation: nxb-burst 2.8s ease-out infinite; }
            .nxb-new_year .nxb-deco i:nth-child(1) { top: 28%; left: 72%; }
            .nxb-new_year .nxb-deco i:nth-child(2) { top: 62%; left: 86%; animation-delay: .9s; }
            .nxb-new_year .nxb-deco i:nth-child(3) { top: 20%; left: 92%; animation-delay: 1.7s; }
            .nxb-new_year .nxb-deco i:nth-child(4) { top: 72%; left: 70%; animation-delay: 2.3s; }
            .nxb-new_year .nxb-deco i:nth-child(5) { top: 44%; left: 64%; animation-delay: 1.2s; transform: scale(.7); }
            @keyframes nxb-burst { 0% { transform: scale(.1); opacity: 1; } 70% { opacity: .9; } 100% { transform: scale(1.6); opacity: 0; } }

            /* Sinhala & Tamil New Year: warm sunrise, flowers */
            .nxb-avurudu { background: linear-gradient(120deg, #b91c1c 0%, #ea580c 45%, #f59e0b 100%); }
            .nxb-avurudu .nxb-deco i { position: absolute; font-style: normal; font-size: 1.6rem; opacity: .35; animation: nxb-float 6s ease-in-out infinite; }
            .nxb-avurudu .nxb-deco i::before { content: "🌼"; }
            .nxb-avurudu .nxb-deco i:nth-child(1) { top: 10%; left: 70%; }
            .nxb-avurudu .nxb-deco i:nth-child(2) { top: 60%; left: 82%; animation-delay: 1.5s; }
            .nxb-avurudu .nxb-deco i:nth-child(3) { top: 25%; left: 92%; animation-delay: 3s; }
            .nxb-avurudu .nxb-deco i:nth-child(4) { top: 70%; left: 62%; animation-delay: 2.2s; }
            .nxb-avurudu .nxb-deco i:nth-child(5) { top: 38%; left: 74%; animation-delay: 4s; font-size: 1.1rem; }

            /* Vesak / Poson: soft night with glowing lanterns */
            .nxb-vesak { background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 55%, #312e81 100%); }
            .nxb-vesak .nxb-deco i { position: absolute; width: 22px; height: 28px; border-radius: 6px 6px 10px 10px; opacity: .85;
                background: radial-gradient(circle at 50% 40%, #fff7ed 0%, #fdba74 45%, #f97316 100%); box-shadow: 0 0 24px 8px rgba(251,146,60,.45);
                animation: nxb-glow 3s ease-in-out infinite alternate; }
            .nxb-vesak .nxb-deco i:nth-child(1) { top: 14%; left: 68%; }
            .nxb-vesak .nxb-deco i:nth-child(2) { top: 50%; left: 80%; animation-delay: .8s; background: radial-gradient(circle at 50% 40%, #fefce8, #fde047 45%, #eab308); box-shadow: 0 0 24px 8px rgba(250,204,21,.4); }
            .nxb-vesak .nxb-deco i:nth-child(3) { top: 20%; left: 91%; animation-delay: 1.6s; }
            .nxb-vesak .nxb-deco i:nth-child(4) { top: 64%; left: 60%; animation-delay: 2.1s; background: radial-gradient(circle at 50% 40%, #f0fdf4, #86efac 45%, #22c55e); box-shadow: 0 0 24px 8px rgba(74,222,128,.35); }
            .nxb-vesak .nxb-deco i:nth-child(5) { display: none; }
            @keyframes nxb-glow { from { opacity: .55; transform: translateY(0); } to { opacity: 1; transform: translateY(-6px); } }

            /* Christmas: green with falling snow */
            .nxb-christmas { background: linear-gradient(135deg, #14532d 0%, #166534 50%, #b91c1c 140%); }
            .nxb-christmas .nxb-deco i { position: absolute; top: -10px; width: 7px; height: 7px; border-radius: 50%; background: #fff; opacity: .8; animation: nxb-snow 7s linear infinite; }
            .nxb-christmas .nxb-deco i:nth-child(1) { left: 60%; }
            .nxb-christmas .nxb-deco i:nth-child(2) { left: 72%; animation-delay: 1.4s; width: 5px; height: 5px; }
            .nxb-christmas .nxb-deco i:nth-child(3) { left: 84%; animation-delay: 2.8s; }
            .nxb-christmas .nxb-deco i:nth-child(4) { left: 93%; animation-delay: 4.2s; width: 4px; height: 4px; }
            .nxb-christmas .nxb-deco i:nth-child(5) { left: 66%; animation-delay: 5.6s; }
            @keyframes nxb-snow { to { transform: translateY(190px); opacity: .1; } }

            /* Deepavali / Thai Pongal: deep purple and gold lamps */
            .nxb-deepavali { background: linear-gradient(135deg, #4c0519 0%, #7e22ce 60%, #c2410c 130%); }
            .nxb-deepavali .nxb-deco i { position: absolute; bottom: 12%; width: 10px; height: 16px; border-radius: 50% 50% 50% 50% / 60% 60% 40% 40%;
                background: radial-gradient(circle at 50% 70%, #fff7ed, #fbbf24 55%, #f97316); box-shadow: 0 0 18px 6px rgba(251,191,36,.55); animation: nxb-flicker 1.6s ease-in-out infinite alternate; }
            .nxb-deepavali .nxb-deco i:nth-child(1) { left: 64%; }
            .nxb-deepavali .nxb-deco i:nth-child(2) { left: 72%; animation-delay: .3s; }
            .nxb-deepavali .nxb-deco i:nth-child(3) { left: 80%; animation-delay: .6s; }
            .nxb-deepavali .nxb-deco i:nth-child(4) { left: 88%; animation-delay: .9s; }
            .nxb-deepavali .nxb-deco i:nth-child(5) { left: 95%; animation-delay: 1.2s; }
            @keyframes nxb-flicker { from { transform: scale(.9); opacity: .75; } to { transform: scale(1.1); opacity: 1; } }

            /* Plain: news / new feature */
            .nxb-plain { background: linear-gradient(120deg, #1d4ed8 0%, #4f46e5 60%, #7c3aed 100%); }
            .nxb-plain .nxb-deco { background: radial-gradient(circle at 90% 20%, rgba(255,255,255,.18) 0, transparent 40%), radial-gradient(circle at 75% 110%, rgba(255,255,255,.12) 0, transparent 45%); }
            .nxb-plain .nxb-deco i { display: none; }

            @keyframes nxb-float { 0%, 100% { transform: translateY(0) rotate(0); } 50% { transform: translateY(-10px) rotate(12deg); } }
            @media (prefers-reduced-motion: reduce) { .nxb .nxb-deco i { animation: none !important; opacity: .5; } }
            @media (max-width: 640px) { .nxb { padding: 18px; } .nxb-deco { opacity: .45; } .nxb-title { font-size: 1.25rem; } .nxb-icon { font-size: 2rem; } }
        </style>
    @endonce

    @php($icons = ['new_year' => '🎆', 'avurudu' => '🌅', 'vesak' => '🏮', 'christmas' => '🎄', 'deepavali' => '🪔', 'plain' => '✨'])
    @foreach ($dashboardBanners as $banner)
        @php($theme = array_key_exists($banner['theme'] ?? '', $icons) ? $banner['theme'] : 'plain')
        <div class="nxb nxb-{{ $theme }}" lang="{{ ($banner['language'] ?? 'en') === 'si' ? 'si' : 'en' }}" role="note">
            <div class="nxb-deco" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>
            <div class="nxb-body">
                <div class="nxb-icon" aria-hidden="true">{{ $icons[$theme] }}</div>
                <div class="nxb-text">
                    <h3 class="nxb-title">{{ $banner['title'] ?? '' }}</h3>
                    @if (!empty($banner['message']))
                        <p class="nxb-msg">{{ $banner['message'] }}</p>
                    @endif
                    @if ($theme !== 'plain')
                        <div class="nxb-from">— {{ \App\Support\InstituteInfo::name() }}</div>
                    @endif
                </div>
                @if (!empty($banner['safe_link']))
                    <a class="nxb-link" href="{{ $banner['safe_link'] }}">{{ $banner['link_text'] ?: (($banner['language'] ?? 'en') === 'si' ? 'බලන්න →' : 'Open →') }}</a>
                @endif
            </div>
        </div>
    @endforeach
@endif
