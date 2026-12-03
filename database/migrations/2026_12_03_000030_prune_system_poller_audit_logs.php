<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('audit_logs')) {
            return;
        }

        // Remove historical automatic background poller entries so user audit logs stay fast and focused.
        while (true) {
            $ids = DB::table('audit_logs')
                ->where(function ($q) {
                    $q->where('actor_type', 'System')
                        ->orWhereIn('action', [
                            'olt.traffic.completed', 'olt.traffic.partial', 'olt.traffic.failed',
                            'olt.optics.completed', 'olt.optics.partial', 'olt.optics.failed',
                            'olt.system.completed', 'olt.system.partial', 'olt.system.failed',
                            'olt.names.completed', 'olt.names.partial', 'olt.names.failed',
                            'olt.inventory.completed', 'olt.inventory.partial', 'olt.inventory.failed',
                        ]);
                })
                ->limit(5000)
                ->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            DB::table('audit_logs')->whereIn('id', $ids)->delete();
        }
    }

    public function down(): void
    {
        // Background poller log cleanup is irreversible by design.
    }
};
