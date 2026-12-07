<?php

it('reports the application process is healthy', function () {
    $this->getJson('/api/v1/health')->assertOk()->assertJson(['status' => 'ok']);
});

it('reports database and redis readiness', function () {
    $this->getJson('/api/v1/ready')->assertOk()->assertJson(['status' => 'ready']);
});

it('can execute a PostGIS query', function () {
    $result = DB::selectOne('select PostGIS_Full_Version() as version');
    expect($result->version)->toContain('POSTGIS=');
});
