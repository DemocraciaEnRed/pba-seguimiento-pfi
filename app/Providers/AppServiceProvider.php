<?php

namespace App\Providers;

// use Auth;
use App\User;
use App\Objective;
use App\Goal;
use App\Report;
use App\Setting;
use App\Observers\UserObserver;
use App\Observers\ObjectiveObserver;
use App\Observers\GoalObserver;
use App\Observers\ReportObserver;
use App\Observers\SettingObserver;

use Carbon\Carbon;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Pagination\Paginator;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        if(config('app.database_1071_specified_key_fix')){
            Schema::defaultStringLength(191);
        }

        if(config('app.force_https')){
            URL::forceScheme('https');
            // if($this->app->environment('production')){
            //     \URL::forceScheme('https');
            // }
        }

        User::observe(UserObserver::class);
        Objective::observe(ObjectiveObserver::class);
        Goal::observe(GoalObserver::class);
        Report::observe(ReportObserver::class);
        Setting::observe(SettingObserver::class);
        
        Paginator::useBootstrap();
        
        //
        Blade::if('hasRole', function ($roles) {
            $user = auth()->user();
            if($user){
                return $user->hasAnyRole($roles);
            } 
            return false;
        });
        
        Blade::directive('datetime', function ($expression) {
            return "<?php echo ($expression)->format('d/m/Y H:i'); ?>";
        });
        Blade::directive('dateInputFormat', function ($expression) {
            return "<?php echo ($expression)->format('Y-m-d'); ?>";
        });
        Blade::directive('justdate', function ($expression) {
            return "<?php echo ($expression)->format('d/m/Y'); ?>";
        });
        Blade::directive('justtime', function ($expression) {
            return "<?php echo ($expression)->format('H:i'); ?>";
        });
        Blade::directive('justhour', function ($expression) {
            return "<?php echo ($expression)->format('H'); ?>";
        });
        Blade::directive('justminute', function ($expression) {
            return "<?php echo ($expression)->format('i'); ?>";
        });
    }
}
