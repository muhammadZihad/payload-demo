<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-2xl font-semibold text-slate-900">{{ $agent->name }}</h2>
                <p class="mt-1 text-sm text-slate-500">Agent dashboard for invoice history, bill payouts, and processing readiness.</p>
            </div>
            <div class="rounded-2xl px-4 py-2 text-sm font-medium {{ $agent->processingAccount?->isVerified() ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                Processing {{ str($agent->processingAccount?->status ?? 'not_started')->headline() }}
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto grid max-w-7xl gap-6 sm:px-6 lg:grid-cols-3 lg:px-8">
            <div class="rounded-3xl bg-white p-6 shadow-sm">
                <p class="text-sm text-slate-500">Connected Companies</p>
                <p class="mt-2 text-3xl font-semibold text-slate-900">{{ $agent->companies->count() }}</p>
            </div>
            <div class="rounded-3xl bg-white p-6 shadow-sm">
                <p class="text-sm text-slate-500">Invoices</p>
                <p class="mt-2 text-3xl font-semibold text-slate-900">{{ $agent->invoices->count() }}</p>
            </div>
            <div class="rounded-3xl bg-white p-6 shadow-sm">
                <p class="text-sm text-slate-500">Bills</p>
                <p class="mt-2 text-3xl font-semibold text-slate-900">{{ $agent->bills->count() }}</p>
            </div>
        </div>

        <div class="mx-auto mt-6 grid max-w-7xl gap-6 sm:px-6 lg:grid-cols-2 lg:px-8">
            <section class="rounded-3xl bg-white p-6 shadow-sm">
                <h3 class="text-lg font-semibold text-slate-900">Invoice history</h3>
                <div class="mt-4 space-y-3">
                    @forelse ($recentInvoices as $invoice)
                        <div class="rounded-2xl border border-slate-200 p-4">
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="font-medium text-slate-900">{{ $invoice->number }}</p>
                                    <p class="text-sm text-slate-500">{{ $invoice->company->name }}</p>
                                </div>
                                <div class="text-right">
                                    <p class="font-semibold text-slate-900">${{ number_format($invoice->total_amount, 2) }}</p>
                                    <p class="text-sm text-slate-500">{{ str($invoice->status)->headline() }}</p>
                                </div>
                            </div>
                            @if ($invoice->payment_token)
                                <a href="{{ route('invoices.public.show', $invoice->payment_token) }}" class="mt-3 inline-block text-sm font-medium text-cyan-700">Open payment link</a>
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">No invoices available.</p>
                    @endforelse
                </div>
            </section>

            <section class="rounded-3xl bg-white p-6 shadow-sm">
                <h3 class="text-lg font-semibold text-slate-900">Bill payouts</h3>
                <div class="mt-4 space-y-3">
                    @forelse ($recentBills as $bill)
                        <div class="rounded-2xl border border-slate-200 p-4">
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="font-medium text-slate-900">{{ $bill->number }}</p>
                                    <p class="text-sm text-slate-500">{{ $bill->company->name }}</p>
                                </div>
                                <div class="text-right">
                                    <p class="font-semibold text-slate-900">${{ number_format($bill->net_amount, 2) }}</p>
                                    <p class="text-sm text-slate-500">Net after fees</p>
                                </div>
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">No bill payouts yet.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
