<?php

/**
 * IdentifierMatchAudit: a throwing flush answers no match, and ids that are no numbers are left out.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\IdentifierMatch
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\IdentifierMatch;

use OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchAudit;
use OCA\OpenRegister\Service\IdentifierMatch\IdentifierQuery;
use OCA\OpenRegister\Service\Rbac\IdentifierMatchReveal;
use OCA\OpenRegister\Service\Rbac\RevealCollector;
use OCA\OpenRegister\Service\Rbac\RevealFlusherInterface;
use OCA\OpenRegister\Service\Rbac\RevealScope;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchAudit::class)]
#[UsesClass(\OCA\OpenRegister\Service\IdentifierMatch\IdentifierQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\IdentifierMatchReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\IdentifierMatchCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RevealScope::class)]
class IdentifierMatchAuditFlushTest extends TestCase {

	/**
	 * A flush that throws is a write that failed: logged, and the match is not given.
	 *
	 * @return void
	 */
	public function testAThrowingFlushAnswersNoMatch(): void {
		$collector = $this->createMock(RevealCollector::class);
		$collector->expects($this->once())->method('recordIdentifierMatch')->with(
			$this->isInstanceOf(IdentifierMatchReveal::class),
			$this->equalTo(new RevealScope(schemaId: null, registerId: 5))
		);
		$flusher = $this->createMock(RevealFlusherInterface::class);
		$flusher->method('flush')->willThrowException(new RuntimeException('trail down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('[IdentifierMatchAudit] The match could not be logged; answering no match', ['schema' => 'person']);

		$audit = new IdentifierMatchAudit($collector, $flusher, $this->createMock(IUserSession::class), $logger);

		$this->assertFalse(
			$audit->record(
				new IdentifierQuery(identifier: 'bsn', value: '123456782'),
				['schema' => 'person-schema', 'register' => '5', 'schemaSlug' => 'person'],
				'bsn',
				['u-1']
			)
		);
	}//end testAThrowingFlushAnswersNoMatch()
}//end class
