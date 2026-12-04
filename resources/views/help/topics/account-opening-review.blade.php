{{-- Urdu help topics of account opening referrals and field comments. $full: the guide page (with screenshots) or the Help window. --}}
@php
    $shot = function (string $name, string $caption) use ($full, $guide): string {
        $src = $full ? \App\Support\HelpGuides::screenshot($guide, $name) : null;

        return $src ? '<figure><img src="'.e($src).'" alt="'.e($caption).'" loading="lazy"><figcaption>'.e($caption).'</figcaption></figure>' : '';
    };
@endphp

<section data-topic="what" id="what">
    <h2>یہ کیا ہے؟</h2>
    <p>کسی بھی مرحلے پر (چیکر، ریجن، یا کور بینکنگ سے پہلے آپریشنز) فارم کو کسی ڈویژن (مثلاً کمپلائنس) یا کسی شخص کو <b>رائے کے لیے</b> بھیجا جا سکتا ہے۔ وصول کرنے والا فارم <b>بدل نہیں سکتا</b>، صرف ہر خانے پر تبصرہ لکھتا ہے، پھر واپس یا آگے بھیجتا ہے۔ ہر قدم ٹائم لائن میں درج ہوتا ہے۔</p>
    {!! $shot('review', 'فارم پر ریویو پینل') !!}
</section>

<section data-topic="refer" id="refer">
    <h2>ریفر کرنا (رائے کے لیے بھیجنا)</h2>
    <ol>
        <li>فارم کے صفحے پر <span class="en">Review &amp; comments</span> میں <span class="en">Refer for comments</span> دبائیں۔</li>
        <li>ڈویژن چنیں (اس ڈویژن کا کوئی بھی ریویور دیکھ سکتا ہے) یا کوئی خاص شخص۔</li>
        <li>مقصد لکھیں، ترجیح (<span class="en">Normal / High / Urgent</span>) اور آخری تاریخ چنیں۔</li>
    </ol>
    <p>صرف وہی شخص یا ڈویژن چنا جا سکتا ہے جس کے پاس <span class="en">comment account openings</span> اجازت ہو؛ خود کو نہیں بھیج سکتے۔</p>
</section>

<section data-topic="hold" id="hold">
    <h2>ہولڈ: ریفرل کے دوران کیا رکتا ہے</h2>
    <p>جب تک ریفرل کھلا ہے، فارم <b>ہولڈ</b> پر ہے: نہ ترمیم، نہ تصدیق، نہ منظوری، نہ کور بینکنگ کو بھیجنا، نہ پُل API میں۔ ہر جگہ پیلا بینر "<span class="en">On hold with …</span>" دکھاتا ہے۔</p>
</section>

<section data-topic="comment" id="comment">
    <h2>خانہ وار تبصرہ: مشاہدہ یا اعتراض</h2>
    <p>وصول کنندہ کو ہر خانے کے ساتھ چھوٹا تبصرے کا آئیکن نظر آتا ہے۔ اسے دبانے پر ونڈو کھلتی ہے: قسم (<span class="en">Observation</span> یا <span class="en">Objection</span>) اور تبصرہ لکھیں۔ جس خانے پر تبصرہ ہو، اس کا آئیکن رنگین ہو جاتا ہے۔</p>
    {!! $shot('comment', 'خانے پر تبصرے کی ونڈو') !!}
</section>

<section data-topic="drafts" id="drafts">
    <h2>ڈرافٹ اور جمع کرانا</h2>
    <p>لکھتے ہوئے تبصرہ خود بخود ڈرافٹ کے طور پر محفوظ ہوتا ہے (صرف آپ کو نظر آتا ہے)۔ سب لکھ لیں تو <span class="en">Submit comments</span>: تمام ڈرافٹ ایک ساتھ جمع ہو کر سب کو نظر آتے ہیں اور ٹائم لائن میں درج ہوتے ہیں۔</p>
</section>

<section data-topic="return" id="return">
    <h2>واپس یا آگے بھیجنا</h2>
    <p><span class="en">Return to sender</span>: جواب لکھ کر بھیجنے والے کو واپس؛ ہولڈ ختم۔ <span class="en">Forward</span>: کسی اور ڈویژن یا شخص کو آگے؛ پہلا ریفرل <span class="en">Forwarded</span> ہو جاتا ہے، اور نیا وصول کنندہ واپس کرے تو فارم پچھلے والے کے پاس لوٹتا ہے۔</p>
</section>

<section data-topic="recall" id="recall">
    <h2>واپس لینا (ری کال)</h2>
    <p>بھیجنے والا (یا سپر ایڈمن) کھلا ریفرل <span class="en">Recall</span> کر کے واپس لے سکتا ہے؛ ہولڈ ختم اور ٹائم لائن میں درج۔</p>
</section>

<section data-topic="resolve" id="resolve">
    <h2>اعتراض حل کرنا</h2>
    <p>جمع شدہ ہر تبصرے کو بھیجنے والا (ریویور نہیں) <span class="en">Resolve</span> کرتا ہے اور لکھتا ہے کہ کیا کیا گیا۔ تمام مشاہدات، اعتراضات اور ان کے حل فارم اور پرنٹ میں محفوظ رہتے ہیں۔</p>
</section>

<section data-topic="inbox" id="inbox">
    <h2>ریویو ان باکس</h2>
    <p><span class="en">Account opening › Reviews</span> میں تین ٹیب: <span class="en">Waiting for me</span> (میرے یا میرے ڈویژن کے پاس)، <span class="en">Sent by me</span>، اور <span class="en">Closed</span>۔ ہر قطار میں مقصد، ترجیح، آخری تاریخ (گزر جائے تو سرخ)، سٹیٹس اور تبصروں کی تعداد۔</p>
    {!! $shot('inbox', 'ریویو ان باکس') !!}
</section>

<section data-topic="permissions" id="permissions">
    <h2>اجازتیں: کون کیا کر سکتا ہے</h2>
    <table>
        <tr><th>اجازت</th><th>کام</th></tr>
        <tr><td><span class="en">forward account openings</span></td><td>ریفر کرنا (چیکر، ریجن، ہیڈ آفس، آپریشنز)</td></tr>
        <tr><td><span class="en">comment account openings</span></td><td>ریفرل وصول کرنا، تبصرہ، واپس یا آگے بھیجنا</td></tr>
        <tr><td><span class="en">view account opening operations desk</span></td><td>آپریشنز ڈیسک</td></tr>
    </table>
</section>

<section data-topic="flow" id="flow"><x-help.flow flow="aof-review" /></section>
