<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Not allowed · Sarathee IMS</title>
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-sand px-6">
    <div class="card max-w-md p-8 text-center">
        <img src="{{ asset('brand/sarathee-logo-sm.png') }}" alt="සාරතී" class="mx-auto h-10 w-auto">
        <h1 class="mt-4 text-2xl font-semibold">Not allowed</h1>
        <p class="mt-2 text-stone-600">{{ $exception->getMessage() ?: 'You cannot open that.' }}</p>
        <a class="btn btn-primary mt-6" href="{{ route('dashboard') }}">Back home</a>
    </div>
</body>
</html>
