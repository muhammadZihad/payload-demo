<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-2xl font-semibold text-slate-900">{{ $bill->number }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $bill->title }} · {{ $bill->agent->name }}</p>
            </div>
            <div class="rounded-2xl bg-slate-100 px-4 py-2 text-sm font-medium text-slate-700">
                {{ str($bill->status)->headline() }}
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto grid max-w-7xl gap-6 sm:px-6 lg:grid-cols-[1fr,1fr] lg:px-8">
            <section class="rounded-3xl bg-white p-6 shadow-sm">
                <h3 class="text-lg font-semibold text-slate-900">Bill details</h3>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">Amount</dt><dd>${{ number_format($bill->amount, 2) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Platform fee</dt><dd>${{ number_format($bill->platform_fee_amount, 2) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Payload fee</dt><dd>${{ number_format($bill->payload_fee_amount, 2) }}</dd></div>
                    <div class="flex justify-between border-t border-slate-200 pt-3 font-semibold"><dt>Net to agent</dt><dd>${{ number_format($bill->net_amount, 2) }}</dd></div>
                </dl>

                <div class="mt-6 rounded-2xl bg-slate-50 p-4 text-sm">
                    <p class="font-semibold text-slate-900">Agent processing account</p>
                    <p class="mt-1 text-slate-600">{{ str($bill->agent->processingAccount?->status ?? 'not_started')->headline() }}</p>
                </div>
            </section>

            <section class="rounded-3xl bg-white p-6 shadow-sm">
                <h3 class="text-lg font-semibold text-slate-900">Pay now</h3>
                @if ($paymentMethods->isEmpty())
                    <p class="mt-4 text-sm text-amber-700">Add a stored card or bank account before paying this bill.</p>
                @else
                    <form method="POST" action="{{ route('company.bills.pay', $bill) }}" class="mt-4 space-y-4">
                        @csrf
                        <div>
                            <x-input-label for="payment_method_id" value="Stored payment method" />
                            <select id="payment_method_id" name="payment_method_id" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-slate-500 focus:ring-slate-500">
                                @foreach ($paymentMethods as $method)
                                    <option value="{{ $method->id }}">{{ $method->maskedLabel() }}{{ $method->is_default ? ' (Default)' : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <x-primary-button>Pay bill</x-primary-button>
                    </form>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
