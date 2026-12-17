<?php

namespace Tests\Integration;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Opt-in integration test. Not part of the default SQLite suite; see the
 * Phase 10 Step 5C report for the isolated MySQL command. Refuses to run
 * unless the selected connection is MySQL on localhost and the database name
 * carries the isolated nexus_step5c_test_ prefix.
 */
class WalletLockConcurrencyTest extends TestCase
{
    private string $barrierDir = '';

    protected function tearDown(): void
    {
        if ($this->barrierDir !== '' && is_dir($this->barrierDir)) {
            foreach (glob($this->barrierDir.'/*') ?: [] as $file) {
                @unlink($file);
            }

            @rmdir($this->barrierDir);
        }

        parent::tearDown();
    }

    public function test_multiple_wallets_lock_in_canonical_order_without_deadlock(): void
    {
        $connection = (string) config('database.default');
        $config = config("database.connections.{$connection}");

        if (($config['driver'] ?? null) !== 'mysql') {
            $this->markTestSkipped('Run with DB_CONNECTION=mysql against an isolated MySQL test database.');
        }

        $database = (string) ($config['database'] ?? '');
        $host = (string) ($config['host'] ?? '');

        if (! preg_match('/^nexus_step5c_test_[a-z0-9]+$/i', $database)) {
            $this->markTestSkipped('Refusing to run outside an isolated nexus_step5c_test_* database.');
        }

        if (! in_array($host, ['127.0.0.1', 'localhost'], true)) {
            $this->markTestSkipped('Refusing to run against a non-local database host.');
        }

        $this->artisan('migrate:fresh', ['--force' => true])->assertExitCode(0);

        $first = User::factory()->entrepreneur()->create();
        $second = User::factory()->investor()->create();
        Wallet::factory()->forUser($first)->create();
        Wallet::factory()->forUser($second)->create();

        $this->assertLessThan($second->id, $first->id);
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame($database, DB::connection()->getDatabaseName());

        fwrite(STDERR, '[wallet-lock] engine=MySQL version='.DB::selectOne('select version() as version')->version.PHP_EOL);

        $this->barrierDir = storage_path('framework/testing/wallet-lock-concurrency-'.Str::lower(Str::random(12)));

        if (! mkdir($this->barrierDir, 0777, true) && ! is_dir($this->barrierDir)) {
            $this->fail('Unable to create the worker barrier directory.');
        }

        $env = [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => (string) $config['host'],
            'DB_PORT' => (string) $config['port'],
            'DB_DATABASE' => $database,
            'DB_USERNAME' => (string) $config['username'],
            'DB_PASSWORD' => (string) $config['password'],
            'DB_URL' => '',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
        ];

        $worker = base_path('tests/Support/wallet_lock_concurrency_worker.php');
        $processes = [];

        foreach (['1', '2'] as $index) {
            $processes[$index] = new Process(
                [PHP_BINARY, $worker, $this->barrierDir, $index, (string) $first->id, (string) $second->id],
                base_path(),
                $env,
                null,
                30,
            );
        }

        foreach ($processes as $process) {
            $process->start();
        }

        foreach ($processes as $process) {
            $process->wait();
        }

        $results = [];

        foreach ($processes as $index => $process) {
            $this->assertSame(
                0,
                $process->getExitCode(),
                "Worker {$index} failed: ".$process->getErrorOutput().' '.$process->getOutput(),
            );

            $results[$index] = json_decode(trim($process->getOutput()), true, 512, JSON_THROW_ON_ERROR);
        }

        foreach ($results as $result) {
            $this->assertTrue($result['ok'] ?? false, 'Worker failed: '.json_encode($result));
            $this->assertSame([$first->id, $second->id], $result['lockedIds'] ?? null);
        }

        $this->assertDatabaseCount('wallets', 2);
        $this->assertSame(0, (int) DB::table('wallets')->sum('balance_minor'));
        $this->assertSame(0, (int) DB::table('wallets')->sum('reserved_minor'));
    }
}
