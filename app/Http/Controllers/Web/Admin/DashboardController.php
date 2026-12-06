<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\Employee;
use App\Models\SubscriptionTransaction;
use App\Models\User;

class DashboardController extends Controller
{
    public function index()
    {
        $totalCompanies = Company::count();
        $totalEmployees = Employee::count();
        $totalOwners = User::where('role', 'owner')->count();
        $activeEmployees = Employee::where('is_active', true)->count();

        $activeSubscriptions = CompanySubscription::whereIn('status', [
            CompanySubscription::STATUS_TRIAL,
            CompanySubscription::STATUS_ACTIVE,
        ])
            ->where(function ($q) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
            })
            ->count();

        $monthlyRevenue = (int) SubscriptionTransaction::where('status', SubscriptionTransaction::STATUS_PAID)
            ->whereMonth('paid_at', now()->month)
            ->whereYear('paid_at', now()->year)
            ->sum('total_amount');

        // Recent companies
        $recentCompanies = Company::with('owner:id,name,email')
            ->latest()
            ->take(5)
            ->get();

        $stats = [
            'total_companies' => $totalCompanies,
            'total_employees' => $totalEmployees,
            'total_owners' => $totalOwners,
            'active_employees' => $activeEmployees,
            'active_subscriptions' => $activeSubscriptions,
            'monthly_revenue' => $monthlyRevenue,
        ];

        return Inertia::render('Admin/Dashboard/Index', [
            'stats' => $stats,
            'recentCompanies' => $recentCompanies,
        ]);
    }
}
