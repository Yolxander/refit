@php
    $posts = \App\Models\Post::all();
    \App\Models\Post::where('flag', 1)->update(['flag' => 0]);
@endphp
<ul>
@foreach($posts as $post)
    <li>{{ $post->title }} — {{ $post->comments->count() }}</li>
@endforeach
</ul>
