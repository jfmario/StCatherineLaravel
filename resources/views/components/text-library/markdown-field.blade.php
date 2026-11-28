@props(['label', 'model', 'rows' => 4])

<div
    x-data="{
        tab: 'write',
        html: '',
        loading: false,
        field() { return $refs.field.querySelector('textarea'); },
        edit(callback) {
            const textarea = this.field();
            const start = textarea.selectionStart;
            const end = textarea.selectionEnd;
            const [value, selStart, selEnd] = callback(textarea.value, start, end);
            textarea.value = value;
            textarea.setSelectionRange(selStart, selEnd);
            textarea.dispatchEvent(new Event('input', { bubbles: true }));
            textarea.focus();
        },
        wrap(before, after = before) {
            this.edit((v, s, e) => [v.slice(0, s) + before + v.slice(s, e) + after + v.slice(e), s + before.length, e + before.length]);
        },
        prefixLines(prefix) {
            this.edit((v, s, e) => {
                const lineStart = v.lastIndexOf('\n', s - 1) + 1;
                const block = v.slice(lineStart, e).split('\n').map((line) => prefix + line).join('\n');
                return [v.slice(0, lineStart) + block + v.slice(e), s + prefix.length, lineStart + block.length];
            });
        },
        async showPreview() {
            this.tab = 'preview';
            this.loading = true;
            this.html = await $wire.previewMarkdown(this.field().value);
            this.loading = false;
        },
    }"
    class="space-y-1.5"
>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <flux:label>{{ $label }}</flux:label>
        <div class="flex items-center gap-1">
            <div x-show="tab === 'write'" class="flex items-center">
                <flux:button type="button" size="xs" variant="ghost" icon="bold" x-on:click="wrap('**')" aria-label="Bold" />
                <flux:button type="button" size="xs" variant="ghost" icon="italic" x-on:click="wrap('*')" aria-label="Italic" />
                <flux:button type="button" size="xs" variant="ghost" icon="link" x-on:click="wrap('[', '](https://)')" aria-label="Link" />
                <flux:button type="button" size="xs" variant="ghost" icon="list-bullet" x-on:click="prefixLines('- ')" aria-label="Bulleted list" />
            </div>
            <flux:button type="button" size="xs" :variant="'ghost'" x-on:click="tab === 'write' ? showPreview() : (tab = 'write')">
                <span x-text="tab === 'write' ? 'Preview' : 'Edit'"></span>
            </flux:button>
        </div>
    </div>

    <div x-ref="field" x-show="tab === 'write'">
        <flux:textarea wire:model="{{ $model }}" :rows="$rows" resize="vertical" />
        <flux:error :name="$model" />
    </div>

    <div x-show="tab === 'preview'" x-cloak class="min-h-20 rounded-lg border border-zinc-200 p-3 dark:border-white/10">
        <flux:text x-show="loading">Loading…</flux:text>
        <div x-show="!loading" x-html="html" class="space-y-2 [&_a]:underline [&_ol]:list-decimal [&_ol]:pl-6 [&_ul]:list-disc [&_ul]:pl-6"></div>
    </div>
</div>
