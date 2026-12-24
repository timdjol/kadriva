<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_sources', function (Blueprint $table) {
            $table->string('check_status')->nullable()->index();
            $table->string('check_message')->nullable();
            $table->foreignId('legal_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('legal_confirmed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('video_sources', function (Blueprint $table) {
            $table->dropConstrainedForeignId('legal_confirmed_by');
            $table->dropIndex(['check_status']);
            $table->dropColumn(['check_status', 'check_message', 'legal_confirmed_at']);
        });
    }
};
