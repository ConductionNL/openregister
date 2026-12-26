<?php

/**
 * ObjectVectorizationStrategy: which field of an object is taken as its title.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Vectorization\Strategies
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Vectorization\Strategies;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed mock fixtures; the declaration IS the description.

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\SettingsServiceInterface;
use OCA\OpenRegister\Service\Vectorization\Strategies\ObjectVectorizationStrategy;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;

/**
 * @covers \OCA\OpenRegister\Service\Vectorization\Strategies\ObjectVectorizationStrategy
 */
class ObjectVectorizationStrategyTitleFieldTest extends TestCase {

	private function firstString(array $data): ?string {
		$strategy = new ObjectVectorizationStrategy(
			$this->createMock(ObjectOperationsInterface::class),
			$this->createMock(SettingsServiceInterface::class),
			new NullLogger()
		);
		$method = new ReflectionMethod($strategy, 'extractFirstStringField');

		return $method->invoke($strategy, $data);
	}

	public function testSkipsMetadataAndKnownNonTitleFieldsCaseInsensitively(): void {
		$data = [
			'_internal'   => 'hidden',
			'@self'       => 'hidden',
			'id'          => 'skip-id',
			'UUID'        => 'skip-uuid',
			'Description' => 'skip-description',
			'content'     => 'skip-content',
			'name'        => 'Zaak 12',
		];

		$this->assertSame('Zaak 12', $this->firstString($data));
	}

	public function testTakesTheFirstShortStringAndNotNumbersOrLongTexts(): void {
		$data = [
			'count' => 5,
			'empty' => '',
			'long'  => str_repeat('a', 100),
			'first' => 'Eerste',
			'next'  => 'Tweede',
		];

		$this->assertSame('Eerste', $this->firstString($data));
	}

	public function testAnswersNullWhenNothingQualifies(): void {
		$this->assertNull($this->firstString(['id' => 'x', 'text' => 'y', 'n' => 3]));
	}
}
