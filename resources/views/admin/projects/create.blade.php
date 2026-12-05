<x-layouts.app title="New project">
    <div class="flex flex-col gap-2">
        <nav class="flex items-center gap-1.5 text-label text-slate-500" aria-label="Breadcrumb">
            <a href="{{ route('admin.projects.index') }}" class="hover:text-slate-900">Projects</a>
            <x-ui.icon name="chevron_right" class="text-[16px]" />
            <span class="text-slate-900">New project</span>
        </nav>
        <x-ui.page-header title="New project"
            description="Every project requires one project leader and at least one customer." />
    </div>

    <x-ui.card class="max-w-3xl">
        <form method="POST" action="{{ route('admin.projects.store') }}" class="flex flex-col gap-6">
            @csrf

            @include('admin.projects.form-fields', [
                'project' => null,
                'leaders' => $leaders,
                'customers' => $customers,
                'selectedCustomerIds' => old('customers', []),
            ])

            <div class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-200 pt-5">
                <x-ui.button variant="ghost" :href="route('admin.projects.index')">Cancel</x-ui.button>
                <x-ui.button type="submit" icon="add">Create project</x-ui.button>
            </div>
        </form>
    </x-ui.card>
</x-layouts.app>
