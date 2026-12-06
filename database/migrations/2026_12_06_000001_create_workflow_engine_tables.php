<?php

use App\Support\Database\EnumColumn;
use App\Support\Database\WorkflowAuditTriggers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The configurable workflow engine: definitions with versions of stages and transitions, running instances with
 * their events (append-only audit trail with a snapshot of who the actor was at that moment), field observations,
 * desk queues, risk categories, designations and the user profile change log.
 *
 * Works on MySQL / MariaDB, PostgreSQL and SQLite. On MySQL / MariaDB and PostgreSQL two triggers refuse any UPDATE
 * or DELETE on workflow_events; SQLite relies on the model guard.
 */
return new class extends Migration
{
    /** The account opening statuses: the workflow stage mirrored on the request. */
    private const STATUSES = ['draft', 'submitted', 'under_review', 'approved', 'rejected', 'declined'];

    private const OLD_STATUSES = ['draft', 'submitted', 'under_review', 'verified', 'regional_review', 'approved', 'rejected'];

    public function up(): void
    {
        Schema::create('designations', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('risk_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->unsignedSmallInteger('level')->default(1)->comment('Order: higher is riskier');
            $table->boolean('requires_compliance')->default(false)->comment('Suggestion only: the desk decides whether to send it to Compliance');
            $table->boolean('is_active')->default(true);
            $table->string('note', 500)->nullable()->comment('e.g. the SBP circular it follows');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('designation_id')->nullable()->after('division_id')->constrained('designations', indexName: 'users_designation_fk')->nullOnDelete();
            $table->string('seed_key', 80)->nullable()->unique('users_seed_key_unique')->after('designation_id')->comment('Stable key of a user created by a migration');
        });

        Schema::create('user_profile_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users', indexName: 'upc_user_fk')->cascadeOnDelete();
            $table->string('field', 40);
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->foreignId('changed_by_id')->nullable()->constrained('users', indexName: 'upc_changed_by_fk')->nullOnDelete();
            $table->string('changed_by_name')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'created_at'], 'upc_user_time');
        });

        Schema::create('workflow_definitions', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('subject_type', 120)->comment('Morph class of the subject, e.g. the account opening request');
            $table->string('name', 150);
            $table->unsignedBigInteger('active_version_id')->nullable();
            $table->timestamps();
        });

        Schema::create('workflow_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('definition_id')->constrained('workflow_definitions', indexName: 'wf_versions_definition_fk')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('status', 20)->default('draft')->comment('draft, published, retired');
            $table->text('change_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users', indexName: 'wf_versions_created_by_fk')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users', indexName: 'wf_versions_published_by_fk')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['definition_id', 'number'], 'wf_versions_number_unique');
        });

        Schema::create('workflow_stages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('version_id')->constrained('workflow_versions', indexName: 'wf_stages_version_fk')->cascadeOnDelete();
            $table->string('key', 60);
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->string('kind', 20)->default('work')->comment('start, work, system, terminal');
            $table->string('actor_permission', 150)->nullable();
            $table->string('scope', 60)->default('all')->comment('own_branch, region_desk, queue:<key>, all, system');
            $table->string('queue_mode', 20)->default('shared')->comment('creator, shared, shared_pick');
            $table->boolean('form_editable')->default(false);
            $table->string('terminal_outcome', 20)->nullable()->comment('completed or declined');
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['version_id', 'key'], 'wf_stages_key_unique');
        });

        Schema::create('workflow_transitions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('version_id')->constrained('workflow_versions', indexName: 'wf_transitions_version_fk')->cascadeOnDelete();
            $table->foreignId('from_stage_id')->constrained('workflow_stages', indexName: 'wf_transitions_from_fk')->cascadeOnDelete();
            $table->foreignId('to_stage_id')->constrained('workflow_stages', indexName: 'wf_transitions_to_fk')->cascadeOnDelete();
            $table->string('action', 40);
            $table->string('label', 120);
            $table->boolean('requires_reason')->default(false);
            $table->string('requires_observations', 20)->default('none')->comment('none, has_open, none_open, all_closed');
            $table->json('requires_fields')->nullable();
            $table->json('condition')->nullable();
            $table->unsignedInteger('priority')->default(100);
            $table->json('exclude_actors')->nullable()->comment('List of "stage_key:action": whoever did that earlier cannot do this');
            $table->string('style', 20)->default('primary')->comment('primary, secondary, danger');
            $table->timestamps();

            $table->index(['from_stage_id', 'action'], 'wf_transitions_from_action');
        });

        Schema::create('workflow_queue_members', function (Blueprint $table): void {
            $table->id();
            $table->string('queue_key', 60)->comment('desk:region:<id>, desk:compliance ...');
            $table->foreignId('user_id')->constrained('users', indexName: 'wf_queue_members_user_fk')->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->foreignId('added_by')->nullable()->constrained('users', indexName: 'wf_queue_members_added_by_fk')->nullOnDelete();
            $table->timestamps();

            $table->unique(['queue_key', 'user_id'], 'wf_queue_members_unique');
        });

        Schema::create('workflow_instances', function (Blueprint $table): void {
            $table->id();
            $table->string('subject_type', 120);
            $table->string('subject_id', 64);
            $table->foreignId('definition_id')->constrained('workflow_definitions', indexName: 'wf_instances_definition_fk');
            $table->foreignId('version_id')->constrained('workflow_versions', indexName: 'wf_instances_version_fk');
            $table->foreignId('current_stage_id')->constrained('workflow_stages', indexName: 'wf_instances_stage_fk');
            $table->string('status', 20)->default('active')->comment('active, completed, declined');
            $table->foreignId('assigned_user_id')->nullable()->constrained('users', indexName: 'wf_instances_assignee_fk')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->string('queue_key', 60)->nullable();
            $table->json('flags')->nullable();
            $table->timestamp('stage_entered_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->unique(['subject_type', 'subject_id'], 'wf_instances_subject_unique');
            $table->index(['current_stage_id', 'status'], 'wf_instances_stage_status');
            $table->index(['assigned_user_id', 'status'], 'wf_instances_assignee_status');
        });

        Schema::create('workflow_participants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('instance_id')->constrained('workflow_instances', indexName: 'wf_participants_instance_fk')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users', indexName: 'wf_participants_user_fk')->cascadeOnDelete();
            $table->string('reason', 30)->comment('acted, assigned, reassigned_away, observed, referred');
            $table->timestamp('first_involved_at')->nullable();
            $table->timestamps();

            $table->unique(['instance_id', 'user_id'], 'wf_participants_unique');
        });

        Schema::create('workflow_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('instance_id')->nullable()->constrained('workflow_instances', indexName: 'wf_events_instance_fk')->cascadeOnDelete();
            $table->unsignedBigInteger('version_id')->nullable();
            $table->string('event', 40);
            $table->unsignedBigInteger('transition_id')->nullable();
            $table->string('action', 40)->nullable();
            $table->string('from_stage_key', 60)->nullable();
            $table->string('to_stage_key', 60)->nullable();
            $table->string('step', 60)->nullable();
            $table->text('reason')->nullable();
            $table->text('note')->nullable();
            $table->json('changes')->nullable();
            $table->json('payload')->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users', indexName: 'wf_events_actor_fk')->nullOnDelete();
            $table->string('actor_name')->nullable();
            $table->string('actor_email')->nullable();
            $table->string('actor_designation', 120)->nullable();
            $table->unsignedBigInteger('actor_branch_id')->nullable();
            $table->string('actor_branch_code', 20)->nullable();
            $table->string('actor_branch_name')->nullable();
            $table->unsignedBigInteger('actor_region_id')->nullable();
            $table->string('actor_region_name')->nullable();
            $table->unsignedBigInteger('actor_division_id')->nullable();
            $table->string('actor_division_name')->nullable();
            $table->json('actor_roles')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at', 6)->nullable();

            $table->index(['instance_id', 'created_at'], 'wf_events_instance_time');
            $table->index(['actor_user_id', 'created_at'], 'wf_events_actor_time');
        });

        Schema::create('workflow_observations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('instance_id')->constrained('workflow_instances', indexName: 'wf_observations_instance_fk')->cascadeOnDelete();
            $table->string('field_key', 150)->nullable()->comment('Null for a general observation');
            $table->string('field_label', 190)->nullable();
            $table->string('section', 150)->nullable();
            $table->text('body');
            $table->string('status', 20)->default('draft')->comment('draft, open, answered, closed');
            $table->string('raised_stage_key', 60);
            $table->foreignId('raised_by')->nullable()->constrained('users', indexName: 'wf_observations_raised_by_fk')->nullOnDelete();
            $table->string('raised_by_name')->nullable();
            $table->string('raised_by_designation', 120)->nullable();
            $table->string('raised_by_office')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users', indexName: 'wf_observations_closed_by_fk')->nullOnDelete();
            $table->string('closed_by_name')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->text('close_note')->nullable();
            $table->timestamps();

            $table->index(['instance_id', 'status'], 'wf_observations_instance_status');
        });

        Schema::create('workflow_observation_replies', function (Blueprint $table): void {
            // A uuid like every other model that keeps files: media.model_id is a uuid column on PostgreSQL and MariaDB.
            $table->uuid('id')->primary();
            $table->foreignId('observation_id')->constrained('workflow_observations', indexName: 'wf_replies_observation_fk')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users', indexName: 'wf_replies_user_fk')->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->string('user_designation', 120)->nullable();
            $table->string('user_office')->nullable();
            $table->text('body');
            $table->timestamps();
        });

        DB::table('account_opening_requests')->whereIn('status', ['verified', 'regional_review'])->update(['status' => 'under_review']);
        EnumColumn::change('account_opening_requests', 'status', self::STATUSES, 'draft');

        Schema::table('account_opening_requests', function (Blueprint $table): void {
            $table->foreignId('risk_category_id')->nullable()->after('status')->constrained('risk_categories', indexName: 'aof_risk_category_fk')->nullOnDelete();
            $table->foreignId('workflow_instance_id')->nullable()->after('risk_category_id')->constrained('workflow_instances', indexName: 'aof_workflow_instance_fk')->nullOnDelete();
        });

        WorkflowAuditTriggers::create();
    }

    public function down(): void
    {
        WorkflowAuditTriggers::drop();

        Schema::table('account_opening_requests', function (Blueprint $table): void {
            $table->dropForeign('aof_risk_category_fk');
            $table->dropForeign('aof_workflow_instance_fk');
            $table->dropColumn(['risk_category_id', 'workflow_instance_id']);
        });

        EnumColumn::change('account_opening_requests', 'status', self::OLD_STATUSES, 'draft');

        Schema::dropIfExists('workflow_observation_replies');
        Schema::dropIfExists('workflow_observations');
        Schema::dropIfExists('workflow_events');
        Schema::dropIfExists('workflow_participants');
        Schema::dropIfExists('workflow_instances');
        Schema::dropIfExists('workflow_queue_members');
        Schema::dropIfExists('workflow_transitions');
        Schema::dropIfExists('workflow_stages');
        Schema::dropIfExists('workflow_versions');
        Schema::dropIfExists('workflow_definitions');
        Schema::dropIfExists('user_profile_changes');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign('users_designation_fk');
            $table->dropUnique('users_seed_key_unique');
            $table->dropColumn(['designation_id', 'seed_key']);
        });

        Schema::dropIfExists('risk_categories');
        Schema::dropIfExists('designations');
    }
};
