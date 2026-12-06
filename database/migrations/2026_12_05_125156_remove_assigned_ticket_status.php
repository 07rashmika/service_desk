<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $assignedId = DB::table('ticket_statuses')->where('slug', 'assigned')->value('id');
        $openId = DB::table('ticket_statuses')->where('slug', 'open')->value('id');

        if ($assignedId !== null && $openId !== null) {
            DB::table('tickets')->where('status_id', $assignedId)->update(['status_id' => $openId]);
        }

        if ($assignedId !== null) {
            DB::table('ticket_statuses')->where('id', $assignedId)->delete();
        }

        foreach (['open' => 1, 'in_progress' => 2, 'waiting_for_user' => 3, 'resolved' => 4, 'closed' => 5] as $slug => $order) {
            DB::table('ticket_statuses')->where('slug', $slug)->update(['sort_order' => $order]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['in_progress' => 3, 'waiting_for_user' => 4, 'resolved' => 5, 'closed' => 6] as $slug => $order) {
            DB::table('ticket_statuses')->where('slug', $slug)->update(['sort_order' => $order]);
        }

        if (DB::table('ticket_statuses')->where('slug', 'assigned')->doesntExist()) {
            DB::table('ticket_statuses')->insert([
                'name' => 'Assigned',
                'slug' => 'assigned',
                'color' => 'violet',
                'sort_order' => 2,
                'is_final' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
};
