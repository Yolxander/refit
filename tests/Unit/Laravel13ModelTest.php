<?php

use Refit\Discovery\AppInventory;
use Refit\Discovery\Collectors\ModelCollector;
use Refit\Discovery\InventoryContext;
use Refit\Support\ProcessRunner;

function l13_inventory(string $modelSource): AppInventory
{
    $app = sys_get_temp_dir().'/refit-l13-'.bin2hex(random_bytes(4));
    mkdir($app.'/app/Models', 0755, true);
    file_put_contents($app.'/app/Models/User.php', $modelSource);

    $inventory = new AppInventory;
    (new ModelCollector)->collect($inventory, new InventoryContext($app, refit_config(), new ProcessRunner));

    $GLOBALS['l13app'] = $app;

    return $inventory;
}

afterEach(function () {
    if (isset($GLOBALS['l13app'])) {
        exec('rm -rf '.escapeshellarg($GLOBALS['l13app']));
        unset($GLOBALS['l13app']);
    }
});

it('recognises attribute-based Fillable as mass-assignment protection', function () {
    $inventory = l13_inventory(<<<'PHP'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Foundation\Auth\User as Authenticatable;

#[Fillable(['name', 'email', 'password'])]
class User extends Authenticatable
{
}
PHP);

    expect($inventory->models)->toHaveCount(1)
        ->and($inventory->models[0]->fillable)->toBe(['name', 'email', 'password'])
        ->and($inventory->models[0]->isUnguarded())->toBeFalse();
});

it('parses method-based casts()', function () {
    $inventory = l13_inventory(<<<'PHP'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Post extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'title' => 'string',
            'views' => 'integer',
        ];
    }
}
PHP);

    expect($inventory->models[0]->casts)->toBe(['title', 'views']);
});
