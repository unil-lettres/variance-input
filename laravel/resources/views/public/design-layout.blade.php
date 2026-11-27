<!doctype html>
<html lang="fr" data-page-type="@yield('body-class')">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Variance')</title>
    <meta name="description" content="Variance : une bibliothèque d’œuvres en plusieurs versions, pour lire et comparer leurs réécritures.">
    <link rel="icon" type="image/svg+xml" href="/variance-design/Favicon.svg">
    <link rel="preload" href="/variance-design/ISCitadel-Regular.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="/variance-design/entry.css?v=unil-footer-6">
    <script src="/variance-design/entry.js" defer></script>
</head>
<body class="variance-entry @yield('body-class')">
    <a class="skip-link" href="#content">Aller au contenu</a>
    <main id="content" class="entry-shell">
        @yield('content')
    </main>
    <footer class="public-footer">
        <a href="https://www.unil.ch/" aria-label="Université de Lausanne">
            <img src="/variance-design/unil-logo-black.svg" alt="Université de Lausanne" width="140" height="65">
        </a>
    </footer>
</body>
</html>
