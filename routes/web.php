<?php

use App\Http\Controllers\Admin\AccountingController;
use App\Http\Controllers\Admin\AccountingSettingsController;
use App\Http\Controllers\Admin\AddonsController;
use App\Http\Controllers\Admin\ArchiveController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BackupsController;
use App\Http\Controllers\Admin\BankReconciliationController;
use App\Http\Controllers\Admin\BookingsController;
use App\Http\Controllers\Admin\BookingTimesController;
use App\Http\Controllers\Admin\ChaletBookingsController;
use App\Http\Controllers\Admin\ChaletCalendarController;
use App\Http\Controllers\Admin\ChaletContractTemplateController;
use App\Http\Controllers\Admin\CitiesController;
use App\Http\Controllers\Admin\ClientsController;
use App\Http\Controllers\Admin\ContractsController;
use App\Http\Controllers\Admin\ContractTemplatesController;
use App\Http\Controllers\Admin\CostCentersController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DemoAccountsController;
use App\Http\Controllers\Admin\DepartmentsController;
use App\Http\Controllers\Admin\EventTypesController;
use App\Http\Controllers\Admin\ExpensesController;
use App\Http\Controllers\Admin\FacilitiesController;
use App\Http\Controllers\Admin\FinancialReportsController;
use App\Http\Controllers\Admin\FixedAssetsController;
use App\Http\Controllers\Admin\GeneralSettingsController;
use App\Http\Controllers\Admin\HallBookingsController;
use App\Http\Controllers\Admin\HallCalendarController;
use App\Http\Controllers\Admin\HallContractTemplateController;
use App\Http\Controllers\Admin\HallMonthCalendarController;
use App\Http\Controllers\Admin\HelpBotPageController;
use App\Http\Controllers\API\HelpBotController;
use App\Http\Controllers\Admin\HrController;
use App\Http\Controllers\Admin\ItemGroupsController;
use App\Http\Controllers\Admin\ItemsController;
use App\Http\Controllers\Admin\MeasureUnitsController;
use App\Http\Controllers\Admin\NotificationsController;
use App\Http\Controllers\Admin\NotificationTemplatesController;
use App\Http\Controllers\Admin\PackagesController;
use App\Http\Controllers\Admin\PaymentMethodsController;
use App\Http\Controllers\Admin\PosController;
use App\Http\Controllers\Admin\PricingController;
use App\Http\Controllers\Admin\PurchaseController;
use App\Http\Controllers\Admin\QuotationController;
use App\Http\Controllers\Admin\ReceivablesController;
use App\Http\Controllers\Admin\ReportsController;
use App\Http\Controllers\Admin\RevenueAccountsController;
use App\Http\Controllers\Admin\RevenuesController;
use App\Http\Controllers\Admin\RevenueStatementController;
use App\Http\Controllers\Admin\RolesController;
use App\Http\Controllers\Admin\SalesController;
use App\Http\Controllers\Admin\SearchController;
use App\Http\Controllers\Admin\SectionHubController;
use App\Http\Controllers\Admin\StockIssuesController;
use App\Http\Controllers\Admin\SuppliersController;
use App\Http\Controllers\Admin\SystemUpdateController;
use App\Http\Controllers\Admin\TaxSettingsController;
use App\Http\Controllers\Admin\TicketsController;
use App\Http\Controllers\Admin\UnitsController;
use App\Http\Controllers\Admin\UnitWorkspaceController;
use App\Http\Controllers\Admin\UsersController;
use App\Http\Controllers\Admin\WhatsappAccountsController;
use App\Http\Controllers\Admin\WhatsappLogController;
use App\Http\Controllers\Admin\WhatsappSettingsController;
use App\Http\Controllers\Site\OnlineBookingController;
use App\Http\Controllers\Site\SiteController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| الواجهة العامة والحجز أونلاين (§12)
|--------------------------------------------------------------------------
| مسارات بلا مصادقة يصلها الزائر. مقيَّدة بمعدّل طلبات لأنها الوجه المكشوف
| للنظام: نموذج حجزٍ مفتوح بلا حدّ يُملأ آليًا فيقفل التقويم بحجوزات وهمية.
*/
Route::get('/', [SiteController::class, 'home'])->name('home');
Route::get('units/{unit}', [SiteController::class, 'unit'])->name('site.unit');

Route::get('book/{unit}', [OnlineBookingController::class, 'create'])->name('site.book');
Route::post('book/{unit}/quote', [OnlineBookingController::class, 'quote'])
    ->middleware('throttle:30,1')->name('site.book.quote');
Route::post('book/{unit}', [OnlineBookingController::class, 'store'])
    ->middleware('throttle:8,1')->name('site.book.store');
Route::get('booking/{reference}', [OnlineBookingController::class, 'show'])->name('site.booking.show');

Route::prefix('admin')->middleware(['auth', 'verified'])->group(function () {
    // The permission is checked inside: /admin is the front door, and a role
    // without the dashboard is forwarded to its first screen, not refused.
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('api/search', [SearchController::class, 'index'])->name('api.search');

    Route::prefix('help-bot/api')->middleware('throttle:120,1')->controller(HelpBotController::class)->group(function () {
        Route::get('welcome', 'welcome')->name('help-bot.welcome');
        Route::get('typeahead', 'typeahead')->name('help-bot.typeahead');
        Route::get('browse', 'browse')->name('help-bot.browse');
        Route::post('ask', 'ask')->name('help-bot.ask');
        Route::post('feedback/{log}', 'feedback')->whereNumber('log')->name('help-bot.feedback');
    });

    Route::prefix('help-bot')->middleware('perm:settings.edit')->controller(HelpBotPageController::class)->group(function () {
        Route::get('/', 'index')->name('help-bot.index');
        Route::get('topics', 'topics')->name('help-bot.topics');
        Route::post('preview', 'preview')->name('help-bot.preview');
        Route::post('aliases', 'storeAlias')->name('help-bot.aliases.store');
        Route::delete('aliases/{alias}', 'destroyAlias')->name('help-bot.aliases.destroy');
        Route::post('questions/{question}/ignore', 'ignore')->name('help-bot.questions.ignore');
        Route::post('rebuild', 'rebuild')->name('help-bot.rebuild');
    });

    // مركز التقارير — تقارير الحجوزات والمالية والموظفين (§12)
    Route::get('reports', [ReportsController::class, 'index'])->middleware('perm:reports.view')->name('reports.index');
    // التصدير قبل مسار العرض كي لا تُفسَّر «export» مفتاحَ تقرير
    Route::get('reports/{report}/export', [ReportsController::class, 'export'])->middleware('perm:reports.export')->name('reports.export');
    Route::get('reports/{report}', [ReportsController::class, 'show'])->middleware('perm:reports.view')->name('reports.show');

    // فكرة المشروع (صفحة تعريفية عامة لكل مستخدم مسجّل)
    Route::get('about', fn () => Inertia::render('admin/About'))->name('about.index');

    // الإشعارات — every route below touches the signed-in user's own rows only.
    Route::get('notifications', [NotificationsController::class, 'index'])->middleware('perm:notifications.view')->name('notifications.index');
    // The fixed paths first, so neither is read as a notification id.
    Route::patch('notifications/read-all', [NotificationsController::class, 'markAllRead'])->middleware('perm:notifications.view')->name('notifications.read_all');
    Route::delete('notifications/clear', [NotificationsController::class, 'clear'])->middleware('perm:notifications.view')->name('notifications.clear');

    // مكتبة الإشعارات (قوالب قابلة للإرسال للعملاء)
    Route::get('notifications/library', [NotificationTemplatesController::class, 'index'])->middleware('perm:notifications.view')->name('notifications.library');
    Route::post('notifications/library', [NotificationTemplatesController::class, 'store'])->middleware('perm:notifications.create')->name('notifications.library.store');
    // مفتاح الإرسال التلقائي للترحيب — مع قالبه لا في شاشة البوابة.
    Route::post('notifications/library/welcome', [NotificationTemplatesController::class, 'welcome'])->middleware('perm:notifications.edit')->name('notifications.library.welcome');
    Route::put('notifications/library/{template}', [NotificationTemplatesController::class, 'update'])->middleware('perm:notifications.edit')->name('notifications.library.update');
    Route::delete('notifications/library/{template}', [NotificationTemplatesController::class, 'destroy'])->middleware('perm:notifications.delete')->name('notifications.library.destroy');
    Route::post('notifications/library/{template}/send', [NotificationTemplatesController::class, 'send'])->middleware('perm:notifications.send')->name('notifications.library.send');

    // After the library's paths, so "library" is not read as a notification id.
    // Opening is a GET because it navigates to the record; the read mark is
    // what opening it means, not a separate act.
    Route::get('notifications/{notification}/read', [NotificationsController::class, 'read'])->middleware('perm:notifications.view')->name('notifications.read');
    Route::delete('notifications/{notification}', [NotificationsController::class, 'destroy'])->middleware('perm:notifications.view')->name('notifications.destroy');

    /*
    |--------------------------------------------------------------------------
    | نظام الحجوزات
    |--------------------------------------------------------------------------
    | الوسيط system:halls|chalets يحرس النشاطين، ثم تفصل صلاحية الإجراء داخلهما.
    */
    Route::middleware('system:halls|chalets')->group(function () {
        // The approved contract forms — before units/{type?} so they are not read as a type
        Route::get('units/contract-template', [HallContractTemplateController::class, 'show'])->middleware('perm:hall_contract_template.view')->name('units.contract_template');
        Route::put('units/contract-template', [HallContractTemplateController::class, 'update'])->middleware('perm:hall_contract_template.edit')->name('units.contract_template.update');
        Route::post('units/contract-template/reset', [HallContractTemplateController::class, 'reset'])->middleware('perm:hall_contract_template.edit')->name('units.contract_template.reset');

        // The chalets' daily-rental form
        Route::get('units/chalet-contract-template', [ChaletContractTemplateController::class, 'show'])->middleware('perm:chalet_contract_template.view')->name('units.chalet_contract_template');
        Route::put('units/chalet-contract-template', [ChaletContractTemplateController::class, 'update'])->middleware('perm:chalet_contract_template.edit')->name('units.chalet_contract_template.update');
        Route::post('units/chalet-contract-template/reset', [ChaletContractTemplateController::class, 'reset'])->middleware('perm:chalet_contract_template.edit')->name('units.chalet_contract_template.reset');

        // الوحدات والأقسام
        // شاشة واحدة بثلاث مداخل: القاعات، الشاليهات، والكل — يفصلها المقطع {type}
        Route::get('units/{type?}', [UnitsController::class, 'index'])->where('type', 'halls|chalets')->middleware('perm:halls.view|chalets.view')->name('units.index');
        Route::post('units', [UnitsController::class, 'store'])->middleware('perm:halls.create|chalets.create')->name('units.store');
        Route::put('units/{unit}', [UnitsController::class, 'update'])->middleware('perm:halls.edit|chalets.edit')->name('units.update');
        Route::patch('units/{unit}/toggle', [UnitsController::class, 'toggle'])->middleware('perm:halls.edit|chalets.edit')->name('units.toggle');
        // رفع الشعار وحده — تستدعيه مساحة العمل دون فتح نموذج الوحدة كاملًا
        Route::post('units/{unit}/logo', [UnitsController::class, 'updateLogo'])->middleware('perm:halls.edit|chalets.edit')->name('units.logo.update');
        Route::delete('units/{unit}', [UnitsController::class, 'destroy'])->middleware('perm:halls.delete|chalets.delete')->name('units.destroy');

        // تسعيرة الوحدات — تُدار من نافذة الأسعار داخل شاشة الوحدات
        Route::put('units/{unit}/prices', [PricingController::class, 'updatePrices'])->middleware('perm:halls.edit|chalets.edit')->name('units.prices.update');

        // مساحة عمل وحدة واحدة — حجوزاتها وفواتيرها وربحيتها
        Route::get('units/{unit}/workspace', [UnitWorkspaceController::class, 'show'])
            ->middleware('perm:halls.view|chalets.view')->name('units.workspace');

        // باقات القاعات
        Route::get('packages', [PackagesController::class, 'index'])->middleware('perm:packages.view')->name('packages.index');
        Route::post('packages', [PackagesController::class, 'store'])->middleware('perm:packages.create')->name('packages.store');
        Route::put('packages/{package}', [PackagesController::class, 'update'])->middleware('perm:packages.edit')->name('packages.update');
        Route::patch('packages/{package}/toggle', [PackagesController::class, 'toggle'])->middleware('perm:packages.edit')->name('packages.toggle');
        Route::post('packages/{package}/duplicate', [PackagesController::class, 'duplicate'])->middleware('perm:packages.create')->name('packages.duplicate');
        Route::delete('packages/{package}', [PackagesController::class, 'destroy'])->middleware('perm:packages.delete')->name('packages.destroy');

        // أنواع المناسبات — تظهر في نموذج الحجز
        Route::get('event-types', [EventTypesController::class, 'index'])->middleware('perm:event_types.view')->name('event_types.index');
        Route::post('event-types', [EventTypesController::class, 'store'])->middleware('perm:event_types.create')->name('event_types.store');
        Route::put('event-types/{eventType}', [EventTypesController::class, 'update'])->middleware('perm:event_types.edit')->name('event_types.update');
        Route::patch('event-types/{eventType}/toggle', [EventTypesController::class, 'toggle'])->middleware('perm:event_types.edit')->name('event_types.toggle');
        Route::delete('event-types/{eventType}', [EventTypesController::class, 'destroy'])->middleware('perm:event_types.delete')->name('event_types.destroy');

        // الخدمات الإضافية — كتالوج واحد يقرؤه نموذجا حجز القاعات والشاليهات
        Route::get('addons', [AddonsController::class, 'index'])->middleware('perm:addons.view')->name('addons.index');
        Route::post('addons', [AddonsController::class, 'store'])->middleware('perm:addons.create')->name('addons.store');
        Route::put('addons/{addon}', [AddonsController::class, 'update'])->middleware('perm:addons.edit')->name('addons.update');
        Route::patch('addons/{addon}/toggle', [AddonsController::class, 'toggle'])->middleware('perm:addons.edit')->name('addons.toggle');
        Route::delete('addons/{addon}', [AddonsController::class, 'destroy'])->middleware('perm:addons.delete')->name('addons.destroy');

        // مرافق الوحدات
        Route::get('units-facilities', [FacilitiesController::class, 'index'])->middleware('perm:halls.view|chalets.view')->name('facilities.index');
        Route::post('units-facilities', [FacilitiesController::class, 'store'])->middleware('perm:halls.create|chalets.create')->name('facilities.store');
        Route::put('units-facilities/{facility}', [FacilitiesController::class, 'update'])->middleware('perm:halls.edit|chalets.edit')->name('facilities.update');
        Route::delete('units-facilities/{facility}', [FacilitiesController::class, 'destroy'])->middleware('perm:halls.delete|chalets.delete')->name('facilities.destroy');

        /*
        | حجوزات القاعات وتقويمها — مناسبة داخل يوم واحد بفترة محددة.
        | المسارات النوعية تسبق مسارات {booking} حتى لا يُفسَّر «halls» كمعرّف.
        */
        // «month» قبل شيء آخر تحت calendar/halls — وهي كلمة لا معرّف فلا تلتبس
        Route::get('calendar/halls/month', [HallMonthCalendarController::class, 'index'])->middleware('perm:hall_calendar.view')->name('calendar.halls.month');
        Route::get('calendar/halls', [HallCalendarController::class, 'index'])->middleware('perm:hall_calendar.view')->name('calendar.halls');
        Route::get('bookings/halls', [HallBookingsController::class, 'index'])->middleware('perm:hall_bookings.view')->name('bookings.halls.index');
        // create قبل {booking} حتى لا تُفسَّر كلمةً معرّفًا
        Route::get('bookings/halls/create', [HallBookingsController::class, 'create'])->middleware('perm:hall_bookings.create')->name('bookings.halls.create');
        Route::get('bookings/halls/{booking}/edit', [HallBookingsController::class, 'edit'])->middleware('perm:hall_bookings.edit')->name('bookings.halls.edit');
        Route::post('bookings/halls/quote', [HallBookingsController::class, 'quote'])->middleware('perm:hall_bookings.view')->name('bookings.halls.quote');
        Route::post('bookings/halls', [HallBookingsController::class, 'store'])->middleware('perm:hall_bookings.create')->name('bookings.halls.store');
        Route::put('bookings/halls/{booking}', [HallBookingsController::class, 'update'])->middleware('perm:hall_bookings.edit')->name('bookings.halls.update');

        /*
        | حجوزات الشاليهات وتقويمها — إقامة ممتدة بتاريخ دخول وخروج وعدد ليالٍ.
        */
        Route::get('calendar/chalets', [ChaletCalendarController::class, 'index'])->middleware('perm:chalet_calendar.view')->name('calendar.chalets');
        Route::get('bookings/chalets', [ChaletBookingsController::class, 'index'])->middleware('perm:chalet_bookings.view')->name('bookings.chalets.index');
        Route::get('bookings/chalets/create', [ChaletBookingsController::class, 'create'])->middleware('perm:chalet_bookings.create')->name('bookings.chalets.create');
        Route::get('bookings/chalets/{booking}/edit', [ChaletBookingsController::class, 'edit'])->middleware('perm:chalet_bookings.edit')->name('bookings.chalets.edit');
        Route::post('bookings/chalets/quote', [ChaletBookingsController::class, 'quote'])->middleware('perm:chalet_bookings.view')->name('bookings.chalets.quote');
        Route::post('bookings/chalets/availability', [ChaletBookingsController::class, 'availability'])->middleware('perm:chalet_bookings.view')->name('bookings.chalets.availability');
        Route::post('bookings/chalets', [ChaletBookingsController::class, 'store'])->middleware('perm:chalet_bookings.create')->name('bookings.chalets.store');
        Route::put('bookings/chalets/{booking}', [ChaletBookingsController::class, 'update'])->middleware('perm:chalet_bookings.edit')->name('bookings.chalets.update');

        /*
        | ما بعد الحجز مشترك بين النوعين: الحالة والدفعات والتذكير والحذف.
        */
        Route::patch('bookings/{booking}/status', [BookingsController::class, 'changeStatus'])->middleware('perm:hall_bookings.edit|chalet_bookings.edit')->name('bookings.status');
        Route::get('bookings/{booking}/payments', [BookingsController::class, 'payments'])->middleware('perm:hall_bookings.view|chalet_bookings.view')->name('bookings.payments');
        Route::post('bookings/{booking}/payments', [BookingsController::class, 'storePayment'])->middleware('perm:hall_bookings.edit|chalet_bookings.edit')->name('bookings.payments.store');
        // إيصال الدفعة يُرفَق من ورقة الفاتورة أيضًا — الحوالة تصل بعد قيد الدفعة.
        Route::post('bookings/{booking}/payments/{payment}/receipt', [BookingsController::class, 'storeReceipt'])->middleware('perm:hall_bookings.edit|chalet_bookings.edit')->name('bookings.payments.receipt.store');
        Route::delete('bookings/{booking}/payments/{payment}/receipt', [BookingsController::class, 'destroyReceipt'])->middleware('perm:hall_bookings.edit|chalet_bookings.edit')->name('bookings.payments.receipt.destroy');
        Route::post('bookings/{booking}/remind', [BookingsController::class, 'remind'])->middleware('perm:whatsapp.send')->name('bookings.remind');
        // تذكير المتبقي وإرسال الفاتورة (§14)
        Route::post('bookings/{booking}/remind-balance', [BookingsController::class, 'remindBalance'])->middleware('perm:whatsapp.send')->name('bookings.remind.balance');
        Route::post('bookings/{booking}/invoice/send', [BookingsController::class, 'sendInvoice'])->middleware('perm:whatsapp.send')->name('bookings.invoice.send');
        Route::patch('bookings/{booking}/notes', [BookingsController::class, 'updateNotes'])->middleware('perm:hall_bookings.edit|chalet_bookings.edit')->name('bookings.notes');
        Route::get('bookings/{booking}/bond', [BookingsController::class, 'bond'])->middleware('perm:hall_bookings.view|chalet_bookings.view')->name('bookings.bond');
        // سند كل دفعة على حدتها — يُطبع ويُرسل بمعزل عن سند الحجز العام.
        Route::get('bookings/{booking}/payments/{payment}/bond', [BookingsController::class, 'paymentBond'])->middleware('perm:hall_bookings.view|chalet_bookings.view')->name('bookings.payments.bond');
        Route::post('bookings/{booking}/payments/{payment}/send', [BookingsController::class, 'sendPaymentReceipt'])->middleware('perm:whatsapp.send|hall_bookings.edit|chalet_bookings.edit')->name('bookings.payments.send');
        Route::get('bookings/{booking}/invoice', [BookingsController::class, 'invoice'])->middleware('perm:hall_bookings.view|chalet_bookings.view')->name('bookings.invoice');
        Route::delete('bookings/{booking}', [BookingsController::class, 'destroy'])->middleware('perm:hall_bookings.delete|chalet_bookings.delete')->name('bookings.destroy');

        // الروابط القديمة تُحوَّل إلى شاشة القاعات — الروابط المحفوظة لا تنكسر.
        Route::redirect('bookings', 'admin/bookings/halls')->name('bookings.index');
        Route::redirect('calendar', 'admin/calendar/halls')->name('calendar.index');
    });

    /*
    |--------------------------------------------------------------------------
    | نظام العقود والواتساب
    |--------------------------------------------------------------------------
    */
    // The activities reach their own contract registers, so the gate opens for
    // them too; each route's own key still decides what may be opened.
    Route::middleware('system:contracts|halls|chalets|pools')->group(function () {
        Route::get('contracts', [ContractsController::class, 'index'])->middleware('perm:contracts.view')->name('contracts.index');
        // The pools activity's own contract register — the same screen narrowed
        // to what was drawn from that activity's quotations. Its own path, not
        // a query string, so the menu keeps highlighting it while filtering.
        Route::get('pools/contracts', [ContractsController::class, 'poolsIndex'])->middleware('perm:pool_contracts.view')->name('contracts.pools');
        // And the chalets', narrowed the same way to the stays let on them.
        Route::get('chalets/contracts', [ContractsController::class, 'chaletsIndex'])->middleware('perm:chalet_contracts.view')->name('contracts.chalets');
        // And the halls', narrowed to the two papers of an event.
        Route::get('halls/contracts', [ContractsController::class, 'hallsIndex'])->middleware('perm:hall_contracts.view')->name('contracts.halls');
        // «pdf» قبل {contract} لا يلزم هنا لأنه مقطع ثانٍ، لكن ترتيبه قبل
        // show يبقي المسارات النوعية مجتمعة كما في بقية الملف.
        Route::get('contracts/{contract}/pdf', [ContractsController::class, 'pdf'])->name('contracts.pdf');
        Route::get('contracts/{contract}', [ContractsController::class, 'show'])->name('contracts.show');
        Route::post('contracts', [ContractsController::class, 'store'])->name('contracts.store');
        // Pools contracts are drawn from a quotation, not a booking — a separate
        // endpoint keeps each source's validation to its own fields.
        Route::post('contracts/from-quotation', [ContractsController::class, 'storeFromQuotation'])->name('contracts.from_quotation');
        // A job contracted before it was quoted — the form is written on the
        // client alone, and «direct» before {contract} keeps it off show().
        Route::post('contracts/direct', [ContractsController::class, 'storeDirect'])->name('contracts.direct');
        // Editing the draft itself — its client, value, equipment and notes —
        // as against refresh, which only re-reads the template's wording.
        Route::get('contracts/{contract}/edit', [ContractsController::class, 'edit'])->name('contracts.edit');
        // POST as well as PUT: shared hosting commonly refuses PUT outright —
        // the request never reaches Laravel, and the save comes back 403 with
        // no message to show. The verb is not what protects this route.
        Route::match(['put', 'post'], 'contracts/{contract}', [ContractsController::class, 'update'])->name('contracts.update');
        Route::post('contracts/{contract}/refresh', [ContractsController::class, 'refresh'])->name('contracts.refresh');
        Route::post('contracts/{contract}/send', [ContractsController::class, 'send'])->name('contracts.send');
        // سند قبض على عقد مسابح — العربون وما تلاه من دفعات. القبض تحرير
        // للعقد لا محاسبة مستقلة، فيمرّ من باب العقود نفسه.
        Route::post('contracts/{contract}/receipt', [ContractsController::class, 'receipt'])->name('contracts.receipt');
        Route::get('contracts/{contract}/receipts/{voucher}/pdf', [ContractsController::class, 'receiptPdf'])->name('contracts.receipts.pdf');
        Route::post('contracts/{contract}/receipts/{voucher}/send', [ContractsController::class, 'sendReceipt'])->name('contracts.receipts.send');
        Route::patch('contracts/{contract}/status', [ContractsController::class, 'changeStatus'])->name('contracts.status');
        Route::post('contracts/{contract}/complete', [ContractsController::class, 'complete'])->name('contracts.complete');
        Route::delete('contracts/{contract}/complete', [ContractsController::class, 'uncomplete'])->name('contracts.uncomplete');
        Route::delete('contracts/{contract}', [ContractsController::class, 'destroy'])->name('contracts.destroy');

        Route::get('contract-templates', [ContractTemplatesController::class, 'index'])->middleware('perm:contract_templates.view')->name('contract_templates.index');
        Route::post('contract-templates', [ContractTemplatesController::class, 'store'])->middleware('perm:contract_templates.create')->name('contract_templates.store');
        Route::put('contract-templates/{template}', [ContractTemplatesController::class, 'update'])->middleware('perm:contract_templates.edit')->name('contract_templates.update');
        Route::delete('contract-templates/{template}', [ContractTemplatesController::class, 'destroy'])->middleware('perm:contract_templates.delete')->name('contract_templates.destroy');

        Route::get('whatsapp-log', [WhatsappLogController::class, 'index'])->middleware('perm:whatsapp.view')->name('whatsapp.log');
    });

    /*
    |--------------------------------------------------------------------------
    | نظام نقطة البيع والمخزون
    |--------------------------------------------------------------------------
    */
    Route::middleware('system:pools')->group(function () {
        Route::get('pos', [PosController::class, 'index'])->middleware('perm:pos.view')->name('pos.index');
        Route::post('pos/checkout', [PosController::class, 'checkout'])->middleware('perm:pos.create')->name('pos.checkout');
        Route::post('pos/sales/{sale}/refund', [PosController::class, 'refund'])->middleware('perm:sales.create')->name('pos.refund');

        // سجل الفواتير — استعراض فواتير القسم وحده مع مرتجعاتها وسنداتها
        Route::get('sales', [SalesController::class, 'index'])->middleware('perm:sales.view')->name('sales.index');
        // Before the {sale} routes so "export" is not read as an id
        Route::get('sales/export', [SalesController::class, 'export'])->middleware('perm:sales.export')->name('sales.export');
        Route::get('sales/{sale}', [SalesController::class, 'show'])->middleware('perm:sales.view')->name('sales.show');
        // Voiding an invoice reverses its entry and its stock, then files it in
        // the archive — where the sales type has always been listed, unfilled.
        Route::delete('sales/{sale}', [SalesController::class, 'destroy'])->middleware('perm:sales.delete')->name('sales.destroy');
        Route::post('sales/{sale}/settle', [SalesController::class, 'settle'])->middleware('perm:sales.create')->name('sales.settle');
        Route::post('sales/{sale}/refund', [SalesController::class, 'refund'])->middleware('perm:sales.create')->name('sales.refund');
        // ورقة الفاتورة وإرسالها: العميل الذي يسحب طلباته شهريًا يُحاسَب على ورقة.
        Route::get('sales/{sale}/pdf', [SalesController::class, 'pdf'])->middleware('perm:sales.view')->name('sales.pdf');
        Route::post('sales/{sale}/send', [SalesController::class, 'send'])->middleware(['perm:sales.view', 'perm:whatsapp.send'])->name('sales.send');

        Route::get('items', [ItemsController::class, 'index'])->middleware('perm:items.view')->name('items.index');
        Route::post('items', [ItemsController::class, 'store'])->middleware('perm:items.create')->name('items.store');
        // Quick add from the purchase invoice — before the {item} routes so "quick" is not read as an id
        Route::post('items/quick', [ItemsController::class, 'quickStore'])->middleware('perm:items.create')->name('items.quick');
        Route::put('items/{item}', [ItemsController::class, 'update'])->middleware('perm:items.edit')->name('items.update');
        Route::patch('items/{item}/toggle', [ItemsController::class, 'toggle'])->middleware('perm:items.edit')->name('items.toggle');
        Route::delete('items/{item}', [ItemsController::class, 'destroy'])->middleware('perm:items.delete')->name('items.destroy');

        // Correcting one item's balance, short of a full stocktake. The item
        // card is items.edit; the balance behind it is the inventory's own key.
        Route::post('inventory/items/{item}/adjust', [ItemsController::class, 'adjustStock'])->middleware('perm:inventory.edit')->name('items.adjust');

        // مجموعات الأصناف — تحديد محفوظ يُملأ به الفاتورة أو عرض السعر دفعةً واحدة
        Route::get('item-groups', [ItemGroupsController::class, 'index'])->middleware('perm:item_groups.view')->name('item_groups.index');
        Route::post('item-groups', [ItemGroupsController::class, 'store'])->middleware('perm:item_groups.create')->name('item_groups.store');
        Route::put('item-groups/{itemGroup}', [ItemGroupsController::class, 'update'])->middleware('perm:item_groups.edit')->name('item_groups.update');
        Route::patch('item-groups/{itemGroup}/toggle', [ItemGroupsController::class, 'toggle'])->middleware('perm:item_groups.edit')->name('item_groups.toggle');
        Route::post('item-groups/{itemGroup}/duplicate', [ItemGroupsController::class, 'duplicate'])->middleware('perm:item_groups.create')->name('item_groups.duplicate');
        Route::delete('item-groups/{itemGroup}', [ItemGroupsController::class, 'destroy'])->middleware('perm:item_groups.delete')->name('item_groups.destroy');

        // فواتير المشتريات
        Route::get('purchases', [PurchaseController::class, 'index'])->middleware('perm:purchases.view')->name('purchases.index');
        Route::get('purchases/create', [PurchaseController::class, 'create'])->middleware('perm:purchases.create')->name('purchases.create');
        Route::post('purchases', [PurchaseController::class, 'store'])->middleware('perm:purchases.create')->name('purchases.store');
        Route::get('purchases/{purchase}/edit', [PurchaseController::class, 'edit'])->middleware('perm:purchases.edit')->name('purchases.edit');
        Route::put('purchases/{purchase}', [PurchaseController::class, 'update'])->middleware('perm:purchases.edit')->name('purchases.update');
        Route::delete('purchases/{purchase}', [PurchaseController::class, 'destroy'])->middleware('perm:purchases.delete')->name('purchases.destroy');
        Route::get('purchases/{purchase}', [PurchaseController::class, 'show'])->middleware('perm:purchases.view')->name('purchases.show');

        // عروض الأسعار
        Route::get('quotations', [QuotationController::class, 'index'])->middleware('perm:quotations.view')->name('quotations.index');
        Route::get('quotations/create', [QuotationController::class, 'create'])->middleware('perm:quotations.create')->name('quotations.create');
        Route::post('quotations', [QuotationController::class, 'store'])->middleware('perm:quotations.create')->name('quotations.store');
        Route::get('quotations/{quotation}/edit', [QuotationController::class, 'edit'])->middleware('perm:quotations.edit')->name('quotations.edit');
        Route::put('quotations/{quotation}', [QuotationController::class, 'update'])->middleware('perm:quotations.edit')->name('quotations.update');
        Route::delete('quotations/{quotation}', [QuotationController::class, 'destroy'])->middleware('perm:quotations.delete')->name('quotations.destroy');
        Route::get('quotations/{quotation}', [QuotationController::class, 'show'])->middleware('perm:quotations.view')->name('quotations.show');
        Route::get('quotations/{quotation}/pdf', [QuotationController::class, 'pdf'])->middleware('perm:quotations.view')->name('quotations.pdf');
        // إرسال العرض (PDF) على واتساب العميل.
        Route::post('quotations/{quotation}/send', [QuotationController::class, 'send'])->middleware(['perm:quotations.view', 'perm:whatsapp.send'])->name('quotations.send');
        Route::post('quotations/{quotation}/status', [QuotationController::class, 'changeStatus'])->middleware('perm:quotations.edit')->name('quotations.status');
        Route::post('quotations/{quotation}/invoice', [QuotationController::class, 'convert'])->middleware('perm:sales.create')->name('quotations.invoice');

        Route::post('inventory/adjust', [ItemsController::class, 'adjust'])->middleware('perm:inventory.approve')->name('inventory.adjust');
        Route::get('inventory/movements', [ItemsController::class, 'movements'])->middleware('perm:inventory.view')->name('inventory.movements');

        // أذونات الصرف — مواد تخرج مع الفني للصيانة فتنقص من المخزون وتُقيَّد مصروفًا
        Route::get('inventory/issues', [StockIssuesController::class, 'index'])->middleware('perm:stock_issues.view')->name('stock_issues.index');
        Route::post('inventory/issues', [StockIssuesController::class, 'store'])->middleware('perm:stock_issues.create')->name('stock_issues.store');
        Route::get('inventory/issues/{stockIssue}', [StockIssuesController::class, 'show'])->middleware('perm:stock_issues.view')->name('stock_issues.show');
        Route::post('inventory/issues/{stockIssue}/cancel', [StockIssuesController::class, 'cancel'])->middleware('perm:stock_issues.delete')->name('stock_issues.cancel');

        // وحدات القياس وأقسام المستودع
        // Its own keys, not items.*: the screen is a row in the permissions
        // matrix now, so it can be granted and withheld like any other.
        Route::get('inventory/units', [MeasureUnitsController::class, 'index'])->middleware('perm:measure_units.view')->name('measure_units.index');
        Route::post('inventory/units', [MeasureUnitsController::class, 'store'])->middleware('perm:measure_units.create')->name('measure_units.store');
        Route::put('inventory/units/{unit}', [MeasureUnitsController::class, 'update'])->middleware('perm:measure_units.edit')->name('measure_units.update');
        Route::delete('inventory/units/{unit}', [MeasureUnitsController::class, 'destroy'])->middleware('perm:measure_units.delete')->name('measure_units.destroy');

        Route::post('inventory/departments', [MeasureUnitsController::class, 'storeDepartment'])->middleware('perm:measure_units.create')->name('inv_departments.store');
        Route::put('inventory/departments/{department}', [MeasureUnitsController::class, 'updateDepartment'])->middleware('perm:measure_units.edit')->name('inv_departments.update');
        Route::delete('inventory/departments/{department}', [MeasureUnitsController::class, 'destroyDepartment'])->middleware('perm:measure_units.delete')->name('inv_departments.destroy');
    });

    /*
    |--------------------------------------------------------------------------
    | نظام المحاسبة
    |--------------------------------------------------------------------------
    */
    // The activities reach their own spend registers through this gate too.
    // صفحة قسم المحاسبة — شاشاته مبسوطةً بأيقوناتها بدل قائمةٍ جانبية.
    //
    // حارسها «المحاسبة» وحدها لا المجموعة التي تشاركها الأنشطة: من يملك شاشةً
    // محاسبيةً واحدة يفتحها، ومن لا يملك منها شيئًا لا تُفتح له صفحةٌ فارغة.
    Route::get('accounting', [SectionHubController::class, 'accounting'])
        ->middleware('system:accounting')->name('accounting.hub');

    // إعدادات المحاسبة — مكانها القسم الذي تحكمه لا صفحة الإعدادات العامة:
    // نسبةُ الضريبة تُحتسب في كل فاتورة، وطريقةُ الدفع حسابٌ يُرحَّل عليه،
    // وحساباتُ الإيراد وجهةُ كل قيد دخل. ومن يفتح المحاسبة يضبطها من داخلها.
    //
    // حرّاسها تبقى كما كانت — المسار انتقل والصلاحية لا: من كان يضبطها أمس
    // يضبطها اليوم، ونقلُ شاشةٍ في القائمة ليس قرارًا بمن يدخلها.
    Route::get('accounting/tax', [TaxSettingsController::class, 'edit'])->middleware('perm:settings.view')->name('settings.tax.edit');
    Route::post('accounting/tax', [TaxSettingsController::class, 'update'])->middleware('perm:settings.edit')->name('settings.tax.update');

    Route::get('accounting/revenue-accounts', [RevenueAccountsController::class, 'edit'])->middleware('perm:settings.view')->name('settings.revenue_accounts.edit');
    Route::post('accounting/revenue-accounts', [RevenueAccountsController::class, 'update'])->middleware('perm:settings.edit')->name('settings.revenue_accounts.update');

    // طرق الدفع — تقرأها شاشات الحجوزات والكاشير والسندات
    Route::get('accounting/payment-methods', [PaymentMethodsController::class, 'index'])->middleware('perm:payment_methods.view')->name('payment_methods.index');
    Route::post('accounting/payment-methods', [PaymentMethodsController::class, 'store'])->middleware('perm:payment_methods.create')->name('payment_methods.store');
    Route::put('accounting/payment-methods/{paymentMethod}', [PaymentMethodsController::class, 'update'])->middleware('perm:payment_methods.edit')->name('payment_methods.update');
    Route::patch('accounting/payment-methods/{paymentMethod}/toggle', [PaymentMethodsController::class, 'toggle'])->middleware('perm:payment_methods.edit')->name('payment_methods.toggle');
    Route::delete('accounting/payment-methods/{paymentMethod}', [PaymentMethodsController::class, 'destroy'])->middleware('perm:payment_methods.delete')->name('payment_methods.destroy');

    Route::get('accounting/settings', [AccountingSettingsController::class, 'edit'])->middleware('perm:settings.view')->name('settings.accounting.edit');
    Route::post('accounting/settings', [AccountingSettingsController::class, 'update'])->middleware('perm:settings.edit')->name('settings.accounting.update');
    Route::post('accounting/settings/remap', [AccountingSettingsController::class, 'remap'])->middleware('perm:settings.edit')->name('settings.accounting.remap');

    // الروابط القديمة تبقى تعمل: مفضّلةٌ محفوظة أو رابطٌ في رسالة لا يجوز
    // أن ينتهي إلى صفحة مفقودة لأننا رتّبنا القائمة.
    Route::redirect('settings/payment-methods', '/admin/accounting/payment-methods', 301);
    Route::redirect('settings/revenue-accounts', '/admin/accounting/revenue-accounts', 301);

    Route::middleware('system:accounting|halls|chalets|pools')->group(function () {
        Route::get('accounting/accounts', [AccountingController::class, 'accounts'])->middleware('perm:accounts.view')->name('accounts.index');
        Route::post('accounting/accounts', [AccountingController::class, 'storeAccount'])->middleware('perm:accounts.create')->name('accounts.store');
        Route::put('accounting/accounts/{account}', [AccountingController::class, 'updateAccount'])->middleware('perm:accounts.edit')->name('accounts.update');
        Route::delete('accounting/accounts/{account}', [AccountingController::class, 'destroyAccount'])->middleware('perm:accounts.delete')->name('accounts.destroy');

        Route::get('accounting/journal', [AccountingController::class, 'journal'])->middleware('perm:journal.view')->name('journal.index');
        Route::post('accounting/journal', [AccountingController::class, 'storeEntry'])->middleware('perm:journal.create')->name('journal.store');
        Route::post('accounting/journal/{entry}/reverse', [AccountingController::class, 'reverseEntry'])->middleware('perm:journal.approve')->name('journal.reverse');

        Route::get('accounting/vouchers', [AccountingController::class, 'vouchers'])->middleware('perm:vouchers.view')->name('vouchers.index');
        Route::post('accounting/vouchers', [AccountingController::class, 'storeVoucher'])->middleware('perm:vouchers.create')->name('vouchers.store');
        Route::post('accounting/vouchers/{voucher}/post', [AccountingController::class, 'postVoucher'])->middleware('perm:vouchers.approve')->name('vouchers.post');
        Route::post('accounting/vouchers/{voucher}/cancel', [AccountingController::class, 'cancelVoucher'])->middleware('perm:vouchers.approve')->name('vouchers.cancel');

        // Voucher attachments — the transfer slip follows the entry
        Route::post('accounting/vouchers/{voucher}/attachments', [AccountingController::class, 'storeVoucherAttachments'])->middleware('perm:vouchers.edit')->name('vouchers.attachments.store');
        Route::delete('accounting/vouchers/{voucher}/attachments/{attachment}', [AccountingController::class, 'destroyVoucherAttachment'])->middleware('perm:vouchers.edit')->name('vouchers.attachments.destroy');

        // ذمم العملاء — كشف حساب موحَّد فوق الحجوزات والمبيعات والعقود والسندات
        Route::get('accounting/receivables', [ReceivablesController::class, 'index'])->middleware('perm:receivables.view')->name('receivables.index');
        Route::get('accounting/receivables/{client}', [ReceivablesController::class, 'show'])->middleware('perm:receivables.view')->name('receivables.show');
        Route::get('accounting/receivables/{client}/export', [ReceivablesController::class, 'export'])->middleware('perm:receivables.export')->name('receivables.export');

        // Cost centres — per-unit profit, and the movements behind each figure
        Route::get('accounting/cost-centers', [CostCentersController::class, 'index'])->middleware('perm:cost_centers.view')->name('cost_centers.index');
        Route::post('accounting/cost-centers', [CostCentersController::class, 'store'])->middleware('perm:cost_centers.create')->name('cost_centers.store');
        Route::get('accounting/cost-centers/{costCenter}', [CostCentersController::class, 'show'])->middleware('perm:cost_centers.view')->name('cost_centers.show');
        Route::get('accounting/cost-centers/{costCenter}/export', [CostCentersController::class, 'export'])->middleware('perm:cost_centers.export')->name('cost_centers.export');
        Route::put('accounting/cost-centers/{costCenter}', [CostCentersController::class, 'update'])->middleware('perm:cost_centers.edit')->name('cost_centers.update');
        Route::delete('accounting/cost-centers/{costCenter}', [CostCentersController::class, 'destroy'])->middleware('perm:cost_centers.delete')->name('cost_centers.destroy');

        // الأصول الثابتة والإهلاك
        Route::get('accounting/fixed-assets', [FixedAssetsController::class, 'index'])->middleware('perm:fixed_assets.view')->name('fixed_assets.index');
        Route::post('accounting/fixed-assets', [FixedAssetsController::class, 'store'])->middleware('perm:fixed_assets.create')->name('fixed_assets.store');
        Route::put('accounting/fixed-assets/{fixedAsset}', [FixedAssetsController::class, 'update'])->middleware('perm:fixed_assets.edit')->name('fixed_assets.update');
        Route::delete('accounting/fixed-assets/{fixedAsset}', [FixedAssetsController::class, 'destroy'])->middleware('perm:fixed_assets.delete')->name('fixed_assets.destroy');
        Route::post('accounting/fixed-assets/{fixedAsset}/dispose', [FixedAssetsController::class, 'dispose'])->middleware('perm:fixed_assets.edit')->name('fixed_assets.dispose');
        Route::post('accounting/fixed-assets/post-depreciation', [FixedAssetsController::class, 'postDepreciation'])->middleware('perm:fixed_assets.approve')->name('fixed_assets.post_depreciation');

        // التسوية البنكية
        Route::get('accounting/bank-reconciliation', [BankReconciliationController::class, 'index'])->middleware('perm:bank_reconciliation.view')->name('bank_reconciliation.index');
        Route::post('accounting/bank-reconciliation/import', [BankReconciliationController::class, 'import'])->middleware('perm:bank_reconciliation.create')->name('bank_reconciliation.import');
        Route::post('accounting/bank-reconciliation/lines/{bankStatementLine}/match', [BankReconciliationController::class, 'match'])->middleware('perm:bank_reconciliation.edit')->name('bank_reconciliation.match');
        Route::post('accounting/bank-reconciliation/lines/{bankStatementLine}/unmatch', [BankReconciliationController::class, 'unmatch'])->middleware('perm:bank_reconciliation.edit')->name('bank_reconciliation.unmatch');
        Route::delete('accounting/bank-reconciliation/imports/{bankStatementImport}', [BankReconciliationController::class, 'destroyImport'])->middleware('perm:bank_reconciliation.delete')->name('bank_reconciliation.destroy_import');

        // الإيرادات — قراءة الدفاتر من جهة الدخل، موزّعة على القاعات
        // والشاليهات والمسابح
        Route::get('accounting/revenues', [RevenuesController::class, 'index'])->middleware('perm:revenues.view')->name('revenues.index');
        Route::get('accounting/revenues/export', [RevenuesController::class, 'export'])->middleware('perm:revenues.export')->name('revenues.export');

        // كشف حساب إيراد واحد — يُختار الإيراد فيُفتح حسابه بحركته ورصيده
        Route::get('accounting/revenue-statement', [RevenueStatementController::class, 'index'])->middleware('perm:revenues.view')->name('revenue_statement.index');
        Route::get('accounting/revenue-statement/export', [RevenueStatementController::class, 'export'])->middleware('perm:revenues.export')->name('revenue_statement.export');

        // المصروفات والتكاليف (§9) — سندات صرف بوجهٍ تشغيلي
        Route::get('accounting/expenses', [ExpensesController::class, 'index'])->middleware('perm:expenses.view')->name('expenses.index');
        // One activity's spend, opened from that activity's menu. Kept in this
        // group with the rest: the screen is the accounting system's either way.
        Route::get('halls/expenses', [ExpensesController::class, 'hallExpenses'])->middleware('perm:hall_expenses.view')->name('expenses.halls');
        Route::get('chalets/expenses', [ExpensesController::class, 'chaletExpenses'])->middleware('perm:chalet_expenses.view')->name('expenses.chalets');
        Route::get('pools/expenses', [ExpensesController::class, 'poolExpenses'])->middleware('perm:pool_expenses.view')->name('expenses.pools');
        // The activity of a spend is its cost centre's, so these authorize from
        // the record rather than from a key nailed to the route.
        Route::get('accounting/expenses/export', [ExpensesController::class, 'export'])->name('expenses.export');
        Route::post('accounting/expenses', [ExpensesController::class, 'store'])->name('expenses.store');
        Route::put('accounting/expenses/{expense}', [ExpensesController::class, 'update'])->name('expenses.update');
        Route::post('accounting/expenses/{expense}/post', [ExpensesController::class, 'post'])->name('expenses.post');
        Route::post('accounting/expenses/{expense}/cancel', [ExpensesController::class, 'cancel'])->name('expenses.cancel');
        Route::delete('accounting/expenses/{expense}', [ExpensesController::class, 'destroy'])->name('expenses.destroy');
        // The paper follows the expense, so it is filed after posting too.
        Route::post('accounting/expenses/{expense}/attachment', [ExpensesController::class, 'storeAttachment'])->name('expenses.attachment.store');
        Route::delete('accounting/expenses/{expense}/attachment', [ExpensesController::class, 'destroyAttachment'])->name('expenses.attachment.destroy');

        // أنواع المصروف — تُدار من الشاشة نفسها لا من شجرة الحسابات
        Route::post('accounting/expense-categories', [ExpensesController::class, 'storeCategory'])->name('expense_categories.store');
        Route::put('accounting/expense-categories/{category}', [ExpensesController::class, 'updateCategory'])->name('expense_categories.update');
        Route::patch('accounting/expense-categories/{category}/toggle', [ExpensesController::class, 'toggleCategory'])->name('expense_categories.toggle');
        Route::delete('accounting/expense-categories/{category}', [ExpensesController::class, 'destroyCategory'])->name('expense_categories.destroy');

        Route::get('accounting/reports', [FinancialReportsController::class, 'index'])->middleware('perm:fin_reports.view')->name('fin_reports.index');
        Route::get('accounting/reports/vat/export', [FinancialReportsController::class, 'exportVatReturn'])->middleware('perm:fin_reports.export')->name('fin_reports.vat_export');
        Route::get('accounting/reports/cash-flow/export', [FinancialReportsController::class, 'exportCashFlow'])->middleware('perm:fin_reports.export')->name('fin_reports.cash_flow_export');
    });

    /*
    |--------------------------------------------------------------------------
    | نظام الموارد البشرية والرواتب
    |--------------------------------------------------------------------------
    */
    Route::middleware('system:hr')->group(function () {
        Route::get('hr/staff', [HrController::class, 'staff'])->middleware('perm:staff.view')->name('staff.index');
        Route::post('hr/staff', [HrController::class, 'storeStaff'])->middleware('perm:staff.create')->name('staff.store');
        Route::put('hr/staff/{employee}', [HrController::class, 'updateStaff'])->middleware('perm:staff.edit')->name('staff.update');
        Route::delete('hr/staff/{employee}', [HrController::class, 'destroyStaff'])->middleware('perm:staff.delete')->name('staff.destroy');

        Route::get('hr/attendance', [HrController::class, 'attendance'])->middleware('perm:attendance.view')->name('attendance.index');
        Route::post('hr/attendance', [HrController::class, 'saveAttendance'])->middleware('perm:attendance.edit')->name('attendance.save');

        Route::get('hr/leaves', [HrController::class, 'leaves'])->middleware('perm:leaves.view')->name('leaves.index');
        Route::post('hr/leaves', [HrController::class, 'storeLeave'])->middleware('perm:leaves.create')->name('leaves.store');
        Route::patch('hr/leaves/{leave}/decide', [HrController::class, 'decideLeave'])->middleware('perm:leaves.approve')->name('leaves.decide');

        Route::post('hr/advances', [HrController::class, 'storeAdvance'])->middleware('perm:advances.create')->name('advances.store');
        Route::patch('hr/advances/{advance}/approve', [HrController::class, 'approveAdvance'])->middleware('perm:advances.approve')->name('advances.approve');

        // الخصومات تشارك صلاحيات السلف (§ «السلف والخصومات» في سجل الأقسام) لأنها معًا ما يُستقطع من الموظف.
        Route::post('hr/deductions', [HrController::class, 'storeDeduction'])->middleware('perm:advances.create')->name('deductions.store');
        Route::patch('hr/deductions/{deduction}/approve', [HrController::class, 'approveDeduction'])->middleware('perm:advances.approve')->name('deductions.approve');
        Route::delete('hr/deductions/{deduction}', [HrController::class, 'destroyDeduction'])->middleware('perm:advances.delete')->name('deductions.destroy');

        Route::post('hr/bonuses', [HrController::class, 'storeBonus'])->middleware('perm:bonuses.create')->name('bonuses.store');
        Route::patch('hr/bonuses/{bonus}/approve', [HrController::class, 'approveBonus'])->middleware('perm:bonuses.approve')->name('bonuses.approve');
        Route::delete('hr/bonuses/{bonus}', [HrController::class, 'destroyBonus'])->middleware('perm:bonuses.delete')->name('bonuses.destroy');

        Route::post('hr/allowances', [HrController::class, 'storeAllowance'])->middleware('perm:allowances.create')->name('allowances.store');
        Route::patch('hr/allowances/{allowance}/approve', [HrController::class, 'approveAllowance'])->middleware('perm:allowances.approve')->name('allowances.approve');
        Route::delete('hr/allowances/{allowance}', [HrController::class, 'destroyAllowance'])->middleware('perm:allowances.delete')->name('allowances.destroy');

        Route::get('hr/payroll', [HrController::class, 'payrolls'])->middleware('perm:payroll.view')->name('payroll.index');
        Route::post('hr/payroll/generate', [HrController::class, 'generatePayroll'])->middleware('perm:payroll.create')->name('payroll.generate');
        Route::post('hr/payroll/{payroll}/approve', [HrController::class, 'approvePayroll'])->middleware('perm:payroll.approve')->name('payroll.approve');
    });

    // الموردون
    Route::get('suppliers', [SuppliersController::class, 'index'])->middleware('perm:suppliers.view')->name('suppliers.index');
    Route::post('suppliers', [SuppliersController::class, 'store'])->middleware('perm:suppliers.create')->name('suppliers.store');
    // Quick add from the purchase invoice — before the {supplier} routes so "quick" is not read as an id
    Route::post('suppliers/quick', [SuppliersController::class, 'quickStore'])->middleware('perm:suppliers.create')->name('suppliers.quick');
    Route::put('suppliers/{supplier}', [SuppliersController::class, 'update'])->middleware('perm:suppliers.edit')->name('suppliers.update');
    Route::patch('suppliers/{supplier}/toggle', [SuppliersController::class, 'toggle'])->middleware('perm:suppliers.edit')->name('suppliers.toggle');
    Route::delete('suppliers/{supplier}', [SuppliersController::class, 'destroy'])->middleware('perm:suppliers.delete')->name('suppliers.destroy');

    // الموظفون
    Route::get('employees', [UsersController::class, 'index'])->middleware('perm:employees.view')->name('employees.index');
    Route::post('employees', [UsersController::class, 'store'])->middleware('perm:employees.create')->name('employees.store');

    // حسابات التجربة (إنشاء/حذف حسابات وهمية للعرض) — قبل مسارات {user} حتى لا تُفسَّر "demo" كمعرّف
    Route::post('employees/demo', [DemoAccountsController::class, 'store'])->middleware('perm:employees.create')->name('employees.demo.store');
    Route::delete('employees/demo', [DemoAccountsController::class, 'destroy'])->middleware('perm:employees.delete')->name('employees.demo.destroy');

    Route::put('employees/{user}', [UsersController::class, 'update'])->middleware('perm:employees.edit')->name('employees.update');
    Route::patch('employees/{user}/toggle', [UsersController::class, 'toggle'])->middleware('perm:employees.edit')->name('employees.toggle');
    Route::patch('employees/{user}/scope', [UsersController::class, 'toggleScope'])->middleware('perm:employees.edit')->name('employees.scope');
    Route::delete('employees/{user}', [UsersController::class, 'destroy'])->middleware('perm:employees.delete')->name('employees.destroy');

    // السجل الرقابي — للقراءة والتصدير فقط
    Route::get('audit-log', [AuditLogController::class, 'index'])->middleware('perm:audit.view')->name('audit.index');
    Route::get('audit-log/export', [AuditLogController::class, 'export'])->middleware('perm:audit.export')->name('audit.export');

    // النسخ الاحتياطي (§18) — التنزيل بصلاحية العرض لأنه القاعدة كاملة
    Route::get('backups', [BackupsController::class, 'index'])->middleware('perm:backups.view')->name('backups.index');
    Route::get('backups/{backup}/download', [BackupsController::class, 'download'])->middleware('perm:backups.view')->name('backups.download');
    // تنزيل نسخة طازجة بنقرة واحدة — تُؤخذ ثم تُرسل في الرد نفسه.
    Route::get('backups/export', [BackupsController::class, 'export'])->middleware('perm:backups.create')->name('backups.export');
    Route::post('backups', [BackupsController::class, 'store'])->middleware('perm:backups.create')->name('backups.store');
    Route::post('backups/upload', [BackupsController::class, 'upload'])->middleware('perm:backups.create')->name('backups.upload');
    Route::post('backups/{backup}/restore', [BackupsController::class, 'restore'])->middleware('perm:backups.restore')->name('backups.restore');
    // الحذف الجماعي قبل مسار النسخة الواحدة كي لا تُفسَّر «bulk» رقمَ نسخة
    Route::delete('backups/bulk', [BackupsController::class, 'destroyMany'])->middleware('perm:backups.delete')->name('backups.destroy_many');
    Route::delete('backups/{backup}', [BackupsController::class, 'destroy'])->middleware('perm:backups.delete')->name('backups.destroy');

    // الأرشيف — المحذوفات: استعراض واسترجاع، والإتلاف النهائي بصلاحية مستقلة
    Route::get('archive', [ArchiveController::class, 'index'])->middleware('perm:archive.view')->name('archive.index');
    Route::post('archive/{type}/{id}/restore', [ArchiveController::class, 'restore'])->middleware('perm:archive.restore')->name('archive.restore');
    Route::delete('archive/{type}/{id}', [ArchiveController::class, 'destroy'])->middleware('perm:archive.delete')->name('archive.destroy');

    // المجموعات وصلاحياتها — كانت تُسمّى «الأدوار»، والاسم الجديد هو الذي
    // تعرفه الإدارة. المسار القديم /admin/roles يُحوَّل حتى لا تنكسر الروابط
    // المحفوظة، وأسماء المسارات (roles.*) باقية لأن مفتاح الصلاحية roles.* .
    Route::get('groups', [RolesController::class, 'index'])->middleware('perm:roles.view')->name('roles.index');
    Route::post('groups', [RolesController::class, 'store'])->middleware('perm:roles.create')->name('roles.store');
    Route::put('groups/{role}', [RolesController::class, 'update'])->middleware('perm:roles.edit')->name('roles.update');
    Route::delete('groups/{role}', [RolesController::class, 'destroy'])->middleware('perm:roles.delete')->name('roles.destroy');
    Route::redirect('roles', 'admin/groups');

    // العملاء
    Route::get('clients', [ClientsController::class, 'index'])->middleware('perm:clients.view')->name('clients.index');
    // سجل عملاء كل نشاط — الشاشة نفسها مقصورةً على سجلٍّ واحد، يفتحها
    // الموظف من قائمة نشاطه فلا يمرّ على عملاء نشاطٍ لا يعمل فيه.
    // Each register carries its own key; the record routes below cannot, because
    // the activity is the record's own, so those authorize inside the controller.
    Route::get('halls/clients', [ClientsController::class, 'hallClients'])->middleware('perm:hall_clients.view')->name('clients.halls');
    Route::get('chalets/clients', [ClientsController::class, 'chaletClients'])->middleware('perm:chalet_clients.view')->name('clients.chalets');
    Route::get('pools/clients', [ClientsController::class, 'poolClients'])->middleware('perm:pool_clients.view')->name('clients.pools');
    Route::get('clients/export', [ClientsController::class, 'export'])->name('clients.export');
    Route::post('clients', [ClientsController::class, 'store'])->name('clients.store');
    // إضافة سريعة من شاشات الحجز — قبل مسارات {client} كي لا تُفسَّر "quick" معرّفًا
    Route::post('clients/quick', [ClientsController::class, 'quickStore'])->name('clients.quick');
    // خيارات المدينة لنافذة الإضافة السريعة — قائمة أسماءٍ لا شاشة مدن.
    Route::get('clients/cities', [ClientsController::class, 'cities'])->name('clients.cities');
    // ملف العميل — بعد المسارات الثابتة كي لا تُفسَّر «export» معرّفًا
    Route::get('clients/{client}', [ClientsController::class, 'show'])->name('clients.show');
    Route::put('clients/{client}', [ClientsController::class, 'update'])->name('clients.update');
    Route::patch('clients/{client}/toggle', [ClientsController::class, 'toggle'])->name('clients.toggle');
    Route::delete('clients/{client}', [ClientsController::class, 'destroy'])->name('clients.destroy');

    // المدن
    Route::get('cities', [CitiesController::class, 'index'])->middleware('perm:cities.view')->name('cities.index');
    Route::post('cities', [CitiesController::class, 'store'])->middleware('perm:cities.create')->name('cities.store');
    Route::put('cities/{city}', [CitiesController::class, 'update'])->middleware('perm:cities.edit')->name('cities.update');
    Route::patch('cities/{city}/toggle', [CitiesController::class, 'toggle'])->middleware('perm:cities.edit')->name('cities.toggle');
    Route::delete('cities/{city}', [CitiesController::class, 'destroy'])->middleware('perm:cities.delete')->name('cities.destroy');

    // الأقسام
    Route::get('departments', [DepartmentsController::class, 'index'])->middleware('perm:departments.view')->name('departments.index');
    // الأقسام ثابتة: لا يُسمح بالإضافة أو الحذف، التعديل فقط
    Route::put('departments/{department}', [DepartmentsController::class, 'update'])->middleware('perm:departments.edit')->name('departments.update');

    // تذاكر الدعم الفني
    Route::get('tickets', [TicketsController::class, 'index'])->middleware('perm:tickets.view')->name('tickets.index');
    Route::post('tickets', [TicketsController::class, 'store'])->middleware('perm:tickets.create')->name('tickets.store');
    Route::patch('tickets/{ticket}/close', [TicketsController::class, 'close'])->middleware('perm:tickets.edit')->name('tickets.close');
    Route::patch('tickets/{ticket}/reopen', [TicketsController::class, 'reopen'])->middleware('perm:tickets.edit')->name('tickets.reopen');
    Route::delete('tickets/{ticket}', [TicketsController::class, 'destroy'])->middleware('perm:tickets.delete')->name('tickets.destroy');

    // الإعدادات العامة
    Route::get('settings/general', [GeneralSettingsController::class, 'edit'])->middleware('perm:settings.view')->name('settings.general.edit');
    Route::post('settings/general', [GeneralSettingsController::class, 'update'])->middleware('perm:settings.edit')->name('settings.general.update');

    // أوقات الحجز — فترات اليوم وأوقات إقامة الشاليه
    // تحديث النظام من GitHub.
    Route::get('settings/system-update', [SystemUpdateController::class, 'edit'])->middleware('perm:settings.view')->name('settings.system_update.edit');
    Route::post('settings/system-update', [SystemUpdateController::class, 'update'])->middleware('perm:settings.edit')->name('settings.system_update.update');
    Route::get('settings/system-update/check', [SystemUpdateController::class, 'check'])->middleware('perm:settings.edit')->name('settings.system_update.check');
    Route::post('settings/system-update/run', [SystemUpdateController::class, 'run'])->middleware('perm:settings.edit')->name('settings.system_update.run');
    Route::get('settings/booking-times', [BookingTimesController::class, 'edit'])->middleware('perm:settings.view')->name('settings.booking_times.edit');
    Route::post('settings/booking-times', [BookingTimesController::class, 'update'])->middleware('perm:settings.edit')->name('settings.booking_times.update');
    Route::post('settings/booking-times/reset', [BookingTimesController::class, 'reset'])->middleware('perm:settings.edit')->name('settings.booking_times.reset');

    // إعدادات الواتساب (بوابة c-wts.com)
    Route::get('settings/whatsapp', [WhatsappSettingsController::class, 'edit'])->middleware('perm:settings.view')->name('settings.whatsapp.edit');
    Route::post('settings/whatsapp', [WhatsappSettingsController::class, 'update'])->middleware('perm:settings.edit')->name('settings.whatsapp.update');
    Route::get('settings/whatsapp/status', [WhatsappSettingsController::class, 'status'])->middleware('perm:settings.view')->name('settings.whatsapp.status');
    Route::get('settings/whatsapp/connect', [WhatsappSettingsController::class, 'connect'])->middleware('perm:settings.edit')->name('settings.whatsapp.connect');
    Route::post('settings/whatsapp/test', [WhatsappSettingsController::class, 'test'])->middleware('perm:settings.edit')->name('settings.whatsapp.test');
    // أرقام الأقسام: لكل قسمٍ أو قاعةٍ رقمه واشتراكه.
    Route::get('settings/whatsapp/accounts', [WhatsappAccountsController::class, 'index'])->middleware('perm:settings.view')->name('settings.whatsapp.accounts.index');
    Route::post('settings/whatsapp/accounts', [WhatsappAccountsController::class, 'store'])->middleware('perm:settings.edit')->name('settings.whatsapp.accounts.store');
    Route::put('settings/whatsapp/accounts/{account}', [WhatsappAccountsController::class, 'update'])->middleware('perm:settings.edit')->name('settings.whatsapp.accounts.update');
    Route::delete('settings/whatsapp/accounts/{account}', [WhatsappAccountsController::class, 'destroy'])->middleware('perm:settings.edit')->name('settings.whatsapp.accounts.destroy');
    Route::get('settings/whatsapp/accounts/{account}/status', [WhatsappAccountsController::class, 'status'])->middleware('perm:settings.view')->name('settings.whatsapp.accounts.status');
    Route::get('settings/whatsapp/accounts/{account}/connect', [WhatsappAccountsController::class, 'connect'])->middleware('perm:settings.edit')->name('settings.whatsapp.accounts.connect');
    Route::post('settings/whatsapp/accounts/{account}/test', [WhatsappAccountsController::class, 'test'])->middleware('perm:settings.edit')->name('settings.whatsapp.accounts.test');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
