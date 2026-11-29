<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->boolean('deposit_required')->default(false)->after('form_data');
            $table->string('deposit_type', 40)->nullable()->after('deposit_required');
            $table->decimal('deposit_amount', 12, 2)->nullable()->after('deposit_type');
            $table->string('deposit_currency', 20)->nullable()->after('deposit_amount');
            $table->string('deposit_status', 30)->default('none')->after('deposit_currency');
            $table->string('deposit_reference', 180)->nullable()->after('deposit_status');
            $table->string('deposit_receipt_path', 500)->nullable()->after('deposit_reference');
            $table->string('deposit_receipt_mime', 80)->nullable()->after('deposit_receipt_path');
            $table->timestamp('deposit_submitted_at')->nullable()->after('deposit_receipt_mime');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn([
                'deposit_required',
                'deposit_type',
                'deposit_amount',
                'deposit_currency',
                'deposit_status',
                'deposit_reference',
                'deposit_receipt_path',
                'deposit_receipt_mime',
                'deposit_submitted_at',
            ]);
        });
    }
};
