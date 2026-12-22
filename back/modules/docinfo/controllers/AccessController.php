<?php

namespace modules\docinfo\controllers;

use modules\docinfo\resources\AccessResource;

class AccessController extends DocinfoBaseController
{
    // GET /docinfo/access
    public function me(): void
    {
        $user   = $this->getCurrentUser();
        $access = $this->resolveAccess($user);

        (new AccessResource($access))->send(200);
    }
}
