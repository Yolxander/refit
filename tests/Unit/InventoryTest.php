<?php

use Refit\Discovery\AppInventory;
use Refit\Discovery\Collectors;
use Refit\Discovery\InventoryBuilder;
use Refit\Discovery\InventoryContext;
use Refit\Support\ProcessRunner;

function sloppy_inventory(): AppInventory
{
    $context = new InventoryContext(fixture_path('sloppy-app'), refit_config(), new ProcessRunner);

    return new InventoryBuilder([
        new Collectors\RouteCollector,
        new Collectors\ControllerCollector,
        new Collectors\ModelCollector,
        new Collectors\PolicyCollector,
        new Collectors\MigrationCollector,
        new Collectors\ViewCollector,
        new Collectors\TestCollector,
        new Collectors\ComposerCollector,
        new Collectors\JobCollector,
        new Collectors\GitCollector,
    ])->build($context);
}

it('collects routes including resources and dead targets', function () {
    $inventory = sloppy_inventory();

    $uris = array_map(fn ($r) => $r->uri, $inventory->routes);

    expect($uris)->toContain('/admin/posts')
        ->toContain('/ghost')
        ->toContain('/comments');

    $ghost = collect($inventory->routes)->firstWhere('uri', '/ghost');
    expect($ghost->actionMethod)->toBe('show');
});

it('collects models with fillable, guarded, casts, and relationships', function () {
    $inventory = sloppy_inventory();
    $post = $inventory->modelFor('Post');

    expect($post)->not->toBeNull()
        ->and($post->isFullyUnguarded())->toBeTrue()
        ->and($post->casts)->toContain('user_id')
        ->and($post->relationships)->toContain('comments', 'user');

    expect($inventory->modelFor('Comment')->fillable)->toBe(['body', 'post_id']);
});

it('flags unsafe migrations', function () {
    $inventory = sloppy_inventory();

    expect($inventory->migrations)->toHaveCount(2);

    $byName = collect($inventory->migrations)->keyBy(fn ($m) => basename($m->file));
    $create = $byName['2024_01_01_000000_create_posts_table.php'];
    $legacy = $byName['2024_01_02_000000_drop_legacy.php'];

    expect($create->hasDown)->toBeFalse();
    expect($legacy->downIsEmpty)->toBeTrue();
    expect($legacy->destructiveOps)->toContain('dropColumn');
});

it('detects blade data-layer logic and test coverage', function () {
    $inventory = sloppy_inventory();

    expect($inventory->views[0]->hasDbCalls)->toBeTrue()
        ->and($inventory->views[0]->hasSideEffects)->toBeTrue()
        ->and($inventory->testedClassNames())->toContain('Post');
});

it('parses composer packages and laravel version', function () {
    $inventory = sloppy_inventory();
    $names = array_map(fn ($p) => $p->name, $inventory->packages);

    expect($names)->toContain('laravel/framework', 'league/csv')
        ->and($inventory->laravelVersion)->toBe('^11.0');
});
