<?php

namespace App\Providers;

use App\Drive\Access;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Passwords of links are remembered in the session, which the API does not have.
        $this->app->bind(Access::class, function () {
            $request = $this->app->make(Request::class);

            return new Access($request->hasSession() ? $request->session() : null);
        });
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        Gate::define('administer', fn (User $user) => $user->is_admin);

        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceHttps();
        }
    }
}
