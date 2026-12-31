<?php

/**
 * Unit tests for OAuth2CredentialObjects: the credential-broker register and schema it reads and writes.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Credential\OAuth2CredentialObjects;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Thin reads and writes of a credential object, always in the broker's own register and schema and without RBAC.
 */
final class OAuth2CredentialObjectsTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface $objects;

	/**
	 * The class under test.
	 *
	 * @var OAuth2CredentialObjects
	 */
	private OAuth2CredentialObjects $credentials;

	/**
	 * Build over a mocked object service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects     = $this->createMock(ObjectOperationsInterface::class);
		$this->credentials = new OAuth2CredentialObjects(objectService: $this->objects);
	}//end setUp()

	/**
	 * A find reads the broker register and schema, unrendered, with RBAC and tenancy off.
	 *
	 * @return void
	 */
	public function testFindReadsTheBrokerSchemaWithoutRbac(): void {
		$entity = new ObjectEntity();
		$this->objects->expects($this->once())->method('find')->with(
			$this->identicalTo('cred-1'),
			$this->callback(
				static fn (ObjectFindOptions $options): bool => $options->register === CredentialBrokerStoreInterface::REGISTER
					&& $options->schema === CredentialBrokerStoreInterface::SCHEMA
					&& $options->render === false
			),
			$this->isFalse(),
			$this->isFalse()
		)->willReturn($entity);

		$this->assertSame($entity, $this->credentials->find(credentialId: 'cred-1'));
	}//end testFindReadsTheBrokerSchemaWithoutRbac()

	/**
	 * Anything that is not an object entity reads as no credential.
	 *
	 * @return void
	 */
	public function testFindAnswersNullWhenNothingIsFound(): void {
		$this->objects->method('find')->willReturn(null);

		$this->assertNull($this->credentials->find(credentialId: 'missing'));
	}//end testFindAnswersNullWhenNothingIsFound()

	/**
	 * A save targets the broker register and schema under the credential's uuid.
	 *
	 * @return void
	 */
	public function testSaveTargetsTheCredentialByUuid(): void {
		$document = ['name' => 'Acme'];
		$this->objects->expects($this->once())->method('saveObject')->with(
			$this->identicalTo($document),
			$this->callback(
				static fn (ObjectSaveOptions $options): bool => $options->uuid === 'cred-2'
					&& $options->target->register === CredentialBrokerStoreInterface::REGISTER
					&& $options->target->schema === CredentialBrokerStoreInterface::SCHEMA
			),
			$this->isFalse(),
			$this->isFalse()
		);

		$this->credentials->save(credentialId: 'cred-2', object: $document);
	}//end testSaveTargetsTheCredentialByUuid()

	/**
	 * A delete names the credential's uuid in the broker register and schema.
	 *
	 * @return void
	 */
	public function testDeleteTargetsTheCredentialByUuid(): void {
		$this->objects->expects($this->once())->method('deleteObject')->with(
			$this->callback(
				static fn (ObjectDeletion $deletion): bool => $deletion->uuid === 'cred-3'
					&& $deletion->target->register === CredentialBrokerStoreInterface::REGISTER
					&& $deletion->target->schema === CredentialBrokerStoreInterface::SCHEMA
			),
			$this->isFalse(),
			$this->isFalse()
		);

		$this->credentials->delete(credentialId: 'cred-3');
	}//end testDeleteTargetsTheCredentialByUuid()
}//end class
