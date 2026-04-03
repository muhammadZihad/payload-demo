<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="text-2xl font-semibold text-slate-900">Invoices</h2>
            <a href="{{ route('company.invoices.create') }}" class="rounded-full bg-slate-900 px-5 py-2 text-sm font-semibold text-white">Create invoice</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
            <div class="overflow-hidden rounded-3xl bg-white shadow-sm">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-slate-500">
                        <tr>
                            <th class="px-6 py-4">Invoice</th>
                            <th class="px-6 py-4">Agent</th>
                            <th class="px-6 py-4">Amount</th>
                            <th class="px-6 py-4">Status</th>
                            <th class="px-6 py-4"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($invoices as $invoice)
                            <tr>
                                <td class="px-6 py-4">
                                    <p class="font-medium text-slate-900">{{ $invoice->number }}</p>
                                    <p class="text-slate-500">{{ $invoice->title }}</p>
                                </td>
                                <td class="px-6 py-4">{{ $invoice->agent->name }}</td>
                                <td class="px-6 py-4">${{ number_format($invoice->total_amount, 2) }}</td>
                                <td class="px-6 py-4">{{ str($invoice->status)->headline() }}</td>
                                <td class="px-6 py-4 text-right">
                                    <a href="{{ route('company.invoices.show', $invoice) }}" class="font-medium text-cyan-700">Open</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-6 py-8 text-center text-slate-500">No invoices created yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
