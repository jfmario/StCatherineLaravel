<?php

use App\Models\FoodPantryMonth;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.site')] #[Title('ACTS Food Pantry')] class extends Component {
    /**
     * The previous month, the current month and the next two months.
     *
     * @return Collection<int, array{label: string, item: string, isCurrent: bool}>
     */
    #[Computed]
    public function months(): Collection
    {
        $current = Carbon::now(config('app.timezone'))->startOfMonth();

        $months = collect(range(-1, 2))->map(fn (int $offset): Carbon => $current->copy()->addMonthsNoOverflow($offset));

        $items = FoodPantryMonth::itemsForMonths(
            $months->map(fn (Carbon $month): string => FoodPantryMonth::monthKey($month))->all()
        );

        return $months->map(fn (Carbon $month): array => [
            'label' => $month->format('F'),
            'item' => $items[FoodPantryMonth::monthKey($month)] ?? 'TBD',
            'isCurrent' => $month->equalTo($current),
        ]);
    }
}; ?>

<div>
    <flux:container class="pt-10 pb-16">
        <div class="mx-auto max-w-3xl space-y-6">
            <flux:heading size="2xl" level="1">ACTS Food Pantry Donations</flux:heading>

            <flux:text>
                Each month we collect specific food items for the
                <flux:link href="https://actsofaiken.org/" target="_blank" rel="noopener noreferrer">ACTS food pantry</flux:link>.
                Please consider bringing the assigned item when you visit.
            </flux:text>

            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Month</flux:table.column>
                    <flux:table.column>Item to Donate</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->months as $month)
                        <flux:table.row :key="$month['label']">
                            <flux:table.cell class="{{ $month['isCurrent'] ? 'font-semibold' : '' }}">
                                {{ $month['label'] }}
                                @if ($month['isCurrent'])
                                    <flux:badge size="sm" color="green" class="ml-2">Current Month</flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell class="{{ $month['isCurrent'] ? 'font-semibold' : '' }}">
                                {{ $month['item'] }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>

            <flux:text>Thank you for your generous donations to help those in need in our community.</flux:text>
        </div>
    </flux:container>
</div>
