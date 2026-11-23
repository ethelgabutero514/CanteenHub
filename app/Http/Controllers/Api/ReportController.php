<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Mask;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->role === 'admin', 403, 'Admins only');

        $data = $request->validate([
            'type'   => 'required|in:orders,sales',
            'format' => 'required|in:json,csv',
        ]);

        $rows = $data['type'] === 'orders' ? $this->orders() : $this->sales();

       DB::table('audit_log')->insert([
    'user_id'    => $request->user()->id,
    'action'     => 'REPORT_EXPORTED',
    'details'    => "type={$data['type']} format={$data['format']} rows=" . count($rows),
    'created_at' => now(),
    'updated_at' => now(),
]);

        if ($data['format'] === 'json') {
            return response()->json(['type' => $data['type'], 'count' => count($rows), 'data' => $rows]);
        }

        $filename = "{$data['type']}_report_" . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            if (!empty($rows)) {
                fputcsv($out, array_keys($rows[0]));
                foreach ($rows as $row) {
                    fputcsv($out, $row);
                }
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    private function orders(): array
{
    return DB::table('orders')
        ->join('users', 'users.id', '=', 'orders.user_id')
        ->select(
            'orders.id as order_id',
            'users.student_no',
            'orders.order_type',
            'orders.status',
            'orders.payment_status',
            'orders.total_amount',
            'orders.created_at'
        )
        ->orderByDesc('orders.id')
        ->get()
        ->map(fn ($r) => [
            'order_id'       => $r->order_id,
            'student_no'     => Mask::id($r->student_no),
            'order_type'     => $r->order_type,
            'status'         => $r->status,
            'payment_status' => $r->payment_status,
            'total_amount'   => $r->total_amount,
            'created_at'     => $r->created_at,
        ])
        ->all();
}

    private function sales(): array
    {
        return DB::table('vendor_sales')->get()->map(fn ($r) => (array) $r)->all();
    }
}