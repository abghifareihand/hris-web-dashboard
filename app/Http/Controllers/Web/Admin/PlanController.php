<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionPlan;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PlanController extends Controller
{
    public function index()
    {
        $plans = SubscriptionPlan::withCount('subscriptions')
            ->orderBy('sort_order')
            ->get()
            ->map(function (SubscriptionPlan $plan) {
                return [
                    'id' => $plan->id,
                    'slug' => $plan->slug,
                    'name' => $plan->name,
                    'badge' => $plan->badge,
                    'description' => $plan->description,
                    'price' => $plan->price,
                    'extra_employee_price' => $plan->extra_employee_price,
                    'duration_days' => $plan->duration_days,
                    'period' => $plan->duration_days > 0 ? 'bulan' : 'selamanya',
                    'max_employees' => $plan->max_employees,
                    'max_branches' => $plan->max_branches,
                    'max_divisions' => $plan->max_divisions,
                    'max_positions' => $plan->max_positions,
                    'max_shifts' => $plan->max_shifts,
                    'features' => $plan->features ?? [],
                    'is_popular' => $plan->is_popular,
                    'is_active' => $plan->is_active,
                    'subscribers_count' => $plan->subscriptions_count,
                ];
            });

        return Inertia::render('Admin/Plans/Index', [
            'plans' => $plans,
        ]);
    }

    public function update(Request $request, SubscriptionPlan $plan)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'badge' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:500',
            'price' => 'required|integer|min:0',
            'extra_employee_price' => 'required|integer|min:0',
            'max_employees' => 'nullable|integer|min:1',
            'max_branches' => 'nullable|integer|min:1',
            'max_divisions' => 'nullable|integer|min:1',
            'max_positions' => 'nullable|integer|min:1',
            'max_shifts' => 'nullable|integer|min:1',
            'is_active' => 'boolean',
        ]);

        $plan->update($validated);

        return back()->with('success', "Konfigurasi paket {$plan->name} berhasil diperbarui.");
    }
}
