<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Status Pembayaran - {{ config('app.name', 'Absensi Gaji') }}</title>
    <style>
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: #f8fafc;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            color: #0f172a;
        }
        .card {
            width: 100%;
            max-width: 420px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 20px;
            padding: 32px 24px;
            text-align: center;
            box-shadow: 0 10px 25px -10px rgba(15, 23, 42, 0.1);
        }
        .icon {
            width: 64px;
            height: 64px;
            border-radius: 9999px;
            margin: 0 auto 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            font-weight: 700;
        }
        .icon.success {
            background: #ecfdf5;
            color: #059669;
        }
        .icon.failed {
            background: #fff1f2;
            color: #e11d48;
        }
        h1 {
            margin: 0 0 8px;
            font-size: 20px;
            font-weight: 700;
        }
        p {
            margin: 0;
            font-size: 14px;
            line-height: 1.6;
            color: #475569;
        }
        .ref {
            margin-top: 16px;
            padding: 10px 14px;
            background: #f1f5f9;
            border-radius: 10px;
            font-size: 12px;
            color: #334155;
            word-break: break-all;
        }
        .btn-close {
            display: none;
            width: 100%;
            margin-top: 20px;
            padding: 11px 16px;
            border: 0;
            border-radius: 12px;
            background: #ea580c;
            color: #ffffff;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-close:hover {
            background: #c2410c;
        }
    </style>
</head>
<body>
    <div class="card">
        @if ($status === 'success')
            <div class="icon success">✓</div>
            <h1>Pembayaran Selesai</h1>
            <p>Terima kasih! Jika pembayaran telah terkonfirmasi, status langganan perusahaan Anda akan aktif secara otomatis. Silakan tutup halaman ini untuk kembali ke aplikasi.</p>
        @else
            <div class="icon failed">!</div>
            <h1>Pembayaran Belum Selesai</h1>
            <p>Pembayaran dibatalkan atau kedaluwarsa. Anda dapat menutup halaman ini dan mencoba membayar ulang dari menu Detail Tagihan di aplikasi.</p>
        @endif

        @if (!empty($externalId))
            <div class="ref">Referensi Tagihan: <strong>{{ $externalId }}</strong></div>
        @endif

        <button id="close-preview-btn" type="button" class="btn-close">
            Tutup Preview
        </button>
    </div>

    <script>
        (function () {
            if (window.self === window.top) return;

            var payload = {
                type: 'xendit-payment-status',
                status: @json($status),
                externalId: @json($externalId)
            };

            try {
                window.parent.postMessage(payload, '*');
            } catch (e) {}

            var btn = document.getElementById('close-preview-btn');
            if (btn) {
                btn.style.display = 'inline-block';
                btn.addEventListener('click', function () {
                    window.parent.postMessage({
                        type: 'xendit-payment-status',
                        status: @json($status),
                        externalId: @json($externalId),
                        action: 'close'
                    }, '*');
                });
            }
        })();
    </script>
</body>
</html>
