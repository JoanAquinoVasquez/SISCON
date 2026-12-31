<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/', function () {
    return view('welcome');
});

// Serve uploaded PDFs through Laravel when the public/storage symlink is
// missing or the web server does not expose it directly. Keep this route
// session-free so it also works when the deployment has no sessions table.
Route::get('/storage/{path}', function (string $path) {
    abort_unless(preg_match('#^documentos/pagos-docentes/[A-Za-z0-9._-]+\.pdf$#i', $path), 404);

    // Resolve against Laravel's configured public disk, then its conventional
    // on-disk location. The explicit path also works if a stale cached disk
    // root makes Storage::disk('public')->exists() report a false negative.
    $filePath = storage_path('app/public/' . $path);
    if (!is_file($filePath) && Storage::disk('public')->exists($path)) {
        $filePath = Storage::disk('public')->path($path);
    }
    // Retain support for legacy uploads stored directly in storage/app.
    if (!is_file($filePath)) {
        $filePath = storage_path('app/' . basename($path));
    }
    abort_unless(is_file($filePath), 404);

    return response()->file($filePath, [
        'Content-Type' => 'application/pdf',
        'X-Content-Type-Options' => 'nosniff',
    ]);
})->where('path', '.*')->withoutMiddleware([
    StartSession::class,
    ShareErrorsFromSession::class,
    VerifyCsrfToken::class,
]);

Route::get('/{any}', function () {
    return view('welcome');
})->where('any', '.*');
