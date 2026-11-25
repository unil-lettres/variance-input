<ul class="pull-right">
    @foreach(['/catalogue-preview' => 'Accueil', '/apropos.php' => 'A propos', '/tutoriel.php' => 'Tutoriel', '/partenaires.php' => 'Partenaires', '/direction-scientifique.php' => 'Direction scientifique', '/admin/' => 'Admin'] as $href => $title)
        <li><a @if($loop->first) class="active" @endif href="{{ $href }}">{{ $title }}</a></li>
    @endforeach
    <li><a href="mailto:variance@unil.ch">Contact</a></li>
</ul>
