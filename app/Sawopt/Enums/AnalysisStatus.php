<?php

namespace App\Sawopt\Enums;

enum AnalysisStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Pending => 'Pendiente',
            self::Processing => 'Procesando',
            self::Completed => 'Procesado',
            self::Failed => 'Fallido',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'text-bg-secondary',
            self::Pending => 'text-bg-warning',
            self::Processing => 'text-bg-info',
            self::Completed => 'text-bg-success',
            self::Failed => 'text-bg-danger',
        };
    }
}