@props(['muted' => false])
{{-- Parágrafo do corpo. Dados importantes vão em <strong>; `muted` para textos de apoio (cinza AA). --}}
<p style="margin: 0 0 16px; font-family: Arial, Helvetica, sans-serif; font-size: {{ $muted ? '13px' : '15px' }}; line-height: {{ $muted ? '20px' : '24px' }}; color: {{ $muted ? '#4b5563' : '#1f2937' }};">{{ $slot }}</p>
