@php
    $activePage = $activePage ?? ($catalogueOpen ? 'catalogue' : 'landing');
    $defaultIcon = ['landing' => 'Variance', 'catalogue' => 'Catalogue', 'tutorial' => 'Tutoriel', 'about' => 'A_Propos', 'contact' => 'Contact'][$activePage];
@endphp
<nav class="entry-menu" aria-label="Navigation principale" data-default-icon="{{ $defaultIcon }}">
    @if($activePage === 'landing')
        <div class="entry-landing-links">
            <div class="entry-primary-links">
                <a class="brand" href="/" data-icon="Variance" aria-current="page">Variance</a>
                <a href="/catalogue" data-icon="Catalogue">Catalogue</a>
                <a href="/tutoriel" data-icon="Tutoriel">Tutoriel</a>
                <a href="/a-propos" data-icon="A_Propos">À propos</a>
                <a href="/contact" data-icon="Contact">Contact</a>
            </div>
            <div class="entry-secondary-links">
                @if(app()->environment('local') && is_file(storage_path('app/private/public-demo-import.json')) && (json_decode(file_get_contents(storage_path('app/private/public-demo-import.json')), true)['state'] ?? null) === 'prepared')
                    <a href="/variance-design/local-demo.html">Démonstrations du lecteur</a>
                @endif
                <a href="/admin/" data-icon="Admin">Admin</a>
            </div>
        </div>
    @else
    <a class="brand" href="/" data-icon="Variance" @if($activePage === 'landing') aria-current="page" @endif>Variance</a>
    <a href="/catalogue" data-icon="Catalogue" @if($catalogueOpen) aria-current="page" @endif>Catalogue</a>
    @if($catalogueOpen)
        <div class="catalogue-tree">
            @include('public.designed-section', ['elements' => $main, 'group' => 'main', 'heading' => 'Réécritures autographiques'])
            @if(count($allographic))
                @include('public.designed-section', ['elements' => $allographic, 'group' => 'allographic', 'heading' => 'Réécritures allographiques'])
            @endif
            @include('public.design-pagination')
        </div>
    @endif
    @if(app()->environment('local') && is_file(storage_path('app/private/public-demo-import.json')) && (json_decode(file_get_contents(storage_path('app/private/public-demo-import.json')), true)['state'] ?? null) === 'prepared')
        <a href="/variance-design/local-demo.html">Démonstrations du lecteur</a>
    @endif
    <a href="/tutoriel" data-icon="Tutoriel" @if($activePage === 'tutorial') aria-current="page" @endif>Tutoriel</a>
    <a href="/a-propos" data-icon="A_Propos" @if($activePage === 'about') aria-current="page" @endif>À propos</a>
    <a href="/contact" data-icon="Contact" @if($activePage === 'contact') aria-current="page" @endif>Contact</a>
    <a href="/admin/" data-icon="Admin">Admin</a>
    @endif
    <img class="entry-pictogram" src="/variance-design/{{ $defaultIcon }}.svg" alt="" aria-hidden="true" width="180" height="130">
</nav>
