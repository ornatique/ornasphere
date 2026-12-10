<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\QueryException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withProviders([
        App\Providers\FortifyServiceProvider::class,
    ])
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        api: __DIR__.'/../routes/api.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->appendToGroup('api', \App\Http\Middleware\NormalizeAuthorizationHeader::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\CompanyArchiveAccess::class);
        $middleware->appendToGroup('api', \App\Http\Middleware\CompanyArchiveAccess::class);

        $middleware->alias([
            'superadmin.2fa' => \App\Http\Middleware\ForceSuperAdmin2FA::class,
            'superadmin.ip'  => \App\Http\Middleware\SuperAdminIPWhitelist::class,
            'company.2fa' => \App\Http\Middleware\Company2FA::class,
            'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
            'auth' => \App\Http\Middleware\Authenticate::class,
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
            'company.route.permission' => \App\Http\Middleware\CompanyRoutePermission::class,
            'company.active' => \App\Http\Middleware\EnsureCompanyIsActive::class,
            'company.notification.read' => \App\Http\Middleware\MarkCompanyNotificationModuleRead::class,
            'worker.office.access' => \App\Http\Middleware\CheckWorkerOfficeAccess::class,
            'single.web.session' => \App\Http\Middleware\EnsureSingleActiveWebSession::class,
            'single.api.token' => \App\Http\Middleware\EnsureSingleActiveApiToken::class,
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isApi = static function (Request $request): bool {
            return $request->expectsJson() || $request->is('api/*');
        };

        // A modified encrypted record identifier is an invalid link, not a server failure.
        $exceptions->render(function (\Illuminate\Contracts\Encryption\DecryptException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'This link is invalid or has been modified.',
                    'code' => 'INVALID_LINK',
                ], 403);
            }

            return response()->view('errors.layout', [
                'code' => '403',
                'title' => 'Invalid Link',
                'message' => 'This link is invalid or has been modified. Please open the record again from its voucher list.',
            ], 403);
        });

        $exceptions->render(function (ValidationException $e, Request $request) use ($isApi) {
            if (!$isApi($request)) {
                $firstError = collect($e->errors())->flatten()->first() ?: 'Validation failed.';

                return back()
                    ->withInput($request->except(['password', 'password_confirmation', 'current_password']))
                    ->withErrors($e->errors())
                    ->with('error', $firstError);
            }

            $firstError = collect($e->errors())->flatten()->first() ?: 'Validation failed.';

            return response()->json([
                'success' => false,
                'message' => $firstError,
                'code' => 'VALIDATION_ERROR',
                'errors' => $e->errors(),
            ], 422);
        });

        $exceptions->render(function (ModelNotFoundException $e, Request $request) use ($isApi) {
            if (!$isApi($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'Requested data not found.',
                'code' => 'NOT_FOUND',
            ], 404);
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($isApi) {
            if (!$isApi($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'Route not found.',
                'code' => 'ROUTE_NOT_FOUND',
            ], 404);
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) use ($isApi) {
            if (!$isApi($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'HTTP method not allowed for this route.',
                'code' => 'METHOD_NOT_ALLOWED',
            ], 405);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isApi) {
            if (!$isApi($request)) {
                return null;
            }

            if ($code = \App\Services\InactiveTokenResponse::code($request->bearerToken())) {
                return response()->json([
                    'success' => false,
                    'code' => $code,
                    'message' => $code === 'COMPANY_INACTIVE'
                        ? 'Your company has been deactivated. Please contact the administrator.'
                        : 'Your account has been deactivated. Please contact your company admin.',
                ], 403);
            }

            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
                'code' => 'UNAUTHENTICATED',
            ], 401);
        });

        $exceptions->render(function (TokenMismatchException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Session expired. Please login again.',
                    'code' => 'SESSION_EXPIRED',
                ], 419);
            }

            if ($request->is('superadmin/*')) {
                return redirect()
                    ->route('superadmin.login')
                    ->with('error', 'Session expired. Please login again.');
            }

            $slug = (string) $request->route('slug');
            if ($slug !== '') {
                return redirect()
                    ->route('company.login', $slug)
                    ->with('error', 'Session expired. Please login again.');
            }

            $segments = $request->segments();
            if (count($segments) >= 2 && $segments[0] === 'company') {
                return redirect()
                    ->route('company.login', $segments[1])
                    ->with('error', 'Session expired. Please login again.');
            }

            return redirect()
                ->route('superadmin.login')
                ->with('error', 'Session expired. Please login again.');
        });

        $exceptions->render(function (QueryException $e, Request $request) use ($isApi) {
            Log::error('Database query exception', [
                'message' => $e->getMessage(),
                'sql' => $e->getSql(),
                'bindings' => $e->getBindings(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'url' => $request->fullUrl(),
                'method' => $request->method(),
                'ip' => $request->ip(),
                'authenticated' => $request->bearerToken() ? 'bearer_token_present' : 'unknown',
            ]);

            $message = strtolower((string) $e->getMessage());
            if (
                !$isApi($request)
                && !$request->isMethod('get')
                && str_contains((string) $request->route()?->getName(), 'company.customers.')
                && (str_contains($message, 'duplicate') || str_contains($message, '1062'))
                && (str_contains($message, 'email') || str_contains($message, 'customers') || str_contains($message, 'users'))
            ) {
                $duplicateEmailMessage = 'This email id is already used for another customer.';

                return back()
                    ->withInput($request->except(['password', 'password_confirmation', 'current_password']))
                    ->withErrors(['email' => $duplicateEmailMessage])
                    ->with('error', $duplicateEmailMessage);
            }

            if ($isApi($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Database error occurred. Please try again.',
                    'code' => 'DB_ERROR',
                ], 500);
            }

            if ($request->isMethod('get')) {
                return response('Something went wrong. Please try again later.', 500);
            }

            return back()->withInput()->with('error', 'Database error occurred. Please try again.');
        });

        $exceptions->render(function (Throwable $e, Request $request) use ($isApi) {
            if (!$isApi($request) && $e instanceof ValidationException) {
                $firstError = collect($e->errors())->flatten()->first() ?: 'Validation failed.';

                return back()
                    ->withInput($request->except(['password', 'password_confirmation', 'current_password']))
                    ->withErrors($e->errors())
                    ->with('error', $firstError);
            }

            if ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 403) {
                if ($isApi($request)) {
                    return response()->json([
                        'success' => false,
                        'message' => $e->getMessage() ?: 'You do not have permission to access this resource.',
                        'code' => 'FORBIDDEN',
                    ], 403);
                }

                return response()->view('errors.403', [], 403);
            }

            // Let Laravel handle normal web 404/405 instead of logging them as unhandled exceptions.
            if (
                !$isApi($request) &&
                ($e instanceof NotFoundHttpException || $e instanceof MethodNotAllowedHttpException)
            ) {
                return null;
            }

            if (!$isApi($request) && $e instanceof AuthenticationException) {
                if ($request->is('superadmin/*')) {
                    return redirect()
                        ->route('superadmin.login')
                        ->with('error', 'Session expired. Please login again.');
                }

                $slug = (string) $request->route('slug');
                if ($slug !== '') {
                    return redirect()
                        ->route('company.login', $slug)
                        ->with('error', 'Session expired. Please login again.');
                }

                $segments = $request->segments();
                if (count($segments) >= 2 && $segments[0] === 'company') {
                    return redirect()
                        ->route('company.login', $segments[1])
                        ->with('error', 'Session expired. Please login again.');
                }

                return redirect()
                    ->route('superadmin.login')
                    ->with('error', 'Session expired. Please login again.');
            }

            $message = strtolower((string) $e->getMessage());
            if (
                !$isApi($request)
                && !$request->isMethod('get')
                && str_contains((string) $request->route()?->getName(), 'company.customers.')
                && (str_contains($message, 'duplicate') || str_contains($message, '1062'))
                && (str_contains($message, 'email') || str_contains($message, 'customers') || str_contains($message, 'users'))
            ) {
                $duplicateEmailMessage = 'This email id is already used for another customer.';

                return back()
                    ->withInput($request->except(['password', 'password_confirmation', 'current_password']))
                    ->withErrors(['email' => $duplicateEmailMessage])
                    ->with('error', $duplicateEmailMessage);
            }

            Log::error('Unhandled exception', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'url' => $request->fullUrl(),
                'method' => $request->method(),
                'ip' => $request->ip(),
                'authenticated' => $request->bearerToken() ? 'bearer_token_present' : 'unknown',
            ]);

            if ($isApi($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Something went wrong. Please contact support.',
                    'code' => 'SERVER_ERROR',
                ], 500);
            }

            if ($request->isMethod('get')) {
                return response('Something went wrong. Please try again later.', 500);
            }

            return back()->withInput()->with('error', 'Something went wrong. Please try again.');
        });
    })
    ->create();
