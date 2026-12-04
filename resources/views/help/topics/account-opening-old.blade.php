{{-- Urdu help topics of the old (printed, BAJK paper) account opening form. $full: the guide page (with screenshots) or the Help window. --}}
@php
    $shot = function (string $name, string $caption) use ($full, $guide): string {
        $src = $full ? \App\Support\HelpGuides::screenshot($guide, $name) : null;

        return $src ? '<figure><img src="'.e($src).'" alt="'.e($caption).'" loading="lazy"><figcaption>'.e($caption).'</figcaption></figure>' : '';
    };
@endphp

<section data-topic="what" id="what">
    <h2>یہ کیا ہے؟</h2>
    <p>پرانا اکاؤنٹ اوپننگ فارم بینک کا وہی چھپا ہوا فارم ہے <span class="en">(BAJK paper form)</span>، جو اب کمپیوٹر پر بالکل کاغذ کی ترتیب سے بھرا جاتا ہے: ۱۸ حصے، وہی سوال، وہی خانے۔ بھرا ہوا فارم اسی شکل میں پرنٹ ہوتا ہے۔</p>
    <p>یہ بھی نئے فارم کی طرح تین ہاتھوں سے گزرتا ہے: <b>میکر</b>، <b>برانچ چیکر</b>، <b>ریجنل آفس</b>۔ منظوری پر کسٹمر <span class="en">(CIF)</span> اور اکاؤنٹ خود بن جاتے ہیں اور فارم لاک ہو جاتا ہے۔</p>
    {!! $shot('show', 'پرانے فارم کا صفحہ') !!}
</section>

<section data-topic="roles" id="roles">
    <h2>کون کیا کرتا ہے</h2>
    <table>
        <tr><th>کردار</th><th>کام</th></tr>
        <tr><td><b>میکر</b> (برانچ)</td><td>فارم بناتا، بھرتا، فائلیں لگاتا اور جمع کراتا ہے؛ واپس آئے تو درست کرتا ہے۔</td></tr>
        <tr><td><b>برانچ چیکر</b></td><td>تصدیق کر کے ریجن کو بھیجتا ہے، یا وجہ لکھ کر واپس۔</td></tr>
        <tr><td><b>ریجنل آفس</b></td><td>اپنی برانچوں کے تصدیق شدہ فارم کی آخری منظوری۔</td></tr>
        <tr><td><b>ہیڈ آفس / صدر دفتر</b></td><td>پورا بینک دیکھتے ہیں؛ ہیڈ آفس کور بینکنگ کو بھیجتا ہے۔</td></tr>
    </table>
    <div class="tip">ایک ہی شخص میکر اور چیکر نہیں ہو سکتا، اور جس نے تصدیق کی وہ ریجنل منظوری نہیں دے سکتا۔ ہر صارف صرف اپنی برانچ یا ریجن کا ڈیٹا دیکھتا ہے۔</div>
</section>

<section data-topic="start" id="start">
    <h2>پرانا فارم کیسے شروع کریں</h2>
    <ol>
        <li>فہرست میں <span class="en">Old account opening</span> دبائیں (یا <span class="en">New account opening</span> میں پرانا فارم چنیں)۔</li>
        <li>برانچ اور تاریخ لکھ کر <span class="en">Start form</span> دبائیں۔ درخواست نمبر خود بنتا ہے اور فارم بھرنے کا صفحہ کھل جاتا ہے۔</li>
    </ol>
</section>

<section data-topic="fill" id="fill">
    <h2>فارم بھرنا (کاغذ جیسا)</h2>
    <table>
        <tr><th>حصہ</th><th>کیا ہے</th></tr>
        <tr><td><span class="en">1–3</span></td><td>اکاؤنٹ کا عنوان، کرنسی اور اکاؤنٹ کی قسم (<span class="en">Current</span>، <span class="en">PLS Saving</span>، فارن کرنسی)، اکاؤنٹ کی نوعیت (انفرادی سنگل/جوائنٹ یا کاروباری)۔</td></tr>
        <tr><td><span class="en">4–6</span></td><td>ہر درخواست گزار کی تفصیل، ذاتی معلومات، قریبی رشتہ دار <span class="en">(Next of Kin)</span>۔</td></tr>
        <tr><td><span class="en">7–9</span></td><td>کاروباری اکاؤنٹ کی تفصیل، بینک سے موجودہ تعلق، دوسرے بینک۔</td></tr>
        <tr><td><span class="en">10–15</span></td><td>والٹ، زکوٰۃ، دوسری پراڈکٹس، چلانے کی ہدایت، خاص ہدایات، تعارف کنندہ۔</td></tr>
        <tr><td><span class="en">16–18</span></td><td>شرائط، دستخط، اور صرف بینک کے لیے <span class="en">KYC</span>۔</td></tr>
    </table>
    <p>جو خانہ اس اکاؤنٹ پر لاگو نہیں ہوتا (مثلاً سنگل اکاؤنٹ میں دوسرا درخواست گزار) وہ خود چھپ جاتا ہے۔ <span class="en">Save</span> سے محفوظ کریں؛ ضروری خانے رہ جائیں تو اوپر فہرست آتی ہے۔ ہر محفوظ کرنا ٹائم لائن میں لکھا جاتا ہے۔</p>
    {!! $shot('edit', 'پرانا فارم بھرنا') !!}
</section>

<section data-topic="uploads" id="uploads">
    <h2>سکین صفحات اور تصویریں لگانا</h2>
    <p>فارم کے صفحے پر <span class="en">Uploads</span> میں ہر درخواست گزار کے دستخط، انگوٹھے، تصویر، شناختی کارڈ اور دستخط شدہ فارم کے سکین لگائیں <span class="en">(JPG, PNG, PDF)</span>۔ جمع کرانے سے پہلے <span class="en">Remove</span> سے ہٹا بھی سکتے ہیں۔</p>
    <div class="note">جمع کرانے کے بعد فائلیں بھی لاک ہیں: نہ نئی لگ سکتی ہے نہ ہٹ سکتی ہے۔</div>
    {!! $shot('uploads', 'سکین اور تصویریں') !!}
</section>

<section data-topic="submit" id="submit">
    <h2>جمع کرانا اور لاک</h2>
    <p>فارم مکمل ہو تو <span class="en">Submit to Checker</span> دبائیں۔ سٹیٹس <span class="badge b-blue">Submitted</span> ہو جاتا ہے اور فارم <b>میکر کے لیے لاک</b>۔</p>
</section>

<section data-topic="verify" id="verify">
    <h2>برانچ چیکر: تصدیق یا واپسی</h2>
    <ol>
        <li><span class="en">Waiting for checker</span> سے فارم کھولیں: سٹیٹس <span class="badge b-amber">Checker reviewing</span>۔</li>
        <li>اصل کاغذ اور سکین سے ہر حصہ ملائیں۔</li>
        <li>درست ہو تو <span class="en">Verify &amp; send to region</span>؛ ورنہ وجہ لکھ کر واپس۔</li>
    </ol>
    <div class="warn">جس نے فارم بنایا یا جمع کرایا، وہ تصدیق نہیں کر سکتا۔</div>
</section>

<section data-topic="region" id="region">
    <h2>ریجنل آفس: منظوری</h2>
    <p>تصدیق شدہ فارم اپنے ریجن کو خود دکھتا ہے (<span class="en">Waiting for region</span>)۔ <span class="en">Regional Approval: Approve &amp; Activate</span> سے منظور، یا وجہ لکھ کر واپس۔ ریجن کی واپسی کے بعد فارم پھر میکر اور برانچ چیکر سے گزرتا ہے۔</p>
</section>

<section data-topic="returned" id="returned">
    <h2>واپس آیا فارم کیسے درست کریں</h2>
    <p>فارم کے اوپر وجہ، واپس کرنے والا (چیکر یا ریجن) اور کتنی بار واپس ہوا لکھا ہوتا ہے۔ درست کر کے <span class="en">Resubmit to Checker</span>۔</p>
    <x-help.flow flow="aof-return" />
</section>

<section data-topic="records" id="records">
    <h2>منظوری پر کسٹمر اور اکاؤنٹ کا ریکارڈ</h2>
    <p>منظوری کے وقت فارم سے ہر درخواست گزار کا کسٹمر <span class="en">(CIF)</span> اور اکاؤنٹ اپنے ہولڈرز کے ساتھ خود بن جاتا ہے، تاکہ کسٹمر شناختی کارڈ، <span class="en">CIF</span> یا اکاؤنٹ نمبر سے مل سکے اور نئے فارم میں جوائنٹ ہولڈر کے طور پر چنا جا سکے۔</p>
    <div class="tip">اسی شناختی کارڈ (کاروبار میں <span class="en">NTN</span>) کا کسٹمر پہلے سے ہو تو نیا نہیں بنتا، اسی سے جڑ جاتا ہے۔</div>
</section>

<section data-topic="timeline" id="timeline">
    <h2>ٹائم لائن اور پرنٹ کا ریکارڈ</h2>
    <p>فارم کے نیچے <span class="en">Timeline</span> میں ہر کام: بنانا، ہر محفوظ کرنا، فائل لگانا/ہٹانا، جمع، تصدیق، منظوری، واپسی، ہر پرنٹ اور کور بینکنگ؛ کون، کب (سیکنڈ تک)، کس مرحلے پر، سٹیٹس پہلے اور بعد، اور <span class="en">IP</span>۔</p>
    <p><span class="en">Print form</span> سے فارم کاغذ کی شکل میں نکلتا ہے؛ ہر پرنٹ کا ریکارڈ (کس نے، کب) رکھا جاتا ہے۔</p>
    {!! $shot('timeline', 'ٹائم لائن') !!}
</section>

<section data-topic="analytics" id="analytics">
    <h2>پرانے فارم کا ڈیش بورڈ</h2>
    <p><span class="en">Analytics › Old form dashboard</span>: وہی اہم اعداد (قطاریں، منظوری کا وقت، واپسی کی شرح، برانچ سکور کارڈ) صرف پرانے فارم کے لیے، اور فارم سے پڑھا گیا مکس: اکاؤنٹ کی نوعیت، سنگل یا جوائنٹ، کاروبار کی قسم، روپے کے اکاؤنٹ کی قسم، فارن کرنسی۔</p>
    {!! $shot('analytics', 'پرانے فارم کا ڈیش بورڈ') !!}
</section>

<section data-topic="core-banking" id="core-banking">
    <h2>کور بینکنگ کو بھیجنا</h2>
    <p>منظور شدہ پرانا فارم بھی نئے کی طرح بھیجا جاتا ہے: فارم کا سارا ڈیٹا، بننے والا کسٹمر اور اکاؤنٹ، اور سب سکین فائلیں ایک ساتھ۔</p>
    <x-help.flow flow="aof-core-banking" />
</section>

<section data-topic="referral" id="referral">
    <h2>رائے کے لیے بھیجنا اور تبصرے</h2>
    <p>چیکر، ریجن، ہیڈ آفس یا آپریشنز ڈیسک فارم کو کسی ڈویژن (مثلاً کمپلائنس) یا شخص کو <span class="en">Refer for comments</span> سے بھیج سکتے ہیں۔ تب تک فارم <b>ہولڈ</b> پر ہے: نہ ترمیم، نہ منظوری، نہ کور بینکنگ۔ وصول کنندہ صرف ہر خانے کے آئیکن سے مشاہدہ یا اعتراض لکھتا ہے، جمع کراتا ہے، پھر واپس یا آگے بھیجتا ہے۔ تفصیل: <a href="{{ route('help.show', 'account-opening-review') }}" target="_blank" rel="noopener">ریفرل اور تبصروں کی گائیڈ</a>۔</p>
</section>

<section data-topic="faq" id="faq">
    <h2>عام سوالات</h2>
    <p><b>پرانا یا نیا فارم کب؟</b> جو کسٹمر چھپے فارم پر آیا ہو اس کا پرانا؛ نیا کسٹمر نئے فارم پر۔ دونوں کی منظوری کا طریقہ ایک ہے۔</p>
    <p><b>فائل نہیں لگتی؟</b> فارم جمع ہو چکا ہے (لاک)، یا فائل <span class="en">JPG / PNG / PDF</span> نہیں۔</p>
</section>

<section data-topic="flow" id="flow"><x-help.flow flow="aof-old" /></section>
