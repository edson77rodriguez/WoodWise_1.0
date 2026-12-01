<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

class CreateFieldBrigades extends Command
{
    protected $signature = 'sigmad:brigadas {--apply : Crear las cinco cuentas nuevas}';
    protected $description = 'Valida o crea las cinco brigadas de Los Pinos con acceso a una sola misión';

    private const TEAMS = [
        [17, 'b728cc06-a983-5977-ac6e-d43ea85ec1ea', 'Norte'],
        [18, '0473d3ad-f2b7-5a69-83c0-17b86baa6fd6', 'Centro-izquierda'],
        [19, 'db3d7588-174b-5b93-a2b8-db9df9a1d43b', 'Centro-derecha'],
        [20, '84a2d5a0-8f52-5dd2-8e22-0cddd30ab74f', 'Sur-izquierda'],
        [21, 'b552bc04-bf96-5245-9729-aa9e8f27063f', 'Sur-derecha'],
    ];

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        try {
            if (!Schema::hasTable('field_mission_assignments')) {
                throw new RuntimeException('Primero ejecuta la migración de asignaciones.');
            }
            $rows = DB::transaction(function () use ($apply) {
                $role = DB::table('roles')->where('id_rol', 2)->where('nom_rol', 'Tecnico')->first();
                $parcel = DB::table('parcelas')->where('id_parcela', 4)->where('nom_parcela', 'Los Pinos')->first();
                if (!$role || !$parcel) throw new RuntimeException('No coincide el rol Técnico o la parcela Los Pinos.');
                $rows = [];
                foreach (self::TEAMS as $i => [$missionId, $uuid, $zone]) {
                    $number = sprintf('%02d', $i + 1);
                    $email = 'brigada'.$number.'@woodwise.test';
                    $name = 'Brigada '.$number.' - '.$zone;
                    $mission = DB::table('field_missions')->where('id', $missionId)->lockForUpdate()->first();
                    if (!$mission || $mission->uuid !== $uuid || (int) $mission->id_parcela !== 4 || $mission->status !== 'active') {
                        throw new RuntimeException('Misión incorrecta o inactiva: '.$missionId);
                    }
                    $user = DB::table('users')->where('email', $email)->first();
                    $assigned = DB::table('field_mission_assignments')->where('field_mission_id', $missionId)->first();
                    if ($user) {
                        $person = DB::table('personas')->where('id_persona', $user->id_persona)->first();
                        $tech = DB::table('tecnicos')->where('id_persona', $user->id_persona)->get();
                        $mapping = DB::table('field_mission_assignments')->where('user_id', $user->id)->first();
                        if (!$person || $person->correo !== $email || (int) $person->id_rol !== 2 || $tech->count() !== 1 || !$mapping || (int) $mapping->field_mission_id !== $missionId || !$assigned || (int) $assigned->user_id !== (int) $user->id) {
                            throw new RuntimeException('Cuenta existente no coincide con la configuración: '.$email.'. No se modifica.');
                        }
                        $parcels = DB::table('asigna_parcelas')->where('id_tecnico', $tech->first()->id_tecnico)->pluck('id_parcela')->map(fn($x)=>(int)$x)->unique()->values()->all();
                        if ($parcels !== [4]) throw new RuntimeException('Asignación de parcela distinta para '.$email);
                        $rows[] = [$email, $missionId, 'Ya creada; sin cambios', 'No se restablece'];
                        continue;
                    }
                    if ($assigned || DB::table('personas')->where('correo', $email)->exists()) {
                        throw new RuntimeException('Conflicto de persona o misión para '.$email.'. No se sobrescribe.');
                    }
                    if (!$apply) {
                        $rows[] = [$email, $missionId, 'Disponible para crear', 'No generada'];
                        continue;
                    }
                    $password = Str::random(24);
                    $hash = Hash::make($password);
                    $now = now();
                    $timestamps = ['created_at' => $now, 'updated_at' => $now];
                    $personId = DB::table('personas')->insertGetId([
                        'nom' => 'Brigada '.$number, 'ap' => '', 'am' => '', 'telefono' => '',
                        'correo' => $email, 'contrasena' => $hash, 'id_rol' => 2,
                        'is_producer' => false,
                    ] + $timestamps, 'id_persona');
                    $userId = DB::table('users')->insertGetId([
                        'name' => $name, 'email' => $email, 'password' => $hash,
                        'id_persona' => $personId,
                    ] + $timestamps);
                    $techId = DB::table('tecnicos')->insertGetId([
                        'id_persona' => $personId, 'cedula_p' => null,
                    ] + $timestamps, 'id_tecnico');
                    DB::table('asigna_parcelas')->insert([
                        'id_tecnico' => $techId, 'id_parcela' => 4,
                    ] + $timestamps);
                    DB::table('field_mission_assignments')->insert([
                        'user_id' => $userId, 'field_mission_id' => $missionId,
                    ] + $timestamps);
                    $rows[] = [$email, $missionId, 'Creada', $password];
                }
                return $rows;
            });
            $this->table(['Cuenta', 'Misión ID', 'Estado', 'Contraseña inicial'], $rows);
            $this->info($apply ? 'Operación confirmada. Guarda las contraseñas nuevas de forma privada; no vuelven a mostrarse.' : 'Simulación: no se crearon cuentas. Usa --apply para confirmar.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            // Do not print SQL bindings, password hashes or other sensitive values.
            $this->error($e instanceof RuntimeException && !($e instanceof \Illuminate\Database\QueryException)
                ? $e->getMessage() : 'Error al validar o crear las brigadas. Se revirtió la transacción. Revisa el esquema y permisos de base de datos.');
            return self::FAILURE;
        }
    }
}
