{{-- One markup for every screen: the step and its picture stack on the phone and sit side by side from lg up. --}}
<x-filament-panels::page>
    <p class="text-sm text-gray-700 dark:text-gray-200">
        Siga os passos abaixo na Meta e preencha os dados em
        <x-filament::link :href="$settingsUrl">Configurações → WhatsApp</x-filament::link>.
    </p>

    <ol class="flex flex-col gap-6">
        @foreach ($steps as $index => $step)
            @php($number = $index + 1)

            <li data-tutorial-step="{{ $number }}">
                <x-filament::section>
                    <div class="flex flex-col gap-4 lg:flex-row lg:gap-6">
                        <div class="flex flex-1 flex-col gap-2">
                            <h2 class="text-base font-semibold text-gray-950 dark:text-white">
                                {{ $number }}. {{ $step['title'] }}
                            </h2>

                            <p class="text-sm text-gray-700 dark:text-gray-200">{{ $step['text'] }}</p>

                            @if ($number === $webhookStep)
                                <dl class="mt-2 flex flex-col gap-3 text-sm">
                                    <div class="flex flex-col gap-1">
                                        <dt class="font-medium text-gray-950 dark:text-white">Endereço do webhook</dt>
                                        <dd class="break-all rounded-lg bg-gray-50 px-3 py-2 font-mono dark:bg-white/5">{{ $webhookUrl }}</dd>
                                    </div>
                                    <div class="flex flex-col gap-1">
                                        <dt class="font-medium text-gray-950 dark:text-white">Código de verificação</dt>
                                        <dd class="break-all rounded-lg bg-gray-50 px-3 py-2 font-mono dark:bg-white/5">{{ $verifyToken }}</dd>
                                    </div>
                                </dl>
                            @endif
                        </div>

                        <div
                            data-tutorial-image="{{ $number }}"
                            class="flex aspect-video w-full items-center justify-center rounded-lg border border-dashed border-gray-300 text-sm text-gray-500 lg:w-80 dark:border-white/20 dark:text-gray-400"
                        >
                            Imagem do passo {{ $number }}
                        </div>
                    </div>
                </x-filament::section>
            </li>
        @endforeach
    </ol>

    <p class="text-sm text-gray-700 dark:text-gray-200">
        Terminou? Volte para
        <x-filament::link :href="$settingsUrl">Configurações → WhatsApp</x-filament::link>
        e use "Testar conexão".
    </p>
</x-filament-panels::page>
