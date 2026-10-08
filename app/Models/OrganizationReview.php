<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrganizationReview extends Model
{
    protected $fillable = [
        'organization_id',
        'reviewer_name',
        'rating',
        'comment',
        'status',
        'reviewed_by',
        'reviewed_at',
        'branch_id',
        'reply_text',
        'replied_at',
        'replied_by',
        'flag_reason',
        'flagged_at',
        'flagged_by',
    ];

    protected function casts(): array
    {
        return [
            'replied_at' => 'datetime',
            'flagged_at' => 'datetime',
            'rating' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function moduleCode(): string
    {
        return 'M06';
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function replier()
    {
        return $this->belongsTo(User::class, 'replied_by');
    }

    public function getStatusLabelAttribute(): string
    {
        return __('messages.org.review_statuses.' . $this->status . '.label');
    }

    public function getStatusColorAttribute(): string
    {
        return config("schoolfinder.org.review_statuses.{$this->status}.color", 'gray');
    }
}