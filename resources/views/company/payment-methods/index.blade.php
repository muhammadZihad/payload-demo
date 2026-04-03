<x-app-layout>
    <x-slot name="header">
        <h2 class="text-2xl font-semibold text-slate-900">Stored Payment Methods</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto grid max-w-7xl gap-6 sm:px-6 lg:grid-cols-[0.8fr,1.2fr] lg:px-8">
            <section class="rounded-3xl bg-white p-6 shadow-sm">
                <h3 class="text-lg font-semibold text-slate-900">Add method</h3>
                <form method="POST" action="{{ route('company.payment-methods.store') }}" class="mt-4 space-y-4">
                    @csrf
                    <div>
                        <x-input-label for="type" value="Type" />
                        <select id="type" name="type" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-slate-500 focus:ring-slate-500">
                            <option value="card">Credit card</option>
                            <option value="bank_account">ACH bank account</option>
                        </select>
                    </div>
                    <div>
                        <x-input-label for="label" value="Label" />
                        <x-text-input id="label" name="label" class="mt-1 block w-full" required />
                    </div>
                    <div>
                        <x-input-label for="brand" value="Card brand" />
                        <x-text-input id="brand" name="brand" class="mt-1 block w-full" />
                    </div>
                    <div>
                        <x-input-label for="bank_name" value="Bank name" />
                        <x-text-input id="bank_name" name="bank_name" class="mt-1 block w-full" />
                    </div>
                    <div>
                        <x-input-label for="last_four" value="Last four digits" />
                        <x-text-input id="last_four" name="last_four" maxlength="4" class="mt-1 block w-full" required />
                    </div>
                    <label class="flex items-center gap-3 text-sm text-slate-700">
                        <input type="checkbox" name="is_default" value="1" class="rounded border-gray-300 text-slate-900 shadow-sm focus:ring-slate-500">
                        Set as default payment method
                    </label>
                    <x-primary-button>Save method</x-primary-button>
                </form>
            </section>

            <section class="rounded-3xl bg-white p-6 shadow-sm">
                <h3 class="text-lg font-semibold text-slate-900">Saved methods</h3>
                <div class="mt-4 space-y-4">
                    @forelse ($methods as $method)
                        <div class="rounded-2xl border border-slate-200 p-4">
                            <form method="POST" action="{{ route('company.payment-methods.update', $method) }}">
                                @csrf
                                @method('PUT')
                                <div class="grid gap-4 md:grid-cols-2">
                                    <input type="hidden" name="type" value="{{ $method->type }}">
                                    <div>
                                        <x-input-label :for="'label-'.$method->id" value="Label" />
                                        <x-text-input :id="'label-'.$method->id" name="label" class="mt-1 block w-full" :value="$method->label" />
                                    </div>
                                    <div>
                                        <x-input-label :for="'last-four-'.$method->id" value="Last four" />
                                        <x-text-input :id="'last-four-'.$method->id" name="last_four" class="mt-1 block w-full" :value="$method->last_four" />
                                    </div>
                                    <div>
                                        <x-input-label :for="'brand-'.$method->id" value="Brand" />
                                        <x-text-input :id="'brand-'.$method->id" name="brand" class="mt-1 block w-full" :value="$method->brand" />
                                    </div>
                                    <div>
                                        <x-input-label :for="'bank-'.$method->id" value="Bank name" />
                                        <x-text-input :id="'bank-'.$method->id" name="bank_name" class="mt-1 block w-full" :value="$method->bank_name" />
                                    </div>
                                </div>
                                <div class="mt-4 flex items-center justify-between">
                                    <label class="flex items-center gap-3 text-sm text-slate-700">
                                        <input type="checkbox" name="is_default" value="1" class="rounded border-gray-300 text-slate-900 shadow-sm focus:ring-slate-500" @checked($method->is_default)>
                                        Default method
                                    </label>
                                    <x-primary-button>Update</x-primary-button>
                                </div>
                            </form>
                            <form method="POST" action="{{ route('company.payment-methods.destroy', $method) }}" class="mt-3">
                                @csrf
                                @method('DELETE')
                                <button class="rounded-full border border-rose-200 px-4 py-2 text-sm font-medium text-rose-700">Remove</button>
                            </form>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">No stored methods yet.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
