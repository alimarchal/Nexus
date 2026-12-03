{{-- Urdu help topics of File Management. $full: the guide page (with screenshots) or the Help window. --}}
@php
    $shot = function (string $name, string $caption) use ($full, $guide): string {
        $src = $full ? \App\Support\HelpGuides::screenshot($guide, $name) : null;

        return $src ? '<figure><img src="'.e($src).'" alt="'.e($caption).'" loading="lazy"><figcaption>'.e($caption).'</figcaption></figure>' : '';
    };
@endphp

<section data-topic="what" id="what">
    <h2>یہ کیا ہے؟</h2>
    <p>فائل مینجمنٹ میں بینک کی ہر کاغذی فائل کا ڈیجیٹل ریکارڈ رکھا جاتا ہے: عنوان، کیٹیگری، فائل نمبر، تاریخ، کس دفتر کی ہے، کس کے پاس ہے، اور اس کے سکین صفحات۔ ہر ریکارڈ کو ایک <span class="en">Digital ID</span> ملتی ہے۔</p>
    <p>ہر ریکارڈ میکر چیکر سے گزرتا ہے، منظوری کے بعد لاک ہو جاتا ہے، پھر دوسرے دفتر کو منتقل یا باکس میں آرکائیو کیا جا سکتا ہے۔ ہر صارف صرف اپنے دفتر کی فائلیں دیکھتا ہے۔</p>
    {!! $shot('list', 'فائلوں کی فہرست') !!}
</section>

<section data-topic="create" id="create">
    <h2>نیا فائل ریکارڈ بنانا</h2>
    <ol>
        <li>فہرست میں <span class="en">New file</span> دبائیں۔</li>
        <li><span class="en">Document details</span>: عنوان، کیٹیگری، اپنا فائل نمبر، دستاویز کی تاریخ، شیلف یا جگہ۔</li>
        <li><span class="en">Record owner</span>: فائل کس دفتر (برانچ، ریجن، ڈویژن یا ہیڈ آفس) کی ہے، اور <span class="en">Custodian</span>: ابھی کس کے پاس ہے۔</li>
        <li><span class="en">Scanned pages</span> میں صفحات لگائیں اور <span class="en">Save file</span> دبائیں۔</li>
    </ol>
    {!! $shot('create', 'نئی فائل') !!}
</section>

<section data-topic="pages" id="pages">
    <h2>سکین صفحات لگانا اور دیکھنا</h2>
    <p>ہر صفحہ الگ فائل <span class="en">(PDF / JPG / PNG)</span> ہے۔ <span class="en">Add or remove pages</span> سے صفحے بڑھائیں یا ہٹائیں (صرف جب تک ریکارڈ لاک نہ ہو)۔ ہر صفحہ کھولنا بھی ہسٹری میں لکھا جاتا ہے۔</p>
    {!! $shot('show', 'فائل کا صفحہ: تفصیل، صفحات اور ہسٹری') !!}
</section>

<section data-topic="approval" id="approval">
    <h2>میکر چیکر: جمع، منظوری، واپسی</h2>
    <table>
        <tr><th>سٹیٹس</th><th>مطلب</th><th>کون آگے بڑھاتا ہے</th></tr>
        <tr><td><span class="badge b-gray">Draft</span></td><td>بن رہی ہے</td><td>میکر جمع کراتا ہے</td></tr>
        <tr><td><span class="badge b-blue">Submitted</span></td><td>منظوری کے لیے</td><td>چیکر منظور یا واپس کرتا ہے</td></tr>
        <tr><td><span class="badge b-red">Rejected</span></td><td>وجہ کے ساتھ واپس</td><td>میکر درست کر کے دوبارہ جمع</td></tr>
        <tr><td><span class="badge b-green">Approved</span></td><td>منظور اور لاک</td><td>منتقلی یا آرکائیو</td></tr>
    </table>
    <div class="warn">جس نے ریکارڈ بنایا، جمع کرایا یا اس کے صفحات بدلے، وہ اسے منظور نہیں کر سکتا۔</div>
</section>

<section data-topic="locked" id="locked">
    <h2>لاک اور ان لاک</h2>
    <p>منظور شدہ ریکارڈ <span class="en">Locked</span> ہے: نہ تفصیل بدل سکتی ہے نہ صفحہ۔ صرف سپر ایڈمن وجہ لکھ کر <span class="en">Unlock record</span> کر سکتا ہے؛ پھر ریکارڈ ڈرافٹ بن کر دوبارہ منظوری سے گزرتا ہے۔</p>
</section>

<section data-topic="transfer" id="transfer">
    <h2>دوسرے دفتر کو منتقلی</h2>
    <ol>
        <li>منظور شدہ فائل کے صفحے پر <span class="en">Transfer</span> دبائیں۔</li>
        <li>نیا دفتر اور <span class="en">Receiving Custodian</span> چنیں، منتقلی کی وجہ لکھیں۔</li>
        <li>وصول کرنے والا <span class="en">Incoming transfers</span> میں قبول یا رد کرتا ہے۔ تب تک <span class="en">Transfer pending</span>۔</li>
    </ol>
    <p>ہر منتقلی <span class="en">Transfer History</span> میں رہتی ہے۔</p>
</section>

<section data-topic="archive" id="archive">
    <h2>باکس میں آرکائیو</h2>
    <p><span class="en">Archive boxes</span> میں باکس بنائیں (باکس نمبر، جگہ)۔ منظور شدہ فائل پر <span class="en">Archive to box</span> سے باکس اور اس میں جگہ <span class="en">(Position in box)</span> چنیں۔ <span class="en">Remove from box</span> سے فائل پھر گردش میں <span class="en">(In circulation)</span> آ جاتی ہے۔</p>
    {!! $shot('boxes', 'آرکائیو باکس') !!}
</section>

<section data-topic="search" id="search">
    <h2>تلاش، فلٹر اور ایکسپورٹ</h2>
    <p>تلاش: <span class="en">Digital ID</span>، فائل نمبر یا عنوان۔ فلٹر: کیٹیگری، دفتر (ریجن، برانچ، ڈویژن)، تاریخ، سٹیٹس، آرکائیو یا گردش میں۔ فائلیں چن کر <span class="en">Export selected (CSV)</span> یا صفحات کے ساتھ <span class="en">Download selected (ZIP)</span>۔</p>
    {!! $shot('filters', 'فلٹر') !!}
</section>

<section data-topic="history" id="history">
    <h2>ہسٹری: کس نے دیکھا، کس نے بدلا</h2>
    <p>فائل کے صفحے پر <span class="en">File History</span>: بنانا، ہر تبدیلی، صفحہ لگانا یا ہٹانا، جمع، منظوری، واپسی، ان لاک، منتقلی، آرکائیو، اور ہر بار ریکارڈ یا صفحہ کھولنا: کون اور کب۔</p>
</section>

<section data-topic="faq" id="faq">
    <h2>عام سوالات</h2>
    <p><b>منظوری کا بٹن نہیں دکھتا؟</b> آپ اس ریکارڈ کے میکر ہیں، یا آپ کے پاس منظوری کی اجازت نہیں۔</p>
    <p><b>منتقلی یا آرکائیو کیوں بند ہے؟</b> یہ صرف منظور شدہ ریکارڈ پر ہوتے ہیں۔</p>
</section>

<section data-topic="flow" id="flow"><x-help.flow flow="fms" /></section>
