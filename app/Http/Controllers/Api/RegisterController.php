<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class RegisterController extends Controller
{
    /**
     * Students sign themselves up. The role is ALWAYS "student", set here on the
     * server. The request can never choose a role or a wallet balance.
     */
    public function store(Request $request): JsonResponse
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $data = $request->validate([
            'name'       => ['required', 'string', 'min:2', 'max:100'],
            'student_no' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{4,20}$/', 'unique:users,student_no'],
            'email'      => ['required', 'email:rfc', 'max:150', 'unique:users,email'],
            'password'   => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [
            'student_no.regex'  => 'Use 4-20 letters, numbers or dashes.',
            'student_no.unique' => 'That student number is already registered.',
        ]);

        // Set fields one by one so nothing extra from the request can slip in.
        $user = new User();
        $user->name           = trim($data['name']);
        $user->student_no     = $data['student_no'];
        $user->email          = $data['email'];
        $user->password       = Hash::make($data['password']);
        $user->role           = 'student';
        $user->wallet_balance = 0;
        $user->save();

        AuditLog::create([
            'user_id'     => $user->id,
            'action'      => 'USER_REGISTERED',
            'entity_type' => 'user',
            'entity_id'   => $user->id,
            'ip_address'  => $request->ip(),
        ]);

        return response()->json([
            'token' => $user->createToken('web')->plainTextToken,
            'user'  => [
                'id'             => $user->id,
                'name'           => $user->name,
                'email'          => $user->email,
                'role'           => $user->role,
                'wallet_balance' => $user->wallet_balance,
            ],
        ], 201);
    }
}