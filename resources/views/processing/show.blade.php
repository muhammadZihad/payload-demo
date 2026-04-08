<x-app-layout>
    <x-slot name="header">
        <h2 class="text-2xl font-semibold text-slate-900">Processing Account</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-4xl sm:px-6 lg:px-8">
            <div class="rounded-3xl bg-white p-6 shadow-sm">
                <p class="text-sm uppercase tracking-[0.25em] text-cyan-700">{{ str($actorType)->headline() }}</p>
                <h3 class="mt-2 text-xl font-semibold text-slate-900">{{ $owner->name }}</h3>
                <div class="mt-6 rounded-2xl bg-slate-50 p-4">
                    <p class="text-sm text-slate-500">Current status</p>
                    <p class="mt-1 text-lg font-semibold text-slate-900">{{ str($owner->processingAccount?->status ?? 'not_started')->headline() }}</p>
                    <p class="mt-2 text-sm text-slate-500">This page is wired to Payload's real embedded processing-account flow and expects live API credentials in your environment.</p>

                    @if ($hasExistingPayloadAccount)
                        <div class="mt-4 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                            <p class="font-semibold">Existing Payload account detected</p>
                            <p class="mt-2">
                                Payload's embedded processing-account plugin starts a new application. It does not reopen or prefill the existing
                                account with ID <span class="font-mono">{{ $owner->processingAccount->payload_account_id }}</span>.
                            </p>
                            <p class="mt-2">
                                Use <span class="font-semibold">Refresh status from Payload</span> to sync the current account. Starting the embedded flow again
                                will create a brand new Payload application.
                            </p>
                        </div>
                    @endif
                </div>

                <div class="mt-6 flex flex-wrap gap-3">
                    <form method="POST" action="{{ route('processing.start') }}">
                        @csrf
                        <x-primary-button>{{ $hasExistingPayloadAccount ? 'Start new embedded onboarding' : 'Start embedded onboarding' }}</x-primary-button>
                    </form>

                    <form method="POST" action="{{ route('processing.sync') }}">
                        @csrf
                        <button class="rounded-full border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700">Refresh status from Payload</button>
                    </form>
                </div>

                @unless ($payloadConfigured)
                    <div class="mt-6 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900">
                        <p class="font-semibold">Payload credentials are missing.</p>
                        <p class="mt-2">Set `PAYLOAD_SECRET_KEY` and `PAYLOAD_CLIENT_KEY` in your `.env` file, then reload this page.</p>
                    </div>
                @else
                    <div class="mt-6 rounded-3xl border border-cyan-200 bg-cyan-50 p-5">
                        <div class="flex items-center justify-between gap-4">
                            <div>
                                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-cyan-800">Embedded Onboarding</p>
                                <p class="mt-2 text-sm text-cyan-900">
                                    The Payload Processing Account component will render inline below and starts a new application each time it is launched.
                                </p>
                            </div>
                            <button id="payload-embed-launch" type="button" class="rounded-full bg-slate-900 px-4 py-2 text-sm font-semibold text-white">
                                Launch embedded view
                            </button>
                        </div>

                        <div id="payload-processing-feedback" class="mt-4 hidden rounded-2xl bg-white px-4 py-3 text-sm text-slate-700"></div>
                        <div id="payload-processing-container" class="mt-4 min-h-24 rounded-2xl border border-dashed border-cyan-300 bg-white p-4"></div>
                    </div>
                @endunless
            </div>
        </div>
    </div>

    @if ($payloadConfigured)
        <script src="https://payload.com/Payload.js"></script>
        <script>
            (() => {
                const launchButton = document.getElementById('payload-embed-launch');
                const container = document.getElementById('payload-processing-container');
                const feedback = document.getElementById('payload-processing-feedback');
                const autostart = @json($autostart);
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
                let opened = false;

                const showMessage = (message, tone = 'info') => {
                    feedback.textContent = message;
                    feedback.classList.remove('hidden', 'bg-rose-50', 'text-rose-800', 'bg-emerald-50', 'text-emerald-800', 'bg-slate-100', 'text-slate-700');

                    if (tone === 'error') {
                        feedback.classList.add('bg-rose-50', 'text-rose-800');
                    } else if (tone === 'success') {
                        feedback.classList.add('bg-emerald-50', 'text-emerald-800');
                    } else {
                        feedback.classList.add('bg-slate-100', 'text-slate-700');
                    }
                };

                const createEmbed = async () => {
                    if (opened) {
                        return;
                    }

                    opened = true;
                    launchButton.disabled = true;
                    showMessage('Requesting a client token from Payload...');

                    try {
                        const tokenResponse = await fetch(@json(route('processing.token')), {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': csrfToken,
                            },
                            body: JSON.stringify({}),
                        });

                        const tokenPayload = await tokenResponse.json();

                        if (!tokenResponse.ok) {
                            throw new Error(tokenPayload.message || 'Unable to create a Payload client token.');
                        }

                        if (typeof window.Payload !== 'function') {
                            throw new Error('Payload.js failed to load.');
                        }

                        window.Payload(tokenPayload.client_token);
                        showMessage('Payload session created. Opening embedded onboarding...');
                        container.innerHTML = '';

                        new window.Payload.ProcessingAccount({
                            client_key: @json($payloadClientKey),
                            inline: false
                        })
                            .on('loaded', function () {
                                showMessage('Embedded Payload onboarding loaded.');
                            })
                            .on('success', async function (evt) {
                                showMessage('Payload onboarding completed. Syncing processing account...', 'success');

                                const completeResponse = await fetch(@json(route('processing.complete')), {
                                    method: 'POST',
                                    headers: {
                                        'Accept': 'application/json',
                                        'Content-Type': 'application/json',
                                        'X-CSRF-TOKEN': csrfToken,
                                    },
                                    body: JSON.stringify({
                                        payload_account_id: evt?.account?.id,
                                    }),
                                });

                                const completePayload = await completeResponse.json();

                                if (!completeResponse.ok) {
                                    throw new Error(completePayload.message || 'Onboarding completed, but syncing the account failed.');
                                }

                                showMessage('Processing account synced. Reloading...', 'success');
                                window.location = @json(route('processing.show'));
                            })
                            .on('closed', function () {
                                launchButton.disabled = false;
                                opened = false;
                            });
                    } catch (error) {
                        opened = false;
                        launchButton.disabled = false;
                        showMessage(error.message || 'Payload onboarding could not be launched.', 'error');
                    }
                };

                launchButton?.addEventListener('click', createEmbed);

                if (autostart) {
                    createEmbed();
                }
            })();
        </script>
    @endif
</x-app-layout>
