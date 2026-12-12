<div @class(['ur-quota', 'ur-quota--compact' => $compact])>
    @foreach ($groups as $group)
        <section class="ur-quota__module">
            <div class="ur-quota__label">{{ $group['label'] }}</div>
            <div class="ur-quota__items">
                @foreach ($group['items'] as $item)
                    <div class="ur-quota__item ur-quota__item--{{ $item['state'] }}" title="{{ $item['label'] }}">
                        <span>{{ $compact ? $item['short'] : $item['label'] }}</span>
                        <strong>{{ $item['value'] }}</strong>
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach
</div>
