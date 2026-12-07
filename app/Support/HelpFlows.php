<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * The step-by-step flows drawn at the end of each Help window and in the full guides. Each step is
 * [Urdu title, Urdu note, English screen word or null]. Written once here so every window and guide tells the
 * same story.
 */
class HelpFlows
{
    /**
     * @return array<string, array{title: string, steps: array<int, array{0: string, 1: string, 2: ?string}>}>
     */
    public static function all(): array
    {
        return [
            'aof-new' => ['title' => 'نئے فارم کا فلو', 'steps' => [
                ['اِن پُٹر', 'اپنی برانچ میں فارم شروع کرتا ہے اور چھ مرحلے بھرتا ہے', 'New account opening'],
                ['جمع اور لاک', 'سب مرحلے مکمل ہوں تو جمع؛ اب اِن پُٹر کے لیے لاک', 'Submit to branch checker'],
                ['برانچ چیکر', 'منظور کر کے ڈیسک کو، یا وجہ لکھ کر واپس یا رد', 'Approve / Return / Decline'],
                ['ریجنل آفیسر', 'ریجن کی مشترکہ قطار سے افسر کیس اٹھاتا ہے، رسک کیٹیگری لگاتا ہے', 'Pick, Risk category'],
                ['کمپلائنس (اگر بھیجا)', 'صرف افسر یا مینیجر کے بھیجنے پر؛ جواب واپس افسر کو', 'Send to Compliance'],
                ['آپریشنز مینیجر', 'تصدیق کر کے کور بینکنگ کو بھیجتا ہے', 'Confirm and push to core banking'],
                ['مکمل', 'کور بینکنگ قبول کرے تو کیس مکمل اور اکاؤنٹ فعال', 'Completed'],
            ]],
            'aof-old' => ['title' => 'پرانے فارم کا فلو', 'steps' => [
                ['اِن پُٹر', 'پرانا فارم شروع، کاغذ جیسا فارم بھرتا ہے', 'Old account opening'],
                ['سکین', 'دستخط شدہ صفحات اور تصویریں لگاتا ہے', 'Uploads'],
                ['جمع اور لاک', 'جمع کرانے پر اِن پُٹر کے لیے لاک', 'Submit to branch checker'],
                ['برانچ چیکر', 'منظور، واپس یا رد', 'Approve / Return / Decline'],
                ['ریجنل آفیسر', 'ریجنل آفیسر کیس اٹھا کر جانچتا ہے؛ ضرورت ہو تو کمپلائنس', 'Regional Officer'],
                ['آپریشنز مینیجر', 'تصدیق؛ اب کسٹمر (CIF) اور اکاؤنٹ کا ریکارڈ بنتا ہے', 'Confirm and push to core banking'],
                ['مکمل', 'پرانے کور بینکنگ نے قبول کیا', 'Completed'],
            ]],
            'aof-return' => ['title' => 'واپسی کا فلو', 'steps' => [
                ['واپس', 'برانچ چیکر وجہ لکھ کر اِن پُٹر کو واپس کرتا ہے', 'Return to inputter'],
                ['اِن پُٹر', 'وجہ پڑھ کر درستگی کرتا ہے؛ فارم پھر کھل جاتا ہے', 'Edit'],
                ['دوبارہ جمع', 'پھر سے برانچ چیکر کے پاس', 'Submit to branch checker'],
                ['آگے', 'چیکر کی منظوری کے بعد پھر ریجنل آفیسر', 'Approve'],
            ]],
            'aof-observation' => ['title' => 'مشاہدات (آبزرویشن) کا فلو', 'steps' => [
                ['ڈیسک', 'افسر کسی خانے پر مشاہدہ لکھتا ہے (یا پورے فارم پر)', 'Raise an observation'],
                ['برانچ کو', 'سب مشاہدات ایک ساتھ برانچ چیکر کو', 'Send observations to branch'],
                ['برانچ چیکر', 'ہر مشاہدے کا جواب اور فائل؛ یا ڈیٹا بدلنے کو اِن پُٹر کو', 'Reply / Send to inputter'],
                ['اِن پُٹر (اگر بھیجا)', 'خانہ درست کر کے دوبارہ چیکر کو', 'Resubmit to branch checker'],
                ['اوپر واپس', 'سب جواب ہو جائیں تو ڈیسک کو', 'Send answers to the Regional Officer'],
                ['بند', 'افسر جواب دیکھ کر مشاہدہ بند یا دوبارہ کھولتا ہے', 'Close / Reopen'],
            ]],
            'aof-core-banking' => ['title' => 'کور بینکنگ کا فلو', 'steps' => [
                ['آپریشنز مینیجر', 'صرف آپریشنز مینیجر کی تصدیق کے بعد فارم جاتا ہے', 'Confirm and push to core banking'],
                ['بھیجیں', 'نیا فارم نئے، پرانا فارم پرانے کور بینکنگ کو', 'Core banking'],
                ['جواب', 'قبول ہو تو ریفرنس نمبر محفوظ اور کیس مکمل', 'Completed'],
                ['ناکام', 'غلطی ریکارڈ ہوتی ہے؛ ڈیسک بورڈ سے دوبارہ بھیج سکتے ہیں', 'Retry core banking'],
                ['مستقل انکار', 'آپریشنز مینیجر وجہ لکھ کر کیس رد کر سکتا ہے (صرف ناکام بھیجنے کے بعد)', 'Decline'],
            ]],
            'aof-operations' => ['title' => 'ریجنل آفیسر کا فلو', 'steps' => [
                ['قطار', 'برانچ چیکر کی منظوری کے بعد کیس ریجن کی مشترکہ قطار میں', 'My work: Queue'],
                ['اٹھائیں', 'ریجن کا کوئی بھی ریجنل آفیسر کیس اٹھاتا ہے؛ اب اسی کا', 'Pick'],
                ['جانچ', 'رسک کیٹیگری، مشاہدات، ضرورت ہو تو کمپلائنس', 'Risk category'],
                ['آگے', 'سب ٹھیک ہو تو آپریشنز مینیجر کو', 'Approve and send to Operations Manager'],
                ['مینیجر', 'سب کچھ دیکھتا، کیس دوسرے افسر کو دے سکتا، کور بینکنگ کو بھیجتا ہے', 'Desk board'],
            ]],
            'aof-review' => ['title' => 'ریفرل اور تبصروں کا فلو', 'steps' => [
                ['ریفر', 'بھیجنے والا ڈویژن یا شخص، مقصد، ترجیح اور تاریخ چنتا ہے', 'Refer for comments'],
                ['ہولڈ', 'کھلے ریفرل تک فارم نہ بدل سکتا ہے نہ آگے بڑھ سکتا ہے', 'On hold'],
                ['تبصرے', 'وصول کنندہ ہر خانے کے آئیکن سے مشاہدہ یا اعتراض لکھتا ہے (ڈرافٹ)', 'Comment'],
                ['جمع', 'ڈرافٹ تبصرے ایک ساتھ جمع؛ سب کو نظر آتے ہیں', 'Submit comments'],
                ['واپس یا آگے', 'بھیجنے والے کو واپس، یا کسی اور ڈویژن کو آگے', 'Return / Forward'],
                ['حل', 'بھیجنے والا ہر اعتراض کو حل لکھ کر بند کرتا ہے', 'Resolve'],
            ]],
            'db-migrate' => ['title' => 'ڈیٹابیس منتقلی کا فلو', 'steps' => [
                ['ایکسپورٹ', 'سیٹنگز میں Portable (.zip) ایکسپورٹ بنائیں', 'Create export'],
                ['ڈاؤن لوڈ', 'فائل ڈاؤن لوڈ کر کے نئے سرور پر رکھیں', 'Download'],
                ['نیا ڈیٹابیس', '.env میں نیا خالی ڈیٹابیس سیٹ کریں', 'DB_CONNECTION'],
                ['امپورٹ', 'db:import-portable چلائیں', 'db:import-portable --migrate --files'],
                ['تصدیق', 'ہر ٹیبل کی گنتی اور checksum ملائی جاتی ہے', 'Verified'],
            ]],
            'fms' => ['title' => 'فائل مینجمنٹ کا فلو', 'steps' => [
                ['ریکارڈ', 'فائل کی تفصیل لکھیں', 'New file'],
                ['سکین', 'صفحات لگائیں', 'Pages'],
                ['جمع', 'میکر چیکر کو بھیجتا ہے', 'Submit'],
                ['منظوری', 'دوسرا شخص منظور یا وجہ لکھ کر واپس', 'Approve / Reject'],
                ['لاک', 'منظور ریکارڈ میں تبدیلی نہیں', 'Locked'],
                ['منتقلی یا آرکائیو', 'دوسرے دفتر کو یا باکس میں', 'Transfer / Archive'],
            ]],
        ];
    }

    /**
     * Urdu text with English words, codes and numbers in it, ready for an RTL page: each Latin or numeric run is
     * isolated as left-to-right, so "CIF (Old)" or "0.5%" never come out reversed. Everything else is escaped.
     */
    public static function bidi(string $text): HtmlString
    {
        $parts = preg_split('/([A-Za-z0-9](?:[A-Za-z0-9 .,%&\/+\-]*[A-Za-z0-9%])?(?:\s?\([A-Za-z0-9 .%\/]+\))?)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $html = '';

        foreach ($parts as $index => $part) {
            $html .= $index % 2 === 1 ? '<bdi class="lt" dir="ltr">'.e($part).'</bdi>' : e($part);
        }

        return new HtmlString($html);
    }

    /**
     * @return array{title: string, steps: array<int, array{0: string, 1: string, 2: ?string}>}|null
     */
    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }
}
