<?php

/**
 * UsedAccessLink: the parts of an access link that its use is recorded under, built by the link itself.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 *
 * @spec openspec/specs/public-access-links/spec.md#requirement-a-revoked-or-expired-link-answers-404-and-every-use-is-recorded-req-abl-003
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use DateTime;
use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Kernel\Contracts\AccessLinkInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\HeldAccessLink;
use OCA\OpenRegister\Kernel\Contracts\Core\UsedAccessLink;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A link's recorded view carries its own uuid, actor, declared capabilities and subject.
 *
 * @spec openspec/specs/public-access-links/spec.md#requirement-a-revoked-or-expired-link-answers-404-and-every-use-is-recorded-req-abl-003
 */
#[CoversClass(UsedAccessLink::class)]
#[CoversClass(HeldAccessLink::class)]
#[CoversClass(AccessLink::class)]
class UsedAccessLinkTest extends TestCase {

	/**
	 * A labelled object link with two capabilities.
	 *
	 * @param string|null $label The link's label.
	 *
	 * @return AccessLink
	 */
	private function link(?string $label): AccessLink {
		$link = new AccessLink();
		$link->setUuid('link-uuid');
		$link->setSubjectType(AccessLink::SUBJECT_OBJECT);
		$link->setSubjectId('object-uuid');
		$link->setCapabilities('read,upload');
		$link->setLabel($label);
		$link->setExpiresAt(new DateTime('+1 day'));

		return $link;
	}//end link()

	/**
	 * The view copies the link's uuid, actor, capabilities and subject.
	 *
	 * @return void
	 */
	public function testTheViewCarriesTheLinksActorCapabilitiesAndSubject(): void {
		$used = $this->link(label: 'Advice request')->usedAs();

		$this->assertSame('link-uuid', $used->uuid);
		$this->assertSame('link:link-uuid', $used->principalId);
		$this->assertSame('Advice request', $used->principalName);
		$this->assertSame(['read', 'upload'], $used->capabilities);
		$this->assertSame('object', $used->subjectType);
		$this->assertSame('object-uuid', $used->subjectId);
	}//end testTheViewCarriesTheLinksActorCapabilitiesAndSubject()

	/**
	 * A link without a label is named by its principal id.
	 *
	 * @return void
	 */
	public function testAnUnlabelledLinkIsNamedByItsPrincipalId(): void {
		$this->assertSame('link:link-uuid', $this->link(label: null)->usedAs()->principalName);
	}//end testAnUnlabelledLinkIsNamedByItsPrincipalId()

	/**
	 * The capability list sits on the Kernel contract, so the entity and outside callers read one list.
	 *
	 * @return void
	 */
	public function testTheCapabilityListIsTheKernelContractsList(): void {
		$this->assertSame(['read', 'comment', 'upload', 'edit'], AccessLinkInterface::CAPABILITIES);
		$this->assertSame(AccessLinkInterface::CAPABILITIES, AccessLink::CAPABILITIES);
	}//end testTheCapabilityListIsTheKernelContractsList()

	/**
	 * A held link keeps exactly what it was given.
	 *
	 * @return void
	 */
	public function testAHeldLinkKeepsItsValues(): void {
		$held = new HeldAccessLink(id: 3, uuid: 'u', url: 'https://nc.example/l', revoked: true);

		$this->assertSame([3, 'u', 'https://nc.example/l', true], [$held->id, $held->uuid, $held->url, $held->revoked]);
	}//end testAHeldLinkKeepsItsValues()
}//end class
