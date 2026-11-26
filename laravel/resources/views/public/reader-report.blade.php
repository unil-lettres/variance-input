<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Signaler une erreur — Variance</title>
    <link rel="stylesheet" href="/variance-design/entry.css">
    <link rel="stylesheet" href="/variance-design/reader-report.css?v=1">
</head>
<body class="variance-entry report-page">
    <main>
        <a class="brand" href="/">Variance</a>
        <h1>Signaler une erreur</h1>
        <p>{{ $resolved->author['name'] }} — <em>{{ $resolved->work['title'] }}</em></p>
        <p>Comparaison {{ $resolved->comparison['number'] }} : {{ $resolved->source['name'] }} → {{ $resolved->target['name'] }}</p>
        <p class="report-preview">Formulaire de démonstration : aucun email n’est envoyé. Utilisez uniquement des informations fictives pour les essais.</p>
        @if($completed)
            <section role="status" class="report-result">
                <h2>Simulation terminée</h2>
                <p>Votre signalement a été préparé pour variance@unil.ch. Aucun email n’a été envoyé et le texte publié n’a pas été modifié.</p>
            </section>
        @else
            @if($errors)
                <div class="report-errors" role="alert">
                    <h2>Le formulaire n’a pas été envoyé</h2>
                    <ul>
                    @foreach($errors as $field => $messages)
                        @foreach($messages as $message)
                            <li>@if($field !== '_form')<a href="#report-{{ $field }}">{{ ['side'=>'Texte', 'page'=>'Page / volume', 'description'=>'Description', 'passage'=>'Passage', 'email'=>'Email', 'website'=>'Validation'][$field] ?? $field }} : {{ $message }}</a>@else{{ $message }}@endif</li>
                        @endforeach
                    @endforeach
                    </ul>
                </div>
            @endif
            <form method="post" action="{{ $action }}">
                @csrf
                <input type="hidden" name="form_token" value="{{ $token }}">
                <p>Les champs marqués * sont obligatoires. Le passage est facultatif.</p>
                <label for="report-side">Texte concerné *</label>
                <select name="side" id="report-side" required>
                    <option value="source" @selected($values['side'] === 'source')>Source — {{ $resolved->source['name'] }}</option>
                    <option value="target" @selected($values['side'] === 'target')>Cible — {{ $resolved->target['name'] }}</option>
                </select>
                @foreach(['page'=>['Page / volume *',120], 'email'=>['Votre adresse email *',254]] as $field => [$label,$max])
                    <label for="report-{{ $field }}">{{ $label }}</label>
                    <input type="{{ $field === 'email' ? 'email' : 'text' }}" id="report-{{ $field }}" name="{{ $field }}" value="{{ $values[$field] }}" maxlength="{{ $max }}" required @if(isset($errors[$field])) aria-invalid="true" @endif @if($field === 'email') autocomplete="email" aria-describedby="report-privacy" @endif>
                @endforeach
                <p id="report-privacy">L’adresse email permettra à l’équipe Variance de vous répondre au sujet du signalement. Elle ne sera pas publiée. Dans cette démonstration, le contenu est seulement traité le temps de la requête, sans archivage du signalement.</p>
                <label for="report-passage">Passage concerné (facultatif)</label>
                <textarea id="report-passage" name="passage" rows="3" maxlength="3000" @if(isset($errors['passage'])) aria-invalid="true" @endif>{{ $values['passage'] }}</textarea>
                <label for="report-description">Description de l’erreur *</label>
                <textarea id="report-description" name="description" rows="5" minlength="10" maxlength="5000" required @if(isset($errors['description'])) aria-invalid="true" @endif>{{ $values['description'] }}</textarea>
                <div class="report-trap" aria-hidden="true">
                    <label for="report-website">Laissez ce champ vide</label>
                    <input type="text" name="website" id="report-website" value="" tabindex="-1" autocomplete="off">
                </div>
                <button type="submit">Tester le signalement — sans envoi</button>
            </form>
        @endif
        <p><a href="{{ $reader }}">Retour à la comparaison</a></p>
    </main>
</body>
</html>
