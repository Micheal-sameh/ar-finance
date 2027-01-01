<?php

namespace App\Http\Requests\Attachments;

use App\Models\Attachment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class StoreAttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $record = $this->route('journal') ?? $this->route('bill') ?? $this->route('expense');

        return $this->user()->can('attach', $record);
    }

    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'extensions:jpg,jpeg,png,webp,heic,pdf',
                'mimes:jpg,jpeg,png,webp,heic,heif,pdf',
                'max:'.Attachment::MAX_KILOBYTES,
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'file.extensions' => 'Attach a JPG, PNG, WEBP, HEIC or PDF file.',
            'file.mimes' => 'Attach a JPG, PNG, WEBP, HEIC or PDF file.',
            'file.max' => 'The file must be 10 MB or smaller.',
            'file.uploaded' => 'The file could not be uploaded. It must be 10 MB or smaller.',
        ];
    }

    public function attachment(): UploadedFile
    {
        return $this->file('file');
    }
}
