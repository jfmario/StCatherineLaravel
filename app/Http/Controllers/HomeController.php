<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Contracts\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        $latestPosts = Post::query()
            ->published()
            ->with('author')
            ->latest()
            ->limit(5)
            ->get();

        return view('welcome', compact('latestPosts'));
    }
}
