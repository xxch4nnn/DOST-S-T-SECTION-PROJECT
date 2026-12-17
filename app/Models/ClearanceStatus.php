<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'is_available'])]
class ClearanceStatus extends Model
{
    public $timestamps = false;

    public function scholars()
    {
        return $this->hasMany(Scholar::class, 'clearance_status_id');
    }

    public static function getClearanceStatuses(): array {
        return self::select(['id', 'name'])
            ->toArray();
    }

    /**
     * Gets the ID of a record with the name of "Cleared."
     * @return int
     */
    public static function getClearedId(): int {
        $id = self::where('name', 'Cleared')->value('id');
        return $id === null ? 0 : (int) $id;
    }
}
