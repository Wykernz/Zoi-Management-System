<?php

namespace App\Providers;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Policies\CustomerPolicy;
use App\Policies\OrderPolicy;
use App\Policies\PaymentPolicy;
use App\Policies\ProductPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Warn immediately during local development and testing if an N+1 query sneaks in
        Model::preventLazyLoading(! $this->app->isProduction());

        // Force HTTPS asset and route URLs behind Render's TLS reverse proxy in production
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Single-workspace access: deactivated accounts are denied; active authenticated users pass gates
        Gate::before(function (User $user): ?bool {
            return (bool) $user->is_active;
        });

        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(Customer::class, CustomerPolicy::class);
        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(Payment::class, PaymentPolicy::class);
    }
}
