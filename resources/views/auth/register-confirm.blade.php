<x-guest-layout>
    <div class="mx-auto max-w-xl">
        <div class="rounded-xl border border-slate-800 bg-slate-950/70 p-6">
            <h1 class="text-xl font-semibold text-white">Підтвердження реєстрації</h1>
            <p class="mt-2 text-sm text-slate-400">Введіть код, який вам передасть адміністрація сервісу. Код дійсний 30 хвилин.</p>

            @if (session('registration_status'))
                <div class="mt-4 rounded-lg border border-emerald-800 bg-emerald-950/40 px-3 py-2 text-sm text-emerald-200">
                    {{ session('registration_status') }}
                </div>
            @endif

            @if (session('registration.confirm_email'))
                <p class="mt-4 text-sm text-slate-300">Заявка для: <span class="font-medium text-white">{{ session('registration.confirm_email') }}</span></p>
            @endif

            <form method="POST" action="{{ route('register.confirm') }}" class="mt-6">
                @csrf

                <div>
                    <x-input-label for="approval_code" value="Код підтвердження" class="text-slate-200" />
                    <x-text-input id="approval_code" class="block mt-1 w-full bg-slate-950 border-slate-700 text-slate-100 focus:border-cyan-400 focus:ring-cyan-400" type="text" name="approval_code" :value="old('approval_code')" inputmode="numeric" maxlength="6" required autofocus autocomplete="one-time-code" />
                    <x-input-error :messages="$errors->get('approval_code')" class="mt-2" />
                </div>

                <div class="mt-6 flex items-center justify-between">
                    <a href="{{ route('register') }}" class="text-sm text-slate-300 underline hover:text-white">Подати заявку ще раз</a>
                    <x-primary-button>Підтвердити реєстрацію</x-primary-button>
                </div>
            </form>
        </div>
    </div>
</x-guest-layout>
