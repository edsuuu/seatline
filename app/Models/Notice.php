<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\NoticeKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property NoticeKind $kind
 * @property string $status
 * @property int $attempts
 * @property int $next_attempt_at
 * @property string|null $last_error
 * @property int|null $reservation_id
 * @property int|null $waitlist_entry_id
 * @property int|null $sent_at
 * @property-read Reservation|null $reservation
 * @property-read WaitlistEntry|null $waitlistEntry
 */
final class Notice extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /**
     * @return BelongsTo<WaitlistEntry, $this>
     */
    public function waitlistEntry(): BelongsTo
    {
        return $this->belongsTo(WaitlistEntry::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => NoticeKind::class];
    }
}
