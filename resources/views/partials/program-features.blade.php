@php($features = collect($plan->features ?? [])->values())
@if($features->isNotEmpty())
    <ul class="pricing-features">
        @foreach($features->take(6) as $feature)
            <li><i class="fas fa-check-circle" aria-hidden="true"></i> {{ $feature }}</li>
        @endforeach
    </ul>
    @if($features->count() > 6)
        <details class="program-more">
            <summary><span class="more-label">Lihat {{ $features->count() - 6 }} fitur lainnya</span><span class="less-label">Tampilkan lebih sedikit</span></summary>
            <ul class="pricing-features">
                @foreach($features->skip(6) as $feature)
                    <li><i class="fas fa-check-circle" aria-hidden="true"></i> {{ $feature }}</li>
                @endforeach
            </ul>
        </details>
    @endif
@endif
