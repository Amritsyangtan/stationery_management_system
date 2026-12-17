{{-- Sidebar / Login मा देखिने पसलको Logo + नाम (सेटिङबाट) --}}
<span class="sp-brand">
    @if ($logo)
        <img src="{{ $logo }}" alt="{{ $name }}" class="sp-brand-logo">
    @else
        <span class="sp-brand-mark" aria-hidden="true">{{ mb_substr($name, 0, 1) }}</span>
    @endif
    <span class="sp-brand-text">
        <span class="sp-brand-name">{{ $name }}</span>
        @if ($sub)<span class="sp-brand-sub">{{ $sub }}</span>@endif
    </span>
</span>
