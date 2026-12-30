<?php

/**
 * OcmShareSender: a cloud id manager that throws, and a share with no target parts.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Federation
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
 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Federation;

use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Service\Federation\OcmShareSender;
use OCA\OpenRegister\Service\Federation\OcmTransport;
use OCP\Federation\ICloudFederationFactory;
use OCP\Federation\ICloudFederationProviderManager;
use OCP\Federation\ICloudFederationShare;
use OCP\Federation\ICloudIdManager;
use OCP\Http\Client\IResponse;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A throwing cloud id manager degrades rather than failing the share.
 */
#[CoversClass(\OCA\OpenRegister\Service\Federation\OcmShareSender::class)]
#[UsesClass(\OCA\OpenRegister\Db\FederatedShare::class)]
#[UsesClass(\OCA\OpenRegister\Service\Federation\ShareCrosses::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
#[UsesClass(\OCA\OpenRegister\Service\Federation\OcmTransport::class)]
final class OcmShareSenderCloudIdFailuresTest extends TestCase {

	private ICloudFederationProviderManager&MockObject $providerManager;

	private ICloudFederationFactory&MockObject $factory;

	private ICloudIdManager&MockObject $cloudIds;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->providerManager = $this->createMock(ICloudFederationProviderManager::class);
		$this->factory         = $this->createMock(ICloudFederationFactory::class);
		$this->cloudIds        = $this->createMock(ICloudIdManager::class);
	}//end setUp()

	/**
	 * The sender under test.
	 *
	 * @return OcmShareSender The sender.
	 */
	private function sender(): OcmShareSender {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturn('https://here.example/');

		return new OcmShareSender(
			transport: new OcmTransport(providerManager: $this->providerManager, factory: $this->factory),
			cloudIdManager: $this->cloudIds,
			urlGenerator: $urls,
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end sender()

	/**
	 * A stored share.
	 *
	 * @param array<string, mixed> $fields The fields to set.
	 *
	 * @return FederatedShare The share.
	 */
	private function share(array $fields): FederatedShare {
		$share = (new FederatedShare())->hydrate(
			object: $fields + [
				'direction' => 'outgoing',
				'shareToken' => 'tok-123',
				'scope' => 'register',
				'permissions' => 'read',
				'sharedWith' => 'bob@there.example',
				'owner' => 'alice',
			]
		);
		$share->setId(7);

		return $share;
	}//end share()

	/**
	 * A validator that throws means the recipient is not a cloud id: nothing is sent.
	 *
	 * @return void
	 */
	public function testAThrowingValidatorMeansNotFederated(): void {
		$this->cloudIds->method('isValidCloudId')->willThrowException(new RuntimeException('broken'));
		$this->factory->expects($this->never())->method('getCloudFederationShare');

		$this->assertSame(OcmShareSender::NOT_FEDERATED, $this->sender()->send($this->share([])));
	}//end testAThrowingValidatorMeansNotFederated()

	/**
	 * A cloud id that cannot be resolved leaves the revocation unsent.
	 *
	 * @return void
	 */
	public function testAnUnresolvableRecipientIsNotNotified(): void {
		$this->cloudIds->method('isValidCloudId')->willReturn(true);
		$this->cloudIds->method('resolveCloudId')->willThrowException(new RuntimeException('unresolvable'));
		$this->factory->expects($this->never())->method('getCloudFederationNotification');
		$this->providerManager->expects($this->never())->method('sendCloudNotification');

		$this->assertFalse($this->sender()->notify($this->share([]), 'revoked'));
	}//end testAnUnresolvableRecipientIsNotNotified()

	/**
	 * Without a local cloud id the owner is named by user id, and a share
	 * naming no register, schema or object is named by its scope.
	 *
	 * @return void
	 */
	public function testTheOwnerFallsBackToTheUserIdAndTheNameToTheScope(): void {
		$this->cloudIds->method('isValidCloudId')->willReturn(true);
		$this->cloudIds->method('getCloudId')->willThrowException(new RuntimeException('no cloud id'));

		$ocmShare = $this->createMock(ICloudFederationShare::class);
		$this->factory->expects($this->once())->method('getCloudFederationShare')
			->with('bob@there.example', 'register', '', '7', 'alice', 'alice', 'alice', 'alice', 'tok-123', 'user', 'openregister')
			->willReturn($ocmShare);
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(201);
		$this->providerManager->expects($this->once())->method('sendCloudShare')->with($ocmShare)->willReturn($response);

		$this->assertSame(OcmShareSender::SENT, $this->sender()->send($this->share([])));
	}//end testTheOwnerFallsBackToTheUserIdAndTheNameToTheScope()
}//end class
