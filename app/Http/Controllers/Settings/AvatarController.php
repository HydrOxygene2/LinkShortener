<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\AvatarUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Spatie\Image\Enums\Fit;
use Spatie\Image\Image;

class AvatarController extends Controller
{
    /**
     * The longest edge (px) we keep for a stored profile picture.
     */
    private const MAX_DIMENSION = 1024;

    /**
     * JPEG/WebP encoding quality for the stored (downscaled) image.
     */
    private const IMAGE_QUALITY = 85;

    /**
     * Upload (or replace) the user's profile picture.
     *
     * Any image the user picks is accepted and scaled down to a sensible
     * size rather than rejected — we never reject on file size.
     */
    public function store(AvatarUpdateRequest $request): RedirectResponse
    {
        $file = $request->file('avatar');

        // Derive the format from the file's *content*, never the client-supplied
        // filename — a valid image named e.g. "photo.php" must not produce an
        // unsupported/unsafe stored extension. Validation already guarantees a
        // jpeg/png/webp, so guessExtension() resolves to one of those.
        $extension = $file->guessExtension() ?: 'jpg';
        $resizedPath = $file->getPathname().'.'.$extension;
        $fileName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME).'.'.$extension;

        try {
            // Downscale before storing. Fit::Max keeps the aspect ratio and never
            // upscales images already within bounds — large uploads are accepted
            // and shrunk rather than rejected.
            Image::load($file->getPathname())
                ->fit(Fit::Max, self::MAX_DIMENSION, self::MAX_DIMENSION)
                ->quality(self::IMAGE_QUALITY)
                ->save($resizedPath);

            $request->user()
                ->addMedia($resizedPath)
                ->usingFileName($fileName)
                ->toMediaCollection('avatar');
        } catch (\Throwable $e) {
            report($e);

            // Clean up the resized temp file if the media write never consumed it.
            if (is_file($resizedPath)) {
                @unlink($resizedPath);
            }

            return back()->withErrors([
                'avatar' => 'We could not process that image. Please try a different file.',
            ]);
        }

        return to_route('profile.edit');
    }

    /**
     * Remove the user's profile picture.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->user()->clearMediaCollection('avatar');

        return to_route('profile.edit');
    }
}
