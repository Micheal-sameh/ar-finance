<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A receipt photo or PDF kept as evidence for a journal entry, bill or
 * expense. The file itself sits on the private `local` disk and is only
 * ever served through AttachmentController.
 */
class Attachment extends Model
{
    use Auditable;
    use BelongsToTenant;

    public const DISK = 'local';

    public const MAX_KILOBYTES = 10240;

    protected $fillable = [
        'tenant_id',
        'attachable_type',
        'attachable_id',
        'path',
        'original_name',
        'mime_type',
        'size',
        'uploaded_by',
    ];

    protected $casts = [
        'size' => 'integer',
    ];

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * Whether a browser can safely display the file itself. Anything else
     * (HEIC) is only offered as a download.
     */
    public function opensInBrowser(): bool
    {
        return in_array($this->mime_type, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true);
    }
}
