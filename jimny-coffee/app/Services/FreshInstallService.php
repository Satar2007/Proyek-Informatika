<?php
namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class FreshInstallService
{
    public function assertEmptyDatabase(): void
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();
        if ($connection->getDriverName() !== 'mysql' || !preg_match('/^jimny_[a-z0-9_]+$/D', $database)
            || strtolower((string) $connection->getConfig('username')) === 'root'
            || !filled($connection->getConfig('password'))) {
            throw new RuntimeException('Fresh install requires a dedicated password-protected MySQL user and jimny_* database.');
        }
        $actual = $connection->selectOne('SELECT DATABASE() AS db')->db;
        if ($actual !== $database || (int) $connection->selectOne('SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema = DATABASE()')->n !== 0) {
            throw new RuntimeException('Target database is not empty. No migration performed.');
        }
    }

    public function validateAccounts(array $accounts): void
    {
        if (array_keys($accounts) !== ['admin', 'owner', 'kasir']) {
            throw new RuntimeException('Three distinct role accounts required.');
        }
        $emails = [];
        foreach ($accounts as $account) {
            Validator::make($account, ['name' => 'required|string|max:255', 'email' => 'required|email|max:255', 'password' => 'required|string|min:16|max:72'])->validate();
            if (strlen($account['password']) > 72) { throw new RuntimeException('Password exceeds bcrypt byte limit.'); }
            $emails[] = strtolower($account['email']);
        }
        if (count(array_unique($emails)) !== 3) {
            throw new RuntimeException('Email addresses must differ.');
        }
    }

    public function bootstrapRoles(array $accounts): void
    {
        $this->validateAccounts($accounts);
        if (!Schema::hasTable('users')) {
            throw new RuntimeException('Schema not installed.');
        }
        DB::transaction(function () use ($accounts) {
            if (User::query()->exists()) {
                throw new RuntimeException('Existing users will not be modified.');
            }
            foreach ($accounts as $role => $account) {
                User::create(['name' => $account['name'], 'email' => strtolower($account['email']), 'password' => Hash::make($account['password']), 'role' => $role]);
            }
        });
    }
}
