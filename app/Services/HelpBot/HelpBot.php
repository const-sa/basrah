<?php

namespace App\Services\HelpBot;

use App\Models\User;
use App\Services\HelpBot\Data\DataAnswerer;
use App\Services\HelpBot\Data\Filters;
use App\Services\HelpBot\Data\Period;
use App\Support\SystemRegistry;
use Illuminate\Support\Facades\Route;

class HelpBot
{
    protected const K1 = 1.2;

    protected const B = 0.6;

    protected const MIN_SCORE = 2.2;

    protected const MIN_COVERAGE = 0.5;

    protected const EXAMPLE_MATCH = 0.62;

    protected const CLARIFY_RATIO = 0.88;

    protected const HERE_WORDS = ['هنا', 'هون', 'هذي', 'هاذي', 'هاي', 'دي', 'الصفحه', 'الشاشه', 'here'];

    protected const GENERIC_VERBS = ['اسوي', 'أسوي', 'سوي', 'نسوي', 'اعمل', 'أعمل', 'نعمل', 'افعل', 'أفعل', 'نفعل', 'اقدر', 'أقدر', 'يمكنني', 'متاح', 'المتاح'];

    protected const LIST_TRIGGERS = [
        'اعرض لي', 'اعرض لنا', 'اعرضلي', 'وريني', 'ورني', 'فرجني', 'اظهر لي', 'اعطني', 'عطني', 'هات لي', 'جيب لي', 'جيبلي',
        'ابي اشوف', 'ابغى اشوف', 'ابغا اشوف', 'اريد اشوف', 'اريد ان ارى', 'عايز اشوف', 'بدي شوف', 'خليني اشوف',
        'قائمة', 'قائمه', 'لائحة', 'كشف', 'اسماء', 'مين', 'من هم', 'اعرض', 'اظهر', 'هات', 'جيب', 'show me', 'list',
    ];

    protected const HOWTO_WORDS = ['كيف', 'كيفية', 'طريقة', 'ازاي', 'شلون', 'وين', 'فين', 'اين', 'خطوات', 'اشرح', 'شرح'];

    protected const QUICK_STATS = ['d:bookings_count', 'd:bookings_total', 'd:sales_total', 'd:receivables', 'd:clients', 'd:contracts'];

    protected const STARTERS = [
        'admin' => ['حجز قاعة', 'إضافة عميل', 'تقويم القاعات', 'إنشاء عقد', 'فاتورة جديدة', 'الصلاحيات'],
    ];

    protected ?array $index = null;

    public function __construct(protected KnowledgeBase $base)
    {
    }

    public function ask(string $question, User $user, ?string $area = null, ?string $page = null, ?string $context = null): array
    {
        $index = $this->index();
        $words = ArabicText::words($question);
        $content = array_values(array_filter($words, fn($w) => !Lexicon::isStopword($w)));
        $here = (bool) array_intersect($words, array_map(fn($w) => ArabicText::normalize($w), self::HERE_WORDS));

        $period = Period::parse($question);
        $filters = Filters::parse($period->explicit ? $period->rest : $question);
        $counting = in_array('count', array_merge(...array_map(fn($w) => Lexicon::concepts($w), $words ?: [''])), true);
        $dataMode = $counting || ($period->explicit && $period->preset !== 'today') || $filters->any();

        if (($listing = $this->listing($question)) !== null) {
            $listPeriod = Period::parse($listing);
            $listFilters = Filters::parse($listPeriod->explicit ? $listPeriod->rest : $listing);
            $listWords = array_values(array_filter(ArabicText::words($listFilters->rest), fn($w) => !Lexicon::isStopword($w) && !$this->intentOnly($w)));

            if (!$this->hasSubject($listWords) && $context && preg_match('/^[dt]:/', $context) && ($doc = $this->doc('d:' . substr($context, 2))) && $this->visible($doc, $user) && app(DataAnswerer::class)->hasList(substr($context, 2))) {
                return $this->table($doc, $listPeriod, $listFilters, $user);
            }

            if ($listWords) {
                foreach ($this->search(implode(' ', $listWords), $user, $area, [], null, true) as $result) {
                    if ($result['confident'] && $result['doc']['source'] === 'metric' && app(DataAnswerer::class)->hasList(substr($result['doc']['id'], 2))) {
                        return $this->table($result['doc'], $listPeriod, $listFilters, $user);
                    }
                }
            }
        }

        $exact = $index['exact'][ArabicText::normalize($question)] ?? null;
        if ($exact && ($doc = $this->doc($exact)) && $this->visible($doc, $user)) {
            return $doc['source'] === 'metric'
                ? $this->data($doc, $period, $filters, $user)
                : $this->reply($doc, $user, $area, $this->related($doc, $user, $area));
        }

        if ($dataMode || $period->explicit) {
            $rest = array_values(array_filter(ArabicText::words($filters->rest), fn($w) => !Lexicon::isStopword($w)));
            $subject = $this->hasSubject(array_filter($rest, fn($w) => !$this->intentOnly($w)));

            if ($context && preg_match('/^[dt]:/', $context) && ($period->explicit || $filters->any()) && !$subject && ($doc = $this->doc('d:' . substr($context, 2))) && $this->visible($doc, $user)) {
                return (str_starts_with($context, 't:') && !$counting ? $this->table($doc, $period, $filters, $user) : $this->data($doc, $period, $filters, $user)) + ['intro' => 'بناءً على سؤالك السابق:'];
            }

            if ($counting && !$subject) {
                $options = [];
                foreach ($index['docs'] as $doc) {
                    if ($doc['source'] === 'metric' && $this->visible($doc, $user) && !$this->blocked($doc, $user)) {
                        $options[] = $this->brief($doc);
                    }
                }

                return [
                    'type' => 'clarify',
                    'title' => 'عن أي رقم تسأل؟ اختر أو اكتب سؤالك، مثل: «كم حجز اليوم» أو «إجمالي المبيعات الشهر الماضي».',
                    'points' => [],
                    'options' => array_slice($options, 0, 10),
                    'related' => [],
                    'doc_id' => null,
                    'score' => null,
                ];
            }

            if ($dataMode) {
                $question = $filters->rest;
                $words = ArabicText::words($question);
                $content = $rest;
            }
        }

        $generic = $content && !array_diff($content, array_map(fn($w) => ArabicText::normalize($w), self::GENERIC_VERBS));

        if (!$content || ($here && $generic)) {
            if ($here && $page && ($doc = $this->doc('p:' . $page)) && $this->visible($doc, $user)) {
                return $this->reply($doc, $user, $area, $this->pageTopics($page, $user, $doc['id'])) + ['intro' => 'هذه الصفحة الحالية وما يمكنك فعله فيها:'];
            }

            return $this->smallTalk($question, $user, $area);
        }

        $inherit = [];
        $source = $here && $page ? 'p:' . $page : $context;
        if ($source && ($origin = $this->doc($source)) && !$this->hasSubject($content)) {
            $inherit = $this->entitiesOf($origin);
        }

        $focus = $here && $page ? $page : null;
        $results = $this->search($question, $user, $area, $inherit, $focus, $dataMode);
        $confident = array_values(array_filter($results, fn($r) => $r['confident']));

        if ($dataMode && ($metric = $confident[0] ?? null) && $metric['doc']['source'] === 'metric' && $metric['score'] >= self::MIN_SCORE) {
            $related = [];
            foreach ($confident as $result) {
                if ($result['doc']['source'] === 'metric' && $result['doc']['id'] !== $metric['doc']['id'] && count($related) < 4) {
                    $related[] = $this->brief($result['doc']);
                }
            }

            return $this->data($metric['doc'], $period, $filters, $user, $related) + ['score' => round($metric['score'], 2)];
        }

        if (!$inherit && !$this->hasSubject($content) && ($intent = $this->intentIn($content)) && !array_filter($results, fn($r) => $r['example'] > 0)) {
            $options = [];
            foreach ($results as $result) {
                if ($result['doc']['intent'] === $intent && count($options) < 5 && !in_array($result['doc']['title'], array_column($options, 'title'), true)) {
                    $options[] = $this->brief($result['doc']);
                }
            }

            if ($options) {
                $label = Lexicon::INTENT_LABELS[$intent];

                return [
                    'type' => 'clarify',
                    'title' => "«{$label}» ماذا؟ اختر من التالي أو اكتب سؤالك كاملاً، مثل: «{$label} حجز».",
                    'points' => [],
                    'options' => $options,
                    'related' => [],
                    'doc_id' => null,
                    'score' => null,
                ];
            }
        }
        $top = $confident[0] ?? $results[0] ?? null;

        if (!$top || !$top['confident'] || $top['score'] < self::MIN_SCORE || $top['coverage'] < self::MIN_COVERAGE) {
            return $this->smallTalk($question, $user, $area, true) ?? $this->fallback($results);
        }

        if (!$top['example'] && !$focus && ($options = $this->ambiguous($top, $confident, $content))) {
            return [
                'type' => 'clarify',
                'title' => 'سؤالك يحتمل أكثر من معنى، أيّها تقصد؟',
                'points' => [],
                'options' => array_map(fn($r) => $this->brief($r['doc']), $options),
                'related' => [],
                'doc_id' => null,
                'score' => round($top['score'], 2),
            ];
        }

        $related = [];
        foreach ($results as $result) {
            if ($result['doc']['id'] !== $top['doc']['id'] && $result['confident'] && $result['score'] >= $top['score'] * 0.45 && count($related) < 4 && $result['doc']['title'] !== $top['doc']['title']) {
                $related[] = $this->brief($result['doc']);
            }
        }

        if ($top['doc']['source'] === 'metric') {
            return $this->data($top['doc'], $period, $filters, $user, $related) + ['score' => round($top['score'], 2)];
        }

        $reply = $this->reply($top['doc'], $user, $area, $related) + ['score' => round($top['score'], 2)];

        if ($inherit) {
            $reply['intro'] = 'بناءً على سؤالك السابق:';
        }

        return $reply;
    }

    public function show(string $id, User $user, ?string $area = null, ?string $preset = null): ?array
    {
        if (str_starts_with($id, 't:')) {
            $doc = $this->doc('d:' . substr($id, 2));
            if (!$doc || !$this->visible($doc, $user)) {
                return null;
            }

            return $this->table($doc, $preset && in_array($preset, Period::PRESETS, true) ? Period::preset($preset) : Period::parse(''), new Filters(), $user);
        }

        $doc = $this->doc($id);

        if (!$doc || !$this->visible($doc, $user)) {
            return null;
        }

        if ($doc['source'] === 'metric') {
            $period = $preset && in_array($preset, Period::PRESETS, true) ? Period::preset($preset) : Period::parse('');

            return $this->data($doc, $period, new Filters(), $user);
        }

        return $this->reply($doc, $user, $area, $this->related($doc, $user, $area));
    }

    public function welcome(User $user, ?string $area = null, ?string $page = null): array
    {
        $current = null;
        if ($page && ($doc = $this->doc('p:' . $page)) && $this->visible($doc, $user)) {
            $current = [
                'id' => $doc['id'],
                'title' => $doc['title'],
                'topics' => $this->pageTopics($page, $user, $doc['id']),
            ];
        }

        $starters = [];
        foreach (self::STARTERS[$area] ?? self::STARTERS['admin'] as $sample) {
            $top = $this->search($sample, $user, $area)[0] ?? null;
            if ($top && $top['confident'] && !isset($starters[$top['doc']['id']])) {
                $starters[$top['doc']['id']] = $this->brief($top['doc']);
            }
        }

        $stats = [];
        foreach (self::QUICK_STATS as $id) {
            if (($doc = $this->doc($id)) && $this->visible($doc, $user) && !$this->blocked($doc, $user)) {
                $stats[] = $this->brief($doc);
            }
        }

        return [
            'greeting' => 'أهلاً ' . $user->name . ' أنا مساعد النظام، اسألني عن أي عملية وسأشرح لك خطواتها وأريك مكانها على الشاشة، أو اسألني عن أرقام المنشأة مثل «كم حجز اليوم؟».',
            'page' => $current,
            'starters' => array_values($starters),
            'stats' => array_slice($stats, 0, 5),
        ];
    }

    public function typeahead(string $query, User $user, ?string $area = null, int $limit = 5): array
    {
        if (mb_strlen(trim($query)) < 2) {
            return [];
        }

        $out = [];
        foreach ($this->search($query, $user, $area) as $result) {
            if ($result['confident'] && count($out) < $limit) {
                $out[] = $this->brief($result['doc']);
            }
        }

        return $out;
    }

    public function browse(User $user, ?string $area = null): array
    {
        $index = $this->index();
        $sections = [];

        foreach ($index['docs'] as $doc) {
            if (!$doc['section'] || !$this->visible($doc, $user) || ($area && $doc['area'] && $doc['area'] !== $area)) {
                continue;
            }

            $sections[$doc['section']][] = $this->brief($doc) + ['kind' => $doc['source'], 'intent' => $doc['intent']];
        }

        $order = $index['sections'];
        uksort($sections, fn($a, $b) => ($order[$a] ?? 999) <=> ($order[$b] ?? 999));

        $out = [];
        foreach ($sections as $title => $topics) {
            usort($topics, fn($a, $b) => [$a['kind'] !== 'page', $a['title']] <=> [$b['kind'] !== 'page', $b['title']]);
            $out[] = ['title' => $title, 'count' => count($topics), 'topics' => array_map(fn($t) => ['id' => $t['id'], 'title' => $t['title']], $topics)];
        }

        return $out;
    }

    public function topics(string $query, User $user, int $limit = 15): array
    {
        return array_map(fn($r) => $this->brief($r['doc']) + ['section' => $r['doc']['section'], 'area' => $r['doc']['area']], array_slice($this->search($query, $user), 0, $limit));
    }

    public function search(string $question, User $user, ?string $area = null, array $inherit = [], ?string $focus = null, bool $data = false): array
    {
        $index = $this->index();
        $postings = $index['postings'];
        $docs = $index['docs'];
        $total = max(1, count($docs));

        $units = [];
        foreach (ArabicText::words($question) as $word) {
            if (Lexicon::isStopword($word) || (mb_strlen($word) < 2 && !ctype_digit($word))) {
                continue;
            }

            $stem = ArabicText::stem($word);
            $concepts = Lexicon::concepts($word);
            $intentOnly = $concepts && !array_filter($concepts, fn($c) => !Lexicon::isIntent($c));
            $terms = $intentOnly ? [] : [$stem => 1.0];
            foreach ($concepts as $concept) {
                $terms['§' . $concept] = $intentOnly ? 0.6 : 0.9;
            }

            $exactKnown = (bool) array_filter(array_keys($terms), fn($t) => isset($postings[$t]));

            if (!isset($postings[$stem]) && !$concepts) {
                foreach ($this->fuzzy($stem, $index['vocabulary']) as $alt => $weight) {
                    $terms[$alt] = $weight;
                    foreach (Lexicon::concepts($alt) as $concept) {
                        $terms['§' . $concept] ??= $weight * 0.9;
                        $concepts[] = $concept;
                    }
                }
                $concepts = array_values(array_unique($concepts));
            }

            $units[$stem] = [
                'terms' => $terms,
                'concepts' => $concepts,
                'content' => !$intentOnly,
                'known' => $exactKnown,
                'heads' => array_map([KnowledgeBase::class, 'strip'], array_keys($terms)),
            ];
        }

        foreach ($inherit as $concept) {
            $units['§' . $concept] ??= ['terms' => ['§' . $concept => 0.8], 'concepts' => [$concept], 'content' => true, 'known' => true, 'heads' => [$concept]];
        }

        if (!$units) {
            return [];
        }

        $intents = [];
        $entities = [];
        foreach ($units as $unit) {
            foreach ($unit['concepts'] as $concept) {
                Lexicon::isIntent($concept) ? $intents[$concept] = true : $entities[$concept] = true;
            }
        }

        if (isset($intents['count'])) {
            $intents = ['count' => true];
        }

        $scores = [];
        $hits = [];
        foreach ($units as $key => $unit) {
            foreach ($unit['terms'] as $term => $weight) {
                if (!isset($postings[$term])) {
                    continue;
                }

                $df = count($postings[$term]);
                $idf = log(1 + ($total - $df + 0.5) / ($df + 0.5));

                foreach ($postings[$term] as $doc => $tf) {
                    $norm = $tf * (self::K1 + 1) / ($tf + self::K1 * (1 - self::B + self::B * $index['lengths'][$doc] / $index['average']));
                    $scores[$doc] = ($scores[$doc] ?? 0) + $weight * $idf * $norm;
                    $hits[$doc][$key] = true;
                }
            }
        }

        $queryGrams = Similarity::grams($question);
        $examples = [];
        foreach ($index['grams'] as $doc => $list) {
            $best = 0;
            foreach ($list as $grams) {
                $best = max($best, Similarity::dice($queryGrams, $grams));
            }
            if ($best >= self::EXAMPLE_MATCH) {
                $examples[$doc] = $best;
                $scores[$doc] ??= 1.0;
                $hits[$doc] ??= [];
            }
        }

        $results = [];
        $unitCount = count($units);

        foreach ($scores as $i => $score) {
            $doc = $docs[$i];

            if (!$this->visible($doc, $user)) {
                continue;
            }

            $coverage = count($hits[$i]) / $unitCount;
            $score *= 0.4 + 0.6 * $coverage;
            $score *= $doc['priority'] ?? 1;

            if ($intents) {
                $score *= isset($intents[$doc['intent']]) ? 1.5 : (isset($intents['search']) && $doc['intent'] === 'view' ? 1.2 : 0.6);
            } elseif ($doc['intent'] === 'view') {
                $score *= 1.3;
            }

            if ($entities) {
                $heads = $index['heads'][$i] ?? [];
                $matched = count(array_intersect_key($entities, $heads));
                $score *= $matched ? 1.0 + 0.25 * ($matched - 1) : ($this->hasAny($postings, $i, array_keys($entities)) ? 0.45 : 0.3);
            }

            if ($this->titleHit($units, $index['titles'][$i] ?? [])) {
                $score *= 1.25;
            }

            if ($area && $doc['area'] === $area) {
                $score *= 1.15;
            }

            if ($focus && $doc['page'] === $focus) {
                $score *= 1.8;
            }

            if ($doc['source'] === 'metric') {
                $score *= $data ? 1.6 : (isset($intents['count']) ? 1.0 : 0.6);
            }

            if ($this->blocked($doc, $user)) {
                $score *= 0.7;
            }

            $missing = 0;
            $contentUnits = 0;
            $headHit = false;
            foreach ($units as $key => $unit) {
                if (!$unit['content']) {
                    continue;
                }
                $contentUnits++;
                $missing += $unit['known'] && !isset($hits[$i][$key]) ? 1 : 0;
                $headHit = $headHit || (bool) array_intersect_key(array_flip($unit['heads']), $index['heads'][$i] ?? []);
            }

            $example = $examples[$i] ?? 0;
            if ($example) {
                $score = max($score, 8) * (1 + 2 * $example);
                $coverage = max($coverage, $example);
            }

            $confident = $example > 0 || ((!$contentUnits || $headHit) && $missing <= intdiv($contentUnits, 2));

            $results[] = ['doc' => $doc, 'score' => $score, 'coverage' => $coverage, 'confident' => $confident, 'example' => $example, 'index' => $i];
        }

        usort($results, fn($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($results, 0, 12);
    }

    protected function ambiguous(array $top, array $confident, array $content): array
    {
        $contentWords = array_filter($content, function ($word) {
            $concepts = Lexicon::concepts($word);

            return !$concepts || array_filter($concepts, fn($c) => !Lexicon::isIntent($c));
        });

        if (count($contentWords) > 1 || count($content) > 3) {
            return [];
        }

        $options = [$top];
        foreach ($confident as $result) {
            if ($result['doc']['id'] === $top['doc']['id'] || $result['doc']['source'] === 'metric' || $result['score'] < $top['score'] * self::CLARIFY_RATIO) {
                continue;
            }

            $distinct = $result['doc']['title'] !== $top['doc']['title']
                && ($result['doc']['route'] || $result['doc']['source'] === 'manual')
                && ($result['doc']['section'] !== $top['doc']['section'] || $result['doc']['intent'] !== $top['doc']['intent']);

            if ($distinct && count($options) < 4) {
                $options[] = $result;
            }
        }

        return count($options) > 1 ? $options : [];
    }

    protected function data(array $doc, Period $period, Filters $filters, User $user, array $related = []): array
    {
        $answer = app(DataAnswerer::class)->answer(substr($doc['id'], 2), $period, $filters, $user, $this->blocked($doc, $user));

        return ($answer ?? $this->fallback([])) + ['related' => $related];
    }

    protected function table(array $doc, Period $period, Filters $filters, User $user): array
    {
        $answer = app(DataAnswerer::class)->table(substr($doc['id'], 2), $period, $filters, $user, $this->blocked($doc, $user));

        return $answer ?? $this->fallback([]);
    }

    protected function listing(string $question): ?string
    {
        $text = ' ' . ArabicText::normalize($question) . ' ';

        foreach (self::HOWTO_WORDS as $word) {
            if (str_contains($text, ' ' . ArabicText::normalize($word) . ' ')) {
                return null;
            }
        }

        foreach (self::LIST_TRIGGERS as $trigger) {
            $needle = ' ' . ArabicText::normalize($trigger) . ' ';
            if (str_contains($text, $needle)) {
                return trim(preg_replace('/\s+/u', ' ', str_replace($needle, ' ', $text)));
            }
        }

        return null;
    }

    protected function intentOnly(string $word): bool
    {
        $concepts = Lexicon::concepts($word);

        return $concepts && !array_filter($concepts, fn($c) => !Lexicon::isIntent($c));
    }

    protected function intentIn(array $words): ?string
    {
        foreach ($words as $word) {
            foreach (Lexicon::concepts($word) as $concept) {
                if (Lexicon::isIntent($concept)) {
                    return $concept;
                }
            }
        }

        return null;
    }

    protected function hasSubject(array $words): bool
    {
        $postings = $this->index()['postings'];

        foreach ($words as $word) {
            $concepts = Lexicon::concepts($word);
            if (array_filter($concepts, fn($c) => !Lexicon::isIntent($c))) {
                return true;
            }
            if (!$concepts && isset($postings[ArabicText::stem($word)])) {
                return true;
            }
        }

        return false;
    }

    protected function entitiesOf(array $doc): array
    {
        $position = $this->index()['positions'][$doc['id']] ?? null;
        $heads = $position !== null ? array_keys($this->index()['titles'][$position] ?? []) : [];

        return array_values(array_filter($heads, fn($h) => isset(Lexicon::CONCEPTS[$h]) && !Lexicon::isIntent($h)));
    }

    protected function pageTopics(string $page, User $user, string $except): array
    {
        $index = $this->index();
        $out = [];

        foreach ($index['pages'][$page] ?? [] as $position) {
            $doc = $index['docs'][$position];
            if ($doc['id'] !== $except && $this->visible($doc, $user) && count($out) < 8) {
                $out[] = $this->brief($doc);
            }
        }

        return $out;
    }

    protected function related(array $doc, User $user, ?string $area): array
    {
        $related = [];
        foreach ($this->search($doc['title'], $user, $area) as $result) {
            if ($result['doc']['id'] !== $doc['id'] && $result['confident'] && count($related) < 4) {
                $related[] = $this->brief($result['doc']);
            }
        }

        return $related;
    }

    protected function reply(array $doc, User $user, ?string $area, array $related): array
    {
        $blocked = $this->blocked($doc, $user);
        $link = null;

        if (!$blocked && $doc['route'] && Route::has($doc['route'])) {
            try {
                $link = ['url' => route($doc['route']), 'label' => 'الانتقال إلى الصفحة'];
            } catch (\Throwable) {
                $link = null;
            }
        }

        $tour = !$blocked && $doc['tour'] && (!$doc['area'] || !$area || $doc['area'] === $area) ? $doc['tour'] : [];

        return [
            'type' => 'answer',
            'title' => $doc['title'],
            'section' => $doc['section'],
            'points' => $doc['points'],
            'fields' => $doc['fields'],
            'link' => $link,
            'tour' => $tour,
            'note' => $blocked,
            'related' => $related,
            'doc_id' => $doc['id'],
            'score' => null,
        ];
    }

    protected function fallback(array $results): array
    {
        return [
            'type' => 'fallback',
            'title' => 'لم أجد إجابة دقيقة لسؤالك',
            'points' => [
                'حاول كتابة السؤال بكلمات أخرى، مثل: «كيف أضيف حجز قاعة» أو «طريقة إضافة عميل».',
                'اذكر اسم الشاشة أو العملية التي تريدها (إضافة، تعديل، حذف، طباعة، تصدير...).',
                'أو تصفّح المواضيع حسب الأقسام من زر «المواضيع» بالأعلى.',
            ],
            'related' => array_map(fn($r) => $this->brief($r['doc']), array_slice($results, 0, 4)),
            'doc_id' => null,
            'score' => round($results[0]['score'] ?? 0, 2),
        ];
    }

    protected function smallTalk(string $question, User $user, ?string $area, bool $strict = false): ?array
    {
        $isGreeting = Lexicon::matchesAny($question, Lexicon::GREETINGS);
        $isThanks = Lexicon::matchesAny($question, Lexicon::THANKS);

        if ($strict && !$isGreeting && !$isThanks) {
            return null;
        }

        return [
            'type' => 'chat',
            'title' => $isThanks ? 'العفو، سعيد بخدمتك ' : 'أهلاً ' . $user->name . ' ',
            'points' => $isThanks
                ? ['إذا كان لديك سؤال آخر عن استخدام النظام اكتبه وسأجيبك فوراً.']
                : ['اسألني عن أي عملية داخل البرنامج وسأشرح لك خطواتها.', 'مثال: «كيف أحجز قاعة؟» أو «وين ألقى سندات القبض؟»'],
            'related' => $this->welcome($user, $area)['starters'],
            'doc_id' => null,
            'score' => null,
        ];
    }

    protected function titleHit(array $units, array $titles): bool
    {
        foreach ($units as $unit) {
            if ($unit['content'] && array_intersect_key(array_flip($unit['heads']), $titles)) {
                return true;
            }
        }

        return false;
    }

    protected function fuzzy(string $stem, array $vocabulary): array
    {
        $length = mb_strlen($stem);
        if ($length < 3) {
            return [];
        }

        $limit = $length >= 6 ? 2 : 1;
        $found = [];

        foreach ($vocabulary as $term) {
            $termLength = mb_strlen($term);
            if (abs($termLength - $length) > $limit) {
                if ($length >= 4 && $termLength > $length && str_starts_with($term, $stem)) {
                    $found[$term] = 0.6;
                }
                continue;
            }

            $distance = ArabicText::distance($stem, $term);
            if ($distance <= $limit) {
                $found[$term] = $distance === 1 ? 0.75 : 0.55;
            }
        }

        arsort($found);

        return array_slice($found, 0, 3, true);
    }

    protected function hasAny(array $postings, int $doc, array $concepts): bool
    {
        foreach ($concepts as $concept) {
            if (isset($postings['§' . $concept][$doc])) {
                return true;
            }
        }

        return false;
    }

    public function visible(array $doc, User $user): bool
    {
        foreach ($doc['access']['systems'] ?? [] as $any) {
            if (!collect($any)->contains(fn($system) => $user->hasSystemAccess($system))) {
                return false;
            }
        }

        return true;
    }

    protected function blocked(array $doc, User $user): ?string
    {
        foreach ($doc['access']['any'] ?? [] as $any) {
            if (!$user->hasAnyPermission(...$any)) {
                return 'تحتاج صلاحية «' . $this->abilityLabel($any[0]) . '» لتنفيذ هذه العملية، تواصل مع مدير النظام لمنحك إياها.';
            }
        }

        return null;
    }

    protected function abilityLabel(string $ability): string
    {
        return SystemRegistry::permissionLabels()[$ability] ?? $ability;
    }

    public function doc(string $id): ?array
    {
        $position = $this->index()['positions'][$id] ?? null;

        return $position === null ? null : $this->index()['docs'][$position];
    }

    protected function brief(array $doc): array
    {
        return ['id' => $doc['id'], 'title' => $doc['title']];
    }

    protected function index(): array
    {
        return $this->index ??= $this->base->get();
    }
}
