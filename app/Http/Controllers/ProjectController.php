<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectRequest;
use App\Models\Project;
use App\Models\ProjectTemplate;
use App\Traits\ApiResponser;
use App\Traits\ConsumesExternalService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

class ProjectController extends Controller
{
    use ApiResponser, ConsumesExternalService;

    public $baseUri, $secret, $headers;

    private $table_name = 'projects';

    private $prefix_name = 'PRJ';

    public function __construct()
    {
        $this->baseUri = config('services.files.base_uri');

        $this->secret = config('services.files.secret');

        $this->headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json'
        ];
    }
    /**
     * Display a listing of the resource.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $query = $this->getData($request);

        $request->has('page')
            ? $query = $query->paginate($this->getPerPage($request->total_per_page))
            : $query = $query->get();

        return $this->successResponse($query);
    }

    public function dashboard(Request $request)
    {
        $request->validate(['tenant_id' => 'required|integer']);

        $projects = Project::query()
            ->with([
                'projectSteps' => fn($query) => $query->orderBy('order_no'),
                'projectTemplate',
            ])
            ->where('tenant_id', $request->tenant_id)
            ->orderByDesc('updated_at')
            ->get();

        $active = $projects->whereIn('status', ['draft', 'in progress', 'on hold']);
        $completed = $projects->where('status', 'completed');
        $noSource = $active->whereNull('source_id');

        $rows = $projects->map(function (Project $project) {
            $total = $project->projectSteps->count();
            $done = $project->projectSteps->whereNotNull('ended_at')->count();
            $progress = $total > 0 ? (int) round($done / $total * 100) : 0;
            $activeStep = $project->projectSteps->first(
                fn($step) => $step->ended_at === null,
            ) ?? $project->projectSteps->last();
            $issues = [];

            if (! $project->source_id && $project->status !== 'completed') {
                $issues[] = [
                    'tone' => 'warn',
                    'tag' => 'Sales Order',
                    'text' => 'Belum memilih Sales Order',
                ];
            }

            if (
                $project->status !== 'completed' &&
                $project->updated_at?->lt(now()->subDays(7))
            ) {
                $issues[] = [
                    'tone' => 'warn',
                    'tag' => 'Draft diam',
                    'text' => 'Tidak ada perubahan lebih dari 7 hari',
                ];
            }

            if ($total > 0 && $done < $total && $total - $done <= 2 && $done > 0) {
                $issues[] = [
                    'tone' => 'acc',
                    'tag' => 'Hampir selesai',
                    'text' => 'Tinggal ' . ($total - $done) . ' step lagi',
                ];
            }

            usort($issues, fn($a, $b) => strlen($b['text']) <=> strlen($a['text']));

            return [
                'id' => $project->id,
                'name' => $project->name,
                'code' => $project->code,
                'source_id' => $project->source_id,
                'template_name' => $project->projectTemplate?->name,
                'template_id' => $project->project_template_id,
                'status' => $project->status,
                'steps_done' => $done,
                'steps_total' => $total,
                'progress' => $progress,
                'last_step' => $activeStep?->name,
                'updated_at' => $project->updated_at,
                'issues' => $issues,
                'todos_total' => 0,
                'todos_done' => 0,
                'next_todo' => null,
            ];
        })->sortByDesc(
            fn($project) => count($project['issues']) * 1000 + $project['progress'],
        )->values();

        $templates = ProjectTemplate::query()
            ->where('tenant_id', $request->tenant_id)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn($template) => [
                'id' => $template->id,
                'name' => $template->name,
                'total' => $projects->where(
                    'project_template_id',
                    $template->id,
                )->count(),
            ]);

        return $this->successResponse([
            'summary' => [
                'total' => $projects->count(),
                'active' => $active->count(),
                'completed' => $completed->count(),
                'no_customer' => $noSource->count(),
                'avg_progress' => (int) round($active->avg(
                    fn($project) => $project->projectSteps->count()
                        ? $project->projectSteps->whereNotNull('ended_at')->count()
                        / $project->projectSteps->count() * 100
                        : 0,
                ) ?? 0),
            ],
            'projects' => $rows,
            'templates' => $templates,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(ProjectRequest $request)
    {
        $project = $request->store();

        $this->createProjectForms($project);

        $project->load('projectSteps.forms');

        return $this->successResponse($project, Response::HTTP_CREATED);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $project = Project::with([
            'projectSteps.forms',
            'projectSteps.projectTemplateStep.forms',
            'projectTemplate',
        ])->findOrFail($id);

        return $this->successResponse($project);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        if ($request->is_permanent_delete) {
            DB::beginTransaction();

            $data = Project::withTrashed()->findOrFail($id);

            $data->forceDelete();

            DB::commit();
        } else {
            $data = Project::findOrFail($id);

            $data->delete();
        }

        return $this->successResponse('deleted data is successfull');
    }

    public function getByCode(Request $request)
    {
        $request->validate([
            'tenant_id' => 'required',
            'code' => 'required'
        ]);

        $data = Project::where('tenant_id', $request->tenant_id)
            ->where('code', $request->code)
            ->first();

        return $this->successResponse($data);
    }

    public function getCode(Request $request)
    {
        $request->validate(['tenant_id' => 'required|integer']);

        return $this->successResponse(
            Controller::getMasterCode($this->table_name, $this->prefix_name, $request->tenant_id, $request)
        );
    }

    public function getData(object $request)
    {
        $query = Project::query()
            ->with([
                'projectSteps' => fn($q) => $q->orderBy('order_no'),
                'projectTemplate',
            ])
            ->where('tenant_id', $request->tenant_id);

        if ($request->data_type == 'softdelete') $query->onlyTrashed();

        $keyword = $request->input('search.value');

        if ($keyword) {
            $query->where(function ($q) use ($keyword) {
                $q->where('code', 'like', "%{$keyword}%")
                    ->orWhere('name', 'like', "%{$keyword}%")
                    ->orWhere('desc', 'like', "%{$keyword}%");
            });
        }

        if ($request->filled('order_by') && $request->filled('sort_by')) {
            $query->orderBy($request->order_by, $request->sort_by);
        } else {
            $query->orderBy('created_at', 'desc');
        }

        return $query;
    }

    public function datatables(Request $request)
    {
        $query = $this->getData($request);

        // filter status: a = berjalan, l = selesai
        if ($request->status_filter === 'a') {
            $query->whereIn('status', ['draft', 'in progress', 'on hold']);
        } elseif ($request->status_filter === 'l') {
            $query->where('status', 'completed');
        }

        if ($request->has('order')) {
            $query->reorder();
        }

        $base = Project::query()->where('tenant_id', $request->tenant_id);

        return datatables()->eloquent($query)
            ->addColumn('steps_total', fn($row) => $row->projectSteps->count())
            ->addColumn('steps_done', fn($row) => $row->projectSteps->whereNotNull('ended_at')->count())
            ->addColumn('progress', function ($row) {
                $total = $row->projectSteps->count();

                return $total
                    ? (int) round($row->projectSteps->whereNotNull('ended_at')->count() / $total * 100)
                    : 0;
            })
            ->addColumn('last_step', function ($row) {
                $step = $row->projectSteps->first(fn($s) => is_null($s->ended_at))
                    ?? $row->projectSteps->last();

                return $step?->name;
            })
            ->with('summary', fn() => [
                'total' => (clone $base)->count(),
                'running' => (clone $base)->whereIn('status', ['in progress', 'on hold'])->count(),
                'done' => (clone $base)->where('status', 'completed')->count(),
            ])
            ->toJson();
    }

    public function finishStep(Request $request, string $id, string $stepId)
    {
        $project = Project::findOrFail($id);
        
        $step = $project->projectSteps()->findOrFail($stepId);

        $totalForm = $step->forms->count();

        $totalTemplateForm = $step->projectTemplateStep->forms->count();

        abort_if(
            $project->projectSteps()
                ->where('order_no', '<', $step->order_no)
                ->whereNull('ended_at')
                ->exists(),
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'Selesaikan step sebelumnya terlebih dahulu.',
        );

        abort_if(
            $totalForm < $totalTemplateForm,
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'Lengkapi semua form sebelum menyelesaikan step.',
        );

        $step->started_at ??= now();
        
        $step->ended_at = now();
        
        $step->save();

        $this->refreshProjectProgress($project);

        return $this->show($project->id);
    }

    public function reverseStep(Request $request, string $id, string $stepId)
    {
        $request->validate(['reversed_reason' => 'required|string|max:1000']);

        $project = Project::findOrFail($id);
        
        $step = $project->projectSteps()->findOrFail($stepId);

        abort_unless(
            $step->ended_at,
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'Step belum selesai.',
        );

        $step->ended_at = null;

        $step->reversed_at = now();

        $step->reversed_reason = $request->reversed_reason;

        $step->save();

        $this->refreshProjectProgress($project);

        return $this->show($project->id);
    }

    public function createForm(Request $request, string $id)
    {
        $project = Project::findOrFail($id);

        $this->createProjectForms($project, $request->step_id ?? null);

        return $this->show($project->id);
    }

    public function updateForm(Request $request, string $id, string $formId)
    {
        $project = Project::findOrFail($id);

        $returnRequest = (object) $this->performRequest('PUT', '/api/custom_forms/' . $formId, $request);

        if ($returnRequest->status() !== 200) {
            abort(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'Failed to update form.'
            );
        } else {
            $returnData = $returnRequest->data;

            DB::table('form_project_step')
                ->where('custom_form_id', $formId)
                ->update(['status' => $returnData->status]);
        }

        return $this->show($project->id);
    }

    public function unlockStep(Request $request, string $id, string $stepId)
    {
        $request->validate(['reason' => 'required|string|max:1000']);

        $project = Project::findOrFail($id);
        
        $step = $project->projectSteps()->findOrFail($stepId);
        
        abort_unless(
            $step->ended_at,
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'Step belum terkunci.',
        );

        $step->ended_at = null;
        
        $step->save();

        $this->refreshProjectProgress($project);

        return $this->show($project->id);
    }

    private function refreshProjectProgress(Project $project): void
    {
        $steps = $project->projectSteps()->orderBy('order_no')->get();
        
        $done = $steps->whereNotNull('ended_at')->count();
        
        $total = $steps->count();
        
        $nextStep = $steps->first(fn($step) => $step->ended_at === null);

        $project->progress = $total ? round($done / $total * 100) : 0;
        
        $project->current_step = $nextStep?->name ?? 'Completed';
        
        $project->status = $done === $total && $total > 0 ? 'completed' : 'in progress';
        
        $project->started_at ??= $steps->whereNotNull('started_at')->min('started_at');
        
        $project->ended_at = $project->status === 'completed' ? now() : null;
        
        $project->save();
    }

    private function createProjectForms(Project $project, $stepId = null): void
    {
        $this->baseUri = config('services.files.base_uri');

        $this->secret = config('services.files.secret');

        DB::beginTransaction();

        $projectSteps = $stepId ? $project->projectSteps()->where('id', $stepId)->get() : $project->projectSteps;

        foreach ($projectSteps as $step) {
            $projectTemplateStep = $step->projectTemplateStep;

            $formTemplates = $projectTemplateStep->forms;

            if ($step->forms->count() == 0) {
                foreach ($formTemplates as $formTemplate) {
                    $generateFormRequest = [
                        'tenant_id' => $project->tenant_id,
                        'form_template_id' => $formTemplate->form_template_id,
                        'source' => 'project_steps',
                        'source_id' => $step->id,
                    ];

                    $returnRequest = (object) $this->performRequest('POST', '/api/generate/form_templates', $generateFormRequest);
                    
                    if ($returnRequest->data->data && $returnRequest->status_code === 201) {
                        $step->forms()->create([
                            'form_template_id' => $formTemplate->form_template_id,
                            'custom_form_id' => $returnRequest->data->data->id,
                            'name' => $returnRequest->data->data->name,
                        ]);
                    } else {
                        DB::rollBack();
                        Log::error('Failed to generate form for project step: ' . $step->id . ' with error: ' . json_encode($returnRequest));
                        throw new \Exception('Failed to generate form for project step: ' . $step->id);
                    }
                }
            }
        }

        DB::commit();
    }
}
