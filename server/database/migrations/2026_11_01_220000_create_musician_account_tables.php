<?php

// Cloud Studio musician balances and withdrawal invoices.
// Applied by ESB Studio migrations on the Cloud Database.
// Not a CCMM shared table. Live Stage must not load this migration.
// PH072: new tables only. Existing rows and columns are unchanged.
// down() does not drop tables, so a rollback cannot destroy balances or invoices.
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
        Schema::create('musician_performance_shares', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('musician_id')->constrained()->restrictOnDelete();
            $table->foreignId('performance_id')->constrained()->restrictOnDelete();
            $table->char('currency', 3);
            $table->integer('amount_minor')->default(0);
            $table->integer('invoiced_minor')->default(0);
            $table->timestamps();

            $table->unique(
                ['musician_id', 'performance_id', 'currency'],
                'musician_shares_identity_unique',
            );
            $table->index(['performance_id', 'currency'], 'musician_shares_performance_currency_idx');
        });

        Schema::create('musician_withdrawal_invoices', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->string('invoice_number')->unique();
            $table->foreignId('musician_id')->constrained()->restrictOnDelete();
            $table->char('currency', 3);
            $table->integer('amount_minor');
            $table->string('status');
            $table->string('recipient_email')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('paid_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['musician_id', 'status'], 'mw_invoices_musician_status_idx');
        });

        Schema::create('musician_withdrawal_invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('musician_withdrawal_invoice_id');
            $table->unsignedBigInteger('musician_performance_share_id');
            $table->foreignId('performance_id')->constrained()->restrictOnDelete();
            $table->string('description');
            $table->integer('amount_minor');
            $table->timestamps();

            $table->foreign('musician_withdrawal_invoice_id', 'mw_lines_invoice_fk')
                ->references('id')
                ->on('musician_withdrawal_invoices')
                ->restrictOnDelete();
            $table->foreign('musician_performance_share_id', 'mw_lines_share_fk')
                ->references('id')
                ->on('musician_performance_shares')
                ->restrictOnDelete();
            $table->index('musician_withdrawal_invoice_id', 'mw_lines_invoice_idx');
        });
    }

    public function down(): void
    {
        // Non-destructive — musician account tables are retained per PH072.
    }
};
