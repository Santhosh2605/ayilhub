<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in — AyilArc</title>
    <link rel="stylesheet" href="/css/app.css">
</head>
<body>
<div class="login">
    <aside class="login-aside">
        <div class="brand" style="padding:0">
            <div class="brand-mark">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="3" width="7" height="7" rx="1.6"/><rect x="14" y="3" width="7" height="7" rx="1.6"/>
                    <rect x="14" y="14" width="7" height="7" rx="1.6"/><path d="M6.5 10v5.5a1.5 1.5 0 0 0 1.5 1.5h6"/>
                </svg>
            </div>
            <div>
                <div class="brand-name">AyilArc</div>
                <div class="brand-sub">Architecture Registry</div>
            </div>
        </div>

        <h2>One place for every client architecture your team maintains.</h2>
        <p>Projects, service connections and architecture diagrams — version controlled and searchable on the internal network.</p>

        <div class="login-points">
            <div class="login-point">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
                Diagram versioning with a 30-day recycle bin
            </div>
            <div class="login-point">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
                Service connection mapping and health status
            </div>
            <div class="login-point">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
                Full audit trail of who changed what
            </div>
        </div>
    </aside>

    <main class="login-main">
        <div class="login-box">
            <h1>Sign in</h1>
            <p class="sub">Use your internal network account.</p>

            @if ($errors->any())
                <div class="alert alert-err">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('login', [], false) }}">
                @csrf

                <div class="fg">
                    <label class="lbl" for="email">Email address</label>
                    <input class="inp @error('email') err @enderror" type="email" id="email" name="email"
                           value="{{ old('email') }}" required autofocus autocomplete="username">
                </div>

                <div class="fg">
                    <label class="lbl" for="password">Password</label>
                    <input class="inp" type="password" id="password" name="password" required autocomplete="current-password">
                </div>

                <label class="remember">
                    <input type="checkbox" name="remember" value="1">
                    Keep me signed in on this device
                </label>

                <button type="submit" class="btn btn-primary btn-block">Sign in</button>
            </form>

            @if (app()->environment('local'))
                <div class="demo-creds">
                    <b>Demo accounts</b><br>
                    a.kirubakaran@example.test — architect<br>
                    m.fernandez@example.test — administrator<br>
                    p.lindqvist@example.test — viewer (read only)<br>
                    Password for all: <b>password</b>
                </div>
            @endif
        </div>
    </main>
</div>
</body>
</html>
