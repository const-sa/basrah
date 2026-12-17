<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\HelpBot\HelpBot;
use App\Services\HelpBot\KnowledgeBase;
use Illuminate\Console\Command;

class HelpBotCommand extends Command
{
    protected $signature = 'help-bot {question?} {--rebuild} {--test} {--user=} {--area=admin} {--page=} {--list}';

    protected $description = 'Build the help bot knowledge index, ask it a question, or run its regression tests';

    public function handle(KnowledgeBase $base, HelpBot $bot): int
    {
        if ($this->option('rebuild') || (!$this->argument('question') && !$this->option('test'))) {
            $base->forget();
            $data = $base->rebuild();
            $this->info('Indexed ' . count($data['docs']) . ' topics, ' . count($data['postings']) . ' terms.');

            if ($this->option('list')) {
                foreach ($data['docs'] as $doc) {
                    $this->line("[{$doc['id']}] {$doc['title']}");
                }
            }
        }

        $user = $this->option('user') ? User::findOrFail($this->option('user')) : User::query()->whereHas('role', fn($role) => $role->where('slug', 'super-admin'))->firstOrFail();

        if ($this->option('test')) {
            return $this->test($bot, $user);
        }

        if (!$question = $this->argument('question')) {
            return self::SUCCESS;
        }

        $answer = $bot->ask($question, $user, $this->option('area'), $this->option('page'));

        $this->info("{$answer['title']}  ({$answer['type']}, " . ($answer['score'] ?? '-') . ')');
        foreach ($answer['points'] ?? [] as $point) {
            $this->line('  • ' . $point);
        }
        foreach ($answer['fields'] ?? [] as $field) {
            $this->line('      - ' . $field['label'] . ($field['required'] ? ' (إجباري)' : ''));
        }
        foreach ($answer['options'] ?? [] as $option) {
            $this->line('  ? ' . $option['title']);
        }
        if ($answer['note'] ?? null) {
            $this->warn('  ! ' . $answer['note']);
        }
        if ($answer['tour'] ?? null) {
            $this->line('  Tour: ' . implode(' -> ', array_column($answer['tour'], 'say')));
        }
        foreach ($answer['related'] ?? [] as $related) {
            $this->line('  ~ ' . $related['title']);
        }

        return self::SUCCESS;
    }

    protected function test(HelpBot $bot, User $user): int
    {
        $cases = require base_path('tests/HelpBot/expectations.php');
        $area = $this->option('area');
        $failed = 0;
        $total = 0;

        $check = function (string $question, string $expected, array $answer) use (&$failed, &$total) {
            $total++;
            $actual = in_array($answer['type'], ['answer', 'data', 'table'], true) ? $answer['doc_id'] : $answer['type'];
            $ok = str_starts_with($expected, 'title:')
                ? in_array($answer['type'], ['answer', 'data', 'table'], true) && str_contains($answer['title'], substr($expected, 6))
                : $actual === $expected;

            if (!$ok) {
                $failed++;
                $this->error("FAIL {$question}  -> expected {$expected}, got {$actual} ({$answer['title']})");
            } else {
                $this->line("<fg=green>PASS</> {$question}");
            }
        };

        foreach ($cases['questions'] as [$question, $expected]) {
            $check($question, $expected, $bot->ask($question, $user, $area));
        }

        foreach ($cases['conversations'] as $conversation) {
            $context = null;
            foreach ($conversation as [$question, $expected]) {
                $answer = $bot->ask($question, $user, $area, null, $context);
                $check($question, $expected, $answer);
                $context = $answer['doc_id'] ?? $context;
            }
        }

        $manager = app(\App\Services\HelpBot\Actions\ActionManager::class);
        foreach ($cases['actions'] ?? [] as [$question, $expected]) {
            $total++;
            $actual = $manager->detect($question);
            if ($actual === $expected) {
                $this->line("<fg=green>PASS</> {$question} -> " . ($expected ?? 'no action'));
            } else {
                $failed++;
                $this->error("FAIL {$question}  -> expected " . ($expected ?? 'no action') . ", got " . ($actual ?? 'no action'));
            }
        }

        foreach ($cases['pages'] as [$question, $page, $expected]) {
            $check("{$question} @ {$page}", $expected, $bot->ask($question, $user, $area, $page));
        }

        $this->newLine();
        $failed
            ? $this->error("{$failed} of {$total} failed")
            : $this->info("All {$total} passed");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
