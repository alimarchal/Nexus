<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One file a checklist document has had: which file, who uploaded it and when (issue #342). */
class CustomerDocumentVersion extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'uploaded_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(CustomerDocument::class, 'customer_document_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** "Uploaded by Ali Raza on 22-12-2026 10:15"; a file from before versions were kept has neither. */
    public function uploadedLine(): string
    {
        if ($this->uploaded_at === null) {
            return 'Upload date and user not recorded';
        }

        return 'Uploaded by '.($this->uploader?->name ?? 'a deleted user').' on '.$this->uploaded_at->bank()->format('d-m-Y H:i');
    }
}
