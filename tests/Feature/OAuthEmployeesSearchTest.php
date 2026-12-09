<?php

namespace Tests\Feature;

use App\Models\Division;
use App\Models\Employee;
use App\Models\OAuthClient;
use App\Models\Position;
use App\Models\User;
use Tests\Concerns\InteractsWithSeededSchema;
use Tests\TestCase;

class OAuthEmployeesSearchTest extends TestCase
{
    use InteractsWithSeededSchema;

    protected function token(array $scopes = ['hrm:read']): string
    {
        $client = new OAuthClient();
        $client->name = 'internal-service';
        $client->secret = 'internal-test-secret';
        $client->redirect = '';
        $client->personal_access_client = false;
        $client->password_client = false;
        $client->revoked = false;
        $client->scopes = $scopes;
        $client->save();

        return $this->postJson('/oauth/token', [
            'grant_type' => 'client_credentials',
            'client_id' => $client->getKey(),
            'client_secret' => 'internal-test-secret',
        ])->assertOk()->json('access_token');
    }

    protected function seedEmployee(string $name, string $divisionName, string $positionName): Employee
    {
        $division = Division::create(['company_id' => 1, 'division' => $divisionName]);
        $position = Position::create(['company_id' => 1, 'division_id' => $division->id, 'position' => $positionName]);
        $user = User::create([
            'username' => strtolower(str_replace(' ', '', $name)).uniqid(),
            'email' => uniqid().'@perusahaan.co.id',
            'password' => 'rahasia-kuat-123',
            'user_roles' => 'users',
            'status' => 'Y',
        ]);
        $user->profile()->create([
            'name' => $name, 'card_id' => 'C'.uniqid(), 'kk' => 'K'.uniqid(), 'education' => 1,
            'tmp_lahir' => 'X', 'tgl_lahir' => '1990-01-01', 'gender' => 'M', 'religion' => 1,
            'marriage' => 1, 'id_addr' => 'X', 'live_addr' => 'X', 'phone' => '0812'.random_int(10000000, 99999999),
        ]);

        return Employee::create([
            'user_id' => $user->id, 'company_id' => 1, 'project_id' => 1,
            'division_id' => $division->id, 'position_id' => $position->id,
            'contract_status' => 'ACTIVE', 'status' => 'Permanent',
        ]);
    }

    protected function names(string $query = ''): array
    {
        return collect($this->getJson('/api/oauth/client/employees'.$query, [
            'Authorization' => 'Bearer '.$this->token(),
        ])->assertOk()->json('data'))->pluck('nama')->all();
    }

    public function test_filter_name_division_dan_position(): void
    {
        $this->seedEmployee('Zzqa Alpha', 'ZzDivisiAlpha', 'ZzJabatanAlpha');
        $this->seedEmployee('Zzqb Beta', 'ZzDivisiBeta', 'ZzJabatanBeta');

        $this->assertSame(['Zzqa Alpha'], $this->names('?name=Zzqa'));
        $this->assertSame(['Zzqb Beta'], $this->names('?division=ZzDivisiBeta'));
        $this->assertSame(['Zzqa Alpha'], $this->names('?position=ZzJabatanAlpha'));
        $this->assertSame([], $this->names('?name=tidak-ada-zz-xyz'));
        $this->assertGreaterThanOrEqual(2, count($this->names()));
    }

    public function test_filter_digabung_sebagai_and(): void
    {
        $this->seedEmployee('Zzqd Delta', 'ZzDivisiDelta', 'ZzJabatanDelta');
        $this->seedEmployee('Zzqe Delta', 'ZzDivisiEpsilon', 'ZzJabatanEpsilon');

        $this->assertSame(['Zzqd Delta'], $this->names('?name=Delta&division=ZzDivisiDelta'));
        $this->assertSame([], $this->names('?name=Zzqd&division=ZzDivisiEpsilon'));
    }

    public function test_wildcard_like_tidak_lolos(): void
    {
        $this->seedEmployee('Zzqc Gamma', 'ZzDivisiGamma', 'ZzJabatanGamma');

        $this->assertSame([], $this->names('?name=%25'));
        $this->assertSame([], $this->names('?division=%25'));
    }

    public function test_butuh_scope_hrm_read(): void
    {
        $this->getJson('/api/oauth/client/employees', [
            'Authorization' => 'Bearer '.$this->token(['plant:read']),
        ])->assertForbidden();
    }

    public function test_route_lama_plant_sudah_tidak_ada(): void
    {
        $this->getJson('/api/oauth/client/employees/plant', [
            'Authorization' => 'Bearer '.$this->token(),
        ])->assertNotFound();
    }
}
