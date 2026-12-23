<?php

namespace App\Modules\CreativeBrief\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreativeBriefRevision extends Model
{
    public $timestamps = false;

    protected $table = 'creative_brief_revisions';

    protected $fillable = [
        'creative_brief_id',
        'version',
        'changed_by',
        'change_summary',
        'snapshot',
        'clarification_notes',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'snapshot' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function brief(): BelongsTo
    {
        return $this->belongsTo(CreativeBrief::class, 'creative_brief_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
