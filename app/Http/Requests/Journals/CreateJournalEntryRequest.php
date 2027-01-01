<?php

namespace App\Http\Requests\Journals;

use Illuminate\Foundation\Http\FormRequest;

class CreateJournalEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('journals.create');
    }

    public function rules(): array
    {
        return [
            'copy' => ['nullable', 'integer'],
        ];
    }

    /** The entry whose lines pre-fill the form, if the user asked for a copy. */
    public function copyId(): ?int
    {
        return $this->filled('copy') ? $this->integer('copy') : null;
    }
}
