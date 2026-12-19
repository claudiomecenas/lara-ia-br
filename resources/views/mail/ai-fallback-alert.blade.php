<p>{{ $appName }}: o provedor principal de {{ $aiName }} falhou e a IA de Fallback foi acionada.</p>

<ul>
    <li><strong>Recurso:</strong> {{ $incident->feature }}</li>
    <li><strong>Provedor que falhou:</strong> {{ $incident->provider }}</li>
    <li><strong>Motivo:</strong> {{ $incident->reason }}</li>
    <li><strong>Status:</strong> {{ $incident->status ?? 'não informado' }}</li>
    <li><strong>Provedor pausado:</strong> {{ $incident->paused ? 'sim' : 'não' }}</li>
    <li><strong>A IA de Fallback também falhou:</strong> {{ $incident->fallbackFailed ? 'sim' : 'não' }}</li>
    @if ($incident->fallbackReason)
        <li><strong>Motivo da falha da IA de Fallback:</strong> {{ $incident->fallbackReason }}</li>
    @endif
</ul>

@if ($incident->fallbackFailed)
    <p>Atenção: nenhum provedor respondeu, então {{ $aiName }} pode estar sem atender.</p>
@endif

<p>Novos avisos deste mesmo tipo só chegam depois da janela de silêncio.</p>
