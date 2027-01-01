<?php

/**
 * The RBAC filter logs the absent-default refusal of an anonymous caller once per schema.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport;
use OCA\OpenRegister\Db\MagicMapper\RbacFilterCall;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\AnonymousEvaluationContext;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Rbac\AuthorizationRuleEvaluator;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

class MagicRbacHandlerDefaultRefusalLogTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		(new AuthorizationRuleEvaluator())->forgetRecordedRefusals();
	}//end setUp()

	protected function tearDown(): void {
		(new AuthorizationRuleEvaluator())->forgetRecordedRefusals();
		parent::tearDown();
	}//end tearDown()

	public function testAnAnonymousReadOfAnUnmarkedSchemaLogsTheRefusalOnce(): void {
		$infos  = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('info')->willReturnCallback(
			static function (string $message, array $context = []) use (&$infos): void {
				$infos[] = [$message, $context];
			}
		);

		$handler = $this->handler(logger: $logger);
		$schema  = new Schema();
		$schema->setId(4711);
		$schema->setSlug('unmarked');

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$qb->method('createNamedParameter')->willReturn(':p');
		$qb->method('createFunction')->willReturnArgument(0);

		(new AnonymousEvaluationContext())->run(
			static function () use ($handler, $qb, $schema): void {
				$handler->applyRbacFilters((new RbacFilterCall(qb: $qb, schema: $schema))->forAction('read'));
				$handler->applyRbacFilters((new RbacFilterCall(qb: $qb, schema: $schema))->forAction('read'));
			}
		);

		$refusals = array_values(array_filter($infos, static fn (array $info): bool => str_contains($info[0], AuthorizationRuleEvaluator::ABSENT_DEFAULT_REFUSAL)));
		$this->assertCount(1, $refusals, 'the first refusal of a schema is logged, the repeat is not');
		$context = $refusals[0][1];
		$this->assertSame(['object', '4711', 'unmarked', 'read', 'absent-default'], [$context['plane'], $context['schemaId'], $context['schema'], $context['action'], $context['cause']]);
	}//end testAnAnonymousReadOfAnUnmarkedSchemaLogsTheRefusalOnce()

	private function handler(LoggerInterface $logger): MagicRbacHandler {
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn(null);

		return new MagicRbacHandler(
			identity: new MagicMapperIdentity(
				userSession: $userSession,
				groupManager: $this->createMock(IGroupManager::class),
				userManager: $this->createMock(IUserManager::class)
			),
			settings: new MagicRbacSettings(appConfig: $this->createMock(IAppConfig::class)),
			support: new MagicRbacSupport(
				conditionMatcher: $this->createMock(ConditionMatcher::class),
				container: $this->createMock(ContainerInterface::class),
				logger: $logger
			)
		);
	}//end handler()
}//end class
