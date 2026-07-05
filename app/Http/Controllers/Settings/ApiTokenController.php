<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ApiTokenController extends Controller
{
    private const MAX_TOKENS = 5;

    /**
     * List the user's API tokens.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/ApiTokens', [
            'tokens' => $request->user()->tokens()->latest()->get()->map(fn ($t) => [
                'id' => $t->id,
                'name' => $t->name,
                'last_used_at' => optional($t->last_used_at)->toDayDateTimeString(),
                'created_at' => $t->created_at->toDayDateTimeString(),
            ]),
            'max' => self::MAX_TOKENS,
        ]);
    }

    /**
     * Create a token; the plain-text value is flashed once.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:255']]);

        if ($request->user()->tokens()->count() >= self::MAX_TOKENS) {
            throw ValidationException::withMessages([
                'name' => 'You have reached the maximum of '.self::MAX_TOKENS.' tokens. Revoke one first.',
            ]);
        }

        $token = $request->user()->createToken($request->string('name'));

        return back()->with('token', $token->plainTextToken);
    }

    /**
     * Revoke a token owned by the user.
     */
    public function destroy(Request $request, string $tokenId): RedirectResponse
    {
        $request->user()->tokens()->whereKey($tokenId)->delete();

        return back()->with('success', 'Token revoked.');
    }
}
