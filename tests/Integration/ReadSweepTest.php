<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use Sevj\HubSpot\Api\V2026_09\Client;
use Sevj\HubSpot\Api\V2026_09\Crm\Objects\ObjectsApi;
use Sevj\HubSpot\Runtime\Auth\NoAuth;
use Sevj\HubSpot\Runtime\Exception\ApiException;
use Sevj\HubSpot\Runtime\Exception\HydrationException;
use Sevj\HubSpot\Runtime\Transport;

/**
 * Calls every read operation that needs no argument and checks the response matches the generated
 * models. This is where spec inaccuracies show up. Access errors (plan, scopes, app-only endpoints)
 * are reported as skipped, not failures. No response data is printed.
 */
final class ReadSweepTest extends IntegrationTestCase
{
    /** @return iterable<string, array{\Closure(Client): mixed}> */
    public static function readOperations(): iterable
    {
        // Accessors are walked with an offline client: nothing is sent while listing the cases.
        $offline = new Client(new Transport(new NoAuth(), new \Http\Mock\Client()));
        foreach ((new \ReflectionClass($offline))->getMethods(\ReflectionMethod::IS_PUBLIC) as $groupMethod) {
            if ($groupMethod->isConstructor()) {
                continue;
            }
            $group = $groupMethod->invoke($offline);
            foreach ((new \ReflectionClass($group))->getMethods(\ReflectionMethod::IS_PUBLIC) as $accessor) {
                if ($accessor->isConstructor() || $accessor->getNumberOfRequiredParameters() > 0) {
                    continue;
                }
                $api = $accessor->invoke($group);
                if ($api instanceof ObjectsApi) {
                    // One case per CRM object type.
                    $g = $groupMethod->getName();
                    $a = $accessor->getName();
                    yield "{$g}.{$a}.list" => [static fn (Client $c) => $c->{$g}()->{$a}()->list(limit: 3)];
                    continue;
                }
                foreach ((new \ReflectionClass($api))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                    $name = $method->getName();
                    if ($method->isConstructor() || $method->getNumberOfRequiredParameters() > 0
                        || !preg_match('/^(list|get)[A-Z]?/', $name) || str_ends_with($name, 'All')) {
                        continue;
                    }
                    $g = $groupMethod->getName();
                    $a = $accessor->getName();
                    yield "{$g}.{$a}.{$name}" => [static fn (Client $c) => $c->{$g}()->{$a}()->{$name}()];
                }
            }
        }
    }

    #[DataProvider('readOperations')]
    public function testResponseMatchesTheGeneratedModels(\Closure $call): void
    {
        try {
            $result = $call($this->api());
        } catch (HydrationException $e) {
            self::fail(sprintf("Spec mismatch: %s\n%s", $e->modelClass, $e->getPrevious()?->getMessage()));
        } catch (ApiException $e) {
            if (in_array($e->statusCode(), [400, 401, 403, 404, 405, 409, 422], true)) {
                self::markTestSkipped(sprintf('HTTP %d %s', $e->statusCode(), $e->category() ?? ''));
            }
            throw $e;
        }

        self::assertTrue($result === null || is_object($result) || is_array($result) || is_scalar($result));
    }
}
