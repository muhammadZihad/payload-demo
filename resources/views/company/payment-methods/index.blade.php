<x-app-layout>
    <x-slot name="header">
        <h2 class="text-2xl font-semibold text-slate-900">Stored Payment Methods</h2>
    </x-slot>

    <style>
        [x-cloak] { display: none !important; }

        .payload-secure-field {
            min-height: 3.5rem;
            border: 1px solid rgb(226 232 240);
            border-radius: 1rem;
            background: white;
            padding: 0.875rem 1rem;
            display: flex;
            align-items: center;
            overflow: hidden;
        }

        .payload-secure-field iframe {
            width: 100% !important;
            min-height: 1.5rem !important;
        }

        details.saved-method-edit summary::-webkit-details-marker {
            display: none;
        }
    </style>

    <div class="py-8">
        <div class="mx-auto grid max-w-7xl gap-6 sm:px-6 lg:grid-cols-[0.95fr,1.05fr] lg:px-8">
            <section
                data-company-payment-method-root
                data-initial-customer-id="{{ $payloadCustomerId }}"
                class="rounded-3xl bg-white p-6 shadow-sm"
            >
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h3 class="text-lg font-semibold text-slate-900">Add method</h3>
                        <p class="mt-1 text-sm text-slate-500">
                            Payload hosts the sensitive card and bank inputs here, so our Laravel layer only receives the created payment method ID and non-sensitive display details.
                        </p>
                    </div>
                    <div class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium uppercase tracking-[0.2em] text-slate-600">
                        Secure capture
                    </div>
                </div>

                @if (! $payloadConfigured)
                    <div class="mt-6 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900">
                        <p class="font-semibold">Payload payment-method setup is unavailable.</p>
                        <p class="mt-2">Set `PAYLOAD_SECRET_KEY` in `.env` to enable embedded card entry, manual ACH verification, and Plaid bank linking on this page.</p>
                    </div>
                @else
                    <div class="mt-6 space-y-6">
                        @if ($errors->any())
                            <div class="rounded-2xl bg-rose-50 p-4 text-sm text-rose-700">
                                {{ $errors->first() }}
                            </div>
                        @endif

                        <div class="rounded-3xl bg-slate-50 p-5">
                            <p class="text-sm font-medium text-slate-700">Choose payment method</p>
                            <div class="mt-3 grid gap-3">
                                <label class="flex cursor-pointer items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4">
                                    <input name="type_selector" type="radio" value="card" class="text-slate-900 focus:ring-slate-500" checked>
                                    <span class="font-medium text-slate-900">Credit card</span>
                                </label>
                                <label class="flex cursor-pointer items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4">
                                    <input name="type_selector" type="radio" value="bank_account" class="text-slate-900 focus:ring-slate-500">
                                    <span class="font-medium text-slate-900">ACH bank account</span>
                                </label>
                            </div>
                        </div>

                        <div id="payment-method-feedback" class="hidden rounded-2xl p-4 text-sm"></div>

                        <form id="payload-card-form" class="space-y-4" pl-form="payment_method">
                            <input id="payload-card-customer-id" type="hidden" pl-input="customer_id" value="{{ $payloadCustomerId }}">
                            <input id="payload-card-default" type="hidden" pl-input="default_payment_method" value="false">

                            <div>
                                <x-input-label for="card-label" value="Label" />
                                <x-text-input id="card-label" class="mt-1 block w-full" required />
                            </div>
                            <div>
                                <x-input-label for="card-holder" value="Name on card" />
                                <x-text-input id="card-holder" pl-input="account_holder" class="mt-1 block w-full" autocomplete="cc-name" required />
                            </div>
                            <div>
                                <x-input-label for="card-postal" value="Billing postal code" />
                                <x-text-input id="card-postal" pl-input="billing_address[postal_code]" class="mt-1 block w-full" autocomplete="postal-code" />
                            </div>
                            <label class="flex items-center gap-3 text-sm text-slate-700">
                                <input id="card-is-default" type="checkbox" class="rounded border-gray-300 text-slate-900 shadow-sm focus:ring-slate-500">
                                Set as default payment method
                            </label>

                            <div class="space-y-4 rounded-3xl bg-slate-50 p-5">
                                <div>
                                    <p class="text-sm font-medium text-slate-700">Card number</p>
                                    <div class="payload-secure-field mt-1" pl-input="card_number"></div>
                                </div>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <p class="text-sm font-medium text-slate-700">Expiry</p>
                                        <div class="payload-secure-field mt-1" pl-input="expiry"></div>
                                    </div>
                                    <div>
                                        <p class="text-sm font-medium text-slate-700">Security code</p>
                                        <div class="payload-secure-field mt-1" pl-input="cvc"></div>
                                    </div>
                                </div>
                            </div>

                            <button id="payload-card-submit" type="submit" class="w-full rounded-full bg-slate-950 px-5 py-3 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-60">
                                <span>Save card</span>
                            </button>
                        </form>

                        <div id="bank-account-panel" class="hidden space-y-4">
                                <div class="rounded-3xl bg-slate-50 p-5">
                                <p class="text-sm font-medium text-slate-700">How should the bank account be added?</p>
                                <div class="mt-3 grid gap-3">
                                    <label class="flex cursor-pointer items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4">
                                        <input name="bank_mode" type="radio" value="manual" class="text-slate-900 focus:ring-slate-500" checked>
                                        <span>
                                            <span class="block font-medium text-slate-900">Manual bank details</span>
                                            <span class="block text-sm text-slate-500">Payload collects routing and account numbers securely, then starts the ACH verification flow for the saved method.</span>
                                        </span>
                                    </label>
                                    {{-- Plaid option commented out. To re-enable, uncomment this label, the plaid form below, and the plaid JS initialization. --}}
                                    {{--
                                    <label class="flex cursor-pointer items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4">
                                        <input name="bank_mode" type="radio" value="plaid" class="text-slate-900 focus:ring-slate-500">
                                        <span>
                                            <span class="block font-medium text-slate-900">Connect with Plaid</span>
                                            <span class="block text-sm text-slate-500">Linked accounts arrive already verified and can be stored immediately.</span>
                                        </span>
                                    </label>
                                    --}}
                                </div>
                            </div>

                            <form id="payload-bank-manual-form" class="space-y-4" pl-form="payment_method">
                                <input id="payload-bank-manual-customer-id" type="hidden" pl-input="customer_id" value="{{ $payloadCustomerId }}">
                                <input id="payload-bank-manual-default" type="hidden" pl-input="default_payment_method" value="false">

                                <div>
                                    <x-input-label for="bank-manual-label" value="Label" />
                                    <x-text-input id="bank-manual-label" class="mt-1 block w-full" required />
                                </div>
                                <div>
                                    <x-input-label for="bank-manual-holder" value="Account holder name" />
                                    <x-text-input id="bank-manual-holder" pl-input="account_holder" class="mt-1 block w-full" required />
                                </div>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <x-input-label for="bank-manual-type" value="Account type" />
                                        <select id="bank-manual-type" pl-input="account_type" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-slate-500 focus:ring-slate-500">
                                            <option value="checking">Checking</option>
                                            <option value="savings">Savings</option>
                                        </select>
                                    </div>  
                                </div>
                                <label class="flex items-center gap-3 text-sm text-slate-700">
                                    <input id="bank-manual-is-default" type="checkbox" class="rounded border-gray-300 text-slate-900 shadow-sm focus:ring-slate-500">
                                    Set as default payment method
                                </label>

                                <div class="space-y-4 rounded-3xl bg-slate-50 p-5">
                                    <div>
                                        <p class="text-sm font-medium text-slate-700">Routing number</p>
                                        <div class="payload-secure-field mt-1" pl-input="routing_number"></div>
                                    </div>
                                    <div>
                                        <p class="text-sm font-medium text-slate-700">Account number</p>
                                        <div class="payload-secure-field mt-1" pl-input="account_number"></div>
                                    </div>
                                    <div>
                                        <p class="text-sm font-medium text-slate-700">Confirm account number</p>
                                        <div class="payload-secure-field mt-1" pl-input="account_number" pl-confirm-only></div>
                                    </div>
                                </div>

                                <div class="rounded-2xl bg-cyan-50 p-4 text-sm text-cyan-900">
                                    Manual ACH payment methods are saved with verification metadata so the account can remain pending until Payload finishes verification.
                                </div>

                                <button id="payload-bank-manual-submit" type="submit" class="w-full rounded-full bg-slate-950 px-5 py-3 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-60">
                                    <span>Save bank account</span>
                                </button>
                            </form>

                            {{--
                                Plaid bank form commented out.
                                To re-enable: uncomment this form, the Plaid radio option above,
                                and the Plaid JS initialization block in the script section below.

                            <form id="payload-bank-plaid-form" class="hidden space-y-4" pl-form="payment_method">
                                <input id="payload-bank-plaid-customer-id" type="hidden" pl-input="customer_id" value="{{ $payloadCustomerId }}">
                                <input id="payload-bank-plaid-default" type="hidden" pl-input="default_payment_method" value="false">

                                <div>
                                    <x-input-label for="bank-plaid-label" value="Label" />
                                    <x-text-input id="bank-plaid-label" class="mt-1 block w-full" required />
                                </div>
                                <label class="flex items-center gap-3 text-sm text-slate-700">
                                    <input id="bank-plaid-is-default" type="checkbox" class="rounded border-gray-300 text-slate-900 shadow-sm focus:ring-slate-500">
                                    Set as default payment method
                                </label>

                                <div class="rounded-3xl bg-slate-50 p-5 text-sm text-slate-600">
                                    <p class="font-medium text-slate-900">Connect with Plaid</p>
                                    <p class="mt-2">Payload launches Plaid, creates the payment method from the selected account, and returns the created payment method ID without exposing raw bank data to this app.</p>
                                </div>

                                <button id="payload-bank-plaid-button" type="button" class="w-full rounded-full bg-slate-950 px-5 py-3 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-60">
                                    <span>Connect bank with Plaid</span>
                                </button>
                            </form>
                            --}}
                        </div>

                        <form id="payment-method-store-form" method="POST" action="{{ route('company.payment-methods.store') }}" class="hidden">
                            @csrf
                            <input id="store-provider-reference" type="hidden" name="provider_reference">
                            <input id="store-label" type="hidden" name="label">
                            <input id="store-is-default" type="hidden" name="is_default">
                        </form>
                    </div>
                @endif
            </section>

            <section class="rounded-3xl bg-white p-6 shadow-sm">
                <h3 class="text-lg font-semibold text-slate-900">Saved methods</h3>
                <div class="mt-4 space-y-4">
                    @forelse ($methods as $method)
                        @php
                            $isCard = $method->type === 'card';
                            $verificationStatus = $isCard ? null : ($method->metadata['verification_status'] ?? null);
                        @endphp
                        <div class="relative overflow-hidden rounded-[2rem] border border-slate-200 bg-white p-6 shadow-sm shadow-slate-100/80">
                            <form method="POST" action="{{ route('company.payment-methods.destroy', $method) }}" class="absolute right-5 top-5">
                                @csrf
                                @method('DELETE')
                                <button class="inline-flex h-10 w-10 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-400 transition hover:border-rose-200 hover:text-rose-600" aria-label="Delete payment method">
                                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M3 6h18"/>
                                        <path d="M8 6V4h8v2"/>
                                        <path d="M19 6l-1 14H6L5 6"/>
                                        <path d="M10 11v5"/>
                                        <path d="M14 11v5"/>
                                    </svg>
                                </button>
                            </form>

                            <div class="flex flex-wrap items-start justify-between gap-6 pr-14">
                                <div class="flex items-start gap-4">
                                    <x-payment-method-logo :type="$method->type" :brand="$method->brand" class="mt-0.5" />
                                    <div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <p class="text-2xl font-semibold tracking-tight text-slate-900">{{ $method->label }}</p>
                                            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium uppercase tracking-[0.15em] text-slate-600">
                                                {{ $isCard ? 'Card' : 'Bank' }}
                                            </span>
                                            @if ($method->is_default)
                                                <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-medium uppercase tracking-[0.15em] text-emerald-700">
                                                    Default
                                                </span>
                                            @endif
                                            @if ($verificationStatus)
                                                <span class="rounded-full bg-cyan-100 px-3 py-1 text-xs font-medium uppercase tracking-[0.15em] text-cyan-700">
                                                    {{ str($verificationStatus)->replace('_', ' ')->headline() }}
                                                </span>
                                            @endif
                                        </div>
                                        <p class="mt-2 text-lg text-slate-500">
                                            @if ($isCard)
                                                {{ $method->brand ?: 'Card' }} ending in {{ $method->last_four }}
                                            @else
                                                {{ $method->bank_name ?: 'Bank account' }} ending in {{ $method->last_four }}
                                            @endif
                                        </p>
                                        <p class="mt-3 text-xs uppercase tracking-[0.22em] text-slate-400">
                                            {{ str($method->status)->replace('_', ' ')->headline() }}
                                        </p>
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center gap-3">
                                    @if (! $method->is_default)
                                        <form method="POST" action="{{ route('company.payment-methods.update', $method) }}">
                                            @csrf
                                            @method('PUT')
                                            <input type="hidden" name="label" value="{{ $method->label }}">
                                            <input type="hidden" name="is_default" value="1">
                                            <button class="rounded-full border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 transition hover:border-slate-400 hover:bg-slate-50">
                                                Make default
                                            </button>
                                        </form>
                                    @endif
                                    <button type="button" data-payment-method-edit-toggle="payment-method-edit-{{ $method->id }}" class="rounded-full border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 transition hover:border-slate-400 hover:bg-slate-50">
                                        Rename
                                    </button>
                                </div>
                            </div>

                            <div id="payment-method-edit-{{ $method->id }}" class="mt-5 hidden rounded-2xl bg-slate-50 p-4">
                                <form method="POST" action="{{ route('company.payment-methods.update', $method) }}" class="flex flex-wrap items-end gap-4">
                                    @csrf
                                    @method('PUT')
                                    <div class="min-w-64 flex-1">
                                        <x-input-label :for="'label-'.$method->id" value="Label" />
                                        <x-text-input :id="'label-'.$method->id" name="label" class="mt-1 block w-full" :value="$method->label" />
                                    </div>
                                    @if ($method->is_default)
                                        <input type="hidden" name="is_default" value="1">
                                    @endif
                                    <button type="button" data-payment-method-edit-close="payment-method-edit-{{ $method->id }}" class="rounded-full border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 transition hover:border-slate-400 hover:bg-white">
                                        Cancel
                                    </button>
                                    <x-primary-button>Save label</x-primary-button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">No stored methods yet.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>

    @if ($payloadConfigured)
        <script src="https://payload.com/Payload.js"></script>
        <script>
            (() => {
                const root = document.querySelector('[data-company-payment-method-root]');

                if (!root) {
                    return;
                }

                const feedback = document.getElementById('payment-method-feedback');
                const paymentTypeInputs = Array.from(document.querySelectorAll('input[name="type_selector"]'));
                const bankModeInputs = Array.from(document.querySelectorAll('input[name="bank_mode"]'));
                const cardFormEl = document.getElementById('payload-card-form');
                const bankPanelEl = document.getElementById('bank-account-panel');
                const manualBankFormEl = document.getElementById('payload-bank-manual-form');
                const plaidBankFormEl = document.getElementById('payload-bank-plaid-form');
                const storeFormEl = document.getElementById('payment-method-store-form');
                const storeProviderReferenceEl = document.getElementById('store-provider-reference');
                const storeLabelEl = document.getElementById('store-label');
                const storeIsDefaultEl = document.getElementById('store-is-default');
                const initialCustomerId = root.dataset.initialCustomerId || '';
                let customerId = initialCustomerId;

                const setFeedback = (message, tone = 'info') => {
                    if (!feedback) {
                        return;
                    }

                    feedback.textContent = message;
                    feedback.className = 'rounded-2xl p-4 text-sm';

                    if (!message) {
                        feedback.classList.add('hidden');
                        return;
                    }

                    feedback.classList.remove('hidden');

                    if (tone === 'error') {
                        feedback.classList.add('bg-rose-50', 'text-rose-700');
                    } else if (tone === 'success') {
                        feedback.classList.add('bg-emerald-50', 'text-emerald-800');
                    } else {
                        feedback.classList.add('bg-slate-100', 'text-slate-700');
                    }
                };

                const setButtonLoading = (buttonId, loadingText, isLoading) => {
                    const button = document.getElementById(buttonId);

                    if (!button) {
                        return;
                    }

                    button.disabled = isLoading;
                    button.textContent = isLoading ? loadingText : button.dataset.defaultLabel;
                };

                const syncCustomerIds = () => {
                    ['payload-card-customer-id', 'payload-bank-manual-customer-id', 'payload-bank-plaid-customer-id']
                        .forEach((id) => {
                            const input = document.getElementById(id);

                            if (input) {
                                input.value = customerId;
                            }
                        });
                };

                const updateVisibility = () => {
                    const paymentType = document.querySelector('input[name="type_selector"]:checked')?.value || 'card';
                    const bankMode = document.querySelector('input[name="bank_mode"]:checked')?.value || 'manual';

                    cardFormEl?.classList.toggle('hidden', paymentType !== 'card');
                    bankPanelEl?.classList.toggle('hidden', paymentType !== 'bank_account');
                    manualBankFormEl?.classList.toggle('hidden', paymentType !== 'bank_account' || bankMode !== 'manual');
                    plaidBankFormEl?.classList.toggle('hidden', paymentType !== 'bank_account' || bankMode !== 'plaid');
                };

                const submitCreatedPaymentMethod = (event, mode) => {
                    const paymentMethodId = event?.payment_method_id
                        || event?.payment_method?.id
                        || event?.target?.querySelector('input[name="pl_payment_method_id"]')?.value;

                    if (!paymentMethodId) {
                        setFeedback('Payload did not return a payment method reference.', 'error');
                        return;
                    }

                    const label = mode === 'card'
                        ? document.getElementById('card-label')?.value
                        : mode === 'manual'
                            ? document.getElementById('bank-manual-label')?.value
                            : document.getElementById('bank-plaid-label')?.value;
                    const isDefault = mode === 'card'
                        ? document.getElementById('card-is-default')?.checked
                        : mode === 'manual'
                            ? document.getElementById('bank-manual-is-default')?.checked
                            : document.getElementById('bank-plaid-is-default')?.checked;

                    storeProviderReferenceEl.value = paymentMethodId;
                    storeLabelEl.value = label || '';
                    storeIsDefaultEl.value = isDefault ? '1' : '';
                    setFeedback('Payload created the payment method. Saving it locally...', 'success');
                    storeFormEl?.submit();
                };

                const handlePayloadError = (event, mode) => {
                    setButtonLoading(
                        mode === 'card' ? 'payload-card-submit' : mode === 'manual' ? 'payload-bank-manual-submit' : 'payload-bank-plaid-button',
                        mode === 'plaid' ? 'Launching Plaid...' : 'Saving...',
                        false
                    );

                    setFeedback(
                        event?.error_description
                            || event?.message
                            || event?.error?.message
                            || 'Payload could not create the payment method.',
                        'error'
                    );
                };

                ['payload-card-submit', 'payload-bank-manual-submit', 'payload-bank-plaid-button'].forEach((id) => {
                    const button = document.getElementById(id);
                    if (button) {
                        button.dataset.defaultLabel = button.textContent.trim();
                    }
                });

                paymentTypeInputs.forEach((input) => input.addEventListener('change', updateVisibility));
                bankModeInputs.forEach((input) => input.addEventListener('change', updateVisibility));

                document.getElementById('card-is-default')?.addEventListener('change', (event) => {
                    document.getElementById('payload-card-default').value = event.target.checked ? 'true' : 'false';
                });
                document.getElementById('bank-manual-is-default')?.addEventListener('change', (event) => {
                    document.getElementById('payload-bank-manual-default').value = event.target.checked ? 'true' : 'false';
                });
                document.getElementById('bank-plaid-is-default')?.addEventListener('change', (event) => {
                    document.getElementById('payload-bank-plaid-default').value = event.target.checked ? 'true' : 'false';
                });

                updateVisibility();
                syncCustomerIds();

                document.querySelectorAll('[data-payment-method-edit-toggle]').forEach((button) => {
                    button.addEventListener('click', () => {
                        const target = document.getElementById(button.dataset.paymentMethodEditToggle);
                        target?.classList.toggle('hidden');
                    });
                });

                document.querySelectorAll('[data-payment-method-edit-close]').forEach((button) => {
                    button.addEventListener('click', () => {
                        const target = document.getElementById(button.dataset.paymentMethodEditClose);
                        target?.classList.add('hidden');
                    });
                });

                (async () => {
                    setFeedback('Preparing Payload secure inputs...', 'info');

                    try {
                        const response = await fetch(@json(route('company.payment-methods.token')), {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content'),
                            },
                            body: JSON.stringify({}),
                        });

                        const payload = await response.json();

                        if (!response.ok) {
                            throw new Error(payload.message || 'Unable to create a Payload client token.');
                        }

                        customerId = payload.customer_id || customerId;
                        syncCustomerIds();

                        if (typeof window.Payload !== 'function') {
                            throw new Error('Payload.js failed to load.');
                        }

                        window.Payload(payload.client_token);

                        const cardForm = new window.Payload.Form({
                            form: cardFormEl,
                            preventDefaultOnSubmit: true,
                        });
                        cardForm.on('success', (event) => submitCreatedPaymentMethod(event, 'card'));
                        cardForm.on('created', (event) => submitCreatedPaymentMethod(event, 'card'));
                        cardForm.on('error', (event) => handlePayloadError(event, 'card'));

                        const manualBankForm = new window.Payload.Form({
                            form: manualBankFormEl,
                            preventDefaultOnSubmit: true,
                        });
                        manualBankForm.on('success', (event) => submitCreatedPaymentMethod(event, 'manual'));
                        manualBankForm.on('created', (event) => submitCreatedPaymentMethod(event, 'manual'));
                        manualBankForm.on('error', (event) => handlePayloadError(event, 'manual'));

                        // Plaid form initialization commented out.
                        // To re-enable: uncomment the plaid form HTML and the Plaid radio option above.
                        //
                        // const plaidForm = new window.Payload.Form({
                        //     form: plaidBankFormEl,
                        //     preventDefaultOnSubmit: true,
                        // }).plaid(document.getElementById('payload-bank-plaid-button'));
                        // plaidForm.on('success', (event) => submitCreatedPaymentMethod(event, 'plaid'));
                        // plaidForm.on('created', (event) => submitCreatedPaymentMethod(event, 'plaid'));
                        // plaidForm.on('error', (event) => handlePayloadError(event, 'plaid'));

                        cardFormEl?.addEventListener('submit', () => setButtonLoading('payload-card-submit', 'Saving card...', true));
                        manualBankFormEl?.addEventListener('submit', () => setButtonLoading('payload-bank-manual-submit', 'Saving bank account...', true));
                        // Plaid button click handler commented out:
                        // document.getElementById('payload-bank-plaid-button')?.addEventListener('click', () => setButtonLoading('payload-bank-plaid-button', 'Launching Plaid...', true));

                        setFeedback('Secure payment fields are ready.', 'success');
                    } catch (error) {
                        setFeedback(error.message || 'Payload secure fields could not be initialized.', 'error');
                    }
                })();
            })();
        </script>
    @endif
</x-app-layout>
