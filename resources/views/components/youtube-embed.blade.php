@props(['videoId'])

@php
    $id = is_string($videoId) && preg_match('/\A[A-Za-z0-9_-]{11}\z/', $videoId) === 1 ? $videoId : null;
@endphp

@if ($id)
    <div style="position: relative; width: 100%; padding-top: 56.25%;">
        <iframe
            src="https://www.youtube-nocookie.com/embed/{{ $id }}"
            title="Video YouTube"
            style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; border: 0;"
            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
            allowfullscreen
            loading="lazy"
            referrerpolicy="strict-origin-when-cross-origin"
        ></iframe>
    </div>
@endif
