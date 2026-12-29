<?php

/**
 * The one audit trail tells administrative rows from domain rows by the row's action.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use OCA\OpenRegister\Kernel\Contracts\AuditCategory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which category an action falls in, and which values name a category.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-one-trail-separates-administrative-from-domain-history-req-hsa-011
 */
#[CoversClass(AuditCategory::class)]
final class AuditCategoryTest extends TestCase {

	/**
	 * Schema, register, organisation and settings actions are configuration history.
	 *
	 * @return array<string, array{string}>
	 */
	public static function administrativeActions(): array {
		return [
			'schema edit'          => ['schema.updated'],
			'register create'      => ['register.created'],
			'organisation delete'  => ['organisation.deleted'],
			'settings change'      => ['settings.changed'],
			'the bare prefix'      => ['schema.'],
		];
	}//end administrativeActions()

	/**
	 * Object writes and reads, files, and anything that only looks like a prefix are record history.
	 *
	 * @return array<string, array{string|null}>
	 */
	public static function domainActions(): array {
		return [
			'object create'           => ['create'],
			'object read'             => ['read'],
			'file upload'             => ['file.uploaded'],
			'no dot after the word'   => ['schemaless.update'],
			'prefix not at the start' => ['object.schema.updated'],
			'upper case'              => ['Schema.updated'],
			'empty action'            => [''],
			'no action'               => [null],
		];
	}//end domainActions()

	#[DataProvider('administrativeActions')]
	public function testAConfigurationActionIsAdministrative(string $action): void {
		$this->assertSame('administrative', AuditCategory::forAction($action));
	}//end testAConfigurationActionIsAdministrative()

	#[DataProvider('domainActions')]
	public function testEveryOtherActionIsDomain(?string $action): void {
		$this->assertSame('domain', AuditCategory::forAction($action));
	}//end testEveryOtherActionIsDomain()

	public function testEveryAdministrativePrefixEndsInADot(): void {
		foreach (AuditCategory::ADMINISTRATIVE_PREFIXES as $prefix) {
			$this->assertStringEndsWith('.', $prefix, 'without the dot, "schemaless" would count as a schema action');
			$this->assertSame(AuditCategory::ADMINISTRATIVE, AuditCategory::forAction($prefix.'anything'));
		}
	}//end testEveryAdministrativePrefixEndsInADot()

	public function testOnlyTheTwoCategoryNamesAreCategories(): void {
		$this->assertTrue(AuditCategory::isCategory('domain'));
		$this->assertTrue(AuditCategory::isCategory('administrative'));

		$this->assertFalse(AuditCategory::isCategory('Domain'));
		$this->assertFalse(AuditCategory::isCategory('admin'));
		$this->assertFalse(AuditCategory::isCategory(''));
		$this->assertFalse(AuditCategory::isCategory(null));
		$this->assertFalse(AuditCategory::isCategory(['domain']));
		$this->assertFalse(AuditCategory::isCategory(1));
	}//end testOnlyTheTwoCategoryNamesAreCategories()
}//end class
