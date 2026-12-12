<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.site')] #[Title('Online Resources')] class extends Component {}; ?>

<div>
    <flux:container class="pt-10">
        <div class="mx-auto max-w-3xl space-y-4">
            <flux:heading size="2xl" level="1">Online Resources</flux:heading>
        </div>
    </flux:container>
    <livewire:page-content name="Online Resources" :show-title="false" />
</div>
