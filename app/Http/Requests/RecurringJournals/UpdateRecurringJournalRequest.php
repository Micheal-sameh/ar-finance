<?php

namespace App\Http\Requests\RecurringJournals;

use App\Models\RecurringJournal;
use App\Services\RecurringJournalService;
use Illuminate\Validation\Validator;

class UpdateRecurringJournalRequest extends StoreRecurringJournalRequest
{
    public function rules(): array
    {
        $rules = parent::rules();

        // An untouched date may be old: a template stuck on an error must stay editable.
        if ($this->input('next_due_date') === $this->template()->next_due_date->toDateString()) {
            $rules['next_due_date'] = ['required', 'date_format:Y-m-d'];

            if ($this->input('end_date') === $this->template()->end_date?->toDateString()) {
                $rules['end_date'] = ['nullable', 'date_format:Y-m-d'];
            }
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        parent::withValidator($validator);

        $validator->after(function (Validator $validator) {
            $date = $this->input('next_due_date');

            if (! $validator->errors()->has('next_due_date') && app(RecurringJournalService::class)->wasPosted($this->template(), $date)) {
                $validator->errors()->add('next_due_date', 'An entry was already posted for this date. Choose a later one.');
            }
        });
    }

    private function template(): RecurringJournal
    {
        return $this->route('recurringJournal');
    }
}
