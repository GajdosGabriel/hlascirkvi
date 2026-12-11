<?php

namespace App\Models;

use Carbon\Carbon;
use DateInterval;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Throwable;

class LiveBroadcast extends Model
{
    public const STATUS_LIVE = 'live';

    public const STATUS_UPCOMING = 'upcoming';

    public const STATUS_COMPLETED = 'completed';

    protected $fillable = [
        'canal_id',
        'video_id',
        'title',
        'status',
        'starts_at',
        'ended_at',
        'duration',
        'embeddable',
        'checked_at',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ended_at' => 'datetime',
        'checked_at' => 'datetime',
        'embeddable' => 'boolean',
    ];

    public function canal(): BelongsTo
    {
        return $this->belongsTo(Canal::class)->without('favorites');
    }

    public function startsAtLocal(): ?Carbon
    {
        return $this->starts_at?->copy()->timezone(config('app.timezone'));
    }

    /**
     * Čitateľný čas pre plánovaný prenos (napr. „Dnes o 18:00“, „Zajtra o 09:30“, „Ne 13. 12. o 10:00“).
     */
    public function formattedSchedule(): ?string
    {
        $at = $this->startsAtLocal();
        if (! $at) {
            return null;
        }

        $now = now()->timezone(config('app.timezone'));
        $time = $at->format('H:i');

        if ($at->isSameDay($now)) {
            return 'Dnes o ' . $time;
        }

        if ($at->isSameDay($now->copy()->addDay())) {
            return 'Zajtra o ' . $time;
        }

        $days = ['Ne', 'Po', 'Ut', 'St', 'Št', 'Pi', 'So'];

        return $days[$at->dayOfWeek] . ' ' . $at->format('j. n.') . ' o ' . $time;
    }

    /**
     * Čitateľný dátum pre odvysielaný záznam (napr. „Dnes o 09:00“, „Včera“, „6. 12. 2026“).
     */
    public function formattedBroadcastDate(): ?string
    {
        $at = $this->startsAtLocal();
        if (! $at) {
            return null;
        }

        $now = now()->timezone(config('app.timezone'));

        if ($at->isSameDay($now)) {
            return 'Dnes o ' . $at->format('H:i');
        }

        if ($at->isSameDay($now->copy()->subDay())) {
            return 'Včera o ' . $at->format('H:i');
        }

        return $at->format('j. n. Y');
    }

    /**
     * Trvanie z ISO 8601 (napr. PT1H12M22S → „1 h 12 min“, PT45M10S → „45 min“).
     */
    public function formattedDuration(): ?string
    {
        if (! $this->duration || $this->duration === 'P0D') {
            return null;
        }

        try {
            $interval = new DateInterval($this->duration);
        } catch (Throwable) {
            return null;
        }

        $hours = $interval->h + ($interval->d * 24);
        $minutes = $interval->i;

        if ($hours > 0) {
            return $minutes > 0 ? "{$hours} h {$minutes} min" : "{$hours} h";
        }

        if ($minutes > 0) {
            return "{$minutes} min";
        }

        return $interval->s > 0 ? "{$interval->s} s" : null;
    }
}
