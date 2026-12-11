<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\ClaimCode;
use App\Services\HolidayService;
use App\Services\MockGcashClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function __construct(
        private HolidayService $holidays,
        private MockGcashClient $gateway,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $orders = Order::with('items.menuItem')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->limit(50)
            ->get();

        return response()->json(['data' => $orders->map(fn ($o) => $this->format($o))]);
    }

    public function staffIndex(): JsonResponse
    {
        $orders = Order::with(['user', 'items.menuItem'])
            ->latest()
            ->limit(100)
            ->get();

        return response()->json(['data' => $orders->map(fn ($o) => $this->format($o, true))]);
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        $user = $request->user();

        // 404 (not 403) so students cannot find out which order numbers exist.
        if ((int) $order->user_id !== (int) $user->id && ! $user->isStaff()) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        $order->load(['user', 'items.menuItem']);

        return response()->json(['data' => $this->format($order, $user->isStaff())]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'order_type'           => ['required', 'in:walk_in,pre_order'],
            'pickup_at'            => ['required_if:order_type,pre_order', 'nullable', 'date_format:Y-m-d H:i:s', 'after:now', 'before:+60 days'],
            'payment_method'       => ['required', 'in:cash,wallet,gcash_mock'],
            'items'                => ['required', 'array', 'min:1', 'max:20'],
            'items.*.menu_item_id' => ['required', 'integer', 'distinct', 'exists:menu_items,id'],
            'items.*.quantity'     => ['required', 'integer', 'min:1', 'max:20'],
        ]);

        $pickup = null;

        if ($data['order_type'] === 'pre_order') {
            $pickup = Carbon::createFromFormat('Y-m-d H:i:s', $data['pickup_at']);

            if ($pickup->hour < 7 || $pickup->hour >= 17) {
                throw ValidationException::withMessages([
                    'pickup_at' => 'Pickup time must be between 07:00 and 17:00.',
                ]);
            }

            if ($holiday = $this->holidays->holidayName($pickup)) {
                throw ValidationException::withMessages([
                    'pickup_at' => "The canteen is closed on {$holiday}. Choose another day.",
                ]);
            }
        }

        $order = DB::transaction(function () use ($request, $data, $pickup) {
            // Lock the menu rows so two people cannot buy the last item at the same time.
            $ids  = collect($data['items'])->pluck('menu_item_id')->all();
            $menu = MenuItem::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $totalCents = 0;
            $lines      = [];

            foreach ($data['items'] as $line) {
                $item = $menu[$line['menu_item_id']];
                $qty  = (int) $line['quantity'];

                if (! $item->is_available || $item->stock < $qty) {
                    throw ValidationException::withMessages([
                        'items' => "{$item->name} is not available in that quantity.",
                    ]);
                }

                // Prices always come from the database, never from the request.
                $unitCents  = (int) round(((float) $item->price) * 100);
                $totalCents += $unitCents * $qty;
                $lines[]     = [$item, $qty, $unitCents];
            }

            $paid = false;

            if ($data['payment_method'] === 'wallet') {
                $wallet  = User::whereKey($request->user()->id)->lockForUpdate()->first();
                $balance = (int) round(((float) $wallet->wallet_balance) * 100);

                if ($balance < $totalCents) {
                    throw ValidationException::withMessages([
                        'payment_method' => 'Insufficient wallet balance.',
                    ]);
                }

                $wallet->decrement('wallet_balance', $totalCents / 100);
                $paid = true;
            }

            $order = new Order([
                'user_id'        => $request->user()->id,
                'order_type'     => $data['order_type'],
                'pickup_at'      => $pickup,
                'payment_method' => $data['payment_method'],
                'total_amount'   => $totalCents / 100,
            ]);

            if ($paid) {
                // status fields are not fillable; only the server sets them.
                $order->status         = 'paid';
                $order->payment_status = 'paid';
            }

            $order->save();

            if ($paid) {
                // The signed claim code needs the order id, so it is created after the first save.
                $order->qr_token = ClaimCode::token($order);
                $order->save();
            }

            foreach ($lines as [$item, $qty, $unitCents]) {
                $order->items()->create([
                    'menu_item_id' => $item->id,
                    'quantity'     => $qty,
                    'unit_price'   => $unitCents / 100,
                    'line_total'   => ($unitCents * $qty) / 100,
                ]);

                $item->decrement('stock', $qty);
            }

            AuditLog::create([
                'user_id'     => $request->user()->id,
                'action'      => 'ORDER_CREATED',
                'entity_type' => 'order',
                'entity_id'   => $order->id,
                'ip_address'  => $request->ip(),
                'details'     => "{$data['order_type']} via {$data['payment_method']}, total " . number_format($totalCents / 100, 2),
            ]);

            return $order;
        });

        $payment = null;

        if ($data['payment_method'] === 'gcash_mock') {
            try {
                $payment = $this->gateway->createPayment($order);
            } catch (\Throwable $e) {
                Log::error("GCASH create payment failed for order {$order->id}: " . $e->getMessage());

                // Undo the order and put the stock back.
                DB::transaction(fn () => $order->cancelAndRestock('failed'));

                AuditLog::create([
                    'user_id'     => $request->user()->id,
                    'action'      => 'PAYMENT_CREATE_FAILED',
                    'entity_type' => 'order',
                    'entity_id'   => $order->id,
                ]);

                return response()->json([
                    'message' => 'Payment service is unavailable. Your order was not placed.',
                ], 503);
            }
        }

        $order->load(['user', 'items.menuItem']);

        $out = ['data' => $this->format($order)];

        if ($payment) {
            $out['payment'] = $payment;
        }

        return response()->json($out, 201);
    }

    /**
     * A student removes their own order.
     *  - pending   -> cancelled, stock is put back
     *  - cancelled -> deleted for good
     *  - anything else (paid, preparing, ready, claimed) is refused.
     */
    public function destroy(Request $request, Order $order): JsonResponse
    {
        if ((int) $order->user_id !== (int) $request->user()->id) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        return DB::transaction(function () use ($request, $order) {
            $o      = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $status = $o->status;

            if ($status === 'pending') {
                $o->cancelAndRestock('failed');
                $action  = 'ORDER_CANCELLED';
                $message = 'Order cancelled.';
            } elseif ($status === 'cancelled') {
                $o->items()->delete();
                Payment::where('order_id', $o->id)->delete();
                $o->delete();
                $action  = 'ORDER_DELETED';
                $message = 'Order deleted.';
            } else {
                return response()->json(['message' => 'This order can no longer be cancelled.'], 409);
            }

            AuditLog::create([
                'user_id'     => $request->user()->id,
                'action'      => $action,
                'entity_type' => 'order',
                'entity_id'   => $order->id,
                'ip_address'  => $request->ip(),
                'details'     => "status was {$status}",
            ]);

            return response()->json(['message' => $message]);
        });
    }

    /**
     * Staff scans a student's QR code. The code is checked against our secret,
     * and can only be used once.
     */
    public function claim(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:80'],
        ]);

        $parsed = ClaimCode::parse(trim($data['code']));
        $order  = $parsed ? Order::with(['user', 'items.menuItem'])->find($parsed[0]) : null;

        if (! $order || ! $order->qr_token || ! ClaimCode::valid($order, $parsed[1])) {
            AuditLog::create([
                'user_id'    => $request->user()->id,
                'action'     => 'CLAIM_REJECTED',
                'ip_address' => $request->ip(),
                'details'    => 'invalid code',
            ]);

            return response()->json(['message' => 'Invalid claim code.'], 422);
        }

        // One atomic UPDATE: if two staff scan at once, only one succeeds.
        $changed = Order::whereKey($order->id)
            ->whereIn('status', ['paid', 'preparing', 'ready'])
            ->update(['status' => 'claimed']);

        if (! $changed) {
            return response()->json(['message' => 'Order cannot be claimed (already claimed or cancelled).'], 409);
        }

        $order->status = 'claimed';

        AuditLog::create([
            'user_id'     => $request->user()->id,
            'action'      => 'ORDER_CLAIMED',
            'entity_type' => 'order',
            'entity_id'   => $order->id,
            'ip_address'  => $request->ip(),
        ]);

        return response()->json(['data' => $this->format($order, true)]);
    }

    /**
     * READ-ONLY check of a claim code (R15). Any office can call this to see whether a code
     * is genuine, without using it up. It never changes the order.
     *  - valid     : the signature is genuine and belongs to this order
     *  - claimable : the order can still be claimed (paid, preparing or ready)
     *  - claimed   : the order has already been picked up
     * A forged, altered or unknown code returns 422 with valid = false.
     */
    public function verifyClaim(Request $request, string $code): JsonResponse
    {
        $code   = trim($code);
        $parsed = strlen($code) <= 80 ? ClaimCode::parse($code) : null;
        $order  = $parsed ? Order::with(['user', 'items.menuItem'])->find($parsed[0]) : null;

        if (! $order || ! $order->qr_token || ! ClaimCode::valid($order, $parsed[1])) {
            AuditLog::create([
                'user_id'    => $request->user()->id,
                'action'     => 'CLAIM_VERIFY_REJECTED',
                'ip_address' => $request->ip(),
                'details'    => 'invalid code',
            ]);

            return response()->json(['valid' => false, 'message' => 'Invalid claim code.'], 422);
        }

        return response()->json([
            'valid'     => true,
            'claimable' => in_array($order->status, ['paid', 'preparing', 'ready'], true),
            'claimed'   => $order->status === 'claimed',
            'status'    => $order->status,
            'data'      => $this->format($order, true),
        ]);
    }

    /**
     * Staff moves an order forward: pending cash -> paid -> preparing -> ready -> claimed.
     */
    public function updateStatus(Request $request, Order $order): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:paid,preparing,ready,claimed'],
        ]);

        // the only status each new status may come from
        $from = ['paid' => 'pending', 'preparing' => 'paid', 'ready' => 'preparing', 'claimed' => 'ready'][$data['status']];

        $changed = DB::transaction(function () use ($order, $data, $from) {
            $query = Order::whereKey($order->id)->where('status', $from);

            // cash_confirm: staff may only mark CASH orders as paid.
            // Wallet and GCash orders become paid by the payment itself.
            if ($data['status'] === 'paid') {
                $query->where('payment_method', 'cash');
            }

            $changed = $query->update(['status' => $data['status']]);

            if ($changed && $data['status'] === 'paid') {
                $paid = Order::whereKey($order->id)->first();
                $paid->payment_status = 'paid';
                $paid->qr_token       = ClaimCode::token($paid);   // the student's claim code
                $paid->save();
            }

            return $changed;
        });

        if (! $changed) {
            return response()->json([
                'message' => "Order #{$order->id} can't be changed to {$data['status']} right now. Refresh and try again.",
            ], 409);
        }

        AuditLog::create([
            'user_id'     => $request->user()->id,
            'action'      => 'ORDER_' . strtoupper($data['status']),
            'entity_type' => 'order',
            'entity_id'   => $order->id,
            'ip_address'  => $request->ip(),
            'details'     => "{$from} -> {$data['status']}",
        ]);

        $order->refresh()->load(['user', 'items.menuItem']);

        return response()->json(['data' => $this->format($order, true)]);
    }

    private function format(Order $o, bool $withCustomer = false): array
    {
        $out = [
            'id'             => $o->id,
            'order_type'     => $o->order_type,
            'pickup_at'      => $o->pickup_at?->toIso8601String(),
            'status'         => $o->status,
            'payment_method' => $o->payment_method,
            'payment_status' => $o->payment_status,
            'total_amount'   => $o->total_amount,
            'items'          => $o->items->map(fn ($i) => [
                'menu_item_id' => $i->menu_item_id,
                'name'       => $i->menuItem->name,
                'quantity'   => $i->quantity,
                'unit_price' => $i->unit_price,
                'line_total' => $i->line_total,
            ])->values(),
            'created_at'     => $o->created_at?->toIso8601String(),
        ];

        if ($withCustomer) {
            $out['customer'] = [
                'name'       => $o->user->name,
                'student_no' => $o->user->maskedStudentNo(),
            ];
        } elseif (in_array($o->status, ['paid', 'preparing', 'ready'], true)) {
            // Only the owner sees the claim code. Staff lists never include it.
            $out['claim_code'] = ClaimCode::make($o);
        }

        return $out;
    }
}