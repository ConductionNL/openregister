<?php

/**
 * Credential metadata filter, consumer lookup by issuer and the OAuth2 credential store write, called directly.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Consumer;
use OCA\OpenRegister\Db\ConsumerMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Consumer\ConsumerMapperSource;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialMinting;
use OCA\OpenRegister\Service\Credential\OAuth2CredentialObjects;
use PHPUnit\Framework\TestCase;

/**
 * CredentialMinting::connectionMetadata, ConsumerMapperSource::findByIssuer and OAuth2CredentialObjects::save.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
class CredentialAndConsumerReadersDirectTest extends TestCase {
	public function testConnectionMetadataKeepsOnlyTheAllowedKeys(): void {
		$accepted = CredentialMinting::connectionMetadata([
			'kind'         => 'oauth2',
			'status'       => 'connected',
			'scopes'       => ['read'],
			'expiresAt'    => null,
			'vaultMount'   => 'secret',
			'accessToken'  => 'leak-me',
			'refreshToken' => 'leak-me-too',
			'password'     => 'nope',
		]);

		$this->assertSame(['kind' => 'oauth2', 'status' => 'connected', 'scopes' => ['read'], 'expiresAt' => null, 'vaultMount' => 'secret'], $accepted);
	}

	public function testConnectionMetadataNormalisesTheInstanceHostToAnHttpsOrigin(): void {
		$this->assertSame(['instanceBaseUrl' => 'https://cloud.example.org'], CredentialMinting::connectionMetadata(['instanceBaseUrl' => ' https://Cloud.Example.org ']));
		$this->assertSame([], CredentialMinting::connectionMetadata(['instanceBaseUrl' => '   ']));
		$this->assertSame([], CredentialMinting::connectionMetadata([]));
	}

	public function testConnectionMetadataRefusesAnInstanceHostThatIsNoUrl(): void {
		$this->expectException(InvalidArgumentException::class);

		CredentialMinting::connectionMetadata(['instanceBaseUrl' => 'http://']);
	}

	public function testFindByIssuerResolvesTheFirstConsumerNamedSo(): void {
		$first = new Consumer();
		$first->setUuid('c-1');
		$first->setName('portal');
		$first->setUserId('svc-portal');
		$first->setAuthorizationType('jwt');
		$second = new Consumer();
		$second->setUuid('c-2');
		$mapper = $this->createMock(ConsumerMapperInterface::class);
		$mapper->expects($this->once())->method('findAll')->with(null, null, ['name' => 'portal'])->willReturn([$first, $second]);

		$resolved = (new ConsumerMapperSource($mapper))->findByIssuer('portal');

		$this->assertNotNull($resolved);
		$this->assertSame(['c-1', 'portal', 'svc-portal', 'jwt'], [$resolved->uuid, $resolved->name, $resolved->userId, $resolved->authorizationType]);
	}

	public function testFindByIssuerWithoutAConsumerIsNone(): void {
		$mapper = $this->createMock(ConsumerMapperInterface::class);
		$mapper->method('findAll')->willReturn([]);

		$this->assertNull((new ConsumerMapperSource($mapper))->findByIssuer('nobody'));
	}

	public function testSaveWritesTheCredentialObjectUnderItsIdWithoutRbacOrTenancy(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options, bool $rbac, bool $multitenancy): ObjectEntity {
				$this->assertSame(['kind' => 'oauth2'], $object);
				$this->assertSame('cred-1', $options->uuid);
				$this->assertSame([CredentialBrokerService::REGISTER, CredentialBrokerService::SCHEMA], [$options->target->register, $options->target->schema]);
				$this->assertSame([false, false], [$rbac, $multitenancy]);
				return new ObjectEntity();
			}
		);

		(new OAuth2CredentialObjects($objects))->save('cred-1', ['kind' => 'oauth2']);
	}
}
