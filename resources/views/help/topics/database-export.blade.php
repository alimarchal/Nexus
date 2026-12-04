{{-- Urdu help topics of the database export. $full: the guide page (with screenshots) or the Help window. --}}
@php
    $shot = function (string $name, string $caption) use ($full, $guide): string {
        $src = $full ? \App\Support\HelpGuides::screenshot($guide, $name) : null;

        return $src ? '<figure><img src="'.e($src).'" alt="'.e($caption).'" loading="lazy"><figcaption>'.e($caption).'</figcaption></figure>' : '';
    };
@endphp

<section data-topic="overview" id="overview">
    <h2>یہ کیا ہے؟</h2>
    <p><span class="en">Settings › Database</span> سے پورے ڈیٹابیس کا بیک اپ بنتا ہے، یا اسے کسی دوسرے انجن (<span class="en">MySQL / MariaDB ⇄ PostgreSQL ⇄ SQLite</span>) میں منتقل کیا جاتا ہے، ہر ٹیبل کی گنتی اور <span class="en">checksum</span> کی جانچ کے ساتھ۔ صرف سپر ایڈمن یا <span class="en">export database backups</span> اجازت والا۔</p>
    {!! $shot('database', 'ڈیٹابیس ایکسپورٹ') !!}
</section>

<section data-topic="formats" id="formats">
    <h2>کون سا فارمیٹ</h2>
    <table>
        <tr><th>فارمیٹ</th><th>کب</th></tr>
        <tr><td><span class="en">Portable (.zip)</span></td><td>دوسرے انجن یا نئے سرور پر منتقلی۔ ہر ٹیبل <span class="en">JSON lines</span> میں، <span class="en">manifest.json</span> میں گنتی اور <span class="en">checksum</span>۔</td></tr>
        <tr><td><span class="en">SQL (.sql)</span></td><td>phpMyAdmin جیسا اسکرپٹ: <span class="en">CREATE TABLE</span>، <span class="en">INSERT</span>، انڈیکس، فارن کی اور سیکوئنس۔ اسی انجن کے لیے۔</td></tr>
    </table>
    <p>کیش، سیشن اور جاب قطاریں عام طور پر شامل نہیں ہوتیں (بیک اپ میں ضرورت نہیں)۔</p>
</section>

<section data-topic="files" id="files">
    <h2>اپ لوڈ فائلیں ساتھ</h2>
    <p><span class="en">Include uploaded files</span> سے دستخط، انگوٹھے، سکین اور تصویریں بھی zip میں شامل ہوتی ہیں (<span class="en">files/public</span>)۔ امپورٹ میں <span class="en">--files</span> دیں تو واپس اپنی جگہ رکھی جاتی ہیں۔</p>
</section>

<section data-topic="migrate" id="migrate">
    <h2>دوسرے ڈیٹابیس میں منتقلی</h2>
    <ol>
        <li><span class="en">Portable (.zip)</span> ایکسپورٹ بنا کر ڈاؤن لوڈ کریں۔</li>
        <li>نئے سرور پر <span class="en">.env</span> میں <span class="en">DB_CONNECTION</span> وغیرہ نئے خالی ڈیٹابیس کے لیے سیٹ کریں۔</li>
        <li><span class="en">php artisan db:import-portable export.zip --migrate --files</span> چلائیں۔</li>
        <li>کمانڈ ٹیبل بناتی ہے، صحیح ترتیب سے ہر قطار ڈالتی ہے، سیکوئنس درست کرتی ہے اور ہر ٹیبل کی گنتی اور <span class="en">checksum</span> ملاتی ہے۔ کوئی فرق ہو تو بتاتی ہے اور ناکام ہوتی ہے۔</li>
    </ol>
</section>

<section data-topic="sql" id="sql">
    <h2>.sql فائل کیسے لوڈ کریں</h2>
    <p><span class="en">MySQL</span>: phpMyAdmin میں <span class="en">Import</span> یا <span class="en">mysql db &lt; file.sql</span>۔ <span class="en">PostgreSQL</span>: <span class="en">psql -d db -f file.sql</span>۔ <span class="en">SQLite</span>: <span class="en">sqlite3 db.sqlite &lt; file.sql</span>۔ ہمیشہ خالی ڈیٹابیس میں لوڈ کریں۔</p>
</section>

<section data-topic="security" id="security">
    <h2>حفاظت اور ریکارڈ</h2>
    <p>فائلیں سرور پر نجی جگہ (<span class="en">storage/app/private/backups</span>) میں رہتی ہیں، عام لنک سے نہیں کھلتیں۔ ہر ایکسپورٹ، ڈاؤن لوڈ اور حذف ایکٹیویٹی لاگ میں لکھا جاتا ہے۔ بیک اپ میں تمام کسٹمر ڈیٹا ہے؛ اسے محفوظ رکھیں اور کام کے بعد حذف کر دیں۔</p>
</section>

<section data-topic="faq" id="faq">
    <h2>عام سوالات</h2>
    <p><b>بڑا ڈیٹابیس؟</b> سرور پر <span class="en">php artisan db:export --format=portable --files</span> چلائیں؛ صفحے کا ٹائم آؤٹ نہیں لگتا۔</p>
    <p><b>چیک سم نہیں ملا؟</b> امپورٹ ٹیبل کا نام بتاتی ہے؛ عام طور پر ہدف ڈیٹابیس پرانی مائیگریشن پر ہے، <span class="en">--migrate</span> کے ساتھ دوبارہ چلائیں۔</p>
</section>

<section data-topic="flow" id="flow"><x-help.flow flow="db-migrate" /></section>
