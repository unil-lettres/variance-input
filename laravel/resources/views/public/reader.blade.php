<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $resolved->work['title'] }} — Variance</title>
    <link rel="icon" type="image/svg+xml" href="/variance-design/Favicon.svg">
    <link rel="preload" href="/variance-design/ISCitadel-Regular.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="/variance-design/entry.css">
    <link rel="stylesheet" href="/variance-design/reader.css">
    <script src="/variance-design/reader.js" defer></script>
</head>
<body class="variance-entry reader-page">
    <a class="skip-link" href="#reader-main">Aller aux textes</a>
    <div class="reader-shell">
        <aside class="reader-sidebar">
            <nav class="reader-menu" aria-label="Navigation principale">
                <a class="brand" href="/">Variance</a>
                <a href="/catalogue">Catalogue</a>
                <a href="/tutoriel">Tutoriel</a>
                <a href="/a-propos">À propos</a>
                <a href="/contact">Contact</a>
            </nav>
            <div class="reader-context">
                <p>{{ $resolved->author['name'] }}</p>
                <h1>{{ $resolved->work['title'] }}</h1>
                <p>Comparaison {{ $resolved->comparison['number'] }}</p>
            </div>
            <div class="reader-preview-note">
                <p>Aperçu des textes comparés.</p>
                <p>Les fac-similés, les inventaires de variantes et le chapitrage restent disponibles dans le lecteur complet.</p>
                <a class="reader-legacy-link" href="{{ $resolved->href }}">Ouvrir le lecteur complet</a>
                @if($resolved->notice)
                    <a class="reader-notice-link" href="{{ $resolved->notice }}" target="_blank" rel="noopener">Notice <span class="visually-hidden">(nouvel onglet)</span></a>
                @endif
            </div>
        </aside>
        <main id="reader-main" class="reader-main" tabindex="-1">
            @if($content === null)
                <article class="reader-unavailable" aria-labelledby="reader-unavailable-title">
                    <h2 id="reader-unavailable-title">{{ $status === 503 ? 'Comparaison momentanément indisponible' : 'Comparaison non disponible dans cet aperçu' }}</h2>
                    <p>Les textes n’ont pas pu être affichés ensemble. Vous pouvez revenir au catalogue ou consulter le lecteur complet.</p>
                    <a href="/catalogue">Retour au catalogue</a>
                </article>
            @else
                <nav class="reader-pane-links" aria-label="Accéder aux textes">
                    <a href="#reader-source-pane">Texte source</a>
                    <a href="#reader-target-pane">Texte cible</a>
                </nav>
                <div class="reader-columns">
                    @foreach(['source' => ['Texte source', $resolved->source], 'target' => ['Texte cible', $resolved->target]] as $role => [$label, $version])
                        <section id="reader-{{ $role }}-pane" class="reader-pane" aria-labelledby="reader-{{ $role }}-label">
                            <header class="reader-pane-heading">
                                <p>{{ $label }}</p>
                                <h2 id="reader-{{ $role }}-label">{{ $version['name'] }}</h2>
                            </header>
                            <div class="reader-text" data-reader-text="{{ $role }}" tabindex="0" role="region" aria-labelledby="reader-{{ $role }}-label">{!! $content->componentHtml($role.'.xhtml') !!}</div>
                        </section>
                    @endforeach
                </div>
            @endif
        </main>
    </div>
</body>
</html>
