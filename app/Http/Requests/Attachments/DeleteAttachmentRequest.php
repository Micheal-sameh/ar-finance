<?php

namespace App\Http\Requests\Attachments;

use Illuminate\Foundation\Http\FormRequest;

class DeleteAttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Resolved through the tenant scope, so a record in another service is missing.
        $record = $this->route('attachment')->attachable;

        abort_if($record === null, 404);

        return $this->user()->can('attach', $record);
    }

    public function rules(): array
    {
        return [];
    }
}
