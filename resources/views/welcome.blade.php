<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Payload Demo Flow</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-slate-950 text-slate-100">
        <div class="mx-auto flex min-h-screen max-w-7xl flex-col px-6 py-10 lg:px-8">
            <header class="flex items-center justify-between">
                <div>
                    <p class="text-sm uppercase tracking-[0.3em] text-cyan-300">Laravel + Payload Demo</p>
                    <h1 class="mt-3 text-4xl font-semibold tracking-tight text-white sm:text-6xl">Show the full company to agent money flow in one app.</h1>
                </div>

                <div class="flex gap-3">
                    @auth
                        <a href="{{ route('dashboard') }}" class="rounded-full bg-white px-5 py-3 text-sm font-semibold text-slate-950">Open dashboard</a>
                    @else
                        <a href="{{ route('login') }}" class="rounded-full bg-white px-5 py-3 text-sm font-semibold text-slate-950">Sign in</a>
                        <a href="{{ route('register') }}" class="rounded-full border border-white/30 px-5 py-3 text-sm font-semibold text-white">Register</a>
                    @endauth
                </div>
            </header>

            <main class="grid flex-1 gap-8 py-12 lg:grid-cols-[1.2fr,0.8fr]">
                <section class="rounded-3xl border border-white/10 bg-white/5 p-8 shadow-2xl shadow-cyan-950/30">
                    <p class="text-sm font-medium text-cyan-300">What this demo includes</p>
                    <div class="mt-6 grid gap-4 sm:grid-cols-2">
                        <div class="rounded-2xl bg-slate-900/80 p-5">
                            <h2 class="text-lg font-semibold">Companies</h2>
                            <p class="mt-2 text-sm text-slate-300">Manage agents, create invoices, create bills, review fees, store card and ACH payment methods, and pay agents.</p>
                        </div>
                        <div class="rounded-2xl bg-slate-900/80 p-5">
                            <h2 class="text-lg font-semibold">Agents</h2>
                            <p class="mt-2 text-sm text-slate-300">Receive invoice emails, pay invoices without login, and track bill payouts and processing readiness.</p>
                        </div>
                        <div class="rounded-2xl bg-slate-900/80 p-5">
                            <h2 class="text-lg font-semibold">Platform</h2>
                            <p class="mt-2 text-sm text-slate-300">Collects a fixed $1 platform fee on each successful payment while Payload processing fees reduce the receiver net amount.</p>
                        </div>
                        <div class="rounded-2xl bg-slate-900/80 p-5">
                            <h2 class="text-lg font-semibold">Demo-safe provider layer</h2>
                            <p class="mt-2 text-sm text-slate-300">The app is wired around a Payload-shaped adapter, so the flows are realistic even while the project runs in demo mode.</p>
                        </div>
                    </div>
                </section>

                <section class="rounded-3xl border border-cyan-400/30 bg-cyan-400/10 p-8">
                    <p class="text-sm uppercase tracking-[0.3em] text-cyan-200">Seeded Demo Logins</p>
                    <div class="mt-6 space-y-4 text-sm text-cyan-50">
                        <div class="rounded-2xl bg-slate-950/40 p-4">
                            <p class="font-semibold">Companies</p>
                            <p class="mt-1">`company1@example.com`</p>
                            <p>`company2@example.com`</p>
                            <p>`company3@example.com`</p>
                        </div>
                        <div class="rounded-2xl bg-slate-950/40 p-4">
                            <p class="font-semibold">Agents</p>
                            <p>`agent1@example.com` through `agent10@example.com`</p>
                        </div>
                        <div class="rounded-2xl bg-slate-950/40 p-4">
                            <p class="font-semibold">Shared password</p>
                            <p>`password`</p>
                        </div>
                        <div class="rounded-2xl bg-emerald-400/10 p-4 text-emerald-100">
                            <p class="font-semibold">Demo tip</p>
                            <p class="mt-1">Sign in as `company1@example.com` to walk through the seeded happy paths first, including invoices, stored payment methods, and payable bills.</p>
                        </div>
                    </div>
                </section>
            </main>
        </div>
    </body>
</html>
