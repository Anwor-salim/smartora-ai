<?php

use App\Models\Company;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            if (!Schema::hasColumn('appointments', 'renewal_reminder_sent_at')) {
                $table->timestamp('renewal_reminder_sent_at')->nullable()->after('recurring_group_id');
            }
        });

        Company::where('industry_type', 'stadium')->chunkById(50, function ($companies) {
            foreach ($companies as $company) {
                $modules = is_array($company->enabled_modules) ? $company->enabled_modules : ['stadium_booking'];
                $modules = array_values(array_filter($modules, fn ($m) => $m !== 'appointments'));
                if (!in_array('stadium_booking', $modules, true)) {
                    array_unshift($modules, 'stadium_booking');
                }
                $company->update(['enabled_modules' => array_values($modules)]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            if (Schema::hasColumn('appointments', 'renewal_reminder_sent_at')) {
                $table->dropColumn('renewal_reminder_sent_at');
            }
        });
    }
};
