<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class DesktopWallpaperUploadController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'wallpaper' => 'required|file|mimes:jpg,jpeg,png,webp,gif|max:5120',
        ]);

        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $path = $request->file('wallpaper')->store("wallpapers/{$user->id}", 'public');
        if (! is_string($path)) {
            throw new RuntimeException('Could not store the desktop wallpaper upload.');
        }

        return response()->json(['path' => $path]);
    }
}
