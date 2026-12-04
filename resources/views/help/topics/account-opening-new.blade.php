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
    <p>ہر فارم تین ہاتھوں سے گزرتا ہے: برانچ کا <b>میکر</b> بناتا ہے، برانچ کا <b>چیکر</b> تصدیق کرتا ہے، اور <b>ریجنل آفس</b> آخری منظوری دیتا ہے۔ منظوری کے بعد فارم ہمیشہ کے لیے <b>لاک</b> ہو جاتا ہے۔</p>
    {!! $shot('list', 'اکاؤنٹ اوپننگ کی فہرست: اوپر کارڈ، نیچے سٹیٹس کے ٹیب') !!}
</section>

<section data-topic="roles" id="roles">
    <h2>کون کیا کرتا ہے</h2>
    <table>
        <tr><th>کردار</th><th>کیا کرتا ہے</th><th>کیا نہیں کر سکتا</th></tr>
        <tr><td><b>میکر</b> <span class="en">aof-maker / branch</span></td><td>فارم بناتا، بھرتا، جمع کراتا، واپس آئے تو درست کرتا ہے۔</td><td>اپنا فارم خود تصدیق یا منظور نہیں کر سکتا۔</td></tr>
        <tr><td><b>برانچ چیکر</b> <span class="en">aof-checker</span></td><td>اصل کاغذات سے ملا کر تصدیق <span class="en">(Verify)</span> یا وجہ لکھ کر واپسی۔</td><td>ریجنل منظوری نہیں دے سکتا۔</td></tr>
        <tr><td><b>ریجنل آفس</b> <span class="en">region / aof-regional-approver</span></td><td>اپنے ریجن کی برانچوں کے تصدیق شدہ فارم منظور یا واپس۔</td><td>دوسرے ریجن کا فارم دیکھ بھی نہیں سکتا؛ جس فارم کی خود تصدیق کی ہو اسے منظور نہیں کر سکتا۔</td></tr>
        <tr><td><b>ہیڈ آفس / CRBD</b> <span class="en">head-office / aof-crbd</span></td><td>پورے بینک کے فارم دیکھتا، کور بینکنگ کو بھیجتا ہے۔</td><td>—</td></tr>
        <tr><td><b>صدر دفتر</b> <span class="en">president-office</span></td><td>پورے بینک کے فارم اور ڈیش بورڈ دیکھتا ہے۔</td><td>—</td></tr>
        <tr><td><b>سپر ایڈمن</b></td><td>صرف وہ منظور شدہ فارم کو وجہ لکھ کر ان لاک کر سکتا ہے۔</td><td>—</td></tr>
    </table>
    <div class="tip"><b>ڈیٹا کی حد:</b> ہر صارف صرف اپنا ڈیٹا دیکھتا ہے۔ برانچ صرف اپنی برانچ، ریجن صرف اپنی برانچیں؛ ایک برانچ دوسری برانچ کا فارم نہیں دیکھ سکتی۔</div>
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
    <p>چھ مرحلے مکمل ہوں تو فارم کے صفحے پر <span class="en">Submit to Checker</span> دبائیں۔ سٹیٹس <span class="badge b-blue">Submitted</span> ہو جاتا ہے۔</p>
    <div class="note"><b>جمع کرانے کے بعد فارم میکر کے لیے لاک ہے۔</b> میکر اب کچھ نہیں بدل سکتا، جب تک چیکر یا ریجن اسے واپس نہ کرے۔</div>
    {!! $shot('show-submitted', 'جمع شدہ فارم: مرحلوں کا ٹریکر اور لاک کا نشان') !!}
</section>

<section data-topic="verify" id="verify">
    <h2>برانچ چیکر: تصدیق یا واپسی</h2>
    <ol>
        <li>فہرست میں <span class="en">Waiting for checker</span> کارڈ دبائیں؛ صرف آپ کی برانچ کے فارم آتے ہیں۔</li>
        <li>فارم کھولتے ہی سٹیٹس <span class="badge b-amber">Checker reviewing</span> ہو جاتا ہے۔</li>
        <li>اصل شناختی کارڈ اور کاغذات سے ہر خانہ ملائیں، پرنٹ کر کے دستخط کرائیں۔</li>
        <li>سب ٹھیک ہو تو چاہیں تو نوٹ لکھ کر <span class="en">Verify &amp; send to region</span> دبائیں۔ سٹیٹس <span class="badge b-indigo">Verified</span> ہو جاتا ہے اور فارم خود ریجنل آفس کو چلا جاتا ہے۔</li>
        <li>کچھ غلط ہو تو <span class="en">Return this request to the maker</span> کھول کر وجہ لکھیں۔</li>
    </ol>
    <div class="warn">جس نے فارم بنایا یا جمع کرایا وہ اس کی تصدیق نہیں کر سکتا (میکر چیکر)۔</div>
    {!! $shot('verify', 'چیکر کا تصدیق کا بٹن اور نوٹ') !!}
</section>

<section data-topic="region" id="region">
    <h2>ریجنل آفس: منظوری</h2>
    <p>چیکر کی تصدیق کے بعد فارم خود اس برانچ کے ریجن (مظفرآباد، راولاکوٹ، میرپور، کوٹلی وغیرہ) کو دکھتا ہے۔ ریجن کا صارف <span class="en">Waiting for region</span> کارڈ سے اپنی قطار کھولتا ہے۔</p>
    <ol>
        <li>فارم کھولتے ہی سٹیٹس <span class="badge b-amber">Region reviewing</span>۔</li>
        <li>سب درست ہو تو <span class="en">Regional Approval: Approve &amp; Activate</span>: فارم <span class="badge b-green">Approved</span>، کسٹمر اور اکاؤنٹ فعال، اور فارم لاک۔</li>
        <li>غلطی ہو تو وجہ لکھ کر واپس کریں: فارم پھر میکر کے پاس جاتا ہے اور دوبارہ برانچ چیکر سے گزرے گا۔</li>
    </ol>
    {!! $shot('region', 'ریجنل آفس کی منظوری') !!}
</section>

<section data-topic="returned" id="returned">
    <h2>واپس آیا فارم کیسے درست کریں</h2>
    <p>واپس آیا فارم <span class="badge b-red">Returned</span> ٹیب میں ہوتا ہے۔ فارم کے اوپر لال خانے میں لکھا ہوتا ہے کہ کس نے (چیکر یا ریجن) اور کیوں واپس کیا، اور یہ کتنی بار واپس ہوا۔</p>
    <ol>
        <li>وجہ پڑھیں اور متعلقہ مرحلہ کھول کر درست کریں۔</li>
        <li><span class="en">Resubmit to Checker</span> دبائیں: فارم پھر برانچ چیکر کے پاس جاتا ہے، چاہے ریجن نے واپس کیا ہو۔</li>
    </ol>
    <x-help.flow flow="aof-return" />
</section>

<section data-topic="locked" id="locked">
    <h2>لاک اور ان لاک</h2>
    <ul>
        <li><b>جمع ہونے سے منظوری تک:</b> میکر کے لیے لاک۔ صرف چیکر یا ریجن فیصلہ کر سکتا ہے۔</li>
        <li><b>منظوری کے بعد:</b> سب کے لیے لاک؛ کوئی خانہ، فائل یا ہولڈر نہیں بدلا جا سکتا۔</li>
        <li><b>ان لاک:</b> صرف سپر ایڈمن، ایک فارم، وجہ لکھ کر۔ فارم پھر ڈرافٹ بن جاتا ہے اور پورے میکر، چیکر، ریجن سے دوبارہ گزرتا ہے۔</li>
    </ul>
</section>

<section data-topic="timeline" id="timeline">
    <h2>ٹائم لائن: کس نے کیا کیا</h2>
    <p>فارم کے نیچے <span class="en">Timeline</span> میں شروع سے آخر تک ہر کام: بنانا، ہر مرحلہ محفوظ کرنا (کون سے خانے بدلے)، جمع، چیکر کا کھولنا، تصدیق، ریجن کا کھولنا، منظوری، واپسی، ان لاک، ہر پرنٹ، اور کور بینکنگ کو بھیجنا۔</p>
    <p>ہر لائن میں: کون، تاریخ اور وقت (سیکنڈ تک)، کس مرحلے پر (میکر / چیکر / ریجن)، سٹیٹس پہلے اور بعد، اور کمپیوٹر کا <span class="en">IP</span>۔</p>
    {!! $shot('timeline', 'ٹائم لائن') !!}
</section>

<section data-topic="print" id="print">
    <h2>پرنٹ اور پرنٹ کا ریکارڈ</h2>
    <p><span class="en">Print</span> سے بینک کا فارم <span class="en">A4</span> پر نکلتا ہے۔ <b>ہر پرنٹ ریکارڈ ہوتا ہے:</b> کس نے، کب، اور اس وقت فارم کا سٹیٹس۔ فارم کے صفحے پر کل پرنٹ اور آخری پرنٹ کرنے والا دکھتا ہے۔</p>
</section>

<section data-topic="list" id="list">
    <h2>فہرست، قطاریں اور فلٹر</h2>
    <ul>
        <li><b>کارڈ:</b> کل درخواستیں، ڈرافٹ، <span class="en">Waiting for checker</span>، <span class="en">Waiting for region</span>، منظور۔ کارڈ دبانے سے وہی قطار کھلتی ہے۔</li>
        <li><b>ٹیب:</b> <span class="badge b-gray">Draft</span> <span class="badge b-blue">Submitted</span> <span class="badge b-amber">Checker reviewing</span> <span class="badge b-indigo">Verified</span> <span class="badge b-amber">Region reviewing</span> <span class="badge b-green">Approved</span> <span class="badge b-red">Returned</span></li>
        <li><b>فلٹر:</b> تلاش (درخواست نمبر، <span class="en">CIF</span>، نام، اکاؤنٹ نمبر)، فارم، پرانا/نیا، تاریخ، قطار، ریجن، برانچ، کور بینکنگ کی حالت، واپس شدہ۔ <kbd>/</kbd> دبا کر سیدھا تلاش۔</li>
    </ul>
    {!! $shot('filters', 'فلٹر') !!}
</section>

<section data-topic="analytics" id="analytics">
    <h2>ڈیش بورڈ اور تجزیہ</h2>
    <p>فہرست میں <span class="en">Analytics</span> یا ڈیش بورڈ پر <span class="en">New form analytics</span>۔ دو ٹیب: <b>نیا فارم</b> اور <b>پرانا فارم</b>۔ اوپر سب سے اہم: کل درخواستیں (پچھلے مہینے سے فرق)، چیکر اور ریجن کی قطار، منظور، منظوری کا وقت (درمیانی اور ۹۰٪)، اور واپسی کی شرح۔</p>
    <p>پھر: ماہانہ رجحان (تین ماہ کی اوسط کے ساتھ)، میکر سے ریجن تک فنل، ہر مرحلے پر لگنے والا وقت، انتظار میں پڑے فارم کی عمر، ریجن/برانچ کا موازنہ، برانچ سکور کارڈ، میکر، ہفتے کے دن اور گھنٹے، پراڈکٹ، کرنسی، کیٹیگری، جنس۔ فلٹر سے تاریخ، ریجن، برانچ، فارم، سٹیٹس، پراڈکٹ، کیٹیگری اور میکر چن سکتے ہیں۔ آپ کو صرف اپنا ڈیٹا دکھتا ہے۔</p>
    {!! $shot('analytics', 'نئے فارم کا ڈیش بورڈ') !!}
</section>

<section data-topic="core-banking" id="core-banking">
    <h2>کور بینکنگ کو بھیجنا</h2>
    <p>منظور شدہ فارم کے صفحے پر <span class="en">Core banking</span> کا خانہ: ہیڈ آفس <span class="en">Send to core banking</span> دبا کر پورا ریکارڈ (کسٹمر، اکاؤنٹ، ہولڈر، ہر ذیلی جدول) اور سب فائلیں (دستخط، انگوٹھے، تصویریں، سکین) ایک ساتھ بھیجتا ہے۔</p>
    <ul>
        <li>قبول ہو تو ریفرنس نمبر محفوظ ہو جاتا ہے؛ ایک فارم دو بار قبول نہیں ہو سکتا۔</li>
        <li>ناکام ہو تو غلطی لکھی جاتی ہے؛ <span class="en">Send again</span> سے دوبارہ۔</li>
        <li>ہر کوشش کا ریکارڈ: کون، کب، جواب، سائز، فائلوں کی تعداد، چیک سم۔</li>
    </ul>
    <x-help.flow flow="aof-core-banking" />
</section>

<section data-topic="referral" id="referral">
    <h2>رائے کے لیے بھیجنا اور تبصرے</h2>
    <p>چیکر، ریجن، ہیڈ آفس یا آپریشنز ڈیسک فارم کو کسی ڈویژن (مثلاً کمپلائنس) یا شخص کو <span class="en">Refer for comments</span> سے بھیج سکتے ہیں۔ تب تک فارم <b>ہولڈ</b> پر ہے: نہ ترمیم، نہ منظوری، نہ کور بینکنگ۔ وصول کنندہ صرف ہر خانے کے آئیکن سے مشاہدہ یا اعتراض لکھتا ہے، جمع کراتا ہے، پھر واپس یا آگے بھیجتا ہے۔ تفصیل: <a href="{{ route('help.show', 'account-opening-review') }}" target="_blank" rel="noopener">ریفرل اور تبصروں کی گائیڈ</a>۔</p>
</section>

<section data-topic="faq" id="faq">
    <h2>عام سوالات</h2>
    <p><b>جمع کرانے کے بعد غلطی نظر آئی؟</b> چیکر سے کہیں کہ وجہ لکھ کر واپس کرے؛ پھر درست کر کے دوبارہ جمع کرائیں۔</p>
    <p><b>تصدیق کا بٹن نہیں دکھتا؟</b> یا تو آپ نے خود یہ فارم بنایا/جمع کرایا، یا آپ کے پاس <span class="en">verify account openings</span> کی اجازت نہیں۔</p>
    <p><b>ریجن کو فارم نہیں دکھتا؟</b> برانچ کا ریجن درست لگا ہو اور ریجن کے صارف کا ریجن بھی؛ اور فارم چیکر سے تصدیق شدہ ہو۔</p>
    <p><b>منظور شدہ فارم میں تبدیلی؟</b> صرف سپر ایڈمن وجہ لکھ کر ان لاک کر سکتا ہے۔</p>
</section>

<section data-topic="flow" id="flow"><x-help.flow flow="aof-new" /></section>
