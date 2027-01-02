<?php

namespace App\Services;

use App\Enums\StaffPaymentLinkStatus;
use App\Models\Finance\StaffPaymentLink;
use App\Models\Finance\StaffPaymentLinkStatusEvent;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Log;
use App\Models\User;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class StaffPaymentLinkService
{
    public function __construct(private readonly WebXPayService $webXPay) {}

    public function create(string $userId, float $amount, bool $includeStaffName = true, ?string $staffName = null, ?string $customerReference = null, bool $customerEntryRequired = false, array $contact = []): array
    {
        Log::info('Staff payment link creation requested', ['staff_user_id' => $userId, 'amount' => $amount, 'currency' => 'LKR']);
        abort_unless($this->webXPay->isEnabled(), 503, 'WebXPay is not available. Contact an administrator.');
        abort_unless($this->webXPay->currency() === 'LKR', 503, 'Staff payment links require WebXPay to be configured for LKR.');
        $currencyService = app(CurrencyService::class);
        $amount = $currencyService->roundAmount($amount, 'LKR');
        abort_unless(is_finite($amount) && $amount >= 1 && floor($amount) === $amount, 422, 'Enter a positive whole-number LKR amount.');

        $customerReference = preg_replace('/\s+/', ' ', str_replace('|', ' ', trim((string) $customerReference))) ?? '';
        $staffName = preg_replace('/\s+/', ' ', str_replace('|', ' ', trim((string) $staffName))) ?? '';
        $referenceParts = array_filter([
            $customerReference,
            $includeStaffName ? $staffName : '',
        ], fn (string $part): bool => $part !== '');
        $reference = $referenceParts ? mb_substr(implode(' · ', $referenceParts), 0, 160) : null;

        return DB::transaction(function () use ($userId, $amount, $reference, $customerEntryRequired, $contact): array {
            $id = (string) Str::uuid();
            $orderId = 'PL'.str_replace('-', '', $id);
            $expiresAt = now()->addDays(30);
            $redirect = URL::temporarySignedRoute('checkout.staff-payment-link.redirect', $expiresAt, ['link' => $id]);
            $cancel = URL::temporarySignedRoute('checkout.staff-payment-link.cancel', $expiresAt, ['link' => $id]);
            $gateway = $this->webXPay->createCorporateInvoicePayment(
                $orderId, $id, $orderId, 'staff', $amount, 'LKR', $contact,
                route('checkout.staff-payment-link.callback'), $cancel,
                route('checkout.staff-payment-link.notify'), implode('|', [$id, 'staff_payment_link', $orderId, $userId, $reference ?? '']),
            );
            $link = StaffPaymentLink::query()->create([
                'id' => $id, 'created_user_id' => $userId, 'order_id' => $orderId,
                'amount' => $amount, 'currency' => 'LKR',
                'gateway_amount' => $gateway['amount'], 'gateway_currency' => $gateway['currency'],
                'fx_rate_to_lkr' => $gateway['fx_rate_to_lkr'],
                'gateway_fx_rate_to_lkr' => $gateway['gateway_fx_rate_to_lkr'],
                'fx_rate_at' => $gateway['fx_rate_at'],
                'reference' => $reference,
                'customer_entry_required' => $customerEntryRequired,
                'customer_contact' => $customerEntryRequired ? null : $contact,
                'expires_at' => $expiresAt,
                'gateway_payload' => Crypt::encryptString(json_encode($gateway, JSON_THROW_ON_ERROR)),
                'status' => StaffPaymentLinkStatus::Initiated->value,
            ]);
            $this->recordTransition($link, null, StaffPaymentLinkStatus::Initiated, 'created');
            Log::info('Staff payment link created', ['link_id' => $id, 'order_id' => $orderId, 'amount' => $amount, 'gateway_amount' => $gateway['amount'], 'currency' => $gateway['currency']]);

            return [
                'id' => $id, 'url' => $redirect, 'amount' => $amount, 'currency' => 'LKR', 'reference' => $reference,
                'gateway_amount' => $gateway['amount'], 'gateway_currency' => $gateway['currency'],
            ];
        });
    }

    public function redirectPayload(string $id): array
    {
        $this->expireOne($id);
        $link = StaffPaymentLink::query()->where('status', StaffPaymentLinkStatus::Initiated->value)->findOrFail($id);
        $this->recordActivity($link, 'link_opened', 'customer_opened_link');
        abort_unless($link->gateway_payload, 410, 'This payment link is no longer available.');

        return json_decode(Crypt::decryptString($link->gateway_payload), true, 512, JSON_THROW_ON_ERROR);
    }

    public function customerEntryRequired(string $id): bool
    {
        $this->expireOne($id);
        $link = StaffPaymentLink::query()->where('status', StaffPaymentLinkStatus::Initiated->value)->findOrFail($id);

        return $link->customer_entry_required && ! $link->customer_contact;
    }

    public function saveCustomerContact(string $id, array $contact): void
    {
        DB::transaction(function () use ($id, $contact): void {
            $link = StaffPaymentLink::query()->lockForUpdate()->findOrFail($id);
            abort_unless($link->status === StaffPaymentLinkStatus::Initiated->value && $link->expires_at?->isFuture() && $link->customer_entry_required, 410);
            if ($link->customer_contact) {
                return;
            }
            $payload = json_decode(Crypt::decryptString($link->gateway_payload), true, 512, JSON_THROW_ON_ERROR);
            $payload['customer_data'] = array_merge($payload['customer_data'], $contact);
            $link->update([
                'customer_contact' => $contact,
                'gateway_payload' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)),
            ]);
            $this->recordActivity($link, 'customer_details_submitted', 'customer_submitted_details', [
                'first_name_present' => filled($contact['first_name'] ?? null),
                'last_name_present' => filled($contact['last_name'] ?? null),
                'email_present' => filled($contact['email'] ?? null),
                'phone_present' => filled($contact['contact_number'] ?? null),
            ]);
        });
    }

    public function cancel(string $id): ?string
    {
        return DB::transaction(function () use ($id): ?string {
            $link = StaffPaymentLink::query()->lockForUpdate()->find($id);
            if (! $link) {
                return null;
            }
            if ($link->status === StaffPaymentLinkStatus::Initiated->value) {
                $this->recordTransition($link, StaffPaymentLinkStatus::Initiated, StaffPaymentLinkStatus::Cancelled, 'customer_cancelled');
            }

            return $link->fresh()->status;
        });
    }

    public function complete(array $verification, string $source = 'callback'): ?bool
    {
        if (($verification['verified'] ?? false) !== true || blank($verification['order_id'] ?? null)) {
            Log::warning('WebXPay staff link completion rejected', ['source' => $source, 'verified' => $verification['verified'] ?? false, 'order_id_present' => filled($verification['order_id'] ?? null)]);
            return null;
        }

        $id = StaffPaymentLink::query()->where('order_id', $verification['order_id'])->value('id');
        if (! $id) {
            Log::warning('WebXPay staff link completion did not match a link', ['source' => $source, 'order_id' => $verification['order_id']]);
            return null;
        }

        return DB::transaction(function () use ($id, $verification, $source): bool {
            $link = StaffPaymentLink::query()->lockForUpdate()->findOrFail($id);
            if ($link->status === StaffPaymentLinkStatus::Paid->value) {
                return true;
            }

            $current = StaffPaymentLinkStatus::tryFrom($link->status);
            $next = ($verification['success'] ?? false) === true
                ? StaffPaymentLinkStatus::Paid
                : StaffPaymentLinkStatus::Failed;
            if (! $current?->canTransitionTo($next)) {
                return false;
            }

            $this->recordTransition($link, $current, $next, $source, [
                'status_code' => $verification['status_code'] ?? null,
                'comment' => $verification['comment'] ?? null,
            ], $verification['transaction_id'] ?? null);
            Log::info('WebXPay staff payment link status updated', ['link_id' => $link->id, 'order_id' => $link->order_id, 'from_status' => $current->value, 'to_status' => $next->value, 'source' => $source, 'status_code' => $verification['status_code'] ?? null, 'transaction_id' => $verification['transaction_id'] ?? null]);

            return $next === StaffPaymentLinkStatus::Paid;
        });
    }

    public function reconcileOrder(string $orderId): ?string
    {
        $link = StaffPaymentLink::query()->where('order_id', $orderId)->first();
        if (! $link) {
            return null;
        }
        if ($link->status !== StaffPaymentLinkStatus::Paid->value) {
            $this->reconcileDue(1, (string) $link->id);
        }

        return $link->fresh()->status;
    }

    public function reconcileDue(int $limit = 20, ?string $linkId = null): array
    {
        if (! $this->webXPay->canRetrieveTransactions()) {
            return ['checked' => 0, 'updated' => 0, 'configured' => false];
        }

        $links = StaffPaymentLink::query()
            ->whereIn('status', [
                StaffPaymentLinkStatus::Initiated->value,
                StaffPaymentLinkStatus::Failed->value,
                StaffPaymentLinkStatus::Cancelled->value,
                StaffPaymentLinkStatus::Expired->value,
            ])
            ->when($linkId, fn ($query) => $query->whereKey($linkId), function ($query) {
                $query->where('created_at', '>=', now()->subDays(60))
                    ->where(fn ($query) => $query->whereNull('last_reconciled_at')->orWhere('last_reconciled_at', '<=', now()->subMinutes(5)));
            })
            ->orderByRaw('CASE WHEN last_reconciled_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('last_reconciled_at')
            ->orderBy('created_at')
            ->limit(max(1, min(500, $limit)))
            ->get();

        $checked = 0;
        $updated = 0;
        foreach ($links as $link) {
            Log::info('Staff payment link reconciliation started', ['link_id' => $link->id, 'order_id' => $link->order_id, 'current_status' => $link->status]);
            StaffPaymentLink::query()->whereKey($link->id)->update(['last_reconciled_at' => now()]);
            $checked++;
            $result = $this->webXPay->retrieveTransactionByMerchantReference($link->order_id);
            if (! is_array($result)) {
                Log::warning('Staff payment link reconciliation returned no transaction', ['link_id' => $link->id, 'order_id' => $link->order_id]);
                continue;
            }

            $merchantReference = data_get($result, 'merchant_ref')
                ?? data_get($result, 'merchant_reference')
                ?? data_get($result, 'order_id');
            if ($merchantReference !== null && (string) $merchantReference !== $link->order_id) {
                Log::error('Staff payment link reconciliation reference mismatch', ['link_id' => $link->id, 'order_id' => $link->order_id, 'provider_reference' => $merchantReference]);
                continue;
            }

            $details = data_get($result, 'transaction_details', []);
            $providerStatus = strtolower(trim((string) (data_get($result, 'status') ?? data_get($details, 'status') ?? '')));
            $successStatuses = ['0', '00', 'approved', 'completed', 'paid', 'success', 'successful'];
            $failureStatuses = ['15', 'cancelled', 'canceled', 'declined', 'failed', 'rejected'];
            if (! in_array($providerStatus, [...$successStatuses, ...$failureStatuses], true)) {
                Log::warning('Staff payment link reconciliation received unrecognized provider status', ['link_id' => $link->id, 'order_id' => $link->order_id, 'provider_status' => $providerStatus]);
                continue;
            }

            $providerAmount = data_get($details, 'amount') ?? data_get($result, 'amount');
            $providerCurrency = data_get($details, 'currency') ?? data_get($result, 'currency');
            if (in_array($providerStatus, $successStatuses, true)
                && ($merchantReference === null || $providerAmount === null || $providerCurrency === null)) {
                Log::warning('Staff payment link reconciliation lacks required payment details', ['link_id' => $link->id, 'order_id' => $link->order_id, 'has_reference' => $merchantReference !== null, 'has_amount' => $providerAmount !== null, 'has_currency' => $providerCurrency !== null]);
                continue;
            }
            if (($providerAmount !== null && (float) $providerAmount !== (float) $link->gateway_amount)
                || ($providerCurrency !== null && strtoupper((string) $providerCurrency) !== strtoupper((string) $link->gateway_currency))) {
                Log::error('Staff payment link reconciliation amount or currency mismatch', ['link_id' => $link->id, 'order_id' => $link->order_id, 'expected_amount' => $link->gateway_amount, 'received_amount' => $providerAmount, 'expected_currency' => $link->gateway_currency, 'received_currency' => $providerCurrency]);
                continue;
            }

            $completed = $this->complete([
                'verified' => true,
                'success' => in_array($providerStatus, $successStatuses, true),
                'order_id' => $link->order_id,
                'transaction_id' => data_get($details, 'transaction_id')
                    ?? data_get($details, 'reference_number')
                    ?? data_get($result, 'transaction_id'),
                'status_code' => $providerStatus,
                'comment' => 'Confirmed through WebXPay transaction retrieval.',
            ], 'provider_reconciliation');
            if (($completed === true && $link->status !== StaffPaymentLinkStatus::Paid->value)
                || ($completed === false && $link->status === StaffPaymentLinkStatus::Initiated->value)) {
                $updated++;
            }
        }

        return ['checked' => $checked, 'updated' => $updated, 'configured' => true];
    }

    public function expireDue(): int
    {
        $expired = 0;
        StaffPaymentLink::query()
            ->where('status', StaffPaymentLinkStatus::Initiated->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->chunkById(200, function ($links) use (&$expired): void {
                foreach ($links as $link) {
                    if ($this->expireOne((string) $link->id)) {
                        $expired++;
                    }
                }
            });

        return $expired;
    }

    private function expireOne(string $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $link = StaffPaymentLink::query()->lockForUpdate()->find($id);
            if (! $link || $link->status !== StaffPaymentLinkStatus::Initiated->value || ! $link->expires_at || $link->expires_at->isFuture()) {
                return false;
            }

            return $this->recordTransition($link, StaffPaymentLinkStatus::Initiated, StaffPaymentLinkStatus::Expired, 'expiry');
        });
    }

    private function recordTransition(
        StaffPaymentLink $link,
        ?StaffPaymentLinkStatus $from,
        StaffPaymentLinkStatus $to,
        string $source,
        array $metadata = [],
        ?string $transactionId = null,
    ): bool {
        if ($from && ! $from->canTransitionTo($to)) {
            return false;
        }

        $updates = ['status' => $to->value];
        if ($to !== StaffPaymentLinkStatus::Initiated) {
            $updates['gateway_payload'] = null;
        }
        if ($to === StaffPaymentLinkStatus::Paid) {
            $updates['gateway_transaction_id'] = $transactionId;
            $updates['paid_at'] = now();
        }
        $link->update($updates);

        StaffPaymentLinkStatusEvent::query()->create([
            'staff_payment_link_id' => $link->id,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'source' => $source,
            'gateway_transaction_id' => $transactionId,
            'metadata' => array_filter($metadata, fn ($value) => $value !== null && $value !== ''),
            'occurred_at' => now(),
        ]);

        if ($to === StaffPaymentLinkStatus::Paid && $from !== StaffPaymentLinkStatus::Paid) {
            $user = User::query()->find($link->created_user_id);
            if ($user) {
                $amount = number_format((float) $link->amount, 2).' '.(string) $link->currency;
                $user->notify(new class($link, $amount) extends Notification implements \Illuminate\Contracts\Broadcasting\ShouldBroadcast {
                    public function __construct(private readonly StaffPaymentLink $link, private readonly string $amount) {}
                    public function via(object $notifiable): array { return ['database', 'broadcast']; }
                    public function toArray(object $notifiable): array
                    {
                        return ['title' => 'Payment received', 'description' => "Staff payment link {$this->link->order_id} was paid ({$this->amount}).", 'type' => 'staff_payment_link_paid', 'link' => '/staff/payment-links', 'useRouter' => true, 'data' => ['link_id' => (string) $this->link->id, 'order_id' => $this->link->order_id, 'amount' => $this->amount, 'transaction_id' => $this->link->gateway_transaction_id]];
                    }
                    public function toBroadcast(object $notifiable): BroadcastMessage { return new BroadcastMessage($this->toArray($notifiable)); }
                });
            }
        }

        return true;
    }

    public function recordActivity(StaffPaymentLink $link, string $event, string $source, array $metadata = []): void
    {
        StaffPaymentLinkStatusEvent::query()->create([
            'staff_payment_link_id' => $link->id,
            'from_status' => $link->status,
            'to_status' => $event,
            'source' => $source,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }
}
