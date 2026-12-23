<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * File management module: categories, files, head offices, org-unit columns on users,
 * transfers, archive boxes, and the record categories of the Old Record Unit (ORU).
 *
 * One migration per module. Permissions are created by seed_access_permissions.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->createFileCategoriesTable();
        $this->createFileManagementSystemsTable();
        $this->createHeadOfficesTable();
        $this->addOfficeForeignKeysToUsers();
        $this->createTransfersTable();
        $this->createBoxesTable();
        $this->addBoxForeignKey();
    }

    public function down(): void
    {
        $this->dropBoxForeignKey();
        $this->dropBoxesTable();
        $this->dropTransfersTable();
        $this->dropOfficeForeignKeysFromUsers();
        $this->dropHeadOfficesTable();
        $this->dropFileManagementSystemsTable();
        $this->dropFileCategoriesTable();
    }

    // ------------------------------------------------------------------
    // FileCategories (was 2026_08_28_055120_create_file_categories_table.php)
    // ------------------------------------------------------------------
    /**
     * The 20 official "Categories of Branch Records to Be Stored in the Old Record Unit (ORU)".
     *
     * @var array<string, array{name: string, description: string}>
     */
    private array $categories = [
        'FC-001' => ['name' => 'Account Opening Records', 'description' => 'Account Opening Forms (AOFs), specimen signature cards, KYC/CDD documents, mandates, authorized signatory records and account closure documents.'],
        'FC-002' => ['name' => 'Cash Transaction Records', 'description' => 'Cash payment and receipt vouchers, cash scrolls, teller sheets, daily cash balancing statements and cash difference reports.'],
        'FC-003' => ['name' => 'Cheque and Payment Records', 'description' => 'Paid cheques, debit/credit vouchers, payment instruments, stop-payment instructions and related supporting documents.'],
        'FC-004' => ['name' => 'Clearing Records', 'description' => 'Inward and outward clearing registers, clearing instruments, returned cheques and clearing reconciliation statements.'],
        'FC-005' => ['name' => 'Remittance and Funds Transfer Records', 'description' => 'Domestic and international remittance documents, funds transfer instructions, payment confirmations and supporting vouchers.'],
        'FC-006' => ['name' => 'Deposit Account Records', 'description' => 'Term deposit applications, deposit receipts, maturity instructions, premature encashment records and related correspondence.'],
        'FC-007' => ['name' => 'General Ledger and Accounting Records', 'description' => 'General ledger extracts, subsidiary ledgers, journal vouchers, day books, trial balances and accounting statements.'],
        'FC-008' => ['name' => 'Reconciliation and Suspense Accounts', 'description' => 'Inter-branch reconciliation statements, suspense account records, outstanding entries and adjustment documentation.'],
        'FC-009' => ['name' => 'Advances and Credit Records', 'description' => 'Loan applications, sanction letters, financing agreements, security documents, guarantees, mortgage records, recovery proceedings and settlement documents.'],
        'FC-010' => ['name' => 'Collateral and Securities Records', 'description' => "Original or controlled security documents, title deeds, charge documents and other collateral records, subject to the Bank's secure custody arrangements."],
        'FC-011' => ['name' => 'AML/CFT and Compliance Records', 'description' => 'Customer due diligence records, compliance review documentation and transaction-monitoring records, subject to applicable retention and confidentiality requirements.'],
        'FC-012' => ['name' => 'Audit and Inspection Records', 'description' => 'Internal and external audit reports, SBP inspection observations, audit replies, compliance reports and rectification evidence.'],
        'FC-013' => ['name' => 'Fraud, Investigation and Legal Records', 'description' => 'FIRs, investigation reports, fraud-related correspondence, insurance claims, legal notices, court orders and litigation files.'],
        'FC-014' => ['name' => 'Cheque Book and Security Stationery Records', 'description' => 'Cheque-book issuance registers, stock registers, security stationery records, damaged cheque-book records and destruction certificates.'],
        'FC-015' => ['name' => 'Cash Management Records', 'description' => 'Cash remittance records, cash transfer documents, cash-in-transit records, cash insurance-related documents and cash-limit approvals.'],
        'FC-016' => ['name' => 'Regulatory and Tax Records', 'description' => 'SBP returns, FBR notices and replies, tax-related documents, statutory statements and related correspondence.'],
        'FC-017' => ['name' => 'Branch Administrative Records', 'description' => 'Branch operational correspondence, inspection visit reports, handover/takeover documents, operational approvals and control registers.'],
        'FC-018' => ['name' => 'Customer Complaints and Claims', 'description' => 'Customer complaints, disputed transactions, claim applications, investigation findings and final settlement correspondence.'],
        'FC-019' => ['name' => 'Dormant and Unclaimed Account Records', 'description' => 'Dormant account documentation, unclaimed deposit records, customer tracing correspondence and related regulatory submissions.'],
        'FC-020' => ['name' => 'Fixed Assets and Other Registers', 'description' => "Fixed asset registers, asset disposal records, branch inventory records and other operational registers required under the Bank's policy."],
    ];

    /**
     * Run the migrations.
     */
    private function createFileCategoriesTable(): void
    {
        Schema::create('file_categories', function (Blueprint $table) {
            // Stores the unique UUID identifier for each document category.
            $table->uuid('id')->primary();

            // Stores the unique code used to identify the document category.
            $table->string('category_code', 20)->unique();

            // Stores the display name of the document category.
            $table->string('category_name', 100);
            $table->text('description')->nullable();
            // Indicates whether the document category is currently active.
            $table->enum('is_active', ['0', '1'])->default('1');

            // Adds audit tracking columns such as created_by/updated_by to record who created or updated the category.
            $table->userTracking();

            // Adds a deleted_at column so records can be soft-deleted without being permanently removed from the database.
            $table->softDeletes();

            // Adds created_at and updated_at timestamps for record lifecycle tracking.
            $table->timestamps();
        });

        $this->seedDefaultCategories();
    }

    /**
     * Reverse the migrations.
     */
    private function dropFileCategoriesTable(): void
    {
        Schema::dropIfExists('file_categories');
    }

    /**
     * Seed the common bank FMS document categories so the module works out
     * of the box on both `migrate` and `migrate:fresh --seed`.
     */
    private function seedDefaultCategories(): void
    {
        foreach ($this->categories as $code => $category) {
            DB::table('file_categories')->updateOrInsert(
                ['category_code' => $code],
                [
                    'id' => (string) Str::uuid(),
                    'category_name' => $category['name'],
                    'description' => $category['description'],
                    'is_active' => '1',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }

    // ------------------------------------------------------------------
    // FileManagementSystems (was 2026_08_28_055121_create_file_management_systems_table.php)
    // ------------------------------------------------------------------
    private function createFileManagementSystemsTable(): void
    {
        Schema::create('file_management_systems', function (Blueprint $table) {
            // Stores the unique UUID identifier for each document record.
            $table->uuid('id')->primary();

            // digital_id      VARCHAR(40)  NOT NULL UNIQUE,     -- e.g. BR014-20260827-CASH-000123
            $table->string('digital_id', 40)->unique();

            // Manually assigned file number for the user's own convenience (e.g. HRMS/12/ABC), independent of the auto-generated digital_id.
            $table->string('file_no', 60)->nullable()->index();

            // document_categories foreign id
            $table->foreignUuid('file_category_id')
                ->constrained('file_categories')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            // Polymorphic org-unit scope: branch, region, division, or head-office.
            // Creates fileable_type + fileable_id (bigint, matches your org tables' auto-increment ids).
            $table->morphs('fileable');

            // The date of the underlying work/record being scanned (not the upload date).
            $table->date('document_date');

            // Optional human-readable title/description of the document.
            $table->string('title')->nullable();
            // Maker-checker: who submitted / approved / rejected the record, and the approval lock.
            $table->string('status', 20)->default('draft')->index()->comment('draft, submitted, approved, rejected');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('locked_at')->nullable()->comment('Set when approved: nobody can edit until a super admin unlocks it');
            $table->foreignId('unlocked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('unlocked_at')->nullable();
            $table->text('unlock_reason')->nullable();
            // Adds audit tracking columns such as created_by/updated_by to record who created or updated the record.
            $table->userTracking();

            // The user currently holding/responsible for this physical/scanned file.
            $table->foreignId('current_custodian_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            // Archiving into a box. The box_id foreign key is added after boxes is created.
            $table->foreignUuid('box_id')->nullable();
            $table->boolean('is_archived')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->integer('position_in_box')->nullable();
            // Adds a deleted_at column so records can be soft-deleted without being permanently removed from the database.
            $table->softDeletes();

            // Adds created_at and updated_at timestamps for record lifecycle tracking.
            $table->timestamps();

            // Note: morphs() already creates an index on (fileable_type, fileable_id).
            // Add document_date to that composite for the date-range queries you'll run often.
            $table->index(['fileable_type', 'fileable_id', 'document_date'], 'idx_fileable_date');
        });

    }

    private function dropFileManagementSystemsTable(): void
    {
        Schema::dropIfExists('file_management_systems');
    }

    // ------------------------------------------------------------------
    // HeadOffices (was 2026_08_28_092853_create_head_offices_table.php)
    // ------------------------------------------------------------------
    /**
     * Run the migrations.
     */
    private function createHeadOfficesTable(): void
    {
        Schema::create('head_offices', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    private function dropHeadOfficesTable(): void
    {
        Schema::dropIfExists('head_offices');
    }

    // ------------------------------------------------------------------
    // User office foreign keys (the columns are part of the users table)
    // ------------------------------------------------------------------

    private function addOfficeForeignKeysToUsers(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreign('division_id')->references('id')->on('divisions')->nullOnDelete();
            $table->foreign('head_office_id')->references('id')->on('head_offices')->nullOnDelete();
        });
    }

    private function dropOfficeForeignKeysFromUsers(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['division_id']);
            $table->dropForeign(['head_office_id']);
        });
    }

    // ------------------------------------------------------------------
    // Transfers (was 2026_08_28_123441_create_file_management_transfers_table.php)
    // ------------------------------------------------------------------
    /**
     * Run the migrations.
     */
    private function createTransfersTable(): void
    {
        Schema::create('file_management_transfers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('file_management_system_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->string('source_fileable_type');
            $table->unsignedBigInteger('source_fileable_id');
            $table->string('destination_fileable_type');
            $table->unsignedBigInteger('destination_fileable_id');
            $table->foreignId('recipient_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->string('status')->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_note')->nullable();
            $table->timestamps();

            $table->index(['file_management_system_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    private function dropTransfersTable(): void
    {
        Schema::dropIfExists('file_management_transfers');
    }

    // ------------------------------------------------------------------
    // Boxes (was 2026_08_31_104457_create_boxes_table.php)
    // ------------------------------------------------------------------
    /**
     * Run the migrations.
     */
    private function createBoxesTable(): void
    {
        Schema::create('boxes', function (Blueprint $table) {
            // UUID primary key for consistency with file_management_systems
            $table->uuid('id')->primary();

            // Auto-generated box number: BOX-2026-001
            $table->string('box_number')->unique();

            // Polymorphic relation to Branch, Region, Division, HeadOffice
            $table->morphs('boxable');

            // Status: open (accepting files), closed (full/sealed), archived
            $table->enum('status', ['open', 'closed', 'full'])->default('open');

            // Physical storage location (e.g., "Vault-A-Shelf-2")
            $table->string('location')->nullable();

            // Current file count in this box
            $table->integer('file_count')->default(0);

            // Maximum capacity of this box
            $table->integer('capacity')->default(100);

            // When this box was sealed/closed
            $table->timestamp('archived_date')->nullable();

            // Who created this box
            $table->foreignId('created_by')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->timestamps();

            // Indexes for common queries
            $table->index(['boxable_type', 'boxable_id'], 'idx_boxable');
            $table->index('status', 'idx_box_status');
            $table->index('box_number', 'idx_box_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    private function dropBoxesTable(): void
    {
        Schema::dropIfExists('boxes');
    }

    // ------------------------------------------------------------------
    // Archiving
    // ------------------------------------------------------------------

    private function addBoxForeignKey(): void
    {
        Schema::table('file_management_systems', function (Blueprint $table) {
            $table->foreign('box_id')->references('id')->on('boxes')->nullOnDelete();
        });
    }

    private function dropBoxForeignKey(): void
    {
        Schema::table('file_management_systems', function (Blueprint $table) {
            $table->dropForeign(['box_id']);
        });
    }
};
