<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-liturgical="{{ $liturgicalColor->value }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-[var(--liturgical-surface)] dark:bg-zinc-800">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                <flux:sidebar.group :heading="__('Platform')" class="grid">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>
                    @can(\App\Enums\PermissionName::UseAssistant->value)
                        <flux:sidebar.item icon="chat-bubble-left-right" :href="route('admin.assistant')" :current="request()->routeIs('admin.assistant')" wire:navigate>
                            {{ __('Parish Assistant') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>

                @if (auth()->user()->can(\App\Enums\PermissionName::InviteUser->value) || auth()->user()->can(\App\Enums\PermissionName::ManageTextLibrary->value) || auth()->user()->can(\App\Enums\PermissionName::ManageChoirBook->value) || auth()->user()->can(\App\Enums\PermissionName::ManageCongregationBooklet->value) || auth()->user()->can(\App\Enums\PermissionName::ManagePosts->value) || auth()->user()->can(\App\Enums\PermissionName::ManagePages->value) || auth()->user()->can(\App\Enums\PermissionName::ManageFoodPantry->value) || auth()->user()->hasRole(\App\Enums\RoleName::Admin->value))
                    <flux:sidebar.group :heading="__('Tools')" class="grid">
                        @can(\App\Enums\PermissionName::InviteUser->value)
                            <flux:sidebar.item icon="user-plus" :href="route('invitations.create')" :current="request()->routeIs('invitations.create')" wire:navigate>
                                {{ __('Invite User') }}
                            </flux:sidebar.item>
                        @endcan
                        @can(\App\Enums\PermissionName::ManageTextLibrary->value)
                            <flux:sidebar.item icon="book-open-text" :href="route('admin.text-library')" :current="request()->routeIs('admin.text-library')" wire:navigate>
                                {{ __('Text Library') }}
                            </flux:sidebar.item>
                        @endcan
                        @can(\App\Enums\PermissionName::ManageChoirBook->value)
                            <flux:sidebar.item icon="book-open" :href="route('admin.choir-books')" :current="request()->routeIs('admin.choir-books')" wire:navigate>
                                {{ __('Choir Books') }}
                            </flux:sidebar.item>
                        @endcan
                        @can(\App\Enums\PermissionName::ManageCongregationBooklet->value)
                            <flux:sidebar.item icon="bookmark" :href="route('admin.congregation-booklets')" :current="request()->routeIs('admin.congregation-booklets')" wire:navigate>
                                {{ __('Congregation Booklets') }}
                            </flux:sidebar.item>
                        @endcan
                        @can(\App\Enums\PermissionName::ManagePosts->value)
                            <flux:sidebar.item icon="newspaper" :href="route('admin.posts')" :current="request()->routeIs('admin.posts', 'posts.create', 'posts.edit')" wire:navigate>
                                {{ __('Manage Posts') }}
                            </flux:sidebar.item>
                        @endcan
                        @can(\App\Enums\PermissionName::ManagePages->value)
                            <flux:sidebar.item icon="document-text" :href="route('admin.pages')" :current="request()->routeIs('admin.pages', 'admin.pages.create', 'admin.pages.edit')" wire:navigate>
                                {{ __('Manage Pages') }}
                            </flux:sidebar.item>
                        @endcan
                        @can(\App\Enums\PermissionName::ManageFoodPantry->value)
                            <flux:sidebar.item icon="shopping-bag" :href="route('admin.food-pantry')" :current="request()->routeIs('admin.food-pantry')" wire:navigate>
                                {{ __('Food Pantry') }}
                            </flux:sidebar.item>
                        @endcan
                        @if (auth()->user()->hasRole(\App\Enums\RoleName::Admin->value))
                            <flux:sidebar.item icon="shield-check" :href="route('admin.permissions')" :current="request()->routeIs('admin.permissions')" wire:navigate>
                                {{ __('Manage User Permissions') }}
                            </flux:sidebar.item>
                        @endif
                    </flux:sidebar.group>
                @endif
            </flux:sidebar.nav>

            <flux:spacer />

            <flux:sidebar.nav>
                <flux:sidebar.item icon="folder-git-2" href="https://github.com/laravel/livewire-starter-kit" target="_blank">
                    {{ __('Repository') }}
                </flux:sidebar.item>

                <flux:sidebar.item icon="book-open-text" href="https://laravel.com/docs/starter-kits#livewire" target="_blank">
                    {{ __('Documentation') }}
                </flux:sidebar.item>
            </flux:sidebar.nav>

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
