<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $invoice->number }} Payment Status</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-slate-950 text-slate-100">
        <div class="mx-auto flex min-h-screen max-w-3xl items-center px-6 py-12">
            @php
                $isPaid = $latestPayment?->status === \App\Models\Payment::STATUS_SUCCEEDED;
                $isPending = $latestPayment?->status === \App\Models\Payment::STATUS_PENDING;
                $payloadStatus = data_get($latestPayment?->metadata, 'payload_status');
            @endphp
            <div class="w-full rounded-3xl border {{ $isPaid ? 'border-emerald-400/20' : 'border-amber-400/20' }} bg-white/5 p-8 text-center">
                <p class="text-sm uppercase tracking-[0.25em] {{ $isPaid ? 'text-emerald-300' : 'text-amber-300' }}">
                    {{ $isPaid ? 'Payment complete' : 'Payment submitted' }}
                </p>
                <h1 class="mt-3 text-4xl font-semibold text-white">
                    @if ($isPaid)
                        {{ $invoice->number }} was paid successfully.
                    @elseif ($isPending)
                        {{ $invoice->number }} is being processed.
                    @else
                        {{ $invoice->number }} payment status is pending review.
                    @endif
                </h1>
                <p class="mt-4 text-slate-300">
                    @if ($isPaid)
                        Thank you. {{ $invoice->company->name }} will receive a net amount of ${{ number_format($invoice->net_amount, 2) }} after the $1 platform fee and Payload processing fee.
                    @elseif ($payloadStatus === 'authorized')
                        The card was authorized, and additional issuer checks such as 3DS review may still be completing. We will update the invoice automatically once Payload marks the transaction as processed.
                    @else
                        Payload received the payment submission. We will update the invoice once the processor finishes confirming the transaction.
                    @endif
                </p>
                <a href="{{ route('invoices.public.show', $invoice->payment_token) }}" class="mt-8 inline-block rounded-full bg-white px-5 py-3 text-sm font-semibold text-slate-950">View invoice</a>
            </div>
        </div>
    </body>
</html>
