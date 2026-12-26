<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Http\Requests\CashClosingApproveRequest;
use App\Modules\Finance\Http\Requests\CashClosingStoreRequest;
use App\Modules\Finance\Http\Requests\CashCorrectionStoreRequest;
use App\Modules\Finance\Http\Requests\CashEntryStoreRequest;
use App\Modules\Finance\Http\Requests\CompanyTransferStoreRequest;
use App\Modules\Finance\Models\CashClosing;
use App\Modules\Finance\Models\CashTransaction;
use App\Modules\Finance\Models\ExpenseCategory;
use App\Modules\Finance\Models\PaymentMethod;
use App\Modules\Finance\Services\CashService;
use App\Modules\Users\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class CashController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly CashService $cash) {}

    /**
     * Kasa hareketleri (tarih gruplaması frontend'de; personel renk şeridi
     * için actor snapshot döner).
     */
    public function transactions(Request $request): JsonResponse
    {
        $this->authorize('finance.cash.view');

        $transactions = $this->cash->transactions([
            'date_from' => $request->query('date_from'),
            'date_to' => $request->query('date_to'),
            'type' => $request->query('type'),
            'actor_id' => $request->query('actor_id'),
            'payment_method_id' => $request->query('payment_method_id'),
            'company_id' => $request->query('company_id'),
            'q' => $request->query('q'),
        ]);

        return response()->json([
            'data' => $transactions->map(fn (CashTransaction $transaction) => $this->cash->transactionPayload($transaction)),
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        $this->authorize('finance.cash.view');

        $date = $request->query('date')
            ? CarbonImmutable::parse((string) $request->query('date'), config('littclinic.timezone'))
            : CarbonImmutable::now(config('littclinic.timezone'));

        return response()->json(['data' => $this->cash->summary($date)]);
    }

    public function overview(Request $request): JsonResponse
    {
        $this->authorize('finance.cash.view');

        $timezone = config('littclinic.timezone', 'Europe/Istanbul');
        $from = $request->query('date_from')
            ? CarbonImmutable::parse((string) $request->query('date_from'), $timezone)
            : CarbonImmutable::now($timezone)->startOfDay();
        $to = $request->query('date_to')
            ? CarbonImmutable::parse((string) $request->query('date_to'), $timezone)
            : CarbonImmutable::now($timezone)->endOfDay();

        return response()->json(['data' => $this->cash->overview($from, $to)]);
    }

    public function closings(Request $request): JsonResponse
    {
        $this->authorize('finance.cash.view');

        $closings = CashClosing::query()
            ->with(['closedBy:id,name', 'approvedBy:id,name'])
            ->orderByDesc('closing_date')
            ->limit(90)
            ->get()
            ->map(fn (CashClosing $closing) => $this->cash->closingPayload($closing));

        return response()->json(['data' => $closings]);
    }

    public function showClosing(Request $request, CashClosing $closing): JsonResponse
    {
        $this->authorize('finance.cash.view');

        return response()->json(['data' => $this->cash->closingPayload($closing)]);
    }

    public function close(CashClosingStoreRequest $request): JsonResponse
    {
        $this->authorize('finance.cash.close');

        $closing = $this->cash->close(
            CarbonImmutable::parse((string) $request->input('closing_date')),
            (string) $request->input('counted_cash'),
            $request->input('notes'),
            $request->user(),
        );

        return response()->json(['data' => $closing], 201);
    }

    public function approve(CashClosingApproveRequest $request, CashClosing $closing): JsonResponse
    {
        $this->authorize('finance.cash.approve');

        return response()->json([
            'data' => $this->cash->approve(
                $closing,
                (string) $request->input('decision'),
                $request->input('notes'),
                $request->user(),
            ),
        ]);
    }

    /**
     * Kapanış sonrası düzeltme (eski kayıt değişmez, yeni kayıt + audit).
     */
    public function correction(CashCorrectionStoreRequest $request, CashClosing $closing): JsonResponse
    {
        $this->authorize('finance.cash.approve');

        return response()->json([
            'data' => $this->cash->correction(
                $closing,
                (string) $request->input('amount'),
                (string) $request->input('direction'),
                (string) $request->input('description'),
                $request->user(),
            ),
        ], 201);
    }

    /**
     * Şirketler arası transfer: GİDER DEĞİL, ayrı işlem türü.
     */
    public function transfer(CompanyTransferStoreRequest $request): JsonResponse
    {
        $this->authorize('finance.expenses.manage');

        return response()->json([
            'data' => $this->cash->transfer(
                (int) $request->input('from_company_id'),
                (int) $request->input('to_company_id'),
                (string) $request->input('amount'),
                $request->input('notes'),
                $request->user(),
            ),
        ], 201);
    }

    /*
    |---------------------------------------------------------------
    | Form referans verileri
    |---------------------------------------------------------------
    */

    public function paymentMethods(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless(
            $user?->hasPermission('finance.cash.view') || $user?->hasPermission('finance.cash.entries.create'),
            403,
        );

        return response()->json([
            'data' => PaymentMethod::query()->where('is_active', true)->orderBy('sort_order')->get(),
            // Personel kasa giriş/çıkış formunda şirket (POS) seçebilsin; /companies yalnızca admin'e açıktır.
            'companies' => Company::query()
                ->where('is_active', true)
                ->orderBy('legal_name')
                ->get(['id', 'legal_name']),
        ]);
    }

    /**
     * Manuel kasa giriş/çıkış kaydı; personel kasa bilgilerini görmeden
     * yalnızca hareket oluşturur.
     */
    public function storeEntry(CashEntryStoreRequest $request): JsonResponse
    {
        $this->authorize('finance.cash.entries.create');

        $transaction = $this->cash->recordEntry(
            (string) $request->input('direction'),
            (string) $request->input('amount'),
            (int) $request->input('payment_method_id'),
            (int) $request->input('company_id'),
            (string) $request->input('description'),
            $request->input('notes'),
            $request->user(),
        );

        return response()->json([
            'data' => $this->cash->transactionPayload($transaction->load(['paymentMethod', 'company:id,legal_name'])),
        ], 201);
    }

    public function expenseCategories(): JsonResponse
    {
        $this->authorize('finance.expenses.view');

        return response()->json([
            'data' => ExpenseCategory::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function storeExpenseCategory(Request $request): JsonResponse
    {
        $this->authorize('finance.expenses.manage');

        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);

        return response()->json(['data' => ExpenseCategory::query()->create($data)], 201);
    }
}
