<?php

use App\Http\Middleware\AuthenticateAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutMiddleware(AuthenticateAccess::class);

    $template = DB::table('project_templates')->insertGetId([
        'tenant_id' => 1, 'code' => 'T1', 'name' => 'Template',
    ]);
    $otherTemplate = DB::table('project_templates')->insertGetId([
        'tenant_id' => 2, 'code' => 'T2', 'name' => 'Other tenant template',
    ]);
    $templateStep = DB::table('project_template_steps')->insertGetId([
        'tenant_id' => 1, 'project_template_id' => $template, 'name' => 'First', 'order_no' => 1,
    ]);
    DB::table('form_project_step_template')->insert([
        'project_template_step_id' => $templateStep, 'form_template_id' => 99,
    ]);
    $project = DB::table('projects')->insertGetId([
        'tenant_id' => 1, 'project_template_id' => $template, 'source' => 'internal',
        'code' => 'P1', 'name' => 'Alpha', 'status' => 'in progress',
    ]);
    DB::table('projects')->insert([
        ['tenant_id' => 1, 'project_template_id' => $template, 'source' => 'internal',
            'code' => 'P2', 'name' => 'Beta', 'status' => 'completed'],
        ['tenant_id' => 2, 'project_template_id' => $otherTemplate, 'source' => 'internal',
            'code' => 'P3', 'name' => 'Other', 'status' => 'completed'],
    ]);
    DB::table('project_steps')->insert([
        ['tenant_id' => 1, 'project_id' => $project, 'project_template_step_id' => $templateStep,
            'name' => 'First', 'order_no' => 1, 'ended_at' => '2026-01-02 00:00:00'],
        ['tenant_id' => 1, 'project_id' => $project, 'project_template_step_id' => $templateStep,
            'name' => 'Second', 'order_no' => 2, 'ended_at' => null],
    ]);
});

test('project datatables returns paginated project metrics and tenant summary', function () {
    $query = http_build_query([
        'tenant_id' => 1, 'draw' => 3, 'start' => 0, 'length' => 1,
        'columns' => [['data' => 'name', 'name' => 'name', 'searchable' => 'true', 'orderable' => 'true']],
        'order' => [['column' => 0, 'dir' => 'asc']],
    ]);

    $this->getJson('/api/datatables/projects?'.$query)
        ->assertOk()
        ->assertJsonPath('draw', 3)
        ->assertJsonPath('recordsTotal', 2)
        ->assertJsonPath('recordsFiltered', 2)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Alpha')
        ->assertJsonPath('data.0.steps_total', 2)
        ->assertJsonPath('data.0.steps_done', 1)
        ->assertJsonPath('data.0.progress', 50)
        ->assertJsonPath('data.0.last_step', 'Second')
        ->assertJsonPath('summary.total', 2)
        ->assertJsonPath('summary.running', 1)
        ->assertJsonPath('summary.done', 1);
});

test('project template datatables returns step and form counts', function () {
    $this->getJson('/api/datatables/project_templates?tenant_id=1&draw=4&start=0&length=10')
        ->assertOk()
        ->assertJsonPath('draw', 4)
        ->assertJsonPath('recordsTotal', 1)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Template')
        ->assertJsonPath('data.0.forms_count', 1)
        ->assertJsonPath('data.0.steps', [['id' => 1, 'name' => 'First', 'forms_count' => 1]]);
});
