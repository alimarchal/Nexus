<?php

namespace App\Support;

use App\Models\User;

/**
 * The Urdu help guides: one per module, each a list of topics. The same topics fill the per-screen Help window
 * (opened on the topic that fits the screen) and the full guide page with screenshots (/guides/{guide}).
 * Topic text lives in resources/views/help/topics/{guide}.blade.php; screenshots in public/help-guides/{guide}/.
 */
class HelpGuides
{
    /**
     * @return array<string, array{title: string, subtitle: string, permission: string, topics: array<string, string>}>
     */
    public static function all(): array
    {
        return [
            'account-opening-workflow' => [
                'title' => 'Account opening: workflow & roles',
                'subtitle' => 'میکر، چیکر، آپریشنز ڈیسک، کمپلائنس، ڈیسک مینیجر اور کور بینکنگ: پورا راستہ',
                'permission' => 'view account openings',
                'topics' => [
                    'what' => 'یہ کیا ہے؟',
                    'route' => 'پورا راستہ (مرحلے)',
                    'accounts' => 'لاگ اِن اکاؤنٹس',
                    'maker' => 'برانچ میکر',
                    'checker' => 'برانچ چیکر',
                    'desk' => 'آپریشنز ڈیسک (ریجن)',
                    'risk' => 'رسک کیٹیگری',
                    'compliance' => 'کمپلائنس',
                    'manager' => 'ڈیسک مینیجر',
                    'observations' => 'مشاہدات: نیچے اور واپس اوپر',
                    'inbox' => 'My work: ہر صارف کا کام',
                    'board' => 'ڈیسک بورڈ اور ڈیسک کے ممبر',
                    'forward' => 'کسی کو رائے کے لیے بھیجنا',
                    'audit' => 'ٹائم لائن اور پرنٹ آڈٹ',
                    'editor' => 'راستہ بدلنا (Workflow editor)',
                    'designations' => 'عہدے',
                    'permissions' => 'اجازتیں',
                    'faq' => 'عام سوالات',
                    'flow' => 'پورا فلو',
                ],
            ],
            'account-opening-new' => [
                'title' => 'Account opening: new form',
                'subtitle' => 'نیا (ڈیجیٹل) اکاؤنٹ اوپننگ فارم: مرحلہ وار',
                'permission' => 'view account openings',
                'topics' => [
                    'what' => 'یہ کیا ہے؟',
                    'roles' => 'کون کیا کرتا ہے (میکر، چیکر، ڈیسک)',
                    'start' => 'نیا فارم کیسے شروع کریں',
                    'steps' => 'فارم کے چھ مرحلے',
                    'submit' => 'جمع کرانا اور لاک',
                    'verify' => 'برانچ چیکر: تصدیق یا واپسی',
                    'region' => 'آپریشنز ڈیسک سے کور بینکنگ تک',
                    'returned' => 'واپس آیا فارم کیسے درست کریں',
                    'locked' => 'لاک اور ان لاک',
                    'timeline' => 'ٹائم لائن: کس نے کیا کیا',
                    'print' => 'پرنٹ اور پرنٹ کا ریکارڈ',
                    'list' => 'فہرست، قطاریں اور فلٹر',
                    'analytics' => 'ڈیش بورڈ اور تجزیہ',
                    'core-banking' => 'کور بینکنگ کو بھیجنا',
                    'referral' => 'رائے کے لیے بھیجنا اور تبصرے',
                    'faq' => 'عام سوالات',
                    'flow' => 'پورا فلو',
                ],
            ],
            'account-opening-old' => [
                'title' => 'Account opening: old form',
                'subtitle' => 'پرانا (چھپا ہوا) اکاؤنٹ اوپننگ فارم: مرحلہ وار',
                'permission' => 'view account openings',
                'topics' => [
                    'what' => 'یہ کیا ہے؟',
                    'roles' => 'کون کیا کرتا ہے',
                    'start' => 'پرانا فارم کیسے شروع کریں',
                    'fill' => 'فارم بھرنا (کاغذ جیسا)',
                    'uploads' => 'سکین صفحات اور تصویریں لگانا',
                    'submit' => 'جمع کرانا اور لاک',
                    'verify' => 'برانچ چیکر: تصدیق یا واپسی',
                    'region' => 'آپریشنز ڈیسک سے کور بینکنگ تک',
                    'returned' => 'واپس آیا فارم کیسے درست کریں',
                    'records' => 'منظوری پر کسٹمر اور اکاؤنٹ کا ریکارڈ',
                    'timeline' => 'ٹائم لائن اور پرنٹ کا ریکارڈ',
                    'analytics' => 'پرانے فارم کا ڈیش بورڈ',
                    'core-banking' => 'کور بینکنگ کو بھیجنا',
                    'referral' => 'رائے کے لیے بھیجنا اور تبصرے',
                    'faq' => 'عام سوالات',
                    'flow' => 'پورا فلو',
                ],
            ],
            'file-management' => [
                'title' => 'File management',
                'subtitle' => 'فائل مینجمنٹ: ریکارڈ، سکین، منظوری، منتقلی اور آرکائیو',
                'permission' => 'view file management systems',
                'topics' => [
                    'what' => 'یہ کیا ہے؟',
                    'create' => 'نیا فائل ریکارڈ بنانا',
                    'pages' => 'سکین صفحات لگانا اور دیکھنا',
                    'approval' => 'میکر چیکر: جمع، منظوری، واپسی',
                    'locked' => 'لاک اور ان لاک',
                    'transfer' => 'دوسرے دفتر کو منتقلی',
                    'archive' => 'باکس میں آرکائیو',
                    'search' => 'تلاش، فلٹر اور ایکسپورٹ',
                    'history' => 'ہسٹری: کس نے دیکھا، کس نے بدلا',
                    'faq' => 'عام سوالات',
                    'flow' => 'پورا فلو',
                ],
            ],
            'core-banking' => [
                'title' => 'Core banking & operations desk',
                'subtitle' => 'کور بینکنگ: سیٹنگز، دو سسٹم، سینڈ باکس، ٹوکن اور آپریشنز ڈیسک',
                'permission' => 'manage account opening desk',
                'topics' => [
                    'overview' => 'یہ کیا ہے؟',
                    'desk' => 'ڈیسک بورڈ: کور بینکنگ پر رکے کیس',
                    'general' => 'عام سیٹنگز (ماسٹر سوئچ)',
                    'attachments' => 'فائلیں اور ان کا سائز',
                    'editions' => 'نیا اور پرانا سسٹم الگ الگ',
                    'endpoint' => 'اینڈ پوائنٹ (URL)',
                    'token' => 'ٹوکن (خفیہ)',
                    'timeout' => 'ٹائم آؤٹ',
                    'test' => 'کنکشن ٹیسٹ',
                    'sandbox' => 'سینڈ باکس (آزمائش)',
                    'pull-api' => 'پُل API اور ٹوکن جاری کرنا',
                    'log' => 'ریکارڈ: ہر بھیجنے کا لاگ',
                    'faq' => 'عام سوالات',
                    'flow' => 'پورا فلو',
                ],
            ],
            'account-opening-review' => [
                'title' => 'Account opening: referrals & comments',
                'subtitle' => 'فارم کو کسی ڈویژن یا شخص کو رائے کے لیے بھیجنا، خانہ وار تبصرے اور اعتراضات',
                'permission' => 'view account openings',
                'topics' => [
                    'what' => 'یہ کیا ہے؟',
                    'refer' => 'ریفر کرنا (رائے کے لیے بھیجنا)',
                    'hold' => 'ہولڈ: ریفرل کے دوران کیا رکتا ہے',
                    'comment' => 'خانہ وار تبصرہ: مشاہدہ یا اعتراض',
                    'drafts' => 'ڈرافٹ اور جمع کرانا',
                    'return' => 'واپس یا آگے بھیجنا',
                    'recall' => 'واپس لینا (ری کال)',
                    'resolve' => 'اعتراض حل کرنا',
                    'inbox' => 'ریویو ان باکس',
                    'permissions' => 'اجازتیں: کون کیا کر سکتا ہے',
                    'flow' => 'پورا فلو',
                ],
            ],
            'database-export' => [
                'title' => 'Database export & migrate',
                'subtitle' => 'ڈیٹابیس کا بیک اپ، phpMyAdmin جیسی .sql فائل اور دوسرے انجن میں منتقلی',
                'permission' => 'export database backups',
                'topics' => [
                    'overview' => 'یہ کیا ہے؟',
                    'formats' => 'کون سا فارمیٹ',
                    'files' => 'اپ لوڈ فائلیں ساتھ',
                    'migrate' => 'دوسرے ڈیٹابیس میں منتقلی',
                    'sql' => '.sql فائل کیسے لوڈ کریں',
                    'security' => 'حفاظت اور ریکارڈ',
                    'faq' => 'عام سوالات',
                    'flow' => 'پورا فلو',
                ],
            ],
        ];
    }

    /**
     * @return array{title: string, subtitle: string, permission: string, topics: array<string, string>}|null
     */
    public static function get(string $guide): ?array
    {
        return self::all()[$guide] ?? null;
    }

    /**
     * Guides this user may open.
     *
     * @return array<string, array{title: string, subtitle: string, permission: string, topics: array<string, string>}>
     */
    public static function visibleTo(?User $user): array
    {
        return array_filter(self::all(), fn (array $guide) => $user && ($user->is_super_admin === 'Yes' || $user->can($guide['permission'])));
    }

    /** Screenshot of a guide (public/help-guides/{guide}/{name}.png; not in a public folder named like a route, which the web server would serve instead of the page), or null when it has not been taken yet. */
    public static function screenshot(string $guide, string $name): ?string
    {
        return is_file(public_path("help-guides/{$guide}/{$name}.png")) ? asset("help-guides/{$guide}/{$name}.png") : null;
    }
}
