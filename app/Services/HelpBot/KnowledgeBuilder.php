<?php

namespace App\Services\HelpBot;

use Illuminate\Routing\Route as RouteItem;
use Illuminate\Support\Facades\Route;

class KnowledgeBuilder
{
    protected const AREA = 'admin';

    protected const SKIP_COMPONENTS = ['site/', 'auth/', 'Error'];

    protected const SKIP_ROUTES = '/(?:^|\.)(?:export|pdf|print|download|search|confirm|password|verification|logout)(?:[.\-_]|$)|^api\.|^help-bot\./i';

    protected const SAVE_WORDS = ['حفظ', 'احفظ', 'save', 'تأكيد', 'تاكيد', 'إصدار', 'اصدار', 'إرسال', 'ارسال', 'إضافة', 'اضافه', 'حجز', 'تسجيل', 'submit'];

    protected const DIALOG_BUTTONS = '/^(نعم|لا|الغاء|اغلاق|تاكيد|موافق|رجوع|عوده|close|cancel|yes|no|ok)(?:\s|$)/u';

    protected const TOUR_FIELDS = 4;

    protected array $menu = [];

    protected array $pages = [];

    protected array $links = [];

    protected array $paths_by_uri = [];

    protected array $paths = [];

    public function __construct(protected VueScanner $scanner, protected MenuMap $menuMap, protected Data\DataAnswerer $data)
    {
    }

    public function build(): array
    {
        $locale = app()->getLocale();
        app()->setLocale('ar');

        try {
            $this->menu = $this->menuMap->build();
            $this->collectPages();
            $this->collectLinks();

            $docs = [...$this->pageDocs(), ...$this->actionDocs()];
            $docs = [...$docs, ...$this->data->docs()];
        } finally {
            app()->setLocale($locale);
        }

        return array_values($docs);
    }

    public function sections(): array
    {
        $order = [Data\Metrics::SECTION => -1];
        foreach (array_values($this->menu ?: $this->menuMap->build()) as $index => $entry) {
            $order[$entry['group'] ?? $entry['label']] ??= $index;
        }

        return $order;
    }

    protected function collectPages(): void
    {
        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();
            $area = $this->area($route);

            if (!$area || !in_array('GET', $route->methods(), true) || !str_contains($route->getActionName(), '@')) {
                continue;
            }

            [$class, $method] = explode('@', $route->getActionName());
            $source = $this->source($class, $method);
            $render = '/Inertia::render\(\s*[\'"]([^\'"]+)[\'"]/';

            if ($source && !preg_match($render, $source) && preg_match_all('/\$this->(\w+)\(/', $source, $calls)) {
                foreach (array_unique($calls[1]) as $call) {
                    if (($inner = $this->source($class, $call)) && preg_match($render, $inner)) {
                        $source .= $inner;
                        break;
                    }
                }
            }

            if (!$source || !preg_match($render, $source, $m) || $this->skipped($m[1])) {
                continue;
            }

            $page = $this->scanner->scanPage($m[1]);
            if (!$page) {
                continue;
            }

            $this->pages[$name] = [
                'name' => $name,
                'area' => $area,
                'params' => (bool) preg_match('/\{\w+\}/', $route->uri()),
                'access' => $this->access($route),
                'page' => $page,
            ];

            $this->paths_by_uri[trim($route->uri(), '/')] = $name;
        }
    }

    protected function collectLinks(): void
    {
        foreach ($this->pages as $name => $info) {
            foreach ($info['page']['links'] as $link) {
                $target = $link['route'] ?? ($link['href'] ? ($this->paths_by_uri[trim($link['href'], '/')] ?? null) : null);

                if ($target && $target !== $name) {
                    $this->links[$target][] = [$name, $link['text']];
                }
            }
        }
    }

    protected function pageDocs(): array
    {
        $docs = [];

        foreach ($this->pages as $name => $info) {
            $verb = $this->verb($name);
            $page = $info['page'];
            $title = $this->title($name, $verb);
            $path = $this->path($name);
            $steps = $path ?? [];
            $fields = [];
            $form = in_array($verb, ['create', 'edit'], true);

            if (!$steps && !$info['params']) {
                $steps[] = ['kind' => 'open', 'text' => $title];
            }

            if ($form) {
                $fields = array_slice($page['fields'], 0, 30);
                if ($fields) {
                    $steps[] = ['kind' => 'fields', 'fields' => $fields];
                }
                $steps[] = ['kind' => 'save', 'text' => $this->saveButton($page['buttons'])];
                $intent = $verb;
            } else {
                $actions = $this->actions($page['buttons']);
                if ($actions) {
                    $steps[] = ['kind' => 'actions', 'items' => array_slice($actions, 0, 10)];
                }
                $intent = $verb === 'print' ? 'print' : 'view';
            }

            $priority = (isset($this->menu[$name]) ? 1.3 : ($path === null ? 0.75 : (count($path) >= 3 ? 0.9 : 1.0)))
                * ($info['params'] && !$form ? 0.72 : 1.0)
                * ($form ? 1.15 : 1.0);

            $menu = $this->menu[$name] ?? null;
            $keywords = array_filter([
                $menu['label'] ?? null,
                $menu['group'] ?? null,
                $page['heading'],
                ...array_slice($page['headings'], 0, 2),
                ...array_column($this->links[$name] ?? [], 1),
            ]);

            $points = $this->points($steps);
            foreach (array_slice($page['hints'], 0, 2) as $hint) {
                $points[] = 'ملاحظة: ' . $hint;
            }

            $docs[] = $this->doc([
                'id' => 'p:' . $name,
                'source' => 'page',
                'area' => $info['area'],
                'title' => $title,
                'intent' => $intent,
                'route' => $info['params'] ? null : $name,
                'page' => $name,
                'access' => $info['access'],
                'points' => array_values(array_unique($points)),
                'fields' => $fields,
                'tour' => $this->tour($steps),
                'keywords' => implode(' ', array_unique($keywords)),
                'body' => implode(' ', [...$points, ...array_column($fields, 'label'), ...$page['buttons'], $this->humanize($name)]),
                'priority' => $priority,
            ], $name);
        }

        return $docs;
    }

    protected function actionDocs(): array
    {
        $docs = [];

        foreach ($this->pages as $name => $info) {
            if (in_array($this->verb($name), ['create', 'edit'], true) || !($path = $this->path($name))) {
                continue;
            }

            $page = $info['page'];
            $pageTitle = $this->title($name, $this->verb($name));
            $linked = [];
            foreach ($page['links'] as $link) {
                $linked[ArabicText::normalize($link['text'])] = true;
            }

            $seen = [];
            foreach ($page['buttons'] as $button) {
                $intent = Lexicon::intentOf($button);
                $key = ArabicText::normalize($button);

                if (!$intent || in_array($intent, ['view', 'search'], true) || isset($linked[$key]) || isset($seen[$key]) || preg_match(self::DIALOG_BUTTONS, $key)) {
                    continue;
                }
                $seen[$key] = true;

                $steps = [...$path, ['kind' => 'action', 'intent' => $intent, 'text' => $button]];
                $fields = [];

                if ($intent === 'create') {
                    if (!isset($this->pages[$this->sibling($name, 'create')]) && $page['fields']) {
                        $fields = array_slice($page['fields'], 0, 20);
                        $steps[] = ['kind' => 'fields', 'fields' => $fields];
                    }
                    $steps[] = ['kind' => 'save', 'text' => $this->saveButton($page['buttons']), 'modal' => true];
                }

                $docs[] = $this->doc([
                    'id' => 'a:' . substr(md5($name . '|' . $key), 0, 12),
                    'source' => 'action',
                    'area' => $info['area'],
                    'title' => $this->hasEntity($button) ? "{$button} ({$pageTitle})" : "{$button} — {$pageTitle}",
                    'intent' => $intent,
                    'route' => $info['params'] ? null : $name,
                    'page' => $name,
                    'access' => $info['access'],
                    'points' => $this->points($steps),
                    'fields' => $fields,
                    'tour' => $this->tour($steps),
                    'keywords' => implode(' ', array_filter([$button, $pageTitle, $this->menu[$name]['label'] ?? null])),
                    'body' => implode(' ', [...$this->points($steps), ...array_column($fields, 'label')]),
                    'priority' => 0.9,
                ], $name);
            }
        }

        return $docs;
    }

    protected function doc(array $doc, string $page): array
    {
        $root = $this->root($page);

        return $doc + ['section' => $root ? ($this->menu[$root]['group'] ?? $this->menu[$root]['label']) : null];
    }

    protected function path(string $name, int $depth = 0, array $visiting = []): ?array
    {
        if ($depth === 0 && array_key_exists($name, $this->paths)) {
            return $this->paths[$name];
        }

        if ($entry = $this->menu[$name] ?? null) {
            return [['kind' => 'menu', 'group' => $entry['group'], 'label' => $entry['label'], 'route' => $name]];
        }

        if ($depth >= 3 || in_array($name, $visiting, true)) {
            return null;
        }

        $visiting[] = $name;
        $best = null;

        foreach ($this->links[$name] ?? [] as [$from, $text]) {
            $base = $this->path($from, $depth + 1, $visiting);
            if ($base !== null && (!$best || count($base) + 1 < count($best))) {
                $best = [...$base, ['kind' => 'link', 'text' => $text, 'from' => $from]];
            }
        }

        $verb = $this->verb($name);
        $index = $this->sibling($name, 'index');

        if (!$best && $index !== $name && isset($this->pages[$index]) && ($base = $this->path($index, $depth + 1, $visiting))) {
            $intent = in_array($verb, ['create', 'edit', 'print'], true) ? $verb : 'show';
            $button = $intent === 'show' ? null : $this->buttonFor($this->pages[$index]['page']['buttons'], $intent);
            $best = [...$base, ['kind' => 'row', 'intent' => $intent, 'text' => $button, 'from' => $index]];
        }

        return $depth === 0 ? ($this->paths[$name] = $best) : $best;
    }

    protected function root(string $name): ?string
    {
        foreach ($this->path($name) ?? [] as $step) {
            if ($step['kind'] === 'menu') {
                return $step['route'];
            }
        }

        return null;
    }

    protected function points(array $steps): array
    {
        $points = [];

        foreach ($steps as $step) {
            $points[] = match ($step['kind']) {
                'menu' => $step['group'] ? "من القائمة افتح «{$step['group']}» ثم اختر «{$step['label']}»." : "من القائمة اختر «{$step['label']}».",
                'link' => "اضغط زر «{$step['text']}».",
                'open' => "افتح صفحة «{$step['text']}» من زر الانتقال بالأسفل.",
                'row' => match ($step['intent']) {
                    'create' => $step['text'] ? "اضغط زر «{$step['text']}»." : 'اضغط زر الإضافة أعلى الصفحة.',
                    'edit' => $step['text'] ? "اضغط زر «{$step['text']}» بجانب السجل المطلوب." : 'اضغط زر التعديل بجانب السجل المطلوب.',
                    'print' => $step['text'] ? "اضغط زر «{$step['text']}» بجانب السجل المطلوب." : 'اضغط زر الطباعة بجانب السجل المطلوب.',
                    default => 'اضغط على السجل المطلوب لعرض تفاصيله.',
                },
                'action' => $this->actionStep($step['intent'], $step['text']),
                'fields' => 'أدخل البيانات في الحقول التالية (الحقول المعلّمة «إجباري» لا بد من تعبئتها):',
                'save' => $step['text'] ? "اضغط زر «{$step['text']}» لحفظ البيانات." : 'اضغط زر الحفظ لإتمام العملية.',
                'actions' => 'الإجراءات المتاحة في هذه الصفحة: ' . implode('، ', $step['items']) . '.',
                default => null,
            };
        }

        return array_values(array_filter($points));
    }

    protected function tour(array $steps): array
    {
        $tour = [];

        foreach ($steps as $step) {
            switch ($step['kind']) {
                case 'menu':
                    if ($step['group']) {
                        $tour[] = ['find' => $step['group'], 'scope' => 'nav', 'say' => "افتح قائمة «{$step['group']}»", 'click' => true, 'opens' => true];
                    }
                    $tour[] = ['find' => $step['label'], 'scope' => 'nav', 'say' => "اضغط «{$step['label']}»", 'click' => true, 'navigates' => true];
                    break;
                case 'link':
                    $tour[] = ['find' => $step['text'], 'scope' => 'page', 'say' => "اضغط «{$step['text']}»", 'click' => true, 'navigates' => true];
                    break;
                case 'row':
                    if ($step['text']) {
                        $tour[] = ['find' => $step['text'], 'scope' => 'page', 'say' => $step['intent'] === 'create' ? "اضغط «{$step['text']}»" : "اضغط «{$step['text']}» بجانب السجل المطلوب", 'click' => true, 'navigates' => true];
                    } else {
                        $tour[] = ['find' => null, 'scope' => 'page', 'say' => $step['intent'] === 'show' ? 'اضغط على السجل المطلوب لعرض تفاصيله' : 'اختر السجل المطلوب من الجدول'];
                    }
                    break;
                case 'action':
                    $tour[] = ['find' => $step['text'], 'scope' => 'page', 'say' => $this->actionStep($step['intent'], $step['text']), 'click' => true];
                    break;
                case 'fields':
                    $useful = array_values(array_filter($step['fields'], fn($f) => !preg_match('/ملاحظ|notes|وصف|تعليق/u', $f['label'])));
                    foreach (array_slice(array_values(array_filter($useful, fn($f) => $f['required'])) ?: $useful, 0, self::TOUR_FIELDS) as $field) {
                        $tour[] = ['find' => $field['label'], 'scope' => 'field', 'say' => 'عبّئ حقل «' . $field['label'] . '»' . ($field['required'] ? ' (إجباري)' : '')];
                    }
                    break;
                case 'save':
                    $tour[] = ['find' => $step['text'], 'scope' => 'page', 'say' => $step['text'] ? "بعد إدخال البيانات اضغط «{$step['text']}» للحفظ" : 'بعد إدخال البيانات اضغط زر الحفظ', 'last' => true];
                    break;
            }
        }

        return $tour;
    }

    protected function title(string $name, string $verb): string
    {
        $page = $this->pages[$name]['page'];
        $heading = $page['heading'] === null ? null : (trim(preg_replace('/[\s\-:#]*(?:#|:\w+)[\s\-:#]*/u', ' ', $page['heading'])) ?: null);
        $menu = $this->menu[$name]['title'] ?? null;
        $index = $this->sibling($name, 'index');
        $indexTitle = $index !== $name && isset($this->menu[$index]) ? $this->menu[$index]['title'] : null;
        $subject = $indexTitle ?? ($index !== $name ? $this->pages[$index]['page']['heading'] ?? null : null) ?? $heading;

        return match ($verb) {
            'create' => $heading && Lexicon::intentOf($heading) === 'create' ? $heading : trim('إضافة ' . ($subject ?? '')),
            'edit' => $heading && Lexicon::intentOf($heading) === 'edit' ? $heading : trim('تعديل ' . ($subject ?? '')),
            'show' => $heading ?? ('عرض التفاصيل' . ($indexTitle ? " — {$indexTitle}" : '')),
            default => $menu ?? $heading ?? $this->humanize($name),
        };
    }

    protected function verb(string $name): string
    {
        $last = substr($name, strrpos($name, '.') + 1);

        return match (true) {
            in_array($last, ['create', 'add', 'new'], true) => 'create',
            $last === 'edit' => 'edit',
            in_array($last, ['show', 'view'], true) => 'show',
            $last === 'index' => 'list',
            str_contains($last, 'print') => 'print',
            default => 'page',
        };
    }

    protected function sibling(string $name, string $verb): string
    {
        $prefix = substr($name, 0, strrpos($name, '.'));

        if ($verb === 'index') {
            foreach (["{$prefix}.index", $prefix] as $candidate) {
                if (isset($this->pages[$candidate])) {
                    return $candidate;
                }
            }

            return $name;
        }

        return "{$prefix}.{$verb}";
    }

    protected function actions(array $buttons): array
    {
        return array_values(array_unique(array_filter($buttons, fn($b) => Lexicon::intentOf($b) !== null && mb_strlen($b) <= 35)));
    }

    protected function actionStep(string $intent, string $button): string
    {
        return match ($intent) {
            'create' => "اضغط زر «{$button}» وستظهر لك نافذة/نموذج الإدخال.",
            'edit' => "اضغط زر «{$button}» بجانب السجل المطلوب، ثم عدّل البيانات واحفظ التغييرات.",
            'delete' => "اضغط زر «{$button}» بجانب السجل المطلوب، ثم أكّد العملية في رسالة التأكيد.",
            'print' => "اضغط زر «{$button}» وستُفتح نافذة الطباعة.",
            'export' => "اضغط زر «{$button}» وسيتم تنزيل الملف على جهازك.",
            default => "اضغط زر «{$button}» ثم اتبع الخطوات الظاهرة على الشاشة.",
        };
    }

    protected function buttonFor(array $buttons, string $intent): ?string
    {
        foreach ($buttons as $button) {
            if (Lexicon::intentOf($button) === $intent && mb_strlen($button) <= 35) {
                return $button;
            }
        }

        return null;
    }

    protected function saveButton(array $buttons): ?string
    {
        foreach (array_reverse($buttons) as $button) {
            if (Lexicon::matchesAny($button, self::SAVE_WORDS) && mb_strlen($button) <= 30) {
                return $button;
            }
        }

        return null;
    }

    protected function hasEntity(string $text): bool
    {
        foreach (ArabicText::words($text) as $word) {
            foreach (Lexicon::concepts($word) as $concept) {
                if (!Lexicon::isIntent($concept)) {
                    return true;
                }
            }
        }

        return false;
    }

    protected function access(RouteItem $route): array
    {
        $access = ['any' => [], 'systems' => []];

        foreach ($route->gatherMiddleware() as $middleware) {
            if (!is_string($middleware)) {
                continue;
            }

            if (str_starts_with($middleware, 'perm:')) {
                $access['any'][] = explode('|', substr($middleware, 5));
            } elseif (str_starts_with($middleware, 'system:')) {
                $access['systems'][] = explode('|', substr($middleware, 7));
            }
        }

        return $access;
    }

    protected function split(string $html): array
    {
        $text = preg_replace('/<\s*(br|\/p|\/li|\/div|\/h\d|\/tr)\b[^>]*>/i', "\n", $html);
        $lines = preg_split('/\R+/u', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        $points = [];
        foreach ($lines as $line) {
            $line = ArabicText::clean(preg_replace('/^[\s\-–•*·▪●◦]*(?:\d+\s*[.)\-]\s*)?/u', '', $line));
            if ($line === '') {
                continue;
            }

            foreach (mb_strlen($line) > 220 ? preg_split('/(?<=[.؛!؟])\s+/u', $line) : [$line] as $part) {
                if (trim($part) !== '') {
                    $points[] = trim($part);
                }
            }
        }

        return $points;
    }

    protected function source(string $class, string $method): ?string
    {
        try {
            $reflection = new \ReflectionMethod($class, $method);
            $lines = file($reflection->getFileName());

            return implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
        } catch (\Throwable) {
            return null;
        }
    }

    protected function area(RouteItem $route): ?string
    {
        $name = $route->getName();

        if (!$name || !str_starts_with($route->uri(), 'admin') || preg_match(self::SKIP_ROUTES, $name)) {
            return null;
        }

        return self::AREA;
    }

    protected function skipped(string $component): bool
    {
        foreach (self::SKIP_COMPONENTS as $prefix) {
            if (str_starts_with($component, $prefix)) {
                return true;
            }
        }

        return false;
    }

    protected function humanize(string $name): string
    {
        return str_replace(['.', '_', '-'], ' ', substr($name, strpos($name, '.') + 1));
    }
}
