<?php

namespace App\Http\Requests\Admin;

use App\Models\Project;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->editedProject();

        return $project
            ? $this->user()->can('update', $project)
            : $this->user()->can('create', Project::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120', Rule::unique(Project::class)->ignore($this->editedProject())],
            'description' => ['nullable', 'string', 'max:2000'],
            'project_leader_id' => [
                'required',
                'integer',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! User::query()->projectLeaders()->whereKey($value)->exists()) {
                        $fail('Choose an active project leader.');
                    }
                },
            ],
            'customers' => ['required', 'array', 'min:1'],
            'customers.*' => [
                'required',
                'integer',
                'distinct',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! User::query()->customers()->whereKey($value)->exists()) {
                        $fail('Choose active customers only.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'project_leader_id' => 'project leader',
            'customers' => 'customers',
            'customers.*' => 'customer',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'project_leader_id.required' => 'Please select a project leader.',
            'customers.required' => 'Select at least one customer for this project.',
            'customers.min' => 'Select at least one customer for this project.',
        ];
    }

    /**
     * @return array{name: string, description: ?string, project_leader_id: int}
     */
    public function details(): array
    {
        $validated = $this->safe()->only(['name', 'description', 'project_leader_id']);

        return [
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'project_leader_id' => (int) $validated['project_leader_id'],
        ];
    }

    /**
     * @return array<int, int>
     */
    public function customerIds(): array
    {
        return array_values(array_unique(array_map('intval', $this->validated('customers'))));
    }

    protected function editedProject(): ?Project
    {
        $project = $this->route('project');

        return $project instanceof Project ? $project : null;
    }
}
