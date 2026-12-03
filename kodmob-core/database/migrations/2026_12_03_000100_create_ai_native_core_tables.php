<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * AI-Native çekirdek (5 katmanlı mimari) ve Kodmob Remote (KRP v1) izole tabloları:
 *
 *   ai_causal_events       Nedensellik grafiği (DAG) ve değiştirilemez denetim günlüğü (Katman 3).
 *   ai_action_simulations  Kısa ömürlü dry-run planları, diff ve plan_hash TOCTOU kilidi (Katman 2).
 *   ai_action_executions   Çalıştırılan aksiyonlar, geri alma snapshot'ı ve oracle sonuçları (Katman 2 & 4).
 *   ai_approval_requests   Tier 2/3 bekleyen onay kartları, son geçerlilik ve karar imzaları (Katman 5).
 *
 * Tüm zorunlu zaman sütunları dateTime'dır (MigrationPortabilityTest; SQLite / MySQL / PostgreSQL uyumlu).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_causal_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id', 40)->unique();
            $table->string('trace_id', 64)->index();
            $table->string('causal_parent_id', 40)->nullable()->index();
            $table->dateTime('occurred_at')->index();
            $table->string('category', 60)->index();
            $table->string('severity', 20)->default('info')->index();
            $table->string('actor_type', 24)->default('system');
            $table->string('actor_id', 80)->nullable();
            $table->string('device_id', 80)->nullable();
            $table->string('ticket_jti', 80)->nullable();
            $table->string('entity_type', 60)->nullable();
            $table->string('entity_id', 80)->nullable();
            $table->string('capability_id', 100)->nullable()->index();
            $table->string('status', 32)->nullable();
            $table->string('summary', 500);
            $table->longText('payload')->nullable();
        });

        Schema::create('ai_action_simulations', function (Blueprint $table) {
            $table->id();
            $table->string('simulation_id', 40)->unique();
            $table->string('capability_id', 100)->index();
            $table->string('trace_id', 64)->nullable()->index();
            $table->string('causal_parent_id', 40)->nullable();
            $table->string('plan_hash', 64);
            $table->longText('input_json');
            $table->longText('diff_json');
            $table->longText('warnings_json')->nullable();
            $table->string('impact_summary', 500);
            $table->integer('affected_count')->default(0);
            $table->string('risk_level', 20)->default('low');
            $table->unsignedTinyInteger('trust_tier')->default(1);
            $table->boolean('reversible')->default(false);
            $table->string('actor_type', 24)->default('human');
            $table->string('actor_id', 80)->nullable();
            $table->string('status', 24)->default('planned')->index();
            $table->dateTime('expires_at')->index();
            $table->dateTime('created_at');
        });

        Schema::create('ai_action_executions', function (Blueprint $table) {
            $table->id();
            $table->string('execution_id', 40)->unique();
            $table->string('simulation_id', 40)->nullable()->index();
            $table->string('approval_id', 40)->nullable()->index();
            $table->string('capability_id', 100)->index();
            $table->string('trace_id', 64)->nullable()->index();
            $table->string('causal_parent_id', 40)->nullable();
            $table->string('actor_type', 24)->default('human');
            $table->string('actor_id', 80)->nullable();
            $table->string('device_id', 80)->nullable();
            $table->string('ticket_jti', 80)->nullable();
            $table->unsignedTinyInteger('trust_tier')->default(1);
            $table->string('status', 32)->index();
            $table->longText('input_json');
            $table->longText('result_json')->nullable();
            $table->longText('diff_json')->nullable();
            $table->longText('rollback_payload')->nullable();
            $table->string('rollback_token_hash', 64)->nullable();
            $table->longText('pre_oracle_json')->nullable();
            $table->longText('post_oracle_json')->nullable();
            $table->string('error_message', 500)->nullable();
            $table->dateTime('rolled_back_at')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('completed_at')->nullable();
        });

        Schema::create('ai_approval_requests', function (Blueprint $table) {
            $table->id();
            $table->string('approval_id', 40)->unique();
            $table->string('simulation_id', 40)->index();
            $table->string('capability_id', 100)->index();
            $table->string('trace_id', 64)->nullable()->index();
            $table->string('causal_parent_id', 40)->nullable();
            $table->unsignedTinyInteger('trust_tier')->default(2);
            $table->boolean('requires_step_up')->default(false);
            $table->string('requested_by_type', 24)->default('ai_assisted');
            $table->string('requested_by_id', 80)->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('status', 24)->default('pending')->index();
            $table->string('decided_by', 80)->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->string('step_up_proof_hash', 64)->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->dateTime('expires_at')->index();
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        foreach (['ai_approval_requests', 'ai_action_executions', 'ai_action_simulations', 'ai_causal_events'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
