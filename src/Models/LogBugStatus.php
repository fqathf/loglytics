<?php

namespace Fqathf\Loglytics\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $status
 * @property string|null $solved_by
 * @property \Carbon\Carbon|null $solved_at
 * @property string|null $notes
 * @property string $log_hash
 * @property string|null $exception_type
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

    protected $casts = [
        'solved_at' => 'datetime',
    ];

    /**
     * Mendapatkan nama tabel dari konfigurasi secara dinamis.
     * @return string
     */
    public function getTable(): string
    {
        return config('loglytics.database.table_name', 'log_bug_statuses');
    }

    /**
     * Relasi ke Model User yang dikonfigurasi secara dinamis.
     * @return BelongsTo
     */
    public function solvedBy(): BelongsTo
    {
        $userModel = config('loglytics.database.user_model', \App\Models\User::class);
        return $this->belongsTo($userModel, 'solved_by');
    }
}
