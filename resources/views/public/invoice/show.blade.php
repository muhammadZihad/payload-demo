<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $invoice->number }} Payment</title>
        <script src="https://cdn.plaid.com/link/v2/stable/link-initialize.js"></script>
        <script src="https://payload.com/Payload.js"></script>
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
        </style>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-slate-950 text-slate-100">
        <div class="mx-auto max-w-5xl px-6 py-10">
            <div class="grid gap-6 lg:grid-cols-[1.1fr,0.9fr]">
                <section class="rounded-3xl border border-white/10 bg-white/5 p-8">
                    <p class="text-sm uppercase tracking-[0.25em] text-cyan-300">Public invoice payment</p>
                    <h1 class="mt-3 text-3xl font-semibold text-white">{{ $invoice->number }}</h1>
                    <p class="mt-2 text-slate-300">{{ $invoice->title }} for {{ $invoice->company->name }}</p>

                    <div class="mt-6 space-y-3">
                        @foreach ($invoice->items as $item)
                            <div class="flex items-center justify-between rounded-2xl bg-slate-900/70 p-4">
                                <div>
                                    <p class="font-medium text-white">{{ $item->description }}</p>
                                    <p class="text-sm text-slate-400">{{ $item->quantity }} × ${{ number_format($item->unit_amount, 2) }}</p>
                                </div>
                                <p class="font-semibold text-white">${{ number_format($item->line_total, 2) }}</p>
                            </div>
                        @endforeach
                    </div>
                </section>

                <section
                    x-data="publicInvoicePayment({
                        initialPaymentChannel: '{{ old('payment_channel', 'card') }}',
                        payloadCardTokenUrl: '{{ route('invoices.public.payload.card-token', $invoice->payment_token) }}',
                        plaidLinkTokenUrl: '{{ route('invoices.public.plaid.link-token', $invoice->payment_token) }}',
                        initialPlaid: {
                            publicToken: '{{ old('plaid_public_token') }}',
                            accountId: '{{ old('plaid_account_id') }}',
                            accountName: '{{ old('plaid_account_name') }}',
                            accountMask: '{{ old('plaid_account_mask') }}',
                            institutionName: '{{ old('plaid_institution_name') }}',
                        }
                    })"
                    class="rounded-3xl border border-cyan-400/20 bg-white p-8 text-slate-900"
                >
                    <h2 class="text-xl font-semibold">Pay this invoice</h2>
                    <div class="mt-4 space-y-3 text-sm">
                        <div class="flex justify-between"><span class="text-slate-500">Invoice amount</span><span>${{ number_format($invoice->total_amount, 2) }}</span></div>
                        <div class="flex justify-between"><span class="text-slate-500">Platform fee</span><span>${{ number_format($invoice->platform_fee_amount, 2) }}</span></div>
                        <div class="flex justify-between"><span class="text-slate-500">Payload fee</span><span>${{ number_format($invoice->payload_fee_amount, 2) }}</span></div>
                        <div class="flex justify-between border-t border-slate-200 pt-3 font-semibold"><span>Net to company</span><span>${{ number_format($invoice->net_amount, 2) }}</span></div>
                    </div>

                    @if (! $invoice->company->processingAccount?->isVerified())
                        <div class="mt-6 rounded-2xl bg-amber-50 p-4 text-sm text-amber-800">
                            Payment is blocked until the company completes and verifies its processing account.
                        </div>
                    @elseif (! $invoice->isPayable())
                        <div class="mt-6 rounded-2xl bg-slate-100 p-4 text-sm text-slate-700">
                            This payment link is no longer active.
                        </div>
                    @else
                        <form id="public-invoice-payment-form" method="POST" action="{{ route('invoices.public.pay', $invoice->payment_token) }}" class="mt-6 space-y-4" pl-form="payment">
                            @csrf
                            <input type="hidden" name="pl_transaction_id" x-model="card.transactionId">
                            <input id="public-invoice-card-holder-hidden" type="hidden" pl-input="account_holder" value="{{ old('account_holder_name') }}">
                            <input id="public-invoice-card-postal-hidden" type="hidden" pl-input="billing_address[postal_code]" value="{{ old('billing_postal_code') }}">
                            @if ($errors->any())
                                <div class="rounded-2xl bg-rose-50 p-4 text-sm text-rose-700">
                                    {{ $errors->first() }}
                                </div>
                            @endif
                            <div>
                                <p class="text-sm font-medium text-slate-700">Choose payment method</p>
                                <div class="mt-3 grid gap-3">
                                    <label class="flex items-center gap-3 rounded-2xl border border-slate-200 p-4">
                                        <input x-model="paymentChannel" type="radio" name="payment_channel" value="card" checked class="text-slate-900 focus:ring-slate-500">
                                        <span>Credit card</span>
                                    </label>
                                    <label class="flex items-center gap-3 rounded-2xl border border-slate-200 p-4">
                                        <input x-model="paymentChannel" type="radio" name="payment_channel" value="bank_account" class="text-slate-900 focus:ring-slate-500">
                                        <span>ACH bank transfer</span>
                                    </label>
                                </div>
                            </div>

                            <div class="grid gap-4 sm:grid-cols-2">
                                <div class="sm:col-span-2">
                                    <label for="account_holder_name" class="text-sm font-medium text-slate-700">Name on payment method</label>
                                    <input id="account_holder_name" name="account_holder_name" type="text" value="{{ old('account_holder_name') }}" autocomplete="cc-name" class="mt-1 block w-full rounded-2xl border-slate-200 shadow-sm focus:border-slate-400 focus:ring-slate-400">
                                    @error('account_holder_name')
                                        <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div class="sm:col-span-2">
                                    <label for="payer_email" class="text-sm font-medium text-slate-700">Receipt email</label>
                                    <input id="payer_email" name="payer_email" type="email" value="{{ old('payer_email') }}" autocomplete="email" class="mt-1 block w-full rounded-2xl border-slate-200 shadow-sm focus:border-slate-400 focus:ring-slate-400">
                                    @error('payer_email')
                                        <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>

                            <div x-show="paymentChannel === 'card'" x-cloak class="space-y-4 rounded-3xl bg-slate-50 p-5">
                                <div id="payload-card-status" class="hidden rounded-2xl p-4 text-sm"></div>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <label class="text-sm font-medium text-slate-700">Card number</label>
                                        <div class="payload-secure-field mt-1" pl-input="card_number"></div>
                                    </div>
                                    <div>
                                        <label class="text-sm font-medium text-slate-700">Expiry</label>
                                        <div class="payload-secure-field mt-1" pl-input="expiry"></div>
                                    </div>
                                </div>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <label class="text-sm font-medium text-slate-700">CVC</label>
                                        <div class="payload-secure-field mt-1" pl-input="card_code"></div>
                                    </div>
                                    <div></div>
                                </div>
                                <div>
                                    <label for="billing_postal_code" class="text-sm font-medium text-slate-700">Billing postal code</label>
                                    <input id="billing_postal_code" name="billing_postal_code" type="text" autocomplete="postal-code" value="{{ old('billing_postal_code') }}" class="mt-1 block w-full rounded-2xl border-slate-200 shadow-sm focus:border-slate-400 focus:ring-slate-400">
                                    @error('billing_postal_code')
                                        <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                                    @enderror
                                </div>
                                <button id="payload-card-secure-submit" type="submit" class="hidden">Secure submit</button>
                                @error('pl_transaction_id')
                                    <p class="text-sm text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div x-show="paymentChannel === 'bank_account'" x-cloak class="space-y-4 rounded-3xl bg-slate-50 p-5">
                                <input type="hidden" name="plaid_public_token" x-model="plaid.publicToken">
                                <input type="hidden" name="plaid_account_id" x-model="plaid.accountId">
                                <input type="hidden" name="plaid_account_name" x-model="plaid.accountName">
                                <input type="hidden" name="plaid_account_mask" x-model="plaid.accountMask">
                                <input type="hidden" name="plaid_institution_name" x-model="plaid.institutionName">

                                <div class="rounded-2xl border border-slate-200 bg-white p-4">
                                    <p class="text-sm font-medium text-slate-700">Connect a bank account with Plaid</p>
                                    <p class="mt-1 text-sm text-slate-500">Securely choose a checking or savings account. We’ll use the selected account for this ACH payment.</p>

                                    <template x-if="plaid.accountId">
                                        <div class="mt-4 rounded-2xl bg-emerald-50 p-4 text-sm text-emerald-800">
                                            <p class="font-medium" x-text="plaid.institutionName || 'Bank account connected'"></p>
                                            <p class="mt-1" x-text="plaidAccountSummary()"></p>
                                        </div>
                                    </template>

                                    <button
                                        type="button"
                                        @click="openPlaid()"
                                        :disabled="plaid.loading"
                                        class="mt-4 inline-flex rounded-full bg-slate-950 px-4 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-60"
                                    >
                                        <span x-show="!plaid.loading" x-text="plaid.accountId ? 'Reconnect bank account' : 'Connect bank account'"></span>
                                        <span x-show="plaid.loading">Loading Plaid...</span>
                                    </button>

                                    <template x-if="plaid.error">
                                        <p class="mt-3 text-sm text-rose-600" x-text="plaid.error"></p>
                                    </template>
                                </div>

                                @error('plaid_public_token')
                                    <p class="text-sm text-rose-600">{{ $message }}</p>
                                @enderror
                                @error('plaid_account_id')
                                    <p class="text-sm text-rose-600">{{ $message }}</p>
                                @enderror
                                @error('plaid_account_name')
                                    <p class="text-sm text-rose-600">{{ $message }}</p>
                                @enderror
                                @error('plaid_account_mask')
                                    <p class="text-sm text-rose-600">{{ $message }}</p>
                                @enderror
                                @error('plaid_institution_name')
                                        <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="rounded-2xl bg-cyan-50 p-4 text-sm text-cyan-900">
                                Your payment details are submitted to Payload for live processing using the payment method you choose here.
                            </div>
                            <button type="submit" @click.prevent="submitPayment($event)" class="w-full rounded-full bg-slate-950 px-5 py-3 text-sm font-semibold text-white">Pay invoice</button>
                        </form>
                    @endif
                </section>
            </div>
        </div>
        <script>
            document.addEventListener('alpine:init', () => {
                Alpine.data('publicInvoicePayment', ({ initialPaymentChannel, payloadCardTokenUrl, plaidLinkTokenUrl, initialPlaid }) => ({
                    paymentChannel: initialPaymentChannel,
                    payloadCardTokenUrl,
                    plaidLinkTokenUrl,
                    card: {
                        ready: false,
                        loading: false,
                        initialized: false,
                        transactionId: '{{ old('pl_transaction_id') }}',
                    },
                    plaid: {
                        loading: false,
                        error: '',
                        publicToken: initialPlaid.publicToken ?? '',
                        accountId: initialPlaid.accountId ?? '',
                        accountName: initialPlaid.accountName ?? '',
                        accountMask: initialPlaid.accountMask ?? '',
                        institutionName: initialPlaid.institutionName ?? '',
                    },
                    async init() {
                        if (this.paymentChannel === 'card') {
                            await this.ensureCardForm();
                        }
                    },
                    async ensureCardForm() {
                        if (this.card.initialized) {
                            return;
                        }

                        this.card.loading = true;
                        this.setCardStatus('Preparing secure card fields...', 'info');

                        try {
                            const response = await window.axios.get(this.payloadCardTokenUrl);
                            const clientToken = response.data.client_token;

                            if (!window.Payload || !clientToken) {
                                throw new Error('Payload secure payment form could not be initialized.');
                            }

                            window.Payload(clientToken);

                            const payloadForm = new window.Payload.Form({
                                form: document.getElementById('public-invoice-payment-form'),
                                preventDefaultOnSubmit: true,
                            });

                            const handleCardSuccess = (event, tone = 'success') => {
                                this.card.transactionId = event?.transaction_id
                                    || event?.target?.querySelector('input[name="pl_transaction_id"]')?.value
                                    || '';

                                if (!this.card.transactionId) {
                                    this.setCardStatus('Payload did not return a transaction reference.', 'error');
                                    return;
                                }

                                this.setCardStatus(
                                    tone === 'success'
                                        ? 'Card authorized. Finalizing your payment...'
                                        : 'Payment submitted. Waiting for processor confirmation...',
                                    tone
                                );
                                document.getElementById('public-invoice-payment-form')?.submit();
                            };

                            payloadForm.on('authorized', (event) => handleCardSuccess(event, 'warning'));
                            payloadForm.on('processed', (event) => handleCardSuccess(event, 'success'));
                            payloadForm.on('success', (event) => handleCardSuccess(event, 'success'));
                            payloadForm.on('declined', (event) => {
                                this.setCardStatus(event?.message || 'The card was declined.', 'error');
                            });
                            payloadForm.on('error', (event) => {
                                this.setCardStatus(event?.message || event?.error_description || 'Payload could not authorize this card.', 'error');
                            });
                            payloadForm.on('invalid', () => {
                                this.setCardStatus('Please review the highlighted card details and billing postal code.', 'error');
                            });

                            this.card.initialized = true;
                            this.card.ready = true;
                            this.setCardStatus('Secure card form ready.', 'success');
                        } catch (error) {
                            this.card.ready = false;
                            this.setCardStatus(error?.response?.data?.message || error?.message || 'Payload secure card form could not start.', 'error');
                        } finally {
                            this.card.loading = false;
                        }
                    },
                    async submitPayment(event) {
                        if (this.paymentChannel !== 'card') {
                            event.target.form.submit();
                            return;
                        }

                        this.card.transactionId = '';
                        document.getElementById('public-invoice-card-holder-hidden').value = document.getElementById('account_holder_name').value || '';
                        document.getElementById('public-invoice-card-postal-hidden').value = document.getElementById('billing_postal_code').value || '';

                        await this.ensureCardForm();

                        if (!this.card.ready) {
                            return;
                        }

                        document.getElementById('payload-card-secure-submit')?.click();
                    },
                    setCardStatus(message, tone = 'info') {
                        const container = document.getElementById('payload-card-status');

                        if (!container) {
                            return;
                        }

                        container.textContent = message;
                        container.classList.remove('hidden', 'bg-rose-50', 'text-rose-700', 'bg-emerald-50', 'text-emerald-800', 'bg-amber-50', 'text-amber-800', 'bg-slate-100', 'text-slate-700');

                        if (tone === 'error') {
                            container.classList.add('bg-rose-50', 'text-rose-700');
                        } else if (tone === 'warning') {
                            container.classList.add('bg-amber-50', 'text-amber-800');
                        } else if (tone === 'success') {
                            container.classList.add('bg-emerald-50', 'text-emerald-800');
                        } else {
                            container.classList.add('bg-slate-100', 'text-slate-700');
                        }
                    },
                    async openPlaid() {
                        this.plaid.error = '';
                        this.plaid.loading = true;

                        try {
                            const response = await window.axios.get(this.plaidLinkTokenUrl);
                            const linkToken = response.data.link_token;

                            if (!window.Plaid || !linkToken) {
                                throw new Error('Plaid could not be initialized.');
                            }

                            const handler = window.Plaid.create({
                                token: linkToken,
                                onSuccess: (publicToken, metadata) => {
                                    const selectedAccount = (metadata.accounts || [])[0];

                                    this.plaid.publicToken = publicToken;
                                    this.plaid.accountId = selectedAccount?.id || '';
                                    this.plaid.accountName = selectedAccount?.name || '';
                                    this.plaid.accountMask = selectedAccount?.mask || '';
                                    this.plaid.institutionName = metadata.institution?.name || '';
                                    this.plaid.error = this.plaid.accountId ? '' : 'Select a bank account to continue.';
                                },
                                onExit: (error) => {
                                    if (error?.display_message || error?.error_message) {
                                        this.plaid.error = error.display_message || error.error_message;
                                    }
                                },
                            });

                            handler.open();
                        } catch (error) {
                            this.plaid.error = error?.response?.data?.message || error?.message || 'Plaid could not start right now.';
                        } finally {
                            this.plaid.loading = false;
                        }
                    },
                    plaidAccountSummary() {
                        const parts = [];

                        if (this.plaid.accountName) {
                            parts.push(this.plaid.accountName);
                        }

                        if (this.plaid.accountMask) {
                            parts.push(`ending in ${this.plaid.accountMask}`);
                        }

                        return parts.join(' • ');
                    },
                }));
            });
        </script>
    </body>
</html>
