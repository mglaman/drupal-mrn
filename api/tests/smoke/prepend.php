<?php

declare(strict_types=1);

/**
 * Serves saved responses to the Lambda handlers during smoke tests.
 *
 * Loaded with auto_prepend_file, so this ClientFactory is declared before the
 * autoloader can load the one in src. The handlers run unchanged.
 */

namespace App;

use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

final class ClientFactory
{
    private const ROUTES = [
      '/project%2Fviews_remote_data/repository/compare?from=1.0.0&to=1.0.1' => 'views_remote_data.json',
      '/project%2Fviews_remote_data/repository/tags?' => 'views_remote_data.tags.json',
      '/project%2Fviews_remote_data/repository/branches' => 'views_remote_data.branches.json',
      '/jsonapi/node/contribution_record?' => 'contribution-record-3294296.json',
      '/api-d7/node/3294296.json' => '3294296.json',
      '/api-d7/node.json?type=changenotice' => 'change-record-views-remote-data.json',
    ];

    public static function create(): Client
    {
        return new Client(['handler' => HandlerStack::create(self::respond(...))]);
    }

    private static function respond(RequestInterface $request): PromiseInterface
    {
        $uri = (string) $request->getUri();
        if (str_contains($uri, 'field_project_machine_name=views_remote_data')) {
            return Create::promiseFor(new Response(200, [], '{"list":[{"nid":"3258499"}]}'));
        }
        foreach (self::ROUTES as $path => $fixture) {
            if (str_contains($uri, $path)) {
                return Create::promiseFor(new Response(200, [], (string) file_get_contents(__DIR__ . '/../fixtures/' . $fixture)));
            }
        }
        return Create::promiseFor(new Response(404, [], '{"message":"404 Project Not Found"}'));
    }
}
