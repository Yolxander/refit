<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Http\Request;

class PostController extends Controller
{
    public function index()
    {
        return Post::with('comments')->paginate();
    }

    public function store(Request $request)
    {
        $this->authorize('create', Post::class);

        return Post::create($request->validated());
    }
}
