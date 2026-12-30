<?php

use Refit\Support\SourceFile;

it('parses namespace, class, imports, and methods', function () {
    $path = fixture_path('sloppy-app').'/app/Http/Controllers/AdminController.php';
    $file = SourceFile::load($path, fixture_path('sloppy-app'));

    expect($file->namespace())->toBe('App\Http\Controllers')
        ->and($file->className())->toBe('AdminController')
        ->and($file->fqcn())->toBe('App\Http\Controllers\AdminController')
        ->and($file->imports())->toContain('App\Models\Post')
        ->and($file->publicMethods())->toBe(['store', 'destroy', 'notify'])
        ->and($file->resolveClass('Post'))->toBe('App\Models\Post');
});

it('reports matches with line numbers', function () {
    $file = SourceFile::load(
        fixture_path('sloppy-app').'/app/Http/Controllers/AdminController.php',
        fixture_path('sloppy-app'),
    );

    $matches = $file->matchAll('/DB::statement/');

    expect($matches)->toHaveCount(1)
        ->and($matches[0]['line'])->toBeGreaterThan(15);
});
