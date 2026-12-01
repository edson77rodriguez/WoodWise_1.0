<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class FieldBrigadeAccess
{
    public static function missionId(int $userId): ?int
    {
        $id = DB::table('field_mission_assignments')->where('user_id', $userId)->value('field_mission_id');
        return $id === null ? null : (int) $id;
    }
}
