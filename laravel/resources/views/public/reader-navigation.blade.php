<section data-reader-navigation-panel="catalogue" hidden aria-label="Catalogue">
    <p class="reader-navigation-full"><a href="/catalogue">Ouvrir le catalogue complet</a></p>
    <label for="reader-catalogue-search">Rechercher un auteur, une œuvre ou une version</label>
    <input id="reader-catalogue-search" type="search" autocomplete="off" data-reader-catalogue-search>
    <p data-reader-catalogue-status role="status"></p>
    @foreach(['main' => 'Réécritures autographiques', 'allographic' => 'Réécritures allographiques'] as $group => $heading)
        <section data-reader-catalogue-group>
            <h3>{{ $heading }}</h3>
            @foreach(collect($catalogue[$group] ?? [])->groupBy('author_id') as $works)
                <details data-reader-catalogue-author>
                    <summary>{{ $works->first()['author'] }}</summary>
                    @foreach($works as $work)
                        <details data-reader-catalogue-work>
                            <summary>{{ $work['title'] }}</summary>
                            <ul>
                                @foreach($work['items'] as $item)
                                    <li data-reader-catalogue-item><a href="{{ $item['href'] }}" @if($item['current']) aria-current="page" @endif>{{ $item['source'] }} → {{ $item['target'] }}</a></li>
                                @endforeach
                            </ul>
                        </details>
                    @endforeach
                </details>
            @endforeach
        </section>
    @endforeach
</section>
<section data-reader-navigation-panel="tutorial" hidden aria-label="Tutoriel">
    <p>Consultez ces repères tout en lisant les deux versions. Le texte source est à gauche, le texte cible à droite.</p>
    <details><summary>Parcourir les transformations</summary>
        <p>Les quatre boutons sous ce panneau ouvrent les listes numérotées. Choisissez un passage pour le retrouver dans les textes.</p>
        <ul class="reader-tutorial-colours">
            <li><span data-kind="s">Suppression</span> : passage retiré du texte source.</li>
            <li><span data-kind="i">Insertion</span> : passage ajouté au texte cible.</li>
            <li><span data-kind="d">Déplacement</span> : passage déplacé entre les versions.</li>
            <li><span data-kind="r">Remplacement</span> : passage remplacé par un autre.</li>
        </ul>
        <p>Le tutoriel garde votre section ouverte lorsque vous revenez après avoir utilisé un outil.</p>
    </details>
    <details><summary>Afficher un fac-similé</summary>
        <p>Cliquez sur une icône de page dans la marge d’un texte pour afficher l’image correspondante. Les flèches passent à l’image précédente ou suivante. La loupe agrandit l’image ; vous pouvez alors la faire défiler.</p>
        <p>Après avoir fermé une image, cliquez à nouveau sur une icône de page pour la retrouver. Un doigt vous indique brièvement ce repère.</p>
    </details>
    <details><summary>Copier du texte</summary>
        <p>Sélectionnez un passage dans un texte et copiez-le normalement. La copie conserve le texte et les couleurs des transformations, en retirant les icônes de page et le fond du panneau. Dans Word, choisissez une option de collage qui conserve la mise en forme.</p>
    </details>
    <details><summary>Changer de comparaison</summary>
        <p>Catalogue permet de rechercher un auteur, une œuvre ou une version. Parcourir le catalogue ne change pas les textes affichés ; cliquer sur une comparaison ouvre cette lecture.</p>
        <p>Le bouton « i » affiche aussi les informations et les autres comparaisons de l’œuvre en cours.</p>
    </details>
    <details><summary>Chapitrage et réglages</summary>
        <p>Les deux petits boutons au bas de la colonne ouvrent les chapitres disponibles et les réglages de taille, d’interligne, de police et de contraste. Les réglages restent actifs lorsque vous changez de panneau ; une nouvelle comparaison retrouve les valeurs par défaut.</p>
    </details>
    <details><summary>Signaler une erreur</summary>
        <p>Les liens au-dessus des transformations ouvrent un formulaire pour le texte source ou cible. La page visible est préremplie lorsqu’un repère est disponible.</p>
    </details>
    <p class="reader-navigation-full"><a href="/tutoriel">Ouvrir le tutoriel complet</a></p>
</section>
