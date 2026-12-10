<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Local extends Model
{
    protected $table = 'locales';

    /** Tipos de local disponibles en el formulario (dropdown). */
    public const TIPOS = ['Bar', 'Peña', 'Restaurante', 'Café cultural', 'Hotel', 'Salón de eventos', 'Discoteca', 'Teatro'];

    protected $fillable = ['ciudad_id', 'user_id', 'nombre', 'tipo', 'direccion', 'capacidad', 'dueno_nombre', 'dueno_telefono', 'dueno_email', 'activo'];

    protected $attributes = ['activo' => true];

    protected function casts(): array
    {
        return ['activo' => 'boolean', 'capacidad' => 'integer'];
    }

    public function ciudad(): BelongsTo
    {
        return $this->belongsTo(Ciudad::class);
    }

    /** Cuenta del dueño (puede no tener). */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function propuestas(): HasMany
    {
        return $this->hasMany(PropuestaLocal::class);
    }

    public function contrataciones(): HasMany
    {
        return $this->hasMany(Contratacion::class);
    }
}
