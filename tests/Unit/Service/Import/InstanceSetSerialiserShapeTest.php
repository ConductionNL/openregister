<?php

/**
 * InstanceSetSerialiser: exports whose components or objects are of the wrong shape.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\FieldEnvelopeOpenerInterface;
use OCA\OpenRegister\Service\Configuration\ExportHandler;
use OCA\OpenRegister\Service\Import\InstanceAppConfigReader;
use OCA\OpenRegister\Service\Import\InstanceSetObjectReaders;
use OCA\OpenRegister\Service\Import\InstanceSetSerialiser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The private stages are driven directly with a real secret filter.
 */
#[CoversClass(\OCA\OpenRegister\Service\Import\InstanceSetSerialiser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\InstanceSecretFilter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\InstanceSetObjectReaders::class)]
class InstanceSetSerialiserShapeTest extends TestCase {

	/**
	 * The serialiser over a field opener that knows envelopes start with "env:".
	 *
	 * @return InstanceSetSerialiser The serialiser.
	 */
	private function serialiser(): InstanceSetSerialiser {
		$fields = $this->createMock(FieldEnvelopeOpenerInterface::class);
		$fields->method('isEnvelope')->willReturnCallback(static fn (mixed $value): bool => is_string($value) && str_starts_with($value, 'env:'));

		return new InstanceSetSerialiser(
			$this->createMock(RegisterMapperInterface::class),
			$this->createMock(ExportHandler::class),
			$this->createMock(InstanceAppConfigReader::class),
			new InstanceSetObjectReaders(fields: $fields)
		);
	}//end serialiser()

	/**
	 * Call a private stage.
	 *
	 * @param string            $method    The stage.
	 * @param array<int, mixed> $arguments Its arguments.
	 *
	 * @return mixed The result.
	 */
	private function call(string $method, array $arguments): mixed {
		return (new ReflectionMethod(InstanceSetSerialiser::class, $method))->invokeArgs($this->serialiser(), $arguments);
	}//end call()

	/**
	 * Object rows that are no objects are passed over; envelopes in the rest are omitted and named.
	 *
	 * @return void
	 */
	public function testNonObjectRowsArePassedOver(): void {
		[$export, $omitted] = $this->call(
			'withFieldValues',
			[['components' => ['objects' => ['not a row', ['@self' => ['schema' => 'person'], 'bsn' => 'env:abc', 'name' => 'Anna']]]], 'omitted']
		);

		$this->assertSame(['not a row', ['@self' => ['schema' => 'person'], 'name' => 'Anna']], $export['components']['objects']);
		$this->assertSame([['schema' => 'person', 'property' => 'bsn']], $omitted);
	}//end testNonObjectRowsArePassedOver()

	/**
	 * Every left-out field row is named by its register, first, and keeps its schema and property.
	 *
	 * @return void
	 */
	public function testLeftOutRowsAreNamedByTheirRegister(): void {
		$rows = $this->call(
			'inRegister',
			['zaken', [['schema' => 'person', 'property' => 'bsn'], ['schema' => 'case', 'property' => 'note']]]
		);

		$this->assertSame(
			[
				['register' => 'zaken', 'schema' => 'person', 'property' => 'bsn'],
				['register' => 'zaken', 'schema' => 'case', 'property' => 'note'],
			],
			$rows
		);
		$this->assertSame([], $this->call('inRegister', ['zaken', []]));
	}//end testLeftOutRowsAreNamedByTheirRegister()

	/**
	 * Components that are no list are dropped by the secret filter's pass, the rest is kept.
	 *
	 * @return void
	 */
	public function testComponentsThatAreNoListAreNotCarried(): void {
		[$clean, $excluded] = $this->call('withoutSecrets', [['openapi' => '3.0.0', 'components' => 'broken'], 'zaken']);

		$this->assertSame(['openapi' => '3.0.0'], $clean);
		$this->assertSame([], $excluded);
	}//end testComponentsThatAreNoListAreNotCarried()

	/**
	 * Objects that are no list count as none.
	 *
	 * @return void
	 */
	public function testObjectsThatAreNoListCountAsNone(): void {
		$this->assertSame(0, $this->call('objectCount', [['components' => ['objects' => 'none']]]));
	}//end testObjectsThatAreNoListCountAsNone()
}//end class
