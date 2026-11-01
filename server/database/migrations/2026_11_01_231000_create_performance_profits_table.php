<?php

// Cloud Studio manual performance profit.
// Applied by ESB Studio migrations on the Cloud Database.
// Not a CCMM shared table. Live Stage must not load this migration.
// PH072: new table only. Existing rows and columns are unchanged.
// down() does not drop the table, so a rollback cannot destroy recorded profit.
//
// Do not apply this migration to the live production Cloud Database
// except through the approved production schema change process.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('performance_profits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('performance_id')->unique()->constrained()->restrictOnDelete();
            $table->integer('amount_minor')->default(0);
            $table->char('currency', 3);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // Non-destructive — performance profit rows are retained per PH072.
    }
};
