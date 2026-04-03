<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-2xl font-semibold text-slate-900">{{ $company->name }}</h2>
                <p class="mt-1 text-sm text-slate-500">Company dashboard for invoices, bills, agents, and Payload processing setup.</p>
            </div>
            <div class="rounded-2xl px-4 py-2 text-sm font-medium {{ $company->processingAccount?->isVerified() ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                Processing {{ str($company->processingAccount?->status ?? 'not_started')->headline() }}
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto grid max-w-7xl gap-6 sm:px-6 lg:grid-cols-4 lg:px-8">
            <div class="rounded-3xl bg-white p-6 shadow-sm">
                <p class="text-sm text-slate-500">Assigned Agents</p>
                <p class="mt-2 text-3xl font-semibold text-slate-900">{{ $company->agents->count() }}</p>
            </div>
            <div class="rounded-3xl bg-white p-6 shadow-sm">
                <p class="text-sm text-slate-500">Invoices</p>
                <p class="mt-2 text-3xl font-semibold text-slate-900">{{ $company->invoices->count() }}</p>
            </div>
            <div class="rounded-3xl bg-white p-6 shadow-sm">
                <p class="text-sm text-slate-500">Bills</p>
                <p class="mt-2 text-3xl font-semibold text-slate-900">{{ $company->bills->count() }}</p>
            </div>
            <div class="rounded-3xl bg-white p-6 shadow-sm">
                <p class="text-sm text-slate-500">Stored Methods</p>
                <p class="mt-2 text-3xl font-semibold text-slate-900">{{ $company->paymentMethods->count() }}</p>
            </div>
        </div>

        <div class="mx-auto mt-6 grid max-w-7xl gap-6 sm:px-6 lg:grid-cols-2 lg:px-8">
            <section class="rounded-3xl bg-white p-6 shadow-sm lg:col-span-2">
                <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    <div>
                        <h3 class="text-lg font-semibold text-slate-900">Processing account</h3>
                        <p class="mt-1 text-sm text-slate-500">
                            Payments are only allowed when the receiving party has a verified Payload processing account.
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <a href="{{ route('processing.show') }}" class="rounded-full border border-slate-300 px-5 py-2 text-sm font-semibold text-slate-700">
                            Open processing page
                        </a>
                        <form method="POST" action="{{ route('processing.start') }}">
                            @csrf
                            <button class="rounded-full bg-slate-900 px-5 py-2 text-sm font-semibold text-white">
                                {{ $company->processingAccount?->onboarding_url ? 'Resume onboarding' : 'Start embedded onboarding' }}
                            </button>
                        </form>
                    </div>
                </div>
            </section>

            <section class="rounded-3xl bg-white p-6 shadow-sm">
                <div class="flex items-center justify-between">
                    <h3 class="text-lg font-semibold text-slate-900">Recent invoices</h3>
                    <a href="{{ route('company.invoices.index') }}" class="text-sm font-medium text-cyan-700">View all</a>
                </div>
                <div class="mt-4 space-y-3">
                    @forelse ($recentInvoices as $invoice)
                        <a href="{{ route('company.invoices.show', $invoice) }}" class="block rounded-2xl border border-slate-200 p-4 transition hover:border-cyan-300 hover:bg-cyan-50">
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="font-medium text-slate-900">{{ $invoice->number }} · {{ $invoice->title }}</p>
                                    <p class="text-sm text-slate-500">{{ $invoice->agent->name }}</p>
                                </div>
                                <div class="text-right">
                                    <p class="font-semibold text-slate-900">${{ number_format($invoice->total_amount, 2) }}</p>
                                    <p class="text-sm text-slate-500">{{ str($invoice->status)->headline() }}</p>
                                </div>
                            </div>
                        </a>
                    @empty
                        <p class="text-sm text-slate-500">No invoices yet.</p>
                    @endforelse
                </div>
            </section>

            <section class="rounded-3xl bg-white p-6 shadow-sm">
                <div class="flex items-center justify-between">
                    <h3 class="text-lg font-semibold text-slate-900">Recent bills</h3>
                    <a href="{{ route('company.bills.index') }}" class="text-sm font-medium text-cyan-700">View all</a>
                </div>
                <div class="mt-4 space-y-3">
                    @forelse ($recentBills as $bill)
                        <a href="{{ route('company.bills.show', $bill) }}" class="block rounded-2xl border border-slate-200 p-4 transition hover:border-cyan-300 hover:bg-cyan-50">
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="font-medium text-slate-900">{{ $bill->number }} · {{ $bill->title }}</p>
                                    <p class="text-sm text-slate-500">{{ $bill->agent->name }}</p>
                                </div>
                                <div class="text-right">
                                    <p class="font-semibold text-slate-900">${{ number_format($bill->amount, 2) }}</p>
                                    <p class="text-sm text-slate-500">{{ str($bill->status)->headline() }}</p>
                                </div>
                            </div>
                        </a>
                    @empty
                        <p class="text-sm text-slate-500">No bills yet.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
