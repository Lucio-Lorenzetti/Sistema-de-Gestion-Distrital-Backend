<x-mail::layout>
{{-- Header: el logo lleva al sistema (frontend), no a la raíz del backend --}}
<x-slot:header>
<x-mail::header :url="config('app.frontend_url')">
Distrito 3 - Zona 13
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer: nombre y texto escritos acá (en español), sin depender de APP_NAME ni de la traducción --}}
<x-slot:footer>
<x-mail::footer>
© {{ date('Y') }} Distrito 3 - Zona 13 - Scouts de Argentina. Todos los derechos reservados.
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
