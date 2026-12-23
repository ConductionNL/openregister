<?php

/**
 * SharedDeclarationRow reads one stored row into its holder, its consumers and its title, or nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/organisation-tenancy-scope/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\SharedDeclarationRow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SharedDeclarationRow::class)]
class SharedDeclarationRowTest extends TestCase {

	public function testARowWithConsumersIsParsedWithoutTheHolderOrDuplicates(): void {
		$row = ['id' => '7', 'organisation' => 'org-a', 'title' => 'Zaaktypen', 'shared_with' => json_encode(['org-b', 'org-a', 'org-b', '', 42, 'org-c'])];

		$this->assertSame(
			['id' => 7, 'holder' => 'org-a', 'consumers' => ['org-b', 'org-c'], 'title' => 'Zaaktypen'],
			(new SharedDeclarationRow())->parse($row)
		);
	}

	public function testAMissingOrNonTextTitleIsNull(): void {
		$base = ['id' => 1, 'organisation' => 'org-a', 'shared_with' => '["org-b"]'];

		$this->assertNull((new SharedDeclarationRow())->parse($base)['title']);
		$this->assertNull((new SharedDeclarationRow())->parse($base + ['title' => 12])['title']);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function rowsThatShareWithNobody(): array {
		return [
			'no holder' => [['id' => 1, 'shared_with' => '["org-b"]']],
			'empty holder' => [['id' => 1, 'organisation' => '', 'shared_with' => '["org-b"]']],
			'non-text holder' => [['id' => 1, 'organisation' => 5, 'shared_with' => '["org-b"]']],
			'no shared_with' => [['id' => 1, 'organisation' => 'org-a']],
			'blank shared_with' => [['id' => 1, 'organisation' => 'org-a', 'shared_with' => "  \n"]],
			'malformed json' => [['id' => 1, 'organisation' => 'org-a', 'shared_with' => '[org-b']],
			'json scalar' => [['id' => 1, 'organisation' => 'org-a', 'shared_with' => '"org-b"']],
			'only the holder' => [['id' => 1, 'organisation' => 'org-a', 'shared_with' => '["org-a"]']],
			'already decoded array' => [['id' => 1, 'organisation' => 'org-a', 'shared_with' => ['org-b']]],
		];
	}

	/**
	 * @param array<string, mixed> $row The stored row.
	 */
	#[DataProvider('rowsThatShareWithNobody')]
	public function testARowThatSharesWithNobodyParsesToNull(array $row): void {
		$this->assertNull((new SharedDeclarationRow())->parse($row));
	}
}
