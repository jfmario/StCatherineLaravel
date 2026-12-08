<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.site')] #[Title('About')] class extends Component {}; ?>

<div>
    <livewire:page-content name="About" />
</div>
