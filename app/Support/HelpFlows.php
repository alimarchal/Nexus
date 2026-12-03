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
                ['میکر', 'برانچ میں فارم شروع کرتا ہے اور چھ مرحلے بھرتا ہے', 'New account opening'],
                ['جمع', 'سب مرحلے مکمل ہوں تو جمع؛ اب میکر کے لیے لاک', 'Submit to Checker'],
                ['برانچ چیکر', 'اصل کاغذات سے ملا کر تصدیق، یا وجہ لکھ کر واپس', 'Verify / Return'],
                ['ریجنل آفس', 'اپنی برانچوں کے تصدیق شدہ فارم منظور یا واپس', 'Regional approval'],
                ['منظور اور لاک', 'کسٹمر اور اکاؤنٹ فعال؛ اب کوئی تبدیلی نہیں', 'Approved'],
                ['کور بینکنگ', 'پورا ریکارڈ اور فائلیں کور بینکنگ کو', 'Send to core banking'],
            ]],
            'aof-old' => ['title' => 'پرانے فارم کا فلو', 'steps' => [
                ['میکر', 'پرانا فارم شروع، کاغذ جیسا فارم بھرتا ہے', 'Old account opening'],
                ['سکین', 'دستخط شدہ صفحات اور تصویریں لگاتا ہے', 'Uploads'],
                ['جمع', 'جمع کرانے پر میکر کے لیے لاک', 'Submit to Checker'],
                ['برانچ چیکر', 'تصدیق یا واپسی', 'Verify / Return'],
                ['ریجنل آفس', 'منظوری یا واپسی', 'Regional approval'],
                ['ریکارڈ', 'منظوری پر کسٹمر (CIF) اور اکاؤنٹ خود بن جاتے ہیں', 'Approved'],
            ]],
            'aof-return' => ['title' => 'واپسی کا فلو', 'steps' => [
                ['واپس', 'چیکر یا ریجن وجہ لکھ کر واپس کرتا ہے', 'Returned'],
                ['میکر', 'وجہ پڑھ کر درستگی کرتا ہے؛ فارم پھر کھل جاتا ہے', 'Edit'],
                ['دوبارہ جمع', 'پھر سے برانچ چیکر کے پاس', 'Submit'],
                ['دوبارہ تصدیق', 'ریجن سے واپسی ہو تب بھی پہلے چیکر', 'Verify'],
            ]],
            'aof-core-banking' => ['title' => 'کور بینکنگ کا فلو', 'steps' => [
                ['منظور اور لاک', 'صرف منظور شدہ فارم جاتا ہے', 'Approved'],
                ['بھیجیں', 'ہیڈ آفس بٹن دبائے یا سسٹم خود بھیجے', 'Send to core banking'],
                ['جواب', 'قبول ہو تو ریفرنس نمبر محفوظ', 'Accepted'],
                ['ناکام', 'غلطی ریکارڈ ہوتی ہے؛ دوبارہ بھیج سکتے ہیں', 'Send again'],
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
