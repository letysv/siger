<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Dependencia o unidad interna subordinada a un área solicitante del catálogo.
 */
class Dependencia extends Model
{
    use HasFactory;
    use LogsActivity;

    protected $table = 'cat_dependencias';

    protected $fillable = ['area_id', 'clave', 'nombre', 'titular', 'activo'];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('catalogos')
            ->logOnly(['area_id', 'clave', 'nombre', 'titular', 'activo'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    public function servicios(): HasMany
    {
        return $this->hasMany(Servicio::class, 'dependencia_id');
    }
}
