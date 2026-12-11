<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\User;
use App\Models\UserContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * CustomerService - Manages customer creation and profile management
 * 
 * Handles:
 * - Creating customer for guest checkout
 * - Creating customer for new user registration
 * - Updating customer profile after checkout
 * - Linking existing customer to user
 */
class CustomerService
{
    /**
     * Create a customer for guest checkout
     * 
     * Creates both User and Customer records atomically
     * Contact-only guests do not use booking details as login identifiers.
     * 
     * @param array $data Customer data
     * @return Customer The created customer with user relationship
     */
    public function createGuestCustomer(array $data, bool $bookingContactOnly = false): Customer
    {
        return DB::transaction(function () use ($data, $bookingContactOnly) {
            $data = $this->normalizeCheckoutData($data);
            $email = $data['customer_email'] ?? null;
            if ($email && ! $bookingContactOnly) {
                $this->lockCustomerEmail($email);
            }
            // CRITICAL FIX: Check if user with this email already exists FIRST
            // This prevents duplicate customer creation and links checkout bookings to the existing customer.
            $user = $email && ! $bookingContactOnly ? $this->findUserByEmail($email, true) : null;

            if ($user) {
                if (!$this->checkoutEmailIsVerified($email)) {
                    throw ValidationException::withMessages([
                        'email' => ['This email is linked to an existing customer. If the returning-customer option is available, use it to verify your details; otherwise contact our booking team.'],
                    ]);
                }

                if ($user->trashed() || !$user->is_active) {
                    throw ValidationException::withMessages([
                        'email' => ['This account is inactive. Please contact the business before booking with this email.'],
                    ]);
                }

                $savedCustomer = Customer::withTrashed()->where('user_id', $user->id)->first();
                $mergedCustomer = $this->customerForUser($user);
                if ($savedCustomer?->trashed() && ! $mergedCustomer) {
                    throw ValidationException::withMessages([
                        'email' => ['This customer profile is inactive. Please contact the business before booking with this email.'],
                    ]);
                }

                $user->update([
                    'first_name' => $data['first_name'] ?? $this->splitCustomerName($data['customer_name'])[0],
                    'last_name' => $data['last_name'] ?? $this->splitCustomerName($data['customer_name'])[1],
                ]);

                return $this->ensureCustomerForUser($user, $data)->load('user');
            }

            [$firstName, $lastName] = $this->splitCustomerName($data['customer_name']);

            $user = User::create([
                'first_name' => $data['first_name'] ?? $firstName,
                'last_name' => $data['last_name'] ?? $lastName,
                'email' => $bookingContactOnly ? null : $email,
                'phone' => $bookingContactOnly ? null : ($data['customer_phone'] ?? $data['phone'] ?? null),
                'password' => bcrypt(Str::random(16)), // Random password, guest won't login
                'is_guest' => true,
            ]);

            return $this->ensureCustomerForUser($user, $data)->load('user');
        });
    }

    /**
     * Create customer for registered user
     * 
     * @param User $user The authenticated user
     * @param array $data Customer profile data
     * @return Customer
     */
    public function createCustomerForUser(User $user, array $data): Customer
    {
        return DB::transaction(function () use ($user, $data) {
            return $this->ensureCustomerForUser($user, $this->normalizeCheckoutData($data))->load('user');
        });
    }

    /**
     * Update customer profile after checkout
     * 
     * Updates existing customer with new information
     * 
     * @param Customer $customer The customer to update
     * @param array $data New customer data
     * @return Customer
     */
    public function updateCustomerProfile(Customer $customer, array $data): Customer
    {
        return DB::transaction(function () use ($customer, $data) {
            if ($customer->user && (isset($data['first_name']) || isset($data['last_name']))) {
                $customer->user->update(array_filter([
                    'first_name' => $data['first_name'] ?? null,
                    'last_name' => $data['last_name'] ?? null,
                ], fn ($value) => $value !== null));
            }
            $customer->update([
                'nic' => $data['customer_identification'] ?? $customer->nic,
                'dob' => $data['dob'] ?? $customer->dob,
                'gender' => $data['gender'] ?? $customer->gender,
                'updated_user_id' => Auth::id(),
            ]);
            if (array_key_exists('customer_address', $data)) $this->syncDefaultAddress($customer, $data);

            return $customer->fresh();
        });
    }

    /**
     * Get or create customer from checkout data
     * 
     * If user is authenticated, uses their customer (or creates one)
     * If guest, creates new user + customer
     * 
     * @param array $data Checkout form data
     * @return Customer
     */
    public function getOrCreateCustomer(array $data, bool $allowUnverifiedExistingCustomer = false, ?Customer $sessionOwnedCustomer = null, bool $bookingContactOnly = false): Customer
    {
        $data = $this->normalizeCheckoutData($data);

        if (Auth::check()) {
            $user = Auth::user();

            if (! $bookingContactOnly && filled($data['customer_email'] ?? null)
                && strtolower(trim((string) $data['customer_email'])) !== strtolower(trim((string) $user->email))) {
                throw ValidationException::withMessages([
                    'email' => ['Use the email address on your signed-in account to complete this booking.'],
                ]);
            }

            $customer = $this->customerForUser($user);
            if ($customer) {
                return $this->updateCustomerProfile($customer, $data)->load('user');
            }

            return $this->createCustomerForUser($user, $data);
        }

        if ($bookingContactOnly) {
            if ($sessionOwnedCustomer?->user
                && strtolower(trim((string) $sessionOwnedCustomer->user->email)) === strtolower(trim((string) ($data['customer_email'] ?? '')))) {
                return $this->updateCustomerProfile($sessionOwnedCustomer, $data)->load('user');
            }

            if (! empty($data['customer_email']) && $this->checkoutEmailIsVerified($data['customer_email'])) {
                $customer = $this->getCustomerByEmail($data['customer_email']);
                if ($customer?->user && ! $customer->user->trashed() && $customer->user->is_active) {
                    $this->ensureCustomerContext($customer->user, $customer);
                    return $customer->load('user');
                }
            }

            return $this->createGuestCustomer($data, true);
        }

        if (!empty($data['customer_email'])) {
            $customer = $this->getCustomerByEmail($data['customer_email']);

            if ($customer) {
                if ($sessionOwnedCustomer
                    && (string) $sessionOwnedCustomer->id === (string) $customer->id
                    && (string) $sessionOwnedCustomer->user_id === (string) $customer->user_id) {
                    return $this->updateCustomerProfile($customer, $data)->load('user');
                }

                if (!$customer->user || $customer->user->trashed() || !$customer->user->is_active) {
                    throw ValidationException::withMessages([
                        'email' => ['This account is inactive. Please contact the business before booking with this email.'],
                    ]);
                }

                $this->ensureCustomerContext($customer->user, $customer);

                if (!$this->checkoutEmailIsVerified($data['customer_email'])) {
                    return $customer->load('user');
                }

                return $this->updateCustomerProfile($customer, $data)->load('user');
            }
        }

        return $this->createGuestCustomer($data);
    }

    /**
     * Get customer by email
     * 
     * Useful for finding existing customer for new bookings
     * 
     * @param string $email Customer email
     * @return Customer|null
     */
    public function getCustomerByEmail(string $email): ?Customer
    {
        $email = strtolower(trim($email));

        $customer = Customer::whereHas('user', function ($query) use ($email) {
            $query->whereRaw('LOWER(email) = ?', [$email]);
        })->with('user')->first();
        if ($customer) return $customer;

        $userId = User::query()->whereRaw('LOWER(email) = ?', [$email])->value('id');
        $customerId = $userId ? DB::table('customer_user_aliases')->where('user_id', $userId)->value('customer_id') : null;
        return $customerId ? Customer::query()->with('user')->find($customerId) : null;
    }

    /**
     * Link existing user to customer
     * 
     * @param User $user
     * @param Customer $customer
     * @return Customer
     */
    public function linkUserToCustomer(User $user, Customer $customer): Customer
    {
        $customer->update(['user_id' => $user->id]);
        return $customer->fresh();
    }

    /**
     * Get customer's booking count
     * 
     * @param Customer $customer
     * @return int
     */
    public function getBookingCount(Customer $customer): int
    {
        return $customer->bookings()->count();
    }

    /**
     * Get customer's total spent
     * 
     * @param Customer $customer
     * @return float
     */
    public function getTotalSpent(Customer $customer): float
    {
        return $customer->bookings()
            ->where('status', 'completed')
            ->sum('total_actual') ?? 0;
    }

    private function ensureCustomerForUser(User $user, array $data): Customer
    {
        $mergedCustomerId = DB::table('customer_user_aliases')->where('user_id', $user->id)->value('customer_id');
        if ($mergedCustomerId) {
            $customer = Customer::query()->findOrFail($mergedCustomerId);
            $this->ensureCustomerContext($user, $customer);
            return $customer->fresh('user');
        }

        $customer = Customer::withTrashed()->where('user_id', $user->id)->lockForUpdate()->first();

        if (!$customer) {
            $customer = new Customer([
                'user_id' => $user->id,
                'created_user_id' => Auth::id() ?? $user->id,
            ]);
        }

        if ($customer->trashed()) {
            $customer->restore();
        }

        $customer->fill([
            'nic' => $data['customer_identification'] ?? $customer->nic,
            'dob' => $data['dob'] ?? $customer->dob,
            'gender' => $data['gender'] ?? $customer->gender,
            'updated_user_id' => Auth::id() ?? $user->id,
        ]);

        if (isset($data['marketing_consent'])) {
            $customer->marketing_consent = (bool) $data['marketing_consent'];
            $customer->marketing_consent_date = $data['marketing_consent'] ? now() : null;
            $customer->marketing_consent_ip = $data['marketing_consent'] ? request()->ip() : null;
        }

        $customer->save();
        if (array_key_exists('customer_address', $data)) $this->syncDefaultAddress($customer, $data);
        $this->ensureCustomerContext($user, $customer);

        return $customer->fresh('user');
    }

    private function syncDefaultAddress(Customer $customer, array $data): void
    {
        $countryId = $data['country_id'] ?? null;
        if (! $countryId && ! empty($data['customer_country'])) {
            $countryId = \App\Models\Country::query()
                ->whereRaw('LOWER(name) = ?', [strtolower(trim((string) $data['customer_country']))])
                ->value('id');
        }
        $values = [
            'label' => 'Primary address', 'type' => 'other', 'address' => trim((string) ($data['customer_address'] ?? '')),
            'city' => $data['customer_city'] ?? null,
            'country_id' => $countryId,
            'country_name' => $data['customer_country'] ?? null,
            'is_default' => true,
        ];
        $address = $customer->addresses()->where('is_default', true)->first();
        if (! $values['address']) {
            $address?->delete();
            $customer->addresses()->orderBy('created_at')->first()?->update(['is_default' => true]);
            return;
        }
        $address ? $address->update($values) : $customer->addresses()->create($values);
    }

    public function customerForUser(User $user): ?Customer
    {
        $customer = Customer::query()->where('user_id', $user->id)->first();
        if ($customer) return $customer;

        $customerId = DB::table('customer_user_aliases')->where('user_id', $user->id)->value('customer_id');
        return $customerId ? Customer::query()->find($customerId) : null;
    }

    private function ensureCustomerContext(User $user, Customer $customer): void
    {
        $context = UserContext::withTrashed()->firstOrNew([
            'user_id' => $user->id,
            'context_type' => 'customer',
            'context_id' => $customer->id,
        ]);

        if ($context->trashed()) {
            $context->restore();
        }

        $context->fill([
            'is_active' => true,
            'created_user_id' => $context->created_user_id ?? (Auth::id() ?? $user->id),
            'updated_user_id' => Auth::id() ?? $user->id,
        ]);
        $context->save();
    }

    private function findUserByEmail(string $email, bool $lock = false): ?User
    {
        $email = strtolower(trim($email));

        $query = User::withTrashed()->whereRaw('LOWER(email) = ?', [$email]);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    private function lockCustomerEmail(string $email): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('SELECT pg_advisory_xact_lock(?)', [(string) sprintf('%u', crc32(strtolower(trim($email))))]);
    }

    private function normalizeCheckoutData(array $data): array
    {
        $email = $data['customer_email'] ?? $data['email'] ?? null;

        if ($email !== null) {
            $data['customer_email'] = strtolower(trim((string) $email));
            $data['email'] = $data['customer_email'];
        }

        $data['customer_name'] = trim((string) ($data['customer_name'] ?? trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''))));

        return $data;
    }

    private function checkoutEmailIsVerified(string $email): bool
    {
        return hash_equals(strtolower(trim((string) session('checkout_verified_email'))), strtolower(trim($email)))
            && now()->timestamp - (int) session('checkout_verified_email_at', 0) <= 1800;
    }

    private function splitCustomerName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [];

        return [
            $parts[0] ?? 'Customer',
            $parts[1] ?? '',
        ];
    }

    /**
     * Get customer with all relationships
     * 
     * @param string $customerId Customer UUID
     * @return Customer|null
     */
    public function getCustomerWithRelations(string $customerId): ?Customer
    {
        return Customer::with([
            'user',
            'country',
            'bookings' => function ($query) {
                $query->latest('created_at')->limit(10);
            }
        ])->find($customerId);
    }

    /**
     * Deactivate customer
     * 
     * @param Customer $customer
     * @return void
     */
    public function deactivateCustomer(Customer $customer): void
    {
        $customer->is_active = false;
        $customer->save();

        // Also deactivate user account
        if ($customer->user) {
            $customer->user->is_active = false;
            $customer->user->save();
        }
    }

    /**
     * Reactivate customer
     * 
     * @param Customer $customer
     * @return void
     */
    public function reactivateCustomer(Customer $customer): void
    {
        $customer->is_active = true;
        $customer->save();

        // Also reactivate user account
        if ($customer->user) {
            $customer->user->is_active = true;
            $customer->user->save();
        }
    }
}
