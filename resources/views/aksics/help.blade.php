@php
    $en = fn (string $text) => '<bdi>'.e($text).'</bdi>';
    $reports = \App\Support\AksicReports::visibleTo(auth()->user());
    $groupTitles = \App\Support\AksicReports::GROUPS;
    $shot = fn (string $name, string $caption) => '<figure><img src="'.asset('help/aksic/'.$name.'.png').'" alt="'.e($caption).'" loading="lazy"><figcaption>'.e($caption).'</figcaption></figure>';
    $toc = [
        'start' => 'کہاں سے شروع کریں',
        'cases' => 'کیسز کی فہرست اور فلٹر',
        'import' => 'Excel سے کیسز لانا',
        'approve' => 'منظوری (ایک یا بہت سے کیس)',
        'claims' => 'کلیم کیسے لگائیں',
        'previous' => 'پچھلے کلیم کہاں ہیں',
        'reports' => 'رپورٹس اور پرنٹ',
        'settings' => 'سرور کی ترتیبات (ایڈمن کے لیے)',
    ];
@endphp
<x-app-layout>
    <x-slot name="header">
        <x-page-header title="AKSIC Guide" :createRoute="null" createLabel="" :showSearch="false" :showRefresh="false" backRoute="aksic.index" />
    </x-slot>

    @push('header')
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400..700&family=Noto+Nastaliq+Urdu:wght@400..700&display=swap" rel="stylesheet">
        <style>
            .ag { font-family: 'Noto Nastaliq Urdu', 'Jameel Noori Nastaleeq', 'Noto Naskh Arabic', Tahoma, serif; font-size: 17px; line-height: 2.8; color: #1d1d1f; direction: rtl; text-align: right; }
            .ag-wrap { max-width: 64rem; margin: 0 auto; padding: 16px 16px 56px; }
            .ag-layout { display: grid; gap: 20px; grid-template-columns: 1fr; align-items: start; }
            @media (min-width: 1024px) { .ag-layout { grid-template-columns: 250px minmax(0, 1fr); } .ag-toc { position: sticky; top: 16px; } }
            .ag-toc, .ag section { background: #fff; border: 1px solid #e5e5ea; border-radius: 14px; box-shadow: 0 1px 2px rgba(0,0,0,.04); }
            .ag-toc { padding: 12px 18px; font-size: 15px; line-height: 2.6; }
            .ag-toc b { display: block; color: #1e3a8a; font-size: 17px; }
            .ag-toc ol { margin: 0; padding-inline-start: 24px; list-style: decimal; }
            .ag-toc a { color: #1d1d1f; text-decoration: none; } .ag-toc a:hover { color: #1e3a8a; text-decoration: underline; }
            .ag-main { display: flex; flex-direction: column; gap: 18px; min-width: 0; }
            .ag section { padding: 16px 26px 20px; scroll-margin-top: 16px; }
            .ag h2 { margin: 0 0 8px; padding-bottom: 4px; border-bottom: 2px solid #e8edf7; font-size: 23px; font-weight: 700; line-height: 2.2; color: #1e3a8a; }
            .ag p { margin: 8px 0; }
            .ag ol, .ag ul { margin: 6px 0; padding-inline-start: 28px; } .ag ol { list-style: decimal; } .ag ul { list-style: disc; } .ag li { margin: 5px 0; }
            .ag bdi, .ag .en { direction: ltr; unicode-bidi: isolate; display: inline-block; padding: 0 7px; border-radius: 7px; background: #eef4ff; color: #0b3d91; font-family: 'Inter', -apple-system, Arial, sans-serif; font-size: 13px; font-weight: 600; line-height: 1.6; vertical-align: .12em; white-space: nowrap; }
            .ag .tip { margin: 12px 0; padding: 6px 16px; border-radius: 10px; border: 1px solid #bfdbfe; background: #eff6ff; font-size: 16px; }
            .ag .warn { margin: 12px 0; padding: 6px 16px; border-radius: 10px; border: 1px solid #fcd34d; background: #fffbeb; font-size: 16px; }
            .ag figure { margin: 14px 0; }
            .ag figure img { display: block; width: 100%; height: auto; border: 1px solid #e5e5ea; border-radius: 10px; }
            .ag figcaption { margin-top: 2px; font-size: 14px; color: #6e6e73; text-align: center; line-height: 2.2; }
            .ag table { width: 100%; border-collapse: collapse; margin: 10px 0; font-size: 15px; line-height: 2.4; }
            .ag th, .ag td { border: .75pt solid #000; padding: 3px 12px; text-align: right; vertical-align: top; }
            .ag th { background: #f0f0f0; font-weight: 700; }
            .ag a.rep { color: #0b3d91; text-decoration: none; } .ag a.rep:hover { text-decoration: underline; }
            @media print { .ag-toc { display: none; } .ag-layout { display: block; } .ag section { break-inside: avoid; box-shadow: none; } .ag figure img { border-color: #000; } }
        </style>
    @endpush

    <div class="ag-wrap">
        <div class="ag-layout">
            <nav class="ag-toc ag" lang="ur" dir="rtl" aria-label="Contents">
                <b>فہرست</b>
                <ol>
                    @foreach ($toc as $id => $label)
                        <li><a href="#{{ $id }}">{{ $label }}</a></li>
                    @endforeach
                </ol>
            </nav>

            <div class="ag ag-main" lang="ur" dir="rtl">
                <section id="start">
                    <h2>1. کہاں سے شروع کریں</h2>
                    <p>اوپر کے مینو میں {!! $en('Workspace') !!} دبائیں۔ یہاں AKSIC سے متعلق سب کچھ ہے: کیسز، کلیم، فائلیں اور اکاؤنٹ اوپننگ۔ ہر نام کے سامنے اس کی تعداد لکھی ہے۔</p>
                    {!! $shot('product', 'Workspace صفحہ: AKSIC (کیسز) اور AKSIC Claims (کلیم)') !!}
                    <ul>
                        <li>{!! $en('AKSIC') !!}: قرض کے تمام کیس، منظوری اور قسطوں کی ترتیب۔</li>
                        <li>{!! $en('AKSIC Claims') !!}: حکومت سے مارک اپ کے کلیم لگانا اور پرانے کلیم دیکھنا۔</li>
                        <li>{!! $en('Reports') !!} (اوپر مینو): تمام AKSIC رپورٹس ایک ہی جگہ۔</li>
                    </ul>
                    <div class="tip">ہر صفحے کے اوپر {!! $en('?') !!} کا بٹن اسی صفحے کی مختصر مدد اردو میں دکھاتا ہے۔</div>
                </section>

                <section id="cases">
                    <h2>2. کیسز کی فہرست اور فلٹر</h2>
                    <p>{!! $en('Workspace → AKSIC') !!} میں تمام کیس ہیں۔ اوپر ٹیب ہیں: {!! $en('All') !!}، {!! $en('Pending approval') !!}، {!! $en('Approved') !!}، {!! $en('Rejected') !!}۔ تلاش کے خانے میں شناختی کارڈ، درخواست نمبر، اکاؤنٹ نمبر یا نام لکھیں۔</p>
                    {!! $shot('cases-filters', 'فلٹر کا بٹن دبانے سے یہ خانے کھلتے ہیں') !!}
                    <ul>
                        <li>{!! $en('Disbursement') !!} میں {!! $en('Not disbursed yet') !!} چنیں تو وہ کیس دکھیں گے جن کی رقم ابھی جاری نہیں ہوئی۔ {!! $en('Disbursed from / to') !!} سے جاری کرنے کی تاریخ کے حساب سے دیکھیں۔</li>
                        <li>{!! $en('Consent') !!} اور {!! $en('Sub-category') !!} سے وہ کیس نکالیں جن میں یہ معلومات رہ گئی ہیں۔</li>
                        <li>ضلع، برانچ، کوٹہ، کاروبار کی قسم اور رقم کی حد سے بھی چھانٹ سکتے ہیں۔ {!! $en('Apply') !!} دبائیں۔</li>
                    </ul>
                </section>

                <section id="import">
                    <h2>3. Excel سے کیسز لانا</h2>
                    {!! $shot('import-menu', 'Import مینو: Excel سے درآمد اور خالی Excel ٹیمپلیٹ') !!}
                    <ol>
                        <li>{!! $en('Import → Download Excel template') !!} سے خالی فائل لیں اور اسی کے خانوں میں کیس بھریں۔</li>
                        <li>{!! $en('Import → Import from Excel…') !!} دبائیں۔</li>
                        <li>{!! $en('Choose File') !!} سے فائل چنیں اور {!! $en('Import') !!} دبائیں۔ بڑی فائل میں کچھ منٹ لگتے ہیں؛ صفحہ بند نہ کریں۔</li>
                        <li>آخر میں لکھا آئے گا کتنی قطاریں آئیں اور کتنی چھوڑی گئیں؛ چھوڑی گئی قطار کی وجہ بھی ساتھ ہوتی ہے۔</li>
                    </ol>
                    {!! $shot('import-dialog', 'Import کی کھڑکی') !!}
                    <div class="warn">جو درخواست نمبر یا شناختی کارڈ پہلے سے موجود ہو وہ قطار دوبارہ نہیں آتی، اس لیے وہی فائل دوبارہ بھی لگا سکتے ہیں؛ صرف نئی قطاریں آئیں گی۔ والد کا نام خالی ہو تو بھی کیس آ جاتا ہے۔</div>
                </section>

                <section id="approve">
                    <h2>4. منظوری (ایک یا بہت سے کیس)</h2>
                    <p><b>ایک کیس:</b> کیس کھول کر {!! $en('Approve') !!} دبائیں۔ منظوری پر قسطوں کی ترتیب خود بن جاتی ہے۔</p>
                    <p><b>بہت سے کیس ایک ساتھ:</b></p>
                    <ol>
                        <li>فلٹر لگائیں (مثلاً {!! $en('Pending approval') !!} ٹیب اور {!! $en('Disbursement: Disbursed') !!})۔</li>
                        <li>ٹیبل کے اوپر والے خانے پر ٹک لگائیں۔ ایک صفحے کے کیس چنے جائیں گے۔</li>
                        <li>سارے فلٹر والے کیس چننے کے لیے {!! $en('Select all … pending cases matching the filters') !!} دبائیں۔</li>
                        <li>{!! $en('Approve selected') !!} دبائیں، پھر {!! $en('Confirm') !!}۔ ہزاروں کیس میں کچھ منٹ لگ سکتے ہیں۔</li>
                    </ol>
                    {!! $shot('bulk-approve', 'چنے ہوئے کیس: منظور یا مسترد') !!}
                    <ul>
                        <li>جو کیس اصولوں پر پورا نہ اتریں (مثلاً جاری کرنے کی تاریخ نہیں) وہ چھوڑ دیے جاتے ہیں اور فہرست میں وجہ لکھی آتی ہے۔</li>
                        <li>بجٹ یا کوٹہ سے اوپر منظوری ہو تو وارننگ آتی ہے؛ سیٹنگ کے مطابق منظوری رک بھی سکتی ہے (دیکھیں: سرور کی ترتیبات)۔</li>
                        <li>{!! $en('Reject selected') !!} سے وجہ لکھ کر کیس مسترد ہوتے ہیں۔ <b>مسترد دبانے سے پہلے ایک بار دیکھ لیں کہ آپ نے منظور والا بٹن ہی دبایا ہے۔</b></li>
                    </ul>
                </section>

                <section id="claims">
                    <h2>5. کلیم کیسے لگائیں</h2>
                    <p>کلیم میں منظور شدہ اور جاری ہو چکے قرضوں کی ان قسطوں کا مارک اپ آتا ہے جو چنے ہوئے عرصے میں واجب الادا ہیں۔ جاری نہ ہونے والا کیس کبھی کلیم میں نہیں آتا۔</p>
                    {!! $shot('claims-list', 'AKSIC Claims: اوپر Lodge Claim کا بٹن') !!}
                    <ol>
                        <li>{!! $en('Workspace → AKSIC Claims') !!} کھولیں اور {!! $en('Lodge Claim') !!} دبائیں۔</li>
                        <li>{!! $en('Period from') !!} اور {!! $en('Period to') !!} میں تاریخیں لکھیں (دن.مہینہ.سال)۔ چاہیں تو ضلع، ریجن، برانچ یا {!! $en('Gender') !!} بھی چنیں؛ خالی چھوڑیں تو سب شامل ہوں گے۔</li>
                        <li>{!! $en('Preview eligible loans') !!} دبائیں۔ نیچے قابلِ کلیم قرضوں کی فہرست اور رقم آ جاتی ہے۔</li>
                        <li>جو قرضے شامل نہیں کرنے ان کا ٹک ہٹا دیں۔ {!! $en('Claim date') !!} لکھیں اور چاہیں تو {!! $en('Remarks') !!}۔</li>
                        <li>آخر میں کلیم محفوظ کر دیں۔ کلیم نمبر خود لگ جاتا ہے اور حالت {!! $en('Lodged') !!} ہوتی ہے۔</li>
                    </ol>
                    {!! $shot('claim-create', 'نیا کلیم: پہلے عرصہ اور دائرہ طے کریں') !!}
                    <div class="tip">ایک قسط ایک ہی کلیم میں جا سکتی ہے، اس لیے دوبارہ وہی عرصہ چنیں تو پہلے لگ چکی قسطیں فہرست میں نہیں آئیں گی۔ کلیم مسترد یا حذف ہو تو اس کی قسطیں دوبارہ کلیم ہو سکتی ہیں۔</div>
                    <p><b>رقم وصول ہونے پر:</b> کلیم کھول کر حالت {!! $en('Settled') !!} کر دیں، یا ردّ ہو تو {!! $en('Rejected') !!}۔</p>
                </section>

                <section id="previous">
                    <h2>6. پچھلے کلیم کہاں ہیں</h2>
                    <ul>
                        <li>{!! $en('Workspace → AKSIC Claims') !!}: نیچے والی فہرست میں اب تک لگے تمام کلیم (کلیم نمبر، تاریخ، عرصہ، رقم، حالت)۔ کلیم نمبر پر کلک کر کے اس کے سارے قرضے اور قسطیں دیکھیں۔ فلٹر سے حالت اور تاریخ کے حساب سے چھانٹیں۔</li>
                        <li>اسی صفحے کے اوپر خلاصہ ہے: {!! $en('District') !!}، {!! $en('Region') !!}، {!! $en('Branch') !!}، {!! $en('Gender') !!} کے حساب سے کتنے کلیم اور کتنا مارک اپ۔</li>
                        <li>{!! $en('Reports → Repayments & claims → Claim reconciliation') !!}: کلیم کی رقم اور وصول شدہ رقم کا موازنہ، ہر کلیم اور ہر کیس کے لیے۔</li>
                        <li>{!! $en('Reports → Upcoming schedule') !!} اور {!! $en('Overdue') !!}: آنے والی اور گزر چکی قسطیں۔ کسی کیس کی ادائیگیاں اس کے {!! $en('Ledger') !!} میں ہیں (کیس کھول کر)۔</li>
                    </ul>
                </section>

                <section id="reports">
                    <h2>7. رپورٹس اور پرنٹ</h2>
                    <p>اوپر مینو میں {!! $en('Reports') !!} کھولیں۔ بائیں طرف زمرے ہیں، دائیں طرف ان کی رپورٹیں۔ ہر رپورٹ کا اپنا صفحہ ہے۔</p>
                    {!! $shot('reports', 'Reports: چار زمرے، کل ۱۴ رپورٹیں') !!}
                    {!! $shot('report-page', 'رپورٹ کا صفحہ: اوپر فلٹر، Excel، PDF، Help اور Print') !!}
                    <ul>
                        <li>تاریخ ({!! $en('Position as on') !!}) بدل کر اس دن کی صورتحال دیکھیں۔ فلٹر کا بٹن ریجن، ضلع، برانچ وغیرہ کھولتا ہے۔</li>
                        <li>{!! $en('Excel') !!} اور {!! $en('PDF') !!} بٹن سے فائل لیں؛ {!! $en('Print') !!} سے پرنٹ کریں۔ پرنٹ صرف سیاہ اور سفید ہے، لیزر پرنٹر کے لیے۔</li>
                    </ul>
                    <table>
                        <thead><tr><th>رپورٹ</th><th>کیا بتاتی ہے</th></tr></thead>
                        <tbody>
                            @foreach ($groupTitles as $groupKey => $group)
                                @php $items = array_filter($reports, fn ($r) => $r['group'] === $groupKey); @endphp
                                @if ($items)
                                    <tr><th colspan="2">{{ $group['title'] }}</th></tr>
                                    @foreach ($items as $key => $report)
                                        <tr>
                                            <td style="white-space: nowrap"><a class="rep" href="{{ route(\App\Support\AksicReports::route($key)) }}" dir="ltr">{{ $report['title'] }}</a></td>
                                            <td dir="ltr" style="text-align: left">{{ $report['description'] }}</td>
                                        </tr>
                                    @endforeach
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                    <div class="tip">اعداد کا مطلب: {!! $en('Quota') !!} = حد، {!! $en('Utilised') !!} = جاری شدہ + منظوری کے مرحلے والے (اور رضامندی کے منتظر) کیسوں کی رقم، {!! $en('Remaining') !!} = باقی۔</div>
                </section>

                <section id="settings">
                    <h2>8. سرور کی ترتیبات (ایڈمن کے لیے)</h2>
                    <p>یہ لائنیں سرور کی {!! $en('.env') !!} فائل میں ہوتی ہیں؛ بدلنے کے بعد {!! $en('php artisan config:clear') !!} چلائیں۔</p>
                    <table dir="ltr">
                        <thead><tr><th style="text-align:left">Setting</th><th style="text-align:left">Effect</th></tr></thead>
                        <tbody>
                            <tr><td style="text-align:left"><code>AKSIC_EXCEL_IMPORT</code></td><td style="text-align:left">Shows Import from Excel and the template download.</td></tr>
                            <tr><td style="text-align:left"><code>AKSIC_EXCEL_EXPORT</code></td><td style="text-align:left">Shows Export to Excel (CSV) of the case list.</td></tr>
                            <tr><td style="text-align:left"><code>AKSIC_ALLOW_OVER_QUOTA</code></td><td style="text-align:left">true: cases may go past a district / gender quota and the markup budget, so the excess shows in the reports.</td></tr>
                            <tr><td style="text-align:left"><code>AKSIC_REQUIRE_CONSENT_AND_SUB_CATEGORY</code></td><td style="text-align:left">true: approval needs consent = Yes and a business sub-category. Default false.</td></tr>
                            <tr><td style="text-align:left"><code>AKSIC_COUNT_CONSENT_AWAITED</code></td><td style="text-align:left">true: reports count cases still awaiting consent as utilised.</td></tr>
                            <tr><td style="text-align:left"><code>AKSIC_PRINCIPAL_PROGRAMME_SIZE</code></td><td style="text-align:left">Lending programme size (Rs) the principal reports split by district.</td></tr>
                        </tbody>
                    </table>
                </section>
            </div>
        </div>
    </div>
</x-app-layout>
