<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        // Laravel converts TokenMismatchException into an HttpException(419) before
        // renderable callbacks run, so match both forms.
        $this->renderable(function (Throwable $e, $request) {
            $isCsrfExpired = $e instanceof TokenMismatchException
                || ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 419);

            if (! $isCsrfExpired) {
                return null;
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Your session has expired. Please refresh the page and try again.',
                ], 419);
            }

            $loginUrl = route('login');
            $target = $request->is('login') || $request->routeIs('login')
                ? $loginUrl
                : url()->previous();

            return redirect()
                ->to($target ?: $loginUrl)
                ->withInput($request->except(['password', 'password_confirmation', '_token']))
                ->with('status', 'Your session expired. Please try again.');
        });
    }
}
