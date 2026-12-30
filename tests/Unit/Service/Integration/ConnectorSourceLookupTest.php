<?php

/**
 * Unit tests for ConnectorSourceLookup.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Integration\ConnectorSourceLookup;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use stdClass;

/**
 * The source lookup tries each register slug, newest first, and reads past RBAC.
 *
 * @spec openspec/specs/integration-registry/spec.md#requirement-external-strategy-providers-must-route-through-openconnector
 */
final class ConnectorSourceLookupTest extends TestCase {

	/**
	 * The find() calls the object service received, as [id, register, schema, audit, rbac, multitenancy].
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $calls = [];

	/**
	 * A lookup over an object service whose find() answers per register.
	 *
	 * @param array<string, ObjectEntity|\Throwable|null> $answers The answer per register slug.
	 *
	 * @return ConnectorSourceLookup The lookup.
	 */
	private function lookup(array $answers): ConnectorSourceLookup {
		$objects = $this->getMockBuilder(className: ObjectService::class)
			->disableOriginalConstructor()
			->onlyMethods(methods: ['find'])
			->getMock();
		$objects->method('find')->willReturnCallback(
			function ($id, $options, bool $_rbac, bool $_multitenancy) use ($answers): ?ObjectEntity {
				$this->calls[] = [$id, $options->register, $options->schema, $options->audit, $_rbac, $_multitenancy];
				$answer = $answers[$options->register] ?? null;
				if ($answer instanceof \Throwable) {
					throw $answer;
				}

				return $answer;
			}
		);

		return $this->lookupOver(service: $objects);
	}//end lookup()

	/**
	 * A lookup whose container hands back the given service.
	 *
	 * @param mixed $service What the container returns for the object operations.
	 *
	 * @return ConnectorSourceLookup The lookup.
	 */
	private function lookupOver(mixed $service): ConnectorSourceLookup {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($service): mixed {
				if ($id === ObjectOperationsInterface::class) {
					return $service;
				}

				return null;
			}
		);

		return new ConnectorSourceLookup(container: $container);
	}//end lookupOver()

	/**
	 * The integriq register answers first, as a routing read without RBAC, multitenancy or audit.
	 *
	 * @return void
	 */
	public function testTheNewestRegisterAnswersFirst(): void {
		$source = new ObjectEntity();

		$found = $this->lookup(answers: ['integriq' => $source])->find(sourceId: 'wiki');

		$this->assertSame(expected: $source, actual: $found);
		$this->assertSame(expected: [['wiki', 'integriq', 'source', false, false, false]], actual: $this->calls);
	}//end testTheNewestRegisterAnswersFirst()

	/**
	 * A register that does not exist (or holds no such source) falls through to the old slug.
	 *
	 * @return void
	 */
	public function testAMissingRegisterFallsThroughToTheOldSlug(): void {
		$source = new ObjectEntity();

		$found = $this->lookup(answers: ['integriq' => new DoesNotExistException('no register'), 'openconnector' => $source])->find(sourceId: 'wiki');

		$this->assertSame(expected: $source, actual: $found);
		$this->assertSame(expected: ['integriq', 'openconnector'], actual: array_column($this->calls, 1));
	}//end testAMissingRegisterFallsThroughToTheOldSlug()

	/**
	 * No register holding the source answers null.
	 *
	 * @return void
	 */
	public function testNoRegisterHoldingItAnswersNull(): void {
		$found = $this->lookup(answers: ['openconnector' => new DoesNotExistException('no source')])->find(sourceId: 'wiki');

		$this->assertNull(actual: $found);
		$this->assertCount(expectedCount: 2, haystack: $this->calls);
	}//end testNoRegisterHoldingItAnswersNull()

	/**
	 * An empty id is not looked up at all.
	 *
	 * @return void
	 */
	public function testAnEmptyIdIsNotLookedUp(): void {
		$this->assertNull(actual: $this->lookup(answers: [])->find(sourceId: ''));
		$this->assertSame(expected: [], actual: $this->calls);
	}//end testAnEmptyIdIsNotLookedUp()

	/**
	 * A failure other than a missing object is not swallowed.
	 *
	 * @return void
	 */
	public function testAnotherFailurePropagates(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'database down');

		$this->lookup(answers: ['integriq' => new RuntimeException('database down')])->find(sourceId: 'wiki');
	}//end testAnotherFailurePropagates()

	/**
	 * A container that hands back something else than the object operations fails loudly.
	 *
	 * @return void
	 */
	public function testAContainerWithoutTheObjectServiceFails(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'The container did not return an ObjectService.');

		$this->lookupOver(service: new stdClass())->find(sourceId: 'wiki');
	}//end testAContainerWithoutTheObjectServiceFails()
}//end class
