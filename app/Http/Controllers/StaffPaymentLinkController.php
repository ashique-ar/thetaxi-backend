<?php

namespace App\Http\Controllers;

use App\Models\Finance\StaffPaymentLink;
use App\Services\StaffPaymentLinkService;
use App\Services\WebXPayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

class StaffPaymentLinkController extends Controller
{
    public function __construct(private readonly StaffPaymentLinkService $links, private readonly WebXPayService $webXPay) {}

    public function store(Request $request)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999999'],
            'currency' => ['sometimes', 'in:LKR'],
            'include_staff_name' => ['sometimes', 'boolean'],
            'reference' => ['nullable', 'string', 'max:120'],
            'customer_entry_required' => ['sometimes', 'boolean'],
            'customer_id' => ['required_if:customer_entry_required,false', 'nullable', 'uuid', 'exists:customers,id'],
            'customer' => ['array:first_name,last_name,email,contact_number'],
            'send_to_email' => ['nullable', 'email', 'max:254'],
            'send_to_customer' => ['sometimes', 'boolean'],
        ]);
        $data['customer_entry_required'] ??= true;
        $contact = [];
        if (! $data['customer_entry_required']) {
            $customer = \App\Models\Customer::with('user')->findOrFail($data['customer_id']);
            $contact = ['first_name' => $customer->first_name, 'last_name' => $customer->last_name,
                'email' => $customer->email, 'contact_number' => $customer->phone];
            validator($contact, ['first_name' => 'required|string', 'last_name' => 'required|string',
                'email' => 'required|email', 'contact_number' => 'required|regex:/^\+?[0-9]{9,15}$/'])->validate();
        }
        $user = $request->user();
        $staffName = trim(implode(' ', array_filter([$user->first_name ?? null, $user->last_name ?? null])));

        $link = $this->links->create(
            (string) $user->id,
            (float) $data['amount'],
            (bool) ($data['include_staff_name'] ?? true),
            $staffName,
            trim((string) ($data['reference'] ?? '')),
            (bool) $data['customer_entry_required'],
            $contact,
        );
        $recipient = ! $data['customer_entry_required'] && ($data['send_to_customer'] ?? false)
            ? ($contact['email'] ?? null) : ($data['send_to_email'] ?? null);
        if ($recipient) {
            try {
                \Illuminate\Support\Facades\Mail::raw('Please use this secure link to complete your payment: '.$link['url'], function ($message) use ($recipient) {
                    $message->to($recipient)->subject('Your payment link');
                });
                $link['email_sent'] = true;
            } catch (\Throwable $error) {
                Log::warning('Staff payment link email delivery failed', ['link_id' => $link['id']]);
                $link['email_sent'] = false;
            }
        }

        return response()->json(['data' => $link], 201);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $canViewAll = $user?->can('payments.links.view-all') === true;
        $base = StaffPaymentLink::query()->when(! $canViewAll, fn ($query) => $query->where('staff_payment_links.created_user_id', $user?->id));
        $summary = (clone $base)->selectRaw("COUNT(*) as total, SUM(CASE WHEN status = 'initiated' THEN 1 ELSE 0 END) as initiated, SUM(CASE WHEN status = 'initiated' THEN amount ELSE 0 END) as pending_amount, SUM(CASE WHEN status = 'paid' AND DATE(paid_at) = ? THEN 1 ELSE 0 END) as settled_today", [now()->toDateString()])->first();
        $query = (clone $base)->leftJoin('users', 'users.id', '=', 'staff_payment_links.created_user_id');
        if ($status = $request->string('status')->trim()->toString()) {
            $query->where('staff_payment_links.status', $status);
        }
        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(function ($q) use ($search): void {
                $like = '%'.strtolower($search).'%';
                $q->whereRaw('LOWER(COALESCE(staff_payment_links.reference, ?)) LIKE ?', ['', $like])
                    ->orWhereRaw('CAST(staff_payment_links.amount AS TEXT) LIKE ?', ['%'.$search.'%'])
                    ->orWhereRaw('LOWER(COALESCE(staff_payment_links.gateway_transaction_id, ?)) LIKE ?', ['', $like])
                    ->orWhereRaw('LOWER(COALESCE(users.first_name, ?)) LIKE ?', ['', $like])
                    ->orWhereRaw('LOWER(COALESCE(users.last_name, ?)) LIKE ?', ['', $like]);
            });
        }
        $page = $query->with('statusEvents')->orderByDesc('staff_payment_links.created_at')->paginate(min(100, max(1, (int) $request->input('per_page', 10))), [
            'staff_payment_links.id', 'staff_payment_links.amount', 'staff_payment_links.currency', 'staff_payment_links.status',
            'staff_payment_links.reference', 'staff_payment_links.gateway_transaction_id', 'staff_payment_links.paid_at', 'staff_payment_links.created_at',
            'staff_payment_links.expires_at',
            'staff_payment_links.customer_contact',
            'users.first_name', 'users.last_name',
        ]);
        $page->getCollection()->transform(fn ($link) => [
            'id' => $link->id, 'amount' => (float) $link->amount, 'currency' => $link->currency,
            'status' => $link->status, 'reference' => $link->reference, 'transaction_id' => $link->gateway_transaction_id,
            'customer' => $link->customer_contact,
            'paid_at' => $link->paid_at?->toIso8601String(), 'created_at' => $link->created_at?->toIso8601String(),
            'expires_at' => $link->expires_at?->toIso8601String(),
            'creator' => trim(($link->first_name ?? '').' '.($link->last_name ?? '')) ?: 'Unknown staff',
            'url' => $link->status === 'initiated' ? URL::temporarySignedRoute('checkout.staff-payment-link.redirect', $link->expires_at ?? $link->created_at->copy()->addDays(30), ['link' => $link->id]) : null,
            'status_history' => $link->statusEvents->map(fn ($event) => [
                'from_status' => $event->from_status,
                'to_status' => $event->to_status,
                'source' => $event->source,
                'transaction_id' => $event->gateway_transaction_id,
                'occurred_at' => $event->occurred_at?->toIso8601String(),
                'metadata' => $event->metadata,
            ])->values(),
        ]);

        return response()->json(['data' => $page->items(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()], 'summary' => $summary, 'can_view_all' => $canViewAll]);
    }

    public function reconcile(Request $request, string $link)
    {
        $user = $request->user();
        $record = StaffPaymentLink::query()->when(! $user->can('payments.links.view-all'),
            fn ($query) => $query->where('created_user_id', $user->id))->findOrFail($link);
        $result = $this->links->reconcileDue(1, $link);

        return response()->json([
            'data' => ['status' => $record->fresh()->status],
            'configured' => $result['configured'],
            'updated' => $result['updated'],
        ]);
    }

    public function redirect(string $link)
    {
        if ($this->links->customerEntryRequired($link)) {
            return response()->view('checkout.staff-customer-details');
        }

        return response()->view('checkout.webxpay-redirect', $this->links->redirectPayload($link));
    }

    public function customerDetails(Request $request, string $link)
    {
        $contact = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:254'],
            'contact_number' => ['required', 'string', 'regex:/^\+?[0-9]{9,15}$/'],
        ]);
        $this->links->saveCustomerContact($link, $contact);

        return response()->view('checkout.webxpay-redirect', $this->links->redirectPayload($link));
    }

    public function cancel(string $link)
    {
        $status = $this->links->cancel($link);
        $paymentResult = match ($status) {
            'cancelled' => 'cancelled',
            'paid' => 'paid',
            'failed' => 'failed',
            'expired' => 'expired',
            default => 'unavailable',
        };

        return redirect()->away(rtrim((string) config('app.portal_url', config('app.url')), '/').'/staff/payment-links?payment='.$paymentResult);
    }

    public function callback(Request $request)
    {
        Log::info('WebXPay staff payment callback received', ['order_id' => $request->input('order_id'), 'has_payment' => $request->filled('payment'), 'has_signature' => $request->filled('signature')]);
        $verification = $this->webXPay->verifyPayment($request->all());
        if (($verification['verified'] ?? false) !== true) {
            $status = $this->reconcileUnsigned($request);
            if ($status !== null) {
                $result = match ($status) {
                    'paid' => 'paid', 'failed' => 'failed', default => 'pending',
                };
                return redirect()->away(rtrim((string) config('app.portal_url', config('app.url')), '/').'/staff/payment-links?payment='.$result);
            }
            Log::warning('WebXPay staff payment callback signature or payload validation failed', ['order_id' => $request->input('order_id'), 'verification_message' => $verification['message'] ?? null]);

            return response()->view('checkout.callback-error', ['message' => 'Payment verification failed. If you were charged, contact support with your transaction reference.'], 422);
        }
        $result = $this->links->complete($verification, 'browser_callback');
        if ($result === null) {
            Log::warning('WebXPay staff payment callback did not match a link', ['order_id' => $verification['order_id'] ?? null, 'transaction_id' => $verification['transaction_id'] ?? null]);

            return response()->view('checkout.callback-error', ['message' => 'Payment could not be matched. If you were charged, contact support with your transaction reference.'], 422);
        }

        return redirect()->away(rtrim((string) config('app.portal_url', config('app.url')), '/').'/staff/payment-links?payment='.($result ? 'paid' : 'failed'));
    }

    public function notify(Request $request)
    {
        Log::info('WebXPay staff payment notification received', ['order_id' => $request->input('order_id'), 'has_payment' => $request->filled('payment'), 'has_signature' => $request->filled('signature')]);
        $verification = $this->webXPay->verifyPayment($request->all());
        if (($verification['verified'] ?? false) !== true) {
            $status = $this->reconcileUnsigned($request);
            if ($status !== null) {
                return response()->json(['status' => $status], $status === 'initiated' ? 202 : 200);
            }
            Log::warning('WebXPay staff payment notification signature or payload validation failed', ['order_id' => $request->input('order_id'), 'verification_message' => $verification['message'] ?? null]);

            return response()->json(['status' => 'error', 'message' => 'Payment verification failed.'], 422);
        }
        $result = $this->links->complete($verification, 'server_notification');
        if ($result === null) {
            Log::error('WebXPay staff payment notification could not be matched to a link', ['order_id' => $verification['order_id'] ?? null, 'transaction_id' => $verification['transaction_id'] ?? null]);
            return response()->json(['status' => 'error', 'message' => 'Payment link not found.'], 404);
        }

        Log::info('WebXPay staff payment notification processed', ['order_id' => $verification['order_id'], 'transaction_id' => $verification['transaction_id'] ?? null, 'paid' => $result, 'status_code' => $verification['status_code'] ?? null]);
        return response()->json(['status' => $result ? 'success' : 'failure_recorded'], 200);
    }

    private function reconcileUnsigned(Request $request): ?string
    {
        $orderId = $request->input('order_id');
        if (! is_string($orderId) || ! preg_match('/^PL[0-9a-f]{32}$/i', $orderId)) {
            return null;
        }
        try {
            return $this->links->reconcileOrder($orderId);
        } catch (\Throwable $error) {
            Log::error('WebXPay staff payment reconciliation unavailable', ['order_id' => $orderId, 'exception' => get_class($error), 'message' => $error->getMessage()]);
            return null;
        }
    }
}
