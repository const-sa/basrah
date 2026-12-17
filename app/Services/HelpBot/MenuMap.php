<?php

namespace App\Services\HelpBot;

use Illuminate\Support\Facades\Route;

class MenuMap
{
    public const AREA = 'admin';

    protected const NAVIGATION_FILE = 'js/composables/useNavigation.ts';

    protected const ITEM_PATTERN = '/\{\s*(?:\/\/[^\n]*\n\s*)*title:\s*t\(\s*\'([\w.]+)\'\s*\)\s*,\s*href:\s*\'([^\']+)\'/';

    public function build(): array
    {
        $source = $this->read(self::NAVIGATION_FILE);
        $items = $this->items($source);
        $routes = $this->routesByPath();
        $menu = [];
        $labelCount = array_count_values(array_column($items, 'label'));

        foreach ($items as $item) {
            $route = str_starts_with($item['href'], '/') ? ($routes[trim($item['href'], '/')] ?? null) : null;

            if (!$route || isset($menu[$route])) {
                continue;
            }

            $group = $item['parent'] !== null ? $items[$item['parent']]['label'] : null;
            $menu[$route] = [
                'area' => self::AREA,
                'route' => $route,
                'label' => $item['label'],
                'title' => $group && $group !== $item['label'] && $labelCount[$item['label']] > 1 ? "{$item['label']} - {$group}" : $item['label'],
                'group' => $group,
                'permission' => $item['permission'],
            ];
        }

        return $menu;
    }

    protected function items(string $source): array
    {
        preg_match_all(self::ITEM_PATTERN, $source, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        $items = [];
        foreach ($matches as $match) {
            $start = $match[0][1];
            $end = $this->closingBrace($source, $start);
            $body = substr($source, $start, $end - $start);
            $ownBody = preg_replace('/children:\s*\[.*$/s', '', $body);

            $items[] = [
                'label' => $this->label($match[1][0]),
                'href' => $match[2][0],
                'start' => $start,
                'end' => $end,
                'permission' => preg_match('/perm:\s*\'([\w.]+)\'/', $ownBody, $perm) ? $perm[1] : null,
                'parent' => null,
            ];
        }

        foreach ($items as $index => $item) {
            $parent = null;
            foreach ($items as $candidateIndex => $candidate) {
                $encloses = $candidate['start'] < $item['start'] && $candidate['end'] > $item['end'];
                if ($encloses && ($parent === null || $candidate['start'] > $items[$parent]['start'])) {
                    $parent = $candidateIndex;
                }
            }
            $items[$index]['parent'] = $parent;
        }

        return $items;
    }

    protected function closingBrace(string $source, int $from): int
    {
        $depth = 0;
        $length = strlen($source);

        for ($i = $from; $i < $length; $i++) {
            if ($source[$i] === '{') {
                $depth++;
            } elseif ($source[$i] === '}' && --$depth === 0) {
                return $i + 1;
            }
        }

        return $length;
    }

    protected function label(string $key): string
    {
        return VueScanner::translate($key);
    }

    protected function routesByPath(): array
    {
        $routes = [];

        foreach (Route::getRoutes() as $route) {
            if ($route->getName() && in_array('GET', $route->methods(), true)) {
                $routes[trim($route->uri(), '/')] ??= $route->getName();
            }
        }

        return $routes;
    }

    protected function read(string $path): string
    {
        $file = resource_path($path);

        return is_file($file) ? (string) file_get_contents($file) : '';
    }
}
