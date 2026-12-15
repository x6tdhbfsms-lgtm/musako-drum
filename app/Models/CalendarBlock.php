<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CalendarBlock extends Model
{
    protected $fillable = ['starts_at', 'ends_at', 'reason', 'created_by_user_id'];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public static function blocksSlot(LessonSlot $slot): bool
    {
        return static::query()
            ->where('starts_at', '<', $slot->ends_at)
            ->where('ends_at', '>', $slot->starts_at)
            ->exists();
    }
}
