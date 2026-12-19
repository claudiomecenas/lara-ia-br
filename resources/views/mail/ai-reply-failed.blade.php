<p>A IA deixou {{ count($items) === 1 ? 'um lead' : count($items).' leads' }} sem resposta por mais de {{ $minutes }} minutos.</p>

<ul>
    @foreach ($items as $item)
        <li>
            <strong>{{ $item['name'] }}</strong> ({{ $item['phone'] }}), esperando desde {{ $item['since'] }}
            @if ($item['after_request'])
                (depois de um pedido de resposta)
            @endif
            — <a href="{{ $item['url'] }}">abrir no Chat</a>
        </li>
    @endforeach
</ul>

<p>As conversas continuam com a IA. No Chat, peça uma nova resposta com "Fazer a IA responder" ou inicie o atendimento. O motivo da falha fica na execução do workflow no n8n.</p>
