<?php

namespace Refit\Discovery;

interface Collector
{
    public function key(): string;

    public function collect(AppInventory $inventory, InventoryContext $context): void;
}
