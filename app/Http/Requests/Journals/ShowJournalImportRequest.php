<?php

namespace App\Http\Requests\Journals;

use Illuminate\Foundation\Http\FormRequest;

class ShowJournalImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('journals.create');
    }

    public function rules(): array
    {
        return [];
    }
}
