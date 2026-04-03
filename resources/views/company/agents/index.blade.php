<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="text-2xl font-semibold text-slate-900">Agents</h2>
            <p class="text-sm text-slate-500">Assign and manage the agents working with {{ $company->name }}.</p>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto grid max-w-7xl gap-6 sm:px-6 lg:grid-cols-[0.8fr,1.2fr] lg:px-8">
            <section class="rounded-3xl bg-white p-6 shadow-sm">
                <h3 class="text-lg font-semibold text-slate-900">Add agent</h3>
                <form method="POST" action="{{ route('company.agents.store') }}" class="mt-4 space-y-4">
                    @csrf
                    <div>
                        <x-input-label for="name" value="Name" />
                        <x-text-input id="name" name="name" class="mt-1 block w-full" required />
                    </div>
                    <div>
                        <x-input-label for="email" value="Email" />
                        <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" required />
                    </div>
                    <x-primary-button>Add agent</x-primary-button>
                </form>
            </section>

            <section class="rounded-3xl bg-white p-6 shadow-sm">
                <h3 class="text-lg font-semibold text-slate-900">Current roster</h3>
                <div class="mt-4 space-y-3">
                    @forelse ($agents as $agent)
                        <div class="flex items-center justify-between rounded-2xl border border-slate-200 p-4">
                            <div>
                                <p class="font-medium text-slate-900">{{ $agent->name }}</p>
                                <p class="text-sm text-slate-500">{{ $agent->email }}</p>
                                <p class="mt-1 text-xs text-slate-400">Processing {{ str($agent->processingAccount?->status ?? 'not_started')->headline() }}</p>
                            </div>
                            <form method="POST" action="{{ route('company.agents.destroy', $agent) }}">
                                @csrf
                                @method('DELETE')
                                <button class="rounded-full border border-rose-200 px-4 py-2 text-sm font-medium text-rose-700">Remove</button>
                            </form>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">No agents assigned yet.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
