<?php

declare(strict_types=1);

use App\Support\Database\UuidKey;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Review referrals and field-level comments on account opening requests.
 *
 *   account_opening_referrals  A request sent for review to another division or a named person (e.g. Operations ->
 *                              Compliance before the core banking hand-off). While one is open the request is on hold:
 *                              no edits, no workflow step, no core banking push. The recipient comments, then returns
 *                              it to the sender or forwards it on (a child referral). The sender may recall it.
 *   account_opening_comments   Observations and objections on single fields (title, CNIC, address ...). Saved as
 *                              drafts while the reviewer works, published together with "Submit comments", resolved
 *                              later with a note.
 *
 * Also records which core banking system (new / old edition) each transmission went to. Works on MySQL / MariaDB,
 * PostgreSQL and SQLite.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('account_opening_cbs_transmissions', 'edition')) {
            Schema::table('account_opening_cbs_transmissions', function (Blueprint $table): void {
                $table->string('edition', 10)->nullable()->after('user_id')->comment('new or old core banking system');
            });
        }

        // A run that stopped half way leaves its tables behind; they are empty (created by this migration), so start clean.
        Schema::dropIfExists('account_opening_comments');
        Schema::dropIfExists('account_opening_referrals');

        Schema::create('account_opening_referrals', function (Blueprint $table): void {
            $table->id();
            UuidKey::foreignTo($table, 'account_opening_request_id', 'account_opening_requests', 'aof_ref_request_fk');
            $table->foreignId('parent_id')->nullable()->constrained('account_opening_referrals', indexName: 'aof_ref_parent_fk')->nullOnDelete()->comment('The referral this one was forwarded from');
            $table->foreignId('from_user_id')->nullable()->constrained('users', indexName: 'aof_ref_from_user_fk')->nullOnDelete();
            $table->foreignId('from_division_id')->nullable()->constrained('divisions', indexName: 'aof_ref_from_division_fk')->nullOnDelete();
            $table->foreignId('to_user_id')->nullable()->constrained('users', indexName: 'aof_ref_to_user_fk')->nullOnDelete()->comment('A named reviewer, or null for anyone in to_division_id');
            $table->foreignId('to_division_id')->nullable()->constrained('divisions', indexName: 'aof_ref_to_division_fk')->nullOnDelete();
            $table->string('stage', 20)->nullable()->comment('Workflow stage when it was sent: checker, region, operations ...');
            $table->string('request_status', 30)->nullable()->comment('Request status when it was sent');
            $table->string('priority', 10)->default('normal')->comment('normal, high, urgent');
            $table->text('purpose')->comment('What the sender asks the reviewer to look at');
            $table->string('status', 20)->default('open')->comment('open, returned, forwarded, recalled');
            $table->text('response')->nullable()->comment('The reviewer\'s closing note');
            $table->foreignId('responded_by')->nullable()->constrained('users', indexName: 'aof_ref_responder_fk')->nullOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamps();

            $table->index(['account_opening_request_id', 'status'], 'aof_ref_request_status');
            $table->index(['to_user_id', 'status'], 'aof_ref_to_user_status');
            $table->index(['to_division_id', 'status'], 'aof_ref_to_division_status');
        });

        Schema::create('account_opening_comments', function (Blueprint $table): void {
            $table->id();
            UuidKey::foreignTo($table, 'account_opening_request_id', 'account_opening_requests', 'aof_cmt_request_fk');
            $table->foreignId('referral_id')->nullable()->constrained('account_opening_referrals', indexName: 'aof_cmt_referral_fk')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users', indexName: 'aof_cmt_user_fk')->nullOnDelete();
            $table->string('field_key', 150)->comment('Field the comment is on, e.g. title_of_account, or "general"');
            $table->string('field_label', 190)->nullable();
            $table->string('section', 150)->nullable();
            $table->string('kind', 20)->default('observation')->comment('observation or objection');
            $table->text('body');
            $table->string('status', 20)->default('draft')->comment('draft (only the author sees it), submitted, resolved');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users', indexName: 'aof_cmt_resolver_fk')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->text('resolution')->nullable();
            $table->timestamps();

            $table->index(['account_opening_request_id', 'status'], 'aof_cmt_request_status');
            $table->index(['account_opening_request_id', 'field_key'], 'aof_cmt_request_field');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_opening_comments');
        Schema::dropIfExists('account_opening_referrals');

        Schema::table('account_opening_cbs_transmissions', function (Blueprint $table): void {
            $table->dropColumn('edition');
        });
    }
};
