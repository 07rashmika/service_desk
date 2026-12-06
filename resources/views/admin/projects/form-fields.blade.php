@php
    $selectedIds = array_map('intval', $selectedCustomerIds ?? []);
    $allCustomerIds = $customers->pluck('id')->all();
@endphp

<x-ui.field label="Project name" for="name" required :error="$errors->first('name')">
    <x-ui.input name="name" :value="old('name', $project?->name)" maxlength="120" required autofocus
        placeholder="e.g. Customer Portal Refresh" />
</x-ui.field>

<x-ui.field label="Description" for="description" :error="$errors->first('description')"
    hint="Optional summary of the project scope so admins and staff can identify it easily.">
    <x-ui.textarea name="description" rows="3" maxlength="2000"
        placeholder="Short overview of what this project covers…">{{ old('description', $project?->description) }}</x-ui.textarea>
</x-ui.field>

<x-ui.field label="Project leader" for="project_leader_id" required :error="$errors->first('project_leader_id')"
    hint="Tickets submitted in this project are routed directly to this leader.">
    <x-ui.select name="project_leader_id" required>
        <option value="" disabled @selected(! old('project_leader_id', $project?->project_leader_id))>Choose a project leader…</option>
        @foreach ($leaders as $leader)
            <option value="{{ $leader->id }}" @selected((int) old('project_leader_id', $project?->project_leader_id) === $leader->id)>
                {{ $leader->name }}{{ $leader->job_title ? ' — '.$leader->job_title : '' }}
            </option>
        @endforeach
    </x-ui.select>
</x-ui.field>

<x-ui.field label="Customers" for="customers-search" required :error="$errors->first('customers') ?: $errors->first('customers.*')"
    hint="Select at least one customer. Customers can belong to multiple projects.">
    @if ($customers->isEmpty())
        <x-ui.alert type="warning" title="No active customers available">
            Create or activate at least one Customer account under <a href="{{ route('admin.users.index') }}" class="font-medium underline">Users</a> first.
        </x-ui.alert>
    @else
        <div x-data="customerPicker({ initial: @js($selectedIds), allIds: @js($allCustomerIds) })"
            class="flex flex-col gap-3 rounded-lg border border-slate-200 bg-slate-50/50 p-4">
            <div class="flex flex-wrap items-center gap-2">
                <div class="min-w-48 flex-1">
                    <x-ui.input id="customers-search" name="customers_search" type="search" icon="search"
                        x-model="search" placeholder="Filter customers by name or email…" autocomplete="off" />
                </div>
                <span class="rounded-full bg-white px-2.5 py-1 font-mono text-xs font-medium text-slate-600 ring-1 ring-slate-200">
                    <span x-text="selected.length"></span> selected
                </span>
                <x-ui.button type="button" size="sm" variant="ghost" x-on:click="selectAll()">Select all</x-ui.button>
                <x-ui.button type="button" size="sm" variant="ghost" x-on:click="clearAll()">Clear</x-ui.button>
            </div>

            <div class="grid max-h-64 grid-cols-1 gap-2 overflow-y-auto pr-1 sm:grid-cols-2">
                @foreach ($customers as $customer)
                    <label x-show="isVisible(@js($customer->name.' '.$customer->email.' '.($customer->department?->name ?? '')))"
                        class="flex cursor-pointer items-start gap-3 rounded-lg border border-slate-200 bg-white p-3 transition-colors hover:border-slate-300 has-checked:border-primary-600 has-checked:bg-primary-50/40">
                        <input type="checkbox" name="customers[]" value="{{ $customer->id }}"
                            x-model.number="selected"
                            @checked(in_array($customer->id, $selectedIds, true))
                            class="mt-0.5 size-4 shrink-0 cursor-pointer rounded border-slate-300 accent-primary-600">
                        <span class="min-w-0">
                            <span class="block truncate text-label font-medium text-slate-900">{{ $customer->name }}</span>
                            <span class="block truncate text-xs text-slate-500">
                                {{ $customer->email }}{{ $customer->department ? ' · '.$customer->department->name : '' }}
                            </span>
                        </span>
                    </label>
                @endforeach
            </div>
        </div>
    @endif
</x-ui.field>
