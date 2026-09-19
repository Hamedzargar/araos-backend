<?php

namespace App\Http\Controllers;

use App\Events\UserLoggedIn;
use App\Events\UserLoginFailed;
use App\Models\Otp;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /**
     * Request OTP for a phone number (creates user if doesn't exist).
     */
    public function requestOtp(Request $request): JsonResponse
    {
        $request->validate([
            'phone_number' => ['required', 'string', 'regex:/^09[0-9]{9}$/'],
        ]);

        $phoneNumber = $request->phone_number;

        // Find or create user
        $user = User::firstOrCreate(
            ['phone_number' => $phoneNumber],
            [
                'first_name' => 'کاربر',
                'last_name' => 'جدید',
                'email' => Str::random(10).'@example.com',
                'password' => Hash::make(Str::random(16)),
            ]
        );

        // Check for latest active/unused OTP
        $latestOtp = $user->otps()
            ->where('used', false)
            ->where('expires_at', '>', now())
            ->latest()
            ->first();

        if ($latestOtp) {
            $remainingSeconds = (int) now()->diffInSeconds($latestOtp->expires_at, false);

            // If more than 60 seconds remaining, prevent requesting a new OTP
            if ($remainingSeconds > 60) {
                return response()->json([
                    'message' => 'لطفاً تا پایان زمان انتظار شکیبا باشید',
                    'remaining_seconds' => $remainingSeconds,
                ], 429); // 429 Too Many Requests
            }
        }

        // Invalidate previous unused OTPs
        $user->otps()->where('used', false)->update(['used' => true]);

        // Generate 5-digit OTP
        $code = (string) random_int(10000, 99999);
        $expiresAt = now()->addMinutes(2);

        // Save OTP (expires in 2 minutes = 120 seconds)
        Otp::create([
            'user_id' => $user->id,
            'code' => $code,
            'expires_at' => $expiresAt,
        ]);

        return response()->json([
            'message' => 'کد تایید ارسال شد',
            'code' => $code, // Temporarily returned in response
            'remaining_seconds' => 120, // Full duration for the new OTP
        ]);
    }

    /**
     * Verify OTP and return Sanctum Bearer Token.
     */
    public function verifyOtp(Request $request): JsonResponse
    {
        $request->validate([
            'phone_number' => ['required', 'string', 'regex:/^09[0-9]{9}$/'],
            'code' => ['required', 'string', 'digits:5'],
        ]);

        $user = User::where('phone_number', $request->phone_number)->first();

        if (! $user) {
            event(new UserLoginFailed(null, 'user.login_failed', array_merge(
                AuditContext::metadata(),
                ['phone_number' => $request->phone_number],
            )));

            return response()->json(['message' => 'کاربر یافت نشد'], 404);
        }

        $otp = $user->otps()
            ->where('code', $request->code)
            ->where('used', false)
            ->where('expires_at', '>', now())
            ->latest()
            ->first();

        if (! $otp) {
            event(new UserLoginFailed($user, 'user.login_failed', array_merge(
                AuditContext::metadata(),
                ['phone_number' => $request->phone_number],
            )));

            return response()->json(['message' => 'کد تایید نامعتبر یا منقضی شده است'], 422);
        }

        // Mark OTP as used
        $otp->update(['used' => true]);

        // Issue Sanctum token
        $token = $user->createToken('auth_token')->plainTextToken;

        event(new UserLoggedIn($user, 'user.logged_in', AuditContext::metadata()));

        return response()->json([
            'message' => 'ورود با موفقیت انجام شد',
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => $user,
        ]);
    }

    /**
     * Get current authenticated user details.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $request->user(),
        ]);
    }

    /**
     * Revoke current user access token (Logout).
     */
    public function logout(Request $request): JsonResponse
    {
        // Revoke the current access token that was used to authenticate the request
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'با موفقیت خارج شدید',
        ]);
    }
}
