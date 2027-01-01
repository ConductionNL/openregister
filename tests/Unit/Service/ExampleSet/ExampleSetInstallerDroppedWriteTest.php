<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput;

/**
 * An app config write the store refuses is reported failed and dropped, with the
 * store's reason, and the rest of the install still runs.
 */
final class ExampleSetInstallerDroppedWriteTest extends ExampleSetTestCase {

	public function testAnAppConfigWriteTheStoreRefusesIsReportedFailedAndDropped(): void {
		$this->app(app: 'openregister', fragment: $this->castFile());
		// Stored as an integer, so writing it as text throws in the app config.
		$this->appValues['alpha'] = ['flag' => '7'];
		$this->appTypes['alpha']  = ['flag' => 'int'];
		$this->app(app: 'alpha', fragment: ['appConfig' => [['key' => 'flag', 'value' => 'on']]]);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertSame('failed', ($report['appConfig']['alpha/flag'] ?? null), (string) json_encode($report));
		$dropped = array_values(array_filter($report['dropped'], static fn (string $line): bool => str_contains($line, 'app config "flag"')));
		$this->assertCount(1, $dropped, (string) json_encode($report));
		$this->assertStringEndsWith(': app config "flag": the key flag is typed int', $dropped[0]);
		$this->assertSame('7', $this->appValues['alpha']['flag'], 'The refused write left the stored value alone.');
		$this->assertTrue($this->accounts->userExists(uid: 'sanne.devries'), 'The rest of the set was still installed.');
	}//end testAnAppConfigWriteTheStoreRefusesIsReportedFailedAndDropped()
}//end class
