<?php

/**
 * Unit tests for FlowEditableFields.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Exception\FlowEditRefused;
use OCA\OpenRegister\Service\Flow\FlowEditableFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowEditableFields::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Exception\FlowEditRefused::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class FlowEditableFieldsTest extends TestCase {

	/**
	 * A fields object whose acting user is the given uid.
	 *
	 * @param string|null $uid The acting user.
	 *
	 * @return FlowEditableFields
	 */
	private function fieldsActingAs(?string $uid): FlowEditableFields {
		return new FlowEditableFields(actingUser: static fn (): ?string => $uid);
	}//end fieldsActingAs()

	/**
	 * Only the keys present are touched, so a partial update keeps the rest.
	 *
	 * @return void
	 */
	public function testPartialUpdateLeavesOmittedFieldsAlone(): void {
		$flow = new Flow();
		$flow->setName('before');
		$flow->setNotes('kept');

		$this->fieldsActingAs('alice')->apply($flow, ['name' => 'after']);

		self::assertSame('after', $flow->getName());
		self::assertSame('kept', $flow->getNotes());
	}//end testPartialUpdateLeavesOmittedFieldsAlone()

	/**
	 * Owner, uuid and organisation are outside the allowlist.
	 *
	 * @return void
	 */
	public function testOwnerUuidAndOrganisationCannotBeReached(): void {
		$flow = new Flow();
		$flow->setOwner('alice');
		$flow->setUuid('u-1');
		$flow->setOrganisation('org-1');

		$this->fieldsActingAs('mallory')->apply($flow, ['owner' => 'mallory', 'uuid' => 'x', 'organisation' => 'evil']);

		self::assertSame('alice', $flow->getOwner());
		self::assertSame('u-1', $flow->getUuid());
		self::assertSame('org-1', $flow->getOrganisation());
	}//end testOwnerUuidAndOrganisationCannotBeReached()

	/**
	 * Null is stored for a string field; other scalars are stringified.
	 *
	 * @return void
	 */
	public function testStringFieldsStoreNullAndStringifyScalars(): void {
		$flow = new Flow();
		$flow->setDescription('old');

		$this->fieldsActingAs('alice')->apply($flow, ['description' => null, 'name' => 42]);

		self::assertNull($flow->getDescription());
		self::assertSame('42', $flow->getName());
	}//end testStringFieldsStoreNullAndStringifyScalars()

	/**
	 * The `$comment` key is carried to `comment`, but an explicit `comment` wins.
	 *
	 * @return void
	 */
	public function testDefinitionFileCommentIsNormalisedAndExplicitCommentWins(): void {
		$flow = new Flow();
		$this->fieldsActingAs('alice')->apply($flow, ['$comment' => 'from file']);
		self::assertSame('from file', $flow->getComment());

		$this->fieldsActingAs('alice')->apply($flow, ['$comment' => 'from file', 'comment' => 'explicit']);
		self::assertSame('explicit', $flow->getComment());
	}//end testDefinitionFileCommentIsNormalisedAndExplicitCommentWins()

	/**
	 * Array fields: null becomes an empty array and a scalar a one-element array.
	 *
	 * @return void
	 */
	public function testArrayFieldsNormaliseNullAndScalars(): void {
		$flow = new Flow();

		$this->fieldsActingAs('alice')->apply($flow, ['nodes' => null, 'edges' => 'e1', 'limits' => ['max' => 3]]);

		self::assertSame([], $flow->getNodes());
		self::assertSame(['e1'], $flow->getEdges());
		self::assertSame(['max' => 3], $flow->getLimits());
	}//end testArrayFieldsNormaliseNullAndScalars()

	/**
	 * Inheritable settings: null is stored (follow the default), retention floors at 1.
	 *
	 * @return void
	 */
	public function testInheritableSettingsKeepNullAndFloorRetention(): void {
		$flow = new Flow();
		$fields = $this->fieldsActingAs('alice');

		$fields->apply($flow, ['retentionDays' => 0, 'auditEnabled' => 1]);
		self::assertSame(1, $flow->getRetentionDays());
		self::assertTrue($flow->getAuditEnabled());

		$fields->apply($flow, ['retentionDays' => null, 'auditEnabled' => null]);
		self::assertNull($flow->getRetentionDays());
		self::assertNull($flow->getAuditEnabled());
	}//end testInheritableSettingsKeepNullAndFloorRetention()

	/**
	 * The owner may lend their credentials to the flow's runs.
	 *
	 * @return void
	 */
	public function testOwnerCanSetCredentialIdentityToOwner(): void {
		$flow = new Flow();
		$flow->setOwner('alice');

		$this->fieldsActingAs('alice')->apply($flow, ['credentialIdentity' => 'owner']);

		self::assertSame(Flow::CREDENTIAL_IDENTITY_OWNER, $flow->effectiveCredentialIdentity());
	}//end testOwnerCanSetCredentialIdentityToOwner()

	/**
	 * Somebody other than the owner is refused, and the flow is unchanged.
	 *
	 * @return void
	 */
	public function testNonOwnerCannotChangeCredentialIdentity(): void {
		$flow = new Flow();
		$flow->setOwner('alice');

		try {
			$this->fieldsActingAs('mallory')->apply($flow, ['credentialIdentity' => 'owner']);
			self::fail('A non-owner changed the credential identity.');
		} catch (FlowEditRefused) {
			self::assertSame(Flow::CREDENTIAL_IDENTITY_RUNNER, $flow->effectiveCredentialIdentity());
		}
	}//end testNonOwnerCannotChangeCredentialIdentity()

	/**
	 * An unknown acting user cannot change it either, even when the flow has no owner.
	 *
	 * @return void
	 */
	public function testNoActingUserCannotChangeCredentialIdentity(): void {
		$flow = new Flow();

		$this->expectException(FlowEditRefused::class);
		$this->fieldsActingAs(null)->apply($flow, ['credentialIdentity' => 'owner']);
	}//end testNoActingUserCannotChangeCredentialIdentity()

	/**
	 * Sending the current value is not a change, so nobody is asked who they are.
	 *
	 * @return void
	 */
	public function testSendingTheCurrentCredentialIdentityNeedsNoOwner(): void {
		$flow = new Flow();
		$asked = false;
		$fields = new FlowEditableFields(actingUser: static function () use (&$asked): ?string {
			$asked = true;
			return null;
		});

		$fields->apply($flow, ['credentialIdentity' => null]);
		$fields->apply($flow, ['credentialIdentity' => 'runner']);

		self::assertFalse($asked);
		self::assertSame(Flow::CREDENTIAL_IDENTITY_RUNNER, $flow->effectiveCredentialIdentity());
	}//end testSendingTheCurrentCredentialIdentityNeedsNoOwner()

	/**
	 * A value that is neither runner nor owner is rejected.
	 *
	 * @return void
	 */
	public function testUnknownCredentialIdentityIsRejected(): void {
		$flow = new Flow();
		$flow->setOwner('alice');

		$this->expectException(InvalidArgumentException::class);
		$this->fieldsActingAs('alice')->apply($flow, ['credentialIdentity' => 'admin']);
	}//end testUnknownCredentialIdentityIsRejected()

	/**
	 * The enabled flag is cast to a bool.
	 *
	 * @return void
	 */
	public function testEnabledIsCastToBool(): void {
		$flow = new Flow();

		$this->fieldsActingAs('alice')->apply($flow, ['enabled' => 1]);

		self::assertTrue($flow->getEnabled());
	}//end testEnabledIsCastToBool()
}//end class
