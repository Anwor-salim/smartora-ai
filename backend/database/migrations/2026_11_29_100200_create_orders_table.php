<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained('conversations')->nullOnDelete();
            $table->string('order_code')->unique();
            $table->string('channel')->default('whatsapp');
            $table->string('customer_phone');
            $table->string('customer_name')->nullable();
            $table->text('items_summary');
            $table->text('delivery_address')->nullable();
            $table->string('payment_method')->nullable();
            $table->decimal('estimated_total', 12, 2)->nullable();
            $table->text('notes')->nullable();
            $table->string('status')->default('new'); // new | processing | shipped | completed | cancelled
            $table->text('admin_notes')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'customer_phone']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
