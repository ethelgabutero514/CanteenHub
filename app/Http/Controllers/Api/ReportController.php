<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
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
            'format' => 'required|in:json,csv,xml',
        ]);

        $rows = $data['type'] === 'orders' ? $this->orders() : $this->sales();

        // Goes through the model so the row joins the audit hash chain.
        AuditLog::create([
            'user_id'    => $request->user()->id,
            'action'     => 'REPORT_EXPORTED',
            'ip_address' => $request->ip(),
            'details'    => "type={$data['type']} format={$data['format']} rows=" . count($rows),
        ]);

        if ($data['format'] === 'json') {
            return response()->json(['type' => $data['type'], 'count' => count($rows), 'data' => $rows]);
        }

        $base = "{$data['type']}_report_" . now()->format('Y-m-d');

        if ($data['format'] === 'xml') {
            return response($this->toXml($data['type'], $rows), 200, [
                'Content-Type'        => 'application/xml; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . $base . '.xml"',
            ]);
        }

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            if (!empty($rows)) {
                fputcsv($out, array_keys($rows[0]));
                foreach ($rows as $row) {
                    fputcsv($out, $row);
                }
            }
            fclose($out);
        }, $base . '.csv', ['Content-Type' => 'text/csv']);
    }

    private function toXml(string $type, array $rows): string
    {
        $xml = new \XMLWriter();
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('report');
        $xml->writeAttribute('type', $type);
        $xml->writeAttribute('count', (string) count($rows));

        foreach ($rows as $row) {
            $xml->startElement('row');
            foreach ($row as $key => $value) {
                $xml->writeElement(preg_replace('/[^A-Za-z0-9_]/', '_', (string) $key), (string) ($value ?? ''));
            }
            $xml->endElement();
        }

        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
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