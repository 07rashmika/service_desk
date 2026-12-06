@php
    $greeting = match (true) {
        now()->hour < 12 => 'Good morning',
        now()->hour < 18 => 'Good afternoon',
        default => 'Good evening',
    };
    $maxResolved = max(1, collect($resolvedPerDay)->max('count'));
    $resolvedThisWeek = collect($resolvedPerDay)->sum('count');
@endphp

<x-layouts.app title="Dashboard">
    <x-ui.page-header :eyebrow="$user->primaryRole()?->label().' · Project view'"
        :title="$greeting.', '.str($user->name)->before(' ')"
        description="Your projects and the tickets routed to you.">
        <x-slot:actions>
            <x-ui.button :href="route('support.tickets.index')" icon="confirmation_number">Open ticket queue</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
        <x-ui.stat-card label="My projects" :value="$stats['projects']" icon="folder_managed">
            Projects you lead
        </x-ui.stat-card>
        <x-ui.stat-card label="Active tickets" :value="$stats['mine']" icon="confirmation_number" :href="route('support.tickets.index')">
            Across your projects
        </x-ui.stat-card>
        <x-ui.stat-card label="Due today" :value="$stats['dueToday']" icon="schedule"
            :tone="$stats['dueToday'] > 0 ? 'warning' : 'default'" :href="route('support.tickets.index', ['sort' => 'due'])">
            Of your tickets
        </x-ui.stat-card>
        <x-ui.stat-card label="My overdue" :value="$stats['overdue']" icon="warning"
            :tone="$stats['overdue'] > 0 ? 'danger' : 'success'" :href="route('support.tickets.index', ['tab' => 'overdue'])">
            {{ $stats['overdue'] > 0 ? 'Past the SLA deadline' : 'None of yours are overdue' }}
        </x-ui.stat-card>
    </div>

    <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-5">
        <x-ui.card title="Active project tickets" description="Most urgent deadline first" :padding="false" class="xl:col-span-3">
            <x-slot:actions>
                <a href="{{ route('support.tickets.index') }}" class="text-label font-medium text-primary-600 hover:text-primary-700">View all</a>
            </x-slot:actions>

            @forelse ($myTickets as $ticket)
                <a href="{{ route('support.tickets.show', $ticket) }}"
                    @class(['flex flex-col gap-2 border-b border-slate-100 px-5 py-3.5 last:border-b-0 hover:bg-slate-50 sm:flex-row sm:items-center sm:gap-4', 'bg-red-50/50' => $ticket->due_at?->isPast() && $ticket->state() !== \App\Enums\TicketState::WaitingForUser])>
                    <div class="flex min-w-0 flex-1 items-start gap-3">
                        <x-ui.ticket-ref>{{ $ticket->reference }}</x-ui.ticket-ref>
                        <div class="min-w-0">
                            <p class="truncate font-medium text-slate-900">{{ $ticket->title }}</p>
                            <p class="truncate text-xs text-slate-500">
                                @if ($ticket->project)
                                    <span class="font-medium text-slate-600">{{ $ticket->project->name }}</span> ·
                                @endif
                                {{ $ticket->creator->name }} · {{ $ticket->category->name }}
                            </p>
                        </div>
                    </div>
                    <div class="flex shrink-0 flex-wrap items-center gap-2 pl-[5.5rem] sm:pl-0">
                        <x-ticket.priority-badge :priority="$ticket->priority" />
                        <x-ticket.status-badge :status="$ticket->status" />
                        <x-ticket.sla :ticket="$ticket" />
                    </div>
                </a>
            @empty
                <x-ui.empty-state icon="task_alt" title="No active tickets"
                    description="Tickets submitted in your projects will appear here automatically." />
            @endforelse
        </x-ui.card>

        <div class="flex flex-col gap-6 xl:col-span-2">
            <x-ui.card title="My projects" :description="$ledProjects->count().' '.str('project')->plural($ledProjects->count()).' assigned to you'" :padding="false">
                @forelse ($ledProjects as $project)
                    <a href="{{ route('support.tickets.index', ['project' => $project->id]) }}"
                        class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3.5 last:border-b-0 hover:bg-slate-50">
                        <div class="min-w-0">
                            <p class="truncate text-label font-medium text-slate-900">{{ $project->name }}</p>
                            <p class="text-xs text-slate-500">{{ $project->customers_count }} {{ str('customer')->plural($project->customers_count) }}</p>
                        </div>
                        <x-ui.badge :color="$project->active_tickets_count > 0 ? 'primary' : 'slate'">
                            {{ $project->active_tickets_count }} open
                        </x-ui.badge>
                    </a>
                @empty
                    <x-ui.empty-state icon="folder_managed" title="No projects assigned"
                        description="Ask a system admin to assign you as a project leader." />
                @endforelse
            </x-ui.card>

            <x-ui.card title="My resolved tickets" :description="$resolvedThisWeek.' in the last 7 days'">
                <div class="flex h-36 items-end gap-2" role="img" aria-label="Tickets you resolved per day over the last 7 days">
                    @foreach ($resolvedPerDay as $day)
                        <div class="flex h-full flex-1 flex-col items-center justify-end gap-1.5" title="{{ $day['date'] }}: {{ $day['count'] }} resolved">
                            <span class="font-mono text-xs tabular-nums text-slate-500">{{ $day['count'] }}</span>
                            <span class="flex w-full flex-1 items-end">
                                <span @class(['w-full rounded-t', 'bg-primary-600' => $day['isToday'], 'bg-primary-200' => ! $day['isToday']])
                                    style="height: {{ max(4, round($day['count'] / $maxResolved * 100)) }}%"></span>
                            </span>
                            <span @class(['text-xs', 'font-semibold text-primary-700' => $day['isToday'], 'text-slate-500' => ! $day['isToday']])>{{ $day['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            </x-ui.card>
        </div>
    </div>
</x-layouts.app>
