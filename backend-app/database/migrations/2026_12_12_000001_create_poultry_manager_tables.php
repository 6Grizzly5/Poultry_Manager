<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('exploitations', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('location');
            $table->string('type')->default('aviculture_mixte'); $table->string('size')->default('small');
            $table->string('status')->default('active'); $table->string('manager_name')->nullable();
            $table->timestamps();
        });
        Schema::create('exploitation_user', function (Blueprint $table) {
            $table->id(); $table->foreignId('exploitation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('role',['admin','manager','agent'])->default('agent'); $table->timestamps();
            $table->unique(['exploitation_id','user_id']);
        });
        Schema::create('production_units', function (Blueprint $table) {
            $table->id(); $table->foreignId('exploitation_id')->constrained()->cascadeOnDelete();
            $table->string('code'); $table->string('name'); $table->enum('unit_type',['chair','ponte','stockage','mixte']);
            $table->unsignedInteger('capacity'); $table->string('status')->default('active'); $table->timestamps();
            $table->unique(['exploitation_id','code']);
        });
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id(); $table->foreignId('exploitation_id')->constrained()->cascadeOnDelete();
            $table->string('name'); $table->enum('production_type',['chair','ponte']);
            $table->date('start_date'); $table->date('planned_end_date')->nullable();
            $table->enum('status',['planned','active','completed','cancelled'])->default('active'); $table->timestamps();
        });
        Schema::create('flocks', function (Blueprint $table) {
            $table->id(); $table->foreignId('exploitation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('production_unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('campaign_id')->constrained()->restrictOnDelete();
            $table->string('code'); $table->string('name'); $table->enum('production_type',['chair','ponte']);
            $table->unsignedInteger('initial_count'); $table->unsignedInteger('current_count');
            $table->date('entry_date'); $table->string('status')->default('active'); $table->timestamps();
            $table->unique(['exploitation_id','code']);
        });
        Schema::create('weight_records', function (Blueprint $table) {
            $table->id(); $table->foreignId('flock_id')->constrained()->cascadeOnDelete();
            $table->date('recorded_at'); $table->unsignedInteger('sample_count');
            $table->decimal('total_weight_kg',10,3); $table->decimal('average_weight_kg',8,3); $table->text('notes')->nullable(); $table->timestamps();
        });
        Schema::create('mortality_records', function (Blueprint $table) {
            $table->id(); $table->foreignId('flock_id')->constrained()->cascadeOnDelete();
            $table->date('recorded_at'); $table->unsignedInteger('quantity'); $table->string('cause')->nullable(); $table->text('notes')->nullable(); $table->timestamps();
        });
        Schema::create('production_records', function (Blueprint $table) {
            $table->id(); $table->foreignId('flock_id')->constrained()->cascadeOnDelete();
            $table->date('recorded_at'); $table->enum('product_type',['eggs','live_birds','meat','other']);
            $table->decimal('quantity',12,2); $table->string('unit',20); $table->unsignedInteger('rejected_quantity')->default(0);
            $table->text('notes')->nullable(); $table->timestamps();
        });
        Schema::create('inputs', function (Blueprint $table) {
            $table->id(); $table->foreignId('exploitation_id')->constrained()->cascadeOnDelete();
            $table->string('name'); $table->enum('category',['feed','vaccine','medicine','vitamin','cleaning','other']);
            $table->string('unit',20); $table->decimal('current_quantity',12,3)->default(0);
            $table->decimal('minimum_quantity',12,3)->default(0); $table->timestamps();
        });
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id(); $table->foreignId('input_id')->constrained()->cascadeOnDelete();
            $table->foreignId('flock_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('movement_type',['entry','exit','consumption','adjustment']);
            $table->decimal('quantity',12,3); $table->string('reference')->nullable(); $table->text('notes')->nullable(); $table->timestamps();
        });
        Schema::create('technical_activities', function (Blueprint $table) {
            $table->id(); $table->foreignId('exploitation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('flock_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('activity_type'); $table->dateTime('performed_at'); $table->text('description')->nullable();
            $table->decimal('cost',12,2)->default(0); $table->timestamps();
        });
        Schema::create('expenses', function (Blueprint $table) {
            $table->id(); $table->foreignId('exploitation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('flock_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category'); $table->string('description'); $table->decimal('amount',12,2);
            $table->date('spent_at'); $table->timestamps();
        });
        Schema::create('revenues', function (Blueprint $table) {
            $table->id(); $table->foreignId('exploitation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('flock_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category'); $table->string('description'); $table->decimal('amount',12,2);
            $table->date('received_at'); $table->timestamps();
        });
        Schema::create('alerts', function (Blueprint $table) {
            $table->id(); $table->foreignId('exploitation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('flock_id')->nullable()->constrained()->nullOnDelete();
            $table->string('alert_type'); $table->string('severity')->default('warning');
            $table->string('title'); $table->text('message'); $table->timestamp('resolved_at')->nullable(); $table->timestamps();
        });
    }
    public function down(): void
    {
        foreach (['alerts','revenues','expenses','technical_activities','stock_movements','inputs','production_records','mortality_records','weight_records','flocks','campaigns','production_units','exploitation_user','exploitations'] as $table) Schema::dropIfExists($table);
    }
};
