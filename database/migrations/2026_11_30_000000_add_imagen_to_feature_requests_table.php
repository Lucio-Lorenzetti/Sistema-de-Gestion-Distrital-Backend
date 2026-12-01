<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feature_requests', function (Blueprint $table) {
            // Captura opcional que acompaña a la petición. Guarda la ruta dentro del
            // disco de subidas (config filesystems.uploads_disk), como el resto de las imágenes.
            $table->string('imagen')->nullable()->after('contenido');
        });
    }

    public function down(): void
    {
        Schema::table('feature_requests', function (Blueprint $table) {
            $table->dropColumn('imagen');
        });
    }
};
