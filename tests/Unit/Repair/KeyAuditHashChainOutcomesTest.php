<?php

/**
 * KeyAuditHashChain when the chain cannot be keyed yet, and when the unkeyed chain is broken.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/audit-hash-chain/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\KeyAuditHashChain;
use OCA\OpenRegister\Service\AuditRechainInterface;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A refused start says how to retry and stores nothing; a broken unkeyed chain is a warning with its verdict kept.
 */
class KeyAuditHashChainOutcomesTest extends TestCase {
	public function testAChainThatCannotBeKeyedYetSaysHowToRetryAndStoresNothing(): void {
		$hashes = $this->createMock(AuditRechainInterface::class);
		$hashes->method('startKeyedChain')->willThrowException(new RuntimeException('The audit table is locked.'));
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->never())->method('setValueString');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')
			->with('The audit table is locked. Re-run `occ maintenance:repair` to key the audit chain.');
		$output->expects($this->never())->method('info');

		(new KeyAuditHashChain($hashes, $config))->run($output);
	}

	public function testABrokenUnkeyedChainIsAWarningAndItsVerdictIsKept(): void {
		$verdict = ['valid' => false, 'brokenAt' => 41, 'entriesVerified' => 40];
		$hashes = $this->createMock(AuditRechainInterface::class);
		$hashes->method('startKeyedChain')->willReturn(['started' => true, 'keyedFrom' => 120, 'unkeyedChain' => $verdict]);
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->once())->method('setValueString')
			->with('openregister', KeyAuditHashChain::VERDICT_KEY, json_encode(['keyedFrom' => 120, 'verdict' => $verdict]));
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with(
			'The unkeyed audit chain is broken at row 41; the verdict is kept under audit_chain_unkeyed_verdict. Rows from 120 on are keyed.'
		);
		$output->expects($this->never())->method('info');

		(new KeyAuditHashChain($hashes, $config))->run($output);
	}

	/**
	 * A chain keyed by an earlier run is left alone: nothing stored, the row it was keyed from named.
	 *
	 * @return void
	 */
	public function testAChainAlreadyKeyedIsLeftAlone(): void {
		$hashes = $this->createMock(AuditRechainInterface::class);
		$hashes->method('startKeyedChain')->willReturn(['started' => false, 'keyedFrom' => 77]);
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->never())->method('setValueString');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Audit hash chain already keyed from row 77; nothing to do.');
		$output->expects($this->never())->method('warning');

		(new KeyAuditHashChain($hashes, $config))->run($output);
	}

	/**
	 * An intact unkeyed chain is verified, its verdict kept, and the count of verified rows reported.
	 *
	 * @return void
	 */
	public function testAnIntactUnkeyedChainIsVerifiedAndKeyed(): void {
		$verdict = ['valid' => true, 'brokenAt' => null, 'entriesVerified' => 119];
		$hashes = $this->createMock(AuditRechainInterface::class);
		$hashes->method('startKeyedChain')->willReturn(['started' => true, 'keyedFrom' => 120, 'unkeyedChain' => $verdict]);
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->once())->method('setValueString')
			->with('openregister', KeyAuditHashChain::VERDICT_KEY, json_encode(['keyedFrom' => 120, 'verdict' => $verdict]));
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Verified 119 unkeyed audit row(s); rows from 120 on are chained with the key.');
		$output->expects($this->never())->method('warning');

		(new KeyAuditHashChain($hashes, $config))->run($output);
	}
}
