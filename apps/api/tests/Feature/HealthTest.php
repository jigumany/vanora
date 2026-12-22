<?php

it('isolates its database, cache, sessions and mail from Compose settings', function () {
    expect(DB::selectOne('select current_database() as name')->name)->toBe('vanora_test')
        ->and(config('cache.default'))->toBe('array')
        ->and(config('session.driver'))->toBe('array')
        ->and(config('mail.default'))->toBe('array')
        ->and(config('app.env'))->toBe('testing');
});

it('reports the application process is healthy', function () {
    $this->getJson('/api/v1/health')->assertOk()->assertJson(['status' => 'ok']);
});

it('reports database and redis readiness', function () {
    $this->getJson('/api/v1/ready')->assertOk()->assertExactJson(['status' => 'ready'])
        ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});

it('can execute a PostGIS query', function () {
    $result = DB::selectOne('select PostGIS_Full_Version() as version');
    expect($result->version)->toContain('POSTGIS=');
});
