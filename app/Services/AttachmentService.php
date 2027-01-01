<?php

namespace App\Services;

use App\Models\Attachment;
use App\Repositories\Contracts\AttachmentRepositoryInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AttachmentService
{
    public function __construct(private readonly AttachmentRepositoryInterface $attachments) {}

    /**
     * What a detail page needs to show the record's files.
     *
     * @return array{canManage: bool, files: list<array{id: int, name: string, size: int, opens_in_browser: bool, uploaded_by: ?string, created_at: ?string}>}
     */
    public function panel(Model $record): array
    {
        return [
            'canManage' => Gate::allows('attach', $record),
            'files' => $this->attachments->forRecord($record)
                ->map(fn (Attachment $attachment) => [
                    'id' => $attachment->id,
                    'name' => $attachment->original_name,
                    'size' => $attachment->size,
                    'opens_in_browser' => $attachment->opensInBrowser(),
                    'uploaded_by' => $attachment->uploader?->name,
                    'created_at' => $attachment->created_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
        ];
    }

    public function attach(Model $record, UploadedFile $file, ?int $uploadedBy): Attachment
    {
        $tenantId = $record->getAttribute('tenant_id');
        $path = $file->store("attachments/{$tenantId}", Attachment::DISK);

        if ($path === false) {
            throw new RuntimeException('The file could not be saved. Please try again.');
        }

        try {
            return $this->attachments->create([
                'tenant_id' => $tenantId,
                'attachable_type' => $record::class,
                'attachable_id' => $record->getKey(),
                'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), -200),
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
                'uploaded_by' => $uploadedBy,
            ]);
        } catch (Throwable $e) {
            Storage::disk(Attachment::DISK)->delete($path);

            throw $e;
        }
    }

    public function download(Attachment $attachment, bool $asDownload): StreamedResponse
    {
        $disk = Storage::disk(Attachment::DISK);

        if (! $disk->exists($attachment->path)) {
            throw new RuntimeException('This file is no longer available.');
        }

        return $disk->response(
            $attachment->path,
            $attachment->original_name,
            ['Content-Type' => $attachment->mime_type, 'Cache-Control' => 'private, no-store'],
            $asDownload || ! $attachment->opensInBrowser() ? 'attachment' : 'inline',
        );
    }

    public function delete(Attachment $attachment): void
    {
        $this->attachments->delete($attachment);

        Storage::disk(Attachment::DISK)->delete($attachment->path);
    }
}
