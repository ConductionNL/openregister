<?php

/**
 * Tests for the two collaborator bundles AccessLinkService is built from.
 *
 * AccessLinkLedger carries the link store and the use log, AccessLinkIssuing
 * the secrets and the URL generator. The service must take each collaborator
 * from the bundle it belongs to: these tests fail when a bundle drops or swaps
 * one, or when the service reads the wrong one.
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
 *
 * @spec openspec/specs/public-access-links/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sharing;

use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Db\AccessLinkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AccessLinkUseRecorderInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkIssuing;
use OCA\OpenRegister\Service\Sharing\AccessLinkLedger;
use OCA\OpenRegister\Service\Sharing\AccessLinkSecrets;
use OCA\OpenRegister\Service\Sharing\AccessLinkService;
use OCA\OpenRegister\Service\Sharing\AccessLinkUseLog;
use OCP\IURLGenerator;
use OCP\Security\IHasher;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The ledger and the issuing bundle hand the service the right collaborators.
 */
class AccessLinkLedgerAndIssuingTest extends TestCase
{

	/**
	 * Each bundle keeps exactly the instances it was given, in the right slot.
	 *
	 * @return void
	 */
	public function testBundlesKeepTheirCollaborators(): void
	{
		$mapper  = $this->createMock(AccessLinkMapperInterface::class);
		$useLog  = new AccessLinkUseLog($this->createMock(AccessLinkUseRecorderInterface::class), new NullLogger());
		$secrets = new AccessLinkSecrets($this->createMock(ISecureRandom::class), $this->createMock(IHasher::class));
		$urls    = $this->createMock(IURLGenerator::class);

		$ledger  = new AccessLinkLedger(mapper: $mapper, useLog: $useLog);
		$issuing = new AccessLinkIssuing(secrets: $secrets, urlGenerator: $urls);

		self::assertSame($mapper, $ledger->mapper);
		self::assertSame($useLog, $ledger->useLog);
		self::assertSame($secrets, $issuing->secrets);
		self::assertSame($urls, $issuing->urlGenerator);

	}//end testBundlesKeepTheirCollaborators()

	/**
	 * The service lists a principal's links from the ledger's store and
	 * builds each link's URL with the issuing bundle's URL generator.
	 *
	 * @return void
	 */
	public function testServiceReadsTheStoreAndTheUrlGeneratorFromTheirBundles(): void
	{
		$link = new AccessLink();
		$link->setId(7);
		$link->setAnchor('anchor-7');
		$link->setCreatedBy('alice');

		$mapper = $this->createMock(AccessLinkMapperInterface::class);
		$mapper->expects(self::once())
			->method('findByCreator')
			->with('alice')
			->willReturn([$link]);

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRoute')->willReturnCallback(
			static fn (string $route, array $params): string => '/'.$route.'/'.$params['anchor']
		);
		$urls->method('getAbsoluteURL')->willReturnCallback(
			static fn (string $path): string => 'https://cloud.example'.$path
		);

		$service = new AccessLinkService(
			ledger: new AccessLinkLedger(
				mapper: $mapper,
				useLog: new AccessLinkUseLog($this->createMock(AccessLinkUseRecorderInterface::class), new NullLogger())
			),
			issuing: new AccessLinkIssuing(
				secrets: new AccessLinkSecrets($this->createMock(ISecureRandom::class), $this->createMock(IHasher::class)),
				urlGenerator: $urls
			)
		);

		self::assertSame('https://cloud.example/openregister.accessLink.open/anchor-7', $service->linkUrl('anchor-7'));
		self::assertSame('https://cloud.example/openregister.accessLinkPage.show/anchor-7', $service->pageUrl('anchor-7'));

		$rows = $service->listForUser('alice');
		self::assertCount(1, $rows);
		self::assertSame('https://cloud.example/openregister.accessLink.open/anchor-7', $rows[0]['url']);

	}//end testServiceReadsTheStoreAndTheUrlGeneratorFromTheirBundles()
}//end class
