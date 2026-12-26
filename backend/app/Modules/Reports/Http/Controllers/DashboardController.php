<?php

namespace App\Modules\Reports\Http\Controllers;

use App\Modules\Reports\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardService $service): JsonResponse
    {
        return response()->json(['data' => $service->for($request->user())]);
    }
}
