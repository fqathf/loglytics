<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        $tableName = config('loglytics.database.table_name', 'log_bug_statuses');

        if (!Schema::hasTable($tableName)) {
            Schema::create($tableName, function (Blueprint $table) {
                $table->id();
                $table->string('log_hash', 64)->unique();
                $table->string('exception_type', 500)->nullable();
                $table->enum('status', ['open', 'solved'])->default('open');

                $keyType = config('loglytics.database.user_primary_key_type', 'bigInteger');
                if ($keyType === 'uuid') {
                    $table->uuid('solved_by')->nullable();
                } elseif ($keyType === 'integer') {
                    $table->unsignedInteger('solved_by')->nullable();
                } else {
                    $table->unsignedBigInteger('solved_by')->nullable();
                }

                $table->timestamp('solved_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index('status');
                $table->index('solved_by');

                // Safely resolve user table for foreign key
                $userTable = $this->resolveUserTable();
                if ($userTable !== null) {
                    $table->foreign('solved_by')
                        ->references('id')
                        ->on($userTable)
                        ->onDelete('set null');
                }
            });
        }
    }

    public function down()
    {
        $tableName = config('loglytics.database.table_name', 'log_bug_statuses');
        Schema::dropIfExists($tableName);
    }

    /**
     * Safely resolve the user model's table name.
     * Validates class exists, is instantiable, and extends Eloquent Model.
     */
    protected function resolveUserTable(): ?string
    {
        $userModel = config('loglytics.database.user_model');

        if (empty($userModel) || !is_string($userModel)) {
            return null;
        }

        if (!class_exists($userModel)) {
            return null;
        }

        try {
            $instance = new $userModel();

            if (!method_exists($instance, 'getTable')) {
                return null;
            }

            $table = $instance->getTable();

            return is_string($table) && $table !== '' ? $table : null;
        } catch (\Throwable $e) {
            return null;
        }
    }
};
