<?php

/**
 * Unit tests for StateHiddenProperties: the properties an object's lifecycle state hides.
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
use OCA\OpenRegister\Kernel\Contracts\Core\FieldRulesSourceInterface;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Lifecycle\StateFieldLists;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRules;
use OCA\OpenRegister\Service\PropertyAccessRequest;
use OCA\OpenRegister\Service\PropertyRbacRules;
use OCA\OpenRegister\Service\PropertyWriteCheck;
use OCA\OpenRegister\Service\StateHiddenProperties;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Service\StateHiddenProperties
 */
final class StateHiddenPropertiesTest extends TestCase {

	/** @var array<int, array<string, mixed>> The data each resolve() was asked about. */
	private array $resolvedFor = [];

	/**
	 * The class over a state that hides `notes` and `absent`.
	 *
	 * @param LoggerInterface|null $logger The logger, a mock when null.
	 *
	 * @return StateHiddenProperties The class under test.
	 */
	private function hidden(?LoggerInterface $logger = null): StateHiddenProperties {
		$resolver = $this->createMock(FieldRulesSourceInterface::class);
		$resolver->method('resolve')->willReturnCallback(
			function (Schema $schema, array $data): StateFieldRules {
				$this->resolvedFor[] = $data;
				return new StateFieldRules(fields: new StateFieldLists(hidden: ['absent', 'notes']));
			}
		);

		return new StateHiddenProperties(
			new PropertyRbacRules(
				conditionMatcher: $this->getMockBuilder(ConditionMatcher::class)->disableOriginalConstructor()->getMock(),
				stateFieldRules: $resolver
			),
			$logger ?? $this->createMock(LoggerInterface::class)
		);
	}

	public function testReadingStripsTheHiddenPropertiesTheObjectCarriesAndLogsEach(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug');

		$this->assertSame(['title' => 'a'], $this->hidden($logger)->stripped(new Schema(), ['title' => 'a', 'notes' => 'secret']));
	}

	public function testAWriteNamesOnlyTheHiddenPropertiesItChanges(): void {
		$write = new PropertyWriteCheck(
			schema: new Schema(),
			request: new PropertyAccessRequest(object: ['notes' => 'kept', 'absent' => 'x']),
			incoming: ['notes' => 'kept', 'absent' => 'y', 'title' => 'b']
		);

		$this->assertSame(['absent'], $this->hidden()->hiddenWrites($write));
		$this->assertSame([['notes' => 'kept', 'absent' => 'x']], $this->resolvedFor, 'the state is read off the stored object');
	}

	public function testOnCreateTheStateIsReadOffTheIncomingData(): void {
		$write = new PropertyWriteCheck(
			schema: new Schema(),
			request: new PropertyAccessRequest(object: [], isCreate: true),
			incoming: ['notes' => 'new']
		);

		$this->assertSame(['notes'], $this->hidden()->hiddenWrites($write));
		$this->assertSame([['notes' => 'new']], $this->resolvedFor);
	}
}//end class
