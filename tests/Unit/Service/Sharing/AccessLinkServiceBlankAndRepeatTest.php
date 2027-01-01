<?php

/**
 * AccessLinkService: a blank anchor, a blank caller and a second revocation.
 *
 * A blank anchor resolves to nothing without asking the store; a blank caller
 * owns no link, so it revokes nothing and the store is not asked either; and a
 * link that is already revoked answers true again without being written a
 * second time, so its first revocation time stays the one on record.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sharing;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed mock fixtures; the declaration IS the description.

use DateTime;
use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Db\AccessLinkMapper;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Service\Audit\AccessLinkUseRecorder;
use OCA\OpenRegister\Service\Sharing\AccessLinkSecrets;
use OCA\OpenRegister\Service\Sharing\AccessLinkIssuing;
use OCA\OpenRegister\Service\Sharing\AccessLinkLedger;
use OCA\OpenRegister\Service\Sharing\AccessLinkService;
use OCA\OpenRegister\Service\Sharing\AccessLinkUseLog;
use OCP\IURLGenerator;
use OCP\Security\IHasher;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Sharing\AccessLinkService::class)]
#[UsesClass(\OCA\OpenRegister\Db\AccessLink::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\AccessLinkSecrets::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\AccessLinkUseLog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AccessLinkUseRecorder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\AccessLinkIssuing::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\AccessLinkLedger::class)]
class AccessLinkServiceBlankAndRepeatTest extends TestCase {

	private AccessLinkMapper&MockObject $mapper;
	private AccessLinkService $service;

	protected function setUp(): void {
		parent::setUp();

		$this->mapper = $this->createMock(AccessLinkMapper::class);
		$logger = $this->createMock(LoggerInterface::class);

		$this->service = new AccessLinkService(
			ledger: new AccessLinkLedger(mapper: $this->mapper, useLog: new AccessLinkUseLog(
				recorder: new AccessLinkUseRecorder(auditTrail: $this->createMock(AuditTrailMapper::class)),
				logger: $logger
			)),
			issuing: new AccessLinkIssuing(secrets: new AccessLinkSecrets(
				secureRandom: $this->createMock(ISecureRandom::class),
				hasher: $this->createMock(IHasher::class)
			), urlGenerator: $this->createMock(IURLGenerator::class))
		);
	}

	public function testABlankAnchorResolvesToNothingWithoutAskingTheStore(): void {
		$this->mapper->expects($this->never())->method('findByAnchor');

		$this->assertNull($this->service->resolve("  \t "));
		$this->assertNull($this->service->resolve(''));
	}

	public function testABlankCallerRevokesNothingAndTheStoreIsNotAsked(): void {
		$this->mapper->expects($this->never())->method('findById');
		$this->mapper->expects($this->never())->method('update');

		$this->assertFalse($this->service->revoke(id: 7, userId: '   '));
	}

	public function testARevokedLinkRevokedAgainAnswersTrueAndKeepsItsFirstRevocationTime(): void {
		$firstRevocation = new DateTime('2026-12-01T09:00:00+00:00');
		$link = new AccessLink();
		$link->setCreatedBy('owner');
		$link->setRevokedAt($firstRevocation);

		$this->mapper->method('findById')->with(7)->willReturn($link);
		$this->mapper->expects($this->never())->method('update');

		$this->assertTrue($this->service->revoke(id: 7, userId: ' owner '));
		$this->assertSame($firstRevocation, $link->getRevokedAt());
	}
}
