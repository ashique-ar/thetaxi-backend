<?php

namespace App\Http\Controllers;

use App\Services\StaffPaymentLinkService;
use App\Services\WebXPayService;
use App\Models\Finance\StaffPaymentLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class StaffPaymentLinkController extends Controller
{
    public function __construct(private readonly StaffPaymentLinkService $links, private readonly WebXPayService $webXPay) {}

    public function store(Request $request)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999999'],
            'currency' => ['sometimes', 'in:LKR'],
        ]);
        return response()->json(['data' => $this->links->create((string) $request->user()->id, (float) $data['amount'])], 201);
    }

    public function index()
    {
        $links = StaffPaymentLink::query()->leftJoin('users', 'users.id', '=', 'staff_payment_links.created_user_id')
            ->orderByDesc('staff_payment_links.created_at')->limit(100)
            ->get(['staff_payment_links.id', 'staff_payment_links.amount', 'staff_payment_links.currency', 'staff_payment_links.status',
                'staff_payment_links.gateway_transaction_id', 'staff_payment_links.paid_at', 'staff_payment_links.created_at',
                'users.first_name', 'users.last_name'])
            ->map(fn ($link) => [
                'id' => $link->id, 'amount' => (float) $link->amount, 'currency' => $link->currency,
                'status' => $link->status, 'transaction_id' => $link->gateway_transaction_id,
                'paid_at' => $link->paid_at?->toIso8601String(), 'created_at' => $link->created_at?->toIso8601String(),
                'creator' => trim(($link->first_name ?? '').' '.($link->last_name ?? '')) ?: 'Unknown staff',
                'source' => 'manual', 'booking_number' => null,
            ])->values();
        return response()->json(['data' => $links]);
    }

    public function redirect(string $link)
    {
        return response()->view('checkout.webxpay-redirect', $this->links->redirectPayload($link));
    }

    public function cancel(string $link)
    {
        $this->links->cancel($link);
        return redirect()->away(rtrim((string) config('app.portal_url', config('app.url')), '/').'/staff/payment-links?payment=cancelled');
    }

    public function callback(Request $request)
    {
        $result = $this->links->complete($this->webXPay->verifyPayment($request->all()));
        if ($result === null) {
            Log::warning('WebXPay staff payment callback did not match a link');
            return response()->view('checkout.callback-error', ['message' => 'Payment could not be matched. If you were charged, contact support with your transaction reference.'], 422);
        }
        return redirect()->away(rtrim((string) config('app.portal_url', config('app.url')), '/').'/staff/payment-links?payment='.($result ? 'paid' : 'failed'));
    }

    public function notify(Request $request)
    {
        $result = $this->links->complete($this->webXPay->verifyPayment($request->all()));
        if ($result === null) return response()->json(['status' => 'error', 'message' => 'Payment link not found.'], 404);
        return response()->json(['status' => $result ? 'success' : 'error'], $result ? 200 : 422);
    }
}
