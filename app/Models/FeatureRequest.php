<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class FeatureRequest extends Model
{
    protected $fillable = ['autor_id', 'contenido', 'imagen', 'estado', 'prioridad'];

    protected $appends = ['imagen_url'];

    public function autor()
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    /**
     * URL de la captura adjunta (null si la petición no tiene). Mismo criterio que
     * la foto de perfil y la del grupo: sale del disco de subidas configurado.
     */
    public function getImagenUrlAttribute(): ?string
    {
        if (! $this->imagen) {
            return null;
        }

        $path = Storage::disk(config('filesystems.uploads_disk'))->url($this->imagen);

        return str_starts_with($path, 'http') ? $path : url($path);
    }
}
