<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $invoice->number }} Paid</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-slate-950 text-slate-100">
        <div class="mx-auto flex min-h-screen max-w-3xl items-center px-6 py-12">
            <div class="w-full rounded-3xl border border-emerald-400/20 bg-white/5 p-8 text-center">
                <p class="text-sm uppercase tracking-[0.25em] text-emerald-300">Payment complete</p>
                <h1 class="mt-3 text-4xl font-semibold text-white">{{ $invoice->number }} was paid successfully.</h1>
                <p class="mt-4 text-slate-300">Thank you. {{ $invoice->company->name }} will receive a net amount of ${{ number_format($invoice->net_amount, 2) }} after the $1 platform fee and Payload processing fee.</p>
                <a href="{{ route('invoices.public.show', $invoice->payment_token) }}" class="mt-8 inline-block rounded-full bg-white px-5 py-3 text-sm font-semibold text-slate-950">View invoice</a>
            </div>
        </div>
    </body>
</html>
