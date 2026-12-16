<?php

namespace Tests\Integration;

use App\Enums\DealCurrency;
use App\Enums\DealStatus;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Opt-in integration test. Not part of the default SQLite suite; see the
 * command in the Phase 10 Step 5B report. Refuses to run unless the selected
 * connection is MySQL on localhost and the database name carries the isolated
 * nexus_step5b_test_ prefix.
 */
class EscrowCreationConcurrencyTest extends TestCase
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

    public function test_two_simultaneous_escrow_creations_on_mysql_create_exactly_one_escrow(): void
    {
        $connection = (string) config('database.default');
        $config = config("database.connections.{$connection}");

        if (($config['driver'] ?? null) !== 'mysql') {
            $this->markTestSkipped('Run with DB_CONNECTION=mysql against an isolated MySQL test database.');
        }

        $database = (string) ($config['database'] ?? '');
        $host = (string) ($config['host'] ?? '');

        if (! preg_match('/^nexus_step5b_test_[a-z0-9]+$/i', $database)) {
            $this->markTestSkipped('Refusing to run outside an isolated nexus_step5b_test_* database.');
        }

        if (! in_array($host, ['127.0.0.1', 'localhost'], true)) {
            $this->markTestSkipped('Refusing to run against a non-local database host.');
        }

        $this->artisan('migrate:fresh', ['--force' => true])->assertExitCode(0);

        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();
        $deal = Deal::factory()->create([
            'entrepreneur_id' => $entrepreneur->id,
            'investor_id' => $investor->id,
            'initiated_by_id' => $entrepreneur->id,
            'proposed_amount_minor' => 100_000,
            'currency' => DealCurrency::USD,
            'status' => DealStatus::Accepted,
            'accepted_at' => now(),
        ]);

        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame($database, DB::connection()->getDatabaseName());

        fwrite(STDERR, '[concurrency] engine=MySQL version='.DB::selectOne('select version() as version')->version.PHP_EOL);

        $this->barrierDir = storage_path('framework/testing/escrow-concurrency-'.Str::lower(Str::random(12)));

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

        $worker = base_path('tests/Support/escrow_concurrency_worker.php');
        $processes = [];

        foreach (['1', '2'] as $index) {
            $processes[$index] = new Process(
                [PHP_BINARY, $worker, $deal->public_id, $entrepreneur->public_id, $this->barrierDir, $index],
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

        $successes = array_values(array_filter(
            $results,
            static fn (array $result): bool => ($result['ok'] ?? false) === true,
        ));
        $failures = array_values(array_filter(
            $results,
            static fn (array $result): bool => ($result['ok'] ?? true) === false,
        ));

        $this->assertCount(1, $successes, 'Exactly one creation should succeed: '.json_encode($results));
        $this->assertCount(1, $failures, 'Exactly one creation should fail cleanly: '.json_encode($results));
        $this->assertSame('validation', $failures[0]['kind'], json_encode($failures[0]));
        $this->assertSame('This deal already has an escrow record.', $failures[0]['errors']['deal'][0] ?? null);

        $this->assertDatabaseCount('deal_escrows', 1);
        $this->assertDatabaseCount('escrow_activities', 1);
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseCount('ledger_entries', 0);
        $this->assertDatabaseCount('user_notifications', 0);
        $this->assertSame($deal->id, (int) DB::table('deal_escrows')->value('deal_id'));
        $this->assertSame($successes[0]['escrowId'], DB::table('deal_escrows')->value('public_id'));
    }
}
