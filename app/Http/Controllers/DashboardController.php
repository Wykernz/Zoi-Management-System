<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly ReportService $reportService,
    ) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user()->load('roles.permissions');

        $data = $this->reportService->dashboardData($user);

        return view('dashboard.index', [
            'user' => $user,
            ...$data,
        ]);
    }
}
