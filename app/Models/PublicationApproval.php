<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PublicationApproval extends Model
{
    protected $fillable = [
        'publication_id', 'action', 'from_status', 'to_status', 'note', 'acted_by', 'acted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['acted_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Publication, $this>
     */
    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acted_by');
    }
}
