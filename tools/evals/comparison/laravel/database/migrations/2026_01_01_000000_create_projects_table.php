<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('tenant_id');
            $table->string('title');
        });
        Schema::create('tasks', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('tenant_id');
            $table->string('title');
            $table->boolean('done')->default(false);
            $table->boolean('reminded')->default(false);
        });
        Schema::create('audit', function (Blueprint $table): void {
            $table->integer('id');
        });
    }
};
