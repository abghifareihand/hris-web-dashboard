<?php

namespace App\Http\Controllers\Web\Owner\Finance;

use App\Http\Controllers\Controller;
use App\Models\CompanyPayrollSetting;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PayrollSettingController extends Controller
{
    public function index()
    {
        $company = auth()->user()->company;
        if (!$company) {
            abort(403, 'Perusahaan tidak ditemukan.');
        }

        $setting = $company->payrollSetting()->firstOrCreate(
            ['company_id' => $company->id],
            [
                'default_payroll_cycle' => 'monthly',
                'monthly_working_days' => 25,
                'weekly_working_days' => 6,
                'is_late_penalty_active' => true,
                'late_penalty_target' => 'salary_deduction',
                'is_half_day_enabled' => false,
                'half_day_threshold_percent' => 50,
                'half_day_allowance_mode' => 'half',
            ]
        );

        return Inertia::render('Owner/System/Settings/Payroll/Index', [
            'setting' => $setting,
        ]);
    }

    public function store(Request $request)
    {
        $company = auth()->user()->company;
        if (!$company) {
            abort(403, 'Perusahaan tidak ditemukan.');
        }

        $validated = $request->validate([
            'default_payroll_cycle' => 'required|in:monthly,weekly,daily',
            'monthly_working_days' => 'required|integer|min:1|max:31',
            'weekly_working_days' => 'required|integer|min:1|max:7',
            'is_late_penalty_active' => 'required|boolean',
            'late_penalty_target' => 'required|in:daily_allowance,salary_deduction',
            'is_half_day_enabled' => 'required|boolean',
            'half_day_threshold_percent' => 'required|integer|min:10|max:80',
            'half_day_allowance_mode' => 'required|in:half,zero,full',
            'notes' => 'nullable|string|max:500',
        ]);

        CompanyPayrollSetting::updateOrCreate(
            ['company_id' => $company->id],
            $validated
        );

        return redirect()->back()->with('success', 'Pengaturan kebijakan penggajian berhasil diperbarui.');
    }
}
