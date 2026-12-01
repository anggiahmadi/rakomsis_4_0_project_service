<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use JsonException;

class CustomFormStatusUpdater
{
    public function handle(string $payload): void
    {
        try {
            $message = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            Log::warning('Received invalid custom form update JSON.');

            return;
        }

        $source = data_get($message, 'data.source');
        if (! is_string($source) || $source === '') {
            Log::warning('Custom form update is missing its source.');

            return;
        }

        if (! in_array($source, ['project_step', 'project_steps'], true)) {
            return;
        }

        $validator = Validator::make($message, [
            'custom_form_id' => 'required|integer|min:1',
            'data.id' => 'required|integer|min:1|same:custom_form_id',
            'data.tenant_id' => 'required|integer|min:1',
            'data.source_id' => 'required|integer|min:1',
            'data.form_template_id' => 'required|integer|min:1',
            'data.status' => 'required|in:draft,posted',
        ]);

        if ($validator->fails()) {
            Log::warning('Received invalid project custom form update.', [
                'fields' => array_keys($validator->errors()->messages()),
            ]);

            return;
        }

        $data = $validator->validated();
        $form = $data['data'];

        $query = DB::table('form_project_step')
            ->where('custom_form_id', $data['custom_form_id'])
            ->where('project_step_id', $form['source_id'])
            ->whereExists(function ($query) use ($form) {
                $query->selectRaw('1')
                    ->from('project_steps')
                    ->join('projects', 'projects.id', '=', 'project_steps.project_id')
                    ->whereColumn('project_steps.id', 'form_project_step.project_step_id')
                    ->where('project_steps.tenant_id', $form['tenant_id'])
                    ->where('projects.tenant_id', $form['tenant_id']);
            });

        $updated = $query->update(['status' => $form['status']]);
        if ($updated === 0 && ! $query->exists()) {
            Log::warning('Custom form update did not match a project step form.', [
                'custom_form_id' => $data['custom_form_id'],
                'project_step_id' => $form['source_id'],
                'form_template_id' => $form['form_template_id'],
                'tenant_id' => $form['tenant_id'],
            ]);

            return;
        }

        Log::info('Custom form update processed.', [
            'custom_form_id' => $data['custom_form_id'],
            'status' => $form['status'],
            'changed' => $updated,
        ]);
    }
}
