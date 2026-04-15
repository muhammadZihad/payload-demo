<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PayInvoiceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'payment_channel' => ['required', Rule::in(['card', 'bank_account'])],
            'account_holder_name' => ['required', 'string', 'max:255'],
            'payer_email' => ['nullable', 'email', 'max:255'],
            // pl_transaction_id is returned by Payload.js for both card and ACH (bank_account) channels.
            'pl_transaction_id' => ['nullable', 'string', 'max:255'],
            'billing_postal_code' => ['nullable', 'string', 'max:20'],
            'card_number' => ['nullable', 'string', 'max:25'],
            'card_expiry' => ['nullable', 'regex:/^(0[1-9]|1[0-2])\/(\d{2}|\d{4})$/'],
            'card_cvc' => ['nullable', 'digits_between:3,4'],
            // Plaid fields commented out — ACH now uses Payload.js secure fields (pl_transaction_id).
            // To re-enable Plaid: uncomment these rules and restore the Plaid integration.
            // 'plaid_public_token' => ['required_if:payment_channel,bank_account', 'nullable', 'string', 'max:255'],
            // 'plaid_account_id' => ['required_if:payment_channel,bank_account', 'nullable', 'string', 'max:255'],
            // 'plaid_account_name' => ['nullable', 'string', 'max:255'],
            // 'plaid_account_mask' => ['nullable', 'string', 'max:10'],
            // 'plaid_institution_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $channel = $this->string('payment_channel')->toString();

            // For card payments without a Payload.js transaction id, validate raw card fields.
            if ($channel === 'card' && blank($this->input('pl_transaction_id'))) {
                foreach (['billing_postal_code', 'card_number', 'card_expiry', 'card_cvc'] as $field) {
                    if (blank($this->input($field))) {
                        $validator->errors()->add($field, 'This field is required when submitting a raw card payment.');
                    }
                }

                $normalizedCardNumber = preg_replace('/\D+/', '', (string) $this->input('card_number'));

                if (! is_string($normalizedCardNumber) || strlen($normalizedCardNumber) < 12 || strlen($normalizedCardNumber) > 19) {
                    $validator->errors()->add('card_number', 'Enter a valid card number.');
                }
            }

            // For ACH (bank_account) payments, a pl_transaction_id from Payload.js is required.
            if ($channel === 'bank_account' && blank($this->input('pl_transaction_id'))) {
                $validator->errors()->add('pl_transaction_id', 'Bank account payment requires a valid Payload transaction reference. Please use the secure ACH form.');
            }
        });
    }

    protected function prepareForValidation(): void
    {
        $cardExpiry = trim((string) $this->input('card_expiry'));

        if (preg_match('/^(0[1-9]|1[0-2])\/(\d{4})$/', $cardExpiry, $matches) === 1) {
            $cardExpiry = $matches[1].'/'.substr($matches[2], -2);
        }

        $this->merge([
            'card_number' => preg_replace('/\s+/', '', (string) $this->input('card_number')),
            'card_expiry' => $cardExpiry,
            'card_cvc' => preg_replace('/\D+/', '', (string) $this->input('card_cvc')),
            'account_holder_name' => trim((string) $this->input('account_holder_name')),
            'payer_email' => trim((string) $this->input('payer_email')),
            'pl_transaction_id' => trim((string) $this->input('pl_transaction_id')),
            'billing_postal_code' => trim((string) $this->input('billing_postal_code')),
            // Plaid field trimming commented out:
            // 'plaid_public_token' => trim((string) $this->input('plaid_public_token')),
            // 'plaid_account_id' => trim((string) $this->input('plaid_account_id')),
            // 'plaid_account_name' => trim((string) $this->input('plaid_account_name')),
            // 'plaid_account_mask' => trim((string) $this->input('plaid_account_mask')),
            // 'plaid_institution_name' => trim((string) $this->input('plaid_institution_name')),
        ]);
    }
}
