@props(['type'])

<svg viewBox="0 0 80 80" class="size-16 shrink-0" fill="none" aria-hidden="true">
    @switch($type)
        @case('heart-ecg-check')
            {{-- Pembuluh atas --}}
            <path d="M31 20V13.5C31 12.1 32.1 11 33.5 11H36.5V19" stroke="#1E293B" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" fill="#F8FAFC"/>
            <path d="M40 18V10H45V18" stroke="#1E293B" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" fill="#FCA5A5"/>
            {{-- Jantung merah dengan garis tepi rapi --}}
            <path d="M40 62C40 62 17 48.5 17 31.2C17 22.8 23.3 17 31 17C35.7 17 38.6 19.3 40 21.8C41.4 19.3 44.3 17 49 17C56.7 17 63 22.8 63 31.2C63 48.5 40 62 40 62Z" fill="#DC2626" stroke="#1E293B" stroke-width="2.4" stroke-linejoin="round"/>
            {{-- Garis EKG putih --}}
            <path d="M21 37H30L33.5 29.5L38.5 45L43 32.5L46.5 37H58" stroke="#FFFFFF" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
            {{-- Badge centang hijau --}}
            <circle cx="57" cy="56" r="11" fill="#22C55E" stroke="#1E293B" stroke-width="2"/>
            <path d="M52 56.2L55.5 59.5L62.5 52.5" stroke="#FFFFFF" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
            @break

        @case('droplet-circulation')
            {{-- Panah sirkulasi melingkar atas --}}
            <path d="M18 35A23 23 0 0 1 60 27" stroke="#1E293B" stroke-width="2.4" stroke-linecap="round"/>
            <path d="M54 27H61.5V19.5" stroke="#1E293B" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
            {{-- Panah sirkulasi melingkar bawah --}}
            <path d="M62 45A23 23 0 0 1 20 53" stroke="#1E293B" stroke-width="2.4" stroke-linecap="round"/>
            <path d="M26 53H18.5V60.5" stroke="#1E293B" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
            {{-- Tetes darah merah --}}
            <path d="M40 22C40 22 28 36.5 28 45.2C28 52 33.4 57.5 40 57.5C46.6 57.5 52 52 52 45.2C52 36.5 40 22 40 22Z" fill="#DC2626" stroke="#1E293B" stroke-width="2.4" stroke-linejoin="round"/>
            <path d="M35.5 45.5C35.5 48.2 37.3 50.8 39.8 51.6" stroke="#FCA5A5" stroke-width="2.2" stroke-linecap="round"/>
            @break

        @case('smile-pmi')
            {{-- Wajah tersenyum kuning cerah --}}
            <circle cx="38" cy="39" r="24" fill="#FACC15" stroke="#1E293B" stroke-width="2.4"/>
            {{-- Mata & senyum --}}
            <path d="M26.5 34.5C27.5 31.8 31.5 31.8 32.5 34.5" stroke="#1E293B" stroke-width="2.4" stroke-linecap="round"/>
            <path d="M43.5 34.5C44.5 31.8 48.5 31.8 49.5 34.5" stroke="#1E293B" stroke-width="2.4" stroke-linecap="round"/>
            <path d="M28.5 45C31.5 49.5 44.5 49.5 47.5 45" stroke="#1E293B" stroke-width="2.4" stroke-linecap="round"/>
            {{-- Badge palang merah (+) PMI --}}
            <circle cx="57" cy="56" r="11" fill="#DC2626" stroke="#1E293B" stroke-width="2"/>
            <path d="M57 50.5V61.5M51.5 56H62.5" stroke="#FFFFFF" stroke-width="2.8" stroke-linecap="round"/>
            @break

        @case('shield-pmi-check')
            {{-- Perisai merah PMI --}}
            <path d="M40 13L62 21V38.5C62 52 52.5 61.5 40 66.5C27.5 61.5 18 52 18 38.5V21L40 13Z" fill="#DC2626" stroke="#1E293B" stroke-width="2.4" stroke-linejoin="round"/>
            {{-- Palang putih di tengah perisai --}}
            <rect x="36.5" y="27" width="7" height="20" rx="1" fill="#FFFFFF"/>
            <rect x="30" y="33.5" width="20" height="7" rx="1" fill="#FFFFFF"/>
            {{-- Badge centang hijau --}}
            <circle cx="57" cy="56" r="11" fill="#22C55E" stroke="#1E293B" stroke-width="2"/>
            <path d="M52 56.2L55.5 59.5L62.5 52.5" stroke="#FFFFFF" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
            @break
    @endswitch
</svg>
