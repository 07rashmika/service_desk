<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\LookupResource;
use App\Models\Project;
use App\Models\TicketCategory;
use App\Models\TicketPriority;
use App\Models\TicketStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LookupController extends Controller
{
    /**
     * The reference data a client needs to build forms and filters.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $projects = match (true) {
            $user->hasRole(RoleName::Admin) => Project::query()->orderBy('name')->get(['id', 'name']),
            $user->hasRole(RoleName::ProjectLeader) => $user->ledProjects()->orderBy('name')->get(['id', 'name']),
            default => $user->projects()->orderBy('name')->get(['projects.id', 'projects.name']),
        };

        return response()->json(['data' => [
            'projects' => $projects->map(fn (Project $project): array => ['id' => $project->id, 'name' => $project->name])->values(),
            'categories' => LookupResource::collection(TicketCategory::query()->active()->ordered()->get()),
            'priorities' => LookupResource::collection(TicketPriority::query()->ordered()->get()),
            'statuses' => LookupResource::collection(TicketStatus::query()->ordered()->get()),
        ]]);
    }
}
