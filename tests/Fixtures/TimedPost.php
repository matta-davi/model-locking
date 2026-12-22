<?php

namespace Tests\Fixtures;

class TimedPost extends Post
{
    public $lock_duration = '3 minutes';
}
