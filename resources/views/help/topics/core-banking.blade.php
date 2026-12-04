{{-- Urdu help topics of core banking settings and the operations desk. $full: the guide page (with screenshots) or the Help window. --}}
@php
    $shot = function (string $name, string $caption) use ($full, $guide): string {
        $src = $full ? \App\Support\HelpGuides::screenshot($guide, $name) : null;

        return $src ? '<figure><img src="'.e($src).'" alt="'.e($caption).'" loading="lazy"><figcaption>'.e($caption).'</figcaption></figure>' : '';
    };
@endphp

<section data-topic="overview" id="overview">
    <h2>یہ کیا ہے؟</h2>
    <p>منظور اور لاک شدہ اکاؤنٹ اوپننگ فارم کا پورا ریکارڈ (کسٹمر، اکاؤنٹ، ہولڈرز، سی ڈی ڈی، ہر فائل اور ٹائم لائن) کور بینکنگ سسٹم کو بھیجا جاتا ہے۔ <b>نیا فارم نئے کور بینکنگ</b> کو اور <b>پرانا فارم پرانے کور بینکنگ</b> کو جاتا ہے، ہر ایک کا اپنا اینڈ پوائنٹ، ٹوکن اور ٹائم آؤٹ ہے۔</p>
    <p>یہ سب <span class="en">Settings › Core banking</span> میں سیٹ ہوتا ہے (اجازت: <span class="en">manage account opening core banking settings</span>)، اور بھیجنے کا کام <span class="en">Operations desk</span> سے ہوتا ہے۔</p>
    {!! $shot('settings', 'کور بینکنگ سیٹنگز') !!}
</section>

<section data-topic="desk" id="desk">
    <h2>آپریشنز ڈیسک: قطاریں اور بھیجنا</h2>
    <p>ڈویژنل ہیڈ آپریشنز (اجازت: <span class="en">view account opening operations desk</span>) یہاں منظور شدہ فارم دیکھتا ہے۔ پانچ قطاریں:</p>
    <table>
        <tr><th>قطار</th><th>مطلب</th></tr>
        <tr><td><span class="en">Ready to send</span></td><td>منظور، ابھی نہیں بھیجا گیا</td></tr>
        <tr><td><span class="en">On hold</span></td><td>کسی ڈویژن کو رائے کے لیے ریفر ہے؛ واپسی تک بھیجا نہیں جا سکتا</td></tr>
        <tr><td><span class="en">Failed</span></td><td>بھیجا مگر غلطی آئی؛ غلطی نظر آتی ہے، دوبارہ بھیجیں</td></tr>
        <tr><td><span class="en">Sent</span></td><td>بھیج دیا، تصدیق کا انتظار</td></tr>
        <tr><td><span class="en">Accepted</span></td><td>کور بینکنگ نے قبول کیا، ریفرنس نمبر ملا</td></tr>
    </table>
    <p>فلٹر: فارم (نیا / پرانا)، ریجن، برانچ، تلاش اور منظوری کی تاریخ۔ خانوں پر نشان لگا کر <span class="en">Send selected</span> سے ایک وقت میں زیادہ سے زیادہ ۵۰ فارم بھیجیں؛ ہر فارم اپنے سسٹم کو جاتا ہے اور اس کی ٹائم لائن میں لکھا جاتا ہے۔</p>
    <div class="warn">بھیجنے سے پہلے فارم کو کمپلائنس یا کسی اور ڈویژن کو رائے کے لیے بھیجنا ہو تو فارم کھول کر <span class="en">Refer for comments</span> دبائیں (دیکھیں: ریفرل گائیڈ)۔</div>
    {!! $shot('desk', 'آپریشنز ڈیسک') !!}
</section>

<section data-topic="general" id="general">
    <h2>عام سیٹنگز (ماسٹر سوئچ)</h2>
    <p><span class="en">Enabled</span> بند ہو تو کوئی فارم کسی سسٹم کو نہیں جاتا (ڈیسک اور کمانڈ دونوں رک جاتے ہیں)۔ ہر تبدیلی ایکٹیویٹی لاگ میں لکھی جاتی ہے: کس نے، کب، پرانی اور نئی قیمت (ٹوکن کے بغیر)۔</p>
</section>

<section data-topic="attachments" id="attachments">
    <h2>فائلیں اور ان کا سائز</h2>
    <p>ہر سسٹم کے لیے الگ چنیں کہ فائلیں (دستخط، انگوٹھا، سکین) ساتھ جائیں یا نہیں۔ <span class="en">Attachment max (KB)</span> سے بڑی فائل نہیں جاتی بلکہ اس کا نام، سائز اور <span class="en">sha256</span> جاتا ہے؛ کور بینکنگ اسے پُل API سے الگ ڈاؤن لوڈ کر سکتا ہے۔</p>
</section>

<section data-topic="editions" id="editions">
    <h2>نیا اور پرانا سسٹم الگ الگ</h2>
    <p>دو کارڈ ہیں: <span class="en">New form</span> اور <span class="en">Old form</span>۔ ہر ایک کا نام (جو ڈیسک اور ٹائم لائن میں نظر آتا ہے)، آن/آف، اینڈ پوائنٹ، ٹوکن، ٹائم آؤٹ اور فائلوں کی سیٹنگ الگ ہے۔ ہر درخواست کے ساتھ ہیڈر <span class="en">X-Nexus-Edition: new / old</span> جاتا ہے۔</p>
</section>

<section data-topic="endpoint" id="endpoint">
    <h2>اینڈ پوائنٹ (URL)</h2>
    <p>وہ پتہ جس پر فارم <span class="en">POST</span> ہوتا ہے، مثلاً <span class="en">https://cbs.bank.local/api/account-openings</span>۔ صرف <span class="en">http/https</span>۔ خالی ہو اور سینڈ باکس بند ہو تو وہ سسٹم "سیٹ نہیں" دکھاتا ہے۔</p>
</section>

<section data-topic="token" id="token">
    <h2>ٹوکن (خفیہ)</h2>
    <p>کور بینکنگ کا دیا ہوا <span class="en">Bearer</span> ٹوکن۔ محفوظ ہونے کے بعد خفیہ (encrypted) رکھا جاتا ہے اور دوبارہ کبھی نہیں دکھایا جاتا؛ صرف "سیٹ ہے" نظر آتا ہے۔ بدلنے کے لیے نیا لکھیں، ہٹانے کے لیے <span class="en">Clear</span>۔</p>
</section>

<section data-topic="timeout" id="timeout">
    <h2>ٹائم آؤٹ</h2>
    <p>کتنے سیکنڈ جواب کا انتظار ہو (۵ سے ۱۲۰)۔ وقت ختم ہو تو بھیجنا <span class="en">Failed</span> ہو جاتا ہے اور دوبارہ بھیجا جا سکتا ہے؛ اسی <span class="en">Idempotency-Key</span> کی وجہ سے کور بینکنگ دوہرا اکاؤنٹ نہیں بناتا۔</p>
</section>

<section data-topic="test" id="test">
    <h2>کنکشن ٹیسٹ</h2>
    <p><span class="en">Test connection</span> ایک چھوٹی ٹیسٹ درخواست (<span class="en">X-Nexus-Test: 1</span>) بھیجتا ہے، کوئی فارم نہیں۔ جواب میں سٹیٹس کوڈ اور وقت (ملی سیکنڈ) دکھاتا ہے، اور ٹیسٹ لاگ میں لکھا جاتا ہے۔</p>
</section>

<section data-topic="sandbox" id="sandbox">
    <h2>سینڈ باکس (آزمائش)</h2>
    <p>سینڈ باکس آن ہو اور اینڈ پوائنٹ خالی ہو تو فارم اسی سرور کے آزمائشی اینڈ پوائنٹ (<span class="en">/api/v1/core-banking/sandbox/new</span> یا <span class="en">/old</span>) پر جاتے ہیں۔ یہ ہر چیز چیک کرتا ہے: <span class="en">checksum</span>، ہر فائل کا <span class="en">sha256</span>، غائب فائل، اور فارم کی قسم صحیح سسٹم کی ہے؛ پھر <span class="en">SBX-N…</span> یا <span class="en">SBX-O…</span> ریفرنس دیتا ہے۔</p>
    <div class="warn">پروڈکشن میں سینڈ باکس آن کرنے پر تصدیق مانگی جاتی ہے، تاکہ اصل فارم غلطی سے آزمائش میں نہ جائیں۔</div>
</section>

<section data-topic="pull-api" id="pull-api">
    <h2>پُل API اور ٹوکن جاری کرنا</h2>
    <p>کور بینکنگ خود بھی منظور شدہ فارم لے سکتا ہے: <span class="en">GET /api/v1/core-banking/account-openings</span>، ایک فارم، اس کی فائلیں، اور <span class="en">acknowledge</span>۔ یہاں سے کسی صارف کے لیے ٹوکن جاری کریں اور اس کا دائرہ چنیں: <span class="en">cbs:all</span>، <span class="en">cbs:new</span> یا <span class="en">cbs:old</span>۔ ٹوکن صرف ایک بار دکھایا جاتا ہے؛ کھو جائے تو منسوخ کر کے نیا جاری کریں۔</p>
    <p>ہولڈ (کھلے ریفرل) والے فارم پُل API میں نہیں آتے۔</p>
</section>

<section data-topic="log" id="log">
    <h2>ریکارڈ: ہر بھیجنے کا لاگ</h2>
    <p>ہر کوشش <span class="en">transmission</span> کے طور پر محفوظ ہوتی ہے: سسٹم، اینڈ پوائنٹ، <span class="en">Idempotency-Key</span>، سٹیٹس کوڈ، جواب، ریفرنس، غلطی، کس نے اور کب۔ یہ فارم کے صفحے، پرنٹ اور ٹائم لائن میں نظر آتا ہے، اور سیٹنگز میں تازہ ترین فہرست ہے۔</p>
</section>

<section data-topic="faq" id="faq">
    <h2>عام سوالات</h2>
    <p><b>بٹن نظر کیوں نہیں آتا؟</b> فارم منظور نہیں، ہولڈ پر ہے، یا آپ کے پاس <span class="en">push account openings to core banking</span> اجازت نہیں۔</p>
    <p><b>"Not set up" کیوں؟</b> اس سسٹم کا اینڈ پوائنٹ خالی ہے اور سینڈ باکس بند ہے، یا سسٹم بند ہے۔</p>
    <p><b>دو بار بھیج دیا تو؟</b> قبول شدہ فارم دوبارہ نہیں جاتا؛ ناکام کوشش کا دوبارہ بھیجنا اسی کلید کے ساتھ ہوتا ہے۔</p>
</section>

<section data-topic="flow" id="flow"><x-help.flow flow="aof-operations" /><x-help.flow flow="aof-core-banking" /></section>
