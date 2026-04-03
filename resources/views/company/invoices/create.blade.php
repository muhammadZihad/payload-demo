<x-app-layout>
    <x-slot name="header">
        <h2 class="text-2xl font-semibold text-slate-900">Create Invoice</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-4xl sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('company.invoices.store') }}" class="space-y-6 rounded-3xl bg-white p-6 shadow-sm">
                @csrf
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <x-input-label for="agent_id" value="Agent" />
                        <select id="agent_id" name="agent_id" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-slate-500 focus:ring-slate-500">
                            @foreach ($agents as $agent)
                                <option value="{{ $agent->id }}">{{ $agent->name }} · {{ $agent->email }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-input-label for="due_date" value="Due date" />
                        <x-text-input id="due_date" name="due_date" type="date" class="mt-1 block w-full" />
                    </div>
                </div>

                <div>
                    <x-input-label for="title" value="Invoice title" />
                    <x-text-input id="title" name="title" class="mt-1 block w-full" required />
                </div>

                <div>
                    <x-input-label for="description" value="Description" />
                    <textarea id="description" name="description" rows="3" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-slate-500 focus:ring-slate-500"></textarea>
                </div>

                <div class="rounded-2xl border border-slate-200 p-4">
                    <h3 class="text-lg font-semibold text-slate-900">Line items</h3>
                    <div class="mt-4 space-y-4">
                        @for ($i = 0; $i < 3; $i++)
                            <div class="grid gap-4 md:grid-cols-[1.6fr,0.5fr,0.7fr]">
                                <x-text-input name="items[{{ $i }}][description]" placeholder="Item description" />
                                <x-text-input name="items[{{ $i }}][quantity]" type="number" min="1" value="{{ $i === 0 ? 1 : '' }}" placeholder="Qty" />
                                <x-text-input name="items[{{ $i }}][unit_amount]" type="number" min="0.01" step="0.01" placeholder="Unit amount" />
                            </div>
                        @endfor
                    </div>
                </div>

                <label class="flex items-center gap-3 rounded-2xl bg-slate-50 p-4 text-sm text-slate-700">
                    <input type="checkbox" name="send_now" value="1" class="rounded border-gray-300 text-slate-900 shadow-sm focus:ring-slate-500" checked>
                    Send invoice email immediately with a public payment link
                </label>

                <x-primary-button>Create invoice</x-primary-button>
            </form>
        </div>
    </div>
</x-app-layout>
