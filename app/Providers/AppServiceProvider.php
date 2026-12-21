<?php

namespace App\Providers;

use App\Models\Space;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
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
        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            $destructiveCommands = [
                'migrate:fresh',
                'migrate:refresh',
                'migrate:reset',
                'db:wipe',
            ];

            if (App::environment('production') && in_array($event->command, $destructiveCommands, true)) {
                throw new \RuntimeException("Artisan command [{$event->command}] is disabled in production.");
            }
        });

        // partials.start-menu renders on every page (see layouts/app.blade.php),
        // so its "Your Spaces" list needs $mySpaces available regardless
        // of which controller/route actually handled the request.
        View::composer('partials.start-menu', function ($view) {
            $view->with('mySpaces', Auth::check()
                ? Space::whereHas('members', fn ($q) => $q->where('user_id', Auth::id()))->get()
                : collect());
        });

        // Tray: notification counts (as of this page load) and the Buddy List flyout.
        View::composer('partials.tray', function ($view) {
            if (! Auth::check()) {
                $view->with(['unreadDms' => 0, 'pendingRequests' => 0, 'buddies' => collect()]);

                return;
            }

            $user = Auth::user();
            $view->with([
                'unreadDms' => $user->getUnreadMessagesCount(),
                'pendingRequests' => $user->friendRequests()->count(),
                'buddies' => $user->getDirectMessageContacts()->load('profile'),
            ]);
        });

        View::composer('partials.settings-content', function ($view) {
            $sessions = collect();
            if (Auth::check() && config('session.driver') === 'database') {
                $sessions = \Illuminate\Support\Facades\DB::table('sessions')
                    ->where('user_id', Auth::id())
                    ->orderByDesc('last_activity')
                    ->get();
            }

            $blockedUsers = Auth::check()
                ? Auth::user()->blockedUsers()->get(['users.id', 'users.name', 'users.username'])
                : collect();

            $view->with([
                'sessionDriverSupported' => config('session.driver') === 'database',
                'settingsSessions' => $sessions,
                'currentSessionId' => session()->getId(),
                'settingsBlockedUsers' => $blockedUsers,
            ]);
        });

        View::composer('layouts.admin', function ($view) {
            $view->with('pendingReportsCount', Auth::check() && Auth::user()->isAdmin()
                ? \App\Models\Report::where('status', 'pending')->count()
                : 0);
        });
    }
}