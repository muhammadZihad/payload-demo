<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-2xl font-semibold text-slate-900">{{ $invoice->number }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $invoice->title }} · {{ $invoice->agent->name }}</p>
            </div>
            <div class="rounded-2xl bg-slate-100 px-4 py-2 text-sm font-medium text-slate-700">
                {{ str($invoice->status)->headline() }}
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto grid max-w-7xl gap-6 sm:px-6 lg:grid-cols-[1.1fr,0.9fr] lg:px-8">
            <section class="rounded-3xl bg-white p-6 shadow-sm">
                <h3 class="text-lg font-semibold text-slate-900">Line items</h3>
                <div class="mt-4 space-y-3">
                    @foreach ($invoice->items as $item)
                        <div class="flex items-center justify-between rounded-2xl border border-slate-200 p-4">
                            <div>
                                <p class="font-medium text-slate-900">{{ $item->description }}</p>
                                <p class="text-sm text-slate-500">{{ $item->quantity }} × ${{ number_format($item->unit_amount, 2) }}</p>
                            </div>
                            <p class="font-semibold text-slate-900">${{ number_format($item->line_total, 2) }}</p>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="rounded-3xl bg-white p-6 shadow-sm">
                <h3 class="text-lg font-semibold text-slate-900">Fee breakdown</h3>
                <div class="mt-4 space-y-3 text-sm">
                    <div class="flex justify-between"><span class="text-slate-500">Invoice amount</span><span>${{ number_format($invoice->total_amount, 2) }}</span></div>
                    <div class="flex justify-between"><span class="text-slate-500">Platform fee</span><span>${{ number_format($invoice->platform_fee_amount, 2) }}</span></div>
                    <div class="flex justify-between"><span class="text-slate-500">Payload fee</span><span>${{ number_format($invoice->payload_fee_amount, 2) }}</span></div>
                    <div class="flex justify-between border-t border-slate-200 pt-3 font-semibold"><span>Net to company</span><span>${{ number_format($invoice->net_amount, 2) }}</span></div>
                </div>

                @if ($invoice->payment_token)
                    <div class="mt-6 rounded-2xl bg-cyan-50 p-4 text-sm text-cyan-900">
                        <p class="font-semibold">Public payment link</p>
                        <a href="{{ route('invoices.public.show', $invoice->payment_token) }}" class="mt-2 block break-all text-cyan-700 underline">{{ route('invoices.public.show', $invoice->payment_token) }}</a>
                    </div>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
