<?php

namespace App\Http\Controllers\Api\Gestion;

use App\Http\Controllers\Controller;
use App\Models\FeatureRequest;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * "Peticiones de mejora" — el roadmap liviano de la app. Director puede
 * cargar ideas (quedan "pendiente" hasta que Developer las triage); Developer
 * ve todo, agrega las suyas directo (sin quedar "pendiente", ya que no
 * necesita aprobación de nadie) y decide el estado de cualquiera.
 *
 * Ojo: hasRole()/hasAnyRole() bypassean todo para Developer (devuelven true
 * para cualquier string), así que para distinguir "es literalmente Developer"
 * de "es Director" hay que usar isDeveloper(), no hasRole('Developer').
 */
class FeatureRequestController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isDeveloper() || $user->hasAnyRole(['Director']), 403);

        $query = FeatureRequest::with('autor:id,name,totem')->latest();

        if (!$user->isDeveloper()) {
            $query->where('autor_id', $user->id);
        }

        return response()->json($query->get());
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isDeveloper() || $user->hasAnyRole(['Director']), 403);

        $validated = $request->validate([
            'contenido' => 'required|string|max:2000',
            'estado' => 'nullable|in:pendiente,proxima_version,descartada,implementada',
            'prioridad' => 'nullable|in:alta,media,baja',
            // Captura opcional: se manda como multipart junto con el resto de los campos. El tope
            // es 4 MB porque Vercel corta los pedidos de más de ~4,5 MB antes de llegar acá.
            'imagen' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:4096',
        ], [
            'contenido.required' => 'Escribí en qué consiste la mejora.',
            'contenido.max' => 'La descripción es demasiado larga (máximo 2000 caracteres).',
            'imagen.image' => 'El archivo adjunto tiene que ser una imagen.',
            'imagen.mimes' => 'La imagen tiene que ser JPG, PNG o WEBP.',
            'imagen.max' => 'La imagen es demasiado pesada (máximo 4 MB).',
            'imagen.uploaded' => 'No se pudo subir la imagen: pesa demasiado o se cortó la conexión. Probá con una más liviana.',
        ]);

        // Developer no pasa por triage propio: si no elige estado, entra
        // directo a "próxima versión". Director siempre arranca "pendiente".
        $estado = $user->isDeveloper()
            ? ($validated['estado'] ?? 'proxima_version')
            : 'pendiente';

        $rutaImagen = $request->hasFile('imagen')
            ? $request->file('imagen')->store('peticiones-mejora', config('filesystems.uploads_disk'))
            : null;

        $peticion = FeatureRequest::create([
            'autor_id' => $user->id,
            'contenido' => $validated['contenido'],
            'imagen' => $rutaImagen,
            'estado' => $estado,
            'prioridad' => $validated['prioridad'] ?? 'media',
        ]);

        ActivityLogger::log('peticion_mejora_creada', 'Se propuso una mejora al sistema', Str::limit($peticion->contenido, 80));

        return response()->json($peticion->load('autor:id,name,totem'), 201);
    }

    public function update(Request $request, FeatureRequest $featureRequest)
    {
        abort_unless($request->user()->isDeveloper(), 403);

        $validated = $request->validate([
            'estado' => 'sometimes|in:pendiente,proxima_version,descartada,implementada',
            'prioridad' => 'sometimes|nullable|in:alta,media,baja',
        ]);

        $featureRequest->update($validated);

        // Solo el cambio de estado es un hito del roadmap; mover la prioridad no.
        if (array_key_exists('estado', $validated)) {
            ActivityLogger::log(
                'peticion_mejora_estado',
                'Se cambió el estado de una petición de mejora',
                str_replace('_', ' ', $featureRequest->estado) . ' · ' . Str::limit($featureRequest->contenido, 60)
            );
        }

        return response()->json($featureRequest->load('autor:id,name,totem'));
    }

    public function destroy(Request $request, FeatureRequest $featureRequest)
    {
        abort_unless($request->user()->isDeveloper(), 403);

        // La petición se borra de verdad (no hay papelera), así que la captura también.
        if ($featureRequest->imagen) {
            Storage::disk(config('filesystems.uploads_disk'))->delete($featureRequest->imagen);
        }

        $featureRequest->delete();

        ActivityLogger::log('peticion_mejora_eliminada', 'Se eliminó una petición de mejora', Str::limit($featureRequest->contenido, 80));

        return response()->json(['message' => 'Petición eliminada']);
    }
}
