<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** docs/PERMISSIONS.md must describe the role × permission matrix that the migrations create. */
class PermissionsDocTest extends TestCase
{
    public function test_the_permissions_document_matches_the_database(): void
    {
        $doc = file_get_contents(base_path('docs/PERMISSIONS.md'));
        $this->assertSame(1, preg_match('/<!-- permissions-table:start -->(.*)<!-- permissions-table:end -->/s', $doc, $m));
        $lines = array_values(array_filter(explode("\n", trim($m[1])), fn ($l) => str_starts_with($l, '| `')));

        $roles = ['school_admin', 'treasurer', 'cashier', 'guardian'];
        $documented = [];
        foreach ($lines as $line) {
            $cells = array_map('trim', explode('|', trim($line, '|')));
            $code = trim($cells[0], '`');
            foreach ($roles as $i => $role) {
                if ($cells[2 + $i] === '✓') {
                    $documented[] = "{$role}:{$code}";
                }
            }
            $codes[] = $code;
        }

        $this->actAsApplicationRole();
        $actual = collect(DB::select(
            "SELECT r.code || ':' || p.code AS k FROM role_permissions rp JOIN roles r ON r.id = rp.role_id
               JOIN permissions p ON p.id = rp.permission_id WHERE NOT r.is_platform"
        ))->pluck('k')->sort()->values()->all();
        $allCodes = DB::table('permissions')->orderBy('code')->pluck('code')->all();

        sort($documented);
        sort($codes);
        $this->assertSame($allCodes, $codes, 'Every permission is documented once');
        $this->assertSame($actual, $documented, 'docs/PERMISSIONS.md is out of date');
    }
}
