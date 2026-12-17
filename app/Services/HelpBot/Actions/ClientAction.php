<?php

namespace App\Services\HelpBot\Actions;

use App\Http\Controllers\Admin\ClientsController;
use App\Support\ActivityPermission;
use App\Support\ClientType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ClientAction extends Action
{
    protected const MIN_NAME_LENGTH = 2;

    protected const EMAIL_PATTERN = '/[\w.+\-]+@[\w\-]+\.[\w.\-]+/u';

    public function kind(): string
    {
        return 'client';
    }

    public function title(): string
    {
        return 'إضافة عميل جديد';
    }

    public function allowed(): ?string
    {
        return ActivityPermission::allowsAnywhere($this->user, 'clients', 'create')
            ? null
            : 'تحتاج صلاحية «إضافة العملاء» لإضافة عميل، تواصل مع مدير النظام.';
    }

    protected function fields(): array
    {
        return [
            'name' => [
                'label' => 'اسم العميل', 'required' => true,
                'question' => 'ما اسم العميل الكامل؟',
                'hint' => 'مثال: خالد عبدالله العتيبي',
            ],
            'type' => [
                'label' => 'نشاط العميل', 'required' => true,
                'question' => 'لأي نشاط يتبع العميل؟',
                'choices' => fn() => $this->typeChoices(),
            ],
            'mobile' => [
                'label' => 'رقم الجوال', 'required' => false, 'optional' => true,
                'question' => 'ما رقم جوال العميل؟',
                'hint' => 'أرقام فقط، من 7 إلى 15 رقماً.',
            ],
            'city' => [
                'label' => 'المدينة', 'required' => false, 'optional' => true,
                'question' => 'ما مدينة العميل؟',
            ],
            'email' => [
                'label' => 'البريد الإلكتروني', 'required' => false, 'optional' => true,
                'question' => 'ما البريد الإلكتروني للعميل؟',
            ],
            'national_id' => [
                'label' => 'رقم الهوية', 'required' => false, 'optional' => true,
                'question' => 'ما رقم هوية العميل؟',
            ],
        ];
    }

    protected function extract(string $text): void
    {
        if (!isset($this->values['name']) && ($name = Extract::name($text))) {
            $this->values['name'] = $name;
        }

        if (!isset($this->values['mobile']) && ($mobile = Extract::phone($text))) {
            $this->values['mobile'] = $mobile;
        }

        if (!isset($this->values['email']) && preg_match(self::EMAIL_PATTERN, $text, $match)) {
            $this->values['email'] = strtolower($match[0]);
        }
    }

    protected function parse(string $field, string $text, ?string $value): array
    {
        return match ($field) {
            'name' => $this->parseName($text),
            'type' => $this->parseType($text, $value),
            'mobile' => ($digits = Extract::digits($text)) ? ['set' => ['mobile' => $digits]] : ['error' => 'رقم الجوال يجب أن يتكون من 7 إلى 15 رقماً.'],
            'email' => preg_match(self::EMAIL_PATTERN, $text, $match) ? ['set' => ['email' => strtolower($match[0])]] : ['error' => 'اكتب بريداً إلكترونياً صحيحاً.'],
            'city', 'national_id' => ($clean = trim(preg_replace('/\s+/u', ' ', $text))) !== '' ? ['set' => [$field => $clean]] : ['error' => 'اكتب القيمة المطلوبة.'],
            default => [],
        };
    }

    protected function display(string $key): ?string
    {
        $value = $this->values[$key] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        return $key === 'type' ? ClientType::label($value) : (string) $value;
    }

    protected function submit(): array
    {
        $request = Request::create('/admin/clients/quick', 'POST', array_filter([
            'name' => $this->values['name'],
            'type' => $this->values['type'],
            'mobile' => $this->values['mobile'] ?? null,
            'city' => $this->values['city'] ?? null,
            'email' => $this->values['email'] ?? null,
            'national_id' => $this->values['national_id'] ?? null,
        ], fn($value) => $value !== null));
        $request->setUserResolver(fn() => $this->user);

        try {
            $created = app(ClientsController::class)->quickStore($request)->getData(true)['client'];
        } catch (HttpException $e) {
            return $this->message('لا يمكن تنفيذ هذه العملية', [$e->getMessage()], null, 'cancelled');
        }

        $link = Route::has('clients.show') ? ['url' => route('clients.show', $created['id']), 'label' => 'فتح ملف العميل'] : null;

        return $this->message('تمت إضافة العميل بنجاح', ['تم حفظ «' . $created['name'] . '» برقم ' . $created['id'] . '.'], $link);
    }

    protected function parseName(string $text): array
    {
        $name = Extract::name($text) ?? trim(preg_replace('/[\d\p{P}]+/u', ' ', preg_replace('/\s+/u', ' ', $text)));

        return mb_strlen($name) >= self::MIN_NAME_LENGTH ? ['set' => ['name' => $name]] : ['error' => 'اكتب اسم العميل بشكل صحيح.'];
    }

    protected function parseType(string $text, ?string $value): array
    {
        $allowed = array_column($this->typeChoices(), 'value');

        if ($value && in_array($value, $allowed, true)) {
            return ['set' => ['type' => $value]];
        }

        foreach ($this->typeChoices() as $choice) {
            if (str_contains($text, $choice['label'])) {
                return ['set' => ['type' => $choice['value']]];
            }
        }

        return ['error' => 'اختر نشاط العميل من القائمة.'];
    }

    protected function typeChoices(): array
    {
        $choices = [];

        foreach (ClientType::all() as $key => $label) {
            if (ActivityPermission::allows($this->user, 'clients', 'create', ActivityPermission::fromClientType($key))) {
                $choices[] = ['label' => $label, 'value' => $key];
            }
        }

        return $choices;
    }
}
