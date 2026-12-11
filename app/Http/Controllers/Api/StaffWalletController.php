<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StaffWalletController extends Controller
{
    private const MAX_TOPUP = 10000;

    /** Search active students by name or student number (max 10 results). */
    public function search(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => 'required|string|min:2|max:50',
        ]);

        // escape LIKE wildcards so "%" or "_" typed by staff are treated as plain characters
        $term = '%' . addcslashes($data['q'], '%_\\') . '%';

        $students = User::query()
            ->whereNotIn('role', ['staff', 'admin'])
            ->where('is_active', true)
            ->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('student_no', 'like', $term))
            ->orderBy('name')
            ->limit(10)
            ->get();

        return response()->json([
            'data' => $students->map(fn (User $u) => $this->studentPayload($u))->values(),
        ]);
    }

    /** Add money to a student's wallet. */
    public function topup(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            // whole pesos or up to 2 decimals, 1 to MAX_TOPUP
            'amount' => ['required', 'numeric', 'min:1', 'max:' . self::MAX_TOPUP, 'regex:/^\d+(\.\d{1,2})?$/'],
        ]);

        $amount = round((float) $data['amount'], 2);

        $student = DB::transaction(function () use ($user, $amount) {
            // lock the row so two staff topping up the same student at once cannot overwrite each other
            $s = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (in_array($s->role, ['staff', 'admin'], true) || ! $s->is_active) {
                throw ValidationException::withMessages(['student' => 'Only active student accounts can be topped up.']);
            }

            $s->increment('wallet_balance', $amount);   // works even though wallet_balance is not fillable
            return $s->refresh();
        });

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action'  => 'WALLET_TOPUP',
            'details' => "{$student->name} (#{$student->id}) +{$amount} -> {$student->wallet_balance}",
        ]);

        return response()->json(['data' => [
            'id'      => $student->id,
            'balance' => (float) $student->wallet_balance,
        ]]);
    }

    private function studentPayload(User $u): array
    {
        return [
            'id'         => $u->id,
            'name'       => $u->name,
            'student_no' => $u->maskedStudentNo(),   // e.g. ****-1234. Use $u->student_no for the full number
            'balance'    => (float) $u->wallet_balance,
        ];
    }
}