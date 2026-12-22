<?php

namespace Tests\Feature;

use Tests\TestCase;
use Tests\Fixtures\User;
use Tests\Fixtures\Admin;
use Sofa\ModelLocking\ModelLock;

class UserRelationTest extends TestCase
{
    public function test_falls_back_to_the_auth_provider_model_when_the_config_key_is_absent()
    {
        $this->assertNull(config('model_locking.user_model'));
        $this->assertInstanceOf(User::class, (new ModelLock())->user()->getRelated());
        $this->assertNotInstanceOf(Admin::class, (new ModelLock())->user()->getRelated());
    }

    public function test_falls_back_to_the_auth_provider_model_when_the_config_key_is_null()
    {
        config(['model_locking.user_model' => null]);

        $this->assertSame(User::class, get_class((new ModelLock())->user()->getRelated()));
    }

    public function test_an_explicit_user_model_wins()
    {
        config(['model_locking.user_model' => Admin::class]);

        $this->assertInstanceOf(Admin::class, (new ModelLock())->user()->getRelated());
    }

    public function test_last_resort_default_is_the_laravel_skeleton_user_model()
    {
        if (! class_exists('App\\Models\\User', false)) {
            class_alias(User::class, 'App\\Models\\User');
        }

        config([
            'model_locking.user_model' => null,
            'auth.providers.users' => ['driver' => 'database', 'table' => 'users'],
        ]);

        $this->assertInstanceOf('App\\Models\\User', (new ModelLock())->user()->getRelated());
    }
}
