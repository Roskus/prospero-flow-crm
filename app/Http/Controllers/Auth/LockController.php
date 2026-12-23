<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class LockController extends Controller
{
    /**
     * Show locking screen, auditing the lock the first time it happens so reloading the lock page does not repeat it.
     * A log that cannot be written does not prevent the lock.
     */
    public function index(Request $request)
    {
        if (! auth()->check()) {
            return redirect()->route('login');
        }

        if (! session('locked', false)) {
            $user = $request->user();

            session(['locked' => true, 'locked_at' => now()->getTimestamp()]);

            rescue(fn () => Log::channel('security')->info('screen locked', [
                'event' => 'screen_locked',
                'reason' => $request->query('reason') === 'inactivity' ? 'inactivity' : 'manual',
                'idle_seconds' => $request->filled('idle') ? (int) $request->query('idle') : null,
                'lock_minutes' => $user->inactivityLockMinutes(),
                'user_id' => $user->id,
                'company_id' => $user->company_id,
                'default_company_id' => $user->default_company_id,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'referer' => $request->headers->get('referer'),
            ]));
        }

        return view('auth.lock');
    }
}
