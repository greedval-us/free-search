<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FailedJob extends Model
{
    public $timestamps = false;

    /**
     * @var array<string>
     */
    protected $fillable = [
        'uuid',
        'connection',
        'queue',
        'payload',
        'exception',
        'failed_at',
    ];

    public static function usesDatabase(): bool
    {
        return in_array(config('queue.failed.driver'), ['database', 'database-uuids'], true);
    }

    public function getTable(): string
    {
        return $this->table ?? config('queue.failed.table', 'failed_jobs');
    }

    public function getConnectionName(): ?string
    {
        return parent::getConnectionName() ?? config('queue.failed.database');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'failed_at' => 'datetime',
        ];
    }
}
