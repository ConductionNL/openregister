<?php

/**
 * The OpenAnonymiser password a settings save carries is written on its own sensitive key.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Service\Settings\OpenAnonymiserPasswordStore;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Settings\OpenAnonymiserPasswordStore::class)]
final class OpenAnonymiserPasswordStoreTest extends TestCase {

	/**
	 * A save without the key, or with a non-string value, leaves the stored password alone.
	 *
	 * @return void
	 */
	public function testASaveWithoutAStringPasswordWritesNothing(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->never())->method('setValueString');
		$appConfig->expects($this->never())->method('deleteKey');

		$store = new OpenAnonymiserPasswordStore(appConfig: $appConfig);
		$store->store(fileData: []);
		$store->store(fileData: ['openAnonymiserPassword' => 5]);
	}//end testASaveWithoutAStringPasswordWritesNothing()

	/**
	 * An empty password clears the stored one.
	 *
	 * @return void
	 */
	public function testAnEmptyPasswordDeletesTheKey(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->once())->method('deleteKey')->with('openregister', 'openAnonymiserPassword');
		$appConfig->expects($this->never())->method('setValueString');

		(new OpenAnonymiserPasswordStore(appConfig: $appConfig))->store(fileData: ['openAnonymiserPassword' => '']);
	}//end testAnEmptyPasswordDeletesTheKey()

	/**
	 * A password is stored as a sensitive value.
	 *
	 * @return void
	 */
	public function testAPasswordIsStoredSensitive(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->once())->method('setValueString')
			->with('openregister', 'openAnonymiserPassword', 's3cret', false, true)
			->willReturn(true);

		(new OpenAnonymiserPasswordStore(appConfig: $appConfig))->store(fileData: ['openAnonymiserPassword' => 's3cret']);
	}//end testAPasswordIsStoredSensitive()
}//end class
