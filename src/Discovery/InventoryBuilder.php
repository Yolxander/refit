<?php

namespace Refit\Discovery;

class InventoryBuilder
{
    /** @param  iterable<int, Collector>  $collectors */
    public function __construct(private iterable $collectors) {}

    /**
     * Run every collector. A failing collector records an error rather than
     * aborting the audit — rescue work happens on broken codebases.
     */
    public function build(InventoryContext $context): AppInventory
    {
        $inventory = new AppInventory;
        $inventory->phpVersion = PHP_VERSION;

        foreach ($this->collectors as $collector) {
            try {
                $collector->collect($inventory, $context);
            } catch (\Throwable $e) {
                $inventory->collectorErrors[$collector->key()] = $e->getMessage();
            }
        }

        return $inventory;
    }
}
