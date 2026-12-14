<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('rasda_sites', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id', 64)->index();
            $t->string('public_id', 40)->unique();
            $t->string('secret', 64);
            $t->string('name', 120);
            $t->timestamps();
        });
        Schema::create('rasda_domains', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id', 64)->index();
            $t->foreignId('site_id')->constrained('rasda_sites')->cascadeOnDelete();
            $t->string('domain', 190);
            $t->unique(['site_id', 'domain']);
        });
        Schema::create('rasda_sessions', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id', 64);
            $t->foreignId('site_id')->constrained('rasda_sites')->cascadeOnDelete();
            $t->string('visitor_id', 40);
            $t->string('session_key', 40);
            $t->boolean('is_new');
            $t->string('source', 30);
            $t->string('referrer_host', 190)->nullable();
            $t->string('utm_source', 100)->nullable();
            $t->string('utm_medium', 100)->nullable();
            $t->string('utm_campaign', 100)->nullable();
            $t->string('landing_path', 500);
            $t->dateTime('started_at');
            $t->unique(['site_id', 'session_key']);
            $t->index(['tenant_id', 'site_id', 'started_at']);
            $t->index(['site_id', 'visitor_id']);
        });
        Schema::create('rasda_events', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id', 64)->index();
            $t->foreignId('site_id')->constrained('rasda_sites')->cascadeOnDelete();
            $t->foreignId('session_id')->constrained('rasda_sessions')->cascadeOnDelete();
            $t->string('event_id', 64);
            $t->string('name', 60);
            $t->string('path', 500)->nullable();
            $t->unsignedBigInteger('value')->nullable();
            $t->dateTime('occurred_at');
            $t->unique(['site_id', 'event_id']);
            $t->index(['session_id', 'name']);
        });
    }

    public function down(): void
    {
        foreach (['events', 'sessions', 'domains', 'sites'] as $n) Schema::dropIfExists("rasda_$n");
    }
};
