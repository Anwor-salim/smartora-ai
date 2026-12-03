<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            if (!Schema::hasColumn('appointments', 'entry_fee_amount')) {
                $table->decimal('entry_fee_amount', 10, 2)->nullable()->after('deposit_status');
            }
            if (!Schema::hasColumn('appointments', 'entry_paid_amount')) {
                $table->decimal('entry_paid_amount', 10, 2)->nullable()->after('entry_fee_amount');
            }
            if (!Schema::hasColumn('appointments', 'entry_payment_status')) {
                $table->string('entry_payment_status', 30)->default('unpaid')->after('entry_paid_amount');
            }
            if (!Schema::hasColumn('appointments', 'entry_paid_at')) {
                $table->timestamp('entry_paid_at')->nullable()->after('entry_payment_status');
            }
            if (!Schema::hasColumn('appointments', 'entry_voucher_number')) {
                $table->string('entry_voucher_number', 40)->nullable()->after('entry_paid_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $cols = ['entry_fee_amount', 'entry_paid_amount', 'entry_payment_status', 'entry_paid_at', 'entry_voucher_number'];
            foreach ($cols as $col) {
                if (Schema::hasColumn('appointments', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
