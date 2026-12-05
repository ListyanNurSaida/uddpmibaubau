@props(['class' => 'size-9'])

@if (config('udd.logo_path'))
    <img src="{{ asset(config('udd.logo_path')) }}" alt="Logo {{ config('udd.name') }}" class="{{ $class }} object-contain" width="36" height="36">
@else
    {{-- Tanda sementara. Ganti dengan logo resmi melalui UDD_LOGO_PATH. --}}
    <span class="{{ $class }} bg-pmi-red inline-flex shrink-0 items-center justify-center rounded-full text-white" aria-hidden="true">
        <svg viewBox="0 0 24 24" class="size-[60%]" fill="currentColor">
            <path d="M12 2.5c-.3 0-.6.15-.8.4C9.6 5 5.5 10.4 5.5 14.5a6.5 6.5 0 0 0 13 0c0-4.1-4.1-9.5-5.7-11.6a1 1 0 0 0-.8-.4Zm-2.6 12.2a.9.9 0 0 1 .9.9 1.9 1.9 0 0 0 1.9 1.9.9.9 0 1 1 0 1.8 3.7 3.7 0 0 1-3.7-3.7.9.9 0 0 1 .9-.9Z"/>
        </svg>
    </span>
@endif
