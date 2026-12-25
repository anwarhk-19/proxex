<?php

namespace App\Providers;

use App\Access\ShopMembership;
use App\Enums\EmployeePermission;
use App\Models\Shop;
use App\Models\User;
use App\Tenancy\ShopContext;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(ShopContext::class);
    }

    public function boot(): void
    {
        Date::use(CarbonImmutable::class);

        Model::preventLazyLoading(! $this->app->isProduction());
        // These two hide real bugs or lose data silently, so they stay on in production.
        Model::preventSilentlyDiscardingAttributes();
        Model::preventAccessingMissingAttributes();

        DB::prohibitDestructiveCommands($this->app->isProduction());

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        $this->configureAccess();
    }

    private function configureAccess(): void
    {
        // Usage: $user->can('pricing.manage', $shop)
        foreach (EmployeePermission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user, Shop $shop): bool => ShopMembership::active($user, $shop)?->allows($permission) ?? false);
        }

        // bcrypt ignores everything after 72 bytes, so longer passwords are refused, not silently cut.
        Password::defaults(function () {
            $rule = Password::min(12)->max(72);

            return $this->app->isProduction() ? $rule->uncompromised() : $rule;
        });

        RateLimiter::for('password-links', fn (Request $request) => Limit::perMinute(6)->by((string) $request->ip()));
        RateLimiter::for('scans', fn (Request $request) => Limit::perMinute(60)->by((string) $request->ip()));
        // Generous per address, because everyone in a shop may share its Wi-Fi.
        RateLimiter::for('uploads', fn (Request $request) => [
            Limit::perMinute(120)->by('minute:'.$request->ip()),
            Limit::perHour(1000)->by('hour:'.$request->ip()),
        ]);
        RateLimiter::for('invitations', fn (Request $request) => Limit::perHour(30)->by((string) $request->user()?->getAuthIdentifier()));
    }
}
