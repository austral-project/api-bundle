<?php

/*
 * This file is part of the Austral Api Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\ApiBundle\DependencyInjection;

use Austral\ApiBundle\Security\ApiTokenResolver;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * Austral Api Configuration.
 *
 * austral_api:
 *   path:              path of the API, /api by default, also the parameter %austral_api.path%: the routes are under
 *                      <path>/v1 (config/routes/austral_api.yaml of the recipe)
 *   access:            token (by default): every request needs a token (Authorization: Bearer <token>); public: the
 *                      published content without token, a token for the preview only
 *   cors:
 *     origins:         origins allowed to call the API from a browser (https://www.austral.test), none by default
 *   cache:
 *     max_age:         seconds of the public responses in the browsers (Cache-Control max-age), 0 by default
 *     shared_max_age:  seconds of the public responses in the shared caches (s-maxage), 300 by default
 *   webhook:
 *     url:             URL called when a content changes, when no bridge gives one (the domains do), none by default
 *     secret:          key of the signature of the calls (X-Austral-Signature)
 *     timeout:         seconds of a call, 5 by default
 *   content_block:
 *     channel:         channel of content-block-bundle of the blocks of the API (format json), "api" by default
 *   entities:
 *     token:           class of the tokens of the application
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class Configuration implements ConfigurationInterface
{
  /**
   * Path of the API, by default.
   */
  public const string PATH = '/api';

  /**
   * A path of the API: segments of letters, digits, "_" and "-", each one after a "/", no "/" at the end.
   */
  public const string PATH_PATTERN = '#^(/[A-Za-z0-9_-]+)+$#D';

  /**
   * An origin of CORS: a scheme, a host and an optional port, nothing else.
   */
  public const string ORIGIN_PATTERN = '#^https?://[A-Za-z0-9.-]+(:\d{1,5})?$#D';

  /**
   * Seconds of the public responses in the shared caches, by default.
   */
  public const int SHARED_MAX_AGE = 300;

  /**
   * Seconds of a call of a webhook, by default.
   */
  public const int WEBHOOK_TIMEOUT = 5;

  /**
   * Channel of the blocks, by default.
   */
  public const string CONTENT_BLOCK_CHANNEL = 'api';

  /**
   * {@inheritDoc}
   */
  public function getConfigTreeBuilder(): TreeBuilder
  {
    $treeBuilder = new TreeBuilder('austral_api');
    $treeBuilder->getRootNode()
      ->addDefaultsIfNotSet()
      ->children()
        ->scalarNode('path')
          ->info('Path of the API (also the parameter %austral_api.path%), the routes are under <path>/v1')
          ->defaultValue(self::PATH)
          ->cannotBeEmpty()
          ->validate()
            ->ifTrue(static fn (mixed $path): bool => !\is_string($path) || 1 !== preg_match(self::PATH_PATTERN, $path))
            ->thenInvalid('The path of the API must start with "/", must not end with "/" and must contain only letters, digits, "/", "_" and "-": %s.')
          ->end()
        ->end()
        ->enumNode('access')
          ->info('token: every request needs a token of the API; public: the published content without token')
          ->values([ApiTokenResolver::ACCESS_TOKEN, ApiTokenResolver::ACCESS_PUBLIC])
          ->defaultValue(ApiTokenResolver::ACCESS_TOKEN)
        ->end()
        ->arrayNode('cors')
          ->addDefaultsIfNotSet()
          ->children()
            ->arrayNode('origins')
              ->info('Origins allowed to call the API from a browser (scheme, host and port: https://www.austral.test), none by default (no CORS)')
              ->scalarPrototype()
                ->validate()
                  ->ifTrue(static fn (mixed $origin): bool => !\is_string($origin) || 1 !== preg_match(self::ORIGIN_PATTERN, $origin))
                  ->thenInvalid('An origin of "austral_api.cors.origins" is a scheme, a host and an optional port, without path nor "/" at the end: %s.')
                ->end()
              ->end()
            ->end()
          ->end()
        ->end()
        ->arrayNode('cache')
          ->addDefaultsIfNotSet()
          ->children()
            ->integerNode('max_age')->defaultValue(0)->min(0)->info('Seconds of the public responses in the browsers (max-age)')->end()
            ->integerNode('shared_max_age')->defaultValue(self::SHARED_MAX_AGE)->min(0)->info('Seconds of the public responses in the shared caches (s-maxage)')->end()
          ->end()
        ->end()
        ->arrayNode('webhook')
          ->addDefaultsIfNotSet()
          ->children()
            ->scalarNode('url')->defaultNull()->info('URL called when a content changes, when no bridge gives one (the domains do); none by default')->end()
            ->scalarNode('secret')->defaultNull()->info('Key of the signature of the calls (header X-Austral-Signature: sha256=<HMAC of the body>)')->end()
            ->integerNode('timeout')->defaultValue(self::WEBHOOK_TIMEOUT)->min(1)->max(60)->info('Seconds of a call')->end()
          ->end()
        ->end()
        ->arrayNode('content_block')
          ->addDefaultsIfNotSet()
          ->children()
            ->scalarNode('channel')
              ->defaultValue(self::CONTENT_BLOCK_CHANNEL)
              ->cannotBeEmpty()
              ->info('Channel of content-block-bundle of the blocks of the API, added in format json; only the components with an entry for it are exposed')
              ->validate()
                ->ifTrue(static fn (mixed $channel): bool => !\is_string($channel) || 1 !== preg_match('/^[a-z0-9_-]+$/D', $channel))
                ->thenInvalid('The channel "austral_api.content_block.channel" contains only lowercase letters, digits, "_" and "-": %s.')
              ->end()
            ->end()
          ->end()
        ->end()
        ->arrayNode('entities')
          ->addDefaultsIfNotSet()
          ->children()
            ->scalarNode('token')->cannotBeEmpty()->defaultValue('App\Entity\Austral\ApiBundle\ApiToken')->end()
          ->end()
        ->end()
      ->end();

    return $treeBuilder;
  }
}
