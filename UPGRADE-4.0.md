# Upgrade to 4.0

`austral/api-bundle` is a new bundle in Austral 4.0: there is no 3.x version to upgrade from, nothing to migrate.

## Installation in an application upgraded from Austral 3.1

```diff
+ "austral/api-bundle": "^4.0"
```

1. Register the bundle in `config/bundles.php` if you do not use Symfony Flex, and import the routes `@AustralApiBundle/config/routes.yaml` with the prefix `'%austral_api.path%/v1'`.
2. Create the entity `ApiToken` of `App\Entity\Austral\ApiBundle` from the skeleton of `src/Skeleton/Entity/`.
3. Create the table: `doctrine:migrations:diff`, then `doctrine:migrations:migrate`.
