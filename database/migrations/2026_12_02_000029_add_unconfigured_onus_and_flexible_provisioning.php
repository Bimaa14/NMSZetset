<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('olts', function (Blueprint $table) {
            if (! Schema::hasColumn('olts', 'unconfigured_onus')) {
                $table->json('unconfigured_onus')->nullable();
            }
            if (! Schema::hasColumn('olts', 'unconfigured_scanned_at')) {
                $table->timestamp('unconfigured_scanned_at')->nullable();
            }
        });

        Schema::table('provision_plans', function (Blueprint $table) {
            $table->foreignId('service_profile_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('olts', function (Blueprint $table) {
            $cols = array_values(array_filter(['unconfigured_onus', 'unconfigured_scanned_at'], fn ($c) => Schema::hasColumn('olts', $c)));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};
