<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password as PasswordRule;

class UserController extends Controller
{
    /** List all users (admin only). */
    public function index(Request $request): JsonResponse
    {
        $query = $request->query('search', '');
        $role = $request->query('role');
        $status = $request->query('status'); // active/inactive

        $users = User::when($query, fn ($q) => $q->where('name', 'like', "%{$query}%")
            ->orWhere('email', 'like', "%{$query}%")
            ->orWhere('student_no', 'like', "%{$query}%"))
            ->when($role, fn ($q) => $q->where('role', $role))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('id')
            ->paginate(50);

        $users->getCollection()->transform(fn ($u) => [
            'id'             => $u->id,
            'name'           => $u->name,
            'email'          => $u->email,
            'student_no'     => $u->student_no,
            'role'           => $u->role,
            'wallet_balance' => $u->wallet_balance,
            'is_active'      => $u->is_active,
            'created_at'     => $u->created_at?->toIso8601String(),
        ]);

        return response()->json($users);
    }

    /** Create a staff/admin account (admin only). */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'       => 'required|string|min:2|max:100',
            'email'      => 'required|email:rfc|max:150|unique:users,email',
            'password'   => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
            'role'       => 'required|in:staff,admin',
            'student_no' => 'nullable|string|max:20|unique:users,student_no',
        ]);

        $user = new User();
        $user->name           = trim($data['name']);
        $user->email          = $data['email'];
        $user->password       = Hash::make($data['password']);
        $user->role           = $data['role'];
        $user->student_no     = $data['student_no'] ?? null;
        $user->wallet_balance = 0;
        $user->is_active      = true;
        $user->save();

        AuditLog::create([
            'user_id'     => $request->user()->id,
            'action'      => 'USER_CREATED',
            'entity_type' => 'user',
            'entity_id'   => $user->id,
            'ip_address'  => $request->ip(),
            'details'     => "Created {$user->role} account: {$user->name} ({$user->email})",
        ]);

        return response()->json(['data' => $this->userData($user)], 201);
    }

    /** Update a user (admin only). */
    public function update(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'name'           => 'sometimes|required|string|min:2|max:100',
            'email'          => 'sometimes|required|email:rfc|max:150|unique:users,email,' . $user->id,
            'role'           => 'sometimes|required|in:student,staff,admin',
            'student_no'     => 'nullable|string|max:20|unique:users,student_no,' . $user->id,
            'wallet_balance' => 'sometimes|numeric|min:0|max:999999',
            'is_active'      => 'sometimes|boolean',
        ]);

        // Prevent admin from demoting themselves
        if ($user->id === $request->user()->id && isset($data['role']) && $data['role'] !== 'admin') {
            return response()->json(['message' => 'You cannot change your own admin role.'], 422);
        }

        // Prevent admin from deactivating themselves
        if ($user->id === $request->user()->id && isset($data['is_active']) && !$data['is_active']) {
            return response()->json(['message' => 'You cannot deactivate yourself.'], 422);
        }

        $oldRole = $user->role;
        $oldActive = $user->is_active;

        $user->fill($data);
        $user->save();

        $details = "Updated user: {$user->name}";
        if (isset($data['role']) && $data['role'] !== $oldRole) {
            $details .= "; role {$oldRole} -> {$data['role']}";
        }
        if (isset($data['is_active']) && $data['is_active'] !== $oldActive) {
            $details .= "; is_active " . ($oldActive ? 'true' : 'false') . " -> " . ($data['is_active'] ? 'true' : 'false');
        }

        AuditLog::create([
            'user_id'     => $request->user()->id,
            'action'      => 'USER_UPDATED',
            'entity_type' => 'user',
            'entity_id'   => $user->id,
            'ip_address'  => $request->ip(),
            'details'     => $details,
        ]);

        return response()->json(['data' => $this->userData($user)]);
    }

    /** Reset a user's password (admin only). */
    public function resetPassword(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ]);

        $user->password = Hash::make($data['password']);
        $user->save();

        // Revoke all tokens so they must log in again
        $user->tokens()->delete();

        AuditLog::create([
            'user_id'     => $request->user()->id,
            'action'      => 'USER_PASSWORD_RESET',
            'entity_type' => 'user',
            'entity_id'   => $user->id,
            'ip_address'  => $request->ip(),
            'details'     => "Admin reset password for {$user->name} ({$user->email})",
        ]);

        return response()->json(['message' => 'Password reset successfully.']);
    }

    /** Delete a user (admin only). */
    public function destroy(Request $request, User $user): JsonResponse
    {
        // Prevent admin from deleting themselves
        if ($user->id === $request->user()->id) {
            return response()->json(['message' => 'You cannot delete yourself.'], 422);
        }

        $name = $user->name;
        $email = $user->email;

        $user->delete();

        AuditLog::create([
            'user_id'     => $request->user()->id,
            'action'      => 'USER_DELETED',
            'entity_type' => 'user',
            'entity_id'   => $user->id,
            'ip_address'  => $request->ip(),
            'details'     => "Deleted user: {$name} ({$email})",
        ]);

        return response()->json(['message' => 'User deleted.']);
    }

    private function userData(User $user): array
    {
        return [
            'id'             => $user->id,
            'name'           => $user->name,
            'email'          => $user->email,
            'student_no'     => $user->student_no,
            'role'           => $user->role,
            'wallet_balance' => $user->wallet_balance,
            'is_active'      => $user->is_active,
            'created_at'     => $user->created_at?->toIso8601String(),
        ];
    }
}