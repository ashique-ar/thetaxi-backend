@php
    $embedVideoId = null;
    $mediaUrl = $videoUrl ?? '';
    if (filled($mediaUrl)) {
        $parts = parse_url($mediaUrl);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');

        if (in_array($host, ['youtube.com', 'www.youtube.com'], true) && $path === '/watch') {
            parse_str((string) ($parts['query'] ?? ''), $query);
            $embedVideoId = $query['v'] ?? null;
        } elseif (in_array($host, ['youtube.com', 'www.youtube.com'], true)
            && preg_match('~^/(?:embed|shorts|live)/([A-Za-z0-9_-]{11})/?$~', $path, $matches)) {
            $embedVideoId = $matches[1];
        } elseif (in_array($host, ['youtu.be', 'www.youtu.be'], true)
            && preg_match('~^/([A-Za-z0-9_-]{11})/?$~', $path, $matches)) {
            $embedVideoId = $matches[1];
        }

        if (!is_string($embedVideoId) || !preg_match('/^[A-Za-z0-9_-]{11}$/', $embedVideoId)) {
            $embedVideoId = null;
        }
    }
@endphp

@if (($mediaType ?? 'image') === 'video' && $embedVideoId)
    <iframe
        class="{{ $videoClass ?? '' }}"
        src="https://www.youtube-nocookie.com/embed/{{ $embedVideoId }}?rel=0"
        title="{{ $title ?? 'Why choose us video' }}"
        loading="lazy"
        referrerpolicy="strict-origin-when-cross-origin"
        allow="accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture; web-share"
        allowfullscreen></iframe>
@else
    <img
        class="{{ $imageClass ?? '' }}"
        src="{{ $imageUrl }}"
        alt="{{ $title ?? '' }}"
        width="{{ $width ?? 1600 }}"
        height="{{ $height ?? 900 }}"
        loading="lazy">
@endif
