@props(['icon' => 'plus', 'variant' => 'dark'])

@php
    $isLight = $variant === 'light';
@endphp

<div class="flex items-start justify-between gap-3 px-5 py-4 {{ $isLight ? 'border-b border-line/80 bg-white text-navy' : 'bg-navy text-white' }}">
    <div class="flex min-w-0 items-start gap-3">
        <span class="grid size-9 shrink-0 place-items-center rounded-lg {{ $isLight ? 'border border-brand/10 bg-brand/10 text-brand' : 'bg-white/15 text-white' }}" aria-hidden="true">
            @if ($icon === 'pencil')
                <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m4 16 10.5-10.5a2.12 2.12 0 0 1 3 3L7 19H4v-3Z" />
                    <path stroke-linecap="round" d="m13 7 4 4" />
                </svg>
            @elseif ($icon === 'user-plus')
                <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.5a6 6 0 0 0-12 0M9 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM19 8v6M16 11h6" />
                </svg>
            @elseif ($icon === 'user-edit')
                <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.5a6 6 0 0 0-12 0M9 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM15 16.5l4.75-4.75a1.77 1.77 0 0 1 2.5 2.5L17.5 18.99 14 20l1-3.5Z" />
                </svg>
            @elseif ($icon === 'key')
                <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <circle cx="8.5" cy="15.5" r="4" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="m11.5 12.5 8-8M16 5l3 3M14 7l3 3" />
                </svg>
            @elseif ($icon === 'settings-2')
                <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" d="M20 7h-9M14 17H5" />
                    <circle cx="7" cy="7" r="3" />
                    <circle cx="17" cy="17" r="3" />
                </svg>
            @elseif ($icon === 'clipboard-list')
                <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5.25h6M9 3.75h6a1.5 1.5 0 0 1 1.5 1.5v.75h1.75A1.75 1.75 0 0 1 20 7.75v11.5A1.75 1.75 0 0 1 18.25 21H5.75A1.75 1.75 0 0 1 4 19.25V7.75A1.75 1.75 0 0 1 5.75 6H7.5v-.75A1.5 1.5 0 0 1 9 3.75Z" />
                    <path stroke-linecap="round" d="M8 10.5h8M8 14h8M8 17.5h4" />
                </svg>
            @elseif ($icon === 'layers')
                <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m12 3.75 8.25 4.5L12 12.75 3.75 8.25 12 3.75Z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="m5.25 11.25-1.5.82L12 16.25l8.25-4.18-1.5-.82M5.25 15.25l-1.5.82L12 20.25l8.25-4.18-1.5-.82" />
                </svg>
            @else
                <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" d="M12 5v14M5 12h14" />
                </svg>
            @endif
        </span>

        <div class="min-w-0">
            {{ $title }}
            @isset($subtitle)
                {{ $subtitle }}
            @endisset
        </div>
    </div>

    @isset($close)
        {{ $close }}
    @endisset
</div>
