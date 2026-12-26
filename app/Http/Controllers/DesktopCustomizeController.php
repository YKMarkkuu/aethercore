<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DesktopLayoutValidator;
use App\Services\DesktopRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DesktopCustomizeController extends Controller
{
    public function update(Request $request, DesktopLayoutValidator $validator): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $layout = $request->input('layout');
        if ($layout !== null && ! is_array($layout)) {
            throw ValidationException::withMessages(['layout' => 'Must be an array or null.']);
        }

        $wallpaper = $request->input('wallpaper', ['type' => null]);
        if ($wallpaper === null) {
            $wallpaper = ['type' => null];
        } elseif (! is_array($wallpaper)) {
            throw ValidationException::withMessages(['wallpaper' => 'Must be an array or null.']);
        }

        $spaceKeys = $user->spaces()
            ->pluck('spaces.id')
            ->map(fn ($id) => 'space:' . $id)
            ->all();
        $allowedIconKeys = array_merge(array_keys(DesktopRegistry::FEATURE_ICONS), $spaceKeys);

        $validatedLayout = $layout === null
            ? null
            : $validator->validate($layout, $allowedIconKeys);
        $validatedWallpaper = $validator->validateWallpaper($wallpaper, $user->id);

        $profileChanges = [
            'desktop_layout' => $validatedLayout,
            'desktop_layout_version' => $validatedLayout === null ? null : DesktopRegistry::LAYOUT_VERSION,
        ];
        if ($request->exists('wallpaper')) {
            $profileChanges += [
                'wallpaper_type' => $validatedWallpaper['type'],
                'wallpaper_value' => $validatedWallpaper['value'],
                'wallpaper_mode' => $validatedWallpaper['mode'],
            ];
        }

        $user->profile()->firstOrFail()->update($profileChanges);

        return response()->json(['ok' => true]);
    }
}
