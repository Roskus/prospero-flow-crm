<!doctype html>
<html lang="{{ config('app.locale') }}">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- CSRF Token -->
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <meta name="googlebot" content="noindex">
    <title>{{ config('app.name') }}</title>
    <link rel="icon" href="/favicon.png" type="image/x-icon">
    <link rel="apple-touch-icon" href="{{ url('/asset/img/funnel.png') }}">
    <link rel="manifest" href="{{ url('/manifest') }}">

    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
    <link rel="stylesheet" href="https://fonts.googleapis.com/icon?family=Material+Icons">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/line-awesome@2.1.0/dist/line-awesome/css/line-awesome.min.css"
          integrity="sha384-NVqujysDWzuGgF1DydSmN+W2LYsGKO7iLVzMAnsmBGvaV5A7xaeRAZ9h4WSPB7AT" crossorigin="anonymous">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/js/all.min.js"
            integrity="sha512-GWzVrcGlo0TxTRvz9ttioyYJ+Wwk9Ck0G81D+eO63BaqHaJ3YZX9wuqjwgfcV/MrB2PhaVX9DkYVhbFpStnqpQ=="
            crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <link rel="stylesheet" href="/asset/css/prospero-flow.css?v={{ config('app.version') }}">
    <link rel="stylesheet" href="/asset/theme/space/css/space.css">
    @auth
        @if(Auth::user()->company && !empty(Auth::user()->company->name) && is_file(public_path("/asset/upload/company/" . \Illuminate\Support\Str::slug(Auth::user()->company->name, '_') . "/" . \Illuminate\Support\Str::slug(Auth::user()->company->name, '_') . ".css")))
            <link rel="stylesheet" href="{{ "/asset/upload/company/" . \Illuminate\Support\Str::slug(Auth::user()->company->name, '_') . "/" . \Illuminate\Support\Str::slug(Auth::user()->company->name, '_') . ".css" }}">
        @endif
    @endauth
    <!-- HTML5 shim and Respond.js for IE8 support of HTML5 elements and media queries -->
    <!-- WARNING: Respond.js doesn't work if you view the page via file:// -->
    <!--[if lt IE 9]>
    <script src="https://oss.maxcdn.com/html5shiv/3.7.3/html5shiv.min.js"></script>
    <script src="https://oss.maxcdn.com/respond/1.4.2/respond.min.js"></script>
    <![endif]-->
    @stack('styles')
</head>
<body>
@auth
<header>
    <nav class="navbar navbar-expand-lg navbar-dark fixed-top bg-dark d-print-none" data-bs-theme="dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="{{ url('/') }}">
                @if(empty(Auth::user()->company->logo))
                    {{ config('app.name') }}
                @else
                   <img src="/storage/company/{{ \Illuminate\Support\Str::slug(Auth::user()->company->name, '_') }}/{{ Auth::user()->company->logo }}" alt="{{ config('app.name') }}" class="logo">
                @endif
                @if(!App::environment('production'))
                    <span class="float-right">
                        <small class="">{{ env('APP_ENV') }}</small>
                    </span>
                @endif
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarCollapse"
                    aria-controls="navbarCollapse" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarCollapse">
                @auth
                    @include('menu.top')
                @endauth

                <ul class="navbar-nav navbar-right">
                    @guest
                        @if (Route::has('login'))
                            <li class="nav-item">
                                <a class="nav-link" href="{{ route('login') }}">{{ __('Login') }}</a>
                            </li>
                        @endif

                        @if (Route::has('register'))
                            <li class="nav-item">
                                <a class="nav-link" href="{{ route('register') }}">{{ __('Register') }}</a>
                            </li>
                        @endif
                    @endguest

                    @auth
                        @if(Auth::user()->hasMultiCompanyAccess())
                            @include('company.partials._switcher')
                        @endif
                        <li class="nav-item dropdown dropstart">
                            <a class="nav-link" href="#" id="notification-list" data-bs-toggle="dropdown" aria-expanded="false" onclick="ProspectFlow.Notification.getLatest()">
                                <i class="fa-regular fa-bell"></i>
                                <span id="notification-badge">
                                    <span class="visually-hidden">{{ __('New notifications') }}</span>
                                </span>
                            </a>
                            <div class="dropdown-menu" style="width: 50vw">
                                <ul class="list-group" id="notification-message-list" aria-labelledby="notification-list">
                                    <li class="p-2">
                                        <div class="m-0 alert alert-warning fade show" role="alert">
                                            {{ __('You have no unread notifications') }}
                                        </div>
                                    </li>
                                </ul>
                                <hr class="dropdown-divider">
                                <a href="{{ url('/notification') }}" class="dropdown-item">{{ __('View notifications') }}</a>
                            </div>
                        </li>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" id="user-menu-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                @if(empty(Auth::user()->photo))
                                    <img src="/asset/img/user.jpg" alt="{{ Auth::user()->first_name }}" width="32" height="32" class="rounded-circle">
                                @else
                                    <img src="/asset/upload/company/{{ \Illuminate\Support\Str::slug(Auth::user()->company->name, '_') }}/{{ Auth::user()->photo }}" alt="{{ Auth::user()->first_name }}" width="32" height="32" class="rounded-circle">
                                @endif
                                {{ Auth::user()->first_name }}
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="user-menu-toggle">
                                <li>
                                    <a href="{{ url('/profile') }}" class="dropdown-item">
                                        <i class="las la-user-tie"></i> {{ __('Profile') }}
                                    </a>
                                </li>
                                @canany(['read company', 'update company'])
                                <li>
                                    <a href="{{ url('/setting') }}" class="dropdown-item">
                                        <i class="las la-cogs"></i> {{ __('Setting') }}
                                    </a>
                                </li>
                                @endcanany
                                <li role="separator" class="dropdown-divider"></li>
                                <li>
                                    <a href="{{ url('/lock') }}" class="dropdown-item">
                                        <i class="las la-lock"></i> {{ __('Lock screen') }}
                                    </a>
                                </li>
                                <li>
                                    <a href="#" onclick="ProspectFlow.exit(@js(__('Do you want to exit?')))" class="dropdown-item">
                                        <i class="las la-door-open"></i> {{ __('Exit') }}</a>
                                    <form id="logout-form" action="{{ route('logout') }}" method="POST" style="display: none;">
                                        {{ csrf_field() }}
                                    </form>
                                </li>
                            </ul>
                        </li>
                    @endauth
                </ul>
            </div>
        </div>
    </nav>
</header>
@endauth
<main>
    @auth
        @include('menu.sidebar')
    @endauth
    <div class="container-fluid @auth mt-5 pt-3 @endauth" style="overflow-y: scroll;">
        @include('layouts.partials._errors')
        @yield('content')
        <footer class="d-print-none">
            <div class="text-center">
                <small class="">{{ config('app.name') }} | Ver. {{ config('app.version') }}</small>
            </div>
        </footer>
    </div>
</main>

<div id="notifications-toast-container" class="toast-container position-fixed bottom-0 end-0 p-3"
     data-reminder="{{ __('Reminder') }}"
     data-new-notification="{{ __('New notification') }}"
     data-no-unread="{{ __('You have no unread notifications') }}"
     data-close="{{ __('Close') }}"></div>

<!--JavaScript-->
<script src="https://cdn.jsdelivr.net/npm/jquery@4.1.0/dist/jquery.min.js" integrity="sha384-UGSi5euAzE1p4sK41+yKs3vtdPcidmaW6fY2NUITZkjIPyMVUUYB/BV4A5Oa8uu2" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js" integrity="sha384-WyOxWvTyr1QaMPfiPJSv76iReVthorl5uWlFtZPyK0IEB0hGzo9y5Bp9mYanr8Bu" crossorigin="anonymous"></script>
<script src="/asset/js/ProsperoFlow.js?v={{ config('app.version') }}"></script>
<script src="/asset/js/Notification.js?v={{ config('app.version') }}"></script>
@auth
<script>
    (function () {
        const inactivityTime = {{ Auth::user()->inactivityLockMinutes() }} * 60 * 1000;
        const storageKey = 'prosperoflow.lastActivity.{{ Auth::id() }}';
        let lastActivity = 0;
        let locking = false;

        function readSharedActivity() {
            try {
                return parseInt(localStorage.getItem(storageKey), 10) || 0;
            } catch (e) {
                return 0;
            }
        }

        function saveActivity(time) {
            lastActivity = time;
            try {
                localStorage.setItem(storageKey, String(time));
            } catch (e) {}
        }

        function checkInactivity() {
            const now = Date.now();
            const latest = Math.max(lastActivity, readSharedActivity());
            // The clock moved backwards: count the idle time from now on
            if (latest > now) {
                saveActivity(now);
            }
            const idle = Math.max(0, now - latest);
            locking = idle >= inactivityTime;
            if (locking) {
                window.location.href = '/lock?reason=inactivity&idle=' + Math.round(idle / 1000);
            }
        }

        function markActivity() {
            const now = Date.now();
            if (locking || (now >= lastActivity && now - lastActivity < 1000)) {
                return;
            }
            checkInactivity();
            if (!locking) {
                saveActivity(now);
            }
        }

        // Loading a page is activity: checking the stored time here would lock again right after unlocking
        saveActivity(Date.now());
        ['mousemove', 'mousedown', 'keydown', 'wheel', 'scroll', 'touchstart'].forEach(function (eventName) {
            document.addEventListener(eventName, markActivity, { passive: true, capture: true });
        });
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible') {
                checkInactivity();
            }
        });
        setInterval(checkInactivity, 30 * 1000);
    })();
</script>
@endauth
@stack('scripts')
</body>
</html>
