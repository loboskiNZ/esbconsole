<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreGuestListEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isDirector() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'guest_name' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:255'],
            'quantity' => ['required_without:additional_guests', 'prohibits:additional_guests', 'integer', 'min:1', 'max:20'],
            'additional_guests' => ['required_without:quantity', 'prohibits:quantity', 'integer', 'min:0', 'max:19'],
            'category' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'guest_name.required' => 'Enter the guest name.',
            'email.email' => 'Enter a valid email address.',
            'quantity.required_without' => 'Enter the number of admissions.',
            'quantity.integer' => 'Admissions must be a whole number.',
            'quantity.min' => 'Allocate at least one admission.',
            'quantity.max' => 'A guest party cannot exceed 20 admissions.',
            'quantity.prohibits' => 'Send either additional guests or a total quantity, not both.',
            'additional_guests.required_without' => 'Enter how many additional guests are included.',
            'additional_guests.integer' => 'Additional guests must be a whole number.',
            'additional_guests.min' => 'Additional guests cannot be negative.',
            'additional_guests.max' => 'A guest can include at most 19 additional admissions.',
            'additional_guests.prohibits' => 'Send either additional guests or a total quantity, not both.',
        ];
    }

    /**
     * Quantity is the named guest plus any additional admissions.
     *
     * @return array{guest_name: string, email: ?string, quantity: int, category: ?string, notes: ?string}
     */
    public function validatedPayload(): array
    {
        $validated = $this->validated();
        $email = isset($validated['email']) ? strtolower(trim((string) $validated['email'])) : null;

        return [
            'guest_name' => trim((string) $validated['guest_name']),
            'email' => $email === '' ? null : $email,
            'quantity' => array_key_exists('additional_guests', $validated)
                ? ((int) $validated['additional_guests']) + 1
                : (int) $validated['quantity'],
            'category' => isset($validated['category']) && trim((string) $validated['category']) !== ''
                ? trim((string) $validated['category'])
                : null,
            'notes' => isset($validated['notes']) && trim((string) $validated['notes']) !== ''
                ? trim((string) $validated['notes'])
                : null,
        ];
    }
}
