<?php

/**
 * RegisterStatistics schemasOf/schemaIdsOf and ObjectRequestParams::decodedFormValues direct tests.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\ObjectRequestParams;
use OCA\OpenRegister\Controller\Support\LazyObjectTransfer;
use OCA\OpenRegister\Controller\Support\ObjectTransfer;
use OCA\OpenRegister\Controller\Support\RegisterExchange;
use OCA\OpenRegister\Controller\Support\RegisterIntegrations;
use OCA\OpenRegister\Controller\Support\RegisterMappers;
use OCA\OpenRegister\Controller\Support\RegisterServices;
use OCA\OpenRegister\Controller\Support\RegisterStatistics;
use OCA\OpenRegister\Controller\Support\RegistersControllerServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Kernel\Contracts\GitHubClientInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectExporterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectImporterInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterBundlesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\MigrationPackDefinitionsInterface;
use OCA\OpenRegister\Service\OasService;
use OCA\OpenRegister\Service\RegisterService;
use OCA\OpenRegister\Service\Registers\RegisterCacheHandler;
use OCA\OpenRegister\Service\Serializer\RegisterSerializer;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Which schemas the registers name: fetched once, ids as given, form values decoded.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\RegisterStatistics::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectRequestParams::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LazyObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RegisterIntegrations::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RegisterExchange::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RegisterMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RegisterServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RegistersControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Serializer\RegisterSerializer::class)]
class RegisterStatisticsSchemaIdsDirectTest extends TestCase {

	/**
	 * The schema mapper double.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper&MockObject $schemas;

	/**
	 * The register service double.
	 *
	 * @var RegisterService&MockObject
	 */
	private RegisterService&MockObject $registerService;

	/**
	 * Build the statistics over doubles.
	 *
	 * @return RegisterStatistics
	 */
	private function statistics(): RegisterStatistics {
		$this->schemas         = $this->createMock(SchemaMapper::class);
		$this->registerService = $this->createMock(RegisterService::class);

		return new RegisterStatistics(
			new RegistersControllerServices(
				session: new ControllerSession(
					userSession: $this->createMock(IUserSession::class),
					groupManager: $this->createMock(IGroupManager::class),
					logger: $this->createMock(LoggerInterface::class),
				),
				mappers: new RegisterMappers(
					catalog: new SchemaCatalog(
						registers: $this->createMock(RegisterMapper::class),
						schemas: $this->schemas,
						tables: $this->createMock(MagicMapper::class),
					),
					auditTrailMapper: $this->createMock(AuditTrailMapper::class),
				),
				registers: new RegisterServices(
					registerService: $this->registerService,
					registerCacheHandler: $this->createMock(RegisterCacheHandler::class),
					registerSerializer: new RegisterSerializer($this->createMock(SchemaMapper::class), $this->createMock(LoggerInterface::class)),
					migrationPacks: $this->createMock(MigrationPackDefinitionsInterface::class),
				),
				exchange: new RegisterExchange(
					integrations: new RegisterIntegrations(
						bundles: $this->createMock(RegisterBundlesInterface::class),
						githubService: $this->createMock(GitHubClientInterface::class),
						oasService: $this->createMock(OasService::class),
						container: $this->createMock(ContainerInterface::class),
					),
					transfer: LazyObjectTransfer::holding(transfer: new ObjectTransfer(
						exportService: $this->createMock(ObjectExporterInterface::class),
						importService: $this->createMock(ObjectImporterInterface::class),
					)),
				),
			)
		);
	}//end statistics()

	/**
	 * A register with the given id and schema ids.
	 *
	 * @param int        $id      The id.
	 * @param array|null $schemas The schema ids.
	 *
	 * @return Register
	 */
	private function register(int $id, ?array $schemas): Register {
		$register = new Register();
		$register->setId($id);
		$register->setSchemas($schemas);
		return $register;
	}//end register()

	/**
	 * The schemas of all registers are fetched once, as distinct integer ids.
	 *
	 * @return void
	 */
	public function testSchemasOfFetchesEveryNamedSchemaOnce(): void {
		$statistics = $this->statistics();
		$schema     = new Schema();
		$this->schemas->expects($this->once())->method('findMultipleOptimized')
			->with($this->identicalTo([4, 7, 9]))
			->willReturn([4 => $schema]);

		$this->assertSame(
			[4 => $schema],
			$statistics->schemasOf([$this->register(1, ['4', 7]), $this->register(2, null), $this->register(3, [7, '9', 4])])
		);
	}//end testSchemasOfFetchesEveryNamedSchemaOnce()

	/**
	 * The ids that still exist are asked for with every id as the registers hold it.
	 *
	 * @return void
	 */
	public function testSchemaIdsOfAsksForTheExistingIdsAsGiven(): void {
		$statistics = $this->statistics();
		$this->schemas->expects($this->once())->method('existingIds')
			->with($this->identicalTo(['4', 7, 7, 'slug']))
			->willReturn([4, 7]);

		$this->assertSame(
			[4, 7],
			$statistics->schemaIdsOf([$this->register(1, ['4', 7]), $this->register(2, null), $this->register(3, [7, 'slug'])])
		);
	}//end testSchemaIdsOfAsksForTheExistingIdsAsGiven()

	/**
	 * JSON arrays and objects in form values are decoded; everything else is kept as sent.
	 *
	 * @return void
	 */
	public function testFormValuesDecodeOnlyJsonArraysAndObjects(): void {
		$this->assertSame(
			[
				'tags'   => ['a', 'b'],
				'meta'   => ['k' => 1],
				'padded' => ['x'],
				'name'   => 'Anna',
				'number' => '42',
				'broken' => '{not json',
				'count'  => 3,
				'empty'  => '',
			],
			(new ObjectRequestParams())->decodedFormValues(
				[
					'tags'   => '["a","b"]',
					'meta'   => '{"k":1}',
					'padded' => '  ["x"] ',
					'name'   => 'Anna',
					'number' => '42',
					'broken' => '{not json',
					'count'  => 3,
					'empty'  => '',
				]
			)
		);
	}//end testFormValuesDecodeOnlyJsonArraysAndObjects()
}//end class
