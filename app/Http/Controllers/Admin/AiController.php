<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiUsage;
use App\Models\BufferPublication;
use App\Models\CanalEnrichment;
use App\Models\Post;
use App\Models\Setting;
use App\Services\CanalProfileEnricher;
use App\Services\PostSummarizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * AI workers: vypínač a limit AI zhrnutí, spotreba. Zostatok kreditu OpenAI cez API
 * s bežným kľúčom zistiť nejde, preto stránka ukazuje vlastnú evidenciu
 * volaní (ai_usages) a odkaz na vyúčtovanie OpenAI.
 */
class AiController extends Controller
{
    public function index(Request $request, PostSummarizer $summarizer)
    {
        $filters = $request->validate([
            'days' => ['nullable', 'integer', 'in:1,7,30,90,365'],
            'feature' => ['nullable', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
        ]);
        $days = (int) ($filters['days'] ?? 30);
        $period = AiUsage::query()
            ->where('created_at', '>=', now()->subDays($days - 1)->startOfDay())
            ->when($filters['feature'] ?? null, fn ($q, $value) => $q->where('feature', $value))
            ->when($filters['model'] ?? null, fn ($q, $value) => $q->where('model', $value));
        $sums = 'COUNT(*) as calls, COALESCE(SUM(prompt_tokens), 0) as prompt, COALESCE(SUM(completion_tokens), 0) as completion, COALESCE(SUM(cost_usd), 0) as cost';
        $groups = collect(['feature' => 'Podľa operácie', 'model' => 'Podľa modelu'])
            ->map(fn ($title, $column) => [
                'title' => $title,
                'rows' => (clone $period)->select($column.' as label')->selectRaw($sums)
                    ->groupBy($column)->orderByDesc('cost')->get(),
            ]);
        $month = AiUsage::thisMonth()->toBase()
            ->selectRaw('COUNT(*) as calls, COALESCE(SUM(prompt_tokens), 0) as prompt, COALESCE(SUM(completion_tokens), 0) as completion, COALESCE(SUM(cost_usd), 0) as cost')
            ->first();

        $total = AiUsage::query()->toBase()
            ->selectRaw('COUNT(*) as calls, COALESCE(SUM(prompt_tokens + completion_tokens), 0) as tokens, COALESCE(SUM(cost_usd), 0) as cost')
            ->first();

        $daily = (clone $period)->toBase()
            ->selectRaw('DATE(created_at) as day, COUNT(*) as calls, SUM(prompt_tokens + completion_tokens) as tokens, SUM(cost_usd) as cost')
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderByDesc('day')
            ->get();

        $averageCost = AiUsage::where('feature', PostSummarizer::FEATURE)->avg('cost_usd');

        // Videá publikované cez buffer; dostupnosť titulkov sa overí pri spracovaní.
        $waiting = Post::query()
            ->published()
            ->whereNull('summary_generated_at')
            ->whereNotNull('video_id')->whereIn('id', BufferPublication::query()->where('is_short', false)->select('post_id'))
            ->count();

        return view('admins.ai', [
            'days' => $days,
            'filters' => $filters,
            'features' => AiUsage::query()->distinct()->orderBy('feature')->pluck('feature'),
            'models' => AiUsage::query()->distinct()->orderBy('model')->pluck('model'),
            'featureLabels' => ['post_summary' => 'Zhrnutia príspevkov', 'canal_enrichment' => 'Dopĺňanie kanálov', 'guest_reply' => 'Odpovede návštevníkom', 'person_detect' => 'Rozpoznávanie osôb'],
            'periodTotals' => (clone $period)->selectRaw($sums)->first(),
            'groups' => $groups,
            'configured' => $summarizer->isConfigured(),
            'enabled' => $summarizer->enabled(),
            'batch' => $summarizer->batchSize(),
            'limit' => $summarizer->monthlyLimit(),
            'length' => $summarizer->length(),
            'maxTokens' => $summarizer->maxTokens(),
            'enrichments' => CanalEnrichment::with('canal')->latest('updated_at')->paginate(10, ['*'], 'kanaly')->withQueryString(),
            'enrichmentEnabled' => app(CanalProfileEnricher::class)->enabled(),
            'personsEnabled' => (bool) Setting::get(\App\Services\Persons\PersonDetector::SETTING_ENABLED, false),
            'lengths' => PostSummarizer::LENGTHS,
            'model' => config('openai.summary_model'),
            'month' => $month,
            'total' => $total,
            'daily' => $daily,
            'averageCost' => $averageCost,
            'waiting' => $waiting,
            'summarized' => Post::query()->whereNotNull('summary')->count(),
            'recent' => (clone $period)->with(['post' => fn ($q) => $q->without(['favorites', 'images', 'canal'])->select('id', 'title', 'slug')])
                ->latest('id')->paginate(25)->withQueryString(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'enrichment_enabled' => ['nullable', 'boolean'],
            'persons_enabled' => ['nullable', 'boolean'],
            'batch' => ['required', 'integer', 'min:1', 'max:200'],
            'limit' => ['required', 'numeric', 'min:0', 'max:1000'],
            'max_tokens' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);

        if ($request->has('enrichment_enabled')) {
            Setting::set(CanalProfileEnricher::SETTING_ENABLED, $request->boolean('enrichment_enabled') ? 1 : 0);
        }

        if ($request->has('persons_enabled')) {
            Setting::set(\App\Services\Persons\PersonDetector::SETTING_ENABLED, $request->boolean('persons_enabled') ? 1 : 0);
        }

        Setting::set(PostSummarizer::SETTING_ENABLED, $request->boolean('enabled') ? 1 : 0);
        Setting::set(PostSummarizer::SETTING_BATCH, (int) $data['batch']);
        Setting::set(PostSummarizer::SETTING_LIMIT, (float) $data['limit']);
        Setting::set(PostSummarizer::SETTING_MAX_TOKENS, (int) $data['max_tokens']);

        return back()->with('flash', 'Nastavenie AI zhrnutí je uložené.');
    }

    /**
     * Vynútené zhrnutie jedného príspevku — hneď, aj pri vypnutých dávkach,
     * aj keď už zhrnutie má a aj pri popise kratšom než MIN_WORDS. Mesačný
     * limit platí aj tu. Rozsah sa dá zvoliť len pre toto volanie (na skúšanie),
     * inak platí uložené nastavenie.
     */
    public function summarize(Request $request, PostSummarizer $summarizer)
    {
        $data = $request->validate([
            'post' => ['required', 'string', 'max:500'],
            'length' => ['nullable', Rule::in(array_keys(PostSummarizer::LENGTHS))],
        ]);

        // Stačí ID alebo celá adresa príspevku (/post/123/slug).
        $id = preg_match('#/post/(\d+)#', $data['post'], $m) ? (int) $m[1] : (int) $data['post'];
        $post = Post::query()->find($id);

        $message = match (true) {
            $post === null => 'Príspevok sa nenašiel.',
            ! $summarizer->isConfigured() => 'Chýba OPENAI_API_KEY v .env.',
            $summarizer->budgetExhausted() => 'Mesačný limit je vyčerpaný. Zvýšte ho alebo počkajte na ďalší mesiac.',
            $summarizer->wordCount($post) === 0 => 'Video nemá dostupné titulky, zhrnutie sa nevytvorí.',
            default => null,
        };

        $length = $data['length'] ?? $summarizer->length();
        $summary = $message === null ? $summarizer->summarizeAndStore($post, $length, true) : null;

        if ($message === null) {
            $message = $summary !== null
                ? 'Zhrnutie príspevku „'.$post->title.'“ je hotové.'
                : 'Zhrnutie sa nepodarilo vytvoriť (podrobnosti v logu).';
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => $summary !== null, 'message' => $message, 'summary' => $summary]);
        }

        // Výsledok sa ukáže priamo na stránke, aby sa dalo porovnávať rozsahy
        // bez prekliku na príspevok.
        $result = $summary === null ? null : [
            'post_id' => $post->id,
            'title' => $post->title,
            'url' => route('post.show', [$post->id, $post->slug]),
            'length' => $length,
            'words' => $summarizer->wordCount($post),
            'source' => $summarizer->lastSource,
            'summary' => $summary,
            'tokens' => $summarizer->lastUsage ? $summarizer->lastUsage->prompt_tokens + $summarizer->lastUsage->completion_tokens : null,
            'cost' => $summarizer->lastUsage?->cost_usd,
        ];

        return back()->withInput()->with('flash', $message)->with('ai_result', $result);
    }
}
