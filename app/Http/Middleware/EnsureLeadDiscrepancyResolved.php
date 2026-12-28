<?php

namespace App\Http\Middleware;

use App\Models\Lead;
use App\Models\SalesMeeting;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureLeadDiscrepancyResolved
{
    /**
     * sady: تا زمانی که مغایرت اطلاعات لید توسط تیم لید مارکتینگ تعیین تکلیف
     * نشده، هیچ اقدام گردشکاری روی لید (به‌جز بررسی/اصلاح مغایرت و یادداشت) مجاز نیست.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $lead = $request->route('lead');

        if (! $lead instanceof Lead) {
            $meeting = $request->route('salesMeeting');
            if ($meeting instanceof SalesMeeting) {
                $lead = $meeting->lead;
            }
        }

        if ($lead instanceof Lead && $lead->hasUnresolvedDiscrepancy()) {
            return ApiResponse::error(
                'lead_discrepancy_unresolved',
                'این لید مغایرت اطلاعات دارد؛ ابتدا باید توسط تیم لید مارکتینگ بررسی و تعیین تکلیف شود.',
                [],
                422
            );
        }

        return $next($request);
    }
}
