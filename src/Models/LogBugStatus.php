<?php

namespace Fqathf\Loglytics\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $log_hash
 * @property string|null $exception_type
 * @property string $status
 * @property int|string|null $solved_by
 * @property \Illuminate\Support\Carbon|null $solved_at
 * @property string|null $notes
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Model|null $solvedBy
 */
class LogBugStatus extends Model
{
    /** @var array<int, string> */
    protected $fillable = [
        'log_hash',
        'exception_type',
        'status',
        'solved_by',
        'solved_at',
        'notes',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'solved_at' => 'datetime',
    ];

    /**
     * Resolve the table name dynamically from configuration.
     */
    public function getTable(): string
    {
        $table = config('loglytics.database.table_name', 'log_bug_statuses');

        return is_string($table) && $table !== '' ? $table : 'log_bug_statuses';
    }

    /**
     * Relation to the configured User model.
     *
     * @return BelongsTo<Model, LogBugStatus>
     */
    public function solvedBy(): BelongsTo
    {
        /** @var class-string<Model> $userModel */
        $userModel = config('loglytics.database.user_model', \App\Models\User::class);

        return $this->belongsTo($userModel, 'solved_by');
    }
}
