<?php

use App\Services\CustomFormStatusUpdater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

beforeEach(function () {
    $template = DB::table('project_templates')->insertGetId([
        'tenant_id' => 1, 'code' => 'T1', 'name' => 'Template',
    ]);
    $templateStep = DB::table('project_template_steps')->insertGetId([
        'tenant_id' => 1, 'project_template_id' => $template, 'name' => 'Step',
    ]);
    $project = DB::table('projects')->insertGetId([
        'tenant_id' => 1, 'project_template_id' => $template, 'source' => 'internal',
        'code' => 'P1', 'name' => 'Project', 'status' => 'in progress',
    ]);
    $this->stepId = DB::table('project_steps')->insertGetId([
        'tenant_id' => 1, 'project_id' => $project, 'project_template_step_id' => $templateStep, 'name' => 'Step',
    ]);
    DB::table('form_project_step')->insert([
        'project_step_id' => $this->stepId,
        'form_template_id' => 42,
        'custom_form_id' => 91,
        'name' => 'Form',
        'status' => 'draft',
    ]);
    $this->event = [
        'custom_form_id' => 91,
        'data' => [
            'id' => 91, 'tenant_id' => 1, 'source' => 'project_steps',
            'source_id' => $this->stepId, 'form_template_id' => 42, 'status' => 'posted',
        ],
    ];
});

test('updates the linked form status from the published event', function (string $source) {
    $this->event['data']['source'] = $source;
    app(CustomFormStatusUpdater::class)->handle(json_encode($this->event, JSON_THROW_ON_ERROR));

    $this->assertDatabaseHas('form_project_step', [
        'project_step_id' => $this->stepId, 'custom_form_id' => 91, 'status' => 'posted',
    ]);

    $this->event['data']['status'] = 'draft';
    app(CustomFormStatusUpdater::class)->handle(json_encode($this->event, JSON_THROW_ON_ERROR));
    $this->assertDatabaseHas('form_project_step', [
        'project_step_id' => $this->stepId, 'custom_form_id' => 91, 'status' => 'draft',
    ]);
})->with(['project_steps', 'project_step']);

test('rejects invalid and mismatched messages without updating the form', function () {
    Log::spy();
    $updater = app(CustomFormStatusUpdater::class);
    $updater->handle('{invalid');

    foreach ([
        ['custom_form_id', 92],
        ['data.id', 92],
        ['data.tenant_id', 2],
        ['data.source_id', 999],
        ['data.form_template_id', 999],
        ['data.status', 'invalid'],
        ['data.source', 'other_service'],
    ] as [$key, $value]) {
        $event = $this->event;
        data_set($event, $key, $value);
        $updater->handle(json_encode($event, JSON_THROW_ON_ERROR));
    }

    $this->assertDatabaseHas('form_project_step', [
        'project_step_id' => $this->stepId, 'custom_form_id' => 91, 'status' => 'draft',
    ]);
    Log::shouldHaveReceived('warning')->atLeast()->once();
});

test('does not update another project step sharing the custom form id', function () {
    $template = DB::table('project_templates')->insertGetId([
        'tenant_id' => 2, 'code' => 'T2', 'name' => 'Other template',
    ]);
    $templateStep = DB::table('project_template_steps')->insertGetId([
        'tenant_id' => 2, 'project_template_id' => $template, 'name' => 'Other step',
    ]);
    $project = DB::table('projects')->insertGetId([
        'tenant_id' => 2, 'project_template_id' => $template, 'source' => 'internal',
        'code' => 'P2', 'name' => 'Other project', 'status' => 'in progress',
    ]);
    $otherStep = DB::table('project_steps')->insertGetId([
        'tenant_id' => 2, 'project_id' => $project, 'project_template_step_id' => $templateStep, 'name' => 'Other step',
    ]);
    DB::table('form_project_step')->insert([
        'project_step_id' => $otherStep, 'form_template_id' => 42,
        'custom_form_id' => 91, 'name' => 'Other form', 'status' => 'draft',
    ]);

    app(CustomFormStatusUpdater::class)->handle(json_encode($this->event, JSON_THROW_ON_ERROR));

    $this->assertDatabaseHas('form_project_step', ['project_step_id' => $this->stepId, 'status' => 'posted']);
    $this->assertDatabaseHas('form_project_step', ['project_step_id' => $otherStep, 'status' => 'draft']);
});

test('the command subscribes to the file service channel and processes messages', function () {
    $connection = Mockery::mock();
    Redis::shouldReceive('connection')->once()->with('custom_form_events')->andReturn($connection);
    $connection->shouldReceive('subscribe')->once()->withArgs(function ($channels, $callback) {
        expect($channels)->toBe(['custom form update']);
        $callback(json_encode($this->event, JSON_THROW_ON_ERROR));

        return true;
    });

    expect(Artisan::call('custom-forms:subscribe'))->toBe(1);
    $this->assertDatabaseHas('form_project_step', ['custom_form_id' => 91, 'status' => 'posted']);
});

test('the migration retains legacy form links and adds the missing status', function () {
    Schema::table('form_project_step', function ($table) {
        $table->dropColumn('status');
        $table->renameColumn('form_template_id', 'template_form_id');
    });

    $migration = require database_path('migrations/2026_12_01_000001_prepare_project_step_form_status.php');
    $migration->up();
    $migration->up();

    $this->assertDatabaseHas('form_project_step', [
        'project_step_id' => $this->stepId, 'form_template_id' => 42, 'custom_form_id' => 91, 'status' => 'draft',
    ]);
});
