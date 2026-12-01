<?php

namespace Tests\Feature;

use App\Models\FeatureRequest;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Peticiones de mejora con captura OPCIONAL. Pega contra los endpoints reales; como las
 * migraciones completas usan sintaxis de Postgres, se crean a mano las tablas mínimas.
 */
class PeticionConCapturaTest extends TestCase
{
    private User $developer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['filesystems.uploads_disk' => 'public']);

        Schema::create('ramas', function (Blueprint $t) { $t->id(); $t->string('nombre'); $t->timestamps(); });
        Schema::create('grupos', function (Blueprint $t) { $t->id(); $t->string('nombre'); $t->timestamps(); });
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('nombre'); $t->timestamps(); });
        Schema::create('user_roles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('role_id');
            $t->unsignedBigInteger('rama_id')->nullable();
            $t->unsignedBigInteger('grupo_id')->nullable();
            $t->unsignedBigInteger('asignado_por_id')->nullable();
            $t->timestamp('asignado_at')->nullable();
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('totem')->nullable();
            $t->string('email')->unique();
            $t->timestamp('email_verified_at')->nullable();
            $t->string('password');
            $t->boolean('activo')->default(true);
            $t->unsignedBigInteger('grupo_id')->nullable();
            $t->unsignedBigInteger('rama_id')->nullable();
            $t->string('foto_perfil')->nullable();
            $t->rememberToken();
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('personal_access_tokens', function (Blueprint $t) {
            $t->id();
            $t->morphs('tokenable');
            $t->text('name');
            $t->string('token', 64)->unique();
            $t->text('abilities')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
        });
        Schema::create('feature_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('autor_id')->nullable();
            $t->text('contenido');
            $t->string('imagen')->nullable();
            $t->string('estado')->default('pendiente');
            $t->string('prioridad')->nullable()->default('media');
            $t->timestamps();
        });
        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('accion');
            $t->string('titulo');
            $t->text('descripcion')->nullable();
            $t->timestamps();
        });

        $rol = \App\Models\Role::forceCreate(['nombre' => 'Developer']);
        $this->developer = User::forceCreate([
            'name' => 'Lucio', 'email' => 'dev@mail.com', 'password' => 'x', 'email_verified_at' => now(),
        ]);
        $this->developer->roles()->attach($rol->id);
    }

    /** PNG válido de 1x1 (sin depender de la extensión GD, que no está en todas las máquinas). */
    private function png(string $nombre = 'captura.png', int $relleno = 0): UploadedFile
    {
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($nombre, $bytes . str_repeat('0', $relleno));
    }

    private function token(): string
    {
        return $this->developer->createToken('t')->plainTextToken;
    }

    public function test_se_puede_crear_una_peticion_sin_captura(): void
    {
        $this->withToken($this->token())->postJson('/api/peticiones-mejora', [
            'contenido' => 'Agregar modo oscuro al PDF',
        ])->assertCreated()->assertJsonPath('imagen', null)->assertJsonPath('imagen_url', null);

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_se_puede_crear_una_peticion_con_captura_y_queda_guardada(): void
    {
        $respuesta = $this->withToken($this->token())->post('/api/peticiones-mejora', [
            'contenido' => 'Mirá este error de alineación',
            'prioridad' => 'alta',
            'imagen' => $this->png(),
        ], ['Accept' => 'application/json'])->assertCreated();

        $ruta = $respuesta->json('imagen');
        $this->assertStringStartsWith('peticiones-mejora/', $ruta);
        Storage::disk('public')->assertExists($ruta);
        $this->assertNotNull($respuesta->json('imagen_url'));
        $this->assertSame('alta', $respuesta->json('prioridad'));
    }

    public function test_un_archivo_que_no_es_imagen_se_rechaza_con_un_mensaje_claro(): void
    {
        $this->withToken($this->token())->post('/api/peticiones-mejora', [
            'contenido' => 'Con un PDF',
            'imagen' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('errors.imagen.0', 'El archivo adjunto tiene que ser una imagen.');

        $this->assertSame(0, FeatureRequest::count());
    }

    public function test_una_imagen_demasiado_pesada_se_rechaza(): void
    {
        $this->withToken($this->token())->post('/api/peticiones-mejora', [
            'contenido' => 'Imagen enorme',
            'imagen' => $this->png('enorme.png', 6 * 1024 * 1024),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('errors.imagen.0', 'La imagen es demasiado pesada (máximo 4 MB).');

        $this->assertSame(0, FeatureRequest::count());
    }

    public function test_sin_descripcion_sigue_siendo_obligatoria_aunque_haya_captura(): void
    {
        $this->withToken($this->token())->post('/api/peticiones-mejora', [
            'imagen' => $this->png(),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('errors.contenido.0', 'Escribí en qué consiste la mejora.');

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_al_eliminar_la_peticion_se_borra_tambien_la_captura(): void
    {
        $token = $this->token();
        $ruta = $this->withToken($token)->post('/api/peticiones-mejora', [
            'contenido' => 'Con captura',
            'imagen' => $this->png(),
        ], ['Accept' => 'application/json'])->json('imagen');
        $id = FeatureRequest::firstOrFail()->id;

        Storage::disk('public')->assertExists($ruta);

        $this->withToken($token)->deleteJson("/api/peticiones-mejora/{$id}")->assertOk();

        Storage::disk('public')->assertMissing($ruta);
        $this->assertSame(0, FeatureRequest::count());
    }
}
