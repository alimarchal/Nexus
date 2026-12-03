<?php

declare(strict_types=1);

use App\Support\Database\EnumColumn;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The paper form has a Foreign Currency "Term A/c", so products and accounts can now be of class "term".
 */
return new class extends Migration
{
    public function up(): void
    {
        EnumColumn::change('account_products', 'product_class', ['current', 'saving', 'term'], comment: 'Form headings: "Current Products" / "Saving Products" / "Term Products"');
        EnumColumn::change('accounts', 'account_class', ['current', 'saving', 'term'], comment: 'FCY box par Current / Saving / Term ka alag tick');
    }

    public function down(): void
    {
        // Rows of class "term" would break the narrower list: they fall back to "saving".
        DB::table('account_products')->where('product_class', 'term')->update(['product_class' => 'saving']);
        DB::table('accounts')->where('account_class', 'term')->update(['account_class' => 'saving']);

        EnumColumn::change('account_products', 'product_class', ['current', 'saving']);
        EnumColumn::change('accounts', 'account_class', ['current', 'saving']);
    }
};
