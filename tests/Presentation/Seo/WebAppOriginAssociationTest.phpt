<?php

/**
 * TEST: /.well-known/web-app-origin-association lets the host PWA (its manifest id) open every page of this origin
 */

declare(strict_types=1);

use Nette\Application\Responses\JsonResponse;
use Tester\Assert;
use Tests\Support\TestClient;

require __DIR__ . '/../../bootstrap.php';

$client = new TestClient('seo-visitor', 'Visitor', 'Seo');

// HOST_WEB_APP empty (dev, tests): no association, a 404
Assert::type(Nette\Application\BadRequestException::class, $client->request('webAppOriginAssociation')->exception);

putenv('HOST_WEB_APP=https://external-example.com/'); // read by Bootstrap, as in app.env
$result = $client->request('webAppOriginAssociation');
$response = $result->response;

Assert::type(JsonResponse::class, $response);
Assert::same([
    'https://external-example.com/' => [
        'scope' => '/',
    ],
], $response->getPayload());
