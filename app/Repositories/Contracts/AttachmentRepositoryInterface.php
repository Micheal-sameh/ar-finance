<?php

namespace App\Repositories\Contracts;

use App\Models\Attachment;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

interface AttachmentRepositoryInterface
{
    /**
     * @return Collection<int, Attachment>
     */
    public function forRecord(Model $record): Collection;

    public function create(array $attributes): Attachment;

    public function delete(Attachment $attachment): void;
}
