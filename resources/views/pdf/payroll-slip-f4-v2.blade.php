<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Slip Gaji Karyawan - {{ $payroll->code }}</title>
    <style>
        @page {
            size: 215mm 325mm portrait;
            margin: 8mm 5mm 8mm 5mm;
        }

        * {
            box-sizing: border-box;
            font-family: Arial, Helvetica, sans-serif !important;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 7.5pt;
            color: #000000;
            background-color: #ffffff;
            margin: 0;
            padding: 0;
        }

        .page-break {
            page-break-after: always;
        }

        /* Flexible 2-Column Row Block: packs rows dynamically across F4 (215mm x 325mm) without splitting boxes */
        table.grid-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            background-color: #ffffff;
            margin: 0;
            padding: 0;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        table.grid-table tr.grid-row {
            page-break-inside: avoid;
            break-inside: avoid;
        }

        td.slip-cell {
            width: 50%;
            vertical-align: top;
            background-color: #ffffff;
        }

        td.slip-cell-left {
            padding: 0 1.5mm 2.5mm 0;
        }

        td.slip-cell-right {
            padding: 0 0 2.5mm 1.5mm;
        }

        /* Crisp outer box with single 1pt border to prevent double/broken DomPDF corners */
        .slip-box {
            width: 100%;
            border: 1pt solid #000000;
            background-color: #ffffff;
            page-break-inside: avoid;
        }

        /* Unified 4-Column Inner Table so all vertical & horizontal lines align seamlessly */
        table.slip-inner {
            width: 100%;
            border-collapse: collapse;
            background-color: #ffffff;
            margin: 0;
            padding: 0;
        }

        table.slip-inner td,
        table.slip-inner th {
            color: #000000;
            background-color: #ffffff;
            vertical-align: middle;
            line-height: 1.12;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        /* Header Title */
        .slip-title-cell {
            text-align: center;
            font-weight: bold;
            font-size: 8.4pt;
            text-transform: uppercase;
            padding: 3px 4.5px;
            border-bottom: 0.75pt solid #000000;
            letter-spacing: 0.2px;
        }

        .slip-subtitle {
            margin-top: 1px;
            font-size: 7.8pt;
            letter-spacing: 0.3px;
        }

        /* Meta Rows: Nama, Div/Jab, Periode, Hari/Tanggal, Telat, Absen Kerja */
        .meta-cell-left {
            padding: 2px 4.5px;
            font-size: 7.3pt;
            text-align: left;
            border-bottom: 0.75pt solid #000000;
        }

        .meta-cell-right {
            padding: 2px 4.5px;
            font-size: 7.3pt;
            text-align: right;
            border-bottom: 0.75pt solid #000000;
        }

        /* Financial Table Header */
        th.fin-th-left {
            width: 34.5%;
            padding: 2px 4.5px;
            font-size: 7.4pt;
            font-weight: bold;
            text-align: left;
            border-bottom: 0.75pt solid #000000;
        }

        th.fin-th-inc-val {
            width: 15.5%;
            padding: 2px 4.5px;
            font-size: 7.4pt;
            font-weight: bold;
            text-align: right;
            border-bottom: 0.75pt solid #000000;
            border-right: 0.75pt solid #000000;
        }

        th.fin-th-ded-val {
            width: 15.5%;
            padding: 2px 4.5px;
            font-size: 7.4pt;
            font-weight: bold;
            text-align: right;
            border-bottom: 0.75pt solid #000000;
        }

        /* Financial Body Cells */
        td.fin-td-label {
            padding: 1.5px 2px 1.5px 4.5px;
            font-size: 7.2pt;
            text-align: left;
            white-space: normal;
        }

        td.fin-td-inc-val {
            padding: 1.5px 4.5px 1.5px 2px;
            font-size: 7.2pt;
            text-align: right;
            white-space: nowrap;
            border-right: 0.75pt solid #000000;
        }

        td.fin-td-ded-val {
            padding: 1.5px 4.5px 1.5px 2px;
            font-size: 7.2pt;
            text-align: right;
            white-space: nowrap;
        }

        /* Total Row */
        td.total-td-label {
            padding: 2px 2px 2px 4.5px;
            font-size: 7.4pt;
            font-weight: bold;
            text-align: left;
            white-space: nowrap;
            border-top: 0.75pt solid #000000;
            border-bottom: 0.75pt solid #000000;
        }

        td.total-td-inc-val {
            padding: 2px 4.5px 2px 2px;
            font-size: 7.4pt;
            font-weight: bold;
            text-align: right;
            white-space: nowrap;
            border-top: 0.75pt solid #000000;
            border-bottom: 0.75pt solid #000000;
            border-right: 0.75pt solid #000000;
        }

        td.total-td-ded-val {
            padding: 2px 4.5px 2px 2px;
            font-size: 7.4pt;
            font-weight: bold;
            text-align: right;
            white-space: nowrap;
            border-top: 0.75pt solid #000000;
            border-bottom: 0.75pt solid #000000;
        }

        /* Summary Footer (Aligned directly on the 50% center grid) */
        td.sum-label {
            padding: 1.5px 4.5px;
            font-size: 7.6pt;
            font-weight: bold;
            text-align: left;
        }

        td.sum-label-first {
            padding-top: 2.5px;
        }

        td.sum-label-last {
            padding-bottom: 2.5px;
        }

        td.sum-sep {
            padding: 1.5px 4px;
            font-size: 7.6pt;
            font-weight: bold;
            text-align: left;
            white-space: nowrap;
        }

        td.sum-val {
            padding: 1.5px 4.5px;
            font-size: 7.6pt;
            font-weight: bold;
            text-align: right;
            white-space: nowrap;
        }

        .font-bold {
            font-weight: bold;
        }

        .italic {
            font-style: italic;
        }
    </style>
</head>

<body>
    @php
        $dateFormatted = Carbon\Carbon::parse($payroll->end_date)->locale('id')->translatedFormat('l, d/m/Y');
        $periodText = Carbon\Carbon::parse($payroll->start_date)->locale('id')->translatedFormat('d M Y') . ' - ' . Carbon\Carbon::parse($payroll->end_date)->locale('id')->translatedFormat('d M Y');
        $companyName = strtoupper($company->name_company ?? ($company->name ?? 'CV MEDIA NUGROHO MANDIRI'));
        $rows = $payroll->items->values()->chunk(2);
    @endphp

    @foreach ($rows as $rowItems)
        @php
            $pair = $rowItems->values();
        @endphp

        <table class="grid-table">
            <tr class="grid-row">
                @for ($col = 0; $col < 2; $col++)
                    @php
                        $item = $pair->get($col);
                    @endphp
                    <td class="slip-cell {{ $col === 0 ? 'slip-cell-left' : 'slip-cell-right' }}">
                        @if ($item)
                            @include('pdf.partials.payroll-slip-card', [
                                'item' => $item,
                                'payroll' => $payroll,
                                'companyName' => $companyName,
                                'dateFormatted' => $dateFormatted,
                                'periodText' => $periodText,
                                'remainingLoans' => $remainingLoans,
                                'attendanceSummaries' => $attendanceSummaries,
                            ])
                        @endif
                    </td>
                @endfor
            </tr>
        </table>
    @endforeach
</body>

</html>
