<?php

/**
 * AggregationRunner: the caller's filter keys a joined schema does not declare are dropped and logged.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Aggregation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationCache;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Aggregation\AggregationAccess;
use OCA\OpenRegister\Service\Aggregation\AggregationCaller;
use OCA\OpenRegister\Service\Aggregation\AggregationPresentation;
use OCA\OpenRegister\Service\Aggregation\AggregationReads;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\OpenRegister\Service\Aggregation\AggregationSources;
use OCA\OpenRegister\Service\Aggregation\JoinedAggregation;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

#[CoversClass(AggregationRunner::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Search\PlaceholderResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Aggregation\AggregationAccess::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Aggregation\AggregationCaller::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Aggregation\AggregationPresentation::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Aggregation\AggregationSources::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Aggregation\JoinedAggregation::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Aggregation\MetricExpressionEvaluator::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\RegisterScopedSchemaResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Aggregation\RequestedNarrowing::class)]
class AggregationRunnerJoinFilterLogTest extends TestCase {

	public function testUndeclaredKeysAreDroppedFromTheJoinAndLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('debug')
			->with(
				'Aggregation join: caller filter keys not declared by the joined schema were dropped.',
				['through' => 'budgets', 'ignored' => ['unknown']]
			);

		$joined = $this->joined();
		$this->narrow(runner: $this->runner(logger: $logger), joined: $joined, extraFilter: ['unknown' => 'x']);

		$this->assertSame([], $joined->filter);
	}//end testUndeclaredKeysAreDroppedFromTheJoinAndLogged()

	public function testDeclaredKeysNarrowTheJoinWithoutALogLine(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('debug');

		$joined = $this->joined();
		$this->narrow(runner: $this->runner(logger: $logger), joined: $joined, extraFilter: ['administration' => 'ADM-001']);

		$this->assertSame('ADM-001', $joined->filter['administration'] ?? null);
	}//end testDeclaredKeysNarrowTheJoinWithoutALogLine()

	private function narrow(AggregationRunner $runner, JoinedAggregation $joined, array $extraFilter): void {
		$method = new ReflectionMethod(AggregationRunner::class, 'narrowJoinedFilter');
		$method->invoke($runner, $joined, $extraFilter);
	}//end narrow()

	private function joined(): JoinedAggregation {
		$schema = new Schema();
		$schema->setProperties(['administration' => ['type' => 'string']]);

		return new JoinedAggregation(through: 'budgets', schema: $schema, register: new Register(), rowRbac: true);
	}//end joined()

	private function runner(LoggerInterface $logger): AggregationRunner {
		$session = $this->createMock(IUserSession::class);
		return new AggregationRunner(
			reads: new AggregationReads(
				sources: new AggregationSources(
					catalog: new SchemaCatalog(registers: $this->createMock(RegisterMapper::class), schemas: $this->createMock(SchemaMapper::class), tables: $this->createMock(MagicMapper::class)),
					db: $this->createMock(IDBConnection::class)
				),
				cache: $this->createMock(AggregationCache::class)
			),
			access: new AggregationAccess(
				permissionHandler: $this->createMock(PermissionHandler::class),
				organizationHandler: $this->createMock(MagicOrganizationHandler::class)
			),
			caller: new AggregationCaller(
				userSession: $session,
				organisationService: $this->createMock(OrganisationService::class),
				placeholders: new PlaceholderResolver($session)
			),
			presentation: new AggregationPresentation(
				translationHandler: $this->createMock(TranslationHandler::class),
				languageService: $this->createMock(LanguageService::class),
				logger: $logger
			)
		);
	}//end runner()
}//end class
