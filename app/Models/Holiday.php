<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\HolidayFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A bank holiday (federal or AJK), kept in Settings > Holidays. Weekends (Saturday and Sunday) are never working days,
 * so only weekday holidays need entering. Used by App\Support\WorkingDays for the account opening turnaround (#325).
 */
class Holiday extends Model
{
    /** @use HasFactory<HolidayFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
