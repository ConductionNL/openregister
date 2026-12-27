<?php

/**
 * A new audit entry stores that a writeOnly value changed, never the value.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\PropertyRbacCaller;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\PropertyRbacRules;
use OCA\OpenRegister\Service\Rbac\WriteOnlyChangeSets;
use OCA\OpenRegister\Service\WriteCause;
use OCA\OpenRegister\Tests\Support\BuildsStateFieldRuleResolver;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * @covers \OCA\OpenRegister\Db\AuditTrailMapper
 * @covers \OCA\OpenRegister\Service\Rbac\WriteOnlyChangeSets
 * @uses \OCA\OpenRegister\Db\AuditTrail
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Db\AuditFlowAttribution
 * @uses \OCA\OpenRegister\Db\AuditTrailPayloadHelper
 * @uses \OCA\OpenRegister\Service\Audit\PurposeAttribution
 * @uses \OCA\OpenRegister\Service\Audit\TokenAttribution
 * @uses \OCA\OpenRegister\Service\WriteCause
 * @uses \OCA\OpenRegister\Service\Audit\OrganisationContextAttribution
 * @uses \OCA\OpenRegister\Service\OrganisationContext
 * @uses \OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationScope
 * @uses \OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices
 * @uses \OCA\OpenRegister\Db\AuditTrail\AuditedChange
 * @uses \OCA\OpenRegister\Service\Audit\AuditRowAttribution
 * @uses \OCA\OpenRegister\Service\Audit\AuditTrailCollaborators
 * @uses \OCA\OpenRegister\Service\Audit\ActingAgentAttribution
 * @uses \OCA\OpenRegister\Service\Audit\ActingAgentContext
 * @uses \OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 * @uses \OCA\OpenRegister\Service\PropertyRbacHandler
 * @uses \OCA\OpenRegister\Service\PropertyRbacCaller
 * @uses \OCA\OpenRegister\Service\PropertyRbacRules
 * @uses \OCA\OpenRegister\Service\PropertyRevealRecorder
 * @uses \OCA\OpenRegister\Service\Rbac\WriteOnlyPathWalker
 * @uses \OCA\OpenRegister\Search\Service\Search\PlaceholderResolver
 * @uses \OCA\OpenRegister\Service\Calculation\CalculationEvaluator
 * @uses \OCA\OpenRegister\Service\Lifecycle\StateFieldRuleResolver
 * @uses \OCA\OpenRegister\Service\Rules\ConditionDialect
 * @uses \OCA\OpenRegister\Service\Rules\NamedConditionEvaluator
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
final class AuditTrailWriteOnlyAtRestTest extends TestCase {
	use BuildsStateFieldRuleResolver;

	/**
	 * The ambient cause stack is shared, so every test starts from empty.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		(new WriteCause())->reset();
	}//end setUp()

	/**
	 * An update of a writeOnly property stores the marker on both sides.
	 *
	 * @return void
	 */
	public function testAnUpdateStoresTheMarkerNotTheValue(): void {
		$trail = $this->mapper()->buildEntry(
			change: new AuditedChange(
				old: $this->object(title: 'A', secret: 'old-secret-value'),
				new: $this->object(title: 'B', secret: 'new-secret-value')
			)
		);

		$changed = (array)$trail->getChanged();
		$this->assertSame(['old' => 'A', 'new' => 'B'], $changed['title']);
		$this->assertSame(['old' => WriteOnlyChangeSets::MARKER, 'new' => WriteOnlyChangeSets::MARKER], $changed['secret']);
		$this->assertStringNotContainsString('secret-value', (string)json_encode($changed));
	}//end testAnUpdateStoresTheMarkerNotTheValue()

	/**
	 * A schema without writeOnly properties stores the change set as before.
	 *
	 * @return void
	 */
	public function testASchemaWithoutWriteOnlyStoresTheValues(): void {
		$trail = $this->mapper(schema: new Schema())->buildEntry(
			change: new AuditedChange(old: $this->object(title: 'A', secret: 'x'), new: $this->object(title: 'B', secret: 'y'))
		);

		$this->assertSame(['old' => 'x', 'new' => 'y'], ((array)$trail->getChanged())['secret']);
	}//end testASchemaWithoutWriteOnlyStoresTheValues()

	/**
	 * The mapper, its container serving the schema reader and the property handler.
	 *
	 * @param Schema|null $schema The object's schema; one with a writeOnly `secret` when null.
	 *
	 * @return AuditTrailMapper
	 */
	private function mapper(?Schema $schema = null): AuditTrailMapper {
		if ($schema === null) {
			$schema = new Schema();
			$schema->setProperties(['title' => ['type' => 'string'], 'secret' => ['type' => 'string', 'writeOnly' => true]]);
		}

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		$userSession  = $this->createMock(IUserSession::class);
		$groupManager = $this->createMock(IGroupManager::class);
		$properties   = new PropertyRbacHandler(
			caller: new PropertyRbacCaller($userSession, $groupManager),
			rules: new PropertyRbacRules($this->createMock(ConditionMatcher::class), self::stateFieldRuleResolver($userSession, $groupManager)),
			logger: new NullLogger()
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($schemas, $properties): object {
				return match ($id) {
					SchemaMapperInterface::class => $schemas,
					PropertyAccessInterface::class => $properties,
					default => throw new \RuntimeException('not registered'),
				};
			}
		);

		return new AuditTrailMapper(
			$this->createMock(IDBConnection::class),
			new AuditTrailMapperServices($container, $this->createMock(LoggerInterface::class), $userSession, $this->createMock(IRequest::class))
		);
	}//end mapper()

	/**
	 * A stored object.
	 *
	 * @param string $title  Its title.
	 * @param string $secret Its writeOnly value.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $title, string $secret): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('u-7');
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject(['title' => $title, 'secret' => $secret]);

		return $object;
	}//end object()
}//end class
