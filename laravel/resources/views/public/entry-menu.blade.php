<nav class="entry-menu" aria-label="Navigation principale" data-default-icon="{{ $catalogueOpen ? 'Catalogue' : 'Variance' }}">
    <a class="brand" href="/" data-icon="Variance" @if(!$catalogueOpen) aria-current="page" @endif>Variance</a>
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
    <a href="/tutoriel.php" data-icon="Tutoriel">Tutoriel</a>
    <a href="/apropos.php" data-icon="A_Propos">À propos</a>
    <a href="mailto:variance@unil.ch" data-icon="Contact">Contact</a>
    <a href="/admin/" data-icon="Admin">Admin</a>
    <img class="entry-pictogram" src="/variance-design/{{ $catalogueOpen ? 'Catalogue' : 'Variance' }}.svg" alt="" aria-hidden="true" width="180" height="130">
</nav>
