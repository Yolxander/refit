<?php

use App\Http\Controllers\PostController;
use App\Models\Post;

test('it lists posts', function () {
    Post::factory();
    PostController::class;
});
