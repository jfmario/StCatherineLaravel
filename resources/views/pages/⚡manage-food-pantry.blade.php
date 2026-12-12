<?php

use App\Enums\FoodPantryItem;
use App\Enums\PermissionName;
use App\Models\FoodPantryMonth;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Manage Food Pantry')] class extends Component {
    public const OTHER = '__other__';

    public const MONTHS_AHEAD = 24;

    public string $month = '';

    public string $selection = '';

    public string $customItem = '';

    public function mount(): void
    {
        $this->authorizeManage();
    }

    /**
     * The current month and the months ahead, with their saved items.
     *
     * @return Collection<int, array{key: string, label: string, item: string|null}>
     */
    #[Computed]
    public function months(): Collection
    {
        $keys = $this->allowedMonthKeys();
        $items = FoodPantryMonth::itemsForMonths($keys);

        return collect($keys)->map(fn (string $key): array => [
            'key' => $key,
            'label' => Carbon::parse($key)->format('F Y'),
            'item' => $items[$key] ?? null,
        ]);
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function itemOptions(): array
    {
        return FoodPantryItem::alphabeticalValues();
    }

    public function edit(string $month): void
    {
        $this->authorizeManage();
        abort_unless(in_array($month, $this->allowedMonthKeys(), true), 404);

        $existing = FoodPantryMonth::itemsForMonths([$month])[$month] ?? null;

        $this->resetValidation();
        $this->month = $month;

        if ($existing === null) {
            $this->selection = '';
            $this->customItem = '';
        } elseif (in_array($existing, $this->itemOptions, true)) {
            $this->selection = $existing;
            $this->customItem = '';
        } else {
            $this->selection = self::OTHER;
            $this->customItem = $existing;
        }

        Flux::modal('food-pantry-form')->show();
    }

    public function save(): void
    {
        $this->authorizeManage();

        $this->validate([
            'month' => ['required', 'in:'.implode(',', $this->allowedMonthKeys())],
            'selection' => ['required', 'in:'.implode(',', [...$this->itemOptions, self::OTHER])],
            'customItem' => ['exclude_unless:selection,'.self::OTHER, 'required', 'string', 'max:255'],
        ], [
            'selection.required' => 'Please choose an item.',
            'customItem.required' => 'Please enter the item to donate.',
        ]);

        $item = $this->selection === self::OTHER ? trim($this->customItem) : $this->selection;

        FoodPantryMonth::updateOrCreate(
            ['month' => $this->month],
            ['item' => $item, 'created_by' => auth()->id()],
        );

        unset($this->months);
        Flux::modal('food-pantry-form')->close();
        Flux::toast('Food pantry item saved');
    }

    public function clear(string $month): void
    {
        $this->authorizeManage();
        abort_unless(in_array($month, $this->allowedMonthKeys(), true), 404);

        FoodPantryMonth::where('month', $month)->delete();

        unset($this->months);
        Flux::toast('Month reset to TBD');
    }

    /**
     * @return list<string>
     */
    private function allowedMonthKeys(): array
    {
        $current = Carbon::now(config('app.timezone'))->startOfMonth();

        return collect(range(0, self::MONTHS_AHEAD))
            ->map(fn (int $offset): string => FoodPantryMonth::monthKey($current->copy()->addMonthsNoOverflow($offset)))
            ->all();
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can(PermissionName::ManageFoodPantry->value), 403);
    }
}; ?>

<div>
    <flux:container class="space-y-8 py-10">
        <div>
            <flux:heading size="xl" level="1">Manage Food Pantry</flux:heading>
            <flux:text class="mt-2">Choose the item the parish is asked to donate to the ACTS Food Pantry each month. Months without an item show as "TBD" on the public page.</flux:text>
        </div>

        <flux:card>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Month</flux:table.column>
                    <flux:table.column>Item to Donate</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->months as $row)
                        <flux:table.row :key="$row['key']">
                            <flux:table.cell>{{ $row['label'] }}</flux:table.cell>
                            <flux:table.cell>
                                @if ($row['item'] !== null)
                                    {{ $row['item'] }}
                                @else
                                    <flux:badge color="zinc">TBD</flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell class="text-right">
                                <flux:button wire:click="edit('{{ $row['key'] }}')" size="sm" variant="ghost" icon="pencil">
                                    {{ $row['item'] === null ? 'Set' : 'Edit' }}
                                </flux:button>
                                @if ($row['item'] !== null)
                                    <flux:button
                                        wire:click="clear('{{ $row['key'] }}')"
                                        wire:confirm="Reset this month to TBD?"
                                        size="sm"
                                        variant="ghost"
                                        icon="x-mark"
                                        class="text-red-600"
                                    >
                                        Clear
                                    </flux:button>
                                @endif
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </flux:card>
    </flux:container>

    <flux:modal name="food-pantry-form" class="md:w-96">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">
                {{ $month !== '' ? \Illuminate\Support\Carbon::parse($month)->format('F Y') : 'Food pantry item' }}
            </flux:heading>

            <flux:select wire:model.live="selection" label="Item to donate" placeholder="Choose an item...">
                @foreach ($this->itemOptions as $option)
                    <flux:select.option :value="$option">{{ $option }}</flux:select.option>
                @endforeach
                <flux:select.option value="{{ self::OTHER }}">Other</flux:select.option>
            </flux:select>

            @if ($selection === self::OTHER)
                <flux:input wire:model="customItem" label="Other item" placeholder="e.g. Canned Beans" />
            @endif

            <div class="flex">
                <flux:spacer />
                <flux:button type="submit" variant="primary">Save</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
