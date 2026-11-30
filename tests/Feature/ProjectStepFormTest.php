<?php

use App\Http\Middleware\AuthenticateAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.files.base_uri' => 'https://files.test', 'services.files.secret' => 'test-secret']);
    $this->withoutMiddleware(AuthenticateAccess::class);

    $template = DB::table('project_templates')->insertGetId([
        'tenant_id' => 7, 'code' => 'T', 'name' => 'Template',
    ]);
    $templateStep = DB::table('project_template_steps')->insertGetId([
        'tenant_id' => 7, 'project_template_id' => $template, 'name' => 'Step',
    ]);
    DB::table('form_project_step_template')->insert([
        'project_template_step_id' => $templateStep, 'form_template_id' => 42,
    ]);
    $project = DB::table('projects')->insertGetId([
        'tenant_id' => 7, 'project_template_id' => $template,
        'source' => 'internal', 'code' => 'P', 'name' => 'Project', 'status' => 'in progress',
    ]);
    $step = DB::table('project_steps')->insertGetId([
        'tenant_id' => 7, 'project_id' => $project,
        'project_template_step_id' => $templateStep, 'name' => 'Step',
    ]);
    $this->formUrl = "/api/projects/{$project}/steps/{$step}/forms";
    $this->stepId = $step;
});

test('creates a form once and updates the linked form with trusted identifiers', function () {
    Http::fakeSequence()
        ->push(['data' => ['id' => 91]], 201)
        ->push(['data' => ['id' => 91]], 200);

    $payload = ['form_template_id' => 42, 'tenant_id' => 999, 'source_id' => 999, 'custom_form_id' => 123];
    $this->postJson($this->formUrl, $payload)->assertOk()
        ->assertJsonPath('data.project_steps.0.forms.0.custom_form_id', 91);
    $this->postJson($this->formUrl, $payload)->assertOk();

    $this->assertDatabaseCount('form_project_step', 1);
    $this->assertDatabaseHas('form_project_step', [
        'project_step_id' => $this->stepId, 'form_template_id' => 42, 'custom_form_id' => 91,
    ]);
    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->url() === 'https://files.test/api/custom_forms'
        && $request['tenant_id'] === 7
        && $request['source'] === 'project_step'
        && $request['source_id'] === $this->stepId
        && $request['form_template_id'] === 42
        && ! isset($request['custom_form_id'])
        && $request->hasHeader('Authorization', 'test-secret'));
    Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
        && $request->url() === 'https://files.test/api/custom_forms/91');
});

test('creates a form for an existing empty link', function () {
    DB::table('form_project_step')->insert([
        'project_step_id' => $this->stepId, 'form_template_id' => 42, 'custom_form_id' => null,
    ]);
    Http::fake(['*' => Http::response(['data' => ['id' => 91]], 201)]);

    $this->postJson($this->formUrl, ['form_template_id' => 42])->assertOk();
    $this->assertDatabaseHas('form_project_step', [
        'project_step_id' => $this->stepId, 'form_template_id' => 42, 'custom_form_id' => 91,
    ]);
});

test('returns file service errors without creating a link', function (int $status) {
    Http::fake(['*' => Http::response(['error' => 'File service failure', 'code' => $status], $status)]);

    $this->postJson($this->formUrl, ['form_template_id' => 42])
        ->assertStatus($status)->assertJsonPath('error', 'File service failure');
    $this->assertDatabaseCount('form_project_step', 0);
})->with([422, 500]);

test('returns an error when the file service response is invalid', function () {
    Http::fake(['*' => Http::response(['data' => []], 201)]);
    $this->postJson($this->formUrl, ['form_template_id' => 42])->assertStatus(502)
        ->assertJsonPath('error', 'File service returned an invalid form response. The form may have been saved; check before retrying.');
    $this->assertDatabaseCount('form_project_step', 0);
});

test('returns an error when the file service is unavailable', function () {
    Http::fake(fn () => throw new ConnectionException('timeout'));
    $this->postJson($this->formUrl, ['form_template_id' => 42])->assertStatus(502)
        ->assertJsonPath('error', 'Unable to reach the file service. The form may have been saved; check before retrying.');
    $this->assertDatabaseCount('form_project_step', 0);
});

test('preserves the link when updating a form fails', function () {
    DB::table('form_project_step')->insert([
        'project_step_id' => $this->stepId, 'form_template_id' => 42, 'custom_form_id' => 91,
    ]);
    Http::fake(['*' => Http::response(['error' => 'Update failed'], 422)]);

    $this->postJson($this->formUrl, ['form_template_id' => 42])
        ->assertStatus(422)->assertJsonPath('error', 'Update failed');
    $this->assertDatabaseHas('form_project_step', [
        'project_step_id' => $this->stepId, 'form_template_id' => 42, 'custom_form_id' => 91,
    ]);
});

test('rejects a form template not assigned to the project step', function () {
    Http::fake();
    $this->postJson($this->formUrl, ['form_template_id' => 999])->assertUnprocessable();
    Http::assertNothingSent();
});

test('the migration preserves links using the legacy column name', function () {
    DB::table('form_project_step')->insert([
        'project_step_id' => $this->stepId, 'form_template_id' => 42, 'custom_form_id' => 91,
    ]);
    Schema::table('form_project_step', fn ($table) => $table->renameColumn('form_template_id', 'template_form_id'));
    $migration = require database_path('migrations/2026_11_30_000001_fix_project_step_form_reference.php');
    $migration->up();
    $migration->up();

    $this->assertDatabaseHas('form_project_step', [
        'project_step_id' => $this->stepId, 'form_template_id' => 42, 'custom_form_id' => 91,
    ]);
});
