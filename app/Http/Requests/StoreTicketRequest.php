<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketPriority;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreTicketRequest extends FormRequest
{
    public const MAX_ATTACHMENTS = 5;

    public const MAX_ATTACHMENT_KB = 5120;

    /**
     * File types people can attach to tickets and replies.
     *
     * @var array<int, string>
     */
    public const ATTACHMENT_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'pdf', 'txt', 'log'];

    protected ?int $resolvedProjectId = null;

    public function authorize(): bool
    {
        return $this->user()->can('create', Ticket::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'project_id' => ['nullable', 'integer', Rule::exists(Project::class, 'id')],
            'title' => ['required', 'string', 'min:10', 'max:200'],
            'category_id' => ['required', 'integer', Rule::exists(TicketCategory::class, 'id')->where('is_active', true)],
            'priority_id' => ['required', 'integer', Rule::exists(TicketPriority::class, 'id')],
            'description' => ['required', 'string', 'min:20', 'max:5000'],
            'requester_id' => [
                Rule::prohibitedIf(fn (): bool => $this->user()->cannot('createOnBehalf', Ticket::class)),
                'nullable',
                'integer',
                Rule::exists(User::class, 'id')->where('is_active', true),
            ],
            ...self::attachmentRules(),
        ];
    }

    /**
     * Enforce project membership rules for the ticket's requester:
     * - 0 projects: blocked, must contact an admin
     * - 1 project: automatically attached unless an unauthorized project was submitted
     * - multiple projects: project_id is required and must belong to the requester
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['requester_id', 'project_id'])) {
                    return;
                }

                $requester = $this->requester();
                $projectIds = $requester->projects()->orderBy('projects.id')->pluck('projects.id');

                if ($projectIds->isEmpty()) {
                    $message = $requester->is($this->user())
                        ? 'You are not assigned to any project yet. Please contact an administrator.'
                        : "{$requester->name} is not assigned to any project yet.";

                    $validator->errors()->add('project_id', $message);

                    return;
                }

                if ($projectIds->count() === 1) {
                    $soleProjectId = (int) $projectIds->first();

                    if ($this->filled('project_id') && (int) $this->input('project_id') !== $soleProjectId) {
                        $validator->errors()->add('project_id', 'You do not belong to the selected project.');

                        return;
                    }

                    $this->resolvedProjectId = $soleProjectId;

                    return;
                }

                if (! $this->filled('project_id')) {
                    $validator->errors()->add('project_id', 'Please choose a project.');

                    return;
                }

                $requestedProjectId = (int) $this->input('project_id');

                if (! $projectIds->contains($requestedProjectId)) {
                    $validator->errors()->add('project_id', 'You do not belong to the selected project.');

                    return;
                }

                $this->resolvedProjectId = $requestedProjectId;
            },
        ];
    }

    /**
     * Validation rules for the optional `attachments[]` upload field.
     *
     * @return array<string, array<int, string>>
     */
    public static function attachmentRules(): array
    {
        $extensions = implode(',', self::ATTACHMENT_EXTENSIONS);

        return [
            'attachments' => ['nullable', 'array', 'max:'.self::MAX_ATTACHMENTS],
            'attachments.*' => [
                'file',
                'max:'.self::MAX_ATTACHMENT_KB,
                'extensions:'.$extensions,
                'mimes:png,jpg,jpeg,gif,webp,pdf,txt',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'project_id' => 'project',
            'category_id' => 'category',
            'priority_id' => 'priority',
            'requester_id' => 'requester',
            'attachments.*' => 'attachment',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.min' => 'Please give a more descriptive summary (at least :min characters).',
            'description.min' => 'Please describe the problem in a bit more detail (at least :min characters).',
            'attachments.max' => 'You can attach up to :max files.',
        ];
    }

    /**
     * The person the ticket is for: the chosen requester when staff log it for
     * someone else, otherwise the signed-in user.
     */
    public function requester(): User
    {
        return $this->filled('requester_id')
            ? User::query()->findOrFail($this->validated('requester_id'))
            : $this->user();
    }

    /**
     * The validated (or auto-selected) project id for the ticket.
     */
    public function resolvedProjectId(): int
    {
        if ($this->resolvedProjectId !== null) {
            return $this->resolvedProjectId;
        }

        return (int) $this->validated('project_id');
    }
}
