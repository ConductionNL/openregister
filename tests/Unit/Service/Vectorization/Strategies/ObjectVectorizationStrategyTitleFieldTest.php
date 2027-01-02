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
use OCA\OpenRegister\Kernel\Contracts\Core\SettingsServiceInterface;
use OCA\OpenRegister\Service\Vectorization\Strategies\ObjectVectorizationStrategy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\Vectorization\Strategies\ObjectVectorizationStrategy::class)]
class ObjectVectorizationStrategyTitleFieldTest extends TestCase {

	/**
	 * The title the strategy takes from some object data.
	 *
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return string|null
	 */
	private function titleOf(array $data): ?string {
		$strategy = new ObjectVectorizationStrategy(
			$this->createMock(ObjectOperationsInterface::class),
			$this->createMock(SettingsServiceInterface::class),
			new NullLogger()
		);
		$method   = new ReflectionMethod($strategy, 'extractFirstStringField');

		return $method->invoke($strategy, $data);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string|null}>
	 */
	public static function titles(): array {
		return [
			'first short string'                  => [['code' => 'A-1', 'name' => 'Second'], 'A-1'],
			'metadata with _ is skipped'          => [['_name' => 'x', 'title' => 'Real'], 'Real'],
			'metadata with @ is skipped'          => [['@self' => 'x', 'title' => 'Real'], 'Real'],
			'id is skipped'                       => [['id' => 'abc', 'title' => 'Real'], 'Real'],
			'uuid is skipped'                     => [['uuid' => 'abc', 'title' => 'Real'], 'Real'],
			'description is skipped'              => [['description' => 'long text', 'title' => 'Real'], 'Real'],
			'Dutch description is skipped'        => [['beschrijving' => 'tekst', 'title' => 'Real'], 'Real'],
			'capitalised Dutch description'       => [['Beschrijving' => 'tekst', 'title' => 'Real'], 'Real'],
			'content is skipped'                  => [['content' => 'body', 'title' => 'Real'], 'Real'],
			'text is skipped'                     => [['TEXT' => 'body', 'title' => 'Real'], 'Real'],
			'an empty string is skipped'          => [['name' => '', 'title' => 'Real'], 'Real'],
			'a long string is skipped'            => [['name' => str_repeat('a', 100), 'title' => 'Real'], 'Real'],
			'a 99 character string is taken'      => [['name' => str_repeat('a', 99)], str_repeat('a', 99)],
			'a number is skipped'                 => [['count' => 5, 'title' => 'Real'], 'Real'],
			'nothing usable'                      => [['id' => 'abc', 'count' => 5], null],
		];
	}

	#[DataProvider('titles')]
	public function testTheFirstUsableStringIsTheTitle(array $data, ?string $expected): void {
		self::assertSame($expected, $this->titleOf($data));
	}
}
