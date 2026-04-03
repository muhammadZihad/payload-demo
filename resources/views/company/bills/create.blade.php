<x-app-layout>
    <x-slot name="header">
        <h2 class="text-2xl font-semibold text-slate-900">Create Bill</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-3xl sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('company.bills.store') }}" class="space-y-6 rounded-3xl bg-white p-6 shadow-sm">
                @csrf
                <div>
                    <x-input-label for="agent_id" value="Agent" />
                    <select id="agent_id" name="agent_id" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-slate-500 focus:ring-slate-500">
                        @foreach ($agents as $agent)
                            <option value="{{ $agent->id }}">{{ $agent->name }} · {{ $agent->email }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="title" value="Bill title" />
                    <x-text-input id="title" name="title" class="mt-1 block w-full" required />
                </div>
                <div>
                    <x-input-label for="description" value="Description" />
                    <textarea id="description" name="description" rows="3" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-slate-500 focus:ring-slate-500"></textarea>
                </div>
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <x-input-label for="amount" value="Amount" />
                        <x-text-input id="amount" name="amount" type="number" step="0.01" min="0.01" class="mt-1 block w-full" required />
                    </div>
                    <div>
                        <x-input-label for="due_date" value="Due date" />
                        <x-text-input id="due_date" name="due_date" type="date" class="mt-1 block w-full" />
                    </div>
                </div>

                <x-primary-button>Create bill</x-primary-button>
            </form>
        </div>
    </div>
</x-app-layout>
