<?php

return [
    'questions' => [
        ['كيف احجز قاعة', 'p:bookings.halls.create'],
        ['وين تقويم الشاليهات', 'p:calendar.chalets'],
        ['ذمم العملاء', 'p:receivables.index'],
        ['كم حجز اليوم', 'd:bookings_count'],
        ['اجمالي المبيعات هذا الشهر', 'd:sales_total'],
        ['كم عميل عندي', 'd:clients'],
    ],
    'conversations' => [],
    'actions' => [
        ['اضف عميل اسمه خالد جواله 0501234567', 'client'],
        ['سجل عميل جديد', 'client'],
        ['كيف اضيف عميل', null],
        ['كم عميل عندي', null],
        ['احجز قاعة', null],
    ],
    'pages' => [],
];
