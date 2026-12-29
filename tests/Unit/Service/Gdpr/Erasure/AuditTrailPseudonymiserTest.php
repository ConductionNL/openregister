<?php

/**
 * Tests for pseudonymising a subject's values in an audit trail
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditDiffStoreInterface;
use OCA\OpenRegister\Service\Audit\AuditResealInterface;
use OCA\OpenRegister\Service\Gdpr\Erasure\AuditTrailAccess;
use OCA\OpenRegister\Service\Gdpr\Erasure\AuditTrailPseudonymiser;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasedValues;
use OCA\OpenRegister\Service\Gdpr\Erasure\PseudonymKey;
use OCA\OpenRegister\Service\Gdpr\Erasure\TrailErasure;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;

/**
 * burger-123's values leave the deletion entry; medewerker-1 stays as the actor; the entry stays in the chain.
 */
class AuditTrailPseudonymiserTest extends TestCase {
	/**
	 * The subject's values are hashed, other values stay, one act entry is written and the chain is re-sealed.
	 *
	 * @return void
	 */
	public function testTheSubjectsValuesAreHashedAndTheChainResealed(): void {
		$diffs = [
			7 => ['naam' => ['old' => 'Burger 123', 'new' => null], 'bsn' => ['old' => '123456782', 'new' => null], 'status' => ['old' => 'open']],
			9 => ['status' => ['old' => 'open', 'new' => 'gesloten']],
		];
		$store = $this->createMock(originalClassName: AuditDiffStoreInterface::class);
		$store->method('diffsOfObject')->willReturn($diffs);
		$store->expects($this->once())->method('rewriteDiff')->with(
			7,
			[
				'naam' => ['old' => $this->key()->pseudonymOf(value: 'Burger 123'), 'new' => null],
				'bsn' => ['old' => $this->key()->pseudonymOf(value: '123456782'), 'new' => null],
				'status' => ['old' => 'open'],
			]
		);
		$act = null;
		$store->expects($this->once())->method('recordAct')->willReturnCallback(
			static function (AuditTrail $entry) use (&$act): AuditTrail {
				$act = $entry;
				return $entry;
			}
		);
		$chain = $this->createMock(originalClassName: AuditResealInterface::class);
		$chain->expects($this->once())->method('resealFrom')->with(7)->willReturn([]);

		$rewritten = $this->pseudonymiser(store: $store, chain: $chain)
			->pseudonymise(erasure: self::erasure(values: ['123456782', 'burger 123']));

		$this->assertSame(expected: [7], actual: $rewritten);
		$this->assertSame(expected: 'gdpr.pseudonymized', actual: $act->getAction());
		$this->assertSame(expected: 'medewerker-1', actual: $act->getUser());
		$this->assertSame(expected: ['pseudonymized' => ['entries' => [7]]], actual: $act->getChanged());
		$this->assertStringNotContainsString(needle: '123456782', haystack: (string) json_encode($act->getChanged()));
	}//end testTheSubjectsValuesAreHashedAndTheChainResealed()

	/**
	 * A trail without the subject's values is left as it is: nothing rewritten, recorded or re-sealed.
	 *
	 * @return void
	 */
	public function testATrailWithoutTheSubjectIsLeftAlone(): void {
		$store = $this->createMock(originalClassName: AuditDiffStoreInterface::class);
		$store->method('diffsOfObject')->willReturn([3 => ['status' => ['old' => 'open']]]);
		$store->expects($this->never())->method('rewriteDiff');
		$store->expects($this->never())->method('recordAct');
		$chain = $this->createMock(originalClassName: AuditResealInterface::class);
		$chain->expects($this->never())->method('resealFrom');

		$purger = $this->pseudonymiser(store: $store, chain: $chain);

		$this->assertSame(expected: [], actual: $purger->pseudonymise(erasure: self::erasure(values: ['burger-123'])));
		$this->assertSame(expected: [], actual: $purger->pseudonymise(erasure: self::erasure(values: ['  '])));
	}//end testATrailWithoutTheSubjectIsLeftAlone()

	/**
	 * Erasing the given values from obj-1's trail, by medewerker-1.
	 *
	 * @param array<int, string> $values The subject's values.
	 *
	 * @return TrailErasure
	 */
	private static function erasure(array $values): TrailErasure {
		return new TrailErasure(objectUuid: 'obj-1', subject: new ErasedValues(values: $values, actorId: 'medewerker-1'));
	}//end erasure()

	/**
	 * A pseudonymiser over the given store and chain, keyed with a test secret.
	 *
	 * @param AuditDiffStoreInterface $store The stored diffs.
	 * @param AuditResealInterface    $chain The hash chain.
	 *
	 * @return AuditTrailPseudonymiser
	 */
	private function pseudonymiser(AuditDiffStoreInterface $store, AuditResealInterface $chain): AuditTrailPseudonymiser {
		return new AuditTrailPseudonymiser(trail: new AuditTrailAccess(store: $store, chain: $chain), key: $this->key());
	}//end pseudonymiser()

	/**
	 * The pseudonym key over an instance whose secret is a fixed test value.
	 *
	 * @return PseudonymKey
	 */
	private function key(): PseudonymKey {
		$config = $this->createStub(originalClassName: IConfig::class);
		$config->method('getSystemValueString')->willReturn('test-instance-secret');

		return new PseudonymKey(config: $config);
	}//end key()
}//end class
