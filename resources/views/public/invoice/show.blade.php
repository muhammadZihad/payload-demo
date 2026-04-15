<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $invoice->number }} Payment</title>
        {{-- Plaid integration commented out — Payload.js secure fields handle ACH directly --}}
        {{-- <script src="https://cdn.plaid.com/link/v2/stable/link-initialize.js"></script> --}}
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
                            <input type="hidden" name="pl_transaction_id" x-model="transactionId">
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

                            {{-- Card secure fields --}}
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

                            {{--
                                ACH bank account secure fields (Payload.js).
                                Plaid integration is commented out below — re-enable if Plaid is required in future.
                            --}}
                            <div x-show="paymentChannel === 'bank_account'" x-cloak class="space-y-4 rounded-3xl bg-slate-50 p-5">
                                <div id="payload-ach-status" class="hidden rounded-2xl p-4 text-sm"></div>
                                <div>
                                    <label for="bank_account_type" class="text-sm font-medium text-slate-700">Account type</label>
                                    <select id="bank_account_type" pl-input="account_type" class="mt-1 block w-full rounded-2xl border-slate-200 shadow-sm focus:border-slate-400 focus:ring-slate-400 text-slate-900">
                                        <option value="checking">Checking</option>
                                        <option value="savings">Savings</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="text-sm font-medium text-slate-700">Routing number</label>
                                    <div class="payload-secure-field mt-1" pl-input="routing_number"></div>
                                </div>
                                <div>
                                    <label class="text-sm font-medium text-slate-700">Account number</label>
                                    <div class="payload-secure-field mt-1" pl-input="account_number"></div>
                                </div>
                                <div>
                                    <label class="text-sm font-medium text-slate-700">Confirm account number</label>
                                    <div class="payload-secure-field mt-1" pl-input="account_number" pl-confirm-only></div>
                                </div>
                                <button id="payload-ach-secure-submit" type="submit" class="hidden">Secure ACH submit</button>
                            </div>

                            {{--
                            PLAID ACH — commented out. To re-enable:
                            1. Uncomment the Plaid CDN script in <head>
                            2. Uncomment the Plaid hidden inputs and UI below
                            3. Restore plaid state and openPlaid() in the Alpine component
                            4. Restore the plaidLinkToken route and controller method
                            5. Restore the plaid validation rules in PayInvoiceRequest
                            6. Restore resolvePlaidBankAccount() in PublicInvoicePaymentService

                            <div x-show="paymentChannel === 'bank_account'" x-cloak>
                                <input type="hidden" name="plaid_public_token" x-model="plaid.publicToken">
                                <input type="hidden" name="plaid_account_id" x-model="plaid.accountId">
                                <input type="hidden" name="plaid_account_name" x-model="plaid.accountName">
                                <input type="hidden" name="plaid_account_mask" x-model="plaid.accountMask">
                                <input type="hidden" name="plaid_institution_name" x-model="plaid.institutionName">
                                ... Plaid Link button UI ...
                            </div>
                            --}}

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
                Alpine.data('publicInvoicePayment', ({ initialPaymentChannel, payloadCardTokenUrl }) => ({
                    paymentChannel: initialPaymentChannel,
                    payloadCardTokenUrl,
                    transactionId: '{{ old('pl_transaction_id') }}',
                    payloadForm: null,
                    formReady: false,
                    formLoading: false,
                    formInitialized: false,

                    /*
                     * Plaid state commented out — ACH now uses Payload.js secure fields.
                     *
                     * plaid: {
                     *     loading: false,
                     *     error: '',
                     *     publicToken: '',
                     *     accountId: '',
                     *     accountName: '',
                     *     accountMask: '',
                     *     institutionName: '',
                     * },
                     */

                    async init() {
                        await this.ensurePayloadForm();
                    },

                    async ensurePayloadForm() {
                        if (this.formInitialized) {
                            return;
                        }

                        this.formLoading = true;
                        this.setStatus('card', 'Preparing secure payment fields...', 'info');

                        try {
                            const response = await window.axios.get(this.payloadCardTokenUrl);
                            const clientToken = response.data.client_token;

                            if (!window.Payload || !clientToken) {
                                throw new Error('Payload secure payment form could not be initialized.');
                            }

                            window.Payload(clientToken);

                            this.payloadForm = new window.Payload.Form({
                                form: document.getElementById('public-invoice-payment-form'),
                                preventDefaultOnSubmit: true,
                            });

                            const handleSuccess = (event, tone = 'success') => {
                                this.transactionId = event?.transaction_id
                                    || event?.target?.querySelector('input[name="pl_transaction_id"]')?.value
                                    || '';

                                if (!this.transactionId) {
                                    this.setStatus('card', 'Payload did not return a transaction reference.', 'error');
                                    this.setStatus('ach', 'Payload did not return a transaction reference.', 'error');
                                    return;
                                }

                                const msg = tone === 'success'
                                    ? 'Payment authorized. Finalizing...'
                                    : 'Payment submitted. Waiting for confirmation...';

                                this.setStatus('card', msg, tone);
                                this.setStatus('ach', msg, tone);
                                document.getElementById('public-invoice-payment-form')?.submit();
                            };

                            this.payloadForm.on('authorized', (event) => handleSuccess(event, 'warning'));
                            this.payloadForm.on('processed', (event) => handleSuccess(event, 'success'));
                            this.payloadForm.on('success', (event) => handleSuccess(event, 'success'));
                            this.payloadForm.on('declined', (event) => {
                                this.setStatus('card', event?.message || 'The payment was declined.', 'error');
                                this.setStatus('ach', event?.message || 'The payment was declined.', 'error');
                            });
                            this.payloadForm.on('error', (event) => {
                                const msg = event?.message || event?.error_description || 'Payload could not process the payment.';
                                this.setStatus('card', msg, 'error');
                                this.setStatus('ach', msg, 'error');
                            });
                            this.payloadForm.on('invalid', () => {
                                this.setStatus('card', 'Please review the highlighted card details.', 'error');
                                this.setStatus('ach', 'Please review the highlighted bank account details.', 'error');
                            });

                            this.formInitialized = true;
                            this.formReady = true;
                            this.setStatus('card', 'Secure card form ready.', 'success');
                            this.setStatus('ach', 'Secure ACH form ready.', 'success');
                        } catch (error) {
                            this.formReady = false;
                            const msg = error?.response?.data?.message || error?.message || 'Payload secure form could not start.';
                            this.setStatus('card', msg, 'error');
                            this.setStatus('ach', msg, 'error');
                        } finally {
                            this.formLoading = false;
                        }
                    },

                    async submitPayment(event) {
                        this.transactionId = '';

                        document.getElementById('public-invoice-card-holder-hidden').value =
                            document.getElementById('account_holder_name').value || '';
                        document.getElementById('public-invoice-card-postal-hidden').value =
                            document.getElementById('billing_postal_code').value || '';

                        await this.ensurePayloadForm();

                        if (!this.formReady) {
                            return;
                        }

                        if (this.paymentChannel === 'card') {
                            document.getElementById('payload-card-secure-submit')?.click();
                        } else {
                            document.getElementById('payload-ach-secure-submit')?.click();
                        }
                    },

                    setStatus(type, message, tone = 'info') {
                        const id = type === 'ach' ? 'payload-ach-status' : 'payload-card-status';
                        const container = document.getElementById(id);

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

                    /*
                     * Plaid openPlaid() commented out — ACH now uses Payload.js secure fields.
                     *
                     * async openPlaid() {
                     *     this.plaid.error = '';
                     *     this.plaid.loading = true;
                     *     try {
                     *         const response = await window.axios.get(this.plaidLinkTokenUrl);
                     *         const linkToken = response.data.link_token;
                     *         if (!window.Plaid || !linkToken) { throw new Error('Plaid could not be initialized.'); }
                     *         const handler = window.Plaid.create({
                     *             token: linkToken,
                     *             onSuccess: (publicToken, metadata) => {
                     *                 const selectedAccount = (metadata.accounts || [])[0];
                     *                 this.plaid.publicToken = publicToken;
                     *                 this.plaid.accountId = selectedAccount?.id || '';
                     *                 this.plaid.accountName = selectedAccount?.name || '';
                     *                 this.plaid.accountMask = selectedAccount?.mask || '';
                     *                 this.plaid.institutionName = metadata.institution?.name || '';
                     *                 this.plaid.error = this.plaid.accountId ? '' : 'Select a bank account to continue.';
                     *             },
                     *             onExit: (error) => {
                     *                 if (error?.display_message || error?.error_message) {
                     *                     this.plaid.error = error.display_message || error.error_message;
                     *                 }
                     *             },
                     *         });
                     *         handler.open();
                     *     } catch (error) {
                     *         this.plaid.error = error?.response?.data?.message || error?.message || 'Plaid could not start right now.';
                     *     } finally {
                     *         this.plaid.loading = false;
                     *     }
                     * },
                     *
                     * plaidAccountSummary() {
                     *     const parts = [];
                     *     if (this.plaid.accountName) { parts.push(this.plaid.accountName); }
                     *     if (this.plaid.accountMask) { parts.push(`ending in ${this.plaid.accountMask}`); }
                     *     return parts.join(' • ');
                     * },
                     */
                }));
            });
        </script>
    </body>
</html>
