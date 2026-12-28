# Changelog

All notable changes to this bundle are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html). All Austral bundles share the same major and minor version.

## [Unreleased]

First version of `austral/api-bundle`: the read-only JSON API of the content of the site, for a front-end built with Next.js or Nuxt.

### Added

- Routes under `%austral_api.path%/v1` (`/api/v1` by default, option `austral_api.path`): `GET /openapi.json` (OpenAPI 3.1, built from the resources), `GET /{resource}`, `GET /{resource}/{id}` and `OPTIONS` (preflight of CORS)
- Resources (`ApiResourceInterface`, tag `austral_api.resource`), their context (`ApiContext`: `?language=`, `?domain=`, preview) applied by the initializers (`ApiContextInitializerInterface`, tag `austral_api.context_initializer`), the data completed by the normalizer extensions (`ApiNormalizer`, `ApiNormalizerExtensionInterface`, tag `austral_api.normalizer_extension`)
- Responses `{"data": ...}` with an `ETag` and `304`, public cache (`austral_api.cache.max_age`, `shared_max_age`), `private, no-store` with a preview token, `Vary: Origin, Authorization`
- Errors in JSON under the path of the API (`{"status": 404, "error": "not_found"}`), never a trace; the format `json` of the requests of the API before the maintenance of http-bundle (its 503 in JSON)
- CORS: `austral_api.cors.origins`, on every response of the API, errors and maintenance included
- Preview tokens (`ApiToken`, a mapped superclass and the skeleton of the application, `resolve_target_entities`): `Authorization: Bearer <token>`, the drafts and the protected pages shown, `401` for a token unknown, revoked or expired; commands `austral:api:token:create`, `austral:api:token:list`, `austral:api:token:revoke`; module "API tokens" of the admin (`api/tokens`, bridge admin-bundle)
- Webhooks: `POST` of `{"event", "type", "id", "urls", "domain", "date"}` signed (`X-Austral-Event`, `X-Austral-Signature: sha256=...`) after the flush that creates, changes or deletes a content (`WebhookSubjectInterface`, tag `austral_api.webhook_subject`), to the URLs of the providers (`WebhookTargetProviderInterface`, tag `austral_api.webhook_target_provider`); a part of a content saved alone is a change of the content (`WebhookRelayInterface`, tag `austral_api.webhook_relay`: a translation relays to its master, with content-block-bundle a block or a value of a block to the owner of the block) or of the configuration (`austral_api.webhook.url`, `.secret`); through Messenger when it is installed (`WebhookMessage`), else at the end of the request or of the command; a call that fails is logged, never breaks the save
- Bridge website-bundle: the resources `pages` (by path with the redirections of seo-bundle, the list, by id), `tree` and `config`, the webhook of the pages and of their URLs
- Bridge content-block-bundle: `blocks` in the data of a page, on the channel `austral_api.content_block.channel` (`api`, format json, added to the channels of content-block-bundle); needs `ContentBlockRenderer::normalizeObject()`
- Bridge seo-bundle: `seo` in the data of a page, the resource `redirections`
- Bridge entity-file-bundle: `images` in the data of an object with files (`ImageNormalizer`: URL, size, alternative text, crops)
- Bridge domain-bundle: the resource `domains`, the domain of `?domain=` and the language of `?language=` applied to the domains, the webhook of each domain (keys `api_webhook_url` and `api_webhook_secret` of its configuration, group "API" of the form of a domain in the admin)
- Bridge http-bundle: the language of `?language=` given to the request of the site
