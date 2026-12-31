<?php

/**
 * SchemasController: the audit-log statistics stay hidden when the caller's
 * admin status cannot be determined.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\SchemasController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Files\Service\UploadService;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use OCA\OpenRegister\Service\Schemas\FacetResultCacheClearer;
use OCA\OpenRegister\Service\Schemas\SchemaCacheHandler;
use OCA\OpenRegister\Service\SchemaService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\SchemasControllerFactory;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Controller\SchemasController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RegisterMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaSemantics::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemasControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterScopedSchemaResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterScopedSchemaResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ReferenceFilterOperandGuard::class)]
class SchemasControllerAuditStatsAccessTest extends TestCase {

	/**
	 * A container that cannot answer the session hides the statistics instead of reading them.
	 *
	 * @return void
	 */
	public function testAnUndeterminableAdminSeesNoAuditStatistics(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(\OCP\IUserSession::class)->willThrowException(new RuntimeException('not booted'));
		$audit = $this->createMock(AuditTrailMapper::class);
		$audit->expects($this->never())->method('statisticsTotals');

		$controller = SchemasControllerFactory::create(
			$this->createMock(IRequest::class),
			$this->createMock(IAppConfig::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(RegisterMapper::class),
			$this->createMock(MagicMapper::class),
			$this->createMock(UploadService::class),
			$audit,
			$this->createMock(OrganisationService::class),
			$this->createMock(SchemaCacheHandler::class),
			$this->createMock(FacetResultCacheClearer::class),
			$this->createMock(SchemaService::class),
			$this->createMock(LoggerInterface::class),
			$container,
			$this->createMock(SchemaVersioningService::class)
		);

		$stats = (new ReflectionMethod(SchemasController::class, 'auditLogStats'))->invoke($controller, 12);

		$this->assertSame(['total' => 0, 'size' => 0], $stats);
	}//end testAnUndeterminableAdminSeesNoAuditStatistics()
}//end class
