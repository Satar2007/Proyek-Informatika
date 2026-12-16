<?php
namespace App\Console\Commands;

use App\Services\FreshInstallService;
use Illuminate\Console\Command;

class JimnyFreshInstall extends Command
{
    protected $signature = 'jimny:install-fresh';
    protected $description = 'Install into a new empty dedicated MySQL database; create initial role accounts';

    public function handle(FreshInstallService $installer): int
    {
        if (!$this->input->isInteractive() || !filled(config('app.key'))) {
            $this->error('Interactive terminal and a generated application key required.');
            return self::FAILURE;
        }
        try {
            $installer->assertEmptyDatabase();
            $accounts = [];
            foreach (['admin', 'owner', 'kasir'] as $role) {
                $name = $this->ask("{$role} name");
                $email = $this->ask("{$role} email");
                $password = $this->secret("{$role} password (16-72 characters)", false);
                if (!$password || $password !== $this->secret('Confirm password', false)) {
                    $this->error('Passwords do not match.');
                    return self::FAILURE;
                }
                $accounts[$role] = compact('name', 'email', 'password');
            }
            $installer->validateAccounts($accounts);
            if (!$this->confirm('Initialize the NEW empty database and create these three accounts?', false)) {
                return self::FAILURE;
            }
            $installer->assertEmptyDatabase();
            if ($this->call('migrate', ['--force' => true]) !== self::SUCCESS) {
                return self::FAILURE;
            }
            $installer->bootstrapRoles($accounts);
            $this->info('Fresh installation complete. No demo accounts or transactions seeded.');
            return self::SUCCESS;
        } catch (\Throwable $exception) {
            // Do not print raw database exception messages or credentials.
            $this->error('Installation stopped (' . class_basename($exception) . '). Do not retry against a partially initialized or existing database.');
            return self::FAILURE;
        }
    }
}
