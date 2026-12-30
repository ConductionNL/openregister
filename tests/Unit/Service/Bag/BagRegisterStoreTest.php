<?php

/**
 * Tests for how the BAG import reads and writes the address register.
 *
 * Pins `BagRegisterStore`: it looks rows up in the bag/nummeraanduiding schema
 * by identificatie, limited to the ids asked for and without RBAC or
 * multitenancy, and it bulk-saves without validation, events or audit and
 * reports the invalid plus failed rows.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Bag
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bag-address-lookup/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Bag;

use OCA\OpenRegister\Contract\BulkSaveOptions;
use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Bag\BagRegisterStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for rowsAmong() and save().
 */
#[CoversClass(BagRegisterStore::class)]
class BagRegisterStoreTest extends TestCase {

	/**
	 * Rows are looked up in the address schema by identificatie, bounded by the ids asked for.
	 *
	 * @return void
	 */
	public function testRowsAreLookedUpByIdentificatieInTheAddressSchema(): void {
		$seen    = [];
		$objects = $this->createStub(originalClassName: ObjectOperationsInterface::class);
		$objects->method('searchObjectsBySlug')->willReturnCallback(
			static function (RegisterSchemaSlugs $target, array $filters, bool $_rbac, bool $_multitenancy) use (&$seen): array {
				$seen = ['target' => $target, 'filters' => $filters, '_rbac' => $_rbac, '_multitenancy' => $_multitenancy];
				return [['identificatie' => '0363200000123456']];
			}
		);

		$rows = (new BagRegisterStore(objects: $objects))->rowsAmong(identificaties: ['0363200000123456', '0363200000654321']);

		$this->assertSame(expected: [['identificatie' => '0363200000123456']], actual: $rows);
		$this->assertInstanceOf(expected: RegisterSchemaSlugs::class, actual: $seen['target']);
		$this->assertSame(expected: 'bag', actual: $seen['target']->register);
		$this->assertSame(expected: 'nummeraanduiding', actual: $seen['target']->schema);
		$this->assertSame(
			expected: ['identificatie' => ['0363200000123456', '0363200000654321'], '_limit' => 2],
			actual: $seen['filters']
		);
		$this->assertFalse(condition: $seen['_rbac']);
		$this->assertFalse(condition: $seen['_multitenancy']);
	}//end testRowsAreLookedUpByIdentificatieInTheAddressSchema()

	/**
	 * A bulk save skips validation, events and audit, and reports invalid plus failed rows.
	 *
	 * @return void
	 */
	public function testSaveReportsInvalidPlusFailedRows(): void {
		$seen    = [];
		$objects = $this->createStub(originalClassName: ObjectOperationsInterface::class);
		$objects->method('saveObjects')->willReturnCallback(
			static function (array $objects, BulkSaveOptions $options, bool $_rbac, bool $_multitenancy) use (&$seen): array {
				$seen = ['objects' => $objects, 'options' => $options, '_rbac' => $_rbac, '_multitenancy' => $_multitenancy];
				return ['statistics' => ['saved' => 7, 'invalid' => 2, 'errors' => 1]];
			}
		);

		$failed = (new BagRegisterStore(objects: $objects))->save(objects: [['identificatie' => 'a'], ['identificatie' => 'b']]);

		$this->assertSame(expected: 3, actual: $failed);
		$this->assertSame(expected: [['identificatie' => 'a'], ['identificatie' => 'b']], actual: $seen['objects']);
		$options = $seen['options'];
		$this->assertInstanceOf(expected: BulkSaveOptions::class, actual: $options);
		$this->assertSame(expected: 'bag', actual: $options->defaults->register);
		$this->assertSame(expected: 'nummeraanduiding', actual: $options->defaults->schema);
		$this->assertFalse(condition: $options->validation);
		$this->assertFalse(condition: $options->events);
		$this->assertFalse(condition: $options->audit);
		$this->assertFalse(condition: $seen['_rbac']);
		$this->assertFalse(condition: $seen['_multitenancy']);
	}//end testSaveReportsInvalidPlusFailedRows()

	/**
	 * A save whose result carries no statistics reports no failed rows.
	 *
	 * @return void
	 */
	public function testSaveWithoutStatisticsReportsNone(): void {
		$objects = $this->createStub(originalClassName: ObjectOperationsInterface::class);
		$objects->method('saveObjects')->willReturn([]);

		$this->assertSame(expected: 0, actual: (new BagRegisterStore(objects: $objects))->save(objects: [['identificatie' => 'a']]));
	}//end testSaveWithoutStatisticsReportsNone()
}//end class
