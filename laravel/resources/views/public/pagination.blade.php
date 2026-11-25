@if($pages > 1)
<div class="catalogue__pagination pull-right">
    <span class="smaller-1">pages</span>
    @for($i = 1; $i <= $pages; $i++)
        <a class="item {{ $page === $i ? 'active' : '' }}" href="?{{ http_build_query(array_replace(request()->query(), ['page' => $i])) }}">{{ $i }}</a>
    @endfor
</div>
@endif
