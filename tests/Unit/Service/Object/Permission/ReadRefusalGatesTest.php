<?php

/**
 * Tests for ReadRefusalGates.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\Permission
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object\Permission;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\ConditionMatcherInterface;
use OCA\OpenRegister\Service\Object\Permission\PermissionCallerServices;
use OCA\OpenRegister\Service\Object\Permission\PermissionDataServices;
use OCA\OpenRegister\Service\Object\Permission\PermissionRuleServices;
use OCA\OpenRegister\Service\Object\Permission\ReadRefusalGates;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for {@see ReadRefusalGates}: the guards that decide when a final
 * read refusal is not asked at all.
 */
class ReadRefusalGatesTest extends TestCase {

	/**
	 * The container the second-factor gate is looked up in.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * How often the caller's id was resolved.
	 *
	 * @var int
	 */
	private int $callerLookups = 0;

	/**
	 * Fresh container double and lookup count per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->container     = $this->createMock(ContainerInterface::class);
		$this->callerLookups = 0;
	}

	/**
	 * The gates under test, with a caller-id closure that counts its calls.
	 *
	 * @return ReadRefusalGates
	 */
	private function gates(): ReadRefusalGates {
		return new ReadRefusalGates(
			data: new PermissionDataServices(
				schemaMapper: $this->createMock(SchemaMapperInterface::class),
				objectEntityMapper: $this->createMock(MagicMapperInterface::class),
				container: $this->container,
				logger: $this->createMock(LoggerInterface::class)
			),
			caller: new PermissionCallerServices(
				userSession: $this->createMock(IUserSession::class),
				userManager: $this->createMock(IUserManager::class),
				groupManager: $this->createMock(IGroupManager::class),
				appConfig: $this->createMock(IAppConfig::class)
			),
			rules: new PermissionRuleServices(conditionMatcher: $this->createMock(ConditionMatcherInterface::class)),
			callerId: function (?string $userId): ?string {
				$this->callerLookups++;
				return $userId ?? 'session-user';
			},
			groupsOf: fn (?string $userId): array => []
		);
	}

	/**
	 * A question by anna about the zaak schema.
	 *
	 * @param string            $action The verb asked.
	 * @param ObjectEntity|null $object The object, or none for a schema-level ask.
	 *
	 * @return PermissionAsk
	 */
	private function ask(string $action, ?ObjectEntity $object = null): PermissionAsk {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('zaak');

		return (new PermissionAsk(schema: $schema, action: $action))
			->askedBy(userId: 'anna', objectOwner: null)
			->about(object: $object, register: null);
	}

	/**
	 * A second factor is only asked for a read and never looks up the gate otherwise.
	 *
	 * @return void
	 */
	public function testASecondFactorIsOnlyAskedForAReadAndNeverLooksUpTheGateOtherwise(): void {
		$this->container->expects($this->never())->method('get');

		$this->assertNull($this->gates()->secondFactorRefusal(ask: $this->ask(action: 'update')));
		$this->assertSame(0, $this->callerLookups);
	}

	/**
	 * A container without the second factor gate refuses nothing.
	 *
	 * @return void
	 */
	public function testAContainerWithoutTheSecondFactorGateRefusesNothing(): void {
		$this->container->expects($this->once())->method('get')->willThrowException(new RuntimeException('no gate'));

		$this->assertNull($this->gates()->secondFactorRefusal(ask: $this->ask(action: 'read')));
	}

	/**
	 * A container returning something else refuses nothing.
	 *
	 * @return void
	 */
	public function testAContainerReturningSomethingElseRefusesNothing(): void {
		$this->container->expects($this->once())->method('get')->willReturn(new \stdClass());

		$this->assertNull($this->gates()->secondFactorRefusal(ask: $this->ask(action: 'read')));
		$this->assertSame(0, $this->callerLookups);
	}

	/**
	 * Classification and confidentiality are not asked without an object.
	 *
	 * @return void
	 */
	public function testClassificationAndConfidentialityAreNotAskedWithoutAnObject(): void {
		$gates = $this->gates();

		$this->assertFalse($gates->classificationRefuses(ask: $this->ask(action: 'read')));
		$this->assertFalse($gates->confidentialityRefuses(ask: $this->ask(action: 'read')));
		$this->assertSame(0, $this->callerLookups);
	}

	/**
	 * A schema without classification or confidentiality refuses nothing.
	 *
	 * @return void
	 */
	public function testASchemaWithoutClassificationOrConfidentialityRefusesNothing(): void {
		$gates  = $this->gates();
		$object = new ObjectEntity();

		$this->assertFalse($gates->classificationRefuses(ask: $this->ask(action: 'read', object: $object)));
		$this->assertFalse($gates->confidentialityRefuses(ask: $this->ask(action: 'read', object: $object)));
		$this->assertFalse($gates->confidentialityRefuses(ask: $this->ask(action: 'update', object: $object)));
		$this->assertSame(0, $this->callerLookups);
	}
}//end class
