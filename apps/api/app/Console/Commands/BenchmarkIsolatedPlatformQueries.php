<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class BenchmarkIsolatedPlatformQueries extends Command
{
    protected $signature = 'platform:benchmark-isolated {--users=10000} {--organisations=100} {--audit-events=20000}';

    protected $description = 'Seed synthetic platform search and audit rows and report PostgreSQL query plans in the isolated vanora_test database';

    public function handle(): int
    {
        if (! app()->environment('testing') || DB::connection()->getDatabaseName() !== 'vanora_test') {
            $this->error('This synthetic benchmark can run only in APP_ENV=testing on the dedicated vanora_test database.');

            return self::FAILURE;
        }
        $userCount = min(20_000, max(1_000, (int) $this->option('users')));
        $organisationCount = min(500, max(10, (int) $this->option('organisations')));
        $auditCount = min(100_000, max(1_000, (int) $this->option('audit-events')));
        $password = Hash::make(Str::random(64));
        $now = now();
        $users = [];
        for ($index = 1; $index <= $userCount; $index++) {
            $users[] = ['public_id' => (string) Str::ulid(), 'name' => 'Benchmark Customer '.$index,
                'first_name' => 'Benchmark', 'last_name' => 'Customer '.$index,
                'email' => 'benchmark-'.$index.'@vanora-benchmark.invalid', 'password' => $password,
                'status' => 'active', 'email_verified_at' => $now, 'created_at' => $now, 'updated_at' => $now];
        }
        foreach (array_chunk($users, 1000) as $chunk) {
            DB::table('users')->insert($chunk);
        }
        $creatorId = DB::table('users')->where('email', 'benchmark-1@vanora-benchmark.invalid')->value('id');
        $organisations = [];
        for ($index = 1; $index <= $organisationCount; $index++) {
            $organisations[] = ['public_id' => (string) Str::ulid(), 'name' => 'Benchmark transport '.$index,
                'slug' => 'benchmark-transport-'.$index, 'type' => 'transport_company', 'status' => 'active',
                'verification_status' => ['draft', 'submitted', 'approved'][$index % 3], 'created_by' => $creatorId,
                'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('organisations')->insert($organisations);
        $organisationIds = DB::table('organisations')->where('slug', 'like', 'benchmark-transport-%')->orderBy('id')->pluck('id')->all();
        $sampleOrganisationId = (int) ($organisationIds[0] ?? 0);
        if ($sampleOrganisationId < 1) {
            $this->error('The synthetic benchmark organisations were not created.');

            return self::FAILURE;
        }
        $events = [];
        for ($index = 0; $index < $auditCount; $index++) {
            $events[] = ['id' => (string) Str::ulid(), 'organisation_id' => $organisationIds[$index % count($organisationIds)],
                'actor_id' => null, 'action' => 'benchmark.synthetic', 'subject_type' => 'benchmark',
                'subject_id' => (string) ($index + 1), 'metadata' => '{}', 'recorded_at' => $now->copy()->subSeconds($index)];
            if (count($events) === 1000) {
                DB::table('audit_events')->insert($events);
                $events = [];
            }
        }
        if ($events !== []) {
            DB::table('audit_events')->insert($events);
        }
        DB::statement('ANALYZE users');
        DB::statement('ANALYZE organisations');
        DB::statement('ANALYZE audit_events');

        $this->info("Synthetic data: {$userCount} users, {$organisationCount} organisations, {$auditCount} tenant audit events.");
        foreach ([
            'tenant audit page' => "SELECT id, action, recorded_at FROM audit_events WHERE organisation_id = {$sampleOrganisationId} ORDER BY recorded_at DESC, id DESC LIMIT 50",
            'platform audit page' => 'SELECT id, action, recorded_at FROM audit_events ORDER BY recorded_at DESC, id DESC LIMIT 50',
            'tenant membership lookup' => "SELECT id, status FROM organisation_memberships WHERE organisation_id = {$sampleOrganisationId} AND status = 'active' ORDER BY id LIMIT 30",
            'customer account lookup' => "SELECT id, public_id, name, status FROM users WHERE email = 'benchmark-5000@vanora-benchmark.invalid' LIMIT 1",
        ] as $name => $sql) {
            $plan = DB::select('EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) '.$sql);
            $planRow = (array) ($plan[0] ?? []);
            $this->line($name.': '.json_encode($planRow['QUERY PLAN'] ?? null, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        }

        return self::SUCCESS;
    }
}
