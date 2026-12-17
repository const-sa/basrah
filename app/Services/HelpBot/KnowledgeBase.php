<?php

namespace App\Services\HelpBot;

use App\Models\HelpBotAlias;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class KnowledgeBase
{
    protected const WATCH = ['resources/js/pages', 'resources/js/components', 'resources/js/composables', 'resources/js/i18n', 'routes', 'app/Http/Controllers', 'app/Services/HelpBot'];

    protected const FIELD_WEIGHTS = ['title' => 3.0, 'examples' => 3.0, 'keywords' => 2.0, 'body' => 0.6];

    protected static ?array $loaded = null;

    public function __construct(protected KnowledgeBuilder $builder)
    {
    }

    public static function terms(string $text): array
    {
        $terms = [];

        foreach (ArabicText::words($text) as $word) {
            if (Lexicon::isStopword($word) || (mb_strlen($word) < 2 && !ctype_digit($word))) {
                continue;
            }

            $terms[] = ArabicText::stem($word);
            foreach (Lexicon::concepts($word) as $concept) {
                $terms[] = '§' . $concept;
            }
        }

        return $terms;
    }

    public static function strip(string $term): string
    {
        return str_starts_with($term, '§') ? substr($term, 2) : $term;
    }

    public function get(): array
    {
        $fingerprint = $this->fingerprint();

        if (static::$loaded && static::$loaded['fingerprint'] === $fingerprint) {
            return static::$loaded;
        }

        $file = $this->file();
        if (is_file($file)) {
            $data = @unserialize((string) file_get_contents($file));
            if (is_array($data) && ($data['fingerprint'] ?? null) === $fingerprint) {
                return static::$loaded = $data;
            }
        }

        return $this->rebuild($fingerprint);
    }

    public function rebuild(?string $fingerprint = null): array
    {
        $fingerprint ??= $this->fingerprint(true);
        $docs = $this->builder->build();
        $aliases = $this->aliases();

        $positions = [];
        foreach ($docs as $index => $doc) {
            $positions[$doc['id']] = $index;
            $docs[$index]['examples'] = $doc['source'] === 'manual' ? [$doc['title']] : [];
        }

        $exact = [];
        foreach ($aliases as $alias) {
            if (isset($positions[$alias['doc_id']])) {
                $docs[$positions[$alias['doc_id']]]['examples'][] = $alias['question'];
                $exact[$alias['normalized']] = $alias['doc_id'];
            }
        }

        $postings = [];
        $lengths = [];
        $heads = [];
        $titles = [];
        $grams = [];
        $pages = [];

        foreach ($docs as $index => $doc) {
            $length = 0;
            $fields = ['title' => $doc['title'], 'examples' => implode(' ', $doc['examples']), 'keywords' => $doc['keywords'], 'body' => $doc['body']];

            foreach (self::FIELD_WEIGHTS as $field => $weight) {
                foreach (static::terms((string) $fields[$field]) as $term) {
                    $postings[$term][$index] = ($postings[$term][$index] ?? 0) + $weight;
                    $length += $weight;
                }
            }
            $lengths[$index] = max(1, $length);

            foreach (static::terms($doc['title']) as $term) {
                $titles[$index][static::strip($term)] = true;
            }
            foreach (static::terms($doc['title'] . ' ' . $doc['keywords'] . ' ' . $fields['examples']) as $term) {
                $heads[$index][static::strip($term)] = true;
            }
            foreach ($doc['examples'] as $example) {
                $grams[$index][] = Similarity::grams($example);
            }
            if ($doc['page']) {
                $pages[$doc['page']][] = $index;
            }
        }

        $data = [
            'fingerprint' => $fingerprint,
            'built_at' => now()->toDateTimeString(),
            'docs' => $docs,
            'positions' => $positions,
            'postings' => $postings,
            'lengths' => $lengths,
            'average' => $lengths ? array_sum($lengths) / count($lengths) : 1,
            'heads' => $heads,
            'titles' => $titles,
            'grams' => $grams,
            'exact' => $exact,
            'pages' => $pages,
            'sections' => $this->builder->sections(),
            'vocabulary' => array_values(array_filter(array_keys($postings), fn($t) => !str_starts_with($t, '§') && mb_strlen($t) >= 3)),
        ];

        $file = $this->file();
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0775, true);
        }
        $temp = $file . '.' . uniqid('', true);
        file_put_contents($temp, serialize($data));
        @rename($temp, $file) || @unlink($temp);

        return static::$loaded = $data;
    }

    public function fingerprint(bool $fresh = false): string
    {
        $compute = function () {
            $latest = 0;
            $count = 0;

            foreach (self::WATCH as $dir) {
                $path = base_path($dir);
                if (!is_dir($path)) {
                    continue;
                }

                $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));
                foreach ($iterator as $file) {
                    $count++;
                    $latest = max($latest, $file->getMTime());
                }
            }

            return $latest . ':' . $count;
        };

        $files = $fresh ? $compute() : Cache::remember('help_bot:files', 60, $compute);

        return md5($files . '|' . $this->tableSignature('help_bot_aliases') . '|' . config('app.locale'));
    }

    public function forget(): void
    {
        Cache::forget('help_bot:files');
        static::$loaded = null;
        @unlink($this->file());
    }

    protected function tableSignature(string $table): string
    {
        if (!Schema::hasTable($table)) {
            return '';
        }

        $row = DB::table($table)->selectRaw('count(*) as c, max(updated_at) as u, max(id) as i')->first();

        return "{$row->c}:{$row->u}:{$row->i}";
    }

    protected function aliases(): array
    {
        if (!Schema::hasTable('help_bot_aliases')) {
            return [];
        }

        return HelpBotAlias::query()->get(['question', 'normalized', 'doc_id'])->toArray();
    }

    protected function file(): string
    {
        return storage_path('framework/cache/help-bot.index');
    }
}
