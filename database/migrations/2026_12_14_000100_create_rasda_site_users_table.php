<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('rasda_site_users')) return;
        Schema::create('rasda_site_users', function (Blueprint $t) {
            $t->id();
            $t->foreignId('site_id')->constrained('rasda_sites')->cascadeOnDelete();
            $t->unsignedBigInteger('user_id')->index();
            $t->timestamps();
            $t->unique(['site_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rasda_site_users');
    }
};
