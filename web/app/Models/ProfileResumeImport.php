<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfileResumeImport extends Model
{
    use HasUlids;

    protected $fillable = ['original_filename', 'mime', 'storage_path', 'extracted_text_hash', 'status', 'error'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
