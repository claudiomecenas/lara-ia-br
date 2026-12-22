@if ($atCap)
    <p>A IA da sua empresa atingiu o teto mensal de mensagens e está parada até o mês seguinte ou até o teto subir.</p>
@else
    <p>A IA da sua empresa está perto do teto mensal de mensagens. Quando ele for atingido, a IA para até o mês seguinte ou até o teto subir.</p>
@endif

<ul>
    <li><strong>Mensagens da IA neste mês:</strong> {{ $messages }} de {{ $cap }} ({{ $percent }}%)</li>
</ul>

@if ($atCap)
    <p>As conversas abertas que estavam com a IA passam para a equipe, e as novas já entram com ela. A equipe continua atendendo normalmente.</p>
@else
    <p>Nada muda por enquanto: a IA segue respondendo. A equipe continua atendendo normalmente, com ou sem o teto atingido.</p>
@endif

<p>Cada aviso sai uma vez por mês, e pode sair de novo se o teto mudar.</p>
