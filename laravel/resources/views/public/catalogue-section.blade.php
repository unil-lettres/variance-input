@if($group === 'main')
<style>
    #General-Wrapper .catalogue .catalogue__section-title { font-size: 1.65rem; font-variant: small-caps; letter-spacing: .035em; margin: 1.5em 0 1em; padding: 0; }
    #General-Wrapper .catalogue .catalogue__author { font-size: 1.35rem; }
    #General-Wrapper .catalogue .catalogue__work-title { font-size: 1.15rem; padding-left: 15px; }
    .catalogue-comparisons--compact .wrapper_flex { display: grid; grid-template-columns: minmax(0, 1fr) 1.5em minmax(0, 1fr); align-items: center; }
    @media (min-width: 1200px) {
        .catalogue-work--wide { width: calc(100% + 100px); }
        .catalogue-work--wide > .img { width: 25%; }
        .catalogue-work--wide > .col-sm-8 { width: 75%; }
    }
    .catalogue-comparisons--compact .wrapper_flex > div { min-width: 0; }
    .catalogue-comparisons--compact .comparison-label-short { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .catalogue-comparisons--compact .comparison-label-target { text-align: right; }
    .catalogue-comparisons--compact .wrapper_flex .arrow-versions,
    .catalogue-comparisons--compact .wrapper_flex:hover .arrow-versions { animation: none; margin-left: 0; }
    .catalogue-comparisons--compact .wrapper_menu_a { display: block; }
    .catalogue-comparisons--compact .wrapper_menu_a:focus-visible { outline: 2px solid currentColor; outline-offset: 2px; }
</style>
@endif
<div class="row catalogue__title">
    @if($group === 'main')
        <h2 class="col-sm-9" style="padding-left:0">Catalogue</h2>
        @include('public.pagination', ['position' => 'top'])
    @else
        <h3 class="catalogue__section-title">Réécritures allographiques</h3>
    @endif
</div>
@if($group === 'main')
<div class="row"><h3 class="catalogue__section-title">Réécritures autographiques</h3></div>
@endif
@php($previousAuthor = null)
@foreach($elements as $work)
    @php($firstAuthor = $work['a_id'] !== $previousAuthor)
    <div class="catalogue__item row{{ $firstAuthor ? '' : ' author_'.$work['a_id'] }}" @if(!$firstAuthor) style="display:none" @endif>
        @if($firstAuthor)
            @php($name = explode(' ', $work['a_name'], 2))
            <h4 class="catalogue__author">
                <a href="javascript:void(0);" onclick="$('.author_{{ $work['a_id'] }}').slideToggle('slow');"><span>{{ $name[0] }}</span> {{ $name[1] ?? '' }}</a>
            </h4>
            <div class="author_{{ $work['a_id'] }}" style="display:none">
        @endif
        <h5 class="catalogue__work-title">
            <a href="javascript:void(0);" onclick="$('.work_{{ $work['w_id'] }}').slideToggle('slow');">{{ $work['w_title'] }}</a>
        </h5>
        <div class="work_{{ $work['w_id'] }} catalogue-work--wide" style="display:none">
            <div class="img col-sm-4">
                <img class="img-responsive" src="{{ $work['w_image'] ? \App\Services\PublicUrls::cover($work['w_image']) : '/img/cover_site/main_visuel.png' }}" alt="{{ $work['w_title'] }}" onerror="this.onerror=null;this.src='/img/cover_site/main_visuel.png';" />
            </div>
            <div class="col-sm-8">
                {{-- Descriptions are existing editorial HTML, as in the legacy catalogue. --}}
                <div><p>{!! $work['w_desc'] !!}</p></div>
                <p><strong>Comparaison{{ count($work['comparisons']) > 1 ? 's' : '' }}</strong></p>
                <style>
                    .wrapper_flex { display: flex; padding: 5px 0 5px; border-bottom: #f1f1f1 1px solid; }
                    .wrapper_flex > div { flex: 1; }
                    #General-Wrapper .content-cover ul.catalogue-versions { padding-bottom: 0 !important; }
                    .wrapper_flex:hover { background-color: #EEEEEE; }
                    .dia_btn { margin-top: 1em }
                </style>
                <div class="catalogue-comparisons--compact">
                    @foreach($work['comparisons'] as $comparison)
                        <a class="wrapper_menu_a" title="{{ $comparison['label'] }} → {{ $comparison['t_name'] }}" aria-label="Comparer : {{ $comparison['label'] }} → {{ $comparison['t_name'] }}" href="{{ $comparison['href'] }}">
                            <div class="wrapper_flex" aria-hidden="true">
                                <div><span class="comparison-label-short">{{ $comparison['short_source'] }}</span></div>
                                <div style="text-align: center"><span class="arrow-versions">&rarr;</span></div>
                                <div class="comparison-label-target"><span class="comparison-label-short">{{ $comparison['short_target'] }}</span></div>
                            </div>
                        </a>
                    @endforeach
                </div>
                <br style="clear:both" />
                @if($work['notice'])
                    <div class="dia_btn align-right primary small"><a href="{{ $work['notice'] }}" target="_blank">Notice</a></div>
                @endif
            </div>
        </div>
        @if($firstAuthor)
            </div>
        @endif
    </div>
    @php($previousAuthor = $work['a_id'])
@endforeach
@if(!count($elements))
    <div class="text-muted" style="padding: 10px 0;">Aucune comparaison publiée pour le moment.</div>
@endif
@if($group === 'main')
    @include('public.pagination', ['position' => 'bottom'])
@endif
