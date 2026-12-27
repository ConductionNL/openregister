<?php

/**
 * Core binds the translation row status contract itself, to the mapper that stores the rows.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ConfigurationMapperBindings;
use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Db\TranslationMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationRowStatusInterface;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Db\DbRegistrar
 */
final class TranslationRowStatusBindingTest extends TestCase {

	/**
	 * The contract resolves to the translation mapper, bound once and by Core.
	 *
	 * @return void
	 */
	public function testCoreBindsTheContractToTheTranslationMapper(): void {
		$this->assertSame(expected: TranslationMapper::class, actual: DbRegistrar::BINDINGS[TranslationRowStatusInterface::class]);
		$this->assertArrayNotHasKey(key: TranslationRowStatusInterface::class, array: ConfigurationMapperBindings::BINDINGS);
		$this->assertTrue(condition: (new \ReflectionClass(TranslationMapper::class))->implementsInterface(TranslationRowStatusInterface::class));
	}//end testCoreBindsTheContractToTheTranslationMapper()
}//end class
