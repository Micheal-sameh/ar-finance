<?php

namespace App\Http\Requests\Tenants;

use App\DTOs\ReceiptBookData;
use Illuminate\Foundation\Http\FormRequest;

class UpdateReceiptBookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('tenants.manage');
    }

    /**
     * Number rules only — uniqueness and overlap are checked by the service
     * under a lock.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'book_number' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'serial_from' => ['required', 'integer', 'min:0'],
            'serial_to' => ['required', 'integer', 'gte:serial_from'],
        ];
    }

    public function toDto(): ReceiptBookData
    {
        return new ReceiptBookData(
            bookNumber: (int) $this->validated('book_number'),
            serialFrom: (int) $this->validated('serial_from'),
            serialTo: (int) $this->validated('serial_to'),
        );
    }
}
