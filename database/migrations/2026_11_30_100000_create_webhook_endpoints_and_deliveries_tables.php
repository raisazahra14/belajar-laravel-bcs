<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_endpoints', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('url', 2048);
            $table->text('secret')->nullable();
            $table->json('events');
            $table->unsignedSmallInteger('timeout_seconds')->default(5);
            $table->unsignedTinyInteger('max_attempts')->default(4);
            $table->boolean('is_active')->default(true)->index('idx_webhook_endpoints_is_active');
            $table->string('description', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_triggered_at')->nullable();
            $table->unsignedSmallInteger('last_status_code')->nullable();
            $table->timestamps();

            $table->index('created_by', 'idx_webhook_endpoints_created_by');
        });

        Schema::create('webhook_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->uuid('delivery_uuid')->unique('uq_webhook_deliveries_uuid');
            $table->foreignId('webhook_endpoint_id')->nullable()->constrained('webhook_endpoints')->nullOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $table->string('event', 100)->index('idx_webhook_deliveries_event');
            $table->string('target_url', 2048);
            $table->string('status', 20)->default('pending')->index('idx_webhook_deliveries_status');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedTinyInteger('max_attempts')->default(4);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->json('payload');
            $table->text('response_body')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('last_attempted_at')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->index('webhook_endpoint_id', 'idx_webhook_deliveries_endpoint_id');
            $table->index('purchase_order_id', 'idx_webhook_deliveries_po_id');
            $table->index(['status', 'created_at'], 'idx_webhook_deliveries_status_created');
            $table->index(['event', 'created_at'], 'idx_webhook_deliveries_event_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('webhook_endpoints');
    }
};
