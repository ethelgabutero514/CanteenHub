<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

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