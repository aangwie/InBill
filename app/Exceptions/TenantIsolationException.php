<?php

namespace App\Exceptions;

use RuntimeException;

class TenantIsolationException extends RuntimeException
{
    public static function cannotMoveTenant(string $model): self
    {
        return new self(sprintf(
            'Data milik satu mitra tidak boleh dipindahkan ke mitra lain (%s).',
            class_basename($model)
        ));
    }
}
