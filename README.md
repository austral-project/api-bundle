# Austral Api Bundle

[![Version](https://img.shields.io/packagist/v/austral/api-bundle?label=version)](https://packagist.org/packages/austral/api-bundle)
[![CI](https://github.com/austral-project/api-bundle/actions/workflows/ci.yml/badge.svg?branch=4.x)](https://github.com/austral-project/api-bundle/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/austral/api-bundle/php?version=4.x-dev)](https://packagist.org/packages/austral/api-bundle)
[![Symfony](https://img.shields.io/badge/symfony-7.4-black)](https://symfony.com/releases/7.4)
[![License](https://img.shields.io/github/license/austral-project/api-bundle)](LICENSE)

The read-only JSON API of the content of an Austral site, for a front-end built with Next.js or Nuxt: the pages with their blocks, their SEO and their images, the tree of the pages, the variables of the site, the redirections and the domains, with their OpenAPI description, the preview of the drafts with a token, and a webhook called when a content changes.

> This bundle is part of [Austral](https://github.com/austral-project), a modular back office and CMS for Symfony.

## Requirements

- PHP 8.4 or higher
- Symfony 7.4
- Doctrine ORM 3
- `austral/entity-bundle` 4.0 or higher

No other bundle is required. Each bundle installed adds its part to the API (bridges, `src/Bridge/<Bundle>/`):

| Bundle | Adds |
|---|---|
| `austral/website-bundle` (with seo-bundle) | the resources `pages`, `tree` and `config`, the webhook of the pages |
| `austral/content-block-bundle` | `blocks` in the data of a page, on the channel of the API; needs `ContentBlockRenderer::normalizeObject()` |
| `austral/seo-bundle` | `seo` in the data of a page, the resource `redirections` |
| `austral/entity-file-bundle` | `images` in the data of an object with files |
| `austral/domain-bundle` | the resource `domains`, the parameter `?domain=`, the webhook of each domain (form of the domain, with admin-bundle) |
| `austral/http-bundle` | the parameter `?language=` given to the site; the maintenance answered in JSON |
| `austral/admin-bundle` | the modules "Explore the API" and "API tokens"; with website-bundle, the field "Visible in the API" of a variable |
| `symfony/http-client` | the calls of the webhooks |
| `symfony/messenger` | the calls of the webhooks sent asynchronously, retried |

## Installation

```bash
composer require austral/api-bundle
```

If you do not use Symfony Flex, register the bundle in `config/bundles.php`:

```php
return [
    // ...
    Austral\ApiBundle\AustralApiBundle::class => ['all' => true],
];
```

The Flex recipe adds `config/packages/austral_api.yaml`, the routes `config/routes/austral_api.yaml` (under `/api/v1` by default) and the entity `App\Entity\Austral\ApiBundle\ApiToken` (table `austral_api_token`). Without Flex, create the entity from the skeleton of `src/Skeleton/Entity/` and import the routes with the prefix of the API:

```yaml
# config/routes/austral_api.yaml
austral_api:
  resource: '@AustralApiBundle/config/routes.yaml'
  prefix: '%austral_api.path%/v1'
```

Create the table of the tokens:

```bash
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

The API is read only and needs no firewall. **It is closed by default**: every request, `openapi.json` included, needs a token (see [Access and tokens](#access-and-tokens)), otherwise the answer is `401`.

## Configuration

```yaml
# config/packages/austral_api.yaml
austral_api:
  path: /api                       # the default: the routes are under <path>/v1, also %austral_api.path%
  access: token                    # the default: every request needs a token; public: the published content without token
  cors:
    origins:                       # none by default (no CORS): scheme, host and port, exactly
      - 'https://www.austral.test'
      - 'http://localhost:3000'
  cache:
    max_age: 0                     # the default: seconds in the browsers (Cache-Control max-age)
    shared_max_age: 300            # the default: seconds in the shared caches (s-maxage), without token only
  webhook:
    url: '%env(default::AUSTRAL_API_WEBHOOK_URL)%'        # called when no domain has its own webhook
    secret: '%env(default::AUSTRAL_API_WEBHOOK_SECRET)%'  # key of the signature of the calls
    timeout: 5                     # the default: seconds of a call
  content_block:
    channel: api                   # the default: the channel of the blocks of the API (format json)
  entities:
    token: App\Entity\Austral\ApiBundle\ApiToken
```

With content-block-bundle, the channel of the API is added to `austral_content_block.channels` in format `json` (before the configuration of the application). Only the components that have an entry for this channel in their templates are given by the API (rule of content-block-bundle): give the channel to the components the front-end displays.

## Usage

### Routes

| Route | |
|---|---|
| `GET /api/v1/openapi.json` | the OpenAPI 3.1 description of the API |
| `GET /api/v1/{resource}` | the collection of a resource |
| `GET /api/v1/{resource}/{id}` | an element of a resource |
| `OPTIONS /api/v1/...` | the preflight of CORS |

Every resource accepts `?language=` (the language of the content, the language of the request by default) and, with domain-bundle, `?domain=` (the key or the id of a domain, the domain of the host of the request by default; an unknown domain is a 404).

The data are under `data`:

```json
{"data": {"id": "1", "name": "About", "path": "/about", "blocks": {"master": []}, "seo": {"title": "About - Austral"}}}
```

### Resources of the bridges

- `GET /api/v1/pages?url=/about`: the page of a path, as the website finds it. A redirection of the path gives `{"data": {"redirect": {"source": "/old", "url": "/about", "status": 301}}}` (`url` is `null` for a page gone, 410). A page protected by a password is a 404 without the right of preview.
- `GET /api/v1/pages`: the list of the pages (id, name, path, URL); `GET /api/v1/pages/{id}`: a page by its id.
- `GET /api/v1/tree`: the tree of the pages, for the navigation.
- `GET /api/v1/config`: the variables of the site, by key (`type`, `value`). Only those with "Visible in the API" in their form (`ConfigInterface::getIsExposed()`, off by default), whatever the access: a variable can hold a value that no page shows. The name of the domain (`domain.name`) is always given.
- `GET /api/v1/redirections`: the active redirections, for the front-end to apply them.
- `GET /api/v1/domains`, `GET /api/v1/domains/{id}`: the domains and their languages (without the environments and the redirections).

The data of a page: `id`, `keyname`, `name`, `title` (H1), `summary`, `template`, `isHomepage`, `parent`, `language`, `status`, `path`, `url`, then `blocks` (by area), `seo` (title, description, canonical, robots, image, Open Graph, Twitter, alternates, JSON-LD) and `images` (`{url, width, height, alt, crops: {<cropper>: {url, width, height}}}`).

### Responses, cache and errors

- A response has an `ETag` (SHA-256 of its JSON): a request with `If-None-Match` gets `304`. `Vary: Origin, Authorization`.
- With a token, it is `private` (`max-age` of `austral_api.cache.max_age`): no shared cache keeps it. With the right of preview, it is `private, no-store`.
- Without token (`access: public`), it is cached by the browsers and the shared caches (`austral_api.cache`).
- Every error under the path of the API is in JSON, without trace nor message: `{"status": 404, "error": "not_found"}`, `{"status": 500, "error": "internal_error"}`.
- During the maintenance of http-bundle, the API answers `503` in JSON (`{"status": 503, "error": "maintenance", "retryAfter": 3600}`): the format of the requests of the API is `json` before its listener.
- The headers of CORS are on every response of the API, errors and maintenance included.

### Access and tokens

A front-end reads the API with a token. It has one of two rights: the published content, or also the content not published yet (drafts) and the protected pages (`--preview`):

```bash
php bin/console austral:api:token:create "Website" --days=365
php bin/console austral:api:token:create "Preview of the website" --days=30 --preview
php bin/console austral:api:token:list
php bin/console austral:api:token:revoke <id>
```

With admin-bundle, the module "API tokens" creates and revokes them (roles `ROLE_API_TOKENS` and the roles of its actions, given to a group by a root user). A token is shown once; only its SHA-256 is stored. The front-end sends it in a header:

```http
GET /api/v1/pages?url=/about HTTP/1.1
Authorization: Bearer austral_api_0123…
```

A token unknown, revoked or expired is refused with `401` (`WWW-Authenticate: Bearer`), never answered with the public content. Without token, every path of a resource answers `401`, an unknown resource included. Keep the token on the server side of the front-end (environment variable of Next.js or Nuxt), never in the browser.

With `access: public`, the published content is given without token, to anyone: needed only by a front-end that calls the API from the browser of its visitors. A token then serves the preview.

### Explorer

With admin-bundle, the module "Explore the API" (`api/explorer`) shows the entries of the API, your resources included, with their parameters and the fields of their data, and tries them without token: the roles of the module are the access.

| Role | |
|---|---|
| `ROLE_API_EXPLORER` | the page |
| `ROLE_API_EXPLORER_CALL` | a try on the published content |
| `ROLE_API_EXPLORER_PREVIEW` | a try with the drafts and the protected pages |
| `ROLE_API_EXPLORER_DESCRIPTION` | the file `openapi.json` |

A user limited to some sites or languages (his groups) reads only those with the explorer: the others answer `404`. A resource of the application that ignores the language and the domain of its `ApiContext` is not limited by it.

A resource is shown with its name and its description. Translate them, its parameters and its fields in the domain `austral` of the application:

```yaml
# translations/austral.en.yaml
api:
  resources:
    news:
      collection: 'News'
      collection_help: 'The published news.'
      item: 'One news'
      parameters: { search: 'Search' }
      fields: { title: 'Title of the news' }
```

### Webhook

When a content of the API is created, changed (published and unpublished included) or deleted, the bundle sends a `POST`. A change of a part of a page saved alone is a change of the page: its translation (the title H1, the summary…), with content-block-bundle a block or a value of a block (`Webhook\WebhookRelayInterface`: the translation relays to its master, the block to its owner).

```text
value of a block → block → translation of the page → page: {"event": "updated", "type": "pages", …}
```

The body of the `POST`:

```json
{"event": "updated", "type": "pages", "id": "12", "urls": ["https://www.austral.test/about"], "domain": "1", "date": "2026-06-01T10:00:00+00:00"}
```

with the headers `X-Austral-Event: updated` and `X-Austral-Signature: sha256=<HMAC SHA-256 of the body with the key>`. With domain-bundle, each site sets its webhook in the form of its domain (group "API": the URL and the key, a new key generated when it is left empty); a domain of a language uses the webhook of its site; otherwise the URL of the configuration is called. Check the signature in the front-end before revalidating:

```ts
// app/api/revalidate/route.ts (Next.js)
import { createHmac, timingSafeEqual } from 'node:crypto';
import { revalidatePath } from 'next/cache';

export async function POST(request: Request) {
  const body = await request.text();
  const expected = 'sha256=' + createHmac('sha256', process.env.AUSTRAL_WEBHOOK_SECRET!).update(body).digest('hex');
  const given = request.headers.get('x-austral-signature') ?? '';
  if (given.length !== expected.length || !timingSafeEqual(Buffer.from(given), Buffer.from(expected))) {
    return new Response(null, { status: 401 });
  }
  for (const url of JSON.parse(body).urls) {
    revalidatePath(new URL(url).pathname);
  }
  return Response.json({ revalidated: true });
}
```

The calls leave after the flush that saves the content. With Messenger, each call is a `WebhookMessage`: route it to an asynchronous transport, Messenger retries the calls that fail (the key of the signature is not in the message):

```yaml
# config/packages/messenger.yaml
framework:
  messenger:
    routing:
      Austral\ApiBundle\Webhook\Message\WebhookMessage: async
```

Without Messenger, the calls leave at the end of the request or of the command. A call that fails is logged (never the key) and never breaks the save.

### A resource of the application

A service implementing `ApiResourceInterface` is a resource (tag `austral_api.resource`, automatic with autoconfigure):

```php
use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\Normalizer\ApiNormalizer;
use Austral\ApiBundle\OpenApi\OpenApiBuilder;
use Austral\ApiBundle\Resource\ApiResourceInterface;

final readonly class NewsResource implements ApiResourceInterface
{
    public function __construct(private NewsRepository $news, private ApiNormalizer $normalizer)
    {
    }

    public function getName(): string { return 'news'; }                 // GET /api/v1/news
    public function getDescription(): string { return 'The news.'; }
    public function getItemSchema(): ?array { return ['type' => 'object', 'properties' => ['id' => ['type' => 'string']]]; }
    public function getCollectionSchema(): ?array { return ['type' => 'array', 'items' => OpenApiBuilder::itemReference('news')]; }
    public function getCollectionParameters(): array { return []; }

    public function collection(ApiContext $context): mixed
    {
        return array_map(fn (News $news): array => $this->data($news, $context), $this->news->findPublished($context->isPreview()));
    }

    public function item(ApiContext $context, string $id): mixed
    {
        $news = $this->news->find($id);

        return null !== $news ? $this->data($news, $context) : null;       // null: 404
    }

    private function data(News $news, ApiContext $context): array
    {
        // The extensions add their data: images, SEO, blocks...
        return $this->normalizer->normalize($news, ['id' => $news->getId(), 'title' => $news->getTitle()], $context);
    }
}
```

The other points of extension, automatic with autoconfigure too:

| Interface | Tag | |
|---|---|---|
| `Normalizer\ApiNormalizerExtensionInterface` | `austral_api.normalizer_extension` | data added to the objects given to `ApiNormalizer` |
| `Context\ApiContextInitializerInterface` | `austral_api.context_initializer` | the context of a request applied to the services of the site |
| `Webhook\WebhookSubjectInterface` | `austral_api.webhook_subject` | the objects sent to the webhooks, and their description |
| `Webhook\WebhookRelayInterface` | `austral_api.webhook_relay` | the object changed by the change of an object that is not a subject (a part of a content) |
| `Webhook\WebhookTargetProviderInterface` | `austral_api.webhook_target_provider` | the URLs called for a content |

Public services: `austral.api.normalizer` (`ApiNormalizer`) and, with entity-file-bundle, `austral.api.image_normalizer` (`ImageNormalizer`).

## Documentation

The full documentation is available at https://austral.dev.

## Versions

| Bundle | Symfony | PHP | Branch |
|--------|---------|-----|---------|
| 4.x    | 7.4     | ≥ 8.4 | `4.x` |

New bundle in Austral 4.0, there is no 3.x version. See the [CHANGELOG](CHANGELOG.md) and [UPGRADE-4.0](UPGRADE-4.0.md).

## Contributing

Contributions are welcome: see the [contributing guide](https://github.com/austral-project/.github/blob/master/CONTRIBUTING.md). To report a security issue, follow the [security policy](https://github.com/austral-project/.github/blob/master/SECURITY.md).

## License

MIT, see [LICENSE](LICENSE).

## Credits

Created by [Matthieu Beurel](https://www.mbeurel.com). Sponsored by [Yipikai Studio](https://yipikai.studio).

Austral V4 is designed and maintained by Matthieu Beurel. Parts of the code, tests and documentation were written with the assistance of Claude (Anthropic); every change is reviewed by the maintainer.
