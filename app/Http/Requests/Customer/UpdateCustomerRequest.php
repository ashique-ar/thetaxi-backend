<?php
// app/Http/Requests/Customer/UpdateCustomerRequest.php
namespace App\Http\Requests\Customer;

use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateCustomerRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge([
                'email' => strtolower(trim((string) $this->input('email'))),
            ]);
        }
    }

    public function rules()
    {
        $customerId = $this->route('customer')->id;

        return [
            'first_name' => 'sometimes|nullable|string|max:255',
            'last_name' => 'sometimes|nullable|string|max:255',
            'email' => [
                'sometimes',
                'nullable',
                'email',
                'max:255',
                function ($attribute, $value, $fail) use ($customerId) {
                    $exists = Customer::where('id', '!=', $customerId)
                        ->whereHas('user', fn ($query) => $query->whereRaw('LOWER(email) = ?', [strtolower(trim($value))]))
                        ->exists();

                    if ($exists) {
                        $fail('This email is already registered as a customer.');
                    }
                },
            ],
            'phone' => 'sometimes|nullable|string|max:20',
            'profile_image' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'wedding_date' => 'sometimes|nullable|date',
            'type' => 'sometimes|nullable|string|max:50',
            'sub_type' => 'sometimes|nullable|string|max:50',
            'category' => 'sometimes|nullable|string|max:50',
            'code' => ['sometimes', 'nullable', 'string', 'max:100', "unique:customers,code,{$customerId}"],
            'nic' => ['sometimes', 'nullable', 'string', 'max:100'],
            'passport_number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'license_no' => ['sometimes', 'nullable', 'string', 'max:100'],
            'license_expiry' => ['sometimes', 'nullable', 'date'],
            'license_type' => ['sometimes', 'nullable', 'string', 'max:100'],
            'gender' => ['sometimes', 'nullable', 'string', 'max:100'],
            'dob' => ['sometimes', 'nullable', 'date'],
            'addresses' => ['sometimes', 'array', 'max:50'],
            'addresses.*.id' => ['nullable', 'uuid'],
            'addresses.*.label' => ['nullable', 'string', 'max:100'],
            'addresses.*.type' => ['required', 'in:home,office,billing,other'],
            'addresses.*.address' => ['required', 'string', 'max:2000'],
            'addresses.*.city' => ['nullable', 'string', 'max:255'],
            'addresses.*.state_id' => ['nullable', 'exists:states,id'],
            'addresses.*.country_id' => ['nullable', 'exists:countries,id'],
            'addresses.*.state_name' => ['nullable', 'string', 'max:255'],
            'addresses.*.country_name' => ['nullable', 'string', 'max:255'],
            'addresses.*.postal_code' => ['nullable', 'string', 'max:20'],
            'addresses.*.latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'addresses.*.longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'addresses.*.is_default' => ['nullable', 'boolean'],
            'default_payment_arrangement' => ['sometimes', 'nullable', 'in:cash_to_driver,online,advance_then_balance,deposit_then_balance,pay_at_end,account_credit,bank_transfer,card,complimentary'],
            'payment_methods' => ['sometimes', 'nullable', 'array'],
            'payment_methods.*.id' => ['nullable', 'uuid'],
            'payment_methods.*.method_type' => ['required_with:payment_methods', 'string', 'in:cash,bank_transfer,cheque,card,wallet,online,other'],
            'payment_methods.*.label' => ['nullable', 'string', 'max:120'],
            'payment_methods.*.account_holder_name' => ['nullable', 'string', 'max:255'],
            'payment_methods.*.bank_name' => ['nullable', 'string', 'max:255'],
            'payment_methods.*.bank_branch' => ['nullable', 'string', 'max:255'],
            'payment_methods.*.account_number' => ['nullable', 'string', 'max:100'],
            'payment_methods.*.routing_number' => ['nullable', 'string', 'max:100'],
            'payment_methods.*.is_default' => ['nullable', 'boolean'],
            'payment_methods.*.is_active' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $customer = $this->route('customer');
            if (! $customer instanceof Customer) {
                return;
            }

            $customer->loadMissing('user');
            $email = $this->has('email') ? $this->input('email') : $customer->user?->email;
            $phone = $this->has('phone') ? $this->input('phone') : $customer->user?->phone;

            if (! filled($email) && ! filled($phone)) {
                $validator->errors()->add('email', 'Enter an email address or phone number.');
            }
        });
    }
}
