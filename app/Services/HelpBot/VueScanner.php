<?php

namespace App\Services\HelpBot;

class VueScanner
{
    protected const MAX_DEPTH = 3;

    protected const SKIP_DIRS = ['/components/ui/', '/components/charts/', '/components/icons/', '/components/help-bot/', '/layouts/'];

    protected const MESSAGES_FILE = 'js/i18n/messages.ts';

    protected static ?array $messages = null;

    protected array $files = [];

    public static function translate(string $key): string
    {
        $line = self::messages()[$key] ?? null;

        if ($line !== null) {
            return $line;
        }

        return str_contains($key, '.') && !str_contains($key, ' ') ? str_replace('_', ' ', substr($key, strrpos($key, '.') + 1)) : $key;
    }

    protected static function messages(): array
    {
        if (self::$messages !== null) {
            return self::$messages;
        }

        $file = resource_path(self::MESSAGES_FILE);
        $source = is_file($file) ? (string) file_get_contents($file) : '';
        $start = (int) strpos($source, 'ar: {');
        $end = strpos($source, 'en: {') ?: strlen($source);
        $block = substr($source, $start, $end - $start);

        preg_match_all('/\'([\w.]+)\':\s*\'((?:[^\'\\\\]|\\\\.)*)\'/u', $block, $pairs, PREG_SET_ORDER);

        return self::$messages = array_column(array_map(fn($pair) => [$pair[1], stripslashes($pair[2])], $pairs), 1, 0);
    }

    public function scanPage(string $component): ?array
    {
        $file = resource_path('js/pages/' . $component . '.vue');

        if (!is_file($file)) {
            return null;
        }

        $info = $this->scan($file, 0, []);
        $info['component'] = $component;

        return $info;
    }

    protected function scan(string $file, int $depth, array $seen): array
    {
        $seen[] = $file;
        $data = $this->files[$file] ??= $this->parse($file);

        $info = [
            'heading' => $data['heading'],
            'headings' => $data['headings'],
            'fields' => $data['fields'],
            'buttons' => $data['buttons'],
            'links' => $data['links'],
            'hints' => $data['hints'],
        ];

        if ($depth >= self::MAX_DEPTH) {
            return $info;
        }

        foreach ($data['imports'] as $child) {
            if (in_array($child, $seen, true)) {
                continue;
            }

            $sub = $this->scan($child, $depth + 1, $seen);
            $seen[] = $child;
            $info['heading'] ??= $sub['heading'];
            foreach (['headings', 'fields', 'buttons', 'links', 'hints'] as $key) {
                $info[$key] = array_merge($info[$key], $sub[$key]);
            }
        }

        $info['fields'] = $this->unique($info['fields'], 'label');
        $info['buttons'] = array_values(array_unique($info['buttons']));
        $info['headings'] = array_values(array_unique($info['headings']));
        $info['hints'] = array_values(array_unique($info['hints']));

        return $info;
    }

    protected function parse(string $file): array
    {
        $source = (string) file_get_contents($file);
        $template = $this->template($source);
        $template = preg_replace('/<!--.*?-->/s', '', $template);
        $template = preg_replace('/<(\w[\w-]*)\b[^>]*\bv-else(?:-if)?\b[^>]*>.*?<\/\1>/s', '', $template);

        return [
            'heading' => $this->heading($template),
            'headings' => $this->headings($template),
            'fields' => $this->fields($template),
            'buttons' => array_column($this->clickables($template), 'text'),
            'links' => array_values(array_filter($this->clickables($template), fn($c) => $c['route'] || $c['href'])),
            'hints' => $this->hints($template),
            'imports' => $this->imports($source, $file),
        ];
    }

    protected function template(string $source): string
    {
        $start = strpos($source, '<template');
        $end = strrpos($source, '</template>');

        if ($start === false || $end === false) {
            return '';
        }

        return substr($source, $start, $end - $start);
    }

    protected function imports(string $source, string $file): array
    {
        preg_match_all('/import\s+\w+\s+from\s+[\'"]([^\'"]+\.vue)[\'"]/', $source, $matches);

        $files = [];
        foreach ($matches[1] as $path) {
            $resolved = str_starts_with($path, '@/')
                ? resource_path('js/' . substr($path, 2))
                : (str_starts_with($path, '.') ? dirname($file) . '/' . $path : null);

            if (!$resolved || !($real = realpath($resolved))) {
                continue;
            }

            $normalized = str_replace('\\', '/', $real);
            if (!str_contains($normalized, '/js/pages/') && !str_contains($normalized, '/js/components/')) {
                continue;
            }

            foreach (self::SKIP_DIRS as $skip) {
                if (str_contains($normalized, $skip)) {
                    continue 2;
                }
            }

            $files[] = $real;
        }

        return array_values(array_unique($files));
    }

    public function expression(string $expr): ?string
    {
        $expr = trim($expr);

        if (preg_match('/^\$?t\(\s*([\'"])(.+?)\1/s', $expr, $m) || preg_match('/^(?:__|trans|\$tc)\(\s*([\'"])(.+?)\1/s', $expr, $m)) {
            return self::translate($m[2]);
        }

        if (preg_match('/^([\'"`])([^\'"`{}$]*)\1$/s', $expr, $m)) {
            return $m[2];
        }

        if (preg_match('/^[^?]+\?\s*(.+?)\s*:\s*(.+)$/s', $expr, $m)) {
            return $this->expression($m[1]) ?? $this->expression($m[2]);
        }

        return null;
    }

    public function text(string $html): string
    {
        $html = preg_replace_callback('/\{\{(.*?)\}\}/s', fn($m) => ' ' . ($this->expression($m[1]) ?? '') . ' ', $html);
        $html = preg_replace('/<(?:[^>"]|"[^"]*")*>/s', ' ', $html);

        return preg_replace('/^[\s:*\-|،,]+|[\s:*\-|،,]+$/u', '', ArabicText::clean($html));
    }

    protected function attribute(string $attrs, string $name): ?string
    {
        if (preg_match('/(?:^|\s):' . $name . '="([^"]*)"/', $attrs, $m)) {
            return $this->expression(html_entity_decode($m[1], ENT_QUOTES));
        }

        if (preg_match('/(?:^|\s)' . $name . '="([^"]*)"/', $attrs, $m)) {
            return trim($m[1]);
        }

        return null;
    }

    protected function usable(?string $text, int $max = 60): bool
    {
        return $text !== null && $text !== '' && mb_strlen($text) <= $max && preg_match('/\p{L}{2,}/u', $text) && !str_contains($text, '{') && !str_contains($text, '=>');
    }

    protected function heading(string $template): ?string
    {
        if (preg_match('/<h[1-6]\b[^>]*main-heading[^>]*>(.*?)<\/h[1-6]>/s', $template, $m) && $this->usable($text = $this->text($m[1]), 80)) {
            return $text;
        }

        if (preg_match('/<Head\b[^>]*(?<![:\w-])title="([^"]+)"/', $template, $m) && $this->usable($m[1], 80)) {
            return $m[1];
        }

        if (preg_match('/<Head\b[^>]*:title="([^"]+)"/', $template, $m) && $this->usable($title = (string) $this->expression(html_entity_decode($m[1], ENT_QUOTES)), 80)) {
            return $title;
        }

        return $this->headings($template)[0] ?? null;
    }

    protected function headings(string $template): array
    {
        preg_match_all('/<h[1-6]\b[^>]*>(.*?)<\/h[1-6]>/s', $template, $matches);

        return array_values(array_unique(array_filter(array_map(fn($h) => $this->text($h), $matches[1]), fn($t) => $this->usable($t, 80))));
    }

    protected function fields(string $template): array
    {
        $fields = [];

        preg_match_all('/<label\b([^>]*)>(.*?)<\/label>/s', $template, $labels, PREG_SET_ORDER);
        foreach ($labels as [, $attrs, $inner]) {
            $text = $this->text($inner);
            if ($this->usable($text)) {
                $fields[] = ['label' => $text, 'required' => (bool) preg_match('/text-danger|required|\*/', $inner . $attrs)];
            }
        }

        preg_match_all('/<([A-Z][\w-]*|input|textarea|select)\b((?:[^>"]|"[^"]*")*)>/s', $template, $inputs, PREG_SET_ORDER);
        foreach ($inputs as [, $tag, $attrs]) {
            $label = $this->attribute($attrs, 'label') ?? $this->attribute($attrs, 'placeholder');
            if ($this->usable($label) && !preg_match('/^(?:\.\.\.|ابحث|بحث|search)/u', $label)) {
                $fields[] = ['label' => $label, 'required' => (bool) preg_match('/(?:^|\s)(?::required="true"|required)(?:\s|$|=)/', $attrs)];
            }
        }

        return $this->unique($fields, 'label');
    }

    protected function clickables(string $template): array
    {
        $items = [];

        preg_match_all('/<(button|a|Link|NavLink|RouterLink|router-link)\b((?:[^>"]|"[^"]*")*)>(.*?)<\/\1>/s', $template, $matches, PREG_SET_ORDER);
        foreach ($matches as [, $tag, $attrs, $inner]) {
            $text = $this->text($inner);
            if (!$this->usable($text, 45)) {
                $text = $this->attribute($attrs, 'title') ?? '';
            }

            $text = (string) preg_replace('/\s*جار[\x{064B}-\x{0652}]?ي?\s.*$/u', '', $text);
            $text = implode(' ', array_unique(preg_split('/\s+/u', (string) preg_replace('/[\s.…]+$/u', '', $text)) ?: []));

            if (!$this->usable($text, 45)) {
                continue;
            }

            preg_match('/route\(\s*[\'"]([\w.\-]+)[\'"]/', $attrs, $route);
            preg_match('/(?:href|to)="(\/[^"?#]*)"/', $attrs, $href);

            $items[] = ['text' => $text, 'route' => $route[1] ?? null, 'href' => $href[1] ?? null];
        }

        return $items;
    }

    protected function hints(string $template): array
    {
        preg_match_all('/<(?:small|p|div)\b[^>]*(?:text-muted|alert-info|hint|help)[^>]*>(.*?)<\/(?:small|p|div)>/s', $template, $matches);

        return array_values(array_filter(array_map(fn($h) => $this->text($h), $matches[1]), fn($t) => $this->usable($t, 160) && mb_strlen($t) >= 12 && !preg_match('/جار[يى]|\.\.\.|…|من أصل|لا [يت]وجد|^لا /u', $t)));
    }

    protected function unique(array $items, string $key): array
    {
        $out = [];
        foreach ($items as $item) {
            $id = ArabicText::normalize($item[$key]);
            if (!isset($out[$id])) {
                $out[$id] = $item;
            } elseif ($item['required']) {
                $out[$id]['required'] = true;
            }
        }

        return array_values($out);
    }
}
