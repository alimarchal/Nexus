{{-- Urdu help topics of the new (digital) account opening form. $full: the guide page (with screenshots) or the Help window. --}}
@php
    $shot = function (string $name, string $caption) use ($full, $guide): string {
        $src = $full ? \App\Support\HelpGuides::screenshot($guide, $name) : null;

        return $src ? '<figure><img src="'.e($src).'" alt="'.e($caption).'" loading="lazy"><figcaption>'.e($caption).'</figcaption></figure>' : '';
    };
@endphp

<section data-topic="what" id="what">
    <h2>یہ کیا ہے؟</h2>
    <p>نیا اکاؤنٹ اوپننگ فارم <span class="en">(AOF)</span> بینک کے چھپے فارم کی جگہ کمپیوٹر پر بھرا جاتا ہے: کسٹمر کی معلومات <span class="en">(CIF)</span>، شناختی کاغذات، پتے، اکاؤنٹ، اکاؤنٹ ہولڈرز کے دستخط اور انگوٹھے، اور <span class="en">KYC / CDD</span>۔</p>
    <p>ہر فارم ایک راستے سے گزرتا ہے: برانچ کا <b>اِن پُٹر</b> بناتا ہے، برانچ کا <b>چیکر</b> منظور کرتا ہے، ریجن کا <b>ریجنل آفیسر</b> جانچتا ہے (ضرورت ہو تو <b>کمپلائنس</b>)، اور <b>آپریشنز مینیجر</b> کور بینکنگ کو بھیجتا ہے۔ جمع ہوتے ہی فارم اِن پُٹر کے لیے <b>لاک</b> ہو جاتا ہے۔ پورا راستہ: <a href="{{ route('help.show', 'account-opening-workflow') }}" target="_blank" rel="noopener">ورکفلو گائیڈ</a>۔</p>
    {!! $shot('list', 'اکاؤنٹ اوپننگ کی فہرست: اوپر کارڈ، نیچے سٹیٹس کے ٹیب') !!}
</section>

<section data-topic="roles" id="roles">
    <h2>کون کیا کرتا ہے</h2>
    <table>
        <tr><th>کردار</th><th>کیا کرتا ہے</th><th>کیا نہیں کر سکتا</th></tr>
        <tr><td><b>اِن پُٹر</b> <span class="en">aof-branch-maker</span></td><td>اپنی برانچ کا فارم بناتا، بھرتا، جمع کراتا، واپس آئے تو درست کرتا ہے۔</td><td>اپنا فارم خود منظور نہیں کر سکتا۔</td></tr>
        <tr><td><b>برانچ چیکر</b> <span class="en">aof-branch-checker</span></td><td>اصل کاغذات سے ملا کر منظور (ڈیسک کو)، واپس یا رد؛ مشاہدات کا جواب۔</td><td>دوسری برانچ کا فارم نہیں دیکھ سکتا۔</td></tr>
        <tr><td><b>ریجنل آفیسر</b> <span class="en">aof-desk-officer</span></td><td>اپنے ریجن کی قطار سے کیس اٹھاتا، رسک کیٹیگری، مشاہدات، کمپلائنس کو بھیجنا، منظوری۔</td><td>دوسرے ریجن کی قطار نہیں دیکھتا۔</td></tr>
        <tr><td><b>کمپلائنس</b> <span class="en">aof-compliance</span></td><td>بھیجے گئے کیس کو کلیئر، مشاہدات یا رد کی سفارش۔</td><td>خود کیس نہیں اٹھا سکتا جب تک بھیجا نہ جائے۔</td></tr>
        <tr><td><b>آپریشنز مینیجر</b> <span class="en">aof-desk-manager</span></td><td>سب کیس دیکھتا، دوسرے افسر کو دیتا، کور بینکنگ کو بھیجتا یا رد کرتا ہے۔</td><td>افسر کی جگہ ڈیسک کی منظوری نہیں دے سکتا۔</td></tr>
        <tr><td><b>سپر ایڈمن</b></td><td>رد شدہ کیس وجہ لکھ کر دوبارہ کھول سکتا ہے۔</td><td>—</td></tr>
    </table>
    <div class="tip"><b>ڈیٹا کی حد:</b> ہر صارف صرف اپنا ڈیٹا دیکھتا ہے۔ برانچ صرف اپنی برانچ، ریجنل آفیسر صرف اپنے ریجن کی قطار؛ ایک برانچ دوسری برانچ کا فارم نہیں دیکھ سکتی۔</div>
</section>

<section data-topic="start" id="start">
    <h2>نیا فارم کیسے شروع کریں</h2>
    <ol>
        <li>فہرست میں <span class="en">New account opening</span> دبائیں۔</li>
        <li>برانچ، فارم کی قسم (<span class="en">Individual / Joint / Sole</span> یا <span class="en">Government / Company / NGO</span>)، کسٹمر کی کیٹیگری اور تاریخ لکھیں۔</li>
        <li><span class="en">Start form</span> دبائیں: درخواست نمبر اور کسٹمر کا <span class="en">CIF</span> نمبر خود بن جاتا ہے۔</li>
    </ol>
    {!! $shot('create', 'نیا فارم شروع کرنا') !!}
</section>

<section data-topic="steps" id="steps">
    <h2>فارم کے چھ مرحلے</h2>
    <table>
        <tr><th>مرحلہ</th><th>کیا بھرنا ہے</th></tr>
        <tr><td><span class="en">1 CIF</span></td><td>نام، والد/شوہر کا نام، تاریخ پیدائش، جنس، پیشہ؛ ادارے کے لیے کاروبار کا نام اور رجسٹریشن۔</td></tr>
        <tr><td><span class="en">2 Identification</span></td><td>شناختی کارڈ یا دوسرا کاغذ، پتے، موبائل اور ای میل، تصویر۔</td></tr>
        <tr><td><span class="en">3 Compliance</span></td><td><span class="en">PEP</span>، <span class="en">FATCA / CRS</span>، ٹیکس کی رہائش۔</td></tr>
        <tr><td><span class="en">4 Account</span></td><td>اکاؤنٹ کا عنوان، پراڈکٹ، کرنسی، چلانے کی ہدایت، شرائط کی منظوری۔</td></tr>
        <tr><td><span class="en">5 Holders</span></td><td>ہر اکاؤنٹ ہولڈر، اس کا کردار، دستخط اور انگوٹھے کی تصویر۔ جوائنٹ اکاؤنٹ میں سب ہولڈر۔</td></tr>
        <tr><td><span class="en">6 CDD</span></td><td>آمدن کے ذرائع، اکاؤنٹ کا مقصد، متوقع لین دین، خطرے کی درجہ بندی۔</td></tr>
    </table>
    <p>مرحلے ترتیب سے کھلتے ہیں: پچھلا مکمل ہو تو اگلا۔ ہر محفوظ کرنا ٹائم لائن میں لکھا جاتا ہے (کون، کب، کیا بدلا)۔</p>
    {!! $shot('step', 'فارم کا ایک مرحلہ') !!}
</section>

<section data-topic="submit" id="submit">
    <h2>جمع کرانا اور لاک</h2>
    <p>چھ مرحلے مکمل ہوں تو فارم کے صفحے پر <span class="en">Submit to branch checker</span> دبائیں۔ سٹیٹس <span class="badge b-blue">Submitted</span> ہو جاتا ہے۔</p>
    <div class="note"><b>جمع کرانے کے بعد فارم اِن پُٹر کے لیے لاک ہے۔</b> اِن پُٹر اب کچھ نہیں بدل سکتا، جب تک چیکر اسے واپس نہ کرے یا مشاہدے پر ڈیٹا بدلنے کو نہ بھیجے۔</div>
    {!! $shot('show-submitted', 'جمع شدہ فارم: مرحلوں کا ٹریکر اور لاک کا نشان') !!}
</section>

<section data-topic="verify" id="verify">
    <h2>برانچ چیکر: منظوری، واپسی یا رد</h2>
    <ol>
        <li><span class="en">My work › Queue</span> کھولیں؛ صرف آپ کی برانچ کے جمع شدہ فارم آتے ہیں۔</li>
        <li>اصل شناختی کارڈ اور کاغذات سے ہر خانہ ملائیں، پرنٹ کر کے دستخط کرائیں۔</li>
        <li>سب ٹھیک ہو تو <span class="en">Approve and send to Regional Officer</span>: فارم ریجن کے ریجنل آفیسر کی قطار میں چلا جاتا ہے۔</li>
        <li>کچھ غلط ہو تو <span class="en">Return to inputter</span> (وجہ لازمی)؛ بالکل نہ کھولنا ہو تو <span class="en">Decline</span>۔</li>
    </ol>
    <div class="warn">جس نے فارم جمع کرایا وہ اس کی منظوری نہیں دے سکتا (میکر چیکر)۔</div>
    {!! $shot('verify', 'چیکر کے بٹن') !!}
</section>

<section data-topic="region" id="region">
    <h2>ریجنل آفیسر سے کور بینکنگ تک</h2>
    <p>چیکر کی منظوری کے بعد فارم اس برانچ کے ریجن (مظفرآباد، راولاکوٹ، کوٹلی، میرپور) کے ریجنل آفیسر کی مشترکہ قطار میں جاتا ہے۔</p>
    <ol>
        <li>ریجنل آفیسر کیس اٹھاتا (<span class="en">Pick</span>) اور رسک کیٹیگری لگاتا ہے۔</li>
        <li>کوئی بات پوچھنی ہو تو خانے پر مشاہدہ لکھ کر برانچ کو بھیجتا ہے؛ برانچ جواب دے کر واپس اوپر بھیجتی ہے۔</li>
        <li>ضرورت ہو تو کمپلائنس کو بھیجتا ہے؛ کمپلائنس کا جواب واپس افسر کو آتا ہے۔</li>
        <li>افسر منظور کر کے آپریشنز مینیجر کو؛ مینیجر <span class="en">Confirm and push to core banking</span>۔</li>
        <li>کور بینکنگ قبول کرے تو <span class="badge b-green">Completed</span>: کسٹمر اور اکاؤنٹ فعال۔</li>
    </ol>
    <x-help.flow flow="aof-operations" />
</section>

<section data-topic="returned" id="returned">
    <h2>واپس آیا فارم کیسے درست کریں</h2>
    <p>واپس آیا فارم <span class="badge b-red">Returned</span> ٹیب اور <span class="en">My work</span> میں ہوتا ہے۔ فارم کے اوپر لکھا ہوتا ہے کہ کس نے اور کیوں واپس کیا، اور یہ کتنی بار واپس ہوا۔</p>
    <ol>
        <li>وجہ پڑھیں اور متعلقہ مرحلہ کھول کر درست کریں۔</li>
        <li><span class="en">Submit to branch checker</span> دبائیں: فارم پھر برانچ چیکر کے پاس جاتا ہے۔</li>
        <li>اگر مشاہدے پر ڈیٹا بدلنے کو بھیجا گیا ہو تو درست کر کے <span class="en">Resubmit to branch checker</span>۔</li>
    </ol>
    <x-help.flow flow="aof-return" />
</section>

<section data-topic="locked" id="locked">
    <h2>لاک اور ان لاک</h2>
    <ul>
        <li><b>جمع ہونے کے بعد:</b> اِن پُٹر کے لیے لاک۔ فارم صرف وہی بدل سکتا ہے جس کے مرحلے پر ترمیم کی اجازت ہو (اِن پُٹر، یا مشاہدے پر ڈیٹا کی درستگی)۔</li>
        <li><b>مکمل ہونے کے بعد:</b> سب کے لیے لاک؛ کوئی خانہ، فائل یا ہولڈر نہیں بدلا جا سکتا، اور مکمل کیس دوبارہ نہیں کھلتا۔</li>
        <li><b>رد شدہ کیس:</b> صرف سپر ایڈمن، وجہ لکھ کر، دوبارہ اِن پُٹر کو کھول سکتا ہے؛ پھر پورا راستہ دوبارہ۔</li>
    </ul>
</section>

<section data-topic="timeline" id="timeline">
    <h2>ٹائم لائن: کس نے کیا کیا</h2>
    <p>فارم کے نیچے <span class="en">Timeline</span> میں شروع سے آخر تک ہر کام: بنانا، ہر مرحلہ محفوظ کرنا (کون سے خانے بدلے)، جمع، ہر منظوری، واپسی، اٹھانا، دوسرے افسر کو دینا، رسک کیٹیگری، مشاہدات، ہر پرنٹ، اور کور بینکنگ کو بھیجنا۔</p>
    <p>ہر لائن میں: کون (نام، عہدہ، برانچ یا ڈویژن)، تاریخ اور وقت (سیکنڈ تک)، کس مرحلے سے کس مرحلے، وجہ اور نوٹ، اور کمپیوٹر کا <span class="en">IP</span>۔ پرانا ریکارڈ <span class="en">Earlier history</span> میں۔</p>
    {!! $shot('timeline', 'ٹائم لائن') !!}
</section>

<section data-topic="print" id="print">
    <h2>پرنٹ اور پرنٹ کا ریکارڈ</h2>
    <p><span class="en">Print</span> سے بینک کا فارم <span class="en">A4</span> پر نکلتا ہے۔ <b>ہر پرنٹ ریکارڈ ہوتا ہے:</b> کس نے، کب، اور اس وقت فارم کا سٹیٹس۔ فارم کے صفحے پر کل پرنٹ اور آخری پرنٹ کرنے والا دکھتا ہے۔</p>
</section>

<section data-topic="list" id="list">
    <h2>فہرست، قطاریں اور فلٹر</h2>
    <ul>
        <li><b>اپنا کام:</b> اوپر <span class="en">My work</span>: آپ کی قطار، آپ کے کیس، مشاہدات اور جن میں آپ شامل رہے۔</li>
        <li><b>ٹیب:</b> <span class="badge b-gray">Draft</span> <span class="badge b-blue">Submitted</span> <span class="badge b-amber">Under review</span> <span class="badge b-green">Approved</span> <span class="badge b-red">Returned</span> <span class="badge b-red">Declined</span></li>
        <li><b>فلٹر:</b> تلاش (درخواست نمبر، <span class="en">CIF</span>، نام، اکاؤنٹ نمبر)، فارم، پرانا/نیا، تاریخ، قطار، ریجن، برانچ، کور بینکنگ کی حالت، واپس شدہ۔ <kbd>/</kbd> دبا کر سیدھا تلاش۔</li>
    </ul>
    {!! $shot('filters', 'فلٹر') !!}
</section>

<section data-topic="analytics" id="analytics">
    <h2>ڈیش بورڈ اور تجزیہ</h2>
    <p>فہرست میں <span class="en">Analytics</span> یا ڈیش بورڈ پر <span class="en">New form analytics</span>۔ دو ٹیب: <b>نیا فارم</b> اور <b>پرانا فارم</b>۔ اوپر سب سے اہم: کل درخواستیں (پچھلے مہینے سے فرق)، چیکر اور ریجن کی قطار، منظور، منظوری کا وقت (درمیانی اور ۹۰٪)، اور واپسی کی شرح۔</p>
    <p>پھر: ماہانہ رجحان (تین ماہ کی اوسط کے ساتھ)، اِن پُٹر سے ریجن تک فنل، ہر مرحلے پر لگنے والا وقت، انتظار میں پڑے فارم کی عمر، ریجن/برانچ کا موازنہ، برانچ سکور کارڈ، اِن پُٹر، ہفتے کے دن اور گھنٹے، پراڈکٹ، کرنسی، کیٹیگری، جنس۔ فلٹر سے تاریخ، ریجن، برانچ، فارم، سٹیٹس، پراڈکٹ، کیٹیگری اور اِن پُٹر چن سکتے ہیں۔ آپ کو صرف اپنا ڈیٹا دکھتا ہے۔</p>
    {!! $shot('analytics', 'نئے فارم کا ڈیش بورڈ') !!}
</section>

<section data-topic="core-banking" id="core-banking">
    <h2>کور بینکنگ کو بھیجنا</h2>
    <p>آپریشنز مینیجر <span class="en">Confirm and push to core banking</span> دباتا ہے تو پورا ریکارڈ (کسٹمر، اکاؤنٹ، ہولڈر، ہر ذیلی جدول) اور سب فائلیں (دستخط، انگوٹھے، تصویریں، سکین) ایک ساتھ کور بینکنگ کو جاتی ہیں۔</p>
    <ul>
        <li>قبول ہو تو ریفرنس نمبر محفوظ ہو جاتا ہے؛ ایک فارم دو بار قبول نہیں ہو سکتا۔</li>
        <li>ناکام ہو تو غلطی لکھی جاتی ہے؛ ڈیسک بورڈ سے <span class="en">Retry core banking</span>۔</li>
        <li>ہر کوشش کا ریکارڈ: کون، کب، جواب، سائز، فائلوں کی تعداد، چیک سم۔</li>
    </ul>
    <x-help.flow flow="aof-core-banking" />
</section>

<section data-topic="referral" id="referral">
    <h2>رائے کے لیے بھیجنا اور تبصرے</h2>
    <p>ریجنل آفیسر، آپریشنز مینیجر یا کمپلائنس اپنے مرحلے پر فارم کو کسی ڈویژن یا شخص کو <span class="en">Send for review</span> سے بھیج سکتے ہیں۔ تب تک فارم <b>ہولڈ</b> پر ہے: نہ ترمیم، نہ منظوری، نہ کور بینکنگ۔ وصول کنندہ صرف ہر خانے کے آئیکن سے مشاہدہ یا اعتراض لکھتا ہے، جمع کراتا ہے، پھر واپس یا آگے بھیجتا ہے۔ تفصیل: <a href="{{ route('help.show', 'account-opening-review') }}" target="_blank" rel="noopener">ریفرل اور تبصروں کی گائیڈ</a>۔</p>
</section>

<section data-topic="faq" id="faq">
    <h2>عام سوالات</h2>
    <p><b>جمع کرانے کے بعد غلطی نظر آئی؟</b> چیکر سے کہیں کہ وجہ لکھ کر واپس کرے؛ پھر درست کر کے دوبارہ جمع کرائیں۔</p>
    <p><b>منظوری کا بٹن نہیں دکھتا؟</b> یا تو آپ نے خود یہ فارم جمع کرایا، یا آپ کے پاس <span class="en">check account openings</span> کی اجازت نہیں۔</p>
    <p><b>ڈیسک کو فارم نہیں دکھتا؟</b> برانچ کا ریجن درست ہو، افسر اس ریجن کی قطار کا ممبر ہو، اور فارم چیکر سے منظور ہو۔</p>
    <p><b>مکمل فارم میں تبدیلی؟</b> نہیں ہو سکتی؛ اکاؤنٹ کور بینکنگ میں بن چکا۔</p>
</section>

<section data-topic="flow" id="flow"><x-help.flow flow="aof-new" /></section>
