<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrackerCell extends Model
{
    protected $fillable = [
        'job_application_id',
        'tracker_column_id',
        'value',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function column(): BelongsTo
    {
        return $this->belongsTo(TrackerColumn::class, 'tracker_column_id');
    }
}
