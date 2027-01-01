<?php

/**
 * Unit tests for ImportRun::identify(): the app id and version an import runs under.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);


namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Service\Configuration\ImportRun;
use PHPUnit\Framework\TestCase;

/**
 * ImportRun takes its app id and version from the caller first, else from the payload.
 */
class ImportRunTest extends TestCase {
	/**
	 * The caller's values win over the payload's.
	 *
	 * @return void
	 */
	public function testTheCallerWins(): void {
		$run = new ImportRun(data: ['appId' => 'payload-app', 'version' => '1.0.0'], configuration: new Configuration());
		$run->identify(appId: 'caller-app', version: '2.0.0');
		$this->assertSame('caller-app', $run->appId);
		$this->assertSame('2.0.0', $run->version);
	}//end testTheCallerWins()

	/**
	 * Without the caller's values the payload's are used, and missing ones stay null.
	 *
	 * @return void
	 */
	public function testThePayloadFillsIn(): void {
		$run = new ImportRun(data: ['appId' => 'payload-app'], configuration: new Configuration());
		$run->identify(appId: null, version: null);
		$this->assertSame('payload-app', $run->appId);
		$this->assertNull($run->version);
	}//end testThePayloadFillsIn()
}//end class
