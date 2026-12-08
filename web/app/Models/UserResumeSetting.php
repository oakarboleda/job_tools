<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserResumeSetting extends Model
{
    protected $fillable = [
        'user_id',
        'spreadsheet_id',
        'spreadsheet_name',
        'template_doc_id',
        'template_doc_name',
        'default_output_folder_id',
        'default_output_folder_name',
        'source_folder_id',
        'source_folder_name',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isComplete(): bool
    {
        return filled($this->spreadsheet_id)
            && filled($this->template_doc_id)
            && filled($this->default_output_folder_id);
    }
}
