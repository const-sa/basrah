<?php

namespace App\Services\HelpBot\Actions;

use App\Models\User;
use App\Services\HelpBot\ArabicText;

class ActionManager
{
    protected const KINDS = ['client' => ClientAction::class];

    protected const HOWTO = ['كيف', 'كيفيه', 'طريقه', 'ازاي', 'شلون', 'وين', 'فين', 'اين', 'خطوات', 'اشرح', 'شرح', 'هل', 'كم', 'عدد', 'اعرض', 'وريني', 'ورني', 'اظهر', 'مين', 'قائمه', 'كشف', 'اسماء'];

    protected const VERBS = ['سجل', 'سجلي', 'سجللي', 'اضف', 'ضيف', 'ضيفي', 'اضيف', 'نضيف', 'احجز', 'احجزي', 'احجزلي', 'نحجز', 'اعمل', 'اعملي', 'سوي', 'اسوي', 'سويلي', 'انشئ', 'افتح', 'ابي اسجل', 'ابغى اسجل', 'اريد تسجيل', 'add', 'register'];

    public function detect(string $text): ?string
    {
        $normalized = ' ' . ArabicText::normalize($text) . ' ';

        foreach (self::HOWTO as $word) {
            if (str_contains($normalized, ' ' . ArabicText::normalize($word) . ' ')) {
                return null;
            }
        }

        $verb = false;
        foreach (self::VERBS as $candidate) {
            if (str_contains($normalized, ' ' . ArabicText::normalize($candidate) . ' ')) {
                $verb = true;
                break;
            }
        }

        if (!$verb) {
            return null;
        }

        return preg_match('/\s(?:عميل|عميله|العميل|العميله|زبون|زبونه)\s/u', $normalized) ? 'client' : null;
    }

    public function start(string $kind, string $text, User $user, array $values = []): ?array
    {
        $class = self::KINDS[$kind] ?? null;

        return $class ? (new $class($user))->start($text, $values) : null;
    }

    public function handle(array $state, string $text, ?string $value, User $user): ?array
    {
        $class = self::KINDS[$state['kind'] ?? ''] ?? null;

        return $class ? (new $class($user))->load($state)->handle($text, $value) : null;
    }
}
