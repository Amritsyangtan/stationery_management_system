<x-filament-widgets::widget>
    <div class="sp-welcome">
        <div class="sp-welcome-text">
            <div class="sp-welcome-greet">{{ $greet }}, {{ $name }} 👋</div>
            <div class="sp-welcome-sub">{{ $shop }} · {{ $day }}, {{ $date }}</div>
        </div>
        <div class="sp-welcome-actions">
            @foreach ($links as [$icon, $label, $url, $style])
                <a href="{{ $url }}" wire:navigate class="sp-action {{ $style === 'primary' ? 'is-primary' : '' }}">
                    <span class="sp-action-icon">{{ $icon }}</span>
                    <span>{{ $label }}</span>
                </a>
            @endforeach
        </div>
    </div>
</x-filament-widgets::widget>
