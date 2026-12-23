# veldhost SDK for PHP

[veldhost](https://veldhost.eu) is a managed web hosting company based in Enschede, the Netherlands. It hosts websites, business email, DNS and databases for small and medium businesses, agencies and developers, on servers it operates itself in the EU.

This is the official PHP client for the [veldhost API](https://veldhost.eu/docs/api-reference). It needs PHP 8.3 or newer with the curl extension, and has no other dependencies.

```sh
composer require veldhost/sdk
```

Create a token under **Settings → Developer → API & MCP** ([how](https://veldhost.eu/docs/api-authentication)) and keep it on the server, outside your repository.

```php
use Veldhost\Veldhost;

$veldhost = new Veldhost(getenv('VELDHOST_TOKEN'));

$sites = $veldhost->get('/sites')['sites'];
```

## Hosting: deploy and check a site

```php
$deploy = $veldhost->deployAndWait('my-shop', ref: 'main');
echo $deploy['status']; // success, failed, discarded or awaiting_approval

$health = $veldhost->get('/sites/{slug}/health', ['slug' => 'my-shop']);
```

## DNS

```php
foreach ($veldhost->paginate('/dns/{zone}/records', ['zone' => 'example.com']) as $record) {
    print_r($record);
}
```

## Data warehouse: run SQL

Every plan includes a [SQL data warehouse](https://veldhost.eu/data). The token needs the `data` scope.

```php
$run = $veldhost->query(12, 'SELECT status, COUNT(*) FROM orders GROUP BY status');
print_r($run['rows']);

$pipeline = $veldhost->post('/pipelines/{id}/run', ['id' => 3])['run'];
echo $veldhost->waitForRun($pipeline['id'])['status'];
```

## Laravel

Add the token to `config/services.php` as `'veldhost' => ['token' => env('VELDHOST_TOKEN')]`, and register the client in a service provider:

```php
$this->app->singleton(Veldhost::class, fn () => new Veldhost(config('services.veldhost.token')));
```

## Any endpoint

`get`, `post`, `put`, `patch` and `delete` take a path from the [API reference](https://veldhost.eu/docs/api-reference), then its placeholders, and return the decoded JSON as an array. Writes also take a `body`:

```php
$veldhost->put('/sites/{slug}/env/{key}', ['slug' => 'my-shop', 'key' => 'APP_NAME'], body: ['value' => 'My shop']);
```

`paginate` iterates over any list endpoint, fetching the next page when it needs one.

## Errors and retries

Everything the client throws while talking to the API extends `VeldhostException`:

- `ApiException`: the API answered with an error. It has `status`, `type`, `details` and `requestId`.
- `ConnectionException`: no answer arrived.
- `TimeoutException`: a wait gave up. The work itself may still finish.

Rate limits are retried after the time the API asks for. Network failures and 502, 503 and 504 answers are retried for reads, and for writes that take an idempotency key, which the client sends for you. Other writes are never repeated. Pass `maxRetries: 0` to turn retries off.

## AI assistants

To let Claude, ChatGPT or Cursor manage your hosting, you do not need this package: [connect them to the veldhost MCP server](https://veldhost.eu/docs/connect-ai-assistant).

## Development

```sh
composer install
composer generate   # rebuild src/Idempotent.php from openapi.json; add -- --fetch to refresh it
composer test
```

The SDK is at 0.x: minor versions may change its own interface. The API itself is versioned separately and stays compatible within v1.

Questions: [info@veldhost.eu](mailto:info@veldhost.eu). Security reports: [security@veldhost.eu](mailto:security@veldhost.eu). MIT licence.
