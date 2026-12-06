<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_number')->unique();
            $table->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->string('company_name');
            $table->string('recipient_name');
            $table->string('recipient_phone', 32)->nullable();
            $table->text('service_provided');
            $table->text('notes')->nullable();
            $table->string('currency', 3)->default('NGN');
            $table->decimal('amount', 14, 2);
            $table->decimal('discount', 14, 2)->default(0);
            $table->decimal('net_amount', 14, 2);
            $table->decimal('amount_paid', 14, 2);
            $table->decimal('balance', 14, 2)->default(0);
            $table->string('pdf_path')->nullable();
            $table->string('status', 20)->default('issued'); // issued, voided
            $table->text('void_reason')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->string('issued_by')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('recipient_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_receipts');
    }
};
