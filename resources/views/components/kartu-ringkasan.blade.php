@props(['meta' => null])

<article {{ $attributes->class('stat-card') }}>
    <div>
        @if ($icon)
            <span class="stat-card__icon"><x-ikon :name="$iconName ?? 'money'" /></span>
        @endif
        <span class="stat-card__label">{{ $label }}</span>
    </div>
    @if ($tag)
        <span class="stat-card__tag stat-card__tag--{{ $tagStatus }}">{{ $tag }}</span>
    @endif
    <strong class="stat-card__value">{{ $value }}</strong>
    @if ($detail || $meta)
        <small class="stat-card__detail">
            @if ($detail)
                <span>{{ $detail }}</span>
            @endif
            @if ($meta)
                <span class="stat-card__detail-meta">{{ $meta }}</span>
            @endif
        </small>
    @endif
</article>
