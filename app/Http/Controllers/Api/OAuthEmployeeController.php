<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use Illuminate\Http\Request;

/**
 * Daftar karyawan untuk sinkronisasi ke aplikasi OAuth2 client (mam-mining).
 */
class OAuthEmployeeController extends Controller
{
    private const MAX_PER_PAGE = 500;

    public function employees(Request $request)
    {
        $request->validate([
            'division' => ['nullable', 'string', 'max:100'],
            'name' => ['nullable', 'string', 'max:100'],
            'position' => ['nullable', 'string', 'max:100'],
        ]);

        $filters = collect(['division', 'name', 'position'])
            ->mapWithKeys(fn ($key) => [$key => addcslashes(trim((string) $request->input($key)), '%_\\')]);

        $employees = Employee::query()
            ->with(['user.profile', 'position', 'division'])
            ->whereHas('user', fn ($query) => $query->where('status', 'Y'))
            ->where('company_id', 1)
            ->whereIn('contract_status', ['ACTIVE', 'LAID OFF'])
            ->when($filters['division'] !== '', fn ($query) => $query->whereHas(
                'division',
                fn ($q) => $q->where('division', 'like', "%{$filters['division']}%")
            ))
            ->when($filters['position'] !== '', fn ($query) => $query->whereHas(
                'position',
                fn ($q) => $q->where('position', 'like', "%{$filters['position']}%")
            ))
            ->when($filters['name'] !== '', function ($query) use ($filters) {
                $like = "%{$filters['name']}%";
                $query->where(function ($query) use ($like) {
                    $query->whereHas('user.profile', fn ($q) => $q->where('name', 'like', $like))
                        ->orWhereHas('user', fn ($q) => $q->where('username', 'like', $like));
                });
            })
            ->orderBy('id')
            ->get()
            ->map(fn (Employee $employee) => [
                'user_id' => $employee->user_id,
                'nama' => $employee->user?->profile?->name ?? $employee->user?->username,
                'jabatan' => $employee->position?->position,
                'divisi' => $employee->division?->division,
                'nrp' => $employee->nip,
            ])
            ->values();

        return ResponseHelper::jsonSuccess('success get data', $employees);
    }

    public function index(Request $request)
    {
        $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'updated_since' => ['nullable', 'date'],
        ]);

        $employees = Employee::query()
            ->with(['user.profile', 'company', 'division', 'position.position_class', 'project'])
            ->whereHas('user', function ($query) {
                $query->where('status', 'Y');
            })
            ->where('company_id', 1)
            ->where('division_id', 5)
            ->whereIn('contract_status', ['ACTIVE', 'LAID OFF'])
            ->when($request->filled('updated_since'), function ($query) use ($request) {
                $query->where(function ($query) use ($request) {
                    $since = $request->date('updated_since');
                    $query->where('updated_at', '>=', $since)
                        ->orWhereHas('user', fn ($query) => $query->where('updated_at', '>=', $since));
                });
            })
            ->orderBy('id')
            ->paginate(
                perPage: $request->integer('per_page', 100),
                page: $request->integer('page', 1),
            );

        return ResponseHelper::jsonSuccess('success get data', [
            'data' => $employees->getCollection()->map(fn (Employee $employee) => [
                'sso_id' => $employee->user?->id,
                'username' => $employee->user?->username,
                'email' => $employee->user?->email,
                'name' => $employee->user?->profile?->name ?? $employee->user?->username,
                'nip' => $employee->nip,
                'avatar' => $employee->user?->avatar !== null
                    ? asset('storage/images/avatar/'.$employee->user->avatar)
                    : null,
                'is_active' => $employee->user?->status === 'Y',
                'company_id' => $employee->company_id,
                'company_name' => $employee->company?->company,
                'division' => ['id' => $employee->division_id, 'division' => $employee->division?->division],
                'position' => [
                    'id' => $employee->position_id,
                    'position' => $employee->position?->position,
                    'class' => $employee->position?->position_class?->class,
                ],
                'project' => ['id' => $employee->project_id, 'code' => $employee->project?->code, 'name' => $employee->project?->name],
            ])->values(),
            'meta' => [
                'current_page' => $employees->currentPage(),
                'last_page' => $employees->lastPage(),
                'per_page' => $employees->perPage(),
                'total' => $employees->total(),
            ],
        ]);
    }
}
