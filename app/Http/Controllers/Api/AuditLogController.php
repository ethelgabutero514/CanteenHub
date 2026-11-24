<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->role === 'admin', 403, 'Admins only');

        $query = DB::table('audit_log')->orderByDesc('id');

        if ($request->filled('action')) {
            $query->where('action', $request->query('action'));
        }

        return response()->json($query->paginate(25));
    }

    public function verify(Request $request)
{
    abort_unless($request->user()?->role === 'admin', 403, 'Admins only');

    return response()->json(\App\Models\AuditLog::verifyChain());
}
}