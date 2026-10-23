<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class IssueScheduledExportToken extends Command
{
    protected $signature = 'siscon:issue-export-token {email : Correo de un usuario administrador activo}';

    protected $description = 'Emite un token de un año, limitado a las descargas diarias de Excel';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (!$user || !$user->is_active || !$user->isAdmin()) {
            $this->error('Se requiere un usuario administrador activo registrado en SISCON.');
            return self::FAILURE;
        }

        $token = $user->createToken(
            'respaldo-diario-windows',
            ['exports:download'],
            now()->addYear()
        );

        $this->components->info('Token generado. Se mostrará una sola vez; cópielo directamente al asistente local de configuración.');
        $this->line($token->plainTextToken);
        $this->warn('Caduca en un año. Se puede revocar eliminando el token "respaldo-diario-windows" del usuario.');

        return self::SUCCESS;
    }
}
