<?php

namespace App\Services\Persons;

use App\Models\AiUsage;
use App\Models\Person;
use App\Models\Post;
use App\Models\Setting;
use App\Services\PostSummarizer;
use App\Support\OpenAiChat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Kto vo videu vystupuje.
 *
 * 1. Pravidlá (zadarmo): meno známej osoby v názve alebo popise, aj
 *    skloňované („Pastirčáka"), v poradí „Priezvisko Meno" a v iných
 *    podobách mena (person_aliases).
 * 2. Časové značky v popise („01:11 - Meno Priezvisko - svedectvo"): aj
 *    neznámy rečník sa založí ako neoverená osoba.
 * 3. Osobný kanál: video bez mena dostane osobu, ktorej kanál patrí.
 * 4. AI (len keď je zapnutá a nie je vyčerpaný mesačný limit), ak sa nenašiel
 *    nikto alebo len mená v popise (moderátor, a hosť ostane neznámy): z názvu
 *    a popisu vyberie mená rečníkov; neznáma osoba sa založí ako neoverená.
 *
 * Príspevok sa po spracovaní označí persons_checked_at, aby sa neskúšal znova.
 */
class PersonDetector
{
    public const FEATURE = 'person_detect';

    public const SETTING_ENABLED = 'ai_persons.enabled';

    public const CONFIDENCE = ['title' => 90, 'ai' => 75, 'description' => 70, 'canal' => 60];

    /**
     * Pádové a privlastňovacie koncovky za koreňom priezviska. Ľubovoľné
     * písmená nestačia: „Huda" by sa našiel v „Hudák" a „Mikula" v „Mikuláš".
     */
    protected const ENDING = '(?:ov(?:a|e|i|o|u|y|ej|ou|om|ym|ho|mu|ych|ymi|ci|cov|ia)?|[eiy]ho|[eiy]mu|ym|im|om|em|ej|ou|ych|ymi|ci|cov|com|ia|iu|iem|a|e|i|o|u|y)?';

    /**
     * Krstné mená, ktorým v páde vypadne samohláska („Peter" – „Petra",
     * „Pavol" – „Pavlom"): holý koreň mena ich nenájde.
     */
    protected const SHORTENED = ['peter' => 'petr', 'pavol' => 'pavl', 'pavel' => 'pavl', 'marek' => 'mark',
        'karel' => 'karl', 'alexander' => 'alexandr', 'silvester' => 'silvestr'];

    /**
     * Bežné slovenské a české domácke tvary krstných mien (ASCII bez diakritiky).
     * Pri hľadaní existujúcej osoby zabránia založeniu duplicity (napr. „Maroš Čaučík"
     * pri známom „Marián Čaučík").
     */
    protected const NICKNAMES = [
        'maros' => 'marian',
        'miro' => 'miroslav', 'mirko' => 'miroslav',
        'jozo' => 'jozef', 'jozko' => 'jozef', 'pepa' => 'jozef',
        'fero' => 'frantisek', 'ferko' => 'frantisek', 'franta' => 'frantisek',
        'laco' => 'ladislav', 'lacko' => 'ladislav',
        'palo' => 'pavol', 'palko' => 'pavol',
        'jano' => 'jan', 'janko' => 'jan', 'honza' => 'jan',
        'peto' => 'peter', 'petko' => 'peter',
        'mato' => 'martin', 'matko' => 'martin',
        'dano' => 'daniel', 'danko' => 'daniel',
        'stano' => 'stanislav', 'stanko' => 'stanislav',
        'stevo' => 'stefan', 'stefko' => 'stefan',
        'miso' => 'michal', 'misko' => 'michal',
        'samo' => 'samuel', 'samko' => 'samuel',
        'vlado' => 'vladimir', 'vladko' => 'vladimir',
        'brano' => 'branislav',
        'rasto' => 'rastislav',
        'slavo' => 'slavomir',
        'kubo' => 'jakub', 'kubko' => 'jakub',
        'tomo' => 'tomas', 'tomko' => 'tomas',
        'katka' => 'katarina',
        'zuzka' => 'zuzana',
        'majka' => 'maria',
        'evka' => 'eva',
        'janka' => 'jana',
        'ivka' => 'ivana', 'ivanka' => 'ivana',
        'andrejka' => 'andrea',
        'ruzenka' => 'ruzena',
        'betka' => 'alzbeta',
        'veronka' => 'veronika', 'verca' => 'veronika',
        'lucka' => 'lucia',
        'peta' => 'petra',
    ];

    /**
     * Koncovky priezviska po skrátenom tvare mena — len mužské, aby sa
     * „Petra Nováková" nepripísala Petrovi Novákovi.
     */
    protected const MALE_ENDING = '(?:a|e|u|ovi|om|ho|mu|ym|im|em)?';

    /** Riadok popisu s autorom piesne alebo členom štábu („Pieseň: …"). */
    protected const CREDIT_LINE = '~^\W*(?:pieseň|píseň|skladba|hudba|aranžmán\w*|kamera|strih|střih|zvuk|réžia|režie|grafika|foto|technická (?:podpora|spolupráca))\b[^:]{0,30}:~iu';

    /**
     * Riadok popisu, ktorý menuje rečníka tohto videa („Káže: …", „rečník: …").
     * Platí, aj keď sa opakuje pod ďalšími videami — kazateľ slúži často.
     * Dlhší riadok je skôr pätička s medailónom, preto má strop.
     */
    protected const SPEAKER_LINE = '~^\W*(?:káže|kázal[a]?|kázeň|kázání|kazateľ|kazatel|rečník|řečník|hosť|host|hostia|hosté|slúži|slouží)\s*:~iu';

    protected const SPEAKER_LINE_MAX = 120;

    /** Slovo, ktorým časová značka označuje vystúpenie rečníka. */
    protected const SPEECH = '(?:svedectvo|svědectví|kázanie|kázání)';

    /** „Meno Priezvisko" — práve dve slová s veľkým začiatočným písmenom. */
    protected const FULL_NAME = '\p{Lu}[\p{Ll}\'’]+(?:-\p{Lu}\p{Ll}+)?\s+\p{Lu}[\p{Ll}\'’]+(?:-\p{Lu}\p{Ll}+)?';

    /** @var array<int, array{id: int, patterns: array<int, string>}>|null */
    protected ?array $matchers = null;

    /** @var array<string, array<int, int>> koreň priezviska → indexy vzorov */
    protected array $index = [];

    public function __construct(protected PostSummarizer $summarizer) {}

    public function aiEnabled(): bool
    {
        return (bool) Setting::get(self::SETTING_ENABLED, false);
    }

    /**
     * Rozpozná osoby a zapíše väzby. Vráti zdroj každej novej väzby podľa
     * person_id. Príspevok, ktorý už osobu má, sa len označí.
     *
     * @return array<int, string>
     */
    public function detect(Post $post, bool $allowAi = true, bool $allowCanal = true, bool $allowDescription = true): array
    {
        $found = [];

        if (! DB::table('person_post')->where('post_id', $post->id)->exists()) {
            $title = $this->fold((string) $post->title);
            $description = $allowDescription ? $this->description($post) : '';

            foreach ($this->match($title) as $id) {
                $found[$id] = 'title';
            }
            // „O. Kodet", „vladykom P. Rusnákom", „Pasho Zsolnai": v názve
            // býva len priezvisko s oslovením alebo s prezývkou.
            if ($found === []) {
                foreach ($this->matchSurname($title) as $id) {
                    $found[$id] = 'title';
                }
            }
            foreach ($this->match($description) as $id) {
                $found[$id] ??= 'description';
            }

            foreach ($this->timestampSpeakers($description, array_keys($found)) as $id) {
                $found[$id] ??= 'description';
            }

            if ($found === [] && $allowCanal && ($own = $this->canalPerson($post)) !== null) {
                $found[$own] = 'canal';
            }

            // Prázdny zoznam, alebo samé zhody z popisu.
            if (array_diff($found, ['description']) === [] && $allowAi && $this->canUseAi()) {
                foreach ($this->askAi($post, $title, $description, array_keys($found)) as $id) {
                    $found[$id] ??= 'ai';
                }
            }

            $this->store($post, $found);
        }

        DB::table('posts')->where('id', $post->id)->update(['persons_checked_at' => now()]);

        return $found;
    }

    /**
     * Doplní rečníkov z časových značiek aj príspevku, ktorý už osobu má.
     * Vráti ID novo priradených osôb.
     *
     * @return array<int, int>
     */
    public function addTimestampSpeakers(Post $post): array
    {
        $linked = DB::table('person_post')->where('post_id', $post->id)->pluck('person_id')->all();
        $new = array_values(array_diff($this->timestampSpeakers($this->description($post), $linked), $linked));
        $this->store($post, array_fill_keys($new, 'description'));

        return $new;
    }

    /**
     * Doplní známe osoby z riadkov „Káže: …" aj príspevku, ktorý už bol
     * skontrolovaný. Neznáme meno sa nezakladá. Vráti ID nových väzieb.
     *
     * @return array<int, int>
     */
    public function addLabeledSpeakers(Post $post): array
    {
        $lines = array_filter(explode("\n", $this->description($post)), fn ($line) => $this->isSpeakerLine($line));
        if ($lines === []) {
            return [];
        }

        $linked = DB::table('person_post')->where('post_id', $post->id)->pluck('person_id')->all();
        $new = array_values(array_diff($this->match(implode("\n", $lines)), $linked));
        $this->store($post, array_fill_keys($new, 'description'));

        return $new;
    }

    protected function isSpeakerLine(string $line): bool
    {
        return mb_strlen($line) <= self::SPEAKER_LINE_MAX && preg_match(self::SPEAKER_LINE, $line) === 1;
    }

    /**
     * Rečníci z riadkov „01:11 - Meno Priezvisko - svedectvo" a
     * „01:11 - Svedectvo: Meno Priezvisko". Neznáme meno sa založí, len ak
     * je jedno z oboch slov krstné meno. Poradie ostáva ako v popise — pri
     * cudzích menách („Caryl Andrew") sa z neho nedá spoľahlivo určiť.
     *
     * @param  array<int, int>  $found  už priradené osoby
     * @return array<int, int>
     */
    protected function timestampSpeakers(string $description, array $found): array
    {
        $ids = [];
        foreach (explode("\n", $description) as $line) {
            // Na jednom riadku býva aj viac značiek za sebou.
            $parts = preg_split('~(?<!\d)(?:\d{1,2}:)?\d{1,3}:\d{2}(?!\d)~', $line);
            foreach (array_slice($parts, 1) as $part) {
                $part = preg_replace('~^[\s\-–—|]+|[\s\-–—|.,;]+$~u', '', $part);
                if (! preg_match('~^('.self::FULL_NAME.')\s*[-–—]\s*(?i:'.self::SPEECH.')$~u', $part, $m)
                    && ! preg_match('~^(?i:'.self::SPEECH.')[^-–—:]{0,40}[-–—:]\s*('.self::FULL_NAME.')$~u', $part, $m)) {
                    continue;
                }

                $name = preg_replace('/\s+/u', ' ', $m[1]);
                $id = $this->find($name);
                if ($id === null) {
                    $known = array_intersect_key(array_flip(explode(' ', $this->normalize($name))), $this->firstNames());
                    if ($known === [] || $this->resembles($name, [...$found, ...$ids])) {
                        continue;
                    }
                    $id = $this->create($name);
                }
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * Meno je zrejme len iná podoba už priradenej osoby: preklep („Bakóci")
     * alebo domáce meno s rovnakým priezviskom („Julo Slovák").
     *
     * @param  array<int, int>  $ids
     */
    protected function resembles(string $name, array $ids): bool
    {
        $name = $this->normalize($name);
        $words = explode(' ', $name);

        foreach (DB::table('persons')->whereIn('id', $ids)->pluck('normalized_name') as $other) {
            $otherWords = explode(' ', (string) $other);
            if (levenshtein($name, (string) $other) <= 1
                || (end($words) === end($otherWords) && substr($words[0], 0, 2) === substr($otherWords[0], 0, 2))) {
                return true;
            }
        }

        return false;
    }

    /** Osoby, ktorých meno sa v texte nachádza. @return array<int, int> */
    public function match(string $text): array
    {
        $haystack = ' '.$this->normalize($text).' ';
        if (trim($haystack) === '') {
            return [];
        }

        // Kandidáti podľa koreňa slov v texte — overiť všetky vzory pri
        // každom príspevku by pri tisícoch osôb trvalo príliš dlho.
        $matchers = $this->matchers();
        $candidates = [];
        foreach (array_unique(preg_split('~\W+~u', $haystack, -1, PREG_SPLIT_NO_EMPTY)) as $word) {
            for ($cut = 0; $cut <= 4 && mb_strlen($word) - $cut >= 3; $cut++) {
                foreach ($this->index[$cut ? mb_substr($word, 0, -$cut) : $word] ?? [] as $i) {
                    $candidates[$i] = true;
                }
            }
        }

        $ids = [];
        foreach (array_keys($candidates) as $i) {
            $matcher = $matchers[$i];
            foreach ($matcher['patterns'] as $pattern) {
                if (preg_match($pattern, $haystack)) {
                    $ids[$matcher['id']] = $matcher['id'];
                    break;
                }
            }
        }

        return array_values($ids);
    }

    /**
     * Samotné priezvisko v názve: za oslovením („o.", „vladykom", „pastor")
     * alebo za slovom s veľkým začiatočným písmenom (prezývka, skrátené
     * meno). Platí len pre priezviská, ktoré má jediná osoba a ktoré nie sú
     * zároveň krstným menom ani bežným slovom.
     *
     * @return array<int, int>
     */
    public function matchSurname(string $title): array
    {
        $surnames = $this->surnames();
        if ($surnames === []) {
            return [];
        }

        // Dvojice [slovo, krstné meno pred ním alebo null].
        $words = [];
        // Bez diakritiky, ale s pôvodnou veľkosťou písmen: priezvisko za
        // oslovením musí začínať veľkým písmenom — „keď je otec surovec" nie je
        // meno. Za bodkou nemusí byť medzera („O.Kuffa", „o.Kuffu").
        $ascii = Str::ascii(preg_replace('/\s+/u', ' ', $title));
        // Názov celý malými písmenami („O kodet prednaška" — prvé písmeno je
        // veľké vždy, Post::setTitleAttribute) veľkosť nerozlíši.
        $initial = preg_match('~[A-Z]~', substr($ascii, 1)) ? 'A-Z' : 'a-z';
        $prefixes = 'o|otec|otca|otcom|p|pater|patra|patrom|vladyka|vladyku|vladykom|biskup|biskupa|biskupom|arcibiskup|arcibiskupa|mons|kardinal|kardinala|pastor|pastora|pastorom|brat|sestra|dp|vdp|don|fr|kaz|farar|farara|fararom|fararovi|knaz|knaza|knazom|knazi|father';
        if (preg_match_all('~\b(?i:'.$prefixes.')(?:\.\s*|[\s-]+)(?:[A-Za-z](?:\.\s*|\s+))?(['.$initial.'][A-Za-z\']{3,}(?:-[A-Z][A-Za-z\']+)?)~', $ascii, $m)) {
            foreach ($m[1] as $word) {
                $words[] = [$this->normalize($word), null];
            }
        }
        // Krstné meno, prezývka alebo iniciála s bodkou („M. Kuffa", „M.Kuffa").
        if (preg_match_all('~\b(\p{Lu}[\p{L}\'’]*)(\.?)(?:(?<=\.)\s*|\s+)(\p{Lu}\p{Ll}[\p{Ll}\'’-]{2,})~u', $title, $m, PREG_SET_ORDER)) {
            foreach ($m as $pair) {
                // Samotné písmeno bez bodky je skôr spojka („A Kuffa…").
                if (mb_strlen($pair[1]) === 1 && $pair[2] === '') {
                    continue;
                }
                $words[] = [$this->normalize($pair[3]), $this->normalize($pair[1])];
            }
        }

        $ids = [];
        foreach ($words as [$word, $before]) {
            // Skloňované krstné meno („Mikuláša", „Jánovi") nie je priezvisko.
            if ($this->isFirstName($word)) {
                continue;
            }

            // Slovo = koreň priezviska + najviac 4 znaky koncovky pádu.
            $hits = [];
            for ($cut = 0; $cut <= 3 && mb_strlen($word) - $cut >= 4; $cut++) {
                $stem = $cut ? mb_substr($word, 0, -$cut) : $word;
                if (isset($surnames[$stem]) && preg_match('~^'.self::ENDING.'$~', substr($word, strlen($stem)))) {
                    $hits[$surnames[$stem]] = $this->surnameInfo[$surnames[$stem]];
                }
            }

            $female = (bool) preg_match('~(ov[aeyu]|ovou|ovej|skej|skou)$~u', $word);
            $hits = array_filter($hits, fn ($info) =>
                // Ženský tvar („Samselyová") nepatrí mužovi s tým priezviskom.
                (! $female || $info['female'])
                // Slovo pred priezviskom je krstné meno alebo prezývka a musí
                // sa začínať ako meno osoby: „Pasho" – Pavol, „Evka" – Eva;
                // „Amanda Cook", „Honza Holub" či „Sv. Gorazda" sú iní ľudia.
                // Iniciála („M.") sa porovná len s prvým písmenom.
                && ($before === null || ($info['first'] !== ''
                    && str_starts_with($before, mb_substr($info['first'], 0, min(2, mb_strlen($before)))))));

            // Slovo pasuje na viac osôb — nič neurčí.
            if (count($hits) === 1) {
                $id = array_key_first($hits);
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }

    /** @var array<string, int>|null priezvisko (koreň) → osoba */
    protected ?array $surnames = null;

    /** @var array<string, true>|null */
    protected ?array $firstNames = null;

    /** @var array<int, array{first: string, female: bool}> */
    protected array $surnameInfo = [];

    /** @return array<string, int> */
    protected function surnames(): array
    {
        if ($this->surnames !== null) {
            return $this->surnames;
        }

        $ambiguous = array_flip(config('persons.ambiguous_surnames', []));
        $byStem = [];
        foreach (DB::table('persons')->whereNull('deleted_at')->get(['id', 'first_name', 'last_name']) as $person) {
            $last = $this->normalize((string) $person->last_name);
            $this->surnameInfo[$person->id] = [
                'first' => (string) explode(' ', $this->normalize((string) $person->first_name))[0],
                'female' => (bool) preg_match('~(ova|a)$~u', $last),
            ];
            if (mb_strlen($last) < 4 || str_contains($last, ' ') || isset($ambiguous[$last]) || isset($this->firstNames()[$last])) {
                continue;
            }
            $stem = mb_strlen($last) > 4 ? preg_replace('~[aeiouy]$~', '', $last) : $last;
            $byStem[$stem][$person->id] = true;
        }

        // Priezvisko viacerých osôb (Horváth, Tóth…) samo o sebe nič neurčí.
        $this->surnames = [];
        foreach ($byStem as $stem => $ids) {
            if (count($ids) === 1) {
                $this->surnames[$stem] = array_key_first($ids);
            }
        }

        return $this->surnames;
    }

    /** Krstné meno aj v páde: „mikulasa", „janovi" → „mikulas", „jan". */
    protected function isFirstName(string $word): bool
    {
        $names = $this->firstNames();
        for ($cut = 0; $cut <= 3 && mb_strlen($word) - $cut >= 3; $cut++) {
            if (isset($names[$cut ? mb_substr($word, 0, -$cut) : $word])) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, true> */
    protected function firstNames(): array
    {
        return $this->firstNames ??= DB::table('first_names')->where('count', '>=', 30)->pluck('name')
            ->mapWithKeys(fn ($name) => [$this->normalize($name) => true])->all();
    }

    protected function canUseAi(): bool
    {
        return $this->aiEnabled() && $this->summarizer->isConfigured() && ! $this->summarizer->budgetExhausted();
    }

    /**
     * Popis bez odkazov a bez riadkov, ktoré kanál opakuje pod každým videom
     * (pätička s menom kazateľa, poďakovanie, výzva na podporu) — meno
     * z nich nehovorí nič o tomto videu.
     */
    protected function description(Post $post): string
    {
        // Odkazy a @adresy preč, zvyšok riadku ostáva: „Duchovní obnova
        // s P. Vojtěchem Kodetem (7. promluva) www.vojtechkodet.cz."
        $lines = array_filter(array_map(
            fn ($line) => trim(preg_replace('~(?:https?://|www\.)\S+|\S*@\S+~u', '', $line)),
            $this->lines((string) $post->body),
        ), fn ($line) => $line !== '');

        $repeated = [];
        $others = DB::table('posts')->where('canal_id', $post->canal_id)->where('id', '<>', $post->id)
            ->whereNull('deleted_at')->latest('id')->limit(20)->pluck('body');
        foreach ($others as $body) {
            foreach (array_unique($this->lines((string) $body)) as $line) {
                $repeated[$line] = ($repeated[$line] ?? 0) + 1;
            }
        }
        // Popis, ktorý je celý len menom osoby, hovorí o tomto videu, aj keď
        // sa opakuje — ten istý kazateľ tam slúžil viackrát.
        if (count($lines) !== 1 || ! $this->isPersonName(reset($lines))) {
            $lines = array_filter($lines, fn ($line) => ($repeated[$line] ?? 0) < 2 || $this->isSpeakerLine($line));
        }
        // Autori piesne a technický štáb vo videu nevystupujú.
        $lines = array_filter($lines, fn ($line) => ! preg_match(self::CREDIT_LINE, $line));

        return mb_substr(implode("\n", $lines), 0, 2000);
    }

    /** Riadok je presne meno (alebo iná podoba mena) známej osoby. */
    protected function isPersonName(string $line): bool
    {
        $name = $this->normalize($line);

        return DB::table('persons')->where('normalized_name', $name)->whereNull('deleted_at')->exists()
            || DB::table('person_aliases')->where('normalized_name', $name)->exists();
    }

    /**
     * Ozdobné písmená („𝗝𝗮𝗻𝗮 𝗦𝗲𝗱𝗹𝗮́𝗸𝗼𝘃𝗮́") a rozložená diakritika na
     * obyčajné znaky.
     */
    protected function fold(string $text): string
    {
        return \Normalizer::normalize($text, \Normalizer::FORM_KC) ?: $text;
    }

    /** @return array<int, string> */
    protected function lines(string $body): array
    {
        $text = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $body)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return array_values(array_filter(array_map('trim', preg_split('/\R+/u', $this->fold($text))), fn ($line) => $line !== ''));
    }

    /** Osoba, ktorej osobný kanál video zverejnil. */
    protected function canalPerson(Post $post): ?int
    {
        $canal = DB::table('canals')->where('id', $post->canal_id)->first(['slug']);
        if (! $canal || in_array($canal->slug, config('persons.canal_default_exclude', []), true)) {
            return null;
        }

        return DB::table('persons')->where('canal_id', $post->canal_id)->whereNull('deleted_at')->value('id');
    }

    /** @return array<int, array{id: int, patterns: array<int, string>}> */
    protected function matchers(): array
    {
        if ($this->matchers !== null) {
            return $this->matchers;
        }

        $aliases = DB::table('person_aliases')->get(['person_id', 'normalized_name'])->groupBy('person_id');
        $this->matchers = [];
        $this->index = [];

        foreach (DB::table('persons')->whereNull('deleted_at')->get(['id', 'first_name', 'last_name']) as $person) {
            $patterns = [];
            $keys = [];
            $first = $this->normalize((string) $person->first_name);
            $last = $this->normalize((string) $person->last_name);

            // Meno a priezvisko v oboch poradiach, s koncovkou pádu.
            if (mb_strlen($last) >= 3 && $first !== '') {
                $f = $this->stem(explode(' ', $first)[0]);
                $l = $this->stem($last);
                $patterns[] = '~\b'.$f.'\w{0,4}\s+'.$l.self::ENDING.'\b~u';
                $patterns[] = '~\b'.$l.self::ENDING.'\s+'.$f.'\w{0,4}\b~u';
                $short = self::SHORTENED[explode(' ', $first)[0]] ?? null;
                if ($short !== null && ! str_ends_with($last, 'ova')) {
                    $patterns[] = '~\b'.$short.'(?:a|ovi|om|u)\s+'.$l.self::MALE_ENDING.'\b~u';
                }
                $keys[] = $this->key($last);
            }

            // Iné podoby mena presne, ak majú aspoň dve slová.
            foreach ($aliases->get($person->id, []) as $alias) {
                if (str_contains($alias->normalized_name, ' ')) {
                    $patterns[] = '~\b'.preg_quote($alias->normalized_name, '~').'\b~u';
                    $keys[] = $this->key($alias->normalized_name);
                }
            }

            if ($patterns !== []) {
                $this->matchers[] = ['id' => $person->id, 'patterns' => $patterns];
                foreach (array_unique($keys) as $key) {
                    $this->index[$key][] = array_key_last($this->matchers);
                }
            }
        }

        return $this->matchers;
    }

    /** Kľúč indexu: koreň posledného slova mena (bez úvodzoviek pre regex). */
    protected function key(string $name): string
    {
        $word = (string) collect(explode(' ', $name))->last();

        return mb_strlen($word) > 3 ? preg_replace('~[aeiouy]$~', '', $word) : $word;
    }

    /** Koreň slova bez koncovej samohlásky („kuffa" → „kuff"), aby sedeli aj pády. */
    protected function stem(string $word): string
    {
        $stem = mb_strlen($word) > 3 ? preg_replace('~[aeiouy]$~', '', $word) : $word;

        return preg_quote($stem, '~');
    }

    protected function normalize(string $text): string
    {
        return Person::normalize($text);
    }

    /**
     * @param  array<int, int>  $found  osoby, ktoré už našli pravidlá
     * @return array<int, int>
     */
    protected function askAi(Post $post, string $title, string $description, array $found = []): array
    {
        $model = (string) config('openai.summary_model');

        try {
            $response = OpenAiChat::create(OpenAiChat::params($model, 150, 0.0) + [
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'Z názvu a popisu kresťanského videa urči mená ľudí, ktorí vo videu hovoria: '
                            .'kážu, prednášajú, vydávajú svedectvo alebo sú hosťami rozhovoru. Neuvádzaj ľudí, o ktorých '
                            .'sa len hovorí, svätých, biblické postavy, autorov piesní ani spevákov. Uveď celé meno '
                            .'(meno aj priezvisko), bez titulov. Ak meno v texte nie je, vráť prázdny zoznam. '
                            .'Odpovedz iba JSON v tvare {"speakers": ["Meno Priezvisko"]}.',
                    ],
                    ['role' => 'user', 'content' => "Názov: {$title}\nPopis:\n{$description}"],
                ],
            ]);
        } catch (Throwable $e) {
            Log::warning('PersonDetector: AI rozpoznanie zlyhalo', ['post_id' => $post->id, 'error' => $e->getMessage()]);

            return [];
        }

        if ($response->usage) {
            AiUsage::record(self::FEATURE, $post->id, $response->model ?: $model,
                $response->usage->promptTokens, (int) $response->usage->completionTokens);
        }

        $content = (string) ($response->choices[0]->message->content ?? '');
        $data = json_decode(trim(preg_replace('~^```(json)?|```$~m', '', $content)), true);
        $names = is_array($data['speakers'] ?? null) ? $data['speakers'] : [];

        $ids = [];
        foreach (array_slice($names, 0, 4) as $name) {
            $name = is_string($name) ? trim(preg_replace('/\s+/u', ' ', $name)) : '';
            if (count(explode(' ', $name)) < 2 || mb_strlen($name) > 80) {
                continue;
            }
            // Pápeži („Lev XIV"): vo videách sa o nich väčšinou len hovorí
            // a ako osoba by zbierali každú správu s ich menom.
            if (preg_match('~\s[IVXL]{2,}\.?$~', $name)) {
                continue;
            }
            // „Michal Steinerovci" sú manželia či rodina, nie meno osoby:
            // priradí sa známy Michal Steiner, nová osoba sa nezakladá.
            $family = preg_match('~ovci$~u', $name) === 1;
            if ($family) {
                $name = mb_substr($name, 0, -4);
            }
            $id = $this->find($name) ?? $this->findShortened($name, $post->canal_id);
            if ($id === null && ($family || $this->resembles($name, $found))) {
                continue;
            }
            $ids[] = $id ?? $this->create($name);
        }

        return array_values(array_unique($ids));
    }

    /** Existujúca osoba podľa mena, inej podoby mena alebo známeho variantu. */
    protected function find(string $name): ?int
    {
        $normalized = Person::normalize($name);

        // Aj v poradí „Priezvisko Meno".
        $words = explode(' ', $normalized);
        $reversed = count($words) === 2 ? $words[1].' '.$words[0] : $normalized;

        $id = DB::table('persons')->whereIn('normalized_name', [$normalized, $reversed])->whereNull('deleted_at')->value('id')
            ?? DB::table('person_aliases')->join('persons', 'persons.id', '=', 'person_aliases.person_id')
                ->whereIn('person_aliases.normalized_name', [$normalized, $reversed])->whereNull('persons.deleted_at')
                ->value('persons.id');

        if ($id !== null) {
            return (int) $id;
        }

        return $this->findVariant($normalized, $name);
    }

    /**
     * Zabráni vzniku duplicity pri ženskom priezvisku bez/s „-ová"
     * („Katarína Jura" ↔ „Katarína Jurová") a pri domáckych tvaroch krstného
     * mena („Maroš Čaučík" ↔ „Marián Čaučík"). Napojí len pri jednoznačnej zhode
     * a tvar uloží ako alias, aby ho nabudúce našli aj pravidlá.
     */
    protected function findVariant(string $normalized, string $originalName): ?int
    {
        $words = explode(' ', $normalized);
        if (count($words) !== 2) {
            return null;
        }
        [$first, $last] = $words;
        $candidates = [];

        // 1. Ženské priezvisko s/bez koncovky „-ová" pri rovnakom krstnom mene.
        if (str_ends_with($last, 'ova') && strlen($last) >= 6) {
            $stem = substr($last, 0, -3);
            foreach ([$stem, $stem.'a', $stem.'o', $stem.'e'] as $altLast) {
                $candidates[] = $first.' '.$altLast;
            }
        } elseif (strlen($last) >= 3) {
            $candidates[] = $first.' '.$last.'ova';
            $trimmed = preg_replace('/[aeo]$/', '', $last);
            if ($trimmed !== $last && strlen($trimmed) >= 3) {
                $candidates[] = $first.' '.$trimmed.'ova';
            }
        }

        // 2. Domácky ↔ plný tvar krstného mena pri rovnakom priezvisku.
        $canonical = self::NICKNAMES[$first] ?? null;
        if ($canonical !== null) {
            $candidates[] = $canonical.' '.$last;
            foreach (array_keys(self::NICKNAMES, $canonical, true) as $nick) {
                if ($nick !== $first) {
                    $candidates[] = $nick.' '.$last;
                }
            }
        } else {
            foreach (array_keys(self::NICKNAMES, $first, true) as $nick) {
                $candidates[] = $nick.' '.$last;
            }
        }

        $candidates = array_values(array_unique(array_diff($candidates, [$normalized])));
        if ($candidates === []) {
            return null;
        }

        $ids = DB::table('persons')
            ->whereIn('normalized_name', $candidates)
            ->whereNull('deleted_at')
            ->pluck('id')
            ->merge(
                DB::table('person_aliases')
                    ->join('persons', 'persons.id', '=', 'person_aliases.person_id')
                    ->whereIn('person_aliases.normalized_name', $candidates)
                    ->whereNull('persons.deleted_at')
                    ->pluck('persons.id')
            )
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($ids->count() !== 1) {
            return null;
        }

        $matchedId = $ids->first();
        $now = now();
        DB::table('person_aliases')->insertOrIgnore([[
            'person_id' => $matchedId,
            'name' => $originalName,
            'normalized_name' => $normalized,
            'created_at' => $now,
            'updated_at' => $now,
        ]]);
        $this->matchers = null;

        return $matchedId;
    }

    /**
     * Skrátené krstné meno („Ben Kroeske" je Benjamin Kroeske): rovnaké
     * priezvisko u osoby, ktorá už v tomto kanáli vystupuje. Rozdiel aspoň
     * troch písmen, aby sa „Jan" nezamenil s „Jana".
     */
    protected function findShortened(string $name, ?int $canalId): ?int
    {
        $words = explode(' ', Person::normalize($name));
        if ($canalId === null || count($words) !== 2 || strlen($words[0]) < 3) {
            return null;
        }
        [$first, $last] = $words;

        $ids = DB::table('persons')
            ->join('person_post', 'person_post.person_id', '=', 'persons.id')
            ->join('posts', 'posts.id', '=', 'person_post.post_id')
            ->where('posts.canal_id', $canalId)
            ->whereNull('persons.deleted_at')
            ->where('persons.normalized_name', 'like', $first.'% '.$last)
            ->distinct()
            ->get(['persons.id', 'persons.normalized_name'])
            ->filter(function ($person) use ($first, $last) {
                $other = explode(' ', $person->normalized_name);

                return count($other) === 2 && $other[1] === $last && strlen($other[0]) - strlen($first) >= 3;
            });

        return $ids->count() === 1 ? (int) $ids->first()->id : null;
    }

    /** Nová neoverená osoba. */
    protected function create(string $name): int
    {
        $normalized = Person::normalize($name);
        $parts = explode(' ', $name);
        $last = array_pop($parts);
        $slug = Str::slug($name) ?: 'osoba';
        for ($i = 2, $base = $slug; DB::table('persons')->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        $this->matchers = null;

        return Person::create([
            'first_name' => implode(' ', $parts),
            'last_name' => $last,
            'name' => $name,
            'normalized_name' => $normalized,
            'slug' => $slug,
        ])->id;
    }

    /** @param array<int, string> $found */
    protected function store(Post $post, array $found): void
    {
        $now = now();
        $rows = [];
        foreach ($found as $personId => $source) {
            $rows[] = [
                'person_id' => $personId,
                'post_id' => $post->id,
                'source' => $source,
                'matched_text' => null,
                'confidence' => self::CONFIDENCE[$source],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        if ($rows !== []) {
            DB::table('person_post')->insertOrIgnore($rows);
        }
    }
}
