<?php

namespace App\Services\HelpBot;

class Lexicon
{
    public const INTENTS = ['create', 'edit', 'delete', 'print', 'export', 'search', 'view', 'send', 'transfer', 'pay', 'archive', 'restore', 'configure', 'import', 'count'];

    public const INTENT_LABELS = [
        'create' => 'إضافة', 'edit' => 'تعديل', 'delete' => 'حذف', 'print' => 'طباعة', 'export' => 'تصدير',
        'search' => 'بحث', 'view' => 'عرض', 'send' => 'إرسال', 'transfer' => 'تحويل', 'pay' => 'دفع',
        'archive' => 'أرشفة', 'restore' => 'استرجاع', 'configure' => 'إعداد', 'import' => 'استيراد', 'count' => 'عدد',
    ];

    public const CONCEPTS = [
        'create' => ['أضيف', 'اضيف', 'إضافة', 'اضافه', 'أضف', 'اضف', 'ضيف', 'يضيف', 'نضيف', 'تضيف', 'انشئ', 'أنشئ', 'إنشاء', 'انشاء', 'ينشئ', 'اعمل', 'أعمل', 'نعمل', 'يعمل', 'سوي', 'اسوي', 'أسوي', 'يسوي', 'نسوي', 'سجل', 'اسجل', 'أسجل', 'تسجيل', 'يسجل', 'ادخل', 'أدخل', 'إدخال', 'ادخال', 'جديد', 'جديدة', 'جديده', 'اصدر', 'أصدر', 'إصدار', 'اصدار', 'احجز', 'أحجز', 'حجز', 'اكتب', 'أكتب', 'كتابة', 'add', 'create', 'new', 'insert'],
        'edit' => ['عدل', 'أعدل', 'اعدل', 'تعديل', 'يعدل', 'نعدل', 'أغير', 'اغير', 'تغيير', 'يغير', 'حدث', 'أحدث', 'احدث', 'تحديث', 'صحح', 'أصحح', 'تصحيح', 'اعطي', 'أعطي', 'امنح', 'أمنح', 'منح', 'اعطاء', 'إعطاء', 'edit', 'update', 'change', 'modify'],
        'delete' => ['احذف', 'أحذف', 'حذف', 'يحذف', 'نحذف', 'امسح', 'أمسح', 'مسح', 'يمسح', 'الغي', 'ألغي', 'الغاء', 'إلغاء', 'شيل', 'اشيل', 'أشيل', 'ازيل', 'أزيل', 'إزالة', 'ازاله', 'delete', 'remove', 'cancel'],
        'print' => ['اطبع', 'أطبع', 'طباعة', 'طباعه', 'طبع', 'يطبع', 'نطبع', 'print'],
        'export' => ['صدر', 'تصدير', 'اكسل', 'إكسل', 'excel', 'export', 'تنزيل', 'نزل', 'انزل', 'حمل', 'احمل', 'تحميل', 'download', 'pdf'],
        'search' => ['ابحث', 'أبحث', 'بحث', 'يبحث', 'دور', 'ادور', 'أدور', 'القى', 'ألقى', 'الاقي', 'ألاقي', 'فلتر', 'فلترة', 'تصفية', 'search', 'find', 'filter'],
        'view' => ['اعرض', 'أعرض', 'عرض', 'استعراض', 'اشوف', 'أشوف', 'شوف', 'يشوف', 'اطلع', 'أطلع', 'اطلاع', 'تفاصيل', 'قائمة', 'view', 'show', 'list', 'see'],
        'send' => ['ارسل', 'أرسل', 'إرسال', 'ارسال', 'يرسل', 'ابعث', 'أبعث', 'بعث', 'send'],
        'transfer' => ['حول', 'أحول', 'احول', 'تحويل', 'يحول', 'transfer'],
        'pay' => ['ادفع', 'أدفع', 'دفع', 'يدفع', 'سداد', 'سدد', 'اسدد', 'أسدد', 'تسديد', 'دفعة', 'دفعات', 'قسط', 'أقساط', 'اقساط', 'تحصيل', 'حصل', 'pay', 'payment'],
        'archive' => ['ارشف', 'أرشف', 'أرشفة', 'ارشفه', 'أرشيف', 'ارشيف', 'archive'],
        'restore' => ['استرجع', 'أسترجع', 'استرجاع', 'استعادة', 'استعاده', 'ارجع', 'أرجع', 'restore'],
        'configure' => ['اعدادات', 'إعدادات', 'إعداد', 'اعداد', 'ضبط', 'اضبط', 'أضبط', 'تفعيل', 'فعل', 'افعل', 'أفعل', 'تعطيل', 'عطل', 'settings', 'setting', 'config'],
        'import' => ['استيراد', 'استورد', 'أستورد', 'رفع', 'ارفع', 'أرفع', 'import', 'upload'],

        'count' => ['كم', 'كام', 'قديش', 'شقد', 'عدد', 'اعداد', 'العدد', 'احصائيه', 'احصائية', 'إحصائية', 'احصائيات', 'إحصائيات', 'ارقام', 'أرقام', 'الارقام', 'الأرقام', 'حصيله', 'حصيلة', 'how many', 'count', 'total'],
        'sum' => ['اجمالي', 'إجمالي', 'الاجمالي', 'الإجمالي', 'مجموع', 'المجموع', 'قيمه', 'قيمة', 'مبلغ', 'مبالغ', 'المبالغ', 'sum', 'amount'],
        'revenue' => ['دخل', 'الدخل', 'ايراد', 'إيراد', 'ايرادات', 'إيرادات', 'مبيعات', 'المبيعات', 'مداخيل', 'فلوس', 'الفلوس', 'revenue', 'income', 'sales'],
        'invoice' => ['فاتورة', 'فاتوره', 'فواتير', 'الفاتورة', 'الفواتير', 'فاتورتي', 'invoice', 'invoices', 'bill'],
        'booking' => ['حجز', 'حجوزات', 'الحجز', 'الحجوزات', 'احجز', 'أحجز', 'booking', 'bookings', 'reservation'],
        'hall' => ['قاعة', 'قاعه', 'قاعات', 'القاعات', 'القاعة', 'hall', 'halls'],
        'chalet' => ['شاليه', 'شاليهات', 'الشاليهات', 'الشاليه', 'استراحة', 'استراحه', 'chalet', 'chalets'],
        'pool' => ['مسبح', 'مسابح', 'المسابح', 'المسبح', 'pool', 'pools'],
        'unit' => ['وحدة', 'وحده', 'وحدات', 'الوحدات', 'unit', 'units'],
        'client' => ['عميل', 'عملاء', 'العملاء', 'العميل', 'عميله', 'زبون', 'زبائن', 'client', 'clients', 'customer'],
        'contract' => ['عقد', 'عقود', 'العقود', 'العقد', 'contract', 'contracts'],
        'package' => ['باقة', 'باقه', 'باقات', 'الباقات', 'package', 'packages'],
        'event' => ['مناسبة', 'مناسبه', 'مناسبات', 'فرح', 'زفاف', 'حفل', 'event', 'events'],
        'addon' => ['اضافة', 'اضافات', 'إضافات', 'خدمات اضافية', 'addon', 'addons'],
        'quotation' => ['عرض سعر', 'عروض اسعار', 'عروض الأسعار', 'عرض الأسعار', 'quotation', 'quotations'],
        'calendar' => ['تقويم', 'التقويم', 'جدول الحجوزات', 'calendar'],
        'receivable' => ['ذمم', 'الذمم', 'مديونية', 'مديونيه', 'مستحقات', 'receivable', 'receivables'],
        'deposit' => ['عربون', 'عرابين', 'تأمين', 'تامين', 'deposit'],
        'treasury' => ['صندوق', 'صناديق', 'خزينة', 'خزينه', 'treasury'],
        'asset' => ['اصل', 'أصول', 'اصول', 'إهلاك', 'اهلاك', 'asset', 'assets'],
        'attendance' => ['حضور', 'انصراف', 'دوام', 'attendance'],
        'ticket' => ['تذكرة', 'تذاكر', 'دعم', 'ticket', 'tickets', 'support'],
        'backup' => ['نسخة احتياطية', 'نسخ احتياطية', 'باك اب', 'backup'],
        'bond' => ['سند', 'سندات', 'قبض', 'صرف', 'bond', 'bonds', 'receipt'],
        'voucher' => ['قيد', 'قيود', 'يومية', 'voucher', 'journal'],
        'user' => ['موظف', 'موظفين', 'الموظفين', 'مستخدم', 'مستخدمين', 'يوزر', 'user', 'users', 'employee'],
        'role' => ['صلاحية', 'صلاحيه', 'صلاحيات', 'دور', 'أدوار', 'ادوار', 'role', 'roles', 'permission', 'permissions'],
        'report' => ['تقرير', 'تقارير', 'report', 'reports'],
        'discount' => ['خصم', 'خصومات', 'تخفيض', 'discount'],
        'tax' => ['ضريبة', 'ضريبه', 'ضرائب', 'ضريبي', 'ضريبية', 'زكاة', 'زاتكا', 'zatca', 'tax', 'vat'],
        'account' => ['حساب', 'حسابات', 'محاسبة', 'محاسبه', 'شجرة', 'account', 'accounts', 'accounting'],
        'message' => ['واتساب', 'واتس', 'whatsapp', 'رسالة', 'رساله', 'رسائل', 'sms', 'تذكير'],
        'inventory' => ['مخزون', 'مخزن', 'مستودع', 'مستودعات', 'جرد', 'أصناف', 'اصناف', 'صنف', 'inventory', 'warehouse'],
        'supplier' => ['مورد', 'موردين', 'supplier', 'suppliers'],
        'purchase' => ['مشتريات', 'شراء', 'مشترى', 'purchase', 'purchases'],
        'salary' => ['راتب', 'رواتب', 'salary', 'salaries'],
        'vacation' => ['إجازة', 'اجازه', 'اجازة', 'إجازات', 'اجازات', 'vacation', 'leave'],
        'form' => ['نموذج', 'نماذج', 'إقرار', 'اقرار', 'موافقة', 'form', 'forms'],
        'group' => ['مجموعة', 'مجموعات', 'فئة', 'فئات', 'group', 'groups'],
        'method' => ['وسيلة', 'وسائل', 'طرق', 'طريقة', 'شبكة', 'مدى', 'كاش', 'نقدي', 'نقدا', 'method'],
        'expense' => ['مصروف', 'مصروفات', 'مصاريف', 'expense', 'expenses'],
        'bank' => ['بنك', 'بنوك', 'بنكي', 'bank'],
        'login' => ['دخول', 'الدخول', 'login', 'باسورد', 'كلمة', 'مرور', 'password'],
        'profile' => ['ملفي', 'الشخصي', 'بروفايل', 'profile'],
        'cost_center' => ['مركز', 'مراكز', 'تكلفة', 'cost'],
        'notification' => ['اشعار', 'إشعار', 'اشعارات', 'إشعارات', 'تنبيه', 'تنبيهات', 'notification'],
    ];

    public const STOPWORDS = [
        'كيف', 'كيفية', 'ان', 'أن', 'إن', 'انه', 'أنه', 'كيفيه', 'طريقة', 'طريقه', 'ماذا', 'ما', 'ماهي', 'ماهو', 'هي', 'هو', 'هل', 'من', 'في', 'على', 'علي', 'الى', 'إلى', 'الي', 'عن', 'مع', 'او', 'أو', 'ثم',
        'ممكن', 'يمكن', 'يمكنني', 'يمكنك', 'اقدر', 'أقدر', 'استطيع', 'أستطيع', 'نقدر', 'اريد', 'أريد', 'ابغى', 'أبغى', 'ابغي', 'ابي', 'أبي', 'ودي', 'بدي', 'عايز', 'حابب', 'محتاج', 'احتاج', 'أحتاج',
        'لو', 'سمحت', 'سمحتم', 'فضلك', 'رجاء', 'الرجاء', 'انا', 'أنا', 'احنا', 'نحن', 'لي', 'لنا', 'هذا', 'هذه', 'ذلك', 'التي', 'الذي', 'وين', 'اين', 'أين', 'فين', 'مكان', 'شلون', 'ايش', 'إيش', 'وش', 'شو', 'لماذا', 'ليش', 'متى',
        'يعني', 'اعرف', 'أعرف', 'افهم', 'أفهم', 'تعلم', 'اتعلم', 'أتعلم', 'هنا', 'هون', 'هذي', 'هاذي', 'هاي', 'دي', 'الشاشه', 'طيب', 'طب', 'تمام', 'اوكي', 'حسنا', 'ماشي', 'بعدين', 'وبعدين', 'ok', 'يوجد', 'توجد', 'موجود', 'موجوده', 'موجودة', 'هناك', 'فيه', 'عندكم', 'يتوفر', 'متوفر', 'متاح', 'ازاي', 'إزاي', 'بيانات', 'شي', 'شيء', 'اي', 'أي', 'كل', 'بعض', 'عند', 'عندي', 'لدي', 'داخل', 'خلال', 'عشان', 'علشان', 'لكي', 'حتى', 'بس', 'فقط', 'جدا', 'النظام', 'البرنامج', 'نظام', 'برنامج', 'شاشة', 'صفحة', 'صفحه',
        'how', 'to', 'do', 'i', 'a', 'an', 'the', 'can', 'where', 'what', 'is', 'in', 'of', 'for', 'my', 'please',
    ];

    public const GREETINGS = ['مرحبا', 'اهلا', 'أهلا', 'هلا', 'السلام', 'سلام', 'هاي', 'صباح', 'مساء', 'hello', 'hi', 'hey'];

    public const THANKS = ['شكرا', 'شكراً', 'مشكور', 'يعطيك', 'تسلم', 'ممتاز', 'thanks', 'thank'];

    protected static ?array $index = null;

    protected static ?array $stops = null;

    public static function index(): array
    {
        if (static::$index !== null) {
            return static::$index;
        }

        $index = [];
        foreach (self::CONCEPTS as $concept => $words) {
            foreach ($words as $word) {
                foreach (ArabicText::words($word) as $token) {
                    $index[$token][$concept] = true;
                    $index[ArabicText::stem($token)][$concept] = true;
                }
            }
        }

        return static::$index = array_map('array_keys', $index);
    }

    public static function isStopword(string $token): bool
    {
        static::$stops ??= array_flip(array_merge(...array_map(fn($w) => ArabicText::words($w), [...self::STOPWORDS, ...self::GREETINGS, ...self::THANKS, 'عليكم', 'الخير', 'جزيلا', 'الله'])));

        return isset(static::$stops[$token]);
    }

    public static function concepts(string $token): array
    {
        $index = static::index();

        return $index[$token] ?? $index[ArabicText::stem($token)] ?? [];
    }

    public static function isIntent(string $concept): bool
    {
        return in_array($concept, self::INTENTS, true);
    }

    public static function intentOf(string $text): ?string
    {
        foreach (ArabicText::words($text) as $token) {
            foreach (static::concepts($token) as $concept) {
                if (static::isIntent($concept)) {
                    return $concept;
                }
            }
        }

        return null;
    }

    public static function matchesAny(string $text, array $words): bool
    {
        $tokens = ArabicText::words($text);
        foreach ($words as $word) {
            foreach (ArabicText::words($word) as $w) {
                if (in_array($w, $tokens, true)) {
                    return true;
                }
            }
        }

        return false;
    }
}
