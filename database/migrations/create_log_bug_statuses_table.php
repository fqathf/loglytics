<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        $tableName = config('loglytics.database.table_name', 'log_bug_statuses');
        
        if (!Schema::hasTable($tableName)) {
            Schema::create($tableName, function (Blueprint $table) {
                $table->id();
                $table->string('log_hash', 64)->unique(); // SHA-256 hash: hash('sha256', datetime + exception_type + message)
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

                // Dynamic Foreign Key linking based on target Model's table
                $userModel = config('loglytics.database.user_model', \App\Models\User::class);
                if (class_exists($userModel)) {
                    $userTable = (new $userModel)->getTable();
                    $table->foreign('solved_by')
                        ->references('id')
                        ->on($userTable)
                        ->onDelete('set null');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        $tableName = config('loglytics.database.table_name', 'log_bug_statuses');
        Schema::dropIfExists($tableName);
    }
};
