<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $invoice->number }} Payment</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-slate-950 text-slate-100">
        <div class="mx-auto max-w-5xl px-6 py-10">
            <div class="grid gap-6 lg:grid-cols-[1.1fr,0.9fr]">
                <section class="rounded-3xl border border-white/10 bg-white/5 p-8">
                    <p class="text-sm uppercase tracking-[0.25em] text-cyan-300">Public invoice payment</p>
                    <h1 class="mt-3 text-3xl font-semibold text-white">{{ $invoice->number }}</h1>
                    <p class="mt-2 text-slate-300">{{ $invoice->title }} for {{ $invoice->company->name }}</p>

                    <div class="mt-6 space-y-3">
                        @foreach ($invoice->items as $item)
                            <div class="flex items-center justify-between rounded-2xl bg-slate-900/70 p-4">
                                <div>
                                    <p class="font-medium text-white">{{ $item->description }}</p>
                                    <p class="text-sm text-slate-400">{{ $item->quantity }} × ${{ number_format($item->unit_amount, 2) }}</p>
                                </div>
                                <p class="font-semibold text-white">${{ number_format($item->line_total, 2) }}</p>
                            </div>
                        @endforeach
                    </div>
                </section>

                <section class="rounded-3xl border border-cyan-400/20 bg-white p-8 text-slate-900">
                    <h2 class="text-xl font-semibold">Pay this invoice</h2>
                    <div class="mt-4 space-y-3 text-sm">
                        <div class="flex justify-between"><span class="text-slate-500">Invoice amount</span><span>${{ number_format($invoice->total_amount, 2) }}</span></div>
                        <div class="flex justify-between"><span class="text-slate-500">Platform fee</span><span>${{ number_format($invoice->platform_fee_amount, 2) }}</span></div>
                        <div class="flex justify-between"><span class="text-slate-500">Payload fee</span><span>${{ number_format($invoice->payload_fee_amount, 2) }}</span></div>
                        <div class="flex justify-between border-t border-slate-200 pt-3 font-semibold"><span>Net to company</span><span>${{ number_format($invoice->net_amount, 2) }}</span></div>
                    </div>

                    @if (! $invoice->company->processingAccount?->isVerified())
                        <div class="mt-6 rounded-2xl bg-amber-50 p-4 text-sm text-amber-800">
                            Payment is blocked until the company completes and verifies its processing account.
                        </div>
                    @elseif (! $invoice->isPayable())
                        <div class="mt-6 rounded-2xl bg-slate-100 p-4 text-sm text-slate-700">
                            This payment link is no longer active.
                        </div>
                    @else
                        <form method="POST" action="{{ route('invoices.public.pay', $invoice->payment_token) }}" class="mt-6 space-y-4">
                            @csrf
                            <div>
                                <p class="text-sm font-medium text-slate-700">Choose payment method</p>
                                <div class="mt-3 grid gap-3">
                                    <label class="flex items-center gap-3 rounded-2xl border border-slate-200 p-4">
                                        <input type="radio" name="payment_channel" value="card" checked class="text-slate-900 focus:ring-slate-500">
                                        <span>Credit card</span>
                                    </label>
                                    <label class="flex items-center gap-3 rounded-2xl border border-slate-200 p-4">
                                        <input type="radio" name="payment_channel" value="bank_account" class="text-slate-900 focus:ring-slate-500">
                                        <span>ACH bank transfer</span>
                                    </label>
                                </div>
                            </div>
                            <div class="rounded-2xl bg-cyan-50 p-4 text-sm text-cyan-900">
                                Demo mode is active. This page mirrors a Payload-approved payment surface while the backend uses a demo gateway for the transaction.
                            </div>
                            <button class="w-full rounded-full bg-slate-950 px-5 py-3 text-sm font-semibold text-white">Pay invoice</button>
                        </form>
                    @endif
                </section>
            </div>
        </div>
    </body>
</html>
