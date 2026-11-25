<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $resolved->work['title'] }} — Variance</title>
    <link rel="icon" type="image/svg+xml" href="/variance-design/Favicon.svg">
    <link rel="preload" href="/variance-design/ISCitadel-Regular.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="/variance-design/entry.css">
    <link rel="stylesheet" href="/variance-design/reader.css?v=reader-navigation-1">
    <script src="/variance-design/reader.js?v=reader-navigation-1" defer></script>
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
                <p>Les inventaires de variantes restent disponibles dans le lecteur complet.</p>
                <a class="reader-legacy-link" href="{{ $resolved->href }}">Ouvrir le lecteur complet</a>
                @if($resolved->notice)
                    <a class="reader-notice-link" href="{{ $resolved->notice }}" target="_blank" rel="noopener">Notice <span class="visually-hidden">(nouvel onglet)</span></a>
                @endif
            </div>
            @if($chapters['state'] === 'available')
                <details class="reader-chapters">
                    <summary>Chapitres</summary>
                    <p class="reader-chapter-help">Chaque titre rejoint les pages correspondantes des deux textes.</p>
                    <table><thead><tr><th>Source</th><th>Cible</th></tr></thead><tbody>
                    @foreach($chapters['rows'] as $chapter)
                        <tr data-reader-chapter data-source-page="{{ $chapter['start_line_source'] }}" data-target-page="{{ $chapter['start_line_target'] }}"
                            data-source-volume="{{ $chapter['id_tome_source'] }}" data-target-volume="{{ $chapter['id_tome_target'] }}">
                            @foreach(['source', 'target'] as $role)
                                <td>@if(trim($chapter['label_'.$role]) !== '')<button type="button" data-chapter-link disabled>{{ $chapter['level'] }} — {{ $chapter['label_'.$role] }}</button>@else<span aria-label="Sans titre">—</span>@endif</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody></table>
                    <p class="reader-chapter-status" role="status"></p>
                    <noscript>Pour suivre les chapitres sans JavaScript, ouvrez le lecteur complet.</noscript>
                </details>
            @elseif(in_array($chapters['state'], ['ambiguous', 'unavailable'], true))
                <p class="reader-chapter-help">Le chapitrage n’est pas disponible dans cet aperçu.</p>
            @endif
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
                            @if($media[$role]['count'] > 0)
                                <div class="reader-facsimile" data-reader-media="{{ $role }}" data-image-count="{{ $media[$role]['count'] }}" data-image-base="{{ $media[$role]['base'] }}">
                                    <div class="reader-image-controls">
                                        <button type="button" data-image-prev disabled aria-label="Fac-similé précédent">←</button>
                                        <label for="reader-image-{{ $role }}">Image</label>
                                        <input id="reader-image-{{ $role }}" type="number" min="1" max="{{ $media[$role]['count'] }}" value="1" data-image-index aria-label="Numéro du fac-similé {{ $role === 'source' ? 'source' : 'cible' }}" disabled>
                                        <span>sur {{ $media[$role]['count'] }}</span>
                                        <button type="button" data-image-next disabled aria-label="Fac-similé suivant">→</button>
                                        <a data-image-open href="{{ $media[$role]['base'] }}1" target="_blank" rel="noopener">Agrandir <span class="visually-hidden">(nouvel onglet)</span></a>
                                    </div>
                                    <img data-facsimile-image src="{{ $media[$role]['base'] }}1" alt="Fac-similé {{ $role === 'source' ? 'source' : 'cible' }}, image 1 sur {{ $media[$role]['count'] }}">
                                    <p data-image-status role="status"></p>
                                    <noscript><p>La première image est affichée. La navigation entre images nécessite JavaScript.</p></noscript>
                                </div>
                            @else
                                <p class="reader-image-missing">Aucun fac-similé disponible pour ce texte dans cet aperçu.</p>
                            @endif
                            <div class="reader-text" data-reader-text="{{ $role }}" tabindex="0" role="region" aria-labelledby="reader-{{ $role }}-label">{!! $content->componentHtml($role.'.xhtml') !!}</div>
                        </section>
                    @endforeach
                </div>
            @endif
        </main>
    </div>
</body>
</html>
