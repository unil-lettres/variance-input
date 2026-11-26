Signalement d’une erreur de texte — Variance

Auteur : {!! $report['author'] !!}
Œuvre : {!! $report['work'] !!}
Comparaison : {!! $report['comparison'] !!} (identifiant {!! $report['comparison_id'] !!})
Source : {!! $report['source'] !!}
Cible : {!! $report['target'] !!}
Texte concerné : {!! $report['side'] === 'source' ? 'source' : 'cible' !!}
Page / volume (indication du lecteur) : {!! $report['page'] !!}
Chemin du lecteur : {!! $report['reader_path'] !!}
Chemin public : {!! $report['canonical_path'] !!}

Passage indiqué :
{!! $report['passage'] !!}

Description :
{!! $report['description'] !!}

Email pour une réponse éventuelle : {!! $report['email'] !!}
