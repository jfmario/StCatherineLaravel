<?php

namespace Database\Seeders;

use App\Models\Page;
use App\Models\User;
use Illuminate\Database\Seeder;

class PageSeeder extends Seeder
{
    /**
     * Seed a local-only About page whose content exercises the rich content styles.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $author = User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            User::factory()->make(['name' => 'Test User'])->getAttributes(),
        );

        Page::query()->updateOrCreate(
            ['name' => 'About'],
            [
                'user_id' => $author->id,
                'content' => $this->content(),
                'published_at' => now()->subDay(),
            ],
        );
    }

    private function content(): string
    {
        return <<<'HTML'
<p>Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Ut enim ad minim veniam, quis nostrud exercitation ullamco laboris nisi ut aliquip ex ea commodo consequat.</p>
<p>Duis aute irure dolor in reprehenderit in voluptate velit esse cillum dolore eu fugiat nulla pariatur. Excepteur sint occaecat cupidatat non proident, sunt in culpa qui officia deserunt mollit anim id est laborum. Here is <a href="https://example.com">an example link</a>, along with <strong>bold text</strong>, <em>italic text</em>, and <code>inline code</code>.</p>
<h1>Heading level 1</h1>
<p>Curabitur pretium tincidunt lacus. Nulla gravida orci a odio. Nullam varius, turpis et commodo pharetra, est eros bibendum elit, nec luctus magna felis sollicitudin mauris.</p>
<h2>Heading level 2</h2>
<p>Integer in mauris eu nibh euismod gravida. Duis ac tellus et risus vulputate vehicula. Donec lobortis risus a elit. Etiam tempor. Ut ullamcorper, ligula eu tempor congue, eros est euismod turpis, id tincidunt sapien risus a quam.</p>
<h3>Heading level 3</h3>
<p>Maecenas fermentum consequat mi. Donec fermentum. Pellentesque malesuada nulla a mi. Duis sapien sem, aliquet nec, commodo eget, consequat quis, neque.</p>
<h4>Heading level 4</h4>
<p>Aliquam faucibus, elit ut dictum aliquet, felis nisl adipiscing sapien, sed malesuada diam lacus eget erat.</p>
<h2>Lists</h2>
<ul>
<li>Lorem ipsum dolor sit amet</li>
<li>Consectetur adipiscing elit
<ul>
<li>Nested item one</li>
<li>Nested item two</li>
</ul>
</li>
<li>Sed do eiusmod tempor incididunt</li>
</ul>
<ol>
<li>First ordered item</li>
<li>Second ordered item</li>
<li>Third ordered item with <a href="https://example.com/another">another link</a></li>
</ol>
<h2>Quotation</h2>
<blockquote><p>Ut enim ad minim veniam, quis nostrud exercitation ullamco laboris nisi ut aliquip ex ea commodo consequat.</p></blockquote>
<hr>
<h2>Code</h2>
<pre><code>function lorem(): string
{
    return 'ipsum dolor sit amet';
}</code></pre>
<h2>Table</h2>
<table>
<thead><tr><th>Lorem</th><th>Ipsum</th><th>Dolor</th></tr></thead>
<tbody>
<tr><td>Sit amet</td><td>Consectetur</td><td>Adipiscing</td></tr>
<tr><td>Sed do</td><td>Eiusmod</td><td>Tempor</td></tr>
</tbody>
</table>
<p>Final paragraph. Nam libero tempore, cum soluta nobis est eligendi optio cumque nihil impedit quo minus id quod maxime placeat facere possimus.</p>
HTML;
    }
}
