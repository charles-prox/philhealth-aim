<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_codes', function (Blueprint $table) {
            $table->id();
            $table->string('account_code', 32)->unique();
            $table->string('account_name');
            $table->string('account_group', 32)->default('MOOE')->index();
            $table->jsonb('active_years');
            $table->boolean('is_active')->default(true)->index();
            $table->text('description')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_codes');
    }
};
