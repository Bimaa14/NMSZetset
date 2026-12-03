<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Gate};

class AuditController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('view-audit');
        $input = $request->validate([
            'q' => 'nullable|string|max:100', 'action' => 'nullable|string|max:240',
            'actor_id' => 'nullable|integer|min:1', 'from' => 'nullable|date_format:Y-m-d',
            'to' => ['nullable', 'date_format:Y-m-d', $request->filled('from') ? 'after_or_equal:from' : 'sometimes'],
            'page' => 'nullable|integer|min:1',
        ]);
        $query = AuditLog::where('audit_logs.tenant_id', $request->user()->tenant_id)
            ->whereIn('audit_logs.actor_type', ['User', 'API_Token'])
            ->where('audit_logs.action', '!=', 'seed')
            ->whereNotIn('audit_logs.action', [
                'olt.traffic.completed', 'olt.traffic.partial', 'olt.traffic.failed',
                'olt.optics.completed', 'olt.optics.partial', 'olt.optics.failed',
                'olt.system.completed', 'olt.system.partial', 'olt.system.failed',
                'olt.names.completed', 'olt.names.partial', 'olt.names.failed',
                'olt.inventory.completed', 'olt.inventory.partial', 'olt.inventory.failed',
                'olt.read.view', 'olt.read.ports', 'olt.read.failed',
            ])
            ->leftJoin('users', function ($join) { $join->on('users.id', '=', 'audit_logs.actor_id')->on('users.tenant_id', '=', 'audit_logs.tenant_id')->where('audit_logs.actor_type', 'User'); })
            ->leftJoin('api_tokens', function ($join) { $join->on('api_tokens.id', '=', 'audit_logs.actor_id')->on('api_tokens.tenant_id', '=', 'audit_logs.tenant_id')->where('audit_logs.actor_type', 'API_Token'); })
            ->select('audit_logs.*', DB::raw('COALESCE(users.name, api_tokens.name) as actor_name'));
        if (!empty($input['q'])) {
            $term = '%'.$input['q'].'%';
            $query->where(fn ($q) => $q->where('audit_logs.target', 'like', $term)->orWhere('audit_logs.action', 'like', $term)->orWhere('users.name', 'like', $term)->orWhere('api_tokens.name', 'like', $term));
        }
        if (!empty($input['action'])) {
            $actions = array_values(array_filter(array_map('trim', explode(',', $input['action']))));
            if (count($actions) > 1) {
                $query->whereIn('audit_logs.action', $actions);
            } elseif (count($actions) === 1) {
                $query->where('audit_logs.action', $actions[0]);
            }
        }
        if (!empty($input['actor_id'])) $query->where('audit_logs.actor_id', $input['actor_id'])->where('audit_logs.actor_type', 'User');
        if (!empty($input['from'])) $query->where('audit_logs.created_at', '>=', $input['from'].' 00:00:00');
        if (!empty($input['to'])) $query->where('audit_logs.created_at', '<=', $input['to'].' 23:59:59');
        return response()->json($query->orderByDesc('audit_logs.id')->paginate(20));
    }
}
