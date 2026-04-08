@props([
    'type',
    'brand' => null,
])

@php
    $brandKey = str()->lower((string) $brand);
@endphp

@if ($type === 'card' && str_contains($brandKey, 'visa'))
    <svg viewBox="0 0 64 40" fill="none" {{ $attributes->merge(['class' => 'h-10 w-14']) }}>
        <rect width="64" height="40" rx="12" fill="#F3F7FF"/>
        <path d="M21.5 28L15 12h6.14l3.87 10.82L28.84 12H35L28.46 28H21.5Z" fill="#1434CB"/>
        <path d="M37.54 12H43.3L39.7 28h-5.76l3.6-16Z" fill="#1434CB"/>
        <path d="M51.48 12.39c-1.14-.44-2.95-.92-5.2-.92-5.74 0-9.78 3.05-9.81 7.42-.03 3.23 2.89 5.03 5.09 6.1 2.25 1.09 3.01 1.79 3 2.76-.01 1.49-1.79 2.17-3.45 2.17-2.31 0-3.54-.35-5.44-1.19l-.77-.36-.81 5.03c1.35.62 3.84 1.16 6.43 1.19 6.09 0 10.05-3.01 10.09-7.68.02-2.56-1.53-4.51-4.88-6.12-2.03-1.03-3.27-1.72-3.26-2.76 0-.92.99-1.9 3.13-1.9 1.78-.03 3.07.39 4.08.82l.49.23.74-4.81Z" fill="#1434CB"/>
    </svg>
@elseif ($type === 'card' && str_contains($brandKey, 'master'))
    <svg viewBox="0 0 64 40" fill="none" {{ $attributes->merge(['class' => 'h-10 w-14']) }}>
        <rect width="64" height="40" rx="12" fill="#FFF7F2"/>
        <circle cx="26" cy="20" r="10" fill="#EB001B"/>
        <circle cx="38" cy="20" r="10" fill="#F79E1B"/>
        <path d="M32 12.55a10 10 0 010 14.9 10 10 0 010-14.9Z" fill="#FF5F00"/>
    </svg>
@elseif ($type === 'card' && (str_contains($brandKey, 'american') || str_contains($brandKey, 'amex')))
    <svg viewBox="0 0 64 40" fill="none" {{ $attributes->merge(['class' => 'h-10 w-14']) }}>
        <rect width="64" height="40" rx="12" fill="#EAF8FF"/>
        <rect x="10" y="11" width="44" height="18" rx="4" fill="#2E77BC"/>
        <path d="M20 24v-8h3.07l1.23 3.1L25.53 16h3.02v8h-2.14v-5.3L24.5 23.5h-.43l-1.92-4.8V24H20Z" fill="white"/>
        <path d="M31 24l3.15-8h2.65L40 24h-2.32l-.58-1.58h-3.2L33.34 24H31Zm3.47-3.35h1.96l-.98-2.69-.98 2.69Z" fill="white"/>
        <path d="M42 24v-8h2.37L47.1 20v-4h2.26v8h-2.23l-2.86-4.18V24H42Z" fill="white"/>
    </svg>
@elseif ($type === 'card' && str_contains($brandKey, 'discover'))
    <svg viewBox="0 0 64 40" fill="none" {{ $attributes->merge(['class' => 'h-10 w-14']) }}>
        <rect width="64" height="40" rx="12" fill="#FFF8F1"/>
        <path d="M15 25V15h4.25c3.07 0 5 1.88 5 4.98C24.25 23.1 22.28 25 19.2 25H15Zm2.44-2.1h1.57c1.66 0 2.8-1.06 2.8-2.92 0-1.87-1.14-2.88-2.8-2.88h-1.57v5.8Z" fill="#1F2A44"/>
        <path d="M27 25V15h2.42v10H27Z" fill="#1F2A44"/>
        <path d="M32 25V15h5.93v2.05h-3.5v1.96h3.38v2.02h-3.38v1.92h3.5V25H32Z" fill="#1F2A44"/>
        <path d="M40.5 25V15h3.86c1.83 0 3.07 1.08 3.07 2.72 0 1.1-.61 1.94-1.6 2.35 1.18.35 1.93 1.31 1.93 2.54C47.76 24.17 46.43 25 44.43 25H40.5Z" fill="#1F2A44"/>
        <path d="M49 23.4c1.6-1.1 2.96-2.65 3.87-4.4.36-.68.64-1.38.85-2.1h4.28c-.3 1.74-.96 3.4-1.95 4.88A13.56 13.56 0 0149 23.4Z" fill="#F58220"/>
    </svg>
@elseif ($type === 'bank_account')
    <svg viewBox="0 0 64 40" fill="none" {{ $attributes->merge(['class' => 'h-10 w-14']) }}>
        <rect width="64" height="40" rx="12" fill="#EEFDF7"/>
        <path d="M32 9 14 17v3h36v-3L32 9Z" fill="#047857"/>
        <path d="M18 23h4v8h-4v-8Zm8 0h4v8h-4v-8Zm8 0h4v8h-4v-8Zm8 0h4v8h-4v-8Z" fill="#059669"/>
        <path d="M14 32h36v3H14v-3Z" fill="#047857"/>
    </svg>
@else
    <svg viewBox="0 0 64 40" fill="none" {{ $attributes->merge(['class' => 'h-10 w-14']) }}>
        <rect width="64" height="40" rx="12" fill="#F1F5F9"/>
        <rect x="10" y="12" width="44" height="16" rx="6" fill="#475569"/>
        <rect x="14" y="17" width="16" height="3" rx="1.5" fill="#CBD5E1"/>
    </svg>
@endif
