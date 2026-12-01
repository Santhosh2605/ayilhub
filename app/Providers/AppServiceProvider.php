<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Throwable;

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
        Gate::define('manage-diagrams', fn (User $user) => $user->canManageDiagrams());
        Gate::define('administer', fn (User $user) => $user->isAdministrator());

        try {
            $diagramRoot = DB::table('application_settings')
                ->where('name', 'diagram_storage_path')
                ->value('value');

            if (is_string($diagramRoot) && $diagramRoot !== '') {
                config(['filesystems.disks.local.root' => $diagramRoot]);
            }
        } catch (Throwable) {
            // The settings table may not exist yet during initial migrations.
        }
    }
}
