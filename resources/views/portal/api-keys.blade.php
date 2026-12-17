<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">API ключі та інтеграція</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (session('new_activation_code'))
                <div class="bg-cyan-50 border border-cyan-200 text-cyan-900 rounded-lg p-4">
                    <div class="font-medium">Код активації для Windows Agent (зашифрований):</div>
                    <div class="mt-2 text-xs text-cyan-800">Скопіюйте тільки поле нижче (без kid/exp/one-time):</div>
                    <textarea
                        id="activation-code"
                        readonly
                        onclick="this.select()"
                        class="mt-2 w-full min-h-28 rounded-md border border-cyan-300 bg-white font-mono text-xs text-cyan-950 p-2"
                    >{{ session('new_activation_code') }}</textarea>
                    <div class="mt-2 text-xs">
                        kid: <span class="font-mono">{{ session('new_activation_code_kid') }}</span>,
                        exp: <span class="font-mono">{{ session('new_activation_code_exp') }}</span>,
                        one-time: <span class="font-mono">{{ session('new_activation_code_one_time') }}</span>
                    </div>
                    <div class="mt-3">
                        <button
                            type="button"
                            onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('activation-code').value.trim())"
                            class="inline-flex items-center px-3 py-1.5 text-xs rounded-md bg-cyan-700 text-white hover:bg-cyan-800"
                        >
                            Copy activation code
                        </button>
                    </div>
                </div>
            @endif

            @if (session('new_site_api_key'))
                <div class="bg-amber-50 border border-amber-200 text-amber-900 rounded-lg p-4">
                    <div class="font-medium">Site API key (для сайтів/MyAdmin):</div>
                    <textarea
                        id="site-api-key"
                        readonly
                        onclick="this.select()"
                        class="mt-2 w-full min-h-24 rounded-md border border-amber-300 bg-white font-mono text-xs text-amber-950 p-2"
                    >{{ session('new_site_api_key') }}</textarea>
                    <div class="mt-2 text-xs">Ключ показується лише один раз. Використовуйте в заголовку Authorization: Bearer ...</div>
                    <div class="mt-3">
                        <button
                            type="button"
                            onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('site-api-key').value.trim())"
                            class="inline-flex items-center px-3 py-1.5 text-xs rounded-md bg-amber-700 text-white hover:bg-amber-800"
                        >
                            Copy site API key
                        </button>
                    </div>
                </div>
            @endif

            @if (session('status'))
                <div class="bg-emerald-50 border border-emerald-200 text-emerald-900 rounded-lg p-3">{{ session('status') }}</div>
            @endif

            <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-4">
                <h3 class="font-medium text-gray-900 mb-4">Створити ключ для Windows Agent</h3>
                <form method="POST" action="{{ route('api-keys.store') }}" class="grid grid-cols-1 gap-4">
                    @csrf
                    <div class="text-sm text-gray-600">
                        Згенеруємо одноразовий код активації для Windows Agent. Після введення в застосунок агент створиться автоматично на сервері.
                    </div>
                    <input type="text" name="label" maxlength="80" class="rounded-md border-gray-300 text-sm"
                           aria-label="Назва ключа" placeholder="Назва ключа (необов’язково)">
                    <div class="flex items-end">
                        <x-primary-button>Сгенерировать код активации</x-primary-button>
                    </div>
                </form>
            </div>

            <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-4">
                <h3 class="font-medium text-gray-900 mb-4">Створити Site API key (для сайтів)</h3>
                <form method="POST" action="{{ route('api-keys.store-site') }}" class="grid grid-cols-1 gap-4">
                    @csrf
                    <div class="text-sm text-gray-600">
                        Оберіть комп’ютер для друку. Якщо він офлайн, завдання чекатимуть на нього.
                        Спільну чергу обслуговує будь-який агент вашого облікового запису.
                    </div>
                    <div>
                        @include('portal.target-select', ['target' => null])
                        @error('target_agent_id') <p class="text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <input type="text" name="label" maxlength="80" class="rounded-md border-gray-300 text-sm"
                           aria-label="Назва ключа" placeholder="Назва ключа (необов’язково)">
                    <div class="flex items-end">
                        <x-primary-button>Сгенерировать site API key</x-primary-button>
                    </div>
                </form>
            </div>

            <div class="bg-white rounded-lg shadow-sm border border-gray-100 overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-100">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="font-medium">Поточні ключі</h3>
                        <a class="text-cyan-800 underline text-sm" href="{{ route('api-keys.index', $showRevoked ? [] : ['revoked' => 1]) }}">
                            {{ $showRevoked ? 'Сховати відкликані' : 'Показати відкликані' }}
                        </a>
                    </div>
                    <p class="mt-2 text-xs text-gray-600">Час за Києвом. Враховано авторизовані запити, зокрема перевірки черги. Час оновлюється раз на хвилину. Для старих ключів історія з’явиться після першого запиту.</p>
                    @error('label') <p class="text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-50 text-gray-600">
                            <tr>
                                <th class="px-4 py-2 text-left">Тип</th>
                                <th class="px-4 py-2 text-left">Назва та префікс</th>
                                <th class="px-4 py-2 text-left">Агент друку</th>
                                <th class="px-4 py-2 text-left">Активність</th>
                                <th class="px-4 py-2 text-left">Останній запит</th>
                                <th class="px-4 py-2 text-left">Завдання з початку обліку</th>
                                <th class="px-4 py-2 text-left">Діє до</th>
                                <th class="px-4 py-2 text-left"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($apiKeys as $key)
                                <tr class="border-t border-gray-100">
                                    <td class="px-4 py-2">{{ $key->key_type ?? 'agent' }}</td>
                                    <td class="px-4 py-2">
                                        <details>
                                            <summary class="cursor-pointer text-cyan-800">{{ $key->label ?? 'Додати назву' }}</summary>
                                            <form method="POST" action="{{ route('api-keys.label', $key) }}" class="mt-2">
                                                @csrf
                                                @method('PATCH')
                                                <input class="rounded-md border-gray-300 text-sm" name="label" aria-label="Назва ключа" maxlength="80" value="{{ $key->label }}">
                                                <button class="text-cyan-800 underline" type="submit">Зберегти</button>
                                            </form>
                                        </details>
                                        <div class="font-mono text-xs">{{ $key->key_prefix }}***</div>
                                        <div class="text-xs text-gray-600 whitespace-nowrap">Створено {{ $key->created_at?->timezone('Europe/Kyiv')->format('d.m.Y H:i') ?? '—' }}</div>
                                    </td>
                                    <td class="px-4 py-2">
                                        @if ($key->key_type === 'site' && ! $key->revoked_at)
                                            <form method="POST" action="{{ route('api-keys.target', $key) }}" class="flex items-center gap-2">
                                                @csrf
                                                @method('PATCH')
                                                @include('portal.target-select', ['target' => $key->target_agent_id])
                                                <button class="text-cyan-800 underline" type="submit">Зберегти</button>
                                            </form>
                                        @elseif ($key->key_type === 'site')
                                            {{ $key->targetAgent?->name ?? 'Спільна черга' }}
                                        @else
                                            {{ $key->agent?->name ?? '—' }}
                                        @endif
                                    </td>
                                    <td class="px-4 py-2">{{ $key->usageStatus() }}</td>
                                    <td class="px-4 py-2 whitespace-nowrap">{{ $key->last_used_at?->timezone('Europe/Kyiv')->format('d.m.Y H:i') ?? '—' }}</td>
                                    <td class="px-4 py-2 whitespace-nowrap">
                                        @if ($key->key_type === 'site')
                                            Створено: {{ $key->created_jobs_count }}
                                        @else
                                            Надруковано: {{ $key->printed_jobs_count }}
                                        @endif
                                    </td>
                                    <td class="px-4 py-2">{{ $key->expires_at?->timezone('Europe/Kyiv')->format('d.m.Y H:i') ?? 'Безстроково' }}</td>
                                    <td class="px-4 py-2 text-right">
                                        @if (! $key->revoked_at)
                                            <form method="POST" action="{{ route('api-keys.destroy', $key) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button class="text-rose-600 hover:underline" onclick="return confirm('Відкликати цей ключ? Він більше не зможе надсилати запити.')">Відкликати</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td class="px-4 py-3 text-gray-500" colspan="8">Ключей пока нет.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-4 text-sm text-gray-700 space-y-2">
                <div><span class="font-medium">Base API URL:</span> <span class="font-mono">{{ $apiBaseUrl }}</span></div>
                <div><span class="font-medium">Create job endpoint:</span> <span class="font-mono">POST {{ $apiBaseUrl }}/jobs</span></div>
                <div><span class="font-medium">Agent poll endpoint:</span> <span class="font-mono">GET {{ $apiBaseUrl }}/agents/next</span></div>
            </div>
        </div>
    </div>
</x-app-layout>
