<?php

namespace App\Http\Controllers;

use App\Models\Post;

class PostController extends Controller
{
    public function index()
    {
        $posts = Post::all();

        $out = [];
        foreach ($posts as $post) {
            $out[] = $post->comments->count().'-'.$post->user->name;
        }

        return $out;
    }

    public function show(Post $post)
    {
        return $post;
    }

    public function a() {}
    public function b() {}
    public function c() {}
    public function d() {}
    public function e() {}
    public function f() {}
    public function g() {}
    public function h() {}
    public function i() {}
    public function j() {}
}
