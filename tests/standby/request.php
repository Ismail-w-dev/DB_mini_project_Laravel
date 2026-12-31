<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
config(['cache.stores.file.path' => getenv('TEST_TMP').'/cache']);

[, $method, $path, $expected, $mode, $contains] = $argv;
$student = getenv('TEST_STUDENT') === '1';
$jar = getenv('TEST_TMP').($student ? '/student.json' : '/cookies.json');
$cookies = is_file($jar) ? json_decode(file_get_contents($jar), true) : [];
$params = $path === '/api/login' ? ['email' => $student ? 'student@example.org' : 'test@example.org', 'password' => 'example'] : [];
$request = Request::create($path, $method, $params, $cookies, [], [
    'HTTP_ACCEPT' => 'application/json',
    'HTTP_ORIGIN' => 'http://localhost:5173',
    'HTTP_X_XSRF_TOKEN' => $cookies['XSRF-TOKEN'] ?? '',
]);
$response = $kernel->handle($request);
foreach ($response->headers->getCookies() as $cookie) {
    $cookies[$cookie->getName()] = $cookie->getValue();
}
file_put_contents($jar, json_encode($cookies));
$actual = $response->headers->get('X-Database-Mode', '-');
echo "{$method} {$path}  {$response->getStatusCode()}  {$actual}\n";
if ($expected != $response->getStatusCode() || $mode !== $actual
    || ! str_contains((string) $response->getContent(), $contains)
    || ($mode === 'standby' && ! $response->headers->has('X-Snapshot-At'))
    || ($mode === 'standby' && ! $response->headers->hasCacheControlDirective('no-store'))
    || ($expected === '503' && ! $response->headers->has('Retry-After'))
    || DB::getDefaultConnection() !== 'pgsql') {
    fwrite(STDERR, 'Unexpected response: '.substr((string) $response->getContent(), 0, 500)."\n");
    exit(1);
}
$kernel->terminate($request, $response);
