<?php

namespace App\Http\Controllers\Web\Owner\Management;

use App\Exceptions\SubscriptionQuotaException;
use App\Http\Controllers\Controller;
use App\Models\PendingEmployee;
use App\Models\User;
use App\Models\Employee;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Position;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class PendingEmployeeController extends Controller
{
    public function index(Request $request)
    {
        $company = auth()->user()->company;

        if (!$company) {
            abort(403, 'Anda tidak memiliki akses perusahaan.');
        }

        $query = PendingEmployee::where('company_id', $company->id)
            ->where('status', 'pending')
            ->with(['branch:id,name', 'division:id,name', 'position:id,name']);

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->input('branch_id'));
        }

        if ($request->filled('division_id')) {
            $query->where('division_id', $request->input('division_id'));
        }

        if ($request->filled('position_id')) {
            $query->where('position_id', $request->input('position_id'));
        }

        $this->scopeBranchDivision($query);

        $branches = $this->getAllowedBranches($company->id);
        $divisions = $this->getAllowedDivisions($company->id);

        $positions = Position::where('company_id', $company->id)
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $pendingEmployees = $query->latest()
            ->paginate($request->input('per_page', 10))
            ->withQueryString();

        return Inertia::render('Owner/Management/Employees/Pending/Index', [
            'pendingEmployees' => $pendingEmployees,
            'branches' => $branches,
            'divisions' => $divisions,
            'positions' => $positions,
            'filters' => [
                'search' => $request->search,
                'branch_id' => $request->branch_id,
                'division_id' => $request->division_id,
                'position_id' => $request->position_id,
            ],
        ]);
    }

    public function approve(Request $request, $id)
    {
        $company = auth()->user()->company;

        if (!$company) {
            abort(403, 'Anda tidak memiliki akses perusahaan.');
        }

        $pending = PendingEmployee::where('company_id', $company->id)
            ->where('status', 'pending')
            ->findOrFail($id);

        if (!$this->canAccessBranch($pending->branch_id) || !$this->canAccessDivision($pending->division_id)) {
            abort(403, 'Anda tidak memiliki hak akses untuk memproses calon karyawan ini.');
        }

        if (User::where('email', $pending->email)->exists() || Employee::where('email', $pending->email)->exists()) {
            return redirect()->back()->with('error', 'Email pendaftar sudah terdaftar di sistem.');
        }

        $quotaCheck = app(\App\Services\SubscriptionService::class)->checkResourceQuota($company, 'employees');
        if (!$quotaCheck['allowed']) {
            return redirect()->back()->with('error', $quotaCheck['message']);
        }

        try {
            DB::beginTransaction();

            $pending = PendingEmployee::where('company_id', $company->id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->find($id);

            if (!$pending) {
                DB::rollBack();
                return redirect()->back()->with('error', 'Data calon karyawan sudah diproses atau tidak ditemukan.');
            }

            app(\App\Services\SubscriptionService::class)->lockAndAssertResourceQuota($company, 'employees');

            $user = User::create([
                'name' => $pending->name,
                'email' => $pending->email,
                'phone' => $pending->phone,
                'address' => $pending->address,
                'password' => $pending->password,
                'role' => 'employee',
            ]);

            $newEmployee = Employee::create([
                'user_id' => $user->id,
                'company_id' => $company->id,
                'branch_id' => $pending->branch_id,
                'division_id' => $pending->division_id,
                'position_id' => $pending->position_id,
                'name' => $pending->name,
                'email' => $pending->email,
                'is_active' => true,
            ]);

            // Auto-generate leave balances for the new employee
            $categories = \App\Models\LeaveCategory::where('company_id', $company->id)->get();
            $currentYear = (int) date('Y');
            foreach ($categories as $cat) {
                \App\Models\LeaveBalance::firstOrCreate([
                    'company_id' => $company->id,
                    'employee_id' => $newEmployee->id,
                    'leave_category_id' => $cat->id,
                    'year' => $currentYear,
                ], [
                    'quota' => $cat->default_quota,
                    'used' => 0,
                ]);
            }

            $pending->update(['status' => 'approved']);

            DB::commit();

            return redirect()->route('owner.management.employees.pending.index')
                ->with('success', 'Karyawan berhasil disetujui dan ditambahkan.');

        } catch (SubscriptionQuotaException $e) {
            DB::rollBack();
            return redirect()->back()->with('error', $e->getMessage());
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal memproses persetujuan: ' . $e->getMessage());
        }
    }

    public function reject(Request $request, $id)
    {
        $company = auth()->user()->company;

        if (!$company) {
            abort(403, 'Anda tidak memiliki akses perusahaan.');
        }

        $pending = PendingEmployee::where('company_id', $company->id)
            ->where('status', 'pending')
            ->findOrFail($id);

        if (!$this->canAccessBranch($pending->branch_id) || !$this->canAccessDivision($pending->division_id)) {
            abort(403, 'Anda tidak memiliki hak akses untuk memproses calon karyawan ini.');
        }

        $pending->delete();

        return redirect()->route('owner.management.employees.pending.index')
            ->with('success', 'Pendaftaran calon karyawan telah ditolak dan data telah dihapus.');
    }

    public function destroy(Request $request, $id)
    {
        $company = auth()->user()->company;

        if (!$company) {
            abort(403, 'Anda tidak memiliki akses perusahaan.');
        }

        $pending = PendingEmployee::where('company_id', $company->id)->find($id);

        if (!$pending) {
            return redirect()->route('owner.management.employees.pending.index')
                ->with('error', 'Data calon karyawan tidak ditemukan.');
        }

        if (!$this->canAccessBranch($pending->branch_id) || !$this->canAccessDivision($pending->division_id)) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus calon karyawan ini.');
        }

        if ($pending->status === 'approved') {
            return redirect()->route('owner.management.employees.pending.index')
                ->with('error', 'Calon karyawan yang sudah disetujui tidak dapat dihapus dari daftar ini.');
        }

        $pending->delete();

        return redirect()->route('owner.management.employees.pending.index')
            ->with('success', 'Data calon karyawan berhasil dihapus.');
    }
}
