<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Profile;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status', 'pending');
        $type = $request->query('type');
        $reason = $request->query('reason');

        $reports = Report::with(['reporter', 'reportable', 'reviewer'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($type, fn ($q) => $q->where('reportable_type', Report::REPORTABLE_TYPES[$type] ?? '___none___'))
            ->when($reason, fn ($q) => $q->where('reason', $reason))
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.reports.index', compact('reports', 'status', 'type', 'reason'));
    }

    public function dismiss(Report $report)
    {
        $report->update([
            'status' => 'dismissed',
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ]);

        return back()->with('success', 'Report dismissed.');
    }

    /**
     * Deletes the reported content (post/comment/message) and marks the
     * report actioned. Deliberately does NOT handle reported Users —
     * banning/suspending/deleting an account is a bigger decision than
     * one click on a reports list, so that always routes through
     * Admin\UserController from the Users screen instead.
     */
    public function deleteContent(Report $report)
    {
        if ($report->reportable_type === User::class) {
            return back()->withErrors(['report' => 'Use the Users screen to act on a reported user.']);
        }

        if ($report->reportable_type === Report::REPORTABLE_TYPES['desktop']) {
            return back()->withErrors(['report' => 'Use Remove Wallpaper for a desktop report.']);
        }

        $report->reportable?->delete();

        $report->update([
            'status' => 'actioned',
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ]);

        return back()->with('success', 'Content removed.');
    }

    public function removeWallpaper(Report $report)
    {
        if ($report->reportable_type !== Report::REPORTABLE_TYPES['desktop']) {
            return back()->withErrors(['report' => 'This action only applies to desktop reports.']);
        }

        $profile = $report->reportable;
        if (! $profile instanceof Profile) {
            return back()->withErrors(['report' => 'The reported desktop no longer exists.']);
        }

        if ($profile->wallpaper_type === 'upload') {
            $this->preserveReportedWallpaper($profile);
        }

        $profile->wallpaper_type = null;
        $profile->wallpaper_value = null;
        $profile->wallpaper_mode = null;
        $profile->save();

        $report->status = 'actioned';
        $report->reviewed_by = Auth::id();
        $report->reviewed_at = now();
        $report->save();

        return back()->with('success', 'Desktop wallpaper removed. Uploaded files are retained privately as evidence.');
    }

    private function preserveReportedWallpaper(Profile $profile): void
    {
        $userId = $profile->user_id;
        $path = $profile->wallpaper_value;
        $pattern = '#\Awallpapers/' . preg_quote((string) $userId, '#') . '/([A-Za-z0-9_-]+\.(?:jpe?g|png|webp|gif))\z#';

        if (! is_string($path) || ! preg_match($pattern, $path, $matches)) {
            Log::warning('Reported wallpaper has an invalid storage path; skipping file preservation.', [
                'profile_id' => $profile->id,
                'user_id' => $userId,
            ]);

            return;
        }

        $publicDisk = Storage::disk('public');
        if (! $publicDisk->exists($path)) {
            Log::warning('Reported wallpaper file is missing; continuing wallpaper removal.', [
                'profile_id' => $profile->id,
                'user_id' => $userId,
                'path' => $path,
            ]);

            return;
        }

        $filename = $matches[1];
        $destinationDirectory = "private/reported-wallpapers/{$userId}";
        $destination = "{$destinationDirectory}/{$filename}";
        if (Storage::disk('local')->exists($destination)) {
            $extension = pathinfo($filename, PATHINFO_EXTENSION);
            $basename = pathinfo($filename, PATHINFO_FILENAME);
            $destination = "{$destinationDirectory}/{$basename}-" . Str::uuid() . ".{$extension}";
        }

        $stream = $publicDisk->readStream($path);
        if (! is_resource($stream)) {
            Log::warning('Reported wallpaper could not be opened; continuing wallpaper removal.', [
                'profile_id' => $profile->id,
                'user_id' => $userId,
                'path' => $path,
            ]);

            return;
        }

        try {
            if (! Storage::disk('local')->writeStream($destination, $stream)) {
                throw new RuntimeException('Could not preserve reported wallpaper in private storage.');
            }
        } finally {
            fclose($stream);
        }

        if (! $publicDisk->delete($path)) {
            throw new RuntimeException('Could not remove the public copy of the reported wallpaper.');
        }
    }
}
