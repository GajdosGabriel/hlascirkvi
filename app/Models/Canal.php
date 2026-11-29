<?php

namespace App\Models;

use App\Models\Prayer;
use Illuminate\Support\Str;
use App\Services\PhoneSanitizer;
use App\Traits\HasComments;
use App\Traits\HasFavorites;
use App\Traits\HasFilter;
use App\Traits\HasImages;
use App\Traits\Datetime;
use App\Traits\HasDatetime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Casts\Urlwww;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Canal extends Model
{
    use Notifiable, SoftDeletes, HasFactory, HasFavorites, HasImages, HasFilter, HasComments, HasDatetime;

    // Model sa do 9/2026 volal Organization a tabuľka `organizations` mu
    // ostala ešte dlho po premenovaní — model preto musel mať $table aj
    // vlastný getForeignKey(). Od migrácie
    // 2026_09_16_120000_rename_organizations_to_canals sedí všetko na
    // konvencii (canals, canal_id, canal_user), takže tu netreba nič.

    protected $guarded = ['id'];

    protected $attributes = ['identity_mode' => 'organization'];

    protected $casts = [
        'published' => 'datetime',
        'title' => \App\Casts\StringLength255::class,
        'url_www' => \App\Casts\Urlwww::class,
        'youtube_disabled_at' => 'datetime',
        'front_listed_at' => 'datetime',
        'denomination' => \App\Enums\Denomination::class,
        'identity_mode' => \App\Enums\CanalIdentityMode::class,
        'post_section' => \App\Enums\CanalSection::class,
        'import_day' => 'integer',
        'video_check_next_at' => 'datetime',
        'video_check_attempted_at' => 'datetime',
        'video_check_succeeded_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $canal) {
            if (! array_key_exists('published', $canal->getAttributes())) {
                $canal->published = now();
            }
        });
    }

    /**
     * Dni týždennej kontroly videí. So zdrojom sa číta kanál/playlist,
     * bez zdroja sa zachováva pôvodné hľadanie mena. Číslovanie Carbon::dayOfWeek.
     */
    public const IMPORT_DAYS = [
        0 => 'Nedeľa',
        1 => 'Pondelok',
        2 => 'Utorok',
        3 => 'Streda',
        4 => 'Štvrtok',
        5 => 'Piatok',
        6 => 'Sobota',
    ];

    /**
     * Smajlíky a emoji v názve kanála (CanalRequest ich odmieta). Rozsahy
     * pokrývajú emoji, symboly, dingbaty, vlajky a variačný selektor.
     */
    public const EMOJI_PATTERN = '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{1F1E6}-\x{1F1FF}\x{FE0F}\x{200D}]/u';

    /**
     * Voľný názov kanála: bez emoji a pri zhode s existujúcim kanálom
     * (vrátane zmazaných) s poradovým číslom — „Mária Mária (2)".
     * Porovnanie robí databáza, takže platí jej collation bez diakritiky
     * a veľkosti písmen, rovnako ako pravidlo unique v CanalRequest.
     */
    public static function uniqueTitle(string $title, ?int $ignoreId = null): string
    {
        $base = trim(preg_replace('/\s+/u', ' ', preg_replace(self::EMOJI_PATTERN, '', $title)));
        $base = mb_strlen($base) >= 2 ? $base : 'Kanál';

        $taken = fn (string $candidate) => static::withTrashed()
            ->where('title', $candidate)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();

        $candidate = $base;
        for ($n = 2; $taken($candidate); $n++) {
            $candidate = $base . ' (' . $n . ')';
        }

        return $candidate;
    }

    /**
     * Názov kanála pre administrátora. Kanál účtu bez mena sa volá podľa
     * maskovaného e-mailu („P•••8“), čo adminovi nič nepovie — dostane celú
     * adresu správcu. Len na zobrazenie: do `title` sa nikdy neukladá, ten
     * vidí verejnosť.
     */
    public function adminTitle(): string
    {
        $title = (string) $this->title;

        if (! str_contains($title, '•••')) {
            return $title;
        }

        // Bez poradového čísla, ktoré menovcom pridáva uniqueTitle().
        $base = mb_strtolower(preg_replace('/ \(\d+\)$/u', '', $title));

        $owner = $this->users->first(
            fn (User $user) => mb_strtolower(\App\Support\EmailMask::name($user->email)) === $base
        );

        return $owner?->email ?? $title;
    }

    protected $appends = ['favoritesCount', 'isFavorited', 'initialName', 'avatarUrl'];

    // favoritesCount aj isFavorited sú v $appends, takže sa počítajú pri každej
    // serializácii kanála. Bez načítanej väzby si každý kanál vypýtal vlastné
    // dva dopyty; takto ich Eloquent načíta pre celú dávku naraz.
    protected $with = ['favorites'];


    /**
     * Kanály predného zoznamu, abecedne. Poradie na karte v bočnom paneli
     * určuje záujem návštevníkov (App\Services\FrontList\FrontList).
     *
     * Zmazaný kanál odfiltruje SoftDeletes, skrytý (`published` IS NULL) táto
     * podmienka. Pôvodný surový dopyt nekontroloval ani jedno a zoznam takýto
     * kanál pokojne ponúkal ďalej.
     */
    public function scopeOnFrontList($query)
    {
        return $query->whereNotNull('front_listed_at')
            ->whereNotNull('published')
            ->orderBy('title');
    }

    /**
     * Kanály, ktoré admin nepozastavil (CanalSection::Paused). Na rozdiel od
     * `youtube_disabled_at`, ktoré zapína aj ruší import sám, pozastavenie
     * prepína len admin vo formulári kanála.
     */
    public function scopeNotPaused($query)
    {
        return $query->where('post_section', '<>', \App\Enums\CanalSection::Paused->value);
    }

    /** @return HasMany<Post, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    /**
     * Osoby, ktoré v kanáli pôsobia (kazatelia, kňazi, pravidelní hostia).
     *
     * @return BelongsToMany<Person, $this>
     */
    public function persons(): BelongsToMany
    {
        return $this->belongsToMany(Person::class)
            ->withPivot(['role', 'source', 'posts_count'])
            ->withTimestamps();
    }

    /** @return HasMany<Prayer, $this> */
    public function prayers(): HasMany
    {
        return $this->hasMany(Prayer::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /** @return HasOne<User, $this> */
    public function user(): HasOne
    {
        return $this->hasOne(User::class, 'canal_id');
    }

    /** @return BelongsTo<Village, $this> */
    public function village(): BelongsTo
    {
        return $this->belongsTo(Village::class);
    }

    /** @return HasMany<Seminar, $this> */
    public function seminars(): HasMany
    {
        return $this->hasMany(Seminar::class);
    }

    public function setTitleAttribute($value)
    {
        $this->attributes['title'] = \Illuminate\Support\Str::ucfirst((string) $value);
        $this->attributes['slug']  = Str::slug($value);
    }

    public function setPhoneAttribute($value)
    {
        $this->attributes['phone'] =  (new PhoneSanitizer($value))->getSanitized();

        $phone_numeric = filter_var($this->attributes['phone'], FILTER_SANITIZE_NUMBER_INT);
        $phone_numeric = str_replace(['+', '-'], '', $phone_numeric);

        $this->attributes['phone_numeric'] = $phone_numeric;
    }

    public function anonymizer()
    {
        return strtok($this->title, " ");
    }


    // Inicialy mena
    public function getAvatarUrlAttribute(): ?string
    {
        return $this->avatar
            ? \App\Support\MediaUrl::canalAvatar($this->id, $this->avatar)
            : null;
    }

    public function getInitialNameAttribute()
    {
        $acronym = '';
        foreach (explode(' ', $this->title) as $word) $acronym .= mb_substr($word, 0, 1, 'utf-8');
        return $acronym;
    }

    // Popis na vypísanie cez v-html: HTML z editora očistené, starý čistý
    // text escapovaný. Nie je v $appends — posiela sa len tam, kde sa kreslí.
    public function getDescriptionHtmlAttribute(): string
    {
        return \App\Support\SafeHtml::render($this->description);
    }
}
