<?php

/**
 * The source-language back-fill is a contract Core offers, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Db\TranslationSourceLanguageBackfill;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationSourceLanguageBackfillInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * @coversNothing
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class TranslationSourceLanguageBackfillContractTest extends TestCase {

	/**
	 * The back-fill implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheBackfillKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Db\\TranslationSourceLanguageBackfillInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(TranslationSourceLanguageBackfill::class, TranslationSourceLanguageBackfillInterface::class));
		$this->assertTrue(is_subclass_of(TranslationSourceLanguageBackfill::class, $former));
	}//end testTheBackfillKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts and still binds to the back-fill.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheBackfill(): void {
		$contract = new ReflectionClass(TranslationSourceLanguageBackfillInterface::class);
		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());

		$source = (string) file_get_contents((string) (new ReflectionClass(DbRegistrar::class))->getFileName());
		$this->assertStringContainsString('TranslationSourceLanguageBackfillInterface::class => TranslationSourceLanguageBackfill::class', $source);
	}//end testTheContractIsACoreContractBoundToTheBackfill()
}//end class
