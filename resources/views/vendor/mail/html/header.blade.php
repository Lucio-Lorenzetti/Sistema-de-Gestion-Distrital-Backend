@props(['url'])
{{--
    Encabezado de todos los mails del sistema (reemplaza al del framework, que muestra el
    logo de Laravel cuando APP_NAME es "Laravel"). El escudo se sirve desde el frontend
    (public/mail-logo.png): un mail no puede mostrar archivos locales, la imagen tiene que
    estar en una dirección web pública. El nombre va escrito acá a propósito: así no
    depende de que APP_NAME esté bien cargada en cada entorno.
--}}
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ rtrim(config('app.frontend_url'), '/') }}/mail-logo.png" width="78" height="88" alt="Distrito 3 - Zona 13 - Scouts de Argentina" style="height: 88px; width: auto; border: 0; margin-bottom: 8px;">
<br>
<span style="font-size: 15px; font-weight: bold; color: #52525b;">Distrito 3 - Zona 13</span>
</a>
</td>
</tr>
