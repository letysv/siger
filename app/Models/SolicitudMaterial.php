<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class SolicitudMaterial extends Model
{
    use HasFactory;
    use LogsActivity;

    protected $table = 'solicitudes_materiales';

    protected $fillable = [
        'partida_id',
        'tipo_flujo',
        'departamento_solicitante_id',
        'departamento_atencion_id',
        'usuario_solicitante_id',
        'descripcion',
        'cantidad',
        'unidad_medida',
        'justificacion',
        'estado',
        'fecha_envio',
        'usuario_resolucion_id',
        'fecha_resolucion',
        'observaciones_direccion',
        'partida_generada_id',
        'entregado_rm_por',
        'entregado_rm_at',
        'recibe_pieza_nombre',
        'recibido_rm_por',
        'recibido_rm_at',
        'direccion_informada_por',
        'direccion_informada_at',
        'direccion_informada_observaciones',
        'evidencias_adq',
        'adq_recibe_rm',
    ];

    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
            'fecha_envio' => 'datetime',
            'fecha_resolucion' => 'datetime',
            'entregado_rm_at' => 'datetime',
            'recibido_rm_at' => 'datetime',
            'direccion_informada_at' => 'datetime',
            'evidencias_adq' => 'array',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('solicitudes_materiales')
            ->logOnly([
                'partida_id',
                'usuario_solicitante_id',
                'descripcion',
                'cantidad',
                'unidad_medida',
                'justificacion',
                'estado',
                'fecha_envio',
                'usuario_resolucion_id',
                'fecha_resolucion',
                'observaciones_direccion',
                'partida_generada_id',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function partidaOriginal(): BelongsTo
    {
        return $this->belongsTo(Partida::class, 'partida_id');
    }

    public function partidaGenerada(): BelongsTo
    {
        return $this->belongsTo(Partida::class, 'partida_generada_id');
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_solicitante_id');
    }

    public function resolutor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_resolucion_id');
    }

    public function departamentoSolicitante(): BelongsTo
    {
        return $this->belongsTo(Departamento::class, 'departamento_solicitante_id');
    }

    public function departamentoAtencion(): BelongsTo
    {
        return $this->belongsTo(Departamento::class, 'departamento_atencion_id');
    }

    public function usuarioEntregaRm(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entregado_rm_por');
    }

    public function usuarioRecibeRm(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recibido_rm_por');
    }

    public function usuarioDireccionInformada(): BelongsTo
    {
        return $this->belongsTo(User::class, 'direccion_informada_por');
    }

    public function historial(): HasMany
    {
        return $this->hasMany(HistorialSolicitudMaterial::class, 'solicitud_material_id');
    }
}
