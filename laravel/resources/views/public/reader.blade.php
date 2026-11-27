<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $resolved->work['title'] }} — Variance</title>
    <link rel="icon" type="image/svg+xml" href="/variance-design/Favicon.svg">
    <link rel="preload" href="/variance-design/ISCitadel-Regular.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="/variance-design/entry.css">
    <link rel="stylesheet" href="/variance-design/reader.css?v=reader-banner-flow-1">
    <noscript><link rel="stylesheet" href="/variance-design/reader-no-script.css?v=reader-banner-flow-1"></noscript>
    <script src="/variance-design/reader-copy.js?v=reader-banner-flow-1" defer></script>
    <script src="/variance-design/reader.js?v=reader-banner-flow-1" defer></script>
</head>
<body class="variance-entry reader-page">
    @if($content !== null)
        <a class="skip-link" href="#reader-source-text">Aller au texte source</a>
        <a class="skip-link" href="#reader-target-text">Aller au texte cible</a>
    @else
        <a class="skip-link" href="#reader-main">Aller au contenu</a>
    @endif
    <button type="button" class="reader-context-toggle" data-context-toggle hidden aria-expanded="true" aria-controls="reader-context-bar" aria-label="Masquer les informations de la comparaison" title="Masquer les informations de la comparaison">i</button>
    <div class="reader-shell">
        <aside class="reader-sidebar">
            <div class="reader-sidebar-upper">
            <div class="reader-sidebar-base" data-sidebar-base>
            <div class="reader-sidebar-information">
            <nav class="reader-menu" aria-label="Navigation principale">
                <a class="brand" href="/">Variance</a>
                <a href="/catalogue">Catalogue</a>
                @if(app()->environment('local') && is_file(storage_path('app/private/public-demo-import.json')) && (json_decode(file_get_contents(storage_path('app/private/public-demo-import.json')), true)['state'] ?? null) === 'prepared')
                    <a href="/variance-design/local-demo.html">Démonstrations du lecteur</a>
                @endif
                <a href="/tutoriel">Tutoriel</a>
                <a href="/a-propos">À propos</a>
                <a href="/contact">Contact</a>
                <a href="/admin/">Admin</a>
            </nav>
            <div class="reader-preview-note">
                <p>Aperçu des textes comparés.</p>
                <a class="reader-legacy-link" href="{{ $resolved->href }}">Ouvrir le lecteur complet</a>
            </div>
            </div>
            </div>
            @if($content !== null)
                <section class="reader-drawer" data-transformation-drawer hidden aria-labelledby="reader-drawer-title">
                    <header class="reader-drawer-heading">
                        <h2 id="reader-drawer-title" tabindex="-1">Transformations</h2>
                        <button type="button" data-drawer-close aria-label="Fermer le panneau" title="Fermer le panneau">
                            <span class="reader-control-icon" data-control-icon="close" aria-hidden="true"></span>
                        </button>
                    </header>
                    <div class="reader-drawer-content" data-drawer-content></div>
                </section>
            @endif
            </div>
            <div class="reader-sidebar-lower">
            @if($content !== null)
                <section class="reader-variations" aria-labelledby="reader-variations-label">
                    <h2 id="reader-variations-label">Transformations</h2>
                    <div class="reader-transformation-buttons" data-transformation-buttons hidden></div>
                    @foreach(['s' => 'Suppressions', 'i' => 'Insertions', 'd' => 'Déplacements', 'r' => 'Remplacements'] as $kind => $label)
                        <details class="reader-inventory">
                            <summary id="reader-inventory-{{ $kind }}"><span class="reader-tool-icon" data-tool-icon="{{ ['s' => 'Suppression', 'i' => 'Insertion', 'r' => 'Remplacement', 'd' => 'Deplacement'][$kind] }}" aria-hidden="true"></span>{{ $label }}<span data-inventory-count="{{ $kind }}"></span></summary>
                            @if(trim($content->componentHtml($kind.'.xhtml')) === '')
                                <p class="reader-inventory-empty">Aucune variante dans cet inventaire.</p>
                            @else
                                <ol data-reader-inventory="{{ $kind }}" tabindex="0" aria-labelledby="reader-inventory-{{ $kind }}">{!! $content->componentHtml($kind.'.xhtml') !!}</ol>
                            @endif
                        </details>
                    @endforeach
                    <p data-variation-status role="status"></p>
                    <noscript><p>Les inventaires sont consultables. La navigation simultanée dans les deux textes et les filtres nécessitent JavaScript.</p></noscript>
                </section>
            @endif
            <div class="reader-sidebar-tools">
                <div class="reader-utility-buttons" data-reader-tool-buttons hidden></div>
            @if($content !== null)
                <details class="reader-display">
                    <summary><span class="reader-tool-icon" data-tool-icon="Reglages" aria-hidden="true"></span>Réglages</summary>
                    <div class="reader-tool-content">
                    @foreach(['size' => 'Taille du texte', 'leading' => 'Interligne'] as $setting => $label)
                        <fieldset>
                            <legend>{{ $label }}</legend>
                            @foreach(['small' => ($setting === 'size' ? 'Petite' : 'Serré'), 'medium' => 'Standard', 'big' => ($setting === 'size' ? 'Grande' : 'Aéré')] as $value => $name)
                                <label><input type="radio" name="reader-{{ $setting }}" value="{{ $value }}" data-reader-setting="{{ $setting }}" @checked($value === 'medium') disabled> <span class="reader-setting-icon" data-setting-icon="{{ $setting }}-{{ $value }}" aria-hidden="true"></span>{{ $name }}</label>
                            @endforeach
                        </fieldset>
                    @endforeach
                    @foreach(['font' => ['Police', ['serif' => 'Citadel', 'sans' => 'Sans empattement']], 'contrast' => ['Contraste', ['light' => 'Clair', 'dark' => 'Sombre']]] as $setting => [$label, $choices])
                        <fieldset>
                            <legend>{{ $label }}</legend>
                            @foreach($choices as $value => $name)
                                <label><input type="radio" name="reader-{{ $setting }}" value="{{ $value }}" data-reader-setting="{{ $setting }}" @checked($loop->first) disabled> <span class="reader-setting-icon" data-setting-icon="{{ $setting }}-{{ $value }}" aria-hidden="true"></span>{{ $name }}</label>
                            @endforeach
                        </fieldset>
                    @endforeach
                    <fieldset class="reader-variation-filters" data-variation-filters hidden>
                        <legend>Mettre en évidence</legend>
                        <label hidden><input type="checkbox" data-variation-filter="o" checked> Orthographe</label>
                        <label hidden><input type="checkbox" data-variation-filter="p" checked> Ponctuation</label>
                        <p>Décochez pour atténuer ces variantes, sans masquer le texte.</p>
                    </fieldset>
                    <button type="button" data-reader-reset disabled>Réinitialiser l’affichage</button>
                    <p data-reader-reset-status role="status"></p>
                    <noscript><p>Les réglages d’affichage nécessitent JavaScript. Le texte reste lisible avec les réglages standard.</p></noscript>
                    </div>
                </details>
            @endif
            @if($chapters['state'] === 'available')
                <details class="reader-chapters">
                    <summary><span class="reader-tool-icon" data-tool-icon="Chapitrage" aria-hidden="true"></span>Chapitrage</summary>
                    <div class="reader-tool-content">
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
                    </div>
                </details>
            @elseif($content !== null)
                <div class="reader-chapters-placeholder">
                    <button type="button" disabled title="Le chapitrage n’est pas disponible dans cet aperçu."><span class="reader-tool-icon" data-tool-icon="Chapitrage" aria-hidden="true"></span>Chapitrage</button>
                    <span class="visually-hidden">Le chapitrage n’est pas disponible dans cet aperçu.</span>
                </div>
            @endif
            </div>
            </div>
        </aside>
        <main id="reader-main" class="reader-main" tabindex="-1">
            <section id="reader-context-bar" class="reader-context-bar" data-context-bar aria-label="Informations de la comparaison">
                <div class="reader-banner-field">
                    <p class="reader-banner-label">Auteur</p>
                    <p class="reader-banner-value">{{ $resolved->author['name'] }}</p>
                </div>
                <div class="reader-banner-field reader-context">
                    <p class="reader-banner-label">Œuvre</p>
                    <h1 class="reader-banner-value">{{ $resolved->work['title'] }}</h1>
                </div>
                <div class="reader-banner-field reader-banner-comparisons">
                    <p class="reader-banner-label" id="reader-comparison-label">Comparaisons</p>
                    @php
                        $currentItem = collect($comparisons['items'])->firstWhere('current', true);
                        $currentSource = $currentItem['source'] ?? \App\Services\PublicComparisonLabels::source($resolved->work['is_legacy'], $resolved->comparison['number'], $resolved->comparison['prefix_label'], $resolved->source['name'], 1);
                    @endphp
                    @if($comparisons['state'] === 'available' && count($comparisons['items']) > 1)
                        <details class="reader-comparisons">
                            <summary aria-labelledby="reader-comparison-label reader-comparison-current"><span id="reader-comparison-current">{{ $currentSource }} → {{ $resolved->target['name'] }}</span></summary>
                            <nav aria-label="Comparaisons de cette œuvre">
                                <ul>
                                @foreach($comparisons['items'] as $item)
                                    <li><a href="{{ $item['href'] }}" @if($item['current']) aria-current="page" @endif>{{ $item['source'] }} → {{ $item['target'] }}</a></li>
                                @endforeach
                                </ul>
                            </nav>
                        </details>
                    @else
                        <p class="reader-banner-value">{{ $currentSource }} → {{ $resolved->target['name'] }}</p>
                        @if($comparisons['state'] === 'unavailable')<p class="reader-comparison-help">Les autres comparaisons ne sont pas disponibles dans cet aperçu.</p>@endif
                    @endif
                    @if($content !== null)
                        <div class="reader-banner-reports">
                            @foreach(['source' => 'source', 'target' => 'cible'] as $role => $label)
                                <a class="reader-report-link" data-reader-report="{{ $role }}" href="{{ '/reader-preview'.$resolved->href.'/signaler?side='.$role }}" target="_blank" rel="noopener">Signaler une erreur : {{ $label }}<span class="visually-hidden"> (nouvel onglet)</span></a>
                            @endforeach
                        </div>
                    @endif
                </div>
                <div class="reader-banner-field reader-banner-notice">
                    <p class="reader-banner-label">Notice</p>
                    @if($resolved->notice)
                        <a class="reader-notice-link" href="{{ $resolved->notice }}" target="_blank" rel="noopener" aria-label="Ouvrir la notice (nouvel onglet)" title="Ouvrir la notice"><span class="reader-tool-icon" data-tool-icon="Chapitrage" aria-hidden="true"></span></a>
                    @else
                        <span class="reader-notice-unavailable" role="img" aria-label="Notice indisponible dans cet aperçu" title="Notice indisponible dans cet aperçu"><span class="reader-tool-icon" data-tool-icon="Chapitrage" aria-hidden="true"></span></span>
                    @endif
                </div>
                <div class="reader-context-versions visually-hidden">
                    @foreach(['source' => ['Texte source', $resolved->source], 'target' => ['Texte cible', $resolved->target]] as $role => [$label, $version])
                        <span id="reader-{{ $role }}-role">{{ $label }}</span>
                        <span id="reader-{{ $role }}-label">{{ $version['name'] }}</span>
                    @endforeach
                </div>
            </section>
            @if($content === null)
                <article class="reader-unavailable" aria-labelledby="reader-unavailable-title">
                    <h2 id="reader-unavailable-title">{{ $status === 503 ? 'Comparaison momentanément indisponible' : 'Comparaison non disponible dans cet aperçu' }}</h2>
                    <p>Les textes n’ont pas pu être affichés ensemble. Vous pouvez revenir au catalogue ou consulter le lecteur complet.</p>
                    <a href="/catalogue">Retour au catalogue</a>
                </article>
            @else
                <nav class="reader-pane-links" aria-label="Accéder aux textes">
                    <a href="#reader-source-text">Texte source</a>
                    <a href="#reader-target-text">Texte cible</a>
                </nav>
                <div class="reader-columns">
                    @foreach(['source' => ['Texte source', $resolved->source], 'target' => ['Texte cible', $resolved->target]] as $role => [$label, $version])
                        <section id="reader-{{ $role }}-pane" class="reader-pane" aria-labelledby="reader-{{ $role }}-label">
                            <div class="reader-facsimile-zone">
                            @if($media[$role]['count'] > 0)
                                <div class="reader-facsimile" data-reader-media="{{ $role }}" data-image-count="{{ $media[$role]['count'] }}" data-image-base="{{ $media[$role]['base'] }}">
                                    <div class="reader-image-layout-controls" data-image-layout-controls hidden>
                                        <button type="button" data-image-toggle aria-expanded="true" aria-controls="reader-image-panel-{{ $role }}" title="Masquer le fac-similé"><span data-control-label class="visually-hidden">Masquer le fac-similé </span><span class="reader-control-icon" data-control-icon="close" aria-hidden="true"></span><span class="visually-hidden">{{ $role === 'source' ? 'source' : 'cible' }}</span></button>
                                    </div>
                                    <div id="reader-image-panel-{{ $role }}" data-image-panel>
                                        <div class="reader-image-controls reader-image-top">
                                            <button type="button" data-image-prev disabled aria-label="Fac-similé précédent" title="Fac-similé précédent"><span class="reader-control-icon" data-control-icon="previous" aria-hidden="true"></span></button>
                                        </div>
                                        <div id="reader-image-viewport-{{ $role }}" class="reader-image-viewport" data-image-viewport tabindex="0" role="region" aria-label="Fac-similé {{ $role === 'source' ? 'source' : 'cible' }}">
                                            <div class="reader-image-canvas"><img data-facsimile-image src="{{ $media[$role]['base'] }}1" alt="Fac-similé {{ $role === 'source' ? 'source' : 'cible' }}, image 1 sur {{ $media[$role]['count'] }}"></div>
                                        </div>
                                        <div class="reader-image-controls reader-image-bottom">
                                            <button type="button" data-image-zoom disabled aria-pressed="false" aria-controls="reader-image-viewport-{{ $role }}" title="Zoom ×2"><span class="reader-control-icon" data-control-icon="zoom" aria-hidden="true"></span><span class="visually-hidden">Zoom ×2</span></button>
                                            <button type="button" data-image-next disabled aria-label="Fac-similé suivant" title="Fac-similé suivant"><span class="reader-control-icon" data-control-icon="next" aria-hidden="true"></span></button>
                                        </div>
                                        <details class="reader-image-options-menu">
                                            <summary>Options<span class="visually-hidden"> du fac-similé {{ $role === 'source' ? 'source' : 'cible' }}</span></summary>
                                        <div class="reader-image-controls reader-image-options">
                                            <label for="reader-image-{{ $role }}">Image</label>
                                            <input id="reader-image-{{ $role }}" type="number" min="1" max="{{ $media[$role]['count'] }}" value="1" data-image-index aria-label="Numéro du fac-similé {{ $role === 'source' ? 'source' : 'cible' }}" disabled>
                                            <span>sur {{ $media[$role]['count'] }}</span>
                                            <a data-image-open href="{{ $media[$role]['base'] }}1" target="_blank" rel="noopener">Ouvrir l’image <span class="visually-hidden">(nouvel onglet)</span></a>
                                            <button type="button" data-image-expand hidden aria-pressed="false" aria-controls="reader-image-viewport-{{ $role }}"><span data-control-label>Agrandir le panneau </span><span class="visually-hidden">{{ $role === 'source' ? 'source' : 'cible' }}</span></button>
                                        </div>
                                        </details>
                                        <p id="reader-zoom-help-{{ $role }}" data-image-zoom-help hidden>Image agrandie : faites défiler ou glissez l’image pour la parcourir. Au clavier, placez le focus sur l’image puis utilisez les flèches.</p>
                                        <p data-image-status role="status"></p>
                                        <noscript><p>La première image est affichée. La navigation entre images nécessite JavaScript.</p></noscript>
                                    </div>
                                </div>
                            @else
                                <p class="reader-image-missing">Aucun fac-similé disponible pour ce texte dans cet aperçu.</p>
                            @endif
                            </div>
                            <div id="reader-{{ $role }}-text" class="reader-text" data-reader-text="{{ $role }}" tabindex="0" role="region" aria-labelledby="reader-{{ $role }}-role reader-{{ $role }}-label">{!! $content->componentHtml($role.'.xhtml') !!}</div>
                        </section>
                    @endforeach
                </div>
            @endif
        </main>
    </div>
</body>
</html>
