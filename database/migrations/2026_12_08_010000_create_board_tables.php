<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
	public function up(): void
	{
		Schema::create('boards', function (Blueprint $table) {
			$table->uuid('id')->primary();
			$table->foreignUuid('workspace_id')->constrained('workspaces', 'uuid')->cascadeOnDelete();
			$table->string('name');
			$table->text('description')->nullable();
			$table->unsignedInteger('position')->default(0);
			$table->timestamps();

			$table->index(['workspace_id', 'position']);
		});

		Schema::create('board_lists', function (Blueprint $table) {
			$table->uuid('id')->primary();
			$table->foreignUuid('board_id')->constrained()->cascadeOnDelete();
			$table->string('name');
			$table->unsignedInteger('position')->default(0);
			$table->timestamps();

			$table->index(['board_id', 'position']);
		});

		Schema::create('cards', function (Blueprint $table) {
			$table->uuid('id')->primary();
			$table->foreignUuid('board_list_id')->constrained()->cascadeOnDelete();
			$table->string('title');
			$table->text('description')->nullable();
			$table->unsignedInteger('position')->default(0);
			$table->timestamps();

			$table->index(['board_list_id', 'position']);
		});
	}

	public function down(): void
	{
		Schema::dropIfExists('cards');
		Schema::dropIfExists('board_lists');
		Schema::dropIfExists('boards');
	}
};
