@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <x-layouts.head :title="$title" />
</head>
<body class="min-h-full" x-data="{ sidebarOpen: false }" x-on:keydown.escape.window="sidebarOpen = false">
    <a href="#main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[60] focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-primary-700 focus:shadow-modal focus:ring-2 focus:ring-primary-500">
        Skip to main content
    </a>

    {{-- Mobile backdrop --}}
    <div x-cloak x-show="sidebarOpen" x-transition.opacity x-on:click="sidebarOpen = false"
        class="fixed inset-0 z-40 bg-slate-900/40 lg:hidden"></div>

    <aside
        class="fixed inset-y-0 left-0 z-50 flex w-60 -translate-x-full flex-col border-r border-slate-200 bg-white transition-transform duration-200 lg:translate-x-0"
        x-bind:class="{ 'translate-x-0': sidebarOpen }" x-trap="sidebarOpen">
        <div class="flex h-[60px] shrink-0 items-center justify-between border-b border-slate-200 px-5">
            <a href="{{ url('/') }}" aria-label="{{ config('app.name') }} home">
                <x-ui.logo />
            </a>
            <button type="button" class="rounded-lg p-1 text-slate-500 hover:bg-slate-100 lg:hidden" x-on:click="sidebarOpen = false">
                <span class="sr-only">Close menu</span>
                <x-ui.icon name="close" />
            </button>
        </div>

        <div class="flex-1 overflow-y-auto px-2 py-4">
            <x-layouts.navigation />
        </div>

        @auth
            <div class="shrink-0 border-t border-slate-200 p-2">
                <div class="flex items-center gap-3 rounded-lg p-2">
                    <x-ui.avatar :name="auth()->user()->name" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-label font-medium text-slate-900">{{ auth()->user()->name }}</p>
                        <p class="truncate text-xs text-slate-500">{{ auth()->user()->primaryRole()?->label() ?? auth()->user()->job_title }}</p>
                    </div>
                </div>
            </div>
        @endauth
    </aside>

    <div class="flex min-h-full flex-col lg:pl-60">
        <header class="sticky top-0 z-30 flex h-[60px] shrink-0 items-center gap-3 border-b border-slate-200 bg-white/95 px-4 backdrop-blur sm:px-6">
            <button type="button" class="-ml-1 rounded-lg p-1.5 text-slate-600 hover:bg-slate-100 lg:hidden" x-on:click="sidebarOpen = true" x-bind:aria-expanded="sidebarOpen.toString()">
                <span class="sr-only">Open menu</span>
                <x-ui.icon name="menu" />
            </button>

            {{-- IT staff search every ticket in the queue; everyone else searches their own tickets. --}}
            @php($searchesQueue = auth()->user()?->can('viewQueue', \App\Models\Ticket::class))
            <form role="search" method="GET" class="relative w-full max-w-md"
                action="{{ $searchesQueue ? route('support.tickets.index') : route('tickets.index') }}">
                @if ($searchesQueue)
                    <input type="hidden" name="tab" value="all">
                @endif
                <label for="global-search" class="sr-only">Search tickets</label>
                <x-ui.icon name="search" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-[18px] text-slate-400" />
                <input id="global-search" name="search" type="search" value="{{ request('search') }}" placeholder="Search tickets…"
                    class="h-9 w-full rounded-lg border border-slate-200 bg-white pr-3 pl-9 text-sm placeholder:text-slate-400 focus:border-primary-600 focus:ring-3 focus:ring-primary-600/15 focus:outline-none">
            </form>

            <div class="ml-auto flex items-center gap-1">
                {{ $headerActions ?? '' }}

                @auth
                    <x-layouts.notification-bell />
                @endauth

                @auth
                    <x-ui.dropdown align="right">
                        <x-slot:trigger>
                            <button type="button" class="flex items-center gap-1 rounded-lg p-1 hover:bg-slate-100">
                                <x-ui.avatar :name="auth()->user()->name" />
                                <x-ui.icon name="expand_more" class="text-[18px] text-slate-400" />
                            </button>
                        </x-slot:trigger>

                        <div class="border-b border-slate-100 px-3 py-2">
                            <p class="truncate text-label font-medium text-slate-900">{{ auth()->user()->name }}</p>
                            <p class="truncate text-xs text-slate-500">{{ auth()->user()->email }}</p>
                        </div>
                        @if (Route::has('profile.edit'))
                            <x-ui.dropdown-link :href="route('profile.edit')" icon="account_circle">Profile</x-ui.dropdown-link>
                        @endif
                        @if (Route::has('logout'))
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <x-ui.dropdown-link as="button" type="submit" icon="logout">Sign out</x-ui.dropdown-link>
                            </form>
                        @endif
                    </x-ui.dropdown>
                @endauth
            </div>
        </header>

        <main id="main-content" tabindex="-1" class="mx-auto flex w-full max-w-[1440px] flex-1 flex-col gap-6 px-4 py-6 outline-none sm:px-6 lg:py-8">
            @if (session('success'))
                <x-ui.alert type="success" dismissible>{{ session('success') }}</x-ui.alert>
            @endif
            @if (session('error'))
                <x-ui.alert type="error" dismissible>{{ session('error') }}</x-ui.alert>
            @endif

            {{ $slot }}
        </main>
    </div>

    @if (auth()->user()?->primaryRole() === \App\Enums\RoleName::Customer)
        <a href="{{ route('tickets.create') }}" aria-label="Create new ticket" title="Create new ticket"
            class="fixed right-6 bottom-6 z-40 inline-flex size-14 items-center justify-center rounded-full bg-primary-600 text-white shadow-modal transition-colors hover:bg-primary-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 focus-visible:ring-offset-2">
            <x-ui.icon name="add" class="text-[24px]" />
        </a>
    @endif

    <x-ui.image-viewer />

    {{-- Live notification pop-ups --}}
    <div x-data class="pointer-events-none fixed right-4 bottom-4 z-[70] flex w-[min(22rem,calc(100vw-2rem))] flex-col gap-2" aria-live="polite">
        <template x-for="toast in $store.toasts.items" :key="toast.id">
            <a x-bind:href="toast.url" x-transition
                class="pointer-events-auto flex items-start gap-3 rounded-lg border border-slate-200 bg-white p-3 shadow-modal hover:border-primary-200">
                <span class="flex size-8 shrink-0 items-center justify-center rounded-full" x-bind:class="window.notificationColors[toast.color] ?? ''">
                    <span class="material-icon text-[18px]" x-text="toast.icon"></span>
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-xs font-medium text-primary-700">New notification</span>
                    <span class="block text-label text-slate-900" x-text="toast.message"></span>
                </span>
                <button type="button" class="-m-1 rounded p-1 text-slate-400 hover:text-slate-600" x-on:click.prevent="$store.toasts.remove(toast.id)">
                    <span class="sr-only">Dismiss</span>
                    <x-ui.icon name="close" class="text-[16px]" />
                </button>
            </a>
        </template>
    </div>
</body>
</html>
