<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Regular staff users were created with "superuser":"1" (Mezon/Google login), which Snipe-IT
 * treats as the highest privilege. Reset it to "0" for every user that is not an admin or
 * branch admin. Admin rights in AMS come from the "admin"/"branchadmin" flags.
 *
 * Deploy the code that stops "superuser" from bypassing authorization BEFORE running this,
 * otherwise regular users lose access to their own asset pages.
 */
class RemoveSuperuserFlagFromRegularUsers extends Migration
{
    public function up()
    {
        $updatedIds = [];

        DB::table('users')
            ->where('permissions', 'like', '%superuser%')
            ->select(['id', 'permissions'])
            ->orderBy('id')
            ->chunkById(500, function ($users) use (&$updatedIds) {
                foreach ($users as $user) {
                    $permissions = json_decode($user->permissions, true);
                    if (! is_array($permissions) || ! $this->isOn($permissions['superuser'] ?? null)) {
                        continue;
                    }
                    if ($this->isOn($permissions['admin'] ?? null) || $this->isOn($permissions['branchadmin'] ?? null)) {
                        continue;
                    }

                    $permissions['superuser'] = '0';
                    DB::table('users')->where('id', $user->id)->update(['permissions' => json_encode($permissions)]);
                    $updatedIds[] = $user->id;
                }
            });

        Log::info('Removed superuser flag from regular users', ['count' => count($updatedIds), 'ids' => $updatedIds]);
    }

    public function down()
    {
        // Intentionally irreversible: re-granting "superuser" to regular users would reopen the
        // privilege escalation. Restore from a backup of the users table if really needed.
    }

    private function isOn($value): bool
    {
        return in_array($value, [1, '1', true], true);
    }
}
