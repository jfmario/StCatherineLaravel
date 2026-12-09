<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.site')] #[Title('About')] class extends Component {}; ?>

<div>
    <flux:container class="pt-10">
        <div class="mx-auto max-w-3xl space-y-4">
            <flux:heading size="2xl" level="1">About our parish</flux:heading>
            <x-liturgical-greeting class="text-lg" />
        </div>
    </flux:container>
    <livewire:page-content name="About" :show-title="false" />
</div>
