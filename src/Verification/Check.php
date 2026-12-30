<?php

namespace Refit\Verification;

interface Check
{
    public function key(): string;

    public function run(VerificationContext $context): CheckResult;
}
