<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tmdb_imports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tmdb_id');
            $table->string('type');
            $table->foreignId('title_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->index();
            $table->boolean('publish')->default(false);
            $table->text('error')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['tmdb_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tmdb_imports');
    }
};
