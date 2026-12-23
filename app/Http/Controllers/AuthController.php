<?php

namespace App\Http\Controllers;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;

class AuthController extends Controller
{
    public function showLogin()
    {
        return Inertia::render('Auth/Login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();
            return redirect()->intended(route('tenders.index'));
        }

        return back()->withErrors([
            'email' => 'Email atau password salah.',
        ])->onlyInput('email');
    }

    public function clerkLogin(Request $request)
    {
        $token = $request->input('token');

        if (!$token) {
            return response()->json(['error' => 'Token Clerk tidak ditemukan'], 400);
        }

        try {
            $publishableKey = config('clerk.publishable_key', env('VITE_CLERK_PUBLISHABLE_KEY'));

            if (!$publishableKey || str_starts_with($publishableKey, 'pk_test_placeholder')) {
                return response()->json(['error' => 'Clerk tidak dikonfigurasi'], 500);
            }

            $decodedPk = base64_decode(explode('_', $publishableKey)[2] ?? '', true);
            if (!$decodedPk || !str_contains($decodedPk, '$')) {
                return response()->json(['error' => 'Publishable Key Clerk tidak valid'], 500);
            }

            [, $domain] = explode('$', $decodedPk, 2);
            $issuer = "https://{$domain}";
            $jwksUrl = "{$issuer}/.well-known/jwks.json";

            $jwks = Http::timeout(10)->get($jwksUrl)->json();
            if (!$jwks || !isset($jwks['keys'])) {
                return response()->json(['error' => 'Gagal mengambil JWKS Clerk'], 500);
            }

            $decoded = JWT::decode($token, JWK::parseKeySet($jwks));

            if ($decoded->iss !== $issuer) {
                return response()->json(['error' => 'Issuer token tidak valid'], 401);
            }

            $clerkId = $decoded->sub;

            $user = \App\Models\User::where('clerk_id', $clerkId)->first();

            if (!$user) {
                $secretKey = config('clerk.secret_key', env('CLERK_SECRET_KEY'));
                $email = null;

                if ($secretKey && !str_starts_with($secretKey, 'sk_test_placeholder')) {
                    $clerkUser = Http::withToken($secretKey)
                        ->timeout(10)
                        ->get("https://api.clerk.com/v1/users/{$clerkId}");

                    if ($clerkUser->successful()) {
                        $data = $clerkUser->json();
                        $email = $data['email_addresses'][0]['email_address'] ?? null;
                    }
                }

                if (!$email) {
                    return response()->json(['error' => 'Tidak dapat mengambil email dari Clerk'], 500);
                }

                $user = \App\Models\User::where('email', $email)->first();

                if ($user) {
                    $user->update(['clerk_id' => $clerkId]);
                } else {
                    $user = \App\Models\User::create([
                        'name' => $email,
                        'email' => $email,
                        'password' => null,
                        'role' => 'vendor',
                        'is_active' => true,
                        'clerk_id' => $clerkId,
                    ]);
                }
            }

            Auth::login($user, true);
            $request->session()->regenerate();

            return response()->json(['redirect' => route('tenders.index')]);
        } catch (\Exception $e) {
            \Log::error('Clerk login error: ' . $e->getMessage());
            return response()->json(['error' => 'Autentikasi Clerk gagal: ' . $e->getMessage()], 401);
        }
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
