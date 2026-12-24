<?php

namespace App\Http\Controllers;

use App\Services\DesktopData;
use App\Services\DesktopRegistry;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DesktopController extends Controller
{
    public function index(DesktopData $desktop): View
    {
        return view('desktop', $desktop->for(Auth::user()));
    }

    /** HTML fragment for one Last.fm widget. 204 = keep what is on screen. */
    public function widget(string $type, DesktopData $desktop): Response
    {
        $definition = DesktopRegistry::WIDGETS[$type] ?? null;
        abort_unless($definition && $definition['source'] === 'lastfm', 404);

        $data = $desktop->fresh($type, Auth::user()->loadMissing('profile'));
        if (empty($data)) {
            return response()->noContent();
        }

        $view = $definition['views'][$definition['default_view']];

        return response()->view($view['partial'], [$definition['data_var'] => $data]);
    }
}
