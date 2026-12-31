<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    private const DASHBOARD_ROUTES = [
        'student' => 'dashboard.student',
        'student_advisor' => 'dashboard.student-advisor',
        'deputy_head' => 'dashboard.deputy-head',
    ];

    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return $this->redirectToDashboard(Auth::user());
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['sometimes', 'boolean'],
        ]);
        $remember = $request->boolean('remember');

        unset($credentials['remember']);

        $user = User::where('email', $credentials['email'])->first();

        if ($user === null || ! Hash::check($credentials['password'], (string) $user->password)) {
            throw ValidationException::withMessages([
                'email' => 'Email atau password tidak sesuai.',
            ]);
        }

        Auth::login($user, $remember);
        $request->session()->regenerate();

        return $this->redirectToDashboard($user);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function redirectToDashboard(User $user): RedirectResponse
    {
        $route = self::DASHBOARD_ROUTES[$user->role] ?? null;

        if ($route === null) {
            Auth::logout();

            return redirect()->route('login');
        }

        return redirect()->route($route);
    }
}
