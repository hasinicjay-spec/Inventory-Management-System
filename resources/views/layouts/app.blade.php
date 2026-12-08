<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Sarathee IMS' }}</title>
    <link rel="icon" href="{{ asset('brand/favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-sand text-ink antialiased">
    <div class="min-h-screen lg:grid lg:grid-cols-[248px_1fr]">
        <aside class="no-print border-b border-[#eadfce] bg-paper lg:min-h-screen lg:border-b-0 lg:border-r">
            <div class="flex items-center justify-between gap-4 px-5 py-5 lg:block">
                <a href="{{ route('dashboard') }}" class="block">
                    <img src="{{ asset('brand/sarathee-logo-sm.png') }}" alt="සාරතී" class="h-10 w-auto">
                    <p class="mt-2 text-[11px] font-semibold uppercase tracking-[0.22em] text-stone-500">Sarathee IMS</p>
                </a>
            </div>
            <nav class="grid gap-1 px-3 pb-6">
                <p class="px-3 pb-1 pt-2 text-[11px] uppercase tracking-[0.16em] text-stone-400">Floor</p>
                <a class="nav-link {{ request()->routeIs('dashboard') ? 'is-active' : '' }}" href="{{ route('dashboard') }}">Home</a>
                <a class="nav-link {{ request()->routeIs('receipts.*') ? 'is-active' : '' }}" href="{{ route('receipts.index') }}">Receive from factory</a>
                <a class="nav-link {{ request()->routeIs('transfers.*') ? 'is-active' : '' }}" href="{{ route('transfers.index') }}">Dispatch transfer</a>
                <a class="nav-link {{ request()->routeIs('receiving.*') ? 'is-active' : '' }}" href="{{ route('receiving.start') }}">Receive transfer</a>
                <a class="nav-link {{ request()->routeIs('moves.*') ? 'is-active' : '' }}" href="{{ route('moves.index') }}">Rack move</a>
                @if (auth()->user()->canAdjustStock())
                    <a class="nav-link {{ request()->routeIs('adjustments.*') ? 'is-active' : '' }}" href="{{ route('adjustments.index') }}">Adjustments</a>
                @endif
                <a class="nav-link {{ request()->routeIs('lookup.*') ? 'is-active' : '' }}" href="{{ route('lookup.index') }}">Stock lookup</a>
                <a class="nav-link {{ request()->routeIs('labels.*') ? 'is-active' : '' }}" href="{{ route('labels.create') }}">Labels</a>
                @if (auth()->user()->isAdmin())
                    <p class="px-3 pb-1 pt-4 text-[11px] uppercase tracking-[0.16em] text-stone-400">Admin</p>
                    <a class="nav-link {{ request()->routeIs('products.*') ? 'is-active' : '' }}" href="{{ route('products.index') }}">Products</a>
                    <a class="nav-link {{ request()->routeIs('locations.*') ? 'is-active' : '' }}" href="{{ route('locations.index') }}">Locations</a>
                    <a class="nav-link {{ request()->routeIs('users.*') ? 'is-active' : '' }}" href="{{ route('users.index') }}">Users</a>
                @endif
            </nav>
        </aside>
        <div>
            <header class="no-print flex items-center justify-between gap-4 border-b border-[#eadfce] bg-paper/80 px-5 py-3 backdrop-blur">
                <p class="text-sm text-stone-500">{{ auth()->user()->name }} · {{ auth()->user()->roleLabel() }}</p>
                <div class="flex items-center gap-4">
                    <p class="nums text-sm text-stone-500">{{ now()->format('Y-m-d H:i') }} <span class="hidden sm:inline">Asia/Colombo</span></p>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="text-sm font-medium text-denim" type="submit">Sign out</button>
                    </form>
                </div>
            </header>
            <main class="mx-auto max-w-6xl px-4 py-6 sm:px-6">
                @include('partials.flash')
                @yield('content')
            </main>
        </div>
    </div>
</body>
</html>
