<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\Permission\Models\Permission;

new #[Layout('layouts::app')] #[Title('Manage User Permissions')] class extends Component {
    public ?int $userId = null;

    /** @var array<int, string> */
    public array $selected = [];

    public function mount(): void
    {
        $this->authorizeAdmin();
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function users(): Collection
    {
        return User::orderBy('name')->get();
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function permissions(): array
    {
        return array_map(fn (PermissionName $permission): string => $permission->value, PermissionName::cases());
    }

    public function updatedUserId(): void
    {
        $this->authorizeAdmin();

        $user = $this->userId ? User::find($this->userId) : null;
        $this->selected = $user ? $user->getDirectPermissions()->pluck('name')->all() : [];
    }

    public function save(): void
    {
        $this->authorizeAdmin();

        $this->validate([
            'userId' => ['required', Rule::exists('users', 'id')],
            'selected' => ['array'],
            'selected.*' => [Rule::in($this->permissions)],
        ]);

        foreach ($this->permissions as $permission) {
            Permission::findOrCreate($permission);
        }

        User::findOrFail($this->userId)->syncPermissions($this->selected);

        Flux::toast(variant: 'success', text: __('Permissions updated.'));
    }

    private function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->hasRole(RoleName::Admin->value), 403);
    }
};
?>

<section class="w-full max-w-lg">
    <flux:heading size="xl" level="1">{{ __('Manage User Permissions') }}</flux:heading>
    <flux:subheading>{{ __('Choose a user, then select the permissions they should have.') }}</flux:subheading>

    <form wire:submit="save" class="mt-6 flex flex-col gap-6">
        <flux:select wire:model.live="userId" :label="__('User')" :placeholder="__('Select a user...')">
            @foreach ($this->users as $user)
                <flux:select.option :value="$user->id">{{ $user->name }} ({{ $user->email }})</flux:select.option>
            @endforeach
        </flux:select>

        @if ($userId)
            @if ($this->users->firstWhere('id', $userId)?->hasRole(\App\Enums\RoleName::Admin->value))
                <flux:text>{{ __('This user is an admin and already has every permission.') }}</flux:text>
            @endif

            <flux:checkbox.group wire:model="selected" :label="__('Permissions')">
                @foreach ($this->permissions as $permission)
                    <flux:checkbox :value="$permission" :label="$permission" />
                @endforeach
            </flux:checkbox.group>

            <div>
                <flux:button variant="primary" type="submit" data-test="save-permissions-button">
                    {{ __('Save permissions') }}
                </flux:button>
            </div>
        @endif
    </form>
</section>
