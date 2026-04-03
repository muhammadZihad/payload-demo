<x-guest-layout>
    <form method="POST" action="{{ route('register') }}" class="space-y-4">
        @csrf

        <div>
            <x-input-label for="name" :value="__('Your Name')" />
            <x-text-input id="name" class="mt-1 block w-full" type="text" name="name" :value="old('name')" required autofocus autocomplete="name" />
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="organization_name" :value="__('Company or Agent Name')" />
            <x-text-input id="organization_name" class="mt-1 block w-full" type="text" name="organization_name" :value="old('organization_name')" required />
            <x-input-error :messages="$errors->get('organization_name')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="actor_type" :value="__('I am registering as')" />
            <select id="actor_type" name="actor_type" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-slate-500 focus:ring-slate-500" required>
                <option value="company" @selected(old('actor_type') === 'company')>Company</option>
                <option value="agent" @selected(old('actor_type') === 'agent')>Agent</option>
            </select>
            <x-input-error :messages="$errors->get('actor_type')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="mt-1 block w-full" type="email" name="email" :value="old('email')" required autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password" :value="__('Password')" />
            <x-text-input id="password" class="mt-1 block w-full" type="password" name="password" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password_confirmation" :value="__('Confirm Password')" />
            <x-text-input id="password_confirmation" class="mt-1 block w-full" type="password" name="password_confirmation" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <div class="flex items-center justify-between">
            <a class="text-sm text-slate-600 underline" href="{{ route('login') }}">
                {{ __('Already registered?') }}
            </a>

            <x-primary-button>
                {{ __('Create account') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
