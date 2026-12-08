<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - {{ config('app.name', 'LINTAS') }}</title>
    <link rel="icon" href="{{ asset('assets/img/favicon.ico') }}" type="image/x-icon">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root {
            --mbkm-primary: #315A86;
            --mbkm-primary-hover: #244568;
            --mbkm-yellow: #E8C66A;
            --mbkm-yellow-soft: #FFF2C9;
            --mbkm-bg: #F3EDE2;
            --mbkm-blue-soft: #E2ECF7;
            --mbkm-white: #FFFAF2;
            --mbkm-text: #252D38;
            --mbkm-text-secondary: #465160;
            --mbkm-text-muted: #626A73;
            --mbkm-border: #DDD5C8;
            --mbkm-danger-soft: #FBE5E2;
            --mbkm-danger-hover: #B84339;
            --mbkm-radius-card: 16px;
            --mbkm-radius-control: 8px;
            --mbkm-motion: 180ms ease;
            --mbkm-font: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            min-height: 100vh;
            font-family: var(--mbkm-font);
            color: var(--mbkm-text);
            background:
                radial-gradient(circle at 15% 15%, rgba(49, 90, 134, 0.08), transparent 35%),
                radial-gradient(circle at 85% 85%, rgba(232, 198, 106, 0.12), transparent 35%),
                linear-gradient(135deg, #FFFAF2 0%, var(--mbkm-bg) 60%, var(--mbkm-bg) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
        }

        .login-shell {
            width: 100%;
            max-width: 440px;
        }

        .login-card {
            width: 100%;
            background: var(--mbkm-white);
            border: 1px solid var(--mbkm-border);
            border-top: 4px solid var(--mbkm-primary);
            border-radius: var(--mbkm-radius-card);
            box-shadow: 0 12px 36px rgba(39, 55, 75, 0.08);
            padding: 36px 36px 28px;
        }

        .brand-header {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 14px;
            margin-bottom: 24px;
        }

        .brand-logo-wrap {
            width: 52px;
            height: 52px;
            border-radius: 12px;
            background: var(--mbkm-yellow-soft);
            border: 1px solid var(--mbkm-yellow);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .brand-logo {
            width: 38px;
            height: 38px;
            object-fit: contain;
            display: block;
        }

        .brand-copy {
            text-align: left;
            min-width: 0;
        }

        .app-name {
            font-size: 1.05rem;
            font-weight: 700;
            color: var(--mbkm-primary);
            line-height: 1.25;
        }

        .app-subname {
            margin-top: 3px;
            font-size: 0.8rem;
            font-weight: 600;
            color: var(--mbkm-text-muted);
        }

        .login-title {
            font-size: 1.35rem;
            font-weight: 700;
            color: var(--mbkm-text);
            text-align: center;
            margin-bottom: 24px;
        }

        .error-box {
            background: var(--mbkm-danger-soft);
            border: 1px solid #F5C5BF;
            border-radius: var(--mbkm-radius-control);
            padding: 12px 14px;
            color: var(--mbkm-danger-hover);
            font-size: 0.86rem;
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin-bottom: 20px;
        }

        .form-group {
            margin-bottom: 18px;
        }

        .form-group label {
            display: block;
            font-size: 0.84rem;
            font-weight: 600;
            color: var(--mbkm-text);
            margin-bottom: 7px;
        }

        .input-box {
            display: flex;
            align-items: center;
            min-height: 48px;
            border: 1px solid var(--mbkm-border);
            border-radius: var(--mbkm-radius-control);
            background: var(--mbkm-white);
            padding: 0 14px;
            transition: border-color var(--mbkm-motion), box-shadow var(--mbkm-motion), background-color var(--mbkm-motion);
        }

        .input-box:focus-within {
            border-color: var(--mbkm-primary);
            background: var(--mbkm-white);
            box-shadow: 0 0 0 3px rgba(49, 90, 134, 0.16);
        }

        .input-box i {
            color: var(--mbkm-text-muted);
            font-size: 1rem;
            margin-right: 10px;
            flex-shrink: 0;
            transition: color var(--mbkm-motion);
        }

        .input-box:focus-within i {
            color: var(--mbkm-primary);
        }

        .input-box input {
            flex: 1;
            width: 100%;
            border: 0;
            outline: 0;
            background: transparent;
            color: var(--mbkm-text);
            font-family: var(--mbkm-font);
            font-size: 0.92rem;
            padding: 10px 0;
        }

        .input-box input::placeholder {
            color: var(--mbkm-text-muted);
            opacity: 0.85;
        }

        .btn-login {
            width: 100%;
            min-height: 48px;
            border: 0;
            border-bottom: 2px solid rgba(15, 30, 50, 0.35);
            border-radius: var(--mbkm-radius-control);
            background: var(--mbkm-primary);
            color: #FFFFFF;
            font-family: var(--mbkm-font);
            font-size: 0.95rem;
            font-weight: 700;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-top: 24px;
            box-shadow: 0 3px 8px rgba(49, 90, 134, 0.18);
            transition: background-color var(--mbkm-motion),
                        box-shadow var(--mbkm-motion),
                        transform var(--mbkm-motion);
        }

        .btn-login:hover {
            background: var(--mbkm-primary-hover);
            box-shadow: 0 6px 16px rgba(49, 90, 134, 0.28);
            transform: translateY(-2px);
        }

        .btn-login:active {
            transform: translateY(0);
            box-shadow: 0 2px 4px rgba(49, 90, 134, 0.14);
        }

        .btn-login:focus-visible {
            outline: 3px solid var(--mbkm-yellow);
            outline-offset: 2px;
        }

        .login-footer {
            margin-top: 24px;
            text-align: center;
            color: var(--mbkm-text-muted);
            font-size: 0.78rem;
        }

        @media (max-width: 480px) {
            .login-card {
                padding: 28px 22px 22px;
            }

            .brand-header {
                gap: 12px;
            }

            .brand-logo-wrap {
                width: 46px;
                height: 46px;
            }

            .brand-logo {
                width: 32px;
                height: 32px;
            }

            .app-name {
                font-size: 0.96rem;
            }

            .app-subname {
                font-size: 0.76rem;
            }

            .login-title {
                font-size: 1.25rem;
                margin-bottom: 22px;
            }
        }
    </style>
</head>
<body class="login-page">
    <main class="login-shell">
        <section class="login-card" aria-label="Form login LINTAS">
            <div class="brand-header">
                <div class="brand-logo-wrap">
                    <img src="{{ asset('assets/img/logo-uin-sidebar.png') }}" alt="Logo UIN" class="brand-logo">
                </div>
                <div class="brand-copy">
                    <div class="app-name">LINTAS</div>
                    <div class="app-subname">Sistem Informasi Magang &mdash; FST</div>
                </div>
            </div>

            <h1 class="login-title">Login ke Akun Anda</h1>

            @if($errors->any())
                <div class="error-box" role="alert">
                    <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            <form action="{{ route('login.post') }}" method="POST">
                @csrf
                <div class="form-group">
                    <label for="email">Alamat Email</label>
                    <div class="input-box">
                        <i class="bi bi-envelope-fill" aria-hidden="true"></i>
                        <input id="email" type="email" name="email" placeholder="nama@uinbanten.ac.id" value="{{ old('email') }}" required autofocus>
                    </div>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="input-box">
                        <i class="bi bi-lock-fill" aria-hidden="true"></i>
                        <input id="password" type="password" name="password" placeholder="Masukkan password" required>
                    </div>
                </div>

                <button type="submit" class="btn-login">
                    <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>
                    Masuk
                </button>
            </form>

            <div class="login-footer">&copy; {{ date('Y') }} LINTAS &mdash; Fakultas Sains dan Teknologi UIN SMH Banten</div>
        </section>
    </main>
</body>
</html>
