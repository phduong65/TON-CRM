<?php

use Database\Seeders\ShiftCoverageAndAttendanceAlertsPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new ShiftCoverageAndAttendanceAlertsPermissionsSeeder())->run();
    }

    public function down(): void
    {
        // These permissions predate this migration; rolling back must preserve them.
    }
};
