<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email'    => ['required', 'email', 'max:120'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $user = User::where('email', $data['email'])->first();

        // Same message for "no such user", "wrong password" and "inactive",
        // so an attacker cannot find out which emails exist.
        if (! $user || ! $user->is_active || ! Hash::check($data['password'], $user->password)) {
            AuditLog::create([
                'action'     => 'LOGIN_FAILED',
                'ip_address' => $request->ip(),
                'details'    => 'email: ' . mb_substr($data['email'], 0, 100),
            ]);

            return response()->json(['message' => 'Invalid credentials.'], 401);
        }

        $token = $user->createToken('api', ['*'], now()->addHours(8))->plainTextToken;

        AuditLog::create([
            'user_id'    => $user->id,
            'action'     => 'LOGIN_OK',
            'ip_address' => $request->ip(),
        ]);

        return response()->json([
            'token'      => $token,
            'token_type' => 'Bearer',
            'expires_in' => 8 * 3600,
            'user'       => $this->userData($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->userData($request->user())]);
    }

    /** Request a password reset link (student/staff). Accepts email or student number. */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => 'required|string|max:150']);

        $identifier = $request->input('email');
        $user = User::where('email', $identifier)
            ->orWhere('student_no', $identifier)
            ->where('is_active', true)
            ->first();

        // Always return the same message to prevent user enumeration
        if (! $user) {
            return response()->json(['message' => 'If the account exists, a reset link has been sent.']);
        }

        $status = Password::sendResetLink(['email' => $user->email]);

        return $status === Password::RESET_LINK_SENT
            ? response()->json(['message' => 'If the account exists, a reset link has been sent.'])
            : response()->json(['message' => __($status)], 400);
    }

    /** Reset password with token from email. */
    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'token'    => 'required|string',
            'email'    => 'required|email|max:150',
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill(['password' => Hash::make($password)])->setRememberToken(Str::random(60));
                $user->save();
            }
        );

        return $status === Password::PASSWORD_RESET
            ? response()->json(['message' => __($status)])
            : response()->json(['message' => __($status)], 400);
    }

    /** Change password for authenticated user. */
    public function changePassword(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => 'required|string',
            'password'         => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ]);

        $user = $request->user();
        if (! Hash::check($request->current_password, $user->password)) {
            return response()->json(['message' => 'Current password is incorrect.'], 422);
        }

        $user->password = Hash::make($request->password);
        $user->save();

        AuditLog::create([
            'user_id'    => $user->id,
            'action'     => 'PASSWORD_CHANGED',
            'ip_address' => $request->ip(),
        ]);

        // Revoke all other tokens for security
        $user->tokens()->where('id', '!=', $user->currentAccessToken()->id)->delete();

        return response()->json(['message' => 'Password changed successfully.']);
    }

    private function userData(User $user): array
    {
        return [
            'id'             => $user->id,
            'name'           => $user->name,
            'email'          => $user->email,
            'role'           => $user->role,
            'student_no'     => $user->maskedStudentNo(),
            'wallet_balance' => $user->wallet_balance,
        ];
    }
}