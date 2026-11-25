@if($pages > 1)
<nav class="catalogue-pagination" aria-label="Pages du catalogue">
    @for($i = 1; $i <= $pages; $i++)
        <a href="?{{ http_build_query(array_replace(request()->query(), ['page' => $i])) }}" @if($page === $i) aria-current="page" @endif aria-label="Page {{ $i }}">{{ $i }}</a>
    @endfor
</nav>
@endif
