<?php

// Micro-application Slim minimale pour le benchmark du Chantier v8.2
// (LOT 7) - meme forme de reponse que la route Devups comparee
// (benchmarks/README.md) : JSON, aucune base de donnees, aucune session.

require __DIR__ . '/../vendor/autoload.php';

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Factory\AppFactory;

$app = AppFactory::create();

$app->get('/hello', function (Request $request, Response $response) {
    $response->getBody()->write(json_encode(['hello' => 'world']));
    return $response->withHeader('Content-Type', 'application/json');
});

$app->run();
