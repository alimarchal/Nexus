<?php

declare(strict_types=1);

use App\Support\Database\UuidKey;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every file a checklist document has had (issue #342). customer_documents keeps the latest one; replacing it adds a
 * version here, so what an approver looked at earlier can still be opened. Files already on record become the first
 * version, with no user or time because neither was recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_document_versions', function (Blueprint $table): void {
            $table->id();
            UuidKey::foreignTo($table, 'customer_document_id', 'customer_documents', 'customer_doc_version_doc_fk');
            $table->string('file_path', 255);
            $table->string('file_name', 255)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users', indexName: 'customer_doc_version_user_fk')->nullOnDelete();
            $table->timestamp('uploaded_at')->nullable();
        });

        DB::table('customer_documents')->whereNotNull('file_path')->where('file_path', '!=', '')
            ->select(['id', 'file_path', 'file_name'])
            ->chunkById(500, function ($documents): void {
                DB::table('customer_document_versions')->insert($documents->map(fn (object $document): array => [
                    'customer_document_id' => $document->id,
                    'file_path' => $document->file_path,
                    'file_name' => $document->file_name,
                ])->all());
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_document_versions');
    }
};
