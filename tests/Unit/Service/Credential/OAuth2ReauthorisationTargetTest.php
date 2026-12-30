<?php

/**
 * Direct tests for OAuth2ConnectionWriter::reauthorisationTarget(): which stored credential a re-authorisation
 * may replace, refusing a changed provider or pinned host.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\OAuth2AccountIdentity;
use OCA\OpenRegister\Service\Credential\OAuth2ConnectionWriter;
use OCA\OpenRegister\Service\Credential\OAuth2FlowClaims;
use OCA\OpenRegister\Service\Credential\OAuth2RefreshService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Credential\OAuth2ConnectionWriter::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2CredentialObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2FlowClaims::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
final class OAuth2ReauthorisationTargetTest extends TestCase {

	/**
	 * A flow without a credential id is a new connection: no target, nothing looked up.
	 *
	 * @return void
	 */
	public function testNewConnectionHasNoTarget(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('find');

		$this->assertNull($this->writer($objects)->reauthorisationTarget(new OAuth2FlowClaims(['cid' => '  ', 'p' => 'github']), null));
	}

	/**
	 * The stored credential's data comes back without its @self block when provider and host match.
	 *
	 * @return void
	 */
	public function testMatchingProviderAndHostReturnsTheStoredData(): void {
		$data = $this->writer($this->stored(['provider' => 'github', 'instanceBaseUrl' => 'https://nc.example']))
			->reauthorisationTarget(new OAuth2FlowClaims(['cid' => ' cred-1 ', 'p' => 'github']), 'https://nc.example');

		$this->assertSame('github', $data['provider']);
		$this->assertSame('https://nc.example', $data['instanceBaseUrl']);
		$this->assertArrayNotHasKey('@self', $data);
	}

	/**
	 * A credential without a pinned host accepts any instance.
	 *
	 * @return void
	 */
	public function testUnpinnedCredentialAcceptsAnyHost(): void {
		$data = $this->writer($this->stored(['provider' => 'github', 'instanceBaseUrl' => '  ']))
			->reauthorisationTarget(new OAuth2FlowClaims(['cid' => 'cred-1', 'p' => 'github']), null);

		$this->assertSame('github', $data['provider']);
	}

	/**
	 * A re-authorisation through another provider is refused.
	 *
	 * @return void
	 */
	public function testChangedProviderIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('a re-authorisation may not change a credential\'s provider');

		$this->writer($this->stored(['provider' => 'github']))
			->reauthorisationTarget(new OAuth2FlowClaims(['cid' => 'cred-1', 'p' => 'gitlab']), null);
	}

	/**
	 * A re-authorisation from another host than the pinned one is refused, a trimmed pin included.
	 *
	 * @return void
	 */
	public function testChangedPinnedHostIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('a re-authorisation may not change a credential\'s pinned host');

		$this->writer($this->stored(['provider' => 'github', 'instanceBaseUrl' => ' https://nc.example ']))
			->reauthorisationTarget(new OAuth2FlowClaims(['cid' => 'cred-1', 'p' => 'github']), 'https://other.example');
	}

	/**
	 * A pinned host and no instance URL is refused as well.
	 *
	 * @return void
	 */
	public function testPinnedHostWithoutInstanceIsRefused(): void {
		$this->expectException(RuntimeException::class);

		$this->writer($this->stored(['provider' => 'github', 'instanceBaseUrl' => 'https://nc.example']))
			->reauthorisationTarget(new OAuth2FlowClaims(['cid' => 'cred-1', 'p' => 'github']), null);
	}

	/**
	 * A credential that no longer exists is refused.
	 *
	 * @return void
	 */
	public function testVanishedCredentialIsRefused(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn(null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('the credential being re-authorised no longer exists');

		$this->writer($objects)->reauthorisationTarget(new OAuth2FlowClaims(['cid' => 'cred-1', 'p' => 'github']), null);
	}

	/**
	 * An object service that finds `cred-1` holding the given data.
	 *
	 * @param array<string, mixed> $data The stored credential data.
	 *
	 * @return ObjectOperationsInterface
	 */
	private function stored(array $data): ObjectOperationsInterface {
		$entity = new ObjectEntity();
		$entity->setUuid('cred-1');
		$entity->setObject($data);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('find')
			->with($this->identicalTo('cred-1'))
			->willReturn($entity);

		return $objects;
	}

	/**
	 * The writer over the given object service.
	 *
	 * @param ObjectOperationsInterface $objects The object service.
	 *
	 * @return OAuth2ConnectionWriter
	 */
	private function writer(ObjectOperationsInterface $objects): OAuth2ConnectionWriter {
		return new OAuth2ConnectionWriter(
			$this->createMock(CredentialBrokerService::class),
			$this->createMock(OAuth2RefreshService::class),
			$this->createMock(OAuth2AccountIdentity::class),
			$objects
		);
	}
}
