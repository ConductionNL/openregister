<?php
/**
 * Unit tests for MapperTenancy::forTable(): what a bound copy carries.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Tenancy
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Tenancy;

use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\Tenancy\MapperTenancy;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

/**
 * A bound copy has its table, and an app config and logger only when given.
 */
class MapperTenancyBindingTest extends TestCase
{

    /**
     * A tenancy service with mocked collaborators.
     *
     * @return MapperTenancy The service.
     */
    private function tenancy(): MapperTenancy
    {
        return new MapperTenancy(
            db: $this->createMock(IDBConnection::class),
            organisationMapper: $this->createMock(OrganisationMapperInterface::class),
            userSession: $this->createMock(IUserSession::class),
            groupManager: $this->createMock(IGroupManager::class)
        );

    }//end tenancy()

    /**
     * Read a protected property of a bound copy.
     *
     * @param object $bound    The bound copy.
     * @param string $property The property name.
     *
     * @return mixed The value.
     */
    private function read(object $bound, string $property): mixed
    {
        return (new ReflectionProperty(MapperTenancy::class, $property))->getValue($bound);

    }//end read()

    /**
     * Without an app config or logger, both read as null instead of failing as uninitialised.
     *
     * @return void
     */
    public function testABindingWithoutConfigOrLoggerLeavesBothNull(): void
    {
        $bound = $this->tenancy()->forTable('openregister_example');

        $this->assertInstanceOf(MapperTenancy::class, $bound);
        $this->assertSame('openregister_example', $bound->getTableName());
        $this->assertNull($this->read($bound, 'appConfig'));
        $this->assertNull($this->read($bound, 'logger'));

    }//end testABindingWithoutConfigOrLoggerLeavesBothNull()

    /**
     * A given app config and logger are carried by the bound copy, not by the original.
     *
     * @return void
     */
    public function testABindingCarriesTheGivenConfigAndLogger(): void
    {
        $tenancy   = $this->tenancy();
        $appConfig = $this->createMock(IAppConfig::class);
        $logger    = $this->createMock(LoggerInterface::class);

        $bound = $tenancy->forTable('openregister_example', $appConfig, $logger);

        $this->assertNotSame($tenancy, $bound);
        $this->assertSame($appConfig, $this->read($bound, 'appConfig'));
        $this->assertSame($logger, $this->read($bound, 'logger'));
        $this->assertNull($this->read($tenancy, 'appConfig'));
        $this->assertNull($this->read($tenancy, 'logger'));

    }//end testABindingCarriesTheGivenConfigAndLogger()
}//end class
