<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('cashbox_transactions')) {
            Schema::create('cashbox_transactions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('received_by_name', 120)->nullable();
                $table->string('type', 16)->default('in'); // in | out
                $table->string('category', 40)->default('entry_voucher'); // entry_voucher | deposit | manual | expense
                $table->decimal('amount', 12, 2)->default(0);
                $table->string('currency', 16)->default('SAR');
                $table->string('reference', 80)->nullable();
                $table->text('notes')->nullable();
                $table->timestamp('occurred_at')->useCurrent();
                $table->timestamps();

                $table->index(['company_id', 'occurred_at']);
                $table->index(['company_id', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cashbox_transactions');
    }
};
