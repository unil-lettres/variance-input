@php
    $activePage = $activePage ?? ($catalogueOpen ? 'catalogue' : 'landing');
    $defaultIcon = ['landing' => 'Variance', 'catalogue' => 'Catalogue', 'tutorial' => 'Tutoriel', 'about' => 'A_Propos', 'contact' => 'Contact', 'partners' => 'A_Propos', 'scientific' => 'A_Propos'][$activePage];
@endphp
<nav class="entry-menu" aria-label="Navigation principale" data-default-icon="{{ $defaultIcon }}">
    <div class="entry-landing-links">
        <div class="entry-primary-links">
            <a class="brand" href="/" data-icon="Variance" @if($activePage === 'landing') aria-current="page" @endif>Variance</a>
            <a href="/catalogue" data-icon="Catalogue" @if($activePage === 'catalogue') aria-current="page" @endif>Catalogue</a>
            <a href="/a-propos" data-icon="A_Propos" @if($activePage === 'about') aria-current="page" @endif>À propos</a>
            <a href="/tutoriel" data-icon="Tutoriel" @if($activePage === 'tutorial') aria-current="page" @endif>Tutoriel</a>
            <a href="/partenaires.php" data-icon="A_Propos" @if($activePage === 'partners') aria-current="page" @endif>Partenaires</a>
            <a href="/direction-scientifique.php" data-icon="A_Propos" @if($activePage === 'scientific') aria-current="page" @endif>Direction scientifique</a>
        </div>
        <div class="entry-secondary-links">
            <a href="/admin/" data-icon="Admin">Admin</a>
            <a href="/contact" data-icon="Contact" @if($activePage === 'contact') aria-current="page" @endif>Contact</a>
            @if(app()->environment('local') && is_file(storage_path('app/private/public-demo-import.json')) && (json_decode(file_get_contents(storage_path('app/private/public-demo-import.json')), true)['state'] ?? null) === 'prepared')
                <a href="/variance-design/local-demo.html">Démonstrations du lecteur</a>
            @endif
        </div>
    </div>
    <img class="entry-pictogram" src="/variance-design/{{ $defaultIcon }}.svg" alt="" aria-hidden="true" width="180" height="130">
    @if($catalogueOpen ?? false)
        <section class="catalogue-work-preview" id="catalogue-work-preview" hidden aria-labelledby="catalogue-work-preview-title">
            <header>
                <h2 id="catalogue-work-preview-title" class="visually-hidden"></h2>
                <button type="button" data-work-preview-close aria-label="Fermer la présentation de l’œuvre" title="Fermer la présentation">×</button>
            </header>
            <div class="catalogue-work-preview-content" data-work-preview-content></div>
        </section>
    @endif
    <a class="public-signature" href="https://www.unil.ch/" aria-label="Université de Lausanne">
        <img src="/variance-design/unil-logo-black.svg" alt="Université de Lausanne" width="100" height="47">
    </a>
</nav>
