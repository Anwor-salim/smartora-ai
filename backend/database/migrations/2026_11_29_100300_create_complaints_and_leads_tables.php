<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained('conversations')->nullOnDelete();
            $table->string('ticket_code')->unique();
            $table->string('channel')->default('whatsapp');
            $table->string('customer_phone');
            $table->string('customer_name')->nullable();
            $table->string('subject');
            $table->text('details');
            $table->string('priority')->default('normal'); // normal | urgent
            $table->string('status')->default('open'); // open | in_progress | resolved | closed
            $table->text('resolution_note')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'customer_phone']);
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained('conversations')->nullOnDelete();
            $table->string('lead_code')->unique();
            $table->string('channel')->default('whatsapp');
            $table->string('customer_phone');
            $table->string('customer_name')->nullable();
            $table->string('interest');
            $table->string('budget')->nullable();
            $table->string('city')->nullable();
            $table->text('notes')->nullable();
            $table->string('status')->default('new'); // new | contacted | qualified | won | lost
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'customer_phone']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');
        Schema::dropIfExists('complaints');
    }
};
