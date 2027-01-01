<?php

namespace App\Repositories\Eloquent;

use App\Models\Attachment;
use App\Repositories\Contracts\AttachmentRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class EloquentAttachmentRepository implements AttachmentRepositoryInterface
{
    public function forRecord(Model $record): Collection
    {
        return Attachment::query()
            ->with('uploader:id,name')
            ->where('tenant_id', $record->getAttribute('tenant_id'))
            ->where('attachable_type', $record::class)
            ->where('attachable_id', $record->getKey())
            ->orderBy('id')
            ->get();
    }

    public function create(array $attributes): Attachment
    {
        return Attachment::create($attributes);
    }

    public function delete(Attachment $attachment): void
    {
        $attachment->delete();
    }
}
