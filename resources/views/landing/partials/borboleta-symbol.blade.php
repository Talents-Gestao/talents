{{-- Símbolo da borboleta: o desenho vem de public/brands/talents/borboleta.svg, o mesmo arquivo usado no login. --}}
<symbol id="borboleta" viewBox="0 0 1056 1584">
{!! preg_replace(['/^.*?<svg[^>]*>\s*/s', '/\s*<\/svg>\s*$/'], '', (string) file_get_contents(public_path('brands/talents/borboleta.svg'))) !!}
</symbol>
