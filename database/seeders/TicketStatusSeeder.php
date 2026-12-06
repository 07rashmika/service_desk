<?php

namespace Database\Seeders;

use App\Enums\TicketState;
use App\Models\Ticket;
use App\Models\TicketStatus;
use Illuminate\Database\Seeder;

class TicketStatusSeeder extends Seeder
{
    /**
     * One status row per workflow state. Existing rows are left untouched so
     * names and colours changed by an admin survive a re-run.
     */
    public function run(): void
    {
        $assignedId = TicketStatus::query()->where('slug', 'assigned')->value('id');
        $openId = TicketStatus::query()->where('slug', TicketState::Open->value)->value('id');

        if ($assignedId !== null && $openId !== null) {
            Ticket::withTrashed()->where('status_id', $assignedId)->update(['status_id' => $openId]);
        }

        if ($assignedId !== null) {
            TicketStatus::query()->whereKey($assignedId)->delete();
        }

        foreach (TicketState::cases() as $state) {
            TicketStatus::query()->firstOrCreate(
                ['slug' => $state],
                [
                    'name' => $state->label(),
                    'color' => $state->defaultColor(),
                    'sort_order' => $state->sortOrder(),
                    'is_final' => $state->isFinal(),
                ],
            );
        }
    }
}
