<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Company;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\SubscriptionService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CompanyController extends Controller
{
    public function __construct(protected SubscriptionService $subscriptionService) {}

    public function index(Request $request)
    {
        $query = Company::with(['owner:id,name,email', 'subscription.plan:id,slug,name'])
            ->withCount('employees');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name_company', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('city', 'like', "%{$search}%");
            });
        }

        $companies = $query->latest()->paginate(10)->withQueryString();
        $companies->through(function (Company $company) {
            $summary = $this->subscriptionService->getSummary($company);
            $company->setAttribute('subscription_summary', [
                'status' => $summary['status'],
                'plan_slug' => $summary['plan_slug'],
                'plan_name' => $summary['plan_name'],
                'days_remaining' => $summary['days_remaining'],
                'ends_at_formatted' => $summary['ends_at_formatted'],
                'ends_at_input' => $summary['ends_at'] ? substr($summary['ends_at'], 0, 10) : '',
                'extra_employees' => $summary['extra_employees'],
                'employees_limit' => $summary['limits']['employees'],
                'employees_used' => $summary['usage']['employees'],
                'base_employees_quota' => $summary['pricing']['base_employees_quota'],
            ]);

            return $company;
        });

        $freePlan = SubscriptionPlan::where('slug', 'free')->first();
        $premiumPlan = SubscriptionPlan::where('slug', 'premium')->first();

        return Inertia::render('Admin/Companies/Index', [
            'companies' => $companies,
            'filters' => [
                'search' => $request->input('search', ''),
            ],
            'planPresets' => [
                'free_name' => $freePlan?->name ?? 'Akun Free',
                'premium_name' => $premiumPlan?->name ?? 'Paket Premium',
                'premium_base_employees' => (int) ($premiumPlan?->max_employees ?? 30),
                'premium_monthly_price' => (int) ($premiumPlan?->price ?? 30000),
                'premium_extra_price' => (int) ($premiumPlan?->extra_employee_price ?? 2000),
            ],
        ]);
    }

    public function create()
    {
        return Inertia::render('Admin/Companies/Create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'company_name' => 'required|string|max:255',
            'company_email' => 'required|email|unique:companies,email',
            'phone' => 'required|string|max:20',
            'province' => 'required|string|max:255',
            'city' => 'required|string|max:255',
            'business_type' => 'required|string|max:255',
        ]);

        DB::transaction(function () use ($validated) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'role' => 'owner',
            ]);

            Company::create([
                'user_id' => $user->id,
                'name_company' => $validated['company_name'],
                'email' => $validated['company_email'],
                'phone' => $validated['phone'],
                'province' => $validated['province'],
                'city' => $validated['city'],
                'business_type' => $validated['business_type'],
            ]);
        });

        return redirect()->route('admin.companies.index')->with('success', 'Perusahaan dan akun pemilik berhasil didaftarkan.');
    }

    public function edit(Company $company)
    {
        $company->load('owner:id,name,email');

        return Inertia::render('Admin/Companies/Edit', [
            'company' => $company,
        ]);
    }

    public function update(Request $request, Company $company)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => [
                'required',
                'email',
                Rule::unique('users', 'email')->ignore($company->user_id),
            ],
            'password' => 'nullable|string|min:8',
            'company_name' => 'required|string|max:255',
            'company_email' => [
                'required',
                'email',
                Rule::unique('companies', 'email')->ignore($company->id),
            ],
            'phone' => 'required|string|max:20',
            'province' => 'required|string|max:255',
            'city' => 'required|string|max:255',
            'business_type' => 'required|string|max:255',
        ]);

        DB::transaction(function () use ($validated, $company) {
            $user = $company->owner;
            if ($user) {
                $user->name = $validated['name'];
                $user->email = $validated['email'];
                if (!empty($validated['password'])) {
                    $user->password = Hash::make($validated['password']);
                }
                $user->save();
            }

            $company->update([
                'name_company' => $validated['company_name'],
                'email' => $validated['company_email'],
                'phone' => $validated['phone'],
                'province' => $validated['province'],
                'city' => $validated['city'],
                'business_type' => $validated['business_type'],
            ]);
        });

        return redirect()->route('admin.companies.index')->with('success', 'Data perusahaan berhasil diperbarui.');
    }

    public function destroy(Company $company)
    {
        $user = $company->owner;
        if ($user) {
            $user->delete();
        } else {
            $company->delete();
        }

        return redirect()->route('admin.companies.index')->with('success', 'Perusahaan berhasil dihapus dari sistem.');
    }
}
