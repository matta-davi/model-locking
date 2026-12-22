# Sofa/ModelLocking

[![Downloads](https://img.shields.io/packagist/dt/friendsofcat/model-locking.svg)](https://packagist.org/packages/friendsofcat/model-locking) [![stable](https://img.shields.io/packagist/v/friendsofcat/model-locking.svg)](https://packagist.org/packages/friendsofcat/model-locking)

Pseudo pessimistic model locking for the [Eloquent ORM](https://laravel.com/docs/eloquent).

## Requirements

- PHP ^8.2
- Laravel 12.x or 13.x

Older Laravel versions (8 - 11) and PHP versions below 8.2 stay on the previous release of the package.

## Installation

1. Require the package: `composer require friendsofcat/model-locking`. The service provider registers itself through package auto-discovery.
2. Publish the package assets:
   - everything: `php artisan vendor:publish --provider="Sofa\ModelLocking\ServiceProvider"`
   - only the config: `php artisan vendor:publish --tag=model-locking-config`
   - only the migration: `php artisan vendor:publish --tag=model-locking-migrations`
3. Create the model locks table by running `php artisan migrate`.
4. Add the trait `use \Sofa\ModelLocking\Locking` to the model that should offer locking.
5. OPTIONALLY customize the package config in `config/model_locking.php`. By default `user_model` is `null`, which means the lock relation uses the model configured in `auth.providers.users.model`; set it to a class name to use another model.


## Usage

Basic example:

```php
// controller
public function edit(Post $post)
{
    if ($post->isLocked()) {
        return response([
            'status' => 'locked',
            'message' => 'Resource you are trying to access is locked',
            'lock_expiration' => $post->lockedUntil(),
        ], 423);
    }

    return view('posts.edit', compact('post'));
}

public function update(Post $post)
{
    if (! $post->isAccessible(request('lock_token'))) {
        return redirect()->back()
                         ->withErrors(['danger' => 'Resource you are trying to update is locked']);
    }

    $post->update(request()->all());
    // broadcasts ModelUnlocked event, so you can push notification
    // to the user who tried to access locked post.
    $post->unlock();

    return redirect('posts.index');
}

public function requestUnlock(Post $post)
{
    if ($post->isAccessible()) {
        $token = $post->lock('5 minutes', auth()->user());

        return response([
            'status' => 'unlocked',
            'message' => 'Resource is now locked by you',
            'lock_expiration' => $post->lockedUntil(),
            'lock_token' => $token,
        ]);
    }

    // broadcasts ModelUnlockRequested event, so you can push
    // notification to the user who locked the resource.
    $post->requestUnlock(auth()->user(), request('unlock_message'));
}
```

Schedule the flush command in `routes/console.php`. It removes expired locks AND fires the ModelUnlocked event for all of them:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('locks:flush')->everyMinute();
```

Available broadcasting events:

```php
// new ModelLocked($post)
// new ModelUnlocked($post)
// new ModelUnlockRequested($post, $requesting_user, $request_message)
```


## Upgrading

- An existing published migration and config keep working; there is no need to publish them again.
- Do not re-publish the migration into an app that already ran it: the new file gets the current timestamp and creates a duplicate `create_model_locks_table` migration.
- If your published config still says `'user_model' => 'App\User'` while your users live in `App\Models\User`, set it to the right class or to `null` (use the `auth.providers.users.model` model).
- New installs get `user_id` as an unsigned big integer (matching the Laravel 12/13 `users.id`). If your users have UUID or ULID keys, edit the published migration.
- This release drops Laravel 8 - 11 and PHP below 8.2, and therefore needs a new major version tag.


## Testing

```
composer test
composer check-style
```


## Contribution

All contributions are welcome, PRs must be **tested** (using [PHPUnit](https://phpunit.de)) and **PSR-12 compliant** (`composer check-style`).
