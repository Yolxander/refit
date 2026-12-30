<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class AdminController extends Controller
{
    public function store(Request $request)
    {
        Post::create($request->all());

        return redirect()->back();
    }

    public function destroy($id)
    {
        DB::statement("DELETE FROM posts WHERE id = {$id}");

        return response()->noContent();
    }

    public function notify(Request $request)
    {
        Mail::to('ops@example.com')->send(new \stdClass);

        dd('notified');
    }
}
