<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.site')] #[Title('About')] class extends Component {}; ?>

<div>
    <flux:container class="pt-10">
        <x-liturgical-greeting class="mx-auto max-w-3xl text-lg" />
    </flux:container>
    <livewire:page-content name="About" />
</div>
