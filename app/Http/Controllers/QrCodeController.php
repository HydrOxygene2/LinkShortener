<?php

namespace App\Http\Controllers;

use App\Models\Url;
use App\Services\QrCodeService;
use chillerlan\QRCode\Output\QRCodeOutputException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class QrCodeController extends Controller
{
    public function __construct(private readonly QrCodeService $qr) {}

    /**
     * Render the QR code inline (SVG or PNG).
     */
    public function show(Request $request, Url $url): Response
    {
        Gate::authorize('view', $url);

        [$params, $logoPath] = $this->resolve($request, $url);
        $content = $this->render($url, $params, $logoPath);

        return response($content)->header('Content-Type', $this->contentType($params['format']));
    }

    /**
     * Download the QR code as a file.
     */
    public function download(Request $request, Url $url): Response
    {
        Gate::authorize('view', $url);

        [$params, $logoPath] = $this->resolve($request, $url);
        $content = $this->render($url, $params, $logoPath);

        return response($content)
            ->header('Content-Type', $this->contentType($params['format']))
            ->header('Content-Disposition', "attachment; filename=qr-{$url->slug}.{$params['format']}");
    }

    /**
     * Upload (or replace) the user's centre logo (one logo per user).
     */
    public function uploadLogo(Request $request, Url $url): Response
    {
        Gate::authorize('update', $url);

        // Raster only: embedding untrusted SVG in the generated SVG is an XSS risk.
        $request->validate([
            'logo' => ['required', 'file', 'mimes:png,jpg,jpeg', 'max:500'],
        ]);

        $dir = "qr-logos/{$request->user()->id}";

        try {
            Storage::deleteDirectory($dir); // keep exactly one logo per user
            $request->file('logo')->storeAs($dir, 'logo.'.$request->file('logo')->extension());
        } catch (Throwable $e) {
            Log::error('QR logo upload failed', [
                'user_id' => $request->user()->id,
                'url_id' => $url->id,
                'exception' => $e,
            ]);

            return back()->withErrors(['logo' => 'We could not save that logo. Please try again.']);
        }

        return back()->with('success', 'Logo uploaded.');
    }

    /**
     * Remove the user's logo.
     */
    public function removeLogo(Request $request, Url $url): Response
    {
        Gate::authorize('update', $url);

        Storage::deleteDirectory("qr-logos/{$request->user()->id}");

        return back()->with('success', 'Logo removed.');
    }

    /**
     * Validate query params and resolve the (optional) logo path.
     *
     * @return array{0: array{size:int, format:string, color:string, bg:string, logo:bool}, 1: ?string}
     */
    private function resolve(Request $request, Url $url): array
    {
        $validated = $request->validate([
            'size' => ['nullable', 'integer', 'min:100', 'max:1000'],
            'format' => ['nullable', 'in:svg,png'],
            'color' => ['nullable', 'regex:/^[0-9a-fA-F]{6}$/'],
            'bg' => ['nullable', 'regex:/^[0-9a-fA-F]{6}$/'],
            'logo' => ['nullable', 'boolean'],
        ]);

        $params = [
            'size' => (int) ($validated['size'] ?? 300),
            'format' => $validated['format'] ?? 'svg',
            'color' => $validated['color'] ?? '000000',
            'bg' => $validated['bg'] ?? 'ffffff',
            'logo' => (bool) ($validated['logo'] ?? false),
        ];

        $logoPath = $params['logo'] ? $this->logoPathFor((int) $url->user_id) : null;

        return [$params, $logoPath];
    }

    /**
     * Generate (and cache for 1h) the QR content for these params.
     *
     * @param  array{size:int, format:string, color:string, bg:string, logo:bool}  $params
     */
    private function render(Url $url, array $params, ?string $logoPath): string
    {
        // Logo file mtime is folded into the key so replacing a logo busts cache.
        $logoStamp = $logoPath ? (string) filemtime($logoPath) : '0';
        $key = "qr:{$url->id}:{$params['size']}:{$params['format']}:{$params['color']}:{$params['bg']}:{$logoStamp}";

        try {
            // Cache base64 so binary PNG survives the (utf8) database cache store.
            $encoded = Cache::remember($key, 3600, fn (): string => base64_encode($this->qr->generate(
                $url->short_url,
                $params['size'],
                $params['format'],
                $params['color'],
                $params['bg'],
                $logoPath,
            )));

            return base64_decode($encoded);
        } catch (QRCodeOutputException $e) {
            // PNG needs the GD extension; fail clearly instead of a 500.
            abort(422, 'PNG output requires the GD PHP extension. Use SVG instead.');
        }
    }

    private function logoPathFor(?int $userId): ?string
    {
        if ($userId === null) {
            return null;
        }

        $matches = glob(storage_path("app/qr-logos/{$userId}/logo.*"));

        return $matches[0] ?? null;
    }

    private function contentType(string $format): string
    {
        return $format === 'png' ? 'image/png' : 'image/svg+xml';
    }
}
