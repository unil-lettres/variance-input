<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;

use App\Http\Controllers\AuthorController;
use App\Http\Controllers\WorkController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\FacsimileController;
use App\Http\Controllers\VersionController;
use App\Http\Controllers\MediteController;
use App\Http\Controllers\ComparisonController;
use App\Http\Controllers\ChaptersController;
use App\Http\Controllers\EditorController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\TaskMonitorController;
use App\Http\Controllers\AccountController;
use App\Models\Author;
use App\Models\Work;

// Local public-reader migration preview; existing admin routes retain their paths.
Route::get('/public-entry', [\App\Http\Controllers\PublicCatalogueController::class, 'landing'])
    ->withoutMiddleware([\App\Http\Middleware\AdminMaintenanceMode::class])
    ->name('public.landing');
Route::get('/catalogue', \App\Http\Controllers\PublicCatalogueController::class)
    ->withoutMiddleware([\App\Http\Middleware\AdminMaintenanceMode::class])
    ->name('public.catalogue');
Route::get('/catalogue-preview', \App\Http\Controllers\PublicCatalogueController::class)
    ->withoutMiddleware([\App\Http\Middleware\AdminMaintenanceMode::class])
    ->name('public.catalogue.preview');

Route::get('/tutoriel', [\App\Http\Controllers\PublicCatalogueController::class, 'information'])
    ->withoutMiddleware([\App\Http\Middleware\AdminMaintenanceMode::class])
    ->name('public.tutorial');
Route::get('/a-propos', [\App\Http\Controllers\PublicCatalogueController::class, 'information'])
    ->withoutMiddleware([\App\Http\Middleware\AdminMaintenanceMode::class])
    ->name('public.about');

Route::get('/contact', [\App\Http\Controllers\PublicCatalogueController::class, 'information'])
    ->withoutMiddleware([\App\Http\Middleware\AdminMaintenanceMode::class])
    ->name('public.contact');

// Preserve the legacy information-page URLs in the isolated refactor lane.
Route::get('/partenaires.php', [\App\Http\Controllers\PublicCatalogueController::class, 'information'])
    ->withoutMiddleware([\App\Http\Middleware\AdminMaintenanceMode::class])
    ->name('public.partners');
Route::get('/direction-scientifique.php', [\App\Http\Controllers\PublicCatalogueController::class, 'information'])
    ->withoutMiddleware([\App\Http\Middleware\AdminMaintenanceMode::class])
    ->name('public.scientific');

Route::get('/reader-preview/{author}/{work}/comparaison/{comparison}', \App\Http\Controllers\PublicReaderController::class)
    ->where(['author' => '[A-Za-z0-9_-]{1,255}', 'work' => '[A-Za-z0-9_-]{1,255}', 'comparison' => '[A-Za-z0-9_-]{1,255}'])
    ->withoutMiddleware([
        \App\Http\Middleware\AdminMaintenanceMode::class,
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
        \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    ])->name('public.reader.preview');

Route::get('/reader-preview/{author}/{work}/comparaison/{comparison}/facsimiles/{role}/{index}', \App\Http\Controllers\PublicReaderMediaController::class)
    ->where(['author' => '[A-Za-z0-9_-]{1,255}', 'work' => '[A-Za-z0-9_-]{1,255}', 'comparison' => '[A-Za-z0-9_-]{1,255}',
        'role' => 'source|target', 'index' => '[1-9][0-9]{0,3}'])
    ->withoutMiddleware([
        \App\Http\Middleware\AdminMaintenanceMode::class,
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
        \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    ])->name('public.reader.facsimile');

// Only this report flow uses a separate scoped session and normal CSRF middleware.
Route::match(['get', 'post'], '/reader-preview/{author}/{work}/comparaison/{comparison}/signaler', \App\Http\Controllers\PublicReaderReportController::class)
    ->where(['author' => '[A-Za-z0-9_-]{1,255}', 'work' => '[A-Za-z0-9_-]{1,255}', 'comparison' => '[A-Za-z0-9_-]{1,255}'])
    ->withoutMiddleware([\App\Http\Middleware\AdminMaintenanceMode::class])
    ->block(10, 10)->name('public.reader.report');

Route::get('/health', [HealthController::class, 'index']);

Route::get('/maintenance', function (\App\Services\AdminMaintenanceMode $maintenanceMode) {
    if (! $maintenanceMode->isEnabled()) {
        return redirect()->to(admin_url());
    }

    return response()
        ->view('pages.admin_maintenance', [
            'maintenanceState' => $maintenanceMode->currentState(),
        ])
        ->setStatusCode(503);
})->name('maintenance.notice');

Route::get('/', function () {
    if (! auth()->check()) {
        return redirect()->to(admin_path('login'));
    }

    $user = auth()->user();
    if ($user?->isRestrictedVersionEditor()) {
        return view('pages.version_editor_home', [
            'works' => $user->versionEditorWorks(),
        ]);
    }

    return view('pages.main', [
        'initialSelection' => null,
    ]);
})->middleware('auth');

Route::get('/select/{authorSlug}/{workSlug?}', function (string $authorSlug, ?string $workSlug = null) {
    if (! auth()->check()) {
        return redirect()->to(admin_path('login'));
    }

    $author = Author::where('folder', $authorSlug)->firstOrFail();

    $work = null;
    if ($workSlug !== null) {
        $work = Work::where('folder', $workSlug)
            ->where('author_id', $author->id)
            ->firstOrFail();
    }

    $user = auth()->user();
    if ($user?->isRestrictedVersionEditor()) {
        if (! $work || ! $user->canUseVersionEditorForWork($work)) {
            abort(403, 'Accès limité aux œuvres assignées.');
        }

        return redirect()->to(admin_path());
    }

    return view('pages.main', [
        'initialSelection' => [
            'authorId'   => $author->id,
            'authorSlug' => $author->folder,
            'workId'     => $work?->id,
            'workSlug'   => $work?->folder,
        ],
    ]);
})->where([
    'authorSlug' => '[A-Za-z0-9_-]+',
    'workSlug'   => '[A-Za-z0-9_-]+',
])->middleware('auth')->name('admin.select');

Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login']);
Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');
Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('/register', [RegisterController::class, 'showRegistrationForm'])->name('register');
    Route::post('/register', [RegisterController::class, 'register']);
});

Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('/users', [UserManagementController::class, 'index'])->name('admin.users.index');
    Route::post('/users', [UserManagementController::class, 'store'])->name('admin.users.store');
    Route::patch('/users/{user}', [UserManagementController::class, 'update'])->name('admin.users.update');
    Route::delete('/users/{user}', [UserManagementController::class, 'destroy'])->name('admin.users.destroy');
    Route::post('/users/{user}/work-edit-permissions', [UserManagementController::class, 'grantWorkEditPermission'])
        ->name('admin.users.work-edit-permissions.store');
    Route::delete('/users/{user}/work-edit-permissions/{permission}', [UserManagementController::class, 'revokeWorkEditPermission'])
        ->name('admin.users.work-edit-permissions.destroy');
    Route::post('/users/{user}/version-editor-permissions', [UserManagementController::class, 'grantVersionEditorPermission'])
        ->name('admin.users.version-editor-permissions.store');
    Route::delete('/users/{user}/version-editor-permissions/{permission}', [UserManagementController::class, 'revokeVersionEditorPermission'])
        ->name('admin.users.version-editor-permissions.destroy');
    Route::get('/tasks', [TaskMonitorController::class, 'index'])->name('admin.tasks.index');
    Route::get('/health/report', [HealthController::class, 'page'])->name('admin.health.report');
    Route::post('/health/report/admin-maintenance', [HealthController::class, 'toggleAdminMaintenance'])
        ->name('admin.health.maintenance.toggle');
    Route::post('/health/report/admin-maintenance-announcement', [HealthController::class, 'updateAdminMaintenanceAnnouncement'])
        ->name('admin.health.maintenance.announcement.update');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/account/password', [AccountController::class, 'editPassword'])->name('account.password.edit');
    Route::post('/account/password', [AccountController::class, 'updatePassword'])->name('account.password.update');
});

// MAIN PAGE COMPONENTS

Route::middleware(['auth'])->group(function () {

// Route pour déterminer la permission de l'utilisateur relativement à cette oeuvre
Route::get('/works/{id}/can-edit', [WorkController::class, 'canEdit'])->name('works.canEdit');

// work_selector
Route::get('/api/authors', [AuthorController::class, 'index'])->middleware('auth');
Route::post('/api/authors', [AuthorController::class, 'store'])->middleware('auth');
Route::post('/api/works', [WorkController::class, 'store'])->middleware('auth');
Route::get('/api/works/short-title-suggestion', [WorkController::class, 'suggestShortTitle'])->middleware('auth');
Route::get('/api/author/{authorId}/works', [AuthorController::class, 'getWorksByAuthor'])->middleware('auth');
Route::put('/api/authors/{id}', [AuthorController::class, 'update']);
Route::get('/api/works/{id}', [WorkController::class, 'show']);
Route::put('/api/works/{id}', [WorkController::class, 'update']);
Route::delete('/api/works/{id}', [WorkController::class, 'destroy']);
Route::delete('/api/authors/{id}', [AuthorController::class, 'destroy']);

// status
Route::get('/works/{workId}/status', [WorkController::class, 'getStatus'])->name('works.status.get');
Route::post('/works/{workId}/status', [WorkController::class, 'updateStatus'])->name('works.status.update');

// Description
Route::get('/works/{id}/description', [WorkController::class, 'getDescription'])->name('works.description');
Route::post('/works/{workId}/description', [WorkController::class, 'updateDescription']);

// Media
// Route::post('/api/works/{id}/media', [WorkController::class, 'storeMedia']);
// Route::get('/works/{id}/media', [WorkController::class, 'getMedia']);
// Route::delete('/api/works/{workId}/media/{mediaId}', [WorkController::class, 'destroyMedia']);

// Media (upload, lecture, suppression)
Route::post('/api/works/{work}/media',                 [MediaController::class, 'store'])
     ->middleware('auth')
     ->name('works.media.store');

Route::get('/works/{work}/media',                      [MediaController::class, 'index'])
     ->middleware('auth')
     ->name('works.media.index');

Route::delete('/api/works/{work}/media/{type}',        [MediaController::class, 'destroy'])
     ->middleware('auth')
     ->name('works.media.destroy');

// Versions
Route::post('/api/versions', [VersionController::class, 'store']);
Route::get('/api/versions', [VersionController::class, 'index']);
Route::get('/api/versions/{version}/text-length', [VersionController::class, 'textLength'])->middleware('auth');
Route::get('/api/versions/{version}/reader', [VersionController::class, 'readerData'])->middleware('auth');
Route::get('/api/versions/{version}/reader/progress', [VersionController::class, 'readerProgress'])->middleware('auth');
Route::get('/api/versions/{version}/reader/page', [VersionController::class, 'readerPage'])->middleware('auth');
Route::post('/api/versions/{version}/reader/rebuild', [VersionController::class, 'rebuildReaderData'])->middleware('auth');
Route::post('/api/versions/{version}/text/convert-utf8', [VersionController::class, 'convertTextToUtf8'])->middleware('auth');
Route::put('/api/versions/{id}', [VersionController::class, 'update']);
Route::patch('/api/versions/{version}/pagination/done', [VersionController::class, 'togglePaginationDone']);
Route::delete('/api/versions/{id}', [VersionController::class, 'destroy']);
Route::post('/api/versions/{version}/page-markers', [VersionController::class, 'applyPageMarkers']);
Route::delete('/api/versions/{version}/page-markers', [VersionController::class, 'clearPageMarkers'])->middleware('auth');
Route::post('/api/versions/{version}/lignes', [VersionController::class, 'uploadLignes']);
Route::delete('/api/versions/{version}/lignes', [VersionController::class, 'cancelLignes'])->middleware('auth');
Route::delete('/api/versions/{version}/lignes/file', [VersionController::class, 'deleteLignesFile'])->middleware('auth');
Route::get('/api/versions/{version}/lignes', [VersionController::class, 'downloadLignes'])
    ->middleware('auth')
    ->name('versions.lignes.download');
Route::delete('/api/versions/{version}/facsimiles', [VersionController::class, 'cancelFacsimiles'])->middleware('auth');
Route::delete('/api/versions/{version}/facsimiles/cancel-upload', [FacsimileController::class, 'cancelUpload'])->middleware('auth');
Route::get('/versions/{version}/download', [VersionController::class, 'downloadText'])->name('versions.text.download');
Route::get('/versions/{version}/download-xml', [VersionController::class, 'downloadXml'])->name('versions.xml.download');
Route::post('/versions/{version}/facsimiles/toggle-ignored', [VersionController::class, 'toggleIgnoredPage'])->middleware('auth');

// Routes pour composant medite
Route::post('/api/run_medite', [MediteController::class, 'runMedite']);
Route::get('/api/task_status/{taskId}', [MediteController::class, 'taskStatus']);
Route::post('/api/comparisons', [MediteController::class, 'createComparison']);
Route::post('/save_comparison', [MediteController::class, 'saveComparison']);
Route::post('/api/comparisons/{comparison}/page-markers', [ComparisonController::class, 'applyPageMarkers']);
Route::post('/api/comparisons/{comparison}/pagination/from-xhtml', [ComparisonController::class, 'buildPaginationFromXhtml']);

// Comparisons
Route::get('/comparisons/by-work', [ComparisonController::class, 'getByWork']);
Route::get('/comparisons/{comparison}/details', [ComparisonController::class, 'details']);
Route::patch('/comparisons/{comparison}/comments', [ComparisonController::class, 'updateComments'])
    ->middleware('auth')
    ->name('comparisons.comments.update');
Route::patch('/comparisons/{comparison}/metadata', [ComparisonController::class, 'updateMetadata'])
    ->middleware('auth')
    ->name('comparisons.metadata.update');
Route::post('/comparisons/{comparison}/reorder', [ComparisonController::class, 'reorder'])
    ->middleware('auth')
    ->name('comparisons.reorder');
Route::delete('/comparisons/{id}', [ComparisonController::class, 'destroy'])->name('comparisons.destroy');
Route::get('/comparisons/{comparison}/export', [ComparisonController::class, 'exportPublishedLegacy'])
    ->middleware('auth')
    ->name('comparisons.export');
Route::post('/comparisons/{comparison}/export', [ComparisonController::class, 'queueLegacyExport'])
    ->middleware('auth')
    ->name('comparisons.export.queue');
Route::get('/comparisons/{comparison}/export/status', [ComparisonController::class, 'exportStatus'])
    ->middleware('auth')
    ->name('comparisons.export.status');
Route::get('/comparisons/{comparison}/export/download', [ComparisonController::class, 'downloadLegacyExport'])
    ->middleware('auth')
    ->name('comparisons.export.download');

Route::get('/chapters/targets', [ChaptersController::class, 'targets'])
    ->middleware('auth')
    ->name('chapters.targets');
Route::get('/chapters/{comparison}', [ChaptersController::class, 'show'])
    ->middleware('auth')
    ->name('chapters.show');
Route::post('/chapters/import/preview', [ChaptersController::class, 'preview'])
    ->middleware('auth')
    ->name('chapters.import.preview');
Route::post('/chapters/import/commit', [ChaptersController::class, 'commit'])
    ->middleware('auth')
    ->name('chapters.import.commit');

// Editor
Route::get('/version/{version}/editor', [EditorController::class, 'versionEditor'])->middleware('auth')->name('version.editor');
Route::get('/api/versions/{version}/editor-document', [EditorController::class, 'versionEditorDocument'])->middleware('auth')->name('version.editor.document');
Route::put('/version/{version}/editor', [EditorController::class, 'versionUpdate'])->middleware('auth')->name('version.editor.update');
Route::get('/comparison/{comparison}/editor', [EditorController::class, 'comparisonEditor'])->middleware('auth')->name('comparison.editor');
Route::put('/comparison/{comparison}/editor', [EditorController::class, 'comparisonUpdate'])->middleware('auth')->name('comparison.editor.update');
Route::post('/comparison/{comparison}/editor/transformation/remove', [EditorController::class, 'removeTransformation'])->middleware('auth')->name('comparison.editor.remove-transformation');
Route::get('/comparison/{comparison}/editor/consistency', [EditorController::class, 'comparisonConsistency'])->middleware('auth')->name('comparison.editor.consistency');

// TEI to XHTML conversion
// Route::post('/api/run_xhtml', [XhtmlController::class, 'run']);

});
