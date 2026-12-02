<?php

declare(strict_types=1);

use Grazulex\AutoBuilder\Http\Middleware\AutoBuilderAuth;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as AuthUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    config(['autobuilder.authorization.gate' => 'access-autobuilder']);
    config(['autobuilder.authorization.super_admins' => []]);
});

it('rejects unauthenticated users with JSON response', function () {
    $middleware = new AutoBuilderAuth;
    $request = Request::create('/autobuilder/api/flows', 'GET');
    $request->headers->set('Accept', 'application/json');

    $response = $middleware->handle($request, fn () => response()->json(['success' => true]));

    expect($response->getStatusCode())->toBe(401)
        ->and(json_decode($response->getContent(), true))->toHaveKey('message', 'Unauthenticated.');
});

it('denies authenticated users when the gate is not defined', function () {
    $middleware = new AutoBuilderAuth;
    $request = Request::create('/autobuilder/api/flows', 'GET');
    $request->headers->set('Accept', 'application/json');

    $user = new GenericUser(['id' => 1]);
    $request->setUserResolver(fn (): GenericUser => $user);

    $response = $middleware->handle($request, fn () => response()->json(['success' => true]));

    expect(Gate::has('access-autobuilder'))->toBeFalse()
        ->and($response->getStatusCode())->toBe(403);
});

it('denies authenticated users when the gate is not defined, in production', function () {
    app()->detectEnvironment(fn (): string => 'production');

    $middleware = new AutoBuilderAuth;
    $request = Request::create('/autobuilder/api/flows', 'GET');

    $user = new GenericUser(['id' => 1]);
    $request->setUserResolver(fn (): GenericUser => $user);

    expect(fn () => $middleware->handle($request, fn () => response()->json(['success' => true])))
        ->toThrow(HttpException::class, 'Unauthorized to access AutoBuilder.');
});

it('allows authenticated users through on the local environment when the gate is not defined', function () {
    app()->detectEnvironment(fn (): string => 'local');

    $middleware = new AutoBuilderAuth;
    $request = Request::create('/autobuilder/api/flows', 'GET');

    $user = new GenericUser(['id' => 1]);
    $request->setUserResolver(fn (): GenericUser => $user);

    $response = $middleware->handle($request, fn () => response()->json(['success' => true]));

    expect($response->getStatusCode())->toBe(200);
});

it('lets super admins in when the gate is not defined', function () {
    config(['autobuilder.authorization.super_admins' => [1]]);

    $middleware = new AutoBuilderAuth;
    $request = Request::create('/autobuilder/api/flows', 'GET');

    $user = new GenericUser(['id' => 1]);
    $request->setUserResolver(fn (): GenericUser => $user);

    $response = $middleware->handle($request, fn () => response()->json(['success' => true]));

    expect($response->getStatusCode())->toBe(200);
});

it('allows super admins through', function () {
    config(['autobuilder.authorization.super_admins' => [1]]);

    $middleware = new AutoBuilderAuth;
    $request = Request::create('/autobuilder/api/flows', 'GET');

    $user = new GenericUser(['id' => 1]);
    $request->setUserResolver(fn (): GenericUser => $user);

    // Define gate that would normally deny access
    Gate::define('access-autobuilder', fn (): false => false);

    $response = $middleware->handle($request, fn () => response()->json(['success' => true]));

    expect($response->getStatusCode())->toBe(200);
});

it('denies access when gate fails', function () {
    $middleware = new AutoBuilderAuth;
    $request = Request::create('/autobuilder/api/flows', 'GET');
    $request->headers->set('Accept', 'application/json');

    $user = new GenericUser(['id' => 999]);
    $request->setUserResolver(fn (): GenericUser => $user);

    // Define gate that denies access
    Gate::define('access-autobuilder', fn (): false => false);

    $response = $middleware->handle($request, fn () => response()->json(['success' => true]));

    expect($response->getStatusCode())->toBe(403);
});

it('allows access when gate passes', function () {
    $middleware = new AutoBuilderAuth;
    $request = Request::create('/autobuilder/api/flows', 'GET');

    $user = new GenericUser(['id' => 999]);
    $request->setUserResolver(fn (): GenericUser => $user);

    // Define gate that allows access
    Gate::define('access-autobuilder', fn (): true => true);

    $response = $middleware->handle($request, fn () => response()->json(['success' => true]));

    expect($response->getStatusCode())->toBe(200);
});

it('skips gate check when gate is null', function () {
    config(['autobuilder.authorization.gate' => null]);

    $middleware = new AutoBuilderAuth;
    $request = Request::create('/autobuilder/api/flows', 'GET');

    $user = new GenericUser(['id' => 999]);
    $request->setUserResolver(fn (): GenericUser => $user);

    $response = $middleware->handle($request, fn () => response()->json(['success' => true]));

    expect($response->getStatusCode())->toBe(200);
});

it('supports user models with a custom primary key in strict mode', function () {
    config(['autobuilder.authorization.super_admins' => ['9b1d6c2e-0000-4000-8000-000000000001']]);

    $user = new class extends AuthUser
    {
        protected $primaryKey = 'user_id';

        protected $keyType = 'string';

        public $incrementing = false;
    };
    $user->setRawAttributes(['user_id' => '9b1d6c2e-0000-4000-8000-000000000001'], true);
    $user->exists = true;

    Model::preventAccessingMissingAttributes();

    try {
        $middleware = new AutoBuilderAuth;
        $request = Request::create('/autobuilder/api/flows', 'GET');
        $request->setUserResolver(fn (): AuthUser => $user);

        // Gate would deny access: only the super admin check can let the user through
        Gate::define('access-autobuilder', fn (): false => false);

        $response = $middleware->handle($request, fn () => response()->json(['success' => true]));

        expect($response->getStatusCode())->toBe(200);
    } finally {
        Model::preventAccessingMissingAttributes(false);
    }
});
