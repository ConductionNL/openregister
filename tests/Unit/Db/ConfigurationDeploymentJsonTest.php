<?php

/**
 * Direct test of a configuration deployment's serialised form.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ConfigurationDeployment;
use PHPUnit\Framework\TestCase;

/**
 * Pins ConfigurationDeployment::isRollback(), readChanges() and jsonSerialize().
 */
class ConfigurationDeploymentJsonTest extends TestCase {

	/**
	 * A plain deployment: no restores, not a rollback, no changes, count 0.
	 *
	 * @return void
	 */
	public function testAPlainDeployment(): void {
		$deployment = new ConfigurationDeployment();
		$json = $deployment->jsonSerialize();

		$this->assertFalse($deployment->isRollback());
		$this->assertSame([], $deployment->readChanges());
		$this->assertNull($json['restores']);
		$this->assertFalse($json['isRollback']);
		$this->assertSame([], $json['changes']);
		$this->assertSame(0, $json['changeCount']);
		$this->assertArrayNotHasKey('restoresUuid', $json);
	}//end testAPlainDeployment()

	/**
	 * A rollback names the deployment it restores, as `restores`, followed by `isRollback`.
	 *
	 * @return void
	 */
	public function testARollback(): void {
		$deployment = new ConfigurationDeployment();
		$deployment->setRestoresUuid('dep-1');
		$deployment->setChanges([['op' => 'replace', 'path' => '/schemas/zaak']]);
		$deployment->setChangeCount(1);
		$json = $deployment->jsonSerialize();

		$this->assertTrue($deployment->isRollback());
		$this->assertSame('dep-1', $json['restores']);
		$this->assertTrue($json['isRollback']);
		$this->assertSame([['op' => 'replace', 'path' => '/schemas/zaak']], $json['changes']);
		$this->assertSame(1, $json['changeCount']);

		$keys = array_keys($json);
		$this->assertSame(array_search('restores', $keys, true) + 1, array_search('isRollback', $keys, true));
	}//end testARollback()
}//end class
