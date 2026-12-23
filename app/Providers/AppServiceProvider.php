<?php

namespace App\Providers;

use App\Models\Customer;
use App\Models\Delivery;
use App\Models\FulfillmentCheck;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductionTask;
use App\Models\User;
use App\Policies\CustomerPolicy;
use App\Policies\DeliveryPolicy;
use App\Policies\FulfillmentCheckPolicy;
use App\Policies\OrderPolicy;
use App\Policies\PaymentPolicy;
use App\Policies\ProductionTaskPolicy;
use App\Policies\ProductPolicy;
use App\Policies\UserPolicy;
use App\Support\Permissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Warn immediately during local development and testing if an N+1 query sneaks in
        Model::preventLazyLoading(! $this->app->isProduction());

        // Deactivated staff accounts are denied every authorization check immediately
        Gate::before(function (User $user): ?bool {
            if (! $user->is_active) {
                return false;
            }

            return null;
        });

        // Register all named permission gates (used by @can('...') and Gate::allows('...'))
        foreach (Permissions::slugs() as $permissionSlug) {
            Gate::define($permissionSlug, fn (User $user): bool => $user->hasPermission($permissionSlug));
        }

        // Explicitly register model policies
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(Customer::class, CustomerPolicy::class);
        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(Payment::class, PaymentPolicy::class);
        Gate::policy(ProductionTask::class, ProductionTaskPolicy::class);
        Gate::policy(FulfillmentCheck::class, FulfillmentCheckPolicy::class);
        Gate::policy(Delivery::class, DeliveryPolicy::class);
    }
}
