<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Loan;
use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    /**
     * Send in-app notification to a specific user.
     *
     * @param User $user
     * @param array $data [
     *   'title'       => string,
     *   'message'     => string,
     *   'type'        => string ('leave', 'overtime', 'loan', 'reimbursement', 'announcement', 'payroll', 'schedule', 'employee', etc.),
     *   'route'       => ?string (target list screen route in mobile Flutter, e.g. 'leave_list'),
     *   'entity_id'   => mixed (id of leave, loan, etc.),
     *   'entity_type' => ?string ('leave_request', 'loan', etc.),
     *   'params'      => ?array (navigation arguments, e.g. ['id' => 12]),
     *   'link'        => ?string (web URL fallback),
     *   'icon'        => ?string ('calendar', 'clock', 'wallet', 'receipt', 'megaphone', 'banknotes', etc.)
     * ]
     */
    public static function sendToUser(User $user, array $data): void
    {
        try {
            $notification = new AppNotification($data);
            $user->notify($notification);

            // =========================================================================
            // FCM PUSH NOTIFICATION HOOK (FUTURE CONFIGURATION)
            // =========================================================================
            // Saat akun Firebase Cloud Messaging (FCM) sudah disetup,
            // baris ini tinggal diaktifkan untuk mengirim push notif ke HP Android / iOS.
            //
            // if (!empty($user->fcm_token)) {
            //     self::sendFcmPush($user->fcm_token, $data);
            // }
        } catch (\Throwable $e) {
            Log::error('NotificationService error [sendToUser]: ' . $e->getMessage(), [
                'user_id' => $user->id,
                'data'    => $data,
            ]);
        }
    }

    /**
     * Send in-app notification to the Owner of a Company.
     */
    public static function sendToOwner(Company $company, array $data): void
    {
        $owner = $company->owner;
        if ($owner) {
            self::sendToUser($owner, $data);
        }
    }

    /**
     * Send in-app notification to an Employee via their linked User account.
     */
    public static function sendToEmployee(Employee $employee, array $data): void
    {
        $user = $employee->user;
        if ($user) {
            self::sendToUser($user, $data);
        }
    }

    /**
     * Notify Company Owner (and Employee) when a loan becomes fully settled.
     */
    public static function notifyLoanSettled(Company $company, Loan $loan, int $settledCount, int $settledAmount): void
    {
        $loan->loadMissing('employee.user');
        $employee = $loan->employee;
        $employeeName = $employee?->name ?? 'Karyawan';
        $totalAmount = (int) round((float) $loan->amount);
        $totalFormatted = number_format($totalAmount, 0, ',', '.');
        $settledFormatted = number_format((float) $settledAmount, 0, ',', '.');

        if ($settledAmount >= $totalAmount) {
            $detailText = $settledCount > 1 ? " ({$settledCount} cicilan)" : '';
        } else {
            $detailText = $settledCount > 1
                ? " (sisa {$settledCount} cicilan Rp {$settledFormatted})"
                : " (sisa cicilan Rp {$settledFormatted})";
        }

        self::sendToOwner($company, [
            'title'       => 'Pelunasan Pinjaman',
            'message'     => "Pinjaman kasbon {$employeeName} sebesar Rp {$totalFormatted}{$detailText} telah dilunasi.",
            'type'        => 'loan',
            'route'       => 'loan_list',
            'entity_id'   => $loan->id,
            'entity_type' => 'loan',
            'params'      => ['id' => $loan->id],
            'link'        => route('owner.finance.loans.show', $loan->id),
            'icon'        => 'wallet',
        ]);

        if ($employee) {
            self::sendToEmployee($employee, [
                'title'       => 'Pinjaman Lunas',
                'message'     => "Pinjaman kasbon Anda sebesar Rp {$totalFormatted} telah dilunasi seluruhnya dan berstatus Lunas.",
                'type'        => 'loan',
                'route'       => 'loan_list',
                'entity_id'   => $loan->id,
                'entity_type' => 'loan',
                'params'      => ['id' => $loan->id],
                'icon'        => 'wallet',
            ]);
        }
    }

    /**
     * Notify Company Owner (and Employee when initiated by company) on loan cancellation.
     */
    public static function notifyLoanCancelled(Company $company, Loan $loan, string $reason = '', bool $cancelledByEmployee = false): void
    {
        $loan->loadMissing('employee.user');
        $employee = $loan->employee;
        $employeeName = $employee?->name ?? 'Karyawan';
        $totalFormatted = number_format((float) $loan->amount, 0, ',', '.');
        $reasonSuffix = $reason !== '' ? " Alasan: {$reason}" : '';

        $ownerMessage = $cancelledByEmployee
            ? "{$employeeName} membatalkan pengajuan pinjaman sebesar Rp {$totalFormatted}."
            : "Pinjaman kasbon {$employeeName} sebesar Rp {$totalFormatted} telah dibatalkan.{$reasonSuffix}";

        self::sendToOwner($company, [
            'title'       => 'Pembatalan Pinjaman',
            'message'     => $ownerMessage,
            'type'        => 'loan',
            'route'       => 'loan_list',
            'entity_id'   => $loan->id,
            'entity_type' => 'loan',
            'params'      => ['id' => $loan->id],
            'link'        => route('owner.finance.loans.show', $loan->id),
            'icon'        => 'wallet',
        ]);

        if (!$cancelledByEmployee && $employee) {
            self::sendToEmployee($employee, [
                'title'       => 'Pinjaman Dibatalkan',
                'message'     => "Pinjaman kasbon Anda sebesar Rp {$totalFormatted} telah dibatalkan oleh pihak perusahaan.{$reasonSuffix}",
                'type'        => 'loan',
                'route'       => 'loan_list',
                'entity_id'   => $loan->id,
                'entity_type' => 'loan',
                'params'      => ['id' => $loan->id],
                'icon'        => 'wallet',
            ]);
        }
    }

    /**
     * Send in-app notification to multiple employees (e.g. for Announcements).
     *
     * @param iterable|array $employees List of Employee or User models
     * @param array $data
     */
    public static function sendToEmployees(iterable $employees, array $data): void
    {
        foreach ($employees as $emp) {
            if ($emp instanceof Employee) {
                self::sendToEmployee($emp, $data);
            } elseif ($emp instanceof User) {
                self::sendToUser($emp, $data);
            }
        }
    }

    /**
     * FCM Push Notification dispatcher placeholder.
     * Configure this method when Firebase FCM server key / credentials are ready.
     */
    protected static function sendFcmPush(string $fcmToken, array $data): void
    {
        // TODO: Integrasikan FCM service (contoh: Kreait Firebase / HTTP v1 API)
        // Log::info('FCM push dispatch placeholder to token: ' . substr($fcmToken, 0, 10) . '...');
    }
}
