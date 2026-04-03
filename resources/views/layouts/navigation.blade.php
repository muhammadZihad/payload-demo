<nav x-data="{ open: false }" class="border-b border-slate-200 bg-white">
    <div class="mx-auto flex h-16 max-w-7xl items-center justify-between px-4 sm:px-6 lg:px-8">
        <div class="flex items-center gap-8">
            <a href="{{ route('dashboard') }}" class="text-lg font-semibold tracking-tight text-slate-900">
                Payload Demo
            </a>

            <div class="hidden items-center gap-6 sm:flex">
                <x-nav-link :href="route('dashboard')" :active="request()->routeIs('company.*') || request()->routeIs('agent.*')">
                    Dashboard
                </x-nav-link>

                @if (auth()->user()->isCompany())
                    <x-nav-link :href="route('company.agents.index')" :active="request()->routeIs('company.agents.*')">
                        Agents
                    </x-nav-link>
                    <x-nav-link :href="route('company.invoices.index')" :active="request()->routeIs('company.invoices.*')">
                        Invoices
                    </x-nav-link>
                    <x-nav-link :href="route('company.bills.index')" :active="request()->routeIs('company.bills.*')">
                        Bills
                    </x-nav-link>
                    <x-nav-link :href="route('company.payment-methods.index')" :active="request()->routeIs('company.payment-methods.*')">
                        Payment Methods
                    </x-nav-link>
                @endif

                <x-nav-link :href="route('processing.show')" :active="request()->routeIs('processing.*')">
                    Processing Account
                </x-nav-link>
            </div>
        </div>

        <div class="hidden items-center gap-4 sm:flex">
            <div class="text-right text-sm">
                <div class="font-medium text-slate-900">{{ Auth::user()->name }}</div>
                <div class="text-slate-500">{{ str(Auth::user()->actor_type)->headline() }}</div>
            </div>

            <x-dropdown align="right" width="48">
                <x-slot name="trigger">
                    <button class="inline-flex items-center rounded-md border border-slate-200 bg-white px-3 py-2 text-sm font-medium text-slate-600 shadow-sm transition hover:bg-slate-50">
                        Account
                    </button>
                </x-slot>

                <x-slot name="content">
                    <x-dropdown-link :href="route('profile.edit')">
                        Profile
                    </x-dropdown-link>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf

                        <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">
                            Log Out
                        </x-dropdown-link>
                    </form>
                </x-slot>
            </x-dropdown>
        </div>

        <button @click="open = ! open" class="rounded-md p-2 text-slate-500 sm:hidden">
            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
            </svg>
        </button>
    </div>

    <div x-show="open" class="border-t border-slate-200 bg-slate-50 sm:hidden">
        <div class="space-y-1 px-4 py-3">
            <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('company.*') || request()->routeIs('agent.*')">
                Dashboard
            </x-responsive-nav-link>

            @if (auth()->user()->isCompany())
                <x-responsive-nav-link :href="route('company.agents.index')" :active="request()->routeIs('company.agents.*')">
                    Agents
                </x-responsive-nav-link>
                <x-responsive-nav-link :href="route('company.invoices.index')" :active="request()->routeIs('company.invoices.*')">
                    Invoices
                </x-responsive-nav-link>
                <x-responsive-nav-link :href="route('company.bills.index')" :active="request()->routeIs('company.bills.*')">
                    Bills
                </x-responsive-nav-link>
                <x-responsive-nav-link :href="route('company.payment-methods.index')" :active="request()->routeIs('company.payment-methods.*')">
                    Payment Methods
                </x-responsive-nav-link>
            @endif

            <x-responsive-nav-link :href="route('processing.show')" :active="request()->routeIs('processing.*')">
                Processing Account
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('profile.edit')">
                Profile
            </x-responsive-nav-link>
        </div>
    </div>
</nav>
