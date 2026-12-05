<?php

namespace App\Http\Controllers\Web\Owner\Finance;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Employee;
use App\Models\Branch;
use App\Models\Division;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Inertia\Inertia;

class LoanController extends Controller
{
    public function pending(Request $request)
    {
        $company = Auth::user()->company;
        if (!$company) {
            return redirect()->back()->with('error', 'Perusahaan tidak ditemukan.');
        }

        $query = Loan::with(['employee:id,name,nip,basic_salary,branch_id,division_id,payroll_cycle', 'employee.branch:id,name', 'employee.division:id,name'])
            ->where('company_id', $company->id)
            ->where('status', 'pending');

        if ($request->filled('branch_id')) {
            $query->whereHas('employee', function ($q) use ($request) {
                $q->where('branch_id', $request->branch_id);
            });
        }

        if ($request->filled('division_id')) {
            $query->whereHas('employee', function ($q) use ($request) {
                $q->where('division_id', $request->division_id);
            });
        }

        if ($request->filled('date')) {
            $query->whereDate('date', $request->date);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('employee', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('nip', 'like', "%{$search}%");
            });
        }

        $this->scopeByEmployeeRelation($query);

        $pendingLoans = $query->latest('date')->paginate(10)->withQueryString();
        $branches = $this->getAllowedBranches($company->id);
        $divisions = $this->getAllowedDivisions($company->id);

        return Inertia::render('Owner/Finance/Loans/Pending/Index', [
            'pendingLoans' => $pendingLoans,
            'branches' => $branches,
            'divisions' => $divisions,
            'filters' => $request->only(['search', 'branch_id', 'division_id', 'date']),
        ]);
    }

    public function approve($id)
    {
        $company = Auth::user()->company;
        $loan = Loan::where('company_id', $company->id)->with('employee')->findOrFail($id);

        if (!$this->canAccessEmployee($loan->employee)) {
            abort(403, 'Anda tidak memiliki hak akses untuk memproses pinjaman karyawan ini.');
        }

        $loan->status = 'approved';
        $loan->save();

        $loan->generateInstallments();

        return redirect()->back()->with('success', 'Pengajuan pinjaman berhasil disetujui.');
    }

    public function reject(Request $request, $id)
    {
        $company = Auth::user()->company;
        $loan = Loan::where('company_id', $company->id)->with('employee')->findOrFail($id);

        if (!$this->canAccessEmployee($loan->employee)) {
            abort(403, 'Anda tidak memiliki hak akses untuk memproses pinjaman karyawan ini.');
        }

        $loan->status = 'rejected';
        $loan->save();

        return redirect()->back()->with('success', 'Pengajuan pinjaman berhasil ditolak.');
    }

    public function index(Request $request)
    {
        $company = Auth::user()->company;
        if (!$company) {
            return redirect()->back()->with('error', 'Perusahaan tidak ditemukan.');
        }

        $query = Loan::with([
            'employee:id,name,nip,branch_id,division_id,payroll_cycle',
            'employee.branch:id,name',
            'employee.division:id,name',
            'installments'
        ])->where('company_id', $company->id);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        } else {
            $query->whereIn('status', ['approved', 'paid']);
        }

        if ($request->filled('branch_id')) {
            $query->whereHas('employee', function ($q) use ($request) {
                $q->where('branch_id', $request->branch_id);
            });
        }

        if ($request->filled('division_id')) {
            $query->whereHas('employee', function ($q) use ($request) {
                $q->where('division_id', $request->division_id);
            });
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('employee', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('nip', 'like', "%{$search}%");
            });
        }

        if ($request->filled('start_date')) {
            $query->whereDate('date', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('date', '<=', $request->end_date);
        }

        $this->scopeByEmployeeRelation($query);

        $loans = $query->latest('date')->paginate(10)->withQueryString();
        $branches = $this->getAllowedBranches($company->id);
        $divisions = $this->getAllowedDivisions($company->id);

        $statsQuery = Loan::where('company_id', $company->id);
        $this->scopeByEmployeeRelation($statsQuery);

        $stats = [
            'total_active_loan' => (clone $statsQuery)->where('status', 'approved')->sum('amount'),
            'total_paid_loan' => (clone $statsQuery)->where('status', 'paid')->sum('amount'),
            'pending_count' => (clone $statsQuery)->where('status', 'pending')->count(),
        ];

        return Inertia::render('Owner/Finance/Loans/Index', [
            'loans' => $loans,
            'branches' => $branches,
            'divisions' => $divisions,
            'stats' => $stats,
            'filters' => $request->only(['status', 'search', 'start_date', 'end_date', 'branch_id', 'division_id']),
        ]);
    }

    public function create()
    {
        $company = Auth::user()->company;
        $empQuery = Employee::where('company_id', $company->id)
            ->where('is_active', true);

        $employees = $this->scopeBranchDivision($empQuery)
            ->select('id', 'name', 'nip', 'basic_salary', 'payroll_cycle')
            ->orderBy('name')
            ->get();
        
        $loanSetting = $company->loanSetting()->first();

        return Inertia::render('Owner/Finance/Loans/Create', [
            'employees' => $employees,
            'loanSetting' => $loanSetting,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'date' => 'required|date',
            'amount' => 'required|numeric|min:1',
            'tenor' => 'required|integer|min:1|max:60',
            'description' => 'nullable|string',
        ]);

        $company = Auth::user()->company;
        $employee = Employee::where('company_id', $company->id)->findOrFail($request->employee_id);

        if (!$this->canAccessEmployee($employee)) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuat pinjaman karyawan ini.');
        }

        $cycle = $employee->payroll_cycle ?? 'monthly';
        $cycleUnit = match ($cycle) {
            'daily' => 'hari',
            'weekly' => 'minggu',
            default => 'bulan',
        };

        $amount = (float) $request->amount;
        $tenor = (int) $request->tenor;
        $installmentPerCycle = round($amount / $tenor);
        $basicSalary = (float) ($employee->basic_salary ?? 0);

        $maxAllowedInstallment = round($basicSalary * 0.35);
        $ratioPercentage = $basicSalary > 0 ? (float) round(($installmentPerCycle / $basicSalary) * 100, 1) : 0;

        if ($basicSalary > 0 && $installmentPerCycle > $maxAllowedInstallment) {
            $recommendedMinTenor = ceil($amount / $maxAllowedInstallment);
            $recommendedMaxAmount = floor($maxAllowedInstallment * $tenor);
            $message = "Estimasi cicilan kasbon Rp " . number_format($installmentPerCycle, 0, ',', '.') . "/{$cycleUnit} ({$ratioPercentage}% dari gaji {$cycleUnit}an) melebihi batas kebijakan 35% dari gaji pokok (Maks. Rp " . number_format($maxAllowedInstallment, 0, ',', '.') . "/{$cycleUnit}).";

            return redirect()->back()->withInput()->withErrors([
                'amount' => "{$message} Solusi: Ubah tenor minimal menjadi {$recommendedMinTenor} {$cycleUnit} atau kurangi nominal pinjaman maksimal Rp " . number_format($recommendedMaxAmount, 0, ',', '.') . "."
            ]);
        }

        $loanSetting = $company->loanSetting()->first();
        if ($loanSetting) {
            if ($loanSetting->max_loan_amount && $request->amount > $loanSetting->max_loan_amount) {
                return redirect()->back()->withInput()->withErrors([
                    'amount' => 'Nominal pinjaman melebihi batas maksimal perusahaan (Maksimal: Rp ' . number_format($loanSetting->max_loan_amount, 0, ',', '.') . ').'
                ]);
            }
            if ($cycle === 'monthly' && $loanSetting->max_tenor_months && $request->tenor > $loanSetting->max_tenor_months) {
                return redirect()->back()->withInput()->withErrors([
                    'tenor' => 'Durasi tenor melebihi batas maksimal perusahaan (Maksimal: ' . $loanSetting->max_tenor_months . ' bulan).'
                ]);
            }
        }

        $loan = Loan::create([
            'company_id' => $company->id,
            'employee_id' => $request->employee_id,
            'date' => $request->date,
            'amount' => $request->amount,
            'tenor' => $request->tenor,
            'description' => $request->description,
            'status' => 'approved',
        ]);

        $loan->generateInstallments();

        return redirect()->route('owner.finance.loans.index')->with('success', 'Pinjaman berhasil dibuat.');
    }

    public function show($id)
    {
        $company = Auth::user()->company;
        $loan = Loan::with([
            'employee:id,company_id,name,nip,basic_salary,branch_id,division_id,position_id,payroll_cycle',
            'employee.division:id,name',
            'employee.position:id,name',
            'employee.branch:id,name',
            'installments' => function ($q) {
                $q->orderBy('due_date', 'asc');
            }
        ])->where('company_id', $company->id)->findOrFail($id);

        if (!$this->canAccessEmployee($loan->employee)) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat pinjaman karyawan ini.');
        }

        return Inertia::render('Owner/Finance/Loans/Show', [
            'loan' => $loan,
        ]);
    }

    public function destroy($id)
    {
        $company = Auth::user()->company;
        $loan = Loan::where('company_id', $company->id)->with('employee')->findOrFail($id);

        if (!$this->canAccessEmployee($loan->employee)) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus pinjaman karyawan ini.');
        }

        if ($loan->status === 'paid') {
            return redirect()->back()->with('error', 'Pinjaman yang sudah berstatus lunas tidak dapat dihapus.');
        }

        if ($loan->status === 'approved') {
            return redirect()->back()->with('error', 'Pinjaman yang sedang berjalan / sudah disetujui tidak dapat dihapus.');
        }

        if ($loan->status === 'pending') {
            return redirect()->back()->with('error', 'Pengajuan pinjaman yang masih pending tidak dapat dihapus. Silakan setujui atau tolak terlebih dahulu.');
        }

        if (!in_array($loan->status, ['rejected', 'cancelled'])) {
            return redirect()->back()->with('error', 'Hanya pinjaman yang ditolak atau dibatalkan yang dapat dihapus.');
        }

        $hasPaidInstallment = $loan->installments()->where('status', 'paid')->exists();
        if ($hasPaidInstallment) {
            return redirect()->back()->with('error', 'Pinjaman yang sudah memiliki riwayat pembayaran tidak dapat dihapus.');
        }

        $installmentIds = $loan->installments()->pluck('id');
        $isAttachedToPayroll = \App\Models\PayrollItem::whereIn('loan_installment_id', $installmentIds)->exists();
        if ($isAttachedToPayroll) {
            return redirect()->back()->with('error', 'Pinjaman ini memiliki cicilan yang sedang diproses dalam penggajian dan tidak dapat dihapus.');
        }

        $loan->delete();

        return redirect()->route('owner.finance.loans.index')->with('success', 'Data pinjaman berhasil dihapus.');
    }

    public function updateInstallment(Request $request, $id, $installmentId)
    {
        $company = Auth::user()->company;
        $loan = Loan::where('company_id', $company->id)->with('employee')->findOrFail($id);

        if (!$this->canAccessEmployee($loan->employee)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah cicilan pinjaman karyawan ini.');
        }
        
        $installment = LoanInstallment::where('loan_id', $loan->id)->findOrFail($installmentId);
        
        $installment->status = $installment->status === 'paid' ? 'unpaid' : 'paid';
        $installment->save();

        $unpaidCount = $loan->installments()->where('status', 'unpaid')->count();
        $loan->status = $unpaidCount === 0 ? 'paid' : 'approved';
        $loan->save();

        return redirect()->back()->with('success', 'Status cicilan berhasil diperbarui.');
    }

    public function settleAll($id)
    {
        $company = Auth::user()->company;
        $loan = Loan::where('company_id', $company->id)->with(['employee', 'installments'])->findOrFail($id);

        if (!$this->canAccessEmployee($loan->employee)) {
            abort(403, 'Anda tidak memiliki hak akses untuk melunasi pinjaman karyawan ini.');
        }

        if ($loan->status !== 'approved') {
            return redirect()->back()->with('error', 'Hanya pinjaman yang sedang berjalan yang dapat dilunasi sekaligus.');
        }

        $unpaidInstallments = $loan->installments->where('status', 'unpaid');
        if ($unpaidInstallments->isEmpty()) {
            $loan->status = 'paid';
            $loan->save();
            return redirect()->back()->with('success', 'Seluruh cicilan pinjaman ini sudah berstatus lunas.');
        }

        if ($this->hasActivePayrollAttachment($unpaidInstallments->pluck('id'))) {
            return redirect()->back()->with('error', 'Sebagian cicilan pinjaman ini sedang diproses dalam batch penggajian aktif. Selesaikan atau batalkan payroll tersebut terlebih dahulu.');
        }

        $settledCount = $unpaidInstallments->count();
        $settledAmount = (int) $unpaidInstallments->sum('amount');

        DB::transaction(function () use ($loan) {
            $loan->installments()->where('status', 'unpaid')->update([
                'status' => 'paid',
            ]);
            $loan->status = 'paid';
            $loan->save();
        });

        return redirect()->back()->with('success', "Berhasil melunasi {$settledCount} sisa cicilan (Rp " . number_format($settledAmount, 0, ',', '.') . '). Status pinjaman kini Lunas.');
    }

    public function cancel(Request $request, $id)
    {
        $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        $company = Auth::user()->company;
        $loan = Loan::where('company_id', $company->id)->with(['employee', 'installments'])->findOrFail($id);

        if (!$this->canAccessEmployee($loan->employee)) {
            abort(403, 'Anda tidak memiliki hak akses untuk membatalkan pinjaman karyawan ini.');
        }

        if ($loan->status !== 'approved') {
            return redirect()->back()->with('error', 'Hanya pinjaman yang sedang berjalan (disetujui) yang dapat dibatalkan.');
        }

        if ($loan->installments->where('status', 'paid')->isNotEmpty()) {
            return redirect()->back()->with('error', 'Pinjaman yang sudah memiliki riwayat cicilan lunas tidak dapat dibatalkan. Gunakan fitur pelunasan sisa pinjaman.');
        }

        if ($this->hasActivePayrollAttachment($loan->installments->pluck('id'))) {
            return redirect()->back()->with('error', 'Pinjaman ini memiliki cicilan yang sedang diproses dalam batch penggajian aktif dan tidak dapat dibatalkan.');
        }

        $reason = trim((string) $request->input('reason', ''));

        DB::transaction(function () use ($loan, $reason) {
            $loan->installments()->delete();
            $loan->status = 'cancelled';
            if ($reason !== '') {
                $prefix = $loan->description ? trim($loan->description) . "\n\n" : '';
                $loan->description = $prefix . '[Dibatalkan]: ' . $reason;
            }
            $loan->save();
        });

        if ($loan->employee) {
            \App\Services\NotificationService::sendToEmployee($loan->employee, [
                'title' => 'Pinjaman Dibatalkan',
                'message' => 'Pinjaman kasbon Anda sebesar Rp ' . number_format($loan->amount, 0, ',', '.') . ' telah dibatalkan oleh pihak perusahaan.' . ($reason !== '' ? ' Alasan: ' . $reason : ''),
                'type' => 'loan',
                'route' => 'loan_list',
                'entity_id' => $loan->id,
                'entity_type' => 'loan',
                'icon' => 'wallet',
            ]);
        }

        return redirect()->back()->with('success', 'Pinjaman berhasil dibatalkan dan jadwal cicilan telah dibersihkan.');
    }

    /**
     * Check whether any installment is attached to a non-cancelled payroll batch.
     */
    private function hasActivePayrollAttachment($installmentIds): bool
    {
        if ($installmentIds->isEmpty()) {
            return false;
        }

        return \App\Models\PayrollItem::whereIn('loan_installment_id', $installmentIds)
            ->whereHas('payroll', function ($q) {
                $q->where('status', '!=', 'cancelled');
            })
            ->exists();
    }
}
