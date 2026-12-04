@props([
    'size' => 'md',
    'showWordmark' => true,
])

@php
    $sizeClasses = match ($size) {
        'sm' => [
            'gap' => 'gap-2.5',
            'svg' => 'h-6 w-auto',
            'wordmark' => 'text-lg',
        ],
        default => [
            'gap' => 'gap-3',
            'svg' => 'h-7 w-auto',
            'wordmark' => 'text-xl',
        ],
    };
@endphp

<span {{ $attributes->class(['inline-flex items-center', $sizeClasses['gap']]) }}>
    <svg
        width="42"
        height="28"
        viewBox="0 0 42 28"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
        class="{{ $sizeClasses['svg'] }} shrink-0"
        @if ($showWordmark)
            aria-hidden="true"
        @else
            role="img"
            aria-label="KasKita"
        @endif
    >
        <path
            d="M1 4H4.8V24H1V4ZM10.6 4H15.2L4.8 17V11.25L10.6 4ZM6.6 14.8L9.3 11.4L15.6 24H11.2L6.6 14.8Z"
            fill="#0F172A"
        />
        <path
            d="M17.5 4H21.3V24H17.5V4ZM27.1 4H31.7L21.3 17V11.25L27.1 4ZM23.1 14.8L25.8 11.4L32.1 24H27.7L23.1 14.8Z"
            fill="#0F172A"
        />
        <circle cx="37.8" cy="21.2" r="2.8" fill="#059669" />
    </svg>

    @if ($showWordmark)
        <span class="{{ $sizeClasses['wordmark'] }} font-semibold tracking-tight text-slate-900">
            KasKita
        </span>
    @endif
</span>
