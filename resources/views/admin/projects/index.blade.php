<x-layouts.app title="Projects">
    <x-ui.page-header eyebrow="Management" title="Projects"
        description="Manage projects, assign each project's leader, and control which customers belong to each project.">
        <x-slot:actions>
            <x-ui.button icon="add" :href="route('admin.projects.create')">New project</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
        <x-ui.stat-card label="Projects" :value="$stats['projects']" icon="folder_managed" />
        <x-ui.stat-card label="Active leaders" :value="$stats['leaders']" icon="engineering" />
        <x-ui.stat-card label="Assigned customers" :value="$stats['customers']" icon="group" />
        <x-ui.stat-card label="Project tickets" :value="$stats['tickets']" icon="confirmation_number" />
    </div>

    <form method="GET" action="{{ route('admin.projects.index') }}" class="flex flex-col gap-3 rounded-lg border border-slate-200 bg-white p-4 lg:flex-row lg:items-center">
        <div class="lg:flex-1">
            <label for="search" class="sr-only">Search projects</label>
            <x-ui.input name="search" type="search" icon="search" :value="request('search')" placeholder="Search by project name or description" />
        </div>
        <div class="lg:w-56">
            <label for="leader" class="sr-only">Project leader</label>
            <x-ui.select name="leader" onchange="this.form.requestSubmit()">
                <option value="">All project leaders</option>
                @foreach ($leaders as $leader)
                    <option value="{{ $leader->id }}" @selected(request('leader') == $leader->id)>{{ $leader->name }}</option>
                @endforeach
            </x-ui.select>
        </div>
        <div class="flex items-center gap-2">
            <x-ui.button type="submit" variant="secondary" icon="filter_list">Apply</x-ui.button>
            @if ($hasFilters)
                <x-ui.button variant="ghost" icon="close" :href="route('admin.projects.index')">Clear</x-ui.button>
            @endif
        </div>
    </form>

    @if ($projects->isEmpty())
        <x-ui.card :padding="false">
            @if ($hasFilters)
                <x-ui.empty-state icon="search_off" title="No projects match" description="Try a different search term or clear your filters.">
                    <x-ui.button variant="secondary" :href="route('admin.projects.index')">Clear filters</x-ui.button>
                </x-ui.empty-state>
            @else
                <x-ui.empty-state icon="folder_managed" title="No projects yet"
                    description="Create a project with a project leader and at least one customer so tickets can be routed directly.">
                    <x-ui.button icon="add" :href="route('admin.projects.create')">New project</x-ui.button>
                </x-ui.empty-state>
            @endif
        </x-ui.card>
    @else
        <x-ui.table>
            <x-slot:head>
                <x-ui.table.heading>Project</x-ui.table.heading>
                <x-ui.table.heading>Project leader</x-ui.table.heading>
                <x-ui.table.heading>Customers</x-ui.table.heading>
                <x-ui.table.heading>Tickets</x-ui.table.heading>
                <x-ui.table.heading class="w-32"><span class="sr-only">Actions</span></x-ui.table.heading>
            </x-slot:head>

            @foreach ($projects as $project)
                <tr class="transition-colors hover:bg-slate-50">
                    <x-ui.table.cell class="min-w-64">
                        <a href="{{ route('admin.projects.edit', $project) }}" class="font-medium text-slate-900 hover:text-primary-700">
                            {{ $project->name }}
                        </a>
                        @if ($project->description)
                            <p class="line-clamp-1 text-xs text-slate-500">{{ $project->description }}</p>
                        @endif
                    </x-ui.table.cell>
                    <x-ui.table.cell class="whitespace-nowrap">
                        <span class="flex items-center gap-2">
                            <x-ui.avatar :name="$project->leader->name" size="sm" />
                            <span>
                                <span class="block font-medium text-slate-900">{{ $project->leader->name }}</span>
                                @if ($project->leader->job_title)
                                    <span class="block text-xs text-slate-500">{{ $project->leader->job_title }}</span>
                                @endif
                            </span>
                        </span>
                    </x-ui.table.cell>
                    <x-ui.table.cell>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <x-ui.badge color="primary">{{ $project->customers_count }} {{ str('customer')->plural($project->customers_count) }}</x-ui.badge>
                            @if ($project->customers->isNotEmpty())
                                <span class="text-xs text-slate-500">
                                    {{ $project->customers->take(2)->pluck('name')->implode(', ') }}@if ($project->customers_count > 2), +{{ $project->customers_count - 2 }} more @endif
                                </span>
                            @endif
                        </div>
                    </x-ui.table.cell>
                    <x-ui.table.cell class="font-mono text-xs tabular-nums text-slate-600">
                        {{ $project->tickets_count }}
                    </x-ui.table.cell>
                    <x-ui.table.cell>
                        <div class="flex justify-end gap-1">
                            <x-ui.button size="sm" variant="ghost" icon="edit" :href="route('admin.projects.edit', $project)">Edit</x-ui.button>
                            <form method="POST" action="{{ route('admin.projects.destroy', $project) }}"
                                onsubmit="return confirm({{ \Illuminate\Support\Js::from('Delete the '.$project->name.' project?') }})">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded-lg p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600 disabled:opacity-40"
                                    title="{{ $project->tickets_count > 0 ? 'Projects with existing tickets cannot be deleted' : 'Delete' }}"
                                    @disabled($project->tickets_count > 0)>
                                    <span class="sr-only">Delete {{ $project->name }}</span>
                                    <x-ui.icon name="delete" class="text-[18px]" />
                                </button>
                            </form>
                        </div>
                    </x-ui.table.cell>
                </tr>
            @endforeach

            @if ($projects->hasPages())
                <x-slot:footer>{{ $projects->links() }}</x-slot:footer>
            @endif
        </x-ui.table>
    @endif
</x-layouts.app>
