<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · Sarathee IMS</title>
    <link rel="icon" href="{{ asset('brand/favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-sand text-ink antialiased">
    <div class="grid min-h-screen lg:grid-cols-2">
        <section class="flex flex-col justify-between bg-denim-deep px-8 py-10 text-white sm:px-12">
            <div class="w-fit rounded-3xl bg-paper px-6 py-5">
                <img src="{{ asset('brand/sarathee-logo.png') }}" alt="සාරතී" class="h-16 w-auto sm:h-20">
            </div>
            <div class="max-w-md py-12">
                <p class="text-sm uppercase tracking-[0.22em] text-white/60">Inventory</p>
                <h1 class="mt-3 text-4xl font-semibold tracking-tight sm:text-5xl">Sarathee IMS</h1>
                <p class="mt-4 text-lg text-white/75">Factory receipts, transfers of goods, and store stock, kept in pieces by rack.</p>
            </div>
            <p class="text-sm text-white/50">Times are shown in Asia/Colombo.</p>
        </section>
        <section class="flex items-center justify-center px-6 py-12">
            <form method="POST" action="{{ route('login') }}" class="card w-full max-w-md p-8">
                @csrf
                <h2 class="text-2xl font-semibold">Sign in</h2>
                <p class="mt-1 text-sm text-stone-500">Use the account an admin created for you.</p>
                @include('partials.flash')
                <label class="mt-6 block text-sm font-medium" for="email">Email</label>
                <input class="field mt-2" id="email" name="email" type="email" value="{{ old('email') }}" required autofocus data-no-refocus>
                <label class="mt-4 block text-sm font-medium" for="password">Password</label>
                <input class="field mt-2" id="password" name="password" type="password" required data-no-refocus>
                <label class="mt-4 flex items-center gap-2 text-sm text-stone-600">
                    <input type="checkbox" name="remember" value="1"> Keep me signed in on this device
                </label>
                <button class="btn btn-primary mt-6 w-full" type="submit">Sign in</button>
            </form>
        </section>
    </div>
</body>
</html>
