@props(['size' => 36, 'light' => false])
<svg {{ $attributes }} width="{{ $size }}" height="{{ $size }}" viewBox="0 0 36 36" aria-hidden="true" focusable="false"><rect width="36" height="36" rx="11" fill="{{ $light ? '#fff' : '#0d2544' }}"/><circle cx="24.5" cy="12" r="4.5" fill="#ffc530"/><path d="M5 28l9-12 6 8 4-5 7 9z" fill="{{ $light ? '#0d2544' : '#fff' }}"/></svg>
