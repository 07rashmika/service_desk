<?php

namespace App\Http\Controllers\Support;

use App\Enums\RoleName;
use App\Enums\TicketState;
use App\Http\Controllers\Concerns\PresentsTicketActivity;
use App\Http\Controllers\Controller;
use App\Models\Builders\TicketBuilder;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketPriority;
use App\Models\TicketStatus;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The project leader's ticket queue and the support view of a ticket.
 */
class SupportTicketController extends Controller
{
    use PresentsTicketActivity;

    /**
     * Tickets that are still being worked on.
     *
     * @var array<int, TicketState>
     */
    public const ACTIVE_STATES = [TicketState::Open, TicketState::Assigned, TicketState::InProgress, TicketState::WaitingForUser];

    /**
     * Created-date filter options, in days.
     *
     * @var array<int, array{label: string, days: int}>
     */
    protected const PERIODS = [
        '1' => ['label' => 'Last 24 hours', 'days' => 1],
        '7' => ['label' => 'Last 7 days', 'days' => 7],
        '30' => ['label' => 'Last 30 days', 'days' => 30],
        '90' => ['label' => 'Last 90 days', 'days' => 90],
    ];

    /**
     * Sortable columns and their default direction.
     *
     * @var array<string, string>
     */
    protected const SORTS = ['due' => 'asc', 'created' => 'desc', 'priority' => 'desc'];

    public function index(Request $request): View
    {
        return $this->queue($request, $request->query('tab'));
    }

    public function show(Request $request, Ticket $ticket): View
    {
        Gate::authorize('viewQueue', Ticket::class);
        Gate::authorize('view', $ticket);

        $this->loadTicketActivity($ticket, $request->user()->can('viewInternalNotes', $ticket));

        return view('support.tickets.show', [
            'ticket' => $ticket,
            'timeline' => $this->timeline($ticket),
            'steps' => $this->workflowSteps($ticket),
            'requesterTicketCount' => Ticket::query()->reportedBy($ticket->creator)->count(),
            'categories' => TicketCategory::query()->ordered()->get(['id', 'name', 'is_active']),
            'priorities' => TicketPriority::query()->ordered()->get(['id', 'name']),
        ]);
    }

    protected function queue(Request $request, ?string $requestedTab): View
    {
        Gate::authorize('viewQueue', Ticket::class);

        $user = $request->user();
        $tabs = $this->tabFilters();
        $activeTab = array_key_exists((string) $requestedTab, $tabs) ? $requestedTab : 'open';
        [$sort, $direction] = $this->sortFor($request, $activeTab);
        $isAdmin = $user->hasRole(RoleName::Admin);

        $scopedQuery = fn (): TicketBuilder => Ticket::query()
            ->when(! $isAdmin, fn (TicketBuilder $query) => $query->forProjectsLedBy($user));

        $tickets = $scopedQuery()
            ->tap($tabs[$activeTab]['filter'])
            ->search($request->query('search'))
            ->when($request->integer('project'), fn (Builder $query, int $projectId) => $query->where('project_id', $projectId))
            ->when($request->integer('status'), fn (Builder $query, int $statusId) => $query->where('status_id', $statusId))
            ->when($request->integer('priority'), fn (Builder $query, int $priorityId) => $query->where('priority_id', $priorityId))
            ->when($request->integer('category'), fn (Builder $query, int $categoryId) => $query->where('category_id', $categoryId))
            ->when(self::PERIODS[$request->query('period')] ?? null, fn (Builder $query, array $period) => $query->where('created_at', '>=', now()->subDays($period['days'])))
            ->tap(fn (Builder $query) => $this->applySort($query, $sort, $direction))
            ->orderByDesc('id')
            ->with(['project', 'status', 'priority', 'category', 'assignee', 'creator.department'])
            ->paginate(25)
            ->withQueryString();

        $projects = $isAdmin
            ? Project::query()->orderBy('name')->get(['id', 'name'])
            : $user->ledProjects()->orderBy('name')->get(['id', 'name']);

        return view('support.tickets.index', [
            'tickets' => $tickets,
            'tabs' => collect($tabs)->map(fn (array $tab, string $key): array => [
                'label' => $tab['label'],
                'href' => route('support.tickets.index', ['tab' => $key]),
                'count' => $scopedQuery()->tap($tab['filter'])->count(),
                'active' => $key === $activeTab,
                'alert' => $key === 'overdue',
            ])->values()->all(),
            'activeTab' => $activeTab,
            'sort' => $sort,
            'direction' => $direction,
            'projects' => $projects,
            'statuses' => TicketStatus::query()->ordered()->get(['id', 'name']),
            'priorities' => TicketPriority::query()->ordered()->get(['id', 'name']),
            'categories' => TicketCategory::query()->ordered()->get(['id', 'name']),
            'periods' => self::PERIODS,
            'hasFilters' => $request->hasAny(['search', 'project', 'status', 'priority', 'category', 'period'])
                && collect($request->only(['search', 'project', 'status', 'priority', 'category', 'period']))->filter()->isNotEmpty(),
        ]);
    }

    /**
     * The queue tabs, each with the query constraint it applies.
     *
     * @return array<string, array{label: string, filter: Closure(TicketBuilder): TicketBuilder}>
     */
    protected function tabFilters(): array
    {
        $active = self::ACTIVE_STATES;

        return [
            'open' => ['label' => 'All open', 'filter' => fn (TicketBuilder $query) => $query->inStates(...$active)],
            'overdue' => ['label' => 'Overdue', 'filter' => fn (TicketBuilder $query) => $query->overdue()],
            'resolved' => ['label' => 'Resolved', 'filter' => fn (TicketBuilder $query) => $query->inStates(TicketState::Resolved)],
            'closed' => ['label' => 'Closed', 'filter' => fn (TicketBuilder $query) => $query->inStates(TicketState::Closed)],
            'all' => ['label' => 'All tickets', 'filter' => fn (TicketBuilder $query) => $query],
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function sortFor(Request $request, string $tab): array
    {
        $defaultSort = in_array($tab, ['resolved', 'closed', 'all'], true) ? 'created' : 'due';
        $sort = array_key_exists((string) $request->query('sort'), self::SORTS) ? $request->query('sort') : $defaultSort;
        $direction = in_array($request->query('direction'), ['asc', 'desc'], true) ? $request->query('direction') : self::SORTS[$sort];

        return [$sort, $direction];
    }

    /**
     * @param  Builder<Ticket>  $query
     */
    protected function applySort(Builder $query, string $sort, string $direction): void
    {
        match ($sort) {
            // Tickets without a deadline go last whichever way the list is sorted.
            'due' => $query->orderByRaw('due_at is null')->orderBy('due_at', $direction),
            'priority' => $query->orderBy(
                TicketPriority::query()->select('level')->whereColumn('ticket_priorities.id', 'tickets.priority_id'),
                $direction,
            )->orderByRaw('due_at is null')->orderBy('due_at'),
            default => $query->orderBy('created_at', $direction),
        };
    }
}
