<section class="catalogue-group" aria-labelledby="group-{{ $group }}">
    <h2 id="group-{{ $group }}">{{ $heading }}</h2>
    @foreach(collect($elements)->groupBy('a_id') as $authorId => $works)
        <details class="catalogue-author" name="catalogue-author">
            <summary>{{ $works->first()['a_name'] }}</summary>
            <div class="catalogue-works">
                @foreach($works as $work)
                    <details class="catalogue-work" name="work-{{ $group }}-{{ $authorId }}">
                        <summary>{{ $work['w_title'] }}</summary>
                        <ul class="comparison-list" aria-label="Comparaisons de {{ $work['w_title'] }}">
                            @foreach($work['comparisons'] as $comparison)
                                <li><a href="{{ $comparison['href'] }}" aria-label="Comparer : {{ $comparison['label'] }} → {{ $comparison['t_name'] }}">
                                    <span>{{ $comparison['label'] }}</span><span aria-hidden="true">↔</span><span>{{ $comparison['t_name'] }}</span>
                                </a></li>
                            @endforeach
                        </ul>
                        @if($work['w_desc'] || $work['w_image'] || $work['notice'])
                            <aside class="work-information" tabindex="0" aria-label="Présentation de {{ $work['w_title'] }}">
                                @if($work['w_image'])
                                    <img src="{{ \App\Services\PublicUrls::cover($work['w_image']) }}" alt="{{ $work['w_title'] }}" loading="lazy">
                                @endif
                                <div>{!! $work['w_desc'] !!}</div>
                                @if($work['notice'])
                                    <a class="notice-link" href="{{ $work['notice'] }}" target="_blank" rel="noopener">Notice (PDF) <span class="visually-hidden">(nouvel onglet)</span></a>
                                @endif
                            </aside>
                        @endif
                    </details>
                @endforeach
            </div>
        </details>
    @endforeach
    @if(!count($elements))
        <p>Aucune comparaison publiée pour le moment.</p>
    @endif
</section>
