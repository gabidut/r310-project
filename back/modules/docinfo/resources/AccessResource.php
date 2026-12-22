<?php

namespace modules\docinfo\resources;

use core\Resource;

class AccessResource extends Resource
{
    public function toArray(): array
    {
        /** @var array<string, mixed> $access */
        $access = $this->resource;

        return [
            'authenticated' => (bool) ($access['authenticated'] ?? false),
            'canAccessDoc'  => (bool) ($access['canAccessDoc'] ?? false),
            'isEnterprise'  => (bool) ($access['isEnterprise'] ?? false),
            'spaces'        => $access['spaces'] ?? [],
            'user'          => $access['user'] ?? null,
        ];
    }
}
