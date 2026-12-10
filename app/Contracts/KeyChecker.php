<?php

namespace App\Contracts;

use App\Services\KeyCheckFailed;

interface KeyChecker
{
    /**
     * Make one tiny request to prove the key works.
     *
     * @throws KeyCheckFailed with a message that is safe to show in the admin panel
     */
    public function check(string $key, string $model): void;
}
