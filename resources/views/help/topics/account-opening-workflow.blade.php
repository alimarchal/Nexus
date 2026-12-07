{{-- Urdu help topics of the account opening workflow (maker -> checker -> Regional Officer -> Compliance -> Operations Manager -> core banking). $full: the guide page (with screenshots) or the Help window. --}}
@php
    $shot = function (string $name, string $caption) use ($full, $guide): string {
        $src = $full ? \App\Support\HelpGuides::screenshot($guide, $name) : null;

        return $src ? '<figure><img src="'.e($src).'" alt="'.e($caption).'" loading="lazy"><figcaption>'.e($caption).'</figcaption></figure>' : '';
    };
@endphp

<section data-topic="what" id="what">
    <h2>یہ کیا ہے؟</h2>
    <p>ہر اکاؤنٹ اوپننگ فارم (نیا ہو یا پرانا) ایک طے شدہ راستے <span class="en">(workflow)</span> سے گزرتا ہے: اِن پُٹر، برانچ چیکر، ریجن کا ریجنل آفیسر، ضرورت ہو تو کمپلائنس، آپریشنز مینیجر، اور آخر میں کور بینکنگ۔</p>
    <p>یہ راستہ سسٹم میں محفوظ ہے اور سیٹنگز سے بدلا جا سکتا ہے (نیا ورژن)۔ ہر قدم، ہر فیصلہ اور ہر مشاہدہ ریکارڈ ہوتا ہے: کس نے، کب، کس عہدے پر، کس برانچ یا ڈویژن سے۔</p>
    {!! $shot('inbox', 'My work: ہر صارف کا اپنا کام') !!}
</section>

<section data-topic="route" id="route">
    <h2>پورا راستہ (مرحلے)</h2>
    <table>
        <tr><th>مرحلہ</th><th>کون</th><th>کیا ہوتا ہے</th></tr>
        <tr><td><span class="en">Inputter</span></td><td>اِن پُٹر</td><td>فارم بھرتا اور جمع کراتا ہے۔ جمع ہوتے ہی فارم لاک۔</td></tr>
        <tr><td><span class="en">Branch checker</span></td><td>برانچ مینیجر / آپریشنز مینیجر / کریڈٹ آفیسر</td><td>منظور (ڈیسک کو)، واپس (اِن پُٹر کو) یا رد۔</td></tr>
        <tr><td><span class="en">Regional Officer</span></td><td>ریجن کا ریجنل آفیسر</td><td>مشترکہ قطار سے کیس اٹھاتا، رسک کیٹیگری لگاتا، مشاہدات بھیجتا، کمپلائنس کو بھیج سکتا ہے۔</td></tr>
        <tr><td><span class="en">Compliance</span></td><td>کمپلائنس افسر</td><td>صرف جب افسر یا مینیجر بھیجے۔ کلیئر، مشاہدات یا رد کی سفارش؛ جواب واپس افسر کو۔</td></tr>
        <tr><td><span class="en">Operations Manager</span></td><td>آپریشنز آپریشنز مینیجر</td><td>تصدیق کر کے کور بینکنگ کو بھیجتا ہے؛ یا مشاہدات ڈیسک کو، یا رد۔</td></tr>
        <tr><td><span class="en">Core banking</span></td><td>سسٹم</td><td>نیا فارم نئے، پرانا فارم پرانے کور بینکنگ کو۔ قبول ہو تو <span class="badge b-green">Completed</span>۔</td></tr>
    </table>
    <div class="note"><b>آپریشنز مینیجر افسر کی جگہ منظوری نہیں دے سکتا:</b> وہ کیس کسی اور افسر کو دے سکتا ہے، مشاہدہ لکھ سکتا ہے، رد کر سکتا ہے یا کور بینکنگ کو بھیج سکتا ہے۔ اور جس افسر نے ڈیسک پر منظوری دی وہ خود مینیجر کی تصدیق نہیں کر سکتا۔</div>
    <x-help.flow flow="aof-new" />
</section>

<section data-topic="accounts" id="accounts">
    <h2>لاگ اِن اکاؤنٹس</h2>
    <p>یہ سب صارف <span class="en">php artisan migrate</span> سے خود بنتے ہیں۔ نئے صارف کا پہلا پاس ورڈ وہ ہے جو ایڈمن نے سرور کی سیٹنگ <span class="en">AOF_DEFAULT_USER_PASSWORD</span> میں رکھا ہے؛ یہ ایڈمن سے لیں اور پہلی بار لاگ اِن کے بعد بدل لیں۔ ای میل اور نام ایڈمن بعد میں بدل سکتا ہے؛ دوبارہ <span class="en">migrate</span> چلانے سے کوئی دوسرا صارف نہیں بنتا اور بدلا ہوا نام واپس نہیں ہوتا۔</p>
    <table>
        <tr><th>کردار</th><th>ای میل</th><th>کتنے</th></tr>
        <tr><td>اِن پُٹر</td><td><span class="en">maker&lt;code&gt;@bankajk.com</span> (مثلاً <span class="en">maker0001@bankajk.com</span>)</td><td>ہر برانچ کا ایک</td></tr>
        <tr><td>برانچ چیکر</td><td><span class="en">manager&lt;code&gt;@bankajk.com</span> (برانچ کا پرانا لاگ اِن)</td><td>ہر برانچ کا ایک</td></tr>
        <tr><td>ریجنل آفیسر</td><td><span class="en">aof.desk.muzaffarabad@bankajk.com</span>، <span class="en">aof.desk.rawalakot@bankajk.com</span>، <span class="en">aof.desk.kotli@bankajk.com</span>، <span class="en">aof.desk.mirpur@bankajk.com</span></td><td>ہر ریجن کا ایک</td></tr>
        <tr><td>آپریشنز مینیجر</td><td><span class="en">aof.desk.manager@bankajk.com</span></td><td>ایک</td></tr>
        <tr><td>کمپلائنس</td><td><span class="en">aof.compliance@bankajk.com</span></td><td>ایک</td></tr>
    </table>
</section>

<section data-topic="maker" id="maker">
    <h2>اِن پُٹر</h2>
    <ol>
        <li>صرف اِن پُٹر اپنی برانچ کے لیے نیا فارم شروع کر سکتا ہے (<span class="en">New account opening</span>)۔</li>
        <li>سب مرحلے بھر کر <span class="en">Submit to branch checker</span> دبائیں۔ اب فارم لاک ہے۔</li>
        <li>چیکر واپس کرے تو فارم پھر کھل جاتا ہے؛ وجہ اوپر لکھی ہوتی ہے۔ درست کر کے دوبارہ جمع کرائیں۔</li>
        <li>اگر برانچ چیکر مشاہدے پر ڈیٹا بدلنے کو بھیجے (<span class="en">Inputter correction</span>) تو خانہ درست کر کے <span class="en">Resubmit to branch checker</span>۔</li>
    </ol>
    <x-help.flow flow="aof-return" />
</section>

<section data-topic="checker" id="checker">
    <h2>برانچ چیکر</h2>
    <p><span class="en">My work</span> کی قطار میں آپ کی برانچ کے جمع شدہ فارم آتے ہیں۔ فارم کو اصل کاغذات سے ملائیں، پھر:</p>
    <ul>
        <li><span class="en">Approve and send to Regional Officer</span>: فارم ریجن کے ڈیسک کی قطار میں چلا جاتا ہے۔</li>
        <li><span class="en">Return to inputter</span>: وجہ لازمی؛ فارم اِن پُٹر کے پاس کھل جاتا ہے۔</li>
        <li><span class="en">Decline</span>: وجہ لازمی؛ کیس بند۔</li>
    </ul>
    <div class="warn">جس نے فارم بھرا، اس میں کچھ بدلا یا جمع کرایا، وہ اس کیس پر برانچ چیکر کا کوئی کام نہیں کر سکتا (میکر چیکر)، چاہے جمع کرانے کا بٹن کسی اور نے دبایا ہو۔</div>
    {!! $shot('checker', 'برانچ چیکر کے بٹن') !!}
</section>

<section data-topic="desk" id="desk">
    <h2>ریجنل آفیسر (ریجن)</h2>
    <ol>
        <li>ہر ریجن کی ایک مشترکہ قطار ہے۔ <span class="en">My work › Queue</span> میں صرف آپ کے ریجن کے کیس آتے ہیں۔</li>
        <li><span class="en">Pick</span> دبائیں: کیس آپ کا ہو جاتا ہے اور دوسروں کی قطار سے ہٹ جاتا ہے۔ اب <span class="en">My work › Mine</span> میں۔</li>
        <li>رسک کیٹیگری لگائیں (<span class="en">Low / Medium / High</span>)۔ اس کے بغیر آگے نہیں بھیج سکتے۔</li>
        <li>ضرورت ہو تو مشاہدات لکھیں اور برانچ کو بھیجیں، یا کمپلائنس کو بھیجیں۔</li>
        <li>سب مشاہدات بند ہوں تو <span class="en">Approve and send to Operations Manager</span>۔</li>
    </ol>
    <x-help.flow flow="aof-operations" />
    {!! $shot('desk', 'ریجنل آفیسر: رسک کیٹیگری اور بٹن') !!}
</section>

<section data-topic="risk" id="risk">
    <h2>رسک کیٹیگری</h2>
    <p>ریجنل آفیسر ہر کیس پر رسک کیٹیگری لگاتا ہے۔ کیٹیگریز سیٹنگز (<span class="en">Settings › Risk categories</span>) سے بڑھائی جا سکتی ہیں۔ جس کیٹیگری پر <span class="en">Compliance suggested</span> لگا ہو (مثلاً <span class="en">High</span>) وہاں سسٹم کمپلائنس کو بھیجنے کا مشورہ دیتا ہے، مگر فیصلہ ڈیسک کا ہے۔</p>
    <p>کیٹیگری کی ہر تبدیلی ٹائم لائن میں لکھی جاتی ہے (پرانی اور نئی)۔</p>
    {!! $shot('risk', 'سیٹنگز: رسک کیٹیگریز') !!}
</section>

<section data-topic="compliance" id="compliance">
    <h2>کمپلائنس</h2>
    <p>کمپلائنس کو کیس صرف تب ملتا ہے جب ریجنل آفیسر یا آپریشنز مینیجر وجہ لکھ کر <span class="en">Send to Compliance</span> دبائے۔ کمپلائنس کی قطار سے کیس اٹھائیں، پھر:</p>
    <ul>
        <li><span class="en">Clear (Compliance reviewed)</span>: نوٹ کے ساتھ واپس ڈیسک کو (اگر مینیجر نے بھیجا تھا تو مینیجر کو)۔</li>
        <li><span class="en">Send observations back</span>: مشاہدات کے ساتھ واپس۔</li>
        <li><span class="en">Recommend decline</span>: وجہ کے ساتھ رد کی سفارش؛ آخری فیصلہ ڈیسک کا۔</li>
    </ul>
    {!! $shot('compliance', 'کمپلائنس کے بٹن') !!}
</section>

<section data-topic="manager" id="manager">
    <h2>آپریشنز مینیجر</h2>
    <p>مینیجر سب ریجنز کے سب کیس دیکھتا ہے۔ اس کے پاس آئے کیس پر:</p>
    <ul>
        <li><span class="en">Confirm and push to core banking</span>: رسک کیٹیگری لگی ہو اور سب مشاہدات بند ہوں۔</li>
        <li><span class="en">Send observations to the Regional Officer</span>، <span class="en">Send to Compliance</span> یا <span class="en">Decline</span>۔</li>
    </ul>
    <p>ڈیسک بورڈ سے وہ کیس کسی دوسرے افسر کو دے سکتا ہے (<span class="en">Reassign</span>، وجہ لازمی) اور ناکام کیس دوبارہ کور بینکنگ کو بھیج سکتا ہے۔ اگر کور بینکنگ نے کیس مستقل طور پر رد کر دیا (مثلاً کسٹمر کا اکاؤنٹ پہلے سے ہے) تو مینیجر وجہ لکھ کر اسے <span class="en">Decline</span> کر سکتا ہے؛ جو کیس ابھی جواب کے انتظار میں ہو اسے رد نہیں کیا جا سکتا۔</p>
    {!! $shot('manager', 'آپریشنز مینیجر کے بٹن') !!}
</section>

<section data-topic="observations" id="observations">
    <h2>مشاہدات (آبزرویشن): نیچے اور واپس اوپر</h2>
    <ol>
        <li>ریجنل آفیسر، مینیجر یا کمپلائنس فارم کے ہر خانے کے ساتھ <span class="en">+ Obs</span> دبا کر، یا <span class="en">Raise an observation</span> سے پورے فارم پر مشاہدہ لکھتا ہے۔ یہ پہلے ڈرافٹ ہوتا ہے۔</li>
        <li><span class="en">Send observations to branch</span>: سب ڈرافٹ ایک ساتھ برانچ چیکر کو۔</li>
        <li>برانچ چیکر ہر مشاہدے کا جواب لکھتا ہے (فائل بھی لگا سکتا ہے)، یا ڈیٹا بدلنا ہو تو <span class="en">Send to inputter for a data change</span>۔</li>
        <li>سب کا جواب ہو جائے تو <span class="en">Send answers to the Regional Officer</span>۔</li>
        <li>افسر جواب دیکھ کر مشاہدہ بند (<span class="en">Close</span>) یا دوبارہ کھولتا (<span class="en">Reopen</span>) ہے۔</li>
    </ol>
    <x-help.flow flow="aof-observation" />
    {!! $shot('observation', 'مشاہدات اور جواب') !!}
</section>

<section data-topic="inbox" id="inbox">
    <h2>My work: ہر صارف کا کام</h2>
    <ul>
        <li><b><span class="en">Queue</span>:</b> جو کیس آپ اٹھا یا کر سکتے ہیں۔</li>
        <li><b><span class="en">Mine</span>:</b> جو کیس آپ کے نام ہیں۔</li>
        <li><b><span class="en">Observations</span>:</b> کھلے مشاہدات جن پر آپ کا کام ہے۔</li>
        <li><b><span class="en">Participated</span>:</b> جن کیسوں میں آپ کبھی شامل رہے۔</li>
    </ul>
    <p>فلٹر: نیا/پرانا فارم، ریجن، برانچ، مرحلہ، رسک کیٹیگری، تاریخ اور تلاش۔ ہولڈ پر کیس (ریفرل کھلا ہو) پر <span class="badge b-amber">On hold</span> لکھا ہوتا ہے۔</p>
</section>

<section data-topic="board" id="board">
    <h2>ڈیسک بورڈ اور ڈیسک کے ممبر</h2>
    <p><span class="en">Desk board</span> (صرف آپریشنز مینیجر): ہر ریجن اور مرحلے پر کتنے کیس، ہر افسر کا بوجھ، ڈیسک پر پڑے کیس (دوسرے افسر کو دینے کے لیے) اور کور بینکنگ پر رکے کیس (دوبارہ بھیجنے کے لیے)۔</p>
    <p><span class="en">Desk members</span>: کس ریجن کی قطار میں کون افسر ہے۔ نیا افسر شامل کریں یا عارضی طور پر روکیں؛ صرف وہی شامل ہو سکتا ہے جس کے پاس ڈیسک کی اجازت ہو۔</p>
    {!! $shot('board', 'ڈیسک بورڈ') !!}
</section>

<section data-topic="forward" id="forward">
    <h2>کسی کو رائے کے لیے بھیجنا</h2>
    <p>ریجنل آفیسر، آپریشنز مینیجر اور کمپلائنس اپنے مرحلے پر کیس کسی بھی ڈویژن یا شخص کو <span class="en">Send for review</span> سے رائے کے لیے بھیج سکتے ہیں۔ تب تک کیس ہولڈ پر ہے؛ وصول کنندہ صرف تبصرے لکھ کر واپس یا آگے بھیجتا ہے۔ تفصیل: <a href="{{ route('help.show', 'account-opening-review') }}" target="_blank" rel="noopener">ریفرل اور تبصروں کی گائیڈ</a>۔</p>
</section>

<section data-topic="audit" id="audit">
    <h2>ٹائم لائن اور پرنٹ آڈٹ</h2>
    <p>فارم کے نیچے <span class="en">Timeline</span> میں ہر قدم: کون (نام، عہدہ، برانچ یا ڈویژن، کردار)، کب (سیکنڈ تک)، کس مرحلے سے کس مرحلے، وجہ، نوٹ، اور کون سے خانے بدلے۔ یہ ریکارڈ بدلا یا مٹایا نہیں جا سکتا۔</p>
    <p>پرنٹ میں آخری صفحہ آڈٹ کا ہے: راستہ، مشاہدات اور ان کے جواب، ٹائم لائن، کور بینکنگ کا ریکارڈ اور ریفرل۔ ہر صارف کے پروفائل پر <span class="en">Profile change log</span> بتاتا ہے کہ نام، عہدہ یا برانچ کب کس نے بدلی۔</p>
    {!! $shot('timeline', 'ٹائم لائن') !!}
</section>

<section data-topic="editor" id="editor">
    <h2>راستہ بدلنا (Workflow editor)</h2>
    <p><span class="en">Settings › Workflows</span> (صرف جس کے پاس <span class="en">manage account opening workflows</span> ہو):</p>
    <ol>
        <li><span class="en">Edit (make a draft)</span>: موجودہ ورژن کی کاپی ڈرافٹ بنتی ہے۔</li>
        <li>مرحلے (<span class="en">Stages</span>) اور راستے (<span class="en">Routes</span>) جدول سے بدلیں: کون سی اجازت، کس دائرے میں (برانچ، ریجن ڈیسک، سب، قطار)، بٹن کا نام، وجہ لازمی، شرط (<span class="en">Condition</span>)۔</li>
        <li>نیچے خودکار فلو چارٹ اور جانچ (<span class="en">Checks</span>) غلطیاں بتاتی ہے۔</li>
        <li>نوٹ لکھ کر <span class="en">Publish</span>: چلتے کیس نئے ورژن پر منتقل ہوتے ہیں (ہٹائے گئے مرحلے کے کیس کہاں جائیں، یہ بھی چننا ہوتا ہے)۔</li>
    </ol>
    {!! $shot('editor', 'ورکفلو ایڈیٹر اور فلو چارٹ') !!}
</section>

<section data-topic="designations" id="designations">
    <h2>عہدے (Designations)</h2>
    <p><span class="en">Settings › Designations</span> سے عہدے بنائیں (برانچ مینیجر، آپریشنز مینیجر، آفیسر (ان پٹر)، کریڈٹ آفیسر، ریجنل آفیسر، آپریشنز مینیجر، کمپلائنس آفیسر)۔ صارف کے صفحے پر عہدہ چنیں؛ ہر آڈٹ لائن میں نام کے ساتھ عہدہ لکھا جاتا ہے۔</p>
</section>

<section data-topic="permissions" id="permissions">
    <h2>اجازتیں: کون کیا دیکھتا ہے</h2>
    <p>ہر سکرین اجازت سے کھلتی ہے: جس کے پاس اجازت ہے وہی دیکھتا ہے۔</p>
    <table>
        <tr><th>رول</th><th>اہم اجازتیں</th></tr>
        <tr><td><span class="en">aof-branch-maker</span></td><td><span class="en">make account openings</span></td></tr>
        <tr><td><span class="en">aof-branch-checker</span></td><td><span class="en">check account openings</span></td></tr>
        <tr><td><span class="en">aof-desk-officer</span></td><td><span class="en">work account opening desk</span>، <span class="en">forward account openings</span></td></tr>
        <tr><td><span class="en">aof-desk-manager</span></td><td><span class="en">manage account opening desk</span>، <span class="en">push account openings to core banking</span></td></tr>
        <tr><td><span class="en">aof-compliance</span></td><td><span class="en">review account opening compliance</span></td></tr>
        <tr><td>ایڈمن</td><td><span class="en">manage account opening workflows</span>، <span class="en">manage account opening risk categories</span>، <span class="en">manage designations</span></td></tr>
    </table>
</section>

<section data-topic="faq" id="faq">
    <h2>عام سوالات</h2>
    <p><b>ریجنل آفیسر کو کیس نظر نہیں آتا؟</b> افسر اس ریجن کی قطار کا ممبر ہو (<span class="en">Desk members</span>)، برانچ کا ریجن درست ہو، اور کیس کسی اور نے نہ اٹھایا ہو۔</p>
    <p><b>Approve کا بٹن نہیں؟</b> رسک کیٹیگری لگائیں اور سب مشاہدات بند کریں؛ کھلا ریفرل ہو تو کیس ہولڈ پر ہے۔</p>
    <p><b>افسر چھٹی پر ہے؟</b> آپریشنز مینیجر ڈیسک بورڈ سے کیس دوسرے افسر کو دے، اور <span class="en">Desk members</span> سے اسے عارضی طور پر روک دے۔</p>
    <p><b>کور بینکنگ نے قبول نہیں کیا؟</b> کیس <span class="en">Core banking</span> پر رکا رہتا ہے؛ ڈیسک بورڈ سے دوبارہ بھیجیں۔ مستقل انکار ہو تو آپریشنز مینیجر وجہ لکھ کر <span class="en">Decline</span> کرے۔</p>
    <p><b>مکمل کیس دوبارہ کھولنا؟</b> مکمل کیس نہیں کھلتا (اکاؤنٹ بن چکا)۔ صرف رد شدہ کیس سپر ایڈمن وجہ لکھ کر اِن پُٹر کو واپس کھول سکتا ہے۔</p>
</section>

<section data-topic="flow" id="flow"><x-help.flow flow="aof-new" /></section>
