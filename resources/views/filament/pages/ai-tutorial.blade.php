{{-- One markup for every screen: the step and its link stack on the phone and sit side by side from lg up. --}}
<x-filament-panels::page>
    <p class="text-sm text-gray-700 dark:text-gray-200">
        Siga os passos abaixo, na ordem, para deixar a IA pronta para atender os clientes da empresa. A maior parte deles é feita em
        <x-filament::link :href="$settingsUrl">Configurações → IA</x-filament::link>.
    </p>

    <ol class="flex flex-col gap-6">
        @foreach ($steps as $index => $step)
            @php($number = $index + 1)

            <li data-tutorial-step="{{ $number }}">
                <x-filament::section>
                    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:gap-6">
                        <div class="flex flex-1 flex-col gap-2">
                            <h2 class="text-base font-semibold text-gray-950 dark:text-white">
                                {{ $number }}. {{ $step['title'] }}
                            </h2>

                            <p class="text-sm text-gray-700 dark:text-gray-200">{{ $step['text'] }}</p>
                        </div>

                        @isset($links[$number])
                            <div class="lara-touch-actions">
                                <x-filament::button
                                    tag="a"
                                    color="gray"
                                    :href="$links[$number]['url']"
                                    :data-tutorial-link="$number"
                                >
                                    {{ $links[$number]['label'] }}
                                </x-filament::button>
                            </div>
                        @endisset
                    </div>
                </x-filament::section>
            </li>
        @endforeach
    </ol>
</x-filament-panels::page>
