<x-guest-layout>
    <x-auth-session-status class="mb-4" :status="session('status')" />

    @php
        $demoAccounts = collect([
            'Companies' => collect(range(1, 3))->map(fn (int $index) => [
                'label' => "Company {$index}",
                'email' => "company{$index}@example.com",
            ]),
            'Agents' => collect(range(1, 10))->map(fn (int $index) => [
                'label' => "Agent {$index}",
                'email' => "agent{$index}@example.com",
            ]),
        ]);
    @endphp

    <div class="mb-6 rounded-2xl border border-cyan-200 bg-cyan-50 p-4 text-sm text-cyan-900">
        <p class="font-semibold">Seeded demo accounts</p>
        <p class="mt-1">Choose a company or agent below and sign in without typing credentials manually.</p>
        <p class="mt-1">All demo accounts use the password `password`.</p>
    </div>

    <div class="mb-6 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="flex items-center justify-between gap-4">
            <div>
                <p class="text-sm font-semibold text-slate-900">Quick demo login</p>
                <p class="mt-1 text-sm text-slate-500">Pick a seeded account and either fill the form or sign in immediately.</p>
            </div>
        </div>

        <div class="mt-4">
            <label for="demo_account_selector" class="block text-sm font-medium text-slate-700">Demo account</label>
            <select id="demo_account_selector" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-slate-500 focus:ring-slate-500">
                @foreach ($demoAccounts as $group => $accounts)
                    <optgroup label="{{ $group }}">
                        @foreach ($accounts as $account)
                            <option value="{{ $account['email'] }}">{{ $account['label'] }} · {{ $account['email'] }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </div>

        <div class="mt-4 flex flex-wrap gap-3">
            <button type="button" id="fill_demo_account" class="rounded-full border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700">
                Use selected account
            </button>
            <button type="button" id="login_demo_account" class="rounded-full bg-slate-900 px-4 py-2 text-sm font-semibold text-white">
                Log in as selected account
            </button>
        </div>
    </div>

    <form method="POST" action="{{ route('login') }}" id="login_form">
        @csrf

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="mt-1 block w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label for="password" :value="__('Password')" />
            <x-text-input id="password" class="mt-1 block w-full" type="password" name="password" required autocomplete="current-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="mt-4 block">
            <label for="remember_me" class="inline-flex items-center">
                <input id="remember_me" type="checkbox" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500" name="remember">
                <span class="ms-2 text-sm text-gray-600">{{ __('Remember me') }}</span>
            </label>
        </div>

        <div class="mt-4 flex items-center justify-end">
            @if (Route::has('password.request'))
                <a class="rounded-md text-sm text-gray-600 underline focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 hover:text-gray-900" href="{{ route('password.request') }}">
                    {{ __('Forgot your password?') }}
                </a>
            @endif

            <x-primary-button class="ms-3">
                {{ __('Log in') }}
            </x-primary-button>
        </div>
    </form>

    <script>
        (() => {
            const selector = document.getElementById('demo_account_selector');
            const form = document.getElementById('login_form');
            const email = document.getElementById('email');
            const password = document.getElementById('password');
            const fillButton = document.getElementById('fill_demo_account');
            const loginButton = document.getElementById('login_demo_account');

            const applyDemoSelection = () => {
                email.value = selector.value;
                password.value = 'password';
            };

            fillButton?.addEventListener('click', applyDemoSelection);
            loginButton?.addEventListener('click', () => {
                applyDemoSelection();
                form.submit();
            });
        })();
    </script>
</x-guest-layout>
