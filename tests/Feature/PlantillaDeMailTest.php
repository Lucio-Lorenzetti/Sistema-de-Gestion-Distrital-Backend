<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\EmailCambiadoNotification;
use App\Notifications\PasswordCambiadaNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Tests\TestCase;

/**
 * Identidad del Distrito en los mails. Se renderiza HTML real con APP_NAME en "Laravel"
 * (el valor por defecto, que es el peor caso: es cuando el framework muestra su propio
 * logo) para comprobar que la plantilla no depende de esa variable.
 */
class PlantillaDeMailTest extends TestCase
{
    private function renderizado(): string
    {
        config(['app.name' => 'Laravel', 'app.url' => 'https://api.example', 'app.frontend_url' => 'https://distrito.example/']);

        $usuario = new User();
        $usuario->name = 'Lucio';

        return (string) (new PasswordCambiadaNotification())->toMail($usuario)->render();
    }

    public function test_no_aparece_el_logo_de_laravel_aunque_app_name_sea_laravel(): void
    {
        $html = $this->renderizado();

        $this->assertStringNotContainsString('laravel.com/img', $html);
        $this->assertStringNotContainsString('Laravel Logo', $html);
    }

    public function test_el_encabezado_muestra_el_escudo_del_distrito_desde_el_frontend(): void
    {
        $html = $this->renderizado();

        // La dirección se arma desde FRONTEND_URL, sin barra doble aunque la variable termine en "/".
        $this->assertStringContainsString('src="https://distrito.example/mail-logo.png"', $html);
        $this->assertStringContainsString('alt="Distrito 3 - Zona 13 - Scouts de Argentina"', $html);
        // El logo lleva al sistema (frontend), no a la raíz del backend.
        $this->assertStringContainsString('href="https://distrito.example/"', $html);
        $this->assertStringNotContainsString('href="https://api.example"', $html);
    }

    public function test_el_pie_esta_en_espanol_con_el_nombre_del_distrito(): void
    {
        $html = $this->renderizado();

        $this->assertStringContainsString('Distrito 3 - Zona 13 - Scouts de Argentina. Todos los derechos reservados.', $html);
        $this->assertStringNotContainsString('All rights reserved', $html);
    }

    public function test_el_boton_principal_usa_el_celeste_de_la_marca(): void
    {
        $html = $this->renderizado();

        $this->assertStringContainsString('Recuperar mi cuenta', $html);
        $this->assertStringContainsString('#00AAF2', $html);
        $this->assertStringNotContainsString('background-color: #18181b', $html);
    }

    public function test_tambien_aplica_a_los_mails_sin_destinatario_registrado(): void
    {
        config(['app.name' => 'Laravel', 'app.frontend_url' => 'https://distrito.example']);

        $html = (string) (new EmailCambiadoNotification('otro@mail.com'))->toMail(new AnonymousNotifiable())->render();

        $this->assertStringContainsString('https://distrito.example/mail-logo.png', $html);
        $this->assertStringNotContainsString('laravel.com/img', $html);
    }
}
