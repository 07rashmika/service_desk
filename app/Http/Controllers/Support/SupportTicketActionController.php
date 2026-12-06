<?php

namespace App\Http\Controllers\Support;

use App\Actions\Tickets\AskRequesterForInfo;
use App\Actions\Tickets\ResolveTicket;
use App\Actions\Tickets\TransitionTicket;
use App\Actions\Tickets\UpdateTicketTriage;
use App\Enums\TicketState;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkTicketActionRequest;
use App\Http\Requests\ResolveTicketRequest;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketPriority;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * What project leaders do with a ticket: start work, ask the requester, triage, resolve it.
 */
class SupportTicketActionController extends Controller
{
    public function start(Request $request, Ticket $ticket, TransitionTicket $transitionTicket): RedirectResponse
    {
        Gate::authorize('changeStatus', [$ticket, TicketState::InProgress]);

        $transitionTicket->handle($ticket, TicketState::InProgress, $request->user());

        return redirect()
            ->route('support.tickets.show', $ticket)
            ->with('success', "{$ticket->reference} is now in progress.");
    }

    public function askRequester(Request $request, Ticket $ticket, AskRequesterForInfo $askRequester): RedirectResponse
    {
        Gate::authorize('changeStatus', [$ticket, TicketState::WaitingForUser]);

        $validated = $request->validateWithBag('askRequester', [
            'question' => ['required', 'string', 'max:5000'],
        ]);

        $askRequester->handle($ticket, $request->user(), $validated['question']);

        return redirect()
            ->route('support.tickets.show', $ticket)
            ->with('success', "Question sent. The ticket is waiting for {$ticket->creator->name}'s reply.");
    }

    public function resolve(ResolveTicketRequest $request, Ticket $ticket, ResolveTicket $resolveTicket): RedirectResponse
    {
        $resolveTicket->handle($ticket, $request->validated('solution'), $request->user());

        return redirect()
            ->route('support.tickets.show', $ticket)
            ->with('success', "{$ticket->reference} is resolved. The requester can now confirm the fix.");
    }

    public function triage(Request $request, Ticket $ticket, UpdateTicketTriage $updateTriage): RedirectResponse
    {
        Gate::authorize('triage', $ticket);

        $validated = $request->validateWithBag('triage', [
            'category_id' => ['required', 'integer', Rule::exists(TicketCategory::class, 'id')],
            'priority_id' => ['required', 'integer', Rule::exists(TicketPriority::class, 'id')],
        ]);

        $updateTriage->handle($ticket, (int) $validated['category_id'], (int) $validated['priority_id'], $request->user());

        return redirect()
            ->route('support.tickets.show', $ticket)
            ->with('success', 'Ticket details updated.');
    }

    /**
     * Apply priority triage to the tickets selected in the queue. Tickets the action
     * doesn't apply to are skipped and counted.
     */
    public function bulk(BulkTicketActionRequest $request, UpdateTicketTriage $updateTriage): RedirectResponse
    {
        $user = $request->user();
        $tickets = Ticket::query()->with(['project', 'status', 'category', 'priority'])->findMany($request->validated('tickets'));
        $updated = 0;

        foreach ($tickets as $ticket) {
            if ($user->can('triage', $ticket)) {
                $updateTriage->handle($ticket, $ticket->category_id, (int) $request->validated('priority_id'), $user);
                $updated++;
            }
        }

        $skipped = $tickets->count() - $updated;
        $message = "Updated the priority of {$updated} ".str('ticket')->plural($updated).'.';

        if ($skipped > 0) {
            $message .= " {$skipped} skipped because ".($skipped === 1 ? "it wasn't" : "they weren't").' eligible.';
        }

        return back()->with($updated > 0 ? 'success' : 'error', $message);
    }
}
