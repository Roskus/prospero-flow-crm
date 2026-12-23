<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class UnlockController extends Controller
{
    public function unlock(Request $request)
    {
        $user = Auth::user();

        if (! $user) {
            // Si no hay usuario autenticado, redirige al formulario de inicio de sesión.
            return redirect()->route('login');
        }

        if (Hash::check($request->password, $user->password)) {
            // Si la contraseña es correcta, autentica al usuario de nuevo.
            Auth::login($user);
            $wasLocked = (bool) session('locked', false);
            $lockedAt = session('locked_at');
            session(['locked' => false]);
            session()->forget('locked_at');

            if ($wasLocked) {
                rescue(fn () => Log::channel('security')->info('screen unlocked', [
                    'event' => 'screen_unlocked',
                    'locked_seconds' => $lockedAt !== null ? now()->getTimestamp() - (int) $lockedAt : null,
                    'user_id' => $user->id,
                    'ip' => $request->ip(),
                ]));
            }

            return redirect('/');
        } else {
            return back()->withErrors(['password' => __('Invalid password')]);
        }
    }
}
