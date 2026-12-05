<?php

namespace App\Http\Controllers\Admin;

use App\Actions\RecordActivity;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Support\SupportTicketController;
use App\Http\Requests\Admin\SaveProjectRequest;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ProjectController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Project::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'leader' => ['nullable', 'integer'],
        ]);

        $projects = Project::query()
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $like = '%'.addcslashes($search, '\\%_').'%';
                $query->where(fn (Builder $query) => $query->where('name', 'like', $like)->orWhere('description', 'like', $like));
            })
            ->when($filters['leader'] ?? null, fn (Builder $query, int $leaderId) => $query->where('project_leader_id', $leaderId))
            ->with(['leader', 'customers' => fn ($query) => $query->orderBy('name')])
            ->withCount(['customers', 'tickets'])
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.projects.index', [
            'projects' => $projects,
            'leaders' => User::query()->projectLeaders()->orderBy('name')->get(['id', 'name']),
            'stats' => [
                'projects' => Project::query()->count(),
                'leaders' => Project::query()->distinct('project_leader_id')->count('project_leader_id'),
                'customers' => DB::table('project_customer')->distinct('customer_id')->count('customer_id'),
                'tickets' => Ticket::query()->count(),
            ],
            'hasFilters' => collect($filters)->filter()->isNotEmpty(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Project::class);

        return view('admin.projects.create', $this->formOptions());
    }

    public function store(SaveProjectRequest $request, RecordActivity $recordActivity): RedirectResponse
    {
        $project = DB::transaction(function () use ($request): Project {
            $project = Project::query()->create($request->details());
            $project->customers()->sync($request->customerIds());

            return $project;
        });

        $recordActivity->handle(
            $request->user(),
            'project.created',
            "{$request->user()->name} created the {$project->name} project",
            $project,
        );

        return redirect()
            ->route('admin.projects.index')
            ->with('success', "Project “{$project->name}” created.");
    }

    public function edit(Project $project): View
    {
        Gate::authorize('update', $project);

        $project->load('customers:id');

        return view('admin.projects.edit', [
            'project' => $project,
            'selectedCustomerIds' => $project->customers->pluck('id')->all(),
            ...$this->formOptions(),
        ]);
    }

    public function update(SaveProjectRequest $request, Project $project, RecordActivity $recordActivity): RedirectResponse
    {
        $details = $request->details();
        $leaderChanged = $project->project_leader_id !== $details['project_leader_id'];

        DB::transaction(function () use ($project, $details, $request, $leaderChanged): void {
            $project->update($details);
            $project->customers()->sync($request->customerIds());

            if ($leaderChanged) {
                $project->tickets()
                    ->inStates(...SupportTicketController::ACTIVE_STATES)
                    ->update(['assigned_to' => $project->project_leader_id]);
            }
        });

        $recordActivity->handle(
            $request->user(),
            'project.updated',
            "{$request->user()->name} updated the {$project->name} project",
            $project,
        );

        return redirect()
            ->route('admin.projects.index')
            ->with('success', "Project “{$project->name}” updated.");
    }

    public function destroy(Request $request, Project $project, RecordActivity $recordActivity): RedirectResponse
    {
        Gate::authorize('delete', $project);

        if ($project->tickets()->withTrashed()->exists()) {
            return back()->with('error', "“{$project->name}” still has tickets and cannot be deleted.");
        }

        $name = $project->name;
        $project->delete();

        $recordActivity->handle(
            $request->user(),
            'project.deleted',
            "{$request->user()->name} deleted the {$name} project",
        );

        return redirect()
            ->route('admin.projects.index')
            ->with('success', "Project “{$name}” deleted.");
    }

    /**
     * @return array{leaders: Collection<int, User>, customers: Collection<int, User>}
     */
    protected function formOptions(): array
    {
        return [
            'leaders' => User::query()->projectLeaders()->orderBy('name')->get(['id', 'name', 'email', 'job_title']),
            'customers' => User::query()->customers()->with('department:id,name')->orderBy('name')->get(['id', 'name', 'email', 'department_id']),
        ];
    }
}
