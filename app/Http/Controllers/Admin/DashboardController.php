<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\BookingsDashboard;
use App\Services\Dashboard\CompanyDashboard;
use App\Services\Dashboard\DashboardView;
use App\Services\Dashboard\PoolsDashboard;
use App\Support\LandingPage;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * لوحة المؤشرات — تعرض ما يخصّ المستخدم فقط.
 *
 * كل رقم هنا محكوم بنطاق وحدات المستخدم وبصلاحياته، فلا يرى مشرف
 * الوحدة إيراد وحدة غيره ولا يرى الكاشير أرقام المحاسبة.
 */
class DashboardController extends Controller
{
    public function index(
        Request $request,
        BookingsDashboard $bookings,
        PoolsDashboard $pools,
        CompanyDashboard $company,
    ): Response|RedirectResponse {
        $user = $request->user();

        // Login and the sidebar logo both lead here: a role without the dashboard
        // moves on to its first screen, and only a role with none is refused.
        if (! $user->hasPermission('dashboard.view')) {
            $landing = LandingPage::for($user);

            abort_if($landing === null, 403, 'ليس لديك صلاحية للوصول إلى أي شاشة.');

            return redirect($landing);
        }

        $today = CarbonImmutable::now()->startOfDay();
        $view = DashboardView::resolve($user, $request->string('activity')->toString(), $request->integer('unit_id'));

        $booking = $view->booking();
        $seesTotals = $view->seesTotals($user);
        $figures = $booking
            ? $bookings->for($user, $booking['type'], $view->activityUnits(), $view->unitId, $today, $seesTotals)
            : null;

        $companyWide = $view->isCompanyWide();
        // On the pools view their own sales cards already cover the till.
        $showPos = $companyWide && ! $view->isPools() && ($user->hasPermission('sales.view') || $user->hasPermission('pos.view'));
        $showBooks = $companyWide && $user->hasPermission('fin_reports.view');
        $showStaff = $companyWide && $user->hasPermission('staff.view');

        return Inertia::render('Dashboard', [
            'filter' => $view->options(),
            'activity' => $view->activity,
            'unitId' => $view->unitId,
            // Server dates for the card links, so they match the counts whatever the browser's clock.
            'dates' => [
                'today' => $today->toDateString(),
                'yesterday' => $today->subDay()->toDateString(),
                'tomorrow' => $today->addDay()->toDateString(),
            ],
            'canSee' => [
                'bookings' => $booking !== null,
                'totals' => $seesTotals,
                'pos' => $showPos,
                'accounting' => $showBooks,
                'hr' => $showStaff,
            ],
            'counts' => $figures['counts'] ?? null,
            'amounts' => $figures['amounts'] ?? null,
            'charts' => $figures['charts'] ?? null,
            'today' => $figures['today'] ?? [],
            'pools' => $view->isPools() ? $pools->for($user, $view->poolsDepartment, $today) : null,
            'pos' => $showPos ? $company->pos($today) : null,
            'finance' => $showBooks ? $company->finance($today) : null,
            'profitability' => $showBooks ? $company->profitability($today) : [],
            'hr' => $showStaff ? $company->staff() : null,
            'alerts' => $company->alerts($user),
        ]);
    }
}
