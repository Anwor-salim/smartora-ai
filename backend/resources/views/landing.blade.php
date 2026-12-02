<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SmartOra AI — منصة الأتمتة الذكية للعيادات والمتاجر</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('app-icon.svg') }}">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #F6F7F9;
            --surface: #FFFFFF;
            --surface-soft: #F1F5F9;
            --charcoal: #181A1F;
            --charcoal-2: #1F2227;
            --text: #181A1F;
            --muted: #475569;
            --subtle: #64748B;
            --border: #E2E8F0;
            --emerald: #10B981;
            --emerald-dark: #059669;
            --emerald-soft: #ECFDF5;
            --sky: #0284C7;
            --sky-soft: #F0F9FF;
            --amber-soft: #FFFBEB;
            --amber-text: #B45309;
            --indigo-soft: #EEF2FF;
            --indigo-text: #4F46E5;
            --radius: 1rem;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }
        html { scroll-behavior: smooth; overflow-x: clip; }
        body {
            font-family: 'Cairo', system-ui, -apple-system, sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.65;
            overflow-x: clip;
        }
        a { color: inherit; text-decoration: none; }
        .container { width: 100%; max-width: 1220px; margin: 0 auto; padding-inline: 1.25rem; }

        /* Navbar */
        .navbar {
            position: sticky;
            top: 0;
            z-index: 50;
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid var(--border);
        }
        .nav-inner { display: flex; align-items: center; justify-content: space-between; gap: 1rem; height: 72px; }
        .brand { display: flex; align-items: center; gap: 0.7rem; font-weight: 800; }
        .brand-icon {
            width: 38px; height: 38px; border-radius: 12px;
            background: linear-gradient(135deg, #10B981, #059669);
            color: #fff; display: flex; align-items: center; justify-content: center;
            box-shadow: 0 6px 14px -4px rgba(16, 185, 129, 0.45); flex-shrink: 0;
        }
        .brand-title { font-size: 1.15rem; font-weight: 900; line-height: 1.2; }
        .brand-title span { color: var(--emerald-dark); }
        .brand-sub { font-size: 0.72rem; color: var(--subtle); font-weight: 600; }
        .nav-links { display: none; align-items: center; gap: 1.4rem; font-size: 0.9rem; font-weight: 700; color: var(--muted); }
        .nav-links a:hover { color: var(--emerald-dark); }
        .nav-actions { display: flex; align-items: center; gap: 0.6rem; }

        /* Buttons */
        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 0.45rem;
            padding: 0.62rem 1.15rem; border-radius: 0.75rem; font-weight: 800; font-size: 0.88rem;
            border: 1px solid transparent; cursor: pointer; transition: all 0.18s ease; font-family: inherit;
        }
        .btn-primary {
            background: var(--emerald); color: #fff;
            box-shadow: 0 8px 18px -6px rgba(16, 185, 129, 0.45);
        }
        .btn-primary:hover { background: var(--emerald-dark); transform: translateY(-1px); }
        .btn-secondary { background: #fff; color: var(--text); border-color: var(--border); }
        .btn-secondary:hover { background: var(--surface-soft); border-color: #CBD5E1; }
        .btn-dark { background: var(--charcoal); color: #fff; }
        .btn-dark:hover { background: #2A2E35; }
        .btn-lg { padding: 0.85rem 1.5rem; font-size: 0.98rem; border-radius: 0.85rem; }

        /* Hero */
        .hero {
            padding: 3.5rem 0 3.25rem;
            background:
                radial-gradient(circle at 86% 12%, rgba(16, 185, 129, 0.12), transparent 36%),
                radial-gradient(circle at 12% 28%, rgba(2, 132, 199, 0.08), transparent 36%);
        }
        .hero-grid { display: grid; grid-template-columns: 1fr; gap: 2.5rem; align-items: center; }
        .hero-badge {
            display: inline-flex; align-items: center; gap: 0.5rem;
            padding: 0.35rem 0.9rem; border-radius: 999px;
            background: var(--emerald-soft); color: var(--emerald-dark);
            border: 1px solid #A7F3D0; font-size: 0.8rem; font-weight: 800; margin-bottom: 1rem;
        }
        .hero-title {
            font-size: clamp(1.95rem, 3.6vw, 2.9rem);
            font-weight: 900; line-height: 1.25; color: var(--charcoal); margin-bottom: 1rem;
        }
        .hero-title span { color: var(--emerald-dark); }
        .hero-desc { font-size: 1.02rem; color: var(--muted); margin-bottom: 1.65rem; max-width: 600px; font-weight: 500; }
        .hero-ctas { display: flex; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1.5rem; }
        .hero-trust { display: flex; flex-wrap: wrap; gap: 1.15rem; font-size: 0.84rem; color: var(--subtle); font-weight: 700; }
        .hero-trust span { display: inline-flex; align-items: center; gap: 0.35rem; }

        /* Interactive Demo Card */
        .demo-card {
            background: #fff; border: 1px solid var(--border); border-radius: 1.25rem;
            box-shadow: 0 24px 48px -20px rgba(24, 26, 31, 0.2); overflow: hidden;
        }
        .demo-head {
            background: var(--charcoal-2); color: #fff; padding: 0.9rem 1.15rem;
            display: flex; align-items: center; justify-content: space-between; gap: 0.75rem;
        }
        .demo-head-user { display: flex; align-items: center; gap: 0.65rem; }
        .demo-avatar {
            width: 36px; height: 36px; border-radius: 11px; background: var(--emerald);
            display: flex; align-items: center; justify-content: center; font-weight: 900; color: #fff;
        }
        .demo-tabs {
            display: flex; gap: 0.4rem; padding: 0.65rem 1rem; background: #F8FAFC;
            border-bottom: 1px solid var(--border); overflow-x: auto;
        }
        .demo-tab {
            padding: 0.38rem 0.85rem; border-radius: 999px; font-size: 0.78rem; font-weight: 800;
            border: 1px solid var(--border); background: #fff; color: var(--muted);
            cursor: pointer; transition: all 0.15s ease; font-family: inherit; white-space: nowrap;
        }
        .demo-tab.active { background: var(--emerald); color: #fff; border-color: var(--emerald); }
        .chat-body {
            background: #EFEAE2; padding: 1.15rem; display: flex; flex-direction: column; gap: 0.75rem; min-height: 220px;
        }
        .bubble {
            max-width: 88%; padding: 0.68rem 0.95rem; border-radius: 0.9rem;
            font-size: 0.86rem; line-height: 1.6; box-shadow: 0 1px 2px rgba(0, 0, 0, 0.06);
        }
        .bubble-user { align-self: flex-start; background: #D9FDD3; color: #0F172A; border-top-right-radius: 0.2rem; font-weight: 600; }
        .bubble-bot { align-self: flex-end; background: #FFFFFF; color: #0F172A; border-top-left-radius: 0.2rem; }
        .bubble-meta { font-size: 0.72rem; color: var(--emerald-dark); font-weight: 800; margin-bottom: 0.22rem; display: flex; align-items: center; gap: 0.3rem; }
        .demo-status {
            background: #fff; border-top: 1px solid var(--border); padding: 0.72rem 1rem;
            display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;
            font-size: 0.76rem; font-weight: 700; color: var(--emerald-dark);
        }

        /* Sections */
        .section { padding: 3.75rem 0; }
        .section-white { background: #fff; border-top: 1px solid var(--border); border-bottom: 1px solid var(--border); }
        .section-head { text-align: center; max-width: 700px; margin: 0 auto 2.25rem; }
        .section-kicker {
            display: inline-block; font-size: 0.78rem; font-weight: 800; color: var(--emerald-dark);
            background: var(--emerald-soft); padding: 0.25rem 0.85rem; border-radius: 999px; margin-bottom: 0.6rem;
        }
        .section-title { font-size: clamp(1.5rem, 2.5vw, 2.1rem); font-weight: 900; margin-bottom: 0.5rem; color: var(--charcoal); }
        .section-subtitle { color: var(--muted); font-size: 0.96rem; font-weight: 500; }

        /* Features */
        .features-grid { display: grid; grid-template-columns: 1fr; gap: 1.15rem; }
        .feature-card {
            background: var(--bg); border: 1px solid var(--border); border-radius: var(--radius);
            padding: 1.35rem; transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
        }
        .feature-card:hover { transform: translateY(-2px); border-color: #A7F3D0; box-shadow: 0 12px 24px -12px rgba(15, 23, 42, 0.12); }
        .feature-icon {
            width: 42px; height: 42px; border-radius: 12px; display: flex; align-items: center;
            justify-content: center; margin-bottom: 0.85rem;
        }
        .feature-card h3 { font-size: 1rem; font-weight: 800; margin-bottom: 0.35rem; color: var(--charcoal); }
        .feature-card p { font-size: 0.86rem; color: var(--muted); }

        /* Industries */
        .industries-grid { display: grid; grid-template-columns: 1fr; gap: 1rem; }
        .industry-card {
            background: #fff; border: 1px solid var(--border); border-radius: var(--radius);
            padding: 1.25rem; display: flex; flex-direction: column; justify-content: space-between; gap: 0.9rem;
            transition: transform 0.18s ease, border-color 0.18s ease;
        }
        .industry-card:hover { transform: translateY(-2px); border-color: var(--emerald); }
        .pill-row { display: flex; flex-wrap: wrap; gap: 0.35rem; }
        .pill { font-size: 0.72rem; font-weight: 700; padding: 0.18rem 0.55rem; border-radius: 0.45rem; }
        .pill-sky { background: var(--sky-soft); color: var(--sky); }
        .pill-emerald { background: var(--emerald-soft); color: var(--emerald-dark); }
        .pill-slate { background: var(--surface-soft); color: var(--muted); }

        /* Steps */
        .steps-grid { display: grid; grid-template-columns: 1fr; gap: 1.15rem; }
        .step-card {
            background: var(--bg); border: 1px solid var(--border); border-radius: var(--radius);
            padding: 1.35rem; display: flex; align-items: flex-start; gap: 1rem;
        }
        .step-num {
            width: 36px; height: 36px; border-radius: 50%; background: var(--emerald); color: #fff;
            font-weight: 900; display: flex; align-items: center; justify-content: center; flex-shrink: 0;
        }

        /* Pricing & Clinic Calculator */
        .calc-card {
            background: #fff; border: 1.5px solid #D1FAE5; border-radius: 1.25rem;
            padding: 1.35rem 1.5rem; margin-bottom: 1.75rem;
            box-shadow: 0 18px 36px -24px rgba(16, 185, 129, 0.28);
            display: grid; grid-template-columns: 1fr; gap: 1.25rem; align-items: center;
        }
        .calc-controls { display: flex; flex-direction: column; gap: 0.7rem; }
        .calc-top-row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.6rem; }
        .calc-stepper { display: inline-flex; align-items: center; gap: 0.5rem; background: var(--surface-soft); padding: 0.3rem; border-radius: 0.8rem; border: 1px solid var(--border); }
        .calc-step-btn {
            width: 32px; height: 32px; border: none; border-radius: 0.6rem; background: #fff;
            color: var(--text); font-weight: 900; font-size: 1rem; cursor: pointer;
            box-shadow: 0 2px 6px rgba(15,23,42,0.06); transition: background 0.15s ease;
        }
        .calc-step-btn:hover { background: var(--emerald); color: #fff; }
        .calc-count-val { min-width: 72px; text-align: center; font-weight: 900; font-size: 0.95rem; color: var(--text); }
        .calc-range { width: 100%; accent-color: var(--emerald); cursor: pointer; height: 6px; }
        .calc-tier-pills { display: flex; flex-wrap: wrap; gap: 0.45rem; }
        .calc-tier-pill {
            border: 1px solid var(--border); background: #F8FAFC; color: var(--muted);
            padding: 0.28rem 0.7rem; border-radius: 999px; font-size: 0.76rem; font-weight: 800; cursor: pointer;
        }
        .calc-tier-pill.active { background: var(--emerald-soft); border-color: var(--emerald); color: var(--emerald-dark); }
        .calc-summary {
            background: linear-gradient(135deg, #181A1F, #1F2937); color: #fff;
            border-radius: 1rem; padding: 1.15rem 1.25rem; display: flex; flex-wrap: wrap;
            align-items: center; justify-content: space-between; gap: 1rem;
        }
        .calc-stat-grid { display: flex; flex-wrap: wrap; gap: 1.15rem; align-items: baseline; }
        .calc-stat-label { font-size: 0.72rem; color: #94A3B8; font-weight: 700; display: block; }
        .calc-stat-val { font-size: 1.05rem; font-weight: 900; }
        .calc-total-val { font-size: 1.65rem; font-weight: 900; color: #34D399; line-height: 1.1; }

        .pricing-grid { display: grid; grid-template-columns: 1fr; gap: 1.15rem; align-items: stretch; }
        .plan-card {
            background: #fff; border: 1.5px solid var(--border); border-radius: 1.2rem; padding: 1.45rem;
            display: flex; flex-direction: column; justify-content: space-between; position: relative;
            transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
        }
        .plan-card:hover { transform: translateY(-3px); box-shadow: 0 18px 34px -18px rgba(15, 23, 42, 0.16); }
        .plan-card.highlighted { border-color: var(--emerald); box-shadow: 0 22px 42px -18px rgba(16, 185, 129, 0.30); }
        .plan-card.vip-card { border-color: #181A1F; background: linear-gradient(180deg, #FFFFFF 0%, #F8FAFC 100%); box-shadow: 0 20px 38px -20px rgba(24, 26, 31, 0.25); }
        .plan-badge {
            display: inline-block; font-size: 0.74rem; font-weight: 800; padding: 0.24rem 0.72rem;
            border-radius: 999px; margin-bottom: 0.7rem; background: var(--surface-soft); color: var(--muted);
        }
        .plan-card.highlighted .plan-badge { background: var(--emerald); color: #fff; }
        .plan-card[data-plan="free_trial"] .plan-badge { background: var(--sky-soft); color: var(--sky); }
        .plan-card[data-plan="clinics_1_5"] .plan-badge { background: var(--emerald-soft); color: var(--emerald-dark); }
        .plan-card.vip-card .plan-badge { background: #181A1F; color: #34D399; }
        .plan-name { font-size: 1.16rem; font-weight: 900; color: var(--text); }
        .plan-tier-range { font-size: 0.85rem; font-weight: 800; color: var(--emerald-dark); margin-top: 0.15rem; }
        .plan-duration { font-size: 0.78rem; color: var(--subtle); margin-bottom: 0.8rem; }
        .plan-price-row { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0.45rem; margin-bottom: 0.25rem; }
        .plan-price { font-size: 2.05rem; font-weight: 900; color: var(--text); line-height: 1.1; }
        .plan-price-unit { font-size: 0.82rem; font-weight: 800; color: var(--muted); }
        .plan-old-price { font-size: 0.94rem; color: #94A3B8; text-decoration: line-through; font-weight: 800; }
        .plan-extra-discount {
            display: inline-block; font-size: 0.74rem; font-weight: 900; padding: 0.18rem 0.6rem;
            border-radius: 0.5rem; margin-bottom: 0.45rem;
            background: #ECFDF5; color: #047857; border: 1px solid #A7F3D0;
        }
        .plan-card.vip-card .plan-extra-discount { background: #EEF2FF; color: #4338CA; border-color: #C7D2FE; }
        .plan-per { font-size: 0.82rem; font-weight: 700; color: var(--emerald-dark); margin-bottom: 0.25rem; }
        .plan-saving { font-size: 0.77rem; color: var(--subtle); margin-bottom: 1rem; padding-bottom: 0.85rem; border-bottom: 1px solid var(--border); }
        .plan-features { list-style: none; display: flex; flex-direction: column; gap: 0.52rem; margin-bottom: 1.35rem; font-size: 0.83rem; color: var(--muted); }
        .plan-features li { display: flex; align-items: flex-start; gap: 0.45rem; }
        .plan-features li::before { content: '✓'; color: var(--emerald-dark); font-weight: 900; flex-shrink: 0; }
        .negotiate-bar {
            margin-top: 1.5rem; padding: 1.15rem 1.4rem; border-radius: var(--radius);
            background: linear-gradient(135deg, #ECFDF5, #F0F9FF); border: 1px solid #A7F3D0;
            display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem;
        }

        /* Registration */
        .register-grid { display: grid; grid-template-columns: 1fr; gap: 1.75rem; align-items: start; }
        .register-info-card, .register-form-card {
            background: #fff; border: 1px solid var(--border); border-radius: 1.15rem; padding: 1.6rem;
        }
        .register-form-card { box-shadow: 0 18px 36px -22px rgba(15, 23, 42, 0.16); }
        .form-grid { display: grid; grid-template-columns: 1fr; gap: 0.95rem; }
        .form-group label { display: block; font-size: 0.84rem; font-weight: 800; margin-bottom: 0.35rem; color: var(--text); }
        .form-control {
            width: 100%; padding: 0.62rem 0.85rem; border-radius: 0.7rem; border: 1px solid #CBD5E1;
            background: #F8FAFC; font-family: inherit; font-size: 0.9rem; color: var(--text);
            transition: border-color 0.15s ease, background 0.15s ease;
        }
        .form-control:focus { outline: none; border-color: var(--emerald); background: #fff; box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.14); }

        /* Joined Country Code + Phone Control */
        .phone-group {
            display: flex; direction: ltr; align-items: stretch; border: 1px solid #CBD5E1;
            border-radius: 0.7rem; overflow: hidden; background: #F8FAFC;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .phone-group:focus-within {
            border-color: var(--emerald); background: #fff; box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.14);
        }
        .phone-cc {
            border: none; border-right: 1px solid #CBD5E1; background: #F1F5F9; padding: 0.62rem 0.55rem;
            font-family: inherit; font-size: 0.82rem; font-weight: 700; color: var(--charcoal);
            max-width: 138px; cursor: pointer;
        }
        .phone-cc:focus { outline: none; }
        .phone-input {
            flex: 1; min-width: 0; border: none; background: transparent; padding: 0.62rem 0.8rem;
            font-family: inherit; font-size: 0.9rem; font-weight: 600; color: var(--text); direction: ltr;
        }
        .phone-input:focus { outline: none; }
        .phone-preview {
            margin-top: 0.25rem; font-size: 0.74rem; font-weight: 700; color: var(--emerald-dark);
            direction: ltr; text-align: left; min-height: 1rem;
        }

        .alert-error {
            background: #FEF2F2; border: 1px solid #FECACA; color: #991B1B;
            border-radius: 0.85rem; padding: 0.9rem 1.1rem; margin-bottom: 1.1rem; font-size: 0.85rem;
        }
        .alert-error ul { padding-right: 1.1rem; list-style: disc; }
        .success-box {
            background: #ECFDF5; border: 1.5px solid #6EE7B7; border-radius: 1.15rem; padding: 1.85rem; text-align: center;
        }

        .footer { background: var(--charcoal); color: #CBD5E1; padding: 2rem 0; font-size: 0.86rem; }
        .footer-inner { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; }
        .footer-links { display: flex; flex-wrap: wrap; gap: 1.25rem; }
        .footer-links a:hover { color: #fff; }

        @media (min-width: 768px) {
            .nav-links { display: flex; }
            .features-grid { grid-template-columns: repeat(2, 1fr); }
            .industries-grid { grid-template-columns: repeat(2, 1fr); }
            .steps-grid { grid-template-columns: repeat(3, 1fr); }
            .pricing-grid { grid-template-columns: repeat(2, 1fr); }
            .form-grid { grid-template-columns: repeat(2, 1fr); }
            .form-full { grid-column: span 2; }
        }

        @media (min-width: 1024px) {
            .hero-grid { grid-template-columns: 1.1fr 0.9fr; }
            .features-grid { grid-template-columns: repeat(4, 1fr); }
            .industries-grid { grid-template-columns: repeat(4, 1fr); }
            .calc-card { grid-template-columns: 1.05fr 0.95fr; }
            .pricing-grid { grid-template-columns: repeat(4, 1fr); }
            .register-grid { grid-template-columns: 0.88fr 1.12fr; }
        }
    </style>
</head>
<body>

    <!-- Navbar -->
    <header class="navbar">
        <div class="container nav-inner">
            <a href="{{ url('/') }}" class="brand">
                <div class="brand-icon">
                    <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                    </svg>
                </div>
                <div>
                    <div class="brand-title">SmartOra <span>AI</span></div>
                    <div class="brand-sub">أتمتة خدمة العملاء والمبيعات</div>
                </div>
            </a>

            <nav class="nav-links">
                <a href="#features">المميزات</a>
                <a href="#industries">القطاعات</a>
                <a href="#how-it-works">كيف يعمل</a>
                <a href="#pricing">الباقات والأسعار</a>
                <a href="#register">إنشاء حساب</a>
            </nav>

            <div class="nav-actions">
                @auth
                    <a href="{{ auth()->user()->isSuperAdmin() ? url('/admin') : url('/company') }}" class="btn btn-primary">
                        الذهاب إلى لوحة التحكم
                    </a>
                @else
                    <a href="{{ url('/login') }}" class="btn btn-secondary">تسجيل الدخول</a>
                    <a href="#register" class="btn btn-primary">ابدأ شهرك المجاني</a>
                @endauth
            </div>
        </div>
    </header>

    <!-- Hero -->
    <section class="hero">
        <div class="container hero-grid">
            <div>
                <div class="hero-badge">
                    <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.3" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                    </svg>
                    <span>أتمتة ذكية 24/7 على واتساب وإنستقرام وماسنجر</span>
                </div>
                <h1 class="hero-title">
                    حوّل رسائل <span>واتساب وإنستقرام وماسنجر</span> إلى حجوزات وطلبات فورية
                </h1>
                <p class="hero-desc">
                    ارفع ملفات أسعارك وخدماتك (Excel أو CSV أو PDF)، ليقوم SmartOra AI بالرد الدقيق على عملائك، تأكيد حجوزات المواعيد مع Google Sheets، تسجيل الطلبات والشكاوى، والتقاط العملاء المحتملين تلقائياً.
                </p>

                <div class="hero-ctas">
                    <a href="#register" onclick="selectPlan('free_trial')" class="btn btn-primary btn-lg">
                        ابدأ شهراً مجاناً الآن
                    </a>
                    <a href="#pricing" class="btn btn-secondary btn-lg">
                        استعرض الباقات والأسعار
                    </a>
                </div>

                <div class="hero-trust">
                    <span>✓ شهر تجريبي مجاني بالكامل</span>
                    <span>✓ تفعيل وحدات حسب مجال منشأتك</span>
                    <span>✓ الأسعار قابلة للنقاش</span>
                </div>
            </div>

            <div class="demo-card">
                <div class="demo-head">
                    <div class="demo-head-user">
                        <div class="demo-avatar">S</div>
                        <div>
                            <div style="font-weight:800;font-size:0.94rem;">مساعد SmartOra AI المباشر</div>
                            <div style="font-size:0.74rem;color:#6EE7B7;">● متصل بملف المعرفة ووحدات الأتمتة</div>
                        </div>
                    </div>
                    <span style="font-size:0.72rem;background:rgba(255,255,255,0.12);padding:0.2rem 0.65rem;border-radius:999px;font-weight:700;">مباشر 24/7</span>
                </div>

                <div class="demo-tabs">
                    <button type="button" class="demo-tab active" onclick="switchDemoTab('booking', this)">حجز موعد + Sheets</button>
                    <button type="button" class="demo-tab" onclick="switchDemoTab('order', this)">تأكيد طلب شراء</button>
                    <button type="button" class="demo-tab" onclick="switchDemoTab('complaint', this)">تذكرة شكوى</button>
                </div>

                <div class="chat-body" id="demo-chat-body">
                    <div class="bubble bubble-user">
                        السلام عليكم، أبغى حجز موعد كشف أسنان غداً الساعة 5 مساءً باسم خالد سعيد.
                    </div>
                    <div class="bubble bubble-bot">
                        <div class="bubble-meta">SmartOra AI · حجز تلقائي</div>
                        أهلاً أ. خالد! تم تثبيت موعدك غداً الساعة <strong>5:00 مساءً</strong> بنجاح.<br>
                        رقم الحجز: <strong>#APT-408</strong> — ستصلك رسالة تذكير قبل الموعد.
                    </div>
                </div>

                <div class="demo-status" id="demo-status-bar">
                    <span>✓ تمت مزامنة الموعد تلقائياً مع Google Sheets</span>
                    <span style="color:var(--subtle);">واتساب · إنستقرام · ماسنجر</span>
                </div>
            </div>
        </div>
    </section>

    <!-- Features & Modules -->
    <section id="features" class="section section-white">
        <div class="container">
            <div class="section-head">
                <span class="section-kicker">ماذا نقدم لمنشأتك؟</span>
                <h2 class="section-title">قنوات متكاملة ووحدات تشغيل ذكية في منصة واحدة</h2>
                <p class="section-subtitle">فعّل القنوات والوحدات التي تناسب نشاطك فقط، واطلب إضافة أي ميزة جديدة بضغطة زر.</p>
            </div>

            <div class="features-grid">
                <div class="feature-card">
                    <div class="feature-icon" style="background:#ECFDF5;color:#059669;">
                        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                    </div>
                    <h3>واتساب (QR و Meta Cloud)</h3>
                    <p>اربط رقم منشأتك في ثوانٍ عبر الباركود أو عبر API الرسمي من Meta للرد الفوري.</p>
                </div>

                <div class="feature-card">
                    <div class="feature-icon" style="background:#FDF2F8;color:#DB2777;">
                        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1"/></svg>
                    </div>
                    <h3>إنستقرام DM والتعليقات</h3>
                    <p>رد آلي على رسائل الخاص والستوري، وتحويل تعليقات المنشورات إلى محادثات خاصة.</p>
                </div>

                <div class="feature-card">
                    <div class="feature-icon" style="background:#F0F9FF;color:#0284C7;">
                        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/></svg>
                    </div>
                    <h3>ماسنجر فيسبوك</h3>
                    <p>ربط رسمي لصفحة فيسبوك للرد التلقائي على رسائل الصفحة وتعليقات الزبائن.</p>
                </div>

                <div class="feature-card">
                    <div class="feature-icon" style="background:#EEF2FF;color:#4F46E5;">
                        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path stroke-linecap="round" stroke-linejoin="round" d="M16 2v4M8 2v4M3 10h18"/></svg>
                    </div>
                    <h3>الحجوزات + Google Sheets</h3>
                    <p>تأكيد الحجوزات والمواعيد بسعة يومية محددة وترحيل تلقائي ومزامنة فورية مع Google Sheets.</p>
                </div>

                <div class="feature-card">
                    <div class="feature-icon" style="background:#FFFBEB;color:#D97706;">
                        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4zM3 6h18M16 10a4 4 0 01-8 0"/></svg>
                    </div>
                    <h3>إدارة الطلبات والمبيعات</h3>
                    <p>استقبال طلبات الشراء من المحادثة تلقائياً ومتابعة التجهيز والتوصيل مع إشعار العميل.</p>
                </div>

                <div class="feature-card">
                    <div class="feature-icon" style="background:#FFF1F2;color:#E11D48;">
                        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                    </div>
                    <h3>الشكاوى والتذاكر</h3>
                    <p>التقاط شكاوى العملاء تلقائياً بإصدار رقم تذكرة وتحديث العميل فور حلها.</p>
                </div>

                <div class="feature-card">
                    <div class="feature-icon" style="background:#ECFDF5;color:#059669;">
                        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path stroke-linecap="round" stroke-linejoin="round" d="M19 8v6M22 11h-6"/></svg>
                    </div>
                    <h3>العملاء المحتملون (Leads)</h3>
                    <p>تجميع بيانات المهتمين وطلبات عروض الأسعار وإدارة مراحل المتابعة البيعية.</p>
                </div>

                <div class="feature-card">
                    <div class="feature-icon" style="background:#F1F5F9;color:#334155;">
                        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    </div>
                    <h3>ملفات الأسعار والمحاكي</h3>
                    <p>قراءة ملفات Excel و CSV و PDF مع محاكي اختبار مباشر وتحويل سلس للدعم البشري.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Industries Showcase -->
    <section id="industries" class="section">
        <div class="container">
            <div class="section-head">
                <span class="section-kicker">مصممة لمجالك</span>
                <h2 class="section-title">قوالب جاهزة لكل نشاط تجاري</h2>
                <p class="section-subtitle">اختر مجال منشأتك عند التسجيل ليتم تهيئة القنوات والوحدات المناسبة لك تلقائياً.</p>
            </div>

            @php
                $channelLabels = collect($channels)->pluck('label', 'key')->all();
                $moduleLabels = collect($modules)->pluck('label', 'key')->all();
            @endphp

            <div class="industries-grid">
                @foreach($industries as $ind)
                    <div class="industry-card">
                        <div style="display:flex;flex-direction:column;gap:0.65rem;">
                            <h3 style="font-size:0.98rem;font-weight:900;color:var(--charcoal);">{{ $ind['label'] }}</h3>
                            <div class="pill-row">
                                @foreach(($ind['channels'] ?? []) as $cKey)
                                    <span class="pill pill-sky">{{ $channelLabels[$cKey] ?? $cKey }}</span>
                                @endforeach
                            </div>
                            <div class="pill-row">
                                @forelse(($ind['modules'] ?? []) as $mKey)
                                    <span class="pill pill-emerald">{{ $moduleLabels[$mKey] ?? $mKey }}</span>
                                @empty
                                    <span class="pill pill-slate">تخصيص حسب الطلب</span>
                                @endforelse
                            </div>
                        </div>

                        <a href="#register"
                           onclick="selectIndustry('{{ $ind['key'] }}')"
                           class="btn btn-secondary"
                           style="width:100%;font-size:0.82rem;padding:0.48rem 0.9rem;">
                            سجّل بهذا المجال
                        </a>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <!-- How It Works -->
    <section id="how-it-works" class="section section-white">
        <div class="container">
            <div class="section-head">
                <span class="section-kicker">آلية العمل</span>
                <h2 class="section-title">ابدأ في 3 خطوات واضحة</h2>
                <p class="section-subtitle">يتم مراجعة كل طلب تسجيل وتفعيله من إدارة المنصة لضمان جودة التشغيل وتجهيز الحساب.</p>
            </div>

            <div class="steps-grid">
                <div class="step-card">
                    <div class="step-num">1</div>
                    <div>
                        <h3 style="font-weight:800;margin-bottom:0.25rem;">أنشئ حساب منشأتك</h3>
                        <p style="font-size:0.86rem;color:var(--muted);">اختر المجال والباقة المناسبة (أو ابدأ بالشهر المجاني) وأدخل رقمك مع رمز الدولة.</p>
                    </div>
                </div>

                <div class="step-card">
                    <div class="step-num">2</div>
                    <div>
                        <h3 style="font-weight:800;margin-bottom:0.25rem;">اعتماد وتفعيل الإدارة</h3>
                        <p style="font-size:0.86rem;color:var(--muted);">يصل طلبك فوراً لإدارة المنصة لمراجعته وتفعيل اشتراكك وبوابة منشأتك المستقلة.</p>
                    </div>
                </div>

                <div class="step-card">
                    <div class="step-num">3</div>
                    <div>
                        <h3 style="font-weight:800;margin-bottom:0.25rem;">ارفع ملفاتك واربط قنواتك</h3>
                        <p style="font-size:0.86rem;color:var(--muted);">ارفع ملف الأسعار واربط واتساب أو إنستقرام أو ماسنجر ليبدأ البوت بالرد والأتمتة فوراً.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Pricing -->
    <section id="pricing" class="section">
        <div class="container">
            <div class="section-head">
                <span class="section-kicker">باقات العيادات · واتساب فقط</span>
                <h2 class="section-title">عروض باقات العيادات — بسعر $10 للعيادة وخصومات على الإجمالي والإضافات</h2>
                <p class="section-subtitle">
                    السعر الأصلي للعيادة الواحدة <strong style="text-decoration:line-through;color:#94A3B8;">$15 شهرياً</strong> — وعليها عرض <strong>$10 فقط لكل عيادة</strong> عبر <strong>واتساب فقط</strong> بكامل ميزات بكج العيادة المعتمد، مع خصم خاص عند طلب أي ميزة إضافية لاحقاً.
                </p>
            </div>

            <!-- Interactive Clinic Calculator -->
            <div class="calc-card" id="clinic-calculator">
                <div class="calc-controls">
                    <div class="calc-top-row">
                        <div>
                            <div style="font-weight:900;font-size:1rem;color:var(--text);">حاسبة عرض العيادات (واتساب فقط)</div>
                            <div style="font-size:0.8rem;color:var(--subtle);">اختر عدد العيادات لمعرفة السعر، خصم الإجمالي، ونسبة خصم الميزات الإضافية</div>
                        </div>
                        <div class="calc-stepper">
                            <button type="button" class="calc-step-btn" onclick="stepClinics(-1)" aria-label="نقص عيادة">−</button>
                            <span class="calc-count-val" id="calc-count-label">5 عيادات</span>
                            <button type="button" class="calc-step-btn" onclick="stepClinics(1)" aria-label="زيادة عيادة">+</button>
                        </div>
                    </div>
                    <input id="calc-clinics-range" type="range" min="1" max="25" value="5" class="calc-range" oninput="updateClinicCalculator(this.value)" />
                    <div class="calc-tier-pills">
                        <button type="button" class="calc-tier-pill active" data-tier="clinics_1_5" onclick="updateClinicCalculator(3)">1–5 عيادات ($10/عيادة · خصم إضافات 10%)</button>
                        <button type="button" class="calc-tier-pill" data-tier="clinics_1_10" onclick="updateClinicCalculator(8)">1–10 عيادات (خصم -$5 · خصم إضافات 25%)</button>
                        <button type="button" class="calc-tier-pill" data-tier="clinics_10_plus" onclick="updateClinicCalculator(12)">+10 عيادات (خصم -$7 · خصم إضافات 30%)</button>
                    </div>
                </div>

                <div class="calc-summary">
                    <div>
                        <span class="calc-stat-label">الباقة المطبقة تلقائياً</span>
                        <div id="calc-plan-name" style="font-weight:900;font-size:1.05rem;color:#fff;margin-bottom:0.65rem;">باقة العيادات (1 – 5 عيادات)</div>
                        <div class="calc-stat-grid">
                            <div>
                                <span class="calc-stat-label">الأصلي ($15×العدد)</span>
                                <span id="calc-original-total" class="calc-stat-val" style="color:#94A3B8;text-decoration:line-through;">$75</span>
                            </div>
                            <div>
                                <span class="calc-stat-label">العرض ($10×العدد)</span>
                                <span id="calc-offer-subtotal" class="calc-stat-val">$50</span>
                            </div>
                            <div>
                                <span class="calc-stat-label">خصم الإجمالي</span>
                                <span id="calc-extra-discount" class="calc-stat-val" style="color:#6EE7B7;">$0</span>
                            </div>
                            <div>
                                <span class="calc-stat-label">خصم أي ميزة إضافية</span>
                                <span id="calc-addon-discount" class="calc-stat-val" style="color:#6EE7B7;">10%</span>
                            </div>
                        </div>
                    </div>

                    <div style="text-align:left;min-width:155px;">
                        <span class="calc-stat-label">الصافي النهائي شهرياً</span>
                        <div id="calc-net-total" class="calc-total-val">$50</div>
                        <div id="calc-savings-note" style="font-size:0.75rem;color:#A7F3D0;font-weight:800;margin-bottom:0.65rem;">توفير $25 شهرياً</div>
                        <a href="#register" id="calc-apply-btn" onclick="applyCalculatorToForm()" class="btn btn-primary" style="width:100%;padding:0.5rem 0.9rem;font-size:0.82rem;">
                            اعتمد الباقة وسجّل الآن
                        </a>
                    </div>
                </div>
            </div>

            <div class="pricing-grid">
                @foreach($plans as $plan)
                    <div class="plan-card {{ $plan['highlighted'] ? 'highlighted' : '' }} {{ !empty($plan['vip']) ? 'vip-card' : '' }}" data-plan="{{ $plan['key'] }}">
                        <div>
                            <span class="plan-badge">{{ $plan['discount_badge'] }}</span>
                            <h3 class="plan-name">{{ $plan['name'] }}</h3>
                            <div class="plan-tier-range">{{ $plan['tier_range'] }}</div>
                            <div class="plan-duration">{{ $plan['duration_label'] }}</div>

                            <div class="plan-price-row">
                                <span class="plan-price">{{ $plan['price_display'] }}</span>
                                <span class="plan-price-unit">{{ $plan['price_unit'] }}</span>
                                <span class="plan-old-price">${{ $plan['original_per_clinic'] }}</span>
                            </div>

                            @if(!empty($plan['extra_discount_badge']))
                                <span class="plan-extra-discount">{{ $plan['extra_discount_badge'] }}</span>
                            @endif

                            <div class="plan-per">{{ $plan['per_month_note'] }}</div>
                            <div class="plan-saving">{{ $plan['savings_text'] }}</div>

                            @if(!empty($plan['addon_discount_percent']) && $plan['addon_discount_percent'] > 0)
                                <div style="margin-bottom:0.9rem;padding:0.65rem 0.8rem;border-radius:0.75rem;background:var(--emerald-soft);border:1px solid #A7F3D0;">
                                    <div style="font-size:0.73rem;font-weight:800;color:var(--subtle);">ميزة إضافية عند الطلب لاحقاً</div>
                                    <div style="font-size:0.95rem;font-weight:900;color:var(--emerald-dark);">خصم {{ $plan['addon_discount_percent'] }}% لأي ميزة جديدة</div>
                                </div>
                            @endif

                            <ul class="plan-features">
                                @foreach($plan['features'] as $feature)
                                    <li>{{ $feature }}</li>
                                @endforeach
                            </ul>
                        </div>

                        <a href="#register"
                           onclick="selectPlan('{{ $plan['key'] }}', {{ $plan['default_clinics'] }})"
                           class="btn {{ ($plan['highlighted'] || !empty($plan['vip'])) ? ($plan['highlighted'] ? 'btn-primary' : 'btn-dark') : 'btn-secondary' }}"
                           style="width:100%;">
                            {{ $plan['cta'] }}
                        </a>
                    </div>
                @endforeach
            </div>

            <div class="negotiate-bar">
                <div>
                    <div style="font-weight:800;font-size:1.02rem;color:var(--text);">
                        كل الباقات موحّدة بكامل بكج العيادة على واتساب — والأسعار قابلة للنقاش
                    </div>
                    <div style="font-size:0.86rem;color:var(--muted);">
                        يمكن لأي عيادة طلب ميزات أو قنوات إضافية لاحقاً من لوحة التحكم بخصم 10% أو 25% أو 30% حسب باقتها.
                    </div>
                </div>

                <a href="https://wa.me/{{ $salesWhatsapp }}?text={{ urlencode('مرحباً، أرغب في الاستفسار ومناقشة باقات العيادات (واتساب) في منصة SmartOra AI.') }}"
                   target="_blank"
                   rel="noopener"
                   class="btn btn-dark">
                    تواصل عبر واتساب لمناقشة السعر
                </a>
            </div>
        </div>
    </section>

    <!-- Registration Section -->
    <section id="register" class="section section-white">
        <div class="container">
            <div class="section-head">
                <span class="section-kicker">إنشاء حساب منشأة</span>
                <h2 class="section-title">سجّل شركتك الآن وابدأ تجربة الأتمتة الذكية</h2>
                <p class="section-subtitle">بعد إرسال الطلب يتم مراجعته وتفعيله من قبل الأدمن لتتمكن من الدخول إلى لوحة التحكم.</p>
            </div>

            @if(session('registration_success'))
                @php($reg = session('registration_success'))
                <div class="success-box">
                    <h3 style="font-size:1.3rem;font-weight:900;color:#065F46;margin-bottom:0.5rem;">
                        تم استلام طلب تسجيل منشأة "{{ $reg['company_name'] }}" بنجاح!
                    </h3>
                    <p style="font-size:0.95rem;color:#047857;max-width:640px;margin:0 auto 1rem;">
                        حسابك الآن <strong>بانتظار موافقة وتفعيل الإدارة (الأدمن)</strong> على باقة <strong>{{ $reg['plan_label'] }}</strong>.
                        بمجرد التفعيل، يمكنك تسجيل الدخول باستخدام البريد <strong>{{ $reg['email'] }}</strong>.
                    </p>
                    <div style="display:flex;flex-wrap:wrap;justify-content:center;gap:0.75rem;">
                        <a href="https://wa.me/{{ $salesWhatsapp }}?text={{ urlencode('مرحباً، قمت بتسجيل منشأة جديدة (' . $reg['company_name'] . ') على باقة ' . $reg['plan_label'] . ' وأرجو تفعيل الحساب.') }}"
                           target="_blank"
                           rel="noopener"
                           class="btn btn-primary">
                            تواصل لتسريع التفعيل عبر واتساب
                        </a>
                        <a href="{{ url('/login') }}" class="btn btn-secondary">
                            صفحة دخول الشركات
                        </a>
                    </div>
                </div>
            @else
                <div class="register-grid">
                    <div class="register-info-card">
                        <h3 style="font-size:1.08rem;font-weight:800;margin-bottom:0.65rem;">ملاحظات هامة عند التسجيل</h3>
                        <ul class="plan-features" style="margin-bottom:1.25rem;">
                            <li>يتم إنشاء الحساب فوراً بحالة <strong>بانتظار التفعيل</strong> لحين مراجعة الإدارة.</li>
                            <li>لن يتم احتساب مدة الاشتراك إلا من لحظة اعتماد وتفعيل الأدمن لحسابك.</li>
                            <li>تُجهّز القنوات والوحدات تلقائياً حسب مجال نشاطك الذي تختاره.</li>
                            <li>الباقة التجريبية تمنحك <strong>شهراً مجاناً</strong> كاملاً لاختبار الخدمة.</li>
                        </ul>

                        <div style="padding:1rem;border-radius:0.85rem;background:var(--surface-soft);border:1px solid var(--border);font-size:0.86rem;">
                            <div style="font-weight:800;margin-bottom:0.25rem;">هل لديك استفسار قبل التسجيل؟</div>
                            <div style="color:var(--muted);margin-bottom:0.65rem;">يسعدنا الرد عليك ومناقشة الباقة الأنسب لنشاطك عبر الواتساب.</div>
                            <a href="https://wa.me/{{ $salesWhatsapp }}?text={{ urlencode('مرحباً، أود الاستفسار عن التسجيل في منصة SmartOra AI.') }}"
                               target="_blank"
                               rel="noopener"
                               class="btn btn-secondary"
                               style="width:100%;">
                                تواصل مع المبيعات (واتساب)
                            </a>
                        </div>
                    </div>

                    <div class="register-form-card">
                        @if($errors->any())
                            <div class="alert-error">
                                <div style="font-weight:800;margin-bottom:0.35rem;">يرجى مراجعة الحقول التالية:</div>
                                <ul>
                                    @foreach($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <form method="POST" action="{{ route('company.register.submit') }}">
                            @csrf
                            <div class="form-grid">
                                <div class="form-group">
                                    <label for="company_name">اسم الشركة / المتجر / المنشأة *</label>
                                    <input id="company_name" name="company_name" type="text" required class="form-control" value="{{ old('company_name') }}" placeholder="مثال: شركة النور التجارية">
                                </div>

                                <div class="form-group">
                                    <label for="owner_name">اسم المسؤول *</label>
                                    <input id="owner_name" name="owner_name" type="text" required class="form-control" value="{{ old('owner_name') }}" placeholder="مثال: أحمد محمد">
                                </div>

                                <div class="form-group">
                                    <label for="industry_type">مجال نشاط المنشأة *</label>
                                    @php($currentIndustry = old('industry_type', 'clinic'))
                                    <select id="industry_type" name="industry_type" class="form-control">
                                        @foreach($industries as $ind)
                                            <option value="{{ $ind['key'] }}" {{ $currentIndustry === $ind['key'] ? 'selected' : '' }}>{{ $ind['label'] }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label for="email">البريد الإلكتروني للدخول *</label>
                                    <input id="email" name="email" type="email" required class="form-control" value="{{ old('email') }}" placeholder="info@company.com" dir="ltr">
                                </div>

                                <div class="form-group">
                                    <label for="phone">رقم الهاتف للتواصل *</label>
                                    @php($oldPhoneCc = old('phone_country_code', '967'))
                                    <div class="phone-group">
                                        <select id="phone_country_code" name="phone_country_code" class="phone-cc" aria-label="رمز الدولة للهاتف">
                                            @foreach($countries as $c)
                                                <option value="{{ $c['code'] }}" data-placeholder="{{ $c['placeholder'] }}" {{ $oldPhoneCc === $c['code'] ? 'selected' : '' }}>
                                                    +{{ $c['code'] }} {{ $c['name'] }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <input id="phone" name="phone" type="tel" inputmode="tel" required class="phone-input" value="{{ old('phone') }}" placeholder="771234567" data-cc-target="phone_country_code" data-preview="phone_preview">
                                    </div>
                                    <div id="phone_preview" class="phone-preview"></div>
                                </div>

                                <div class="form-group">
                                    <label for="whatsapp_number">رقم واتساب البوت (اختياري)</label>
                                    @php($oldWaCc = old('whatsapp_country_code', '967'))
                                    <div class="phone-group">
                                        <select id="whatsapp_country_code" name="whatsapp_country_code" class="phone-cc" aria-label="رمز الدولة للواتساب">
                                            @foreach($countries as $c)
                                                <option value="{{ $c['code'] }}" data-placeholder="{{ $c['placeholder'] }}" {{ $oldWaCc === $c['code'] ? 'selected' : '' }}>
                                                    +{{ $c['code'] }} {{ $c['name'] }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <input id="whatsapp_number" name="whatsapp_number" type="tel" inputmode="tel" class="phone-input" value="{{ old('whatsapp_number') }}" placeholder="يمكنك إضافته لاحقاً" data-cc-target="whatsapp_country_code" data-preview="whatsapp_preview">
                                    </div>
                                    <div id="whatsapp_preview" class="phone-preview"></div>
                                </div>

                                <div class="form-group">
                                    <label for="subscription_plan">الباقة المطلوبة *</label>
                                    @php($currentPlan = old('subscription_plan', $selectedPlan))
                                    <select id="subscription_plan" name="subscription_plan" class="form-control" required onchange="syncPlanAndClinics()">
                                        <option value="free_trial" {{ $currentPlan === 'free_trial' ? 'selected' : '' }}>الباقة التجريبية — شهر مجاناً (واتساب · $0)</option>
                                        <option value="clinics_1_5" {{ $currentPlan === 'clinics_1_5' ? 'selected' : '' }}>1–5 عيادات (واتساب) — $10/عيادة + خصم إضافات 10%</option>
                                        <option value="clinics_1_10" {{ $currentPlan === 'clinics_1_10' ? 'selected' : '' }}>1–10 عيادات (واتساب) — خصم -$5 إجمالي + إضافات 25%</option>
                                        <option value="clinics_10_plus" {{ $currentPlan === 'clinics_10_plus' ? 'selected' : '' }}>+10 عيادات (واتساب) — خصم -$7 إجمالي + إضافات 30%</option>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label for="clinics_count">عدد العيادات / الفروع *</label>
                                    <input id="clinics_count" name="clinics_count" type="number" min="1" max="500" class="form-control" value="{{ old('clinics_count', 1) }}" oninput="syncFormPricePreview()" placeholder="مثال: 5">
                                    <div id="form_price_preview" style="margin-top:0.25rem;font-size:0.76rem;font-weight:800;color:var(--emerald-dark);"></div>
                                </div>

                                <div class="form-group">
                                    <label for="password">كلمة المرور *</label>
                                    <input id="password" name="password" type="password" required minlength="6" class="form-control" placeholder="6 أحرف على الأقل" dir="ltr">
                                </div>

                                <div class="form-group">
                                    <label for="password_confirmation">تأكيد كلمة المرور *</label>
                                    <input id="password_confirmation" name="password_confirmation" type="password" required minlength="6" class="form-control" placeholder="أعد كتابة كلمة المرور" dir="ltr">
                                </div>

                                <div class="form-group form-full">
                                    <label for="notes">ملاحظات أو طلب نقاش حول السعر (اختياري)</label>
                                    <textarea id="notes" name="notes" rows="2" class="form-control" placeholder="مثال: أرغب في مناقشة باقة متعددة الفروع...">{{ old('notes') }}</textarea>
                                </div>

                                <div class="form-group form-full">
                                    <button type="submit" class="btn btn-primary btn-lg" style="width:100%;">
                                        إرسال طلب التسجيل (بانتظار تفعيل الأدمن)
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            @endif
        </div>
    </section>

    <!-- Footer -->
    <footer class="footer">
        <div class="container footer-inner">
            <div>
                <strong style="color:#fff;">SmartOra AI</strong> — منصة الأتمتة الذكية لخدمة العملاء والمبيعات
            </div>
            <div class="footer-links">
                <a href="{{ url('/login') }}">دخول الشركات</a>
                <a href="{{ url('/admin') }}">دخول الإدارة</a>
                <a href="{{ url('/privacy') }}">سياسة الخصوصية</a>
                <a href="{{ url('/terms') }}">شروط الاستخدام</a>
                <a href="https://wa.me/{{ $salesWhatsapp }}" target="_blank" rel="noopener">واتساب المبيعات</a>
            </div>
        </div>
    </footer>

    <script>
        const demoScenarios = {
            booking: {
                user: 'السلام عليكم، أبغى حجز موعد كشف أسنان غداً الساعة 5 مساءً باسم خالد سعيد.',
                meta: 'SmartOra AI · حجز تلقائي',
                bot: 'أهلاً أ. خالد! تم تثبيت موعدك غداً الساعة <strong>5:00 مساءً</strong> بنجاح.<br>رقم الحجز: <strong>#APT-408</strong> — ستصلك رسالة تذكير قبل الموعد.',
                status: '✓ تمت مزامنة الموعد تلقائياً مع Google Sheets',
            },
            order: {
                user: 'أبغى أطلب عدد 2 علبة قهوة مختصة التوصيل إلى المكلا حي السلام، جوالي 771234567.',
                meta: 'SmartOra AI · إدارة الطلبات',
                bot: 'تم تسجيل طلبك بنجاح!<br>رقم الطلب: <strong>#ORD-1042</strong> · الإجمالي: <strong>14,000 ريال</strong>.<br>جاري التجهيز وسيتم إشعارك فور تسليمه للمندوب.',
                status: '✓ تم إنشاء الطلب #ORD-1042 في لوحة المنشأة',
            },
            complaint: {
                user: 'الطلب رقم 981 وصل ناقص قطعة، أرجو المتابعة بسرعة.',
                meta: 'SmartOra AI · الشكاوى والتذاكر',
                bot: 'نعتذر لك عن هذا الخلل! تم رفع تذكرة متابعة فورية.<br>رقم التذكرة: <strong>#TKT-209</strong> · الأولوية: <strong>عالية</strong>.<br>سيتواصل معك فريق الدعم خلال دقائق.',
                status: '✓ تم فتح التذكرة #TKT-209 وتنبيه الإدارة',
            },
        };

        function switchDemoTab(key, btn) {
            const s = demoScenarios[key];
            if (!s) return;
            document.querySelectorAll('.demo-tab').forEach(el => el.classList.remove('active'));
            if (btn) btn.classList.add('active');
            const body = document.getElementById('demo-chat-body');
            const status = document.getElementById('demo-status-bar');
            if (body) {
                body.innerHTML =
                    '<div class="bubble bubble-user">' + s.user + '</div>' +
                    '<div class="bubble bubble-bot"><div class="bubble-meta">' + s.meta + '</div>' + s.bot + '</div>';
            }
            if (status) {
                status.firstElementChild.textContent = s.status;
            }
        }

        function computeTierForCount(count) {
            const n = Math.max(1, Math.min(500, parseInt(count, 10) || 1));
            let key = 'clinics_1_5';
            let name = 'باقة العيادات (1 – 5 عيادات · واتساب فقط)';
            let discount = 0;
            let addonPct = 10;

            if (n >= 11) {
                key = 'clinics_10_plus';
                name = 'باقة المجمعات (+10 عيادات · واتساب فقط)';
                discount = 7;
                addonPct = 30;
            } else if (n >= 6) {
                key = 'clinics_1_10';
                name = 'باقة المراكز (1 – 10 عيادات · واتساب فقط)';
                discount = 5;
                addonPct = 25;
            }

            const original = n * 15;
            const offerSubtotal = n * 10;
            const net = Math.max(0, offerSubtotal - discount);
            const saved = Math.max(0, original - net);

            return { n, key, name, discount, addonPct, original, offerSubtotal, net, saved };
        }

        function updateClinicCalculator(val) {
            const range = document.getElementById('calc-clinics-range');
            const countLabel = document.getElementById('calc-count-label');
            const planNameEl = document.getElementById('calc-plan-name');
            const origEl = document.getElementById('calc-original-total');
            const subEl = document.getElementById('calc-offer-subtotal');
            const discEl = document.getElementById('calc-extra-discount');
            const addonEl = document.getElementById('calc-addon-discount');
            const netEl = document.getElementById('calc-net-total');
            const saveEl = document.getElementById('calc-savings-note');

            const calc = computeTierForCount(val);
            if (range) range.value = String(Math.min(25, calc.n));
            if (countLabel) countLabel.textContent = calc.n + (calc.n === 1 ? ' عيادة' : (calc.n === 2 ? ' عيادتان' : (calc.n <= 10 ? ' عيادات' : ' عيادة')));
            if (planNameEl) planNameEl.textContent = calc.name;
            if (origEl) origEl.textContent = '$' + calc.original;
            if (subEl) subEl.textContent = '$' + calc.offerSubtotal;
            if (discEl) discEl.textContent = calc.discount > 0 ? '-$' + calc.discount : '$0';
            if (addonEl) addonEl.textContent = calc.addonPct + '%';
            if (netEl) netEl.textContent = '$' + calc.net;
            if (saveEl) saveEl.textContent = 'توفير $' + calc.saved + ' شهرياً مقارنة بالسعر الأصلي';

            document.querySelectorAll('.calc-tier-pill').forEach(btn => {
                btn.classList.toggle('active', btn.dataset.tier === calc.key);
            });
        }

        function stepClinics(delta) {
            const range = document.getElementById('calc-clinics-range');
            const cur = parseInt(range ? range.value : '5', 10) || 5;
            updateClinicCalculator(Math.max(1, Math.min(25, cur + delta)));
        }

        function applyCalculatorToForm() {
            const range = document.getElementById('calc-clinics-range');
            const calc = computeTierForCount(range ? range.value : 5);
            selectPlan(calc.key, calc.n);
        }

        function syncFormPricePreview() {
            const select = document.getElementById('subscription_plan');
            const countInput = document.getElementById('clinics_count');
            const preview = document.getElementById('form_price_preview');
            if (!select || !countInput || !preview) return;

            const planKey = select.value;
            const n = Math.max(1, parseInt(countInput.value, 10) || 1);

            if (planKey === 'free_trial') {
                preview.textContent = 'التكلفة: مجاناً لأول 30 يوماً (عيادة واحدة)';
                return;
            }

            let discount = 0;
            let addonPct = 10;
            if (planKey === 'clinics_1_10') { discount = 5; addonPct = 25; }
            if (planKey === 'clinics_10_plus') { discount = 7; addonPct = 30; }

            const net = Math.max(0, (n * 10) - discount);
            const orig = n * 15;
            preview.textContent = `الصافي: $${net} شهرياً بدلاً من $${orig} (واتساب فقط · خصم إضافات ${addonPct}%)` + (discount > 0 ? ` — خصم -$${discount} من الإجمالي` : '');
        }

        function syncPlanAndClinics() {
            const select = document.getElementById('subscription_plan');
            const countInput = document.getElementById('clinics_count');
            if (!select || !countInput) return;

            const v = select.value;
            const cur = parseInt(countInput.value, 10) || 1;
            if (v === 'free_trial') countInput.value = '1';
            if (v === 'clinics_1_5' && cur > 5) countInput.value = '5';
            if (v === 'clinics_1_10' && (cur < 1 || cur > 10)) countInput.value = '8';
            if (v === 'clinics_10_plus' && cur <= 10) countInput.value = '11';
            syncFormPricePreview();
        }

        function selectPlan(planKey, defaultClinics) {
            const select = document.getElementById('subscription_plan');
            const countInput = document.getElementById('clinics_count');
            if (select) select.value = planKey;
            if (countInput && defaultClinics) countInput.value = String(defaultClinics);
            syncFormPricePreview();
        }

        function selectIndustry(industryKey) {
            const select = document.getElementById('industry_type');
            if (select) select.value = industryKey;
        }

        function toAsciiDigits(val) {
            return String(val || '')
                .replace(/[٠-٩]/g, d => String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)))
                .replace(/[۰-۹]/g, d => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)));
        }

        function bindCountryPhone(input) {
            const ccSelect = document.getElementById(input.dataset.ccTarget);
            const previewEl = document.getElementById(input.dataset.preview);
            if (!ccSelect) return;

            const codes = Array.from(ccSelect.options)
                .map(o => o.value)
                .sort((a, b) => b.length - a.length);

            const updateView = () => {
                let raw = toAsciiDigits(input.value).trim();
                const hasIntlPrefix = raw.startsWith('+') || raw.startsWith('00');
                let digits = raw.replace(/\D/g, '');
                if (hasIntlPrefix && digits.startsWith('00')) {
                    digits = digits.slice(2);
                }

                if (hasIntlPrefix && digits.length >= 6) {
                    const matched = codes.find(c => digits.startsWith(c));
                    if (matched) {
                        ccSelect.value = matched;
                        let local = digits.slice(matched.length).replace(/^0+/, '');
                        input.value = local;
                        digits = local;
                    }
                } else {
                    const cleanDigits = raw.replace(/\D/g, '');
                    if (input.value !== cleanDigits) {
                        input.value = cleanDigits;
                    }
                    digits = cleanDigits;
                }

                const cc = ccSelect.value;
                let local = digits;
                if (local.startsWith(cc) && local.length >= cc.length + 7) {
                    local = local.slice(cc.length);
                }
                local = local.replace(/^0+/, '');

                if (previewEl) {
                    previewEl.textContent = local ? ('الصيغة الدولية: +' + cc + local) : '';
                }
            };

            const syncPlaceholder = () => {
                const opt = ccSelect.options[ccSelect.selectedIndex];
                if (opt && opt.dataset.placeholder && input.id === 'phone') {
                    input.placeholder = opt.dataset.placeholder;
                }
            };

            input.addEventListener('input', updateView);
            ccSelect.addEventListener('change', () => {
                syncPlaceholder();
                updateView();
            });
            syncPlaceholder();
            updateView();
        }

        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('input[data-cc-target]').forEach(bindCountryPhone);
            updateClinicCalculator(5);
            syncFormPricePreview();
            @if(!empty($scrollToRegister) || $errors->any() || session('registration_success'))
                const el = document.getElementById('register');
                if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
            @endif
        });
    </script>
</body>
</html>
