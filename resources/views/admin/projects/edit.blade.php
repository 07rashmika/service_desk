<x-layouts.app :title="'Edit '.$project->name">
    <div class="flex flex-col gap-2">
        <nav class="flex items-center gap-1.5 text-label text-slate-500" aria-label="Breadcrumb">
            <a href="{{ route('admin.projects.index') }}" class="hover:text-slate-900">Projects</a>
            <x-ui.icon name="chevron_right" class="text-[16px]" />
            <span class="text-slate-900">{{ $project->name }}</span>
        </nav>
        <x-ui.page-header :title="'Edit '.$project->name"
            description="Update the project details, reassign its project leader, or manage participating customers." />
    </div>

    <x-ui.card class="max-w-3xl">
        <form method="POST" action="{{ route('admin.projects.update', $project) }}" class="flex flex-col gap-6">
            @csrf
            @method('PUT')

            @include('admin.projects.form-fields', [
                'project' => $project,
                'leaders' => $leaders,
                'customers' => $customers,
                'selectedCustomerIds' => old('customers', $selectedCustomerIds),
            ])

            <div class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-200 pt-5">
                <x-ui.button variant="ghost" :href="route('admin.projects.index')">Cancel</x-ui.button>
                <x-ui.button type="submit" icon="save">Save changes</x-ui.button>
            </div>
        </form>
    </x-ui.card>
</x-layouts.app>
