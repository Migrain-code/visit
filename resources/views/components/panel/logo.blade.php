@props(['size' => 36, 'light' => false])
@php
    // Marka işareti "Yayla yolu": sarı zemin, yayla, kıvrılan yol, tepede ev.
    // Koyu zeminde (light) yayla beyaz, yol lacivert olur; yoksa yayla zeminle birleşir.
    $hill = $light ? '#fff' : '#0d2544';
    $road = $light ? '#0d2544' : '#fff';
@endphp
<svg {{ $attributes }} width="{{ $size }}" height="{{ $size }}" viewBox="0 0 48 48" aria-hidden="true" focusable="false"><rect width="48" height="48" rx="14" fill="#ffc530"/><path d="M0 31 C12 23 27 17 48 25 V34 A14 14 0 0 1 34 48 H14 A14 14 0 0 1 0 34 Z" fill="{{ $hill }}"/><path d="M31 48 C31 42 19.5 41 21 35.5 C22.4 31 29.5 30.5 28.6 25.2" fill="none" stroke="{{ $road }}" stroke-width="3.4"/><circle cx="28.6" cy="25.2" r="1.7" fill="{{ $road }}"/><path d="M25.6 21.4 V17.6 L29 14.4 L32.4 17.6 V21.4 Z" fill="#0d2544" stroke="#0d2544" stroke-width=".8" stroke-linejoin="round"/></svg>
