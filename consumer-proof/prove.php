<?php

declare(strict_types=1);

use Kaly\Core\App;
use Kaly\Router\TrailingSlash;
use Kaly\Test\TestClient;
use Psr\Http\Message\ResponseInterface;

require __DIR__ . '/vendor/autoload.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

check((string) ini_get('zend.assertions') === '-1', 'The consumer proof must run with zend.assertions=-1');
check(!in_array('phpunit/phpunit', Composer\InstalledVersions::getInstalledPackages(), true), 'PHPUnit must not be installed');
check(!class_exists(PHPUnit\Framework\Assert::class), 'PHPUnit assertions must not be autoloadable');

$app = App::create(__DIR__, false)
    ->routing(TrailingSlash::Preserve, false)
    ->errorHandling(false)
    ->boot();

$client = TestClient::for($app);

$home = $client->get('/')->response();
check($home instanceof ResponseInterface, 'TestClient must expose a PSR-7 response');
check($home->getStatusCode() === 200, 'GET / must return 200');
check($home->getHeaderLine('Content-Type') === 'text/plain', 'GET / must return text/plain');
check((string) $home->getBody() === 'home', 'GET / must return the controller body');

$json = $client->get('/json')->response();
$decoded = json_decode((string) $json->getBody(), true, 512, JSON_THROW_ON_ERROR);
check($json->getStatusCode() === 200, 'GET /json must return 200');
check($decoded === ['available' => true], 'GET /json must return the expected payload');

$login = $client->post('/login')->response();
check($login->getStatusCode() === 303, 'POST /login must redirect');
check($login->getHeaderLine('Location') === '/me', 'POST /login must locate /me');
check(($client->cookies()['proof'] ?? null) === 'yes', 'The client must store response cookies');

$me = $client->followRedirect()->response();
check($me->getStatusCode() === 200, 'The followed redirect must return 200');
check((string) $me->getBody() === 'me', 'The followed redirect must reach /me');
check(!class_exists(PHPUnit\Framework\Assert::class), 'PHPUnit assertions must remain unavailable');

fwrite(STDOUT, "Consumer proof passed without PHPUnit, with PHP assertions disabled\n");
