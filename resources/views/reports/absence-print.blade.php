@php
    use App\Enums\AttendanceStatus;

    $groups = $report['groups'];
    $totals = $report['totals'];
    $showSummary = count($groups) > 1;
    $orgName = 'جمعية ابن أبي زيد القيرواني';
    $printedAt = now()->format('d/m/Y');
    $markClass = [
        AttendanceStatus::ABSENT_UNJUSTIFIED->value => 'mark-absent',
        AttendanceStatus::ABSENT_JUSTIFIED->value => 'mark-excused',
        AttendanceStatus::PRESENT->value => 'mark-present',
        AttendanceStatus::UNMARKED->value => 'mark-empty',
    ];
@endphp
<!DOCTYPE html>
<html dir="rtl" lang="ar">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير الغياب: {{ $report['period_label'] }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        :root {
            --ink: #0d5d3f;
            --ink-soft: #e8f3ee;
            --gold: #b8860b;
            --text: #1f2d27;
            --muted: #6b7570;
            --line: #c9d3ce;
            --absent: #b42318;
            --absent-bg: #fde3e1;
            --excused: #92400e;
            --excused-bg: #fdecc8;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        @page { size: A4 landscape; margin: 9mm 8mm 10mm; }
        @page summary { size: A4 portrait; margin: 12mm 11mm; }

        html, body {
            background: #e9edeb;
            color: var(--text);
            font-family: 'Cairo', sans-serif;
            font-size: 9.5pt;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .toolbar {
            position: sticky; top: 0; z-index: 5;
            display: flex; gap: 10px; align-items: center; justify-content: space-between;
            padding: 10px 18px; background: var(--ink); color: #fff;
        }
        .toolbar p { font-size: 13px; opacity: .85; }
        .toolbar button {
            font: 700 13px 'Cairo', sans-serif; border: 0; border-radius: 8px;
            padding: 7px 18px; background: #fff; color: var(--ink); cursor: pointer;
        }

        .sheet {
            background: #fff; width: 281mm; min-height: 190mm; margin: 8mm auto; padding: 8mm 9mm;
            box-shadow: 0 6px 24px rgba(13, 93, 63, .12); break-after: page;
        }
        .sheet:last-of-type { break-after: auto; }
        .sheet.summary { page: summary; width: 188mm; min-height: 270mm; }

        .head { display: flex; align-items: center; gap: 12px; padding-bottom: 8px; border-bottom: 2.5px solid var(--ink); }
        .head img { width: 15mm; height: 15mm; object-fit: contain; border-radius: 50%; }
        .head .org { font-size: 9pt; color: var(--muted); font-weight: 600; }
        .head h1 { font-size: 17pt; font-weight: 900; color: var(--ink); line-height: 1.25; }
        .head .stamp { margin-inline-start: auto; text-align: end; font-size: 8.5pt; color: var(--muted); }
        .head .stamp strong { display: block; font-size: 11pt; color: var(--text); font-weight: 800; }

        .meta { display: flex; flex-wrap: wrap; gap: 4px 22px; margin: 7px 0 9px; font-size: 9.5pt; }
        .meta span { color: var(--muted); }
        .meta b { font-weight: 800; }

        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        tfoot { display: table-row-group; }
        tr { break-inside: avoid; }

        .register th, .register td { border: 1px solid var(--line); text-align: center; height: 5.7mm; }
        .register thead th { background: var(--ink); color: #fff; font-weight: 700; font-size: 8pt; line-height: 1.15; padding: 2px 1px; }
        .register thead th .day { display: block; font-size: 10pt; font-weight: 900; }
        .register thead th.off { background: #7f9c90; }
        .register .num { width: 7mm; color: var(--muted); font-size: 8pt; }
        .register .name { width: 48mm; text-align: right; padding: 0 6px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 48mm; }
        .register .sum { width: 13mm; font-weight: 800; }
        .register .sum-first { border-inline-start: 2px solid var(--ink); }
        .register tbody tr:nth-child(even) td.name, .register tbody tr:nth-child(even) td.num { background: #f6f8f7; }
        .register td.mark-absent { background: var(--absent-bg); color: var(--absent); font-weight: 900; }
        .register td.mark-excused { background: var(--excused-bg); color: var(--excused); font-weight: 900; }
        .register td.mark-present { color: #7aa892; font-size: 8pt; }
        .register td.count { color: var(--absent); font-weight: 900; }
        .register td.zero { color: #a8b5af; }
        .register .absent-total { color: var(--absent); font-size: 11pt; }
        .register tfoot td { background: var(--ink-soft); color: var(--ink); font-weight: 800; border-top: 2px solid var(--ink); }

        .legend { display: flex; flex-wrap: wrap; gap: 4px 16px; margin-top: 7px; font-size: 8.5pt; color: var(--muted); }
        .legend i { display: inline-block; width: 13px; height: 13px; border-radius: 2px; vertical-align: -2px; margin-inline-end: 4px; font-style: normal; text-align: center; line-height: 13px; font-weight: 900; font-size: 8pt; }

        .signatures { display: flex; justify-content: space-between; gap: 30mm; margin-top: 12mm; padding: 0 8mm; break-inside: avoid; }
        .signatures div { flex: 1; border-top: 1px dashed #8a9690; padding-top: 4px; text-align: center; font-weight: 700; font-size: 9.5pt; color: #4b5651; }

        .kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin: 10px 0 14px; }
        .kpi { border: 1px solid var(--line); border-radius: 8px; padding: 8px 10px; }
        .kpi span { display: block; font-size: 8.5pt; color: var(--muted); }
        .kpi strong { font-size: 18pt; font-weight: 900; line-height: 1.2; }
        .kpi.alert strong { color: var(--absent); }
        .kpi small { display: block; font-size: 8pt; color: var(--muted); }

        h2 { font-size: 11.5pt; font-weight: 800; color: var(--ink); margin: 12px 0 5px; }
        .ranking th, .ranking td { border-bottom: 1px solid #e1e7e4; padding: 3.5px 5px; text-align: center; font-size: 9pt; }
        .ranking th { background: var(--ink-soft); color: var(--ink); font-weight: 800; }
        .ranking td.text { text-align: right; }
        .ranking td.text small { display: block; color: var(--muted); font-size: 7.5pt; }
        .bar { display: flex; align-items: center; gap: 5px; }
        .bar span { flex: 1; height: 5px; background: #edf1ef; border-radius: 3px; overflow: hidden; }
        .bar span i { display: block; height: 100%; background: var(--ink); }
        .bar span i.high { background: var(--absent); }
        .bar span i.mid { background: var(--gold); }
        .bar b { width: 11mm; text-align: end; font-weight: 800; }

        .empty { padding: 20mm 0; text-align: center; color: var(--muted); font-size: 12pt; }

        @media print {
            html, body { background: #fff; }
            .toolbar { display: none; }
            .sheet { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
            .sheet.summary { width: auto; min-height: 0; }
        }
    </style>
</head>

<body>
    <div class="toolbar">
        <p>{{ $report['scope_label'] }}، {{ $report['period_label'] }}</p>
        <button type="button" onclick="window.print()">طباعة</button>
    </div>

    @if ($showSummary)
        @php($tone = fn ($rate) => match (true) { $rate >= 30 => 'high', $rate >= 15 => 'mid', default => '' })
        <section class="sheet summary">
            <header class="head">
                <img src="{{ asset('logo.jpg') }}" alt="">
                <div>
                    <p class="org">{{ $orgName }}</p>
                    <h1>تقرير الغياب العام</h1>
                </div>
                <div class="stamp"><strong>{{ $report['period_label'] }}</strong>{{ $report['scope_label'] }}</div>
            </header>

            <div class="kpis">
                <div class="kpi alert"><span>نسبة الغياب</span><strong>{{ $totals['rate'] }}%</strong><small>من {{ $totals['records'] }} حصة مسجلة</small></div>
                <div class="kpi alert"><span>مجموع الغياب</span><strong>{{ $totals['absent'] }}</strong><small>{{ $totals['unjustified'] }} بلا عذر، {{ $totals['justified'] }} بعذر</small></div>
                <div class="kpi"><span>الحضور</span><strong>{{ $totals['present'] }}</strong><small>حصة</small></div>
                <div class="kpi"><span>الطلاب</span><strong>{{ $totals['students'] }}</strong><small>في {{ count($groups) }} حلقة</small></div>
            </div>

            <h2>الحلقات مرتبة حسب نسبة الغياب</h2>
            <table class="ranking">
                <thead><tr><th>#</th><th>الحلقة</th><th>الطلاب</th><th>الغياب</th><th>بعذر</th><th style="width: 38mm">النسبة</th></tr></thead>
                <tbody>
                    @foreach (collect($groups)->filter(fn ($group) => $group['totals']['records'] > 0)->sortByDesc(fn ($group) => $group['totals']['rate'])->values() as $group)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td class="text">{{ $group['name'] }}<small>{{ $group['teacher_name'] }}</small></td>
                            <td>{{ count($group['students']) }}</td>
                            <td><b style="color: var(--absent)">{{ $group['totals']['absent'] }}</b></td>
                            <td>{{ $group['totals']['justified'] }}</td>
                            <td><div class="bar"><span><i class="{{ $tone($group['totals']['rate']) }}" style="width: {{ min($group['totals']['rate'], 100) }}%"></i></span><b>{{ $group['totals']['rate'] }}%</b></div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            @if (count($report['teachers']) > 1)
                <h2>الغياب في حلقات كل أستاذ</h2>
                <table class="ranking">
                    <thead><tr><th>#</th><th>الأستاذ</th><th>الحلقات</th><th>الطلاب</th><th>الغياب</th><th style="width: 38mm">النسبة</th></tr></thead>
                    <tbody>
                        @foreach ($report['teachers'] as $teacher)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td class="text">{{ $teacher['name'] }}</td>
                                <td>{{ $teacher['groups'] }}</td>
                                <td>{{ $teacher['students'] }}</td>
                                <td><b style="color: var(--absent)">{{ $teacher['absent'] }}</b></td>
                                <td><div class="bar"><span><i class="{{ $tone($teacher['rate']) }}" style="width: {{ min($teacher['rate'], 100) }}%"></i></span><b>{{ $teacher['rate'] }}%</b></div></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            @if (count($report['top_students']) > 0)
                <h2>الطلاب الأكثر غياباً</h2>
                <table class="ranking">
                    <thead><tr><th>#</th><th>الطالب</th><th>الحلقة</th><th>الغياب</th><th>بعذر</th><th>من أصل</th></tr></thead>
                    <tbody>
                        @foreach ($report['top_students'] as $student)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td class="text"><b>{{ $student['name'] }}</b></td>
                                <td class="text">{{ $student['group_name'] }}</td>
                                <td><b style="color: var(--absent)">{{ $student['absent'] }}</b></td>
                                <td>{{ $student['justified'] }}</td>
                                <td>{{ $student['records'] }} حصة</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    @endif

    @forelse ($groups as $group)
        <section class="sheet">
            <header class="head">
                <img src="{{ asset('logo.jpg') }}" alt="">
                <div>
                    <p class="org">{{ $orgName }}</p>
                    <h1>سجل الغياب</h1>
                </div>
                <div class="stamp"><strong>{{ $report['period_label'] }}</strong>طُبع في {{ $printedAt }}</div>
            </header>

            <div class="meta">
                <div><span>الحلقة:</span> <b>{{ $group['name'] }}</b></div>
                <div><span>الأستاذ:</span> <b>{{ $group['teacher_name'] }}</b></div>
                @if ($group['days_label'])
                    <div><span>أيام الحلقة:</span> <b>{{ $group['days_label'] }}</b></div>
                @endif
                <div><span>عدد الطلاب:</span> <b>{{ count($group['students']) }}</b></div>
                <div><span>نسبة الغياب:</span> <b style="color: var(--absent)">{{ $group['totals']['rate'] }}%</b></div>
            </div>

            <table class="register">
                <thead>
                    <tr>
                        <th class="num">#</th>
                        <th class="name">اسم الطالب</th>
                        @foreach ($group['columns'] as $column)
                            <th @class(['off' => ! $column['has_session']])>{{ $column['sub'] }}<span class="day">{{ $column['label'] }}</span></th>
                        @endforeach
                        <th class="sum sum-first">الغياب</th>
                        <th class="sum">بعذر</th>
                        <th class="sum">النسبة</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($group['students'] as $student)
                        <tr>
                            <td class="num">{{ $loop->iteration }}</td>
                            <td class="name">{{ $student['name'] }}</td>
                            @foreach ($group['columns'] as $column)
                                @php($cell = $student['cells'][$column['key']])
                                @if ($report['is_daily'])
                                    <td class="{{ $markClass[$cell->value] }}">{{ $cell->getMarkSymbol() }}</td>
                                @else
                                    <td class="{{ ($cell['absent'] ?? 0) > 0 ? 'count' : 'zero' }}">{{ $cell ? $cell['absent'] : '' }}</td>
                                @endif
                            @endforeach
                            <td class="sum sum-first absent-total">{{ $student['absent'] ?: '' }}</td>
                            <td class="sum">{{ $student['justified'] ?: '' }}</td>
                            <td class="sum">{{ $student['records'] ? round($student['rate']).'%' : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td class="num"></td>
                        <td class="name">المجموع</td>
                        @foreach ($group['columns'] as $column)
                            <td>{{ $column['absent'] ?: '' }}</td>
                        @endforeach
                        <td class="sum sum-first">{{ $group['totals']['absent'] }}</td>
                        <td class="sum">{{ $group['totals']['justified'] }}</td>
                        <td class="sum">{{ round($group['totals']['rate']) }}%</td>
                    </tr>
                </tfoot>
            </table>

            <div class="legend">
                @if ($report['is_daily'])
                    <span><i style="background: var(--absent-bg); color: var(--absent)">غ</i>غائب بلا عذر</span>
                    <span><i style="background: var(--excused-bg); color: var(--excused)">م</i>غائب بعذر</span>
                    <span><i style="color: #7aa892">✓</i>حاضر</span>
                    <span><i style="border: 1px solid var(--line)"></i>لم يُسجَّل</span>
                @else
                    <span>كل خانة تبيّن عدد أيام غياب الطالب في ذلك الشهر.</span>
                @endif
            </div>

            <div class="signatures">
                <div>توقيع الأستاذ</div>
                <div>توقيع الإدارة</div>
            </div>
        </section>
    @empty
        <section class="sheet"><p class="empty">لا توجد حلقات فيها طلاب ضمن هذا الاختيار.</p></section>
    @endforelse

    @if ($autoPrint)
        <script>
            window.addEventListener('load', function () {
                setTimeout(function () { window.print(); }, 350);
            });
        </script>
    @endif
</body>

</html>
