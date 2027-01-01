<?php

/**
 * Unit tests for PropertyRbacCaller: the caller's administrator verdict and the aggregate check it builds.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\PropertyRbacCaller;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\PropertyRbacCaller::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class PropertyRbacCallerTest extends TestCase {

	private PropertyRbacCaller $caller;

	protected function setUp(): void {
		parent::setUp();
		$this->caller = new PropertyRbacCaller(
			userSession: $this->createMock(IUserSession::class),
			groupManager: $this->createMock(IGroupManager::class),
		);
	}

	private function governedSchema(): Schema {
		$schema = new Schema();
		$schema->setProperties(
			[
				'bsn'  => ['type' => 'string', 'authorization' => ['read' => [['group' => 'hr']]]],
				'naam' => ['type' => 'string'],
			]
		);

		return $schema;
	}

	public function testTheAggregateCheckFollowsTheReadRuleItWasGiven(): void {
		$refusing = $this->createMock(PropertyRbacHandlerInterface::class);
		$refusing->expects($this->once())->method('canReadProperty')->willReturn(false);

		$admitting = $this->createMock(PropertyRbacHandlerInterface::class);
		$admitting->expects($this->once())->method('canReadProperty')->willReturn(true);

		$logger = $this->createMock(LoggerInterface::class);

		$this->assertFalse(
			$this->caller->aggregateVisibility(rbac: $refusing, logger: $logger)->maySummariseValues(schema: $this->governedSchema(), property: 'bsn')
		);
		$this->assertTrue(
			$this->caller->aggregateVisibility(rbac: $admitting, logger: $logger)->maySummariseValues(schema: $this->governedSchema(), property: 'bsn')
		);
	}

	public function testAnUngovernedPropertyOrAMetadataFieldNeedsNoReadRule(): void {
		$rbac = $this->createMock(PropertyRbacHandlerInterface::class);
		$rbac->expects($this->never())->method('canReadProperty');

		$check = $this->caller->aggregateVisibility(rbac: $rbac, logger: $this->createMock(LoggerInterface::class));

		$this->assertTrue($check->maySummariseValues(schema: $this->governedSchema(), property: 'naam'));
		$this->assertTrue($check->maySummariseValues(schema: null, property: '@self.created'));
	}

	public function testNobodySignedInIsNoAdministrator(): void {
		$this->assertFalse($this->caller->isAdministrator(user: null));
	}
}
