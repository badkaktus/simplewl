<?php

namespace App\Exceptions;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    #[\Override]
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<Throwable>>
     */
    #[\Override]
    protected $dontReport = [
        TryToOpenPrivateWishlist::class,
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    #[\Override]
    public function register(): void
    {
        $this->reportable(function (Throwable $e): void {
            if (! app()->isProduction()) {
                return;
            }
            if (app()->bound('sentry')) {
                resolve('sentry')->captureException($e);
            }
        });

        $this->renderable(fn (TryToOpenPrivateWishlist $e) => response()->view('errors.403', [], 403));
    }
}
