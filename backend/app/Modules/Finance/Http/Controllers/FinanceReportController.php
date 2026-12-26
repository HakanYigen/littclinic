<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Services\FinanceReportService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class FinanceReportController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly FinanceReportService $reports) {}

    /**
     * Şirket bazlı gider raporu.
     * Filtreler: date_from, date_to, paying_company_id, supplier_id,
     * invoice_company_id, payment_method_id, expense_category_id, invoice_status.
     */
    public function companyExpenses(Request $request): JsonResponse
    {
        $this->authorize('finance.reports.view');

        return response()->json([
            'data' => $this->reports->companyExpenses([
                'date_from' => $request->query('date_from'),
                'date_to' => $request->query('date_to'),
                'paying_company_id' => $request->query('paying_company_id'),
                'supplier_id' => $request->query('supplier_id'),
                'invoice_company_id' => $request->query('invoice_company_id'),
                'payment_method_id' => $request->query('payment_method_id'),
                'expense_category_id' => $request->query('expense_category_id'),
                'invoice_status' => $request->query('invoice_status'),
            ]),
        ]);
    }
}
