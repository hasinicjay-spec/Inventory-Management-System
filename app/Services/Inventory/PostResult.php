<?php

namespace App\Services\Inventory;

use Illuminate\Database\Eloquent\Model;

class PostResult
{
    public function __construct(
        public Model $document,
        public bool $alreadyPosted,
    ) {}
}
