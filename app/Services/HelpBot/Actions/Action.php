<?php

namespace App\Services\HelpBot\Actions;

use App\Models\User;
use Illuminate\Validation\ValidationException;

abstract class Action
{
    public const CONFIRM = '__confirm';

    public const EDIT = '__edit';

    public const CANCEL = '__cancel';

    public const FIELD = '__field:';

    protected array $values = [];

    protected ?string $pending = null;

    protected array $meta = [];

    public function __construct(protected User $user)
    {
    }

    abstract public function kind(): string;

    abstract public function title(): string;

    abstract public function allowed(): ?string;

    abstract protected function fields(): array;

    abstract protected function extract(string $text): void;

    abstract protected function parse(string $field, string $text, ?string $value): array;

    abstract protected function submit(): array;

    public function load(array $state): static
    {
        $this->values = is_array($state['values'] ?? null) ? $state['values'] : [];
        $this->pending = is_string($state['pending'] ?? null) ? $state['pending'] : null;
        $this->meta = is_array($state['meta'] ?? null) ? $state['meta'] : [];

        return $this;
    }

    public function start(string $text, array $values = []): array
    {
        if ($denied = $this->allowed()) {
            return $this->message('لا يمكن تنفيذ هذه العملية', [$denied], null);
        }

        if ($blocked = $this->unsupported()) {
            return $blocked;
        }

        $this->values = array_merge($this->values, array_filter($values, fn($v) => $v !== null && $v !== ''));
        $this->extract($text);

        return $this->next($this->intro());
    }

    public function handle(string $text, ?string $value): array
    {
        if ($denied = $this->allowed()) {
            return $this->message('لا يمكن تنفيذ هذه العملية', [$denied], null);
        }

        if ($value === self::CANCEL || ($value === null && Extract::isCancel($text))) {
            return $this->message('تم إلغاء العملية', ['لم يتم حفظ أي شيء. إذا احتجت شيئاً آخر اكتب سؤالك.'], null, 'cancelled');
        }

        if ($value === '__resume') {
            return $this->pending ? $this->askField($this->pending) : $this->next();
        }

        if ($value === self::EDIT) {
            $choices = [];
            foreach ($this->fields() as $key => $field) {
                if ($this->active($key) && array_key_exists($key, $this->values)) {
                    $choices[] = ['label' => $field['label'], 'value' => self::FIELD . $key];
                }
            }

            return $this->ask('أي بيان تريد تعديله؟', [], $choices);
        }

        if ($value && str_starts_with($value, self::FIELD)) {
            $key = substr($value, strlen(self::FIELD));
            if (isset($this->fields()[$key])) {
                $this->forget($key);

                return $this->askField($key);
            }
        }

        if ($this->pending === null && ($value === self::CONFIRM || ($value === null && Extract::isYes($text)))) {
            return $this->save();
        }

        if ($this->pending !== null && $value === '__skip') {
            $this->values[$this->pending] = null;
            $this->pending = null;

            return $this->next();
        }

        if ($this->pending !== null) {
            $result = $this->parse($this->pending, $text, $value);

            if (isset($result['error']) && $value === null && $this->offTopic($text)) {
                return ['__pass' => true];
            }

            if (isset($result['error'])) {
                return $this->askField($this->pending, $result['error'], $result['choices'] ?? null);
            }

            foreach ($result['set'] ?? [] as $key => $val) {
                $this->values[$key] = $val;
            }

            if ($result['ask'] ?? null) {
                return $this->askField($this->pending, $result['ask'], $result['choices'] ?? null);
            }
        }

        if ($value === null) {
            $this->extract($text);
        }

        return $this->next();
    }

    protected function save(): array
    {
        if ($missing = $this->missing()) {
            return $this->askField($missing);
        }

        try {
            return $this->submit();
        } catch (ValidationException $e) {
            $errors = $e->errors();
            $first = array_key_first($errors);
            $field = $this->fieldFor($first);
            $message = $errors[$first][0] ?? 'البيانات غير صحيحة';

            if ($field) {
                $this->forget($field);

                return $this->askField($field, $message);
            }

            return $this->confirm([$message]);
        }
    }

    protected function next(array $intro = []): array
    {
        if ($missing = $this->missing()) {
            return $this->askField($missing, null, null, $intro);
        }

        return $this->confirm($intro);
    }

    protected function missing(): ?string
    {
        foreach ($this->fields() as $key => $field) {
            if ($this->active($key) && ($field['required'] ?? false) && !array_key_exists($key, $this->values)) {
                return $key;
            }
        }

        return null;
    }

    protected function active(string $key): bool
    {
        $field = $this->fields()[$key] ?? null;

        return $field && (!isset($field['when']) || ($field['when'])());
    }

    protected function askField(string $key, ?string $error = null, ?array $choices = null, array $intro = []): array
    {
        $field = $this->fields()[$key];
        $this->pending = $key;

        $lines = $intro;
        if ($error) {
            $lines[] = '' . $error;
        }

        return $this->ask($field['question'], $lines, $choices ?? (isset($field['choices']) ? ($field['choices'])() : []), $field['hint'] ?? null, $field['optional'] ?? false);
    }

    protected function ask(string $question, array $lines = [], array $choices = [], ?string $hint = null, bool $optional = false): array
    {
        if ($optional) {
            $choices[] = ['label' => 'تخطي', 'value' => '__skip'];
        }

        return [
            'type' => 'action',
            'title' => $this->title(),
            'points' => [...$lines, $question],
            'hint' => $hint,
            'choices' => $choices,
            'summary' => $this->summary(),
            'buttons' => [['label' => 'إلغاء العملية', 'value' => self::CANCEL, 'style' => 'ghost']],
            'action' => $this->state(),
            'doc_id' => null,
            'score' => null,
            'related' => [],
        ];
    }

    protected function confirm(array $lines = []): array
    {
        $this->pending = null;

        return [
            'type' => 'action',
            'title' => $this->title(),
            'points' => [...$lines, 'راجع البيانات التالية ثم اضغط «تأكيد وحفظ»:'],
            'hint' => null,
            'choices' => [],
            'summary' => $this->summary(),
            'confirm' => true,
            'buttons' => [
                ['label' => 'تأكيد وحفظ', 'value' => self::CONFIRM, 'style' => 'primary'],
                ['label' => 'تعديل', 'value' => self::EDIT, 'style' => 'outline'],
                ['label' => 'إلغاء', 'value' => self::CANCEL, 'style' => 'ghost'],
            ],
            'action' => $this->state(),
            'doc_id' => null,
            'score' => null,
            'related' => [],
        ];
    }

    protected function message(string $title, array $lines, ?array $link, string $status = 'done', array $next = []): array
    {
        return [
            'type' => 'action',
            'status' => $status,
            'title' => $title,
            'points' => $lines,
            'choices' => [],
            'summary' => $status === 'done' ? $this->summary() : [],
            'buttons' => [],
            'link' => $link,
            'next' => $next,
            'action' => null,
            'doc_id' => null,
            'score' => null,
            'related' => [],
        ];
    }

    protected function summary(): array
    {
        $rows = [];
        foreach ($this->fields() as $key => $field) {
            if ($this->active($key) && array_key_exists($key, $this->values) && ($label = $this->display($key)) !== null) {
                $rows[] = ['field' => $key, 'label' => $field['label'], 'value' => $label];
            }
        }

        return $rows;
    }

    protected function display(string $key): ?string
    {
        $value = $this->values[$key] ?? null;

        return $value === null || $value === '' ? null : (string) $value;
    }

    protected function forget(string $key): void
    {
        unset($this->values[$key]);
        foreach ($this->fields()[$key]['clears'] ?? [] as $dependent) {
            unset($this->values[$dependent]);
        }
    }

    protected function fieldFor(string $error): ?string
    {
        foreach ($this->fields() as $key => $field) {
            if ($key === $error || in_array($error, $field['errors'] ?? [], true)) {
                return $key;
            }
        }

        return null;
    }

    protected function offTopic(string $text): bool
    {
        $words = \App\Services\HelpBot\ArabicText::words($text);
        $markers = ['كيف', 'وين', 'فين', 'كم', 'اعرض', 'وريني', 'ورني', 'مين', 'اشوف', 'شرح', 'اشرح', 'ايش', 'وش', 'ماذا', 'لماذا', 'هل', 'عدد', 'اجمالي'];

        return count($words) >= 2 && (bool) array_intersect($words, $markers);
    }

    protected function intro(): array
    {
        return [];
    }

    protected function unsupported(): ?array
    {
        return null;
    }

    public function state(): array
    {
        return ['kind' => $this->kind(), 'values' => $this->values, 'pending' => $this->pending, 'meta' => $this->meta];
    }
}
