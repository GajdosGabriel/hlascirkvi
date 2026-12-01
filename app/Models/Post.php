<?php

namespace App\Models;


use App\Enums\PostSection;
use App\Traits\HasRoute;
use App\Traits\HasImages;
use App\Traits\HasComments;
use Illuminate\Support\Str;
use App\Casts\VideoDuration;
use App\Traits\HasFavorites;
use App\Traits\HasFilter;
use App\Traits\HasCanal;
use App\Traits\HasDatetime;
use App\Traits\HasViews;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Post extends Model
{
    use HasFactory, Notifiable, SoftDeletes, HasViews, HasFavorites, HasComments, HasImages, HasCanal, HasRoute, HasFilter, HasDatetime;

    // $guarded a $fillable naraz nedávajú zmysel — Eloquent uprednostní
    // $fillable a $guarded ignoruje, takže tu len mätlo. Platí zoznam nižšie.
    protected $hidden = ['blocked', 'youtube_blocked', 'deleted_at'];

    protected $with = ['favorites', 'images', 'canal'];
    protected $appends = ['favoritesCount', 'isFavorited', 'thumbImage', 'isPublished'];

    protected $fillable = [
        'canal_id',
        'title',
        'body',
        'slug',
        'youtube_blocked',
        'youtube',
        'video_id',
        'count_view',
        'published_at',
        'section',
        'video_available',
        'video_duration',
        'youtube_published_at',
        'comments_synced_at',
        'summary',
        'summary_generated_at',
    ];

    protected $casts = [
        'video_available' => 'boolean',
        'video_duration' => VideoDuration::class,
        'title' => \App\Casts\StringLength255::class,
        'published_at' => 'datetime',
        'youtube_published_at' => 'datetime',
        'comments_synced_at' => 'datetime',
        'summary_generated_at' => 'datetime',
        'section' => \App\Enums\PostSection::class,
    ];


    protected static function boot()
    {
        parent::boot();

        static::addGlobalScope('youtube_blocked', function (Builder $builder) {
            $builder->whereYoutubeBlocked(0);
        });

        // Zmenený popis znamená neplatné zhrnutie. Vynulovaný čas vráti
        // príspevok do fronty príkazu posts:summarize.
        // Sekundy popri ISO trvaní — podľa nich sa delia krátke a dlhé videá.
        static::saving(function (Post $post) {
            if ($post->isDirty('video_duration')) {
                $post->video_seconds = VideoDuration::seconds($post->getAttributes()['video_duration'] ?? null);
            }
        });

        static::updating(function (Post $post) {
            if ($post->isDirty('body') && ! $post->isDirty('summary_generated_at')) {
                $post->summary = null;
                $post->summary_generated_at = null;
            }
        });
    }

    public function path()
    {
        return "/post/{$this->id}/{$this->slug}";
    }

    /** @return BelongsToMany<Seminar, $this> */
    public function seminars(): BelongsToMany
    {
        return $this->belongsToMany(Seminar::class);
    }


    /**
     * Osoby bezpečne priradené pri importe metadát článkov.
     *
     * @return BelongsToMany<Person, $this>
     */
    public function persons(): BelongsToMany
    {
        return $this->belongsToMany(Person::class)
            ->withPivot(['source', 'matched_text', 'confidence'])
            ->withTimestamps();
    }
    /**
     * Čitatelia, ktorí si príspevok uložili na neskôr.
     *
     * @return BelongsToMany<User, $this>
     */
    public function savedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'saved_posts')->withTimestamps();
    }

    public function setBodyAttribute($value)
    {
        $this->attributes['body'] = \App\Support\SafeHtml::clean(cleanBody((string) $value)) ?? '';
    }

    public function setTitleAttribute($value)
    {
        $this->attributes['title'] = cleanTitle(\Illuminate\Support\Str::ucfirst((string) $value));
        // Slug z očisteného titulku — hashtagy a podčiarkovníky z YouTube
        // importu (`Názov_Ivanka #ps#sr`) predtým ostávali v adrese.
        $this->attributes['slug']  = Str::slug($this->attributes['title']);
    }


    /**
     * Je príspevok vonku? Do 9/2026 sa to zisťovalo cez `hasUpdater`, teda
     * existenciou riadku v `post_updater` — a keďže atribút je v $appends,
     * bol to jeden exists() dopyt na každý príspevok vo výpise, kým si ho
     * volajúci neošetril cez withExists(). Teraz je to obyčajný stĺpec.
     */
    public function getIsPublishedAttribute(): bool
    {
        return $this->published_at !== null;
    }

    /** Zverejnené príspevky — tie, ktoré publisher vypustil z buffera. */
    public function scopePublished($query)
    {
        return $query->whereNotNull('published_at');
    }

    /** Verejné zoznamy skrývajú len potvrdené nedostupné videá. */
    public function scopeAvailable($query)
    {
        return $query->where(fn ($query) => $query
            ->whereNull('posts.video_available')
            ->orWhere('posts.video_available', true));
    }

    /** Príspevky čakajúce vo fronte. */
    public function scopeUnpublished($query)
    {
        return $query->whereNull('published_at');
    }

    /** Krátke videá (config buffer.shorts) — majú vlastný front aj pás na titulke. */
    public function scopeShortVideo($query)
    {
        return $query->whereBetween('posts.video_seconds', [1, (int) config('buffer.shorts.max_seconds')]);
    }

    /** Všetko ostatné vrátane článkov a videí s neznámym trvaním. */
    public function scopeNotShortVideo($query)
    {
        return $query->where(fn ($query) => $query
            ->whereNull('posts.video_seconds')
            ->orWhere('posts.video_seconds', '>', (int) config('buffer.shorts.max_seconds')));
    }

    /** Príspevky jedného výpisu — úvodná stránka, prenosy, konferencie. */
    public function scopeSection($query, PostSection $section)
    {
        return $query->where('section', $section);
    }
}
