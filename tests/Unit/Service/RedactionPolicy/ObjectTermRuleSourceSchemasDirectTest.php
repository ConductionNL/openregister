<?php

/**
 * Direct tests of ObjectTermRuleSource::detectionPatternObjects and ::redactionProfileObjects.
 *
 * Both were reached only through PolicyIndexCache; these call them on the source
 * itself: each reads its own schema of the redaction-policy register, page by page.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\RedactionPolicy\ObjectTermRuleSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The pattern and profile readers of ObjectTermRuleSource, called directly.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class ObjectTermRuleSourceSchemasDirectTest extends TestCase {

	/**
	 * Each reader and the schema it reads.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function readers(): array {
		return [
			'detection patterns' => ['detectionPatternObjects', 'detectionPattern'],
			'redaction profiles' => ['redactionProfileObjects', 'redactionProfile'],
		];
	}//end readers()

	/**
	 * A full page of 500 is followed by the next page at offset 500; a short page ends
	 * the read; rows that are neither an array nor an object entity are dropped.
	 *
	 * @param string $method The reader.
	 * @param string $schema The schema it must read.
	 *
	 * @return void
	 */
	#[DataProvider('readers')]
	public function testItReadsItsOwnSchemaPageByPage(string $method, string $schema): void {
		$fullPage = array_fill(0, 500, ['slug' => 'row']);
		$asked    = [];
		$objects  = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->exactly(2))->method('findAll')
			->willReturnCallback(static function (array $config) use (&$asked, $fullPage): array {
				$asked[] = $config;
				if ($config['offset'] === 0) {
					return $fullPage;
				}

				return [['slug' => 'last'], 'not a row', 42];
			});

		$rows = (new ObjectTermRuleSource($objects))->$method();

		$this->assertCount(501, $rows);
		$this->assertSame(['slug' => 'last'], $rows[500]);
		$this->assertSame(
			[
				['filters' => ['register' => 'redaction-policy', 'schema' => $schema], 'limit' => 500, 'offset' => 0],
				['filters' => ['register' => 'redaction-policy', 'schema' => $schema], 'limit' => 500, 'offset' => 500],
			],
			$asked
		);
	}//end testItReadsItsOwnSchemaPageByPage()

	/**
	 * An empty schema is one read and nothing returned.
	 *
	 * @param string $method The reader.
	 *
	 * @return void
	 */
	#[DataProvider('readers')]
	public function testAnEmptySchemaIsOneReadAndNothing(string $method, string $schema): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('findAll')->willReturn([]);

		$this->assertSame([], (new ObjectTermRuleSource($objects))->$method());
	}//end testAnEmptySchemaIsOneReadAndNothing()
}//end class
