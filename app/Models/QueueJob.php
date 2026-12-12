<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QueueJob extends Model
{
    public $timestamps = false;

    /**
     * @var array<string>
     */
    protected $fillable = [
        'queue',
        'payload',
        'attempts',
        'reserved_at',
        'available_at',
        'created_at',
    ];

    public static function isDatabaseQueue(): bool
    {
        return config('queue.connections.'.config('queue.default').'.driver') === 'database';
    }

    public function getTable(): string
    {
        return $this->table ?? config('queue.connections.'.config('queue.default').'.table', 'jobs');
    }

    public function getConnectionName(): ?string
    {
        return parent::getConnectionName()
            ?? (self::isDatabaseQueue() ? config('queue.connections.'.config('queue.default').'.connection') : null);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'reserved_at' => 'integer',
            'available_at' => 'integer',
            'created_at' => 'integer',
        ];
    }
}
