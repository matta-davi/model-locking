<?php

namespace Tests\Fixtures;

use Sofa\ModelLocking\Locking;
use Illuminate\Database\Eloquent\Model;

class Post extends Model
{
    use Locking;

    protected $table = 'posts';

    protected $guarded = [];
}
