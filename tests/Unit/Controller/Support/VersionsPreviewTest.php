<?php

/**
 * Unit test for VersionsPreview.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\DraftTarget;
use OCA\OpenRegister\Controller\Support\VersionsControllerServices;
use OCA\OpenRegister\Controller\Support\VersionsPreview;
use OCA\OpenRegister\Controller\Support\VersionsTarget;
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\DraftPromoter;
use OCA\OpenRegister\Service\Object\DraftService;
use OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface;
use OCA\OpenRegister\Service\Sharing\LinkMintRequest;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Mints a preview link for a draft and fills the schema's preview URL with it.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\VersionsPreview::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\DraftTarget::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\VersionsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\VersionsTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\DraftVersion::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class VersionsPreviewTest extends TestCase {
	/**
	 * @var AccessLinkServiceInterface&MockObject The links double.
	 */
	private AccessLinkServiceInterface&MockObject $links;

	/**
	 * @var array<int, LinkMintRequest> The mint requests the link service was given.
	 */
	private array $minted = [];

	protected function setUp(): void {
		$this->links = $this->createMock(AccessLinkServiceInterface::class);
	}

	private function preview(string $expiresAt = ''): VersionsPreview {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->with('expiresAt', '')->willReturn($expiresAt);

		return new VersionsPreview(
			new VersionsControllerServices($this->createMock(DraftService::class), $this->createMock(DraftPromoter::class), $this->links),
			$request
		);
	}

	private function found(?string $previewUrl): DraftTarget {
		$draft = new DraftVersion();
		$draft->setUuid('draft-uuid');
		$draft->setDraftKey('v 2');
		$object = new ObjectEntity();
		$object->setUuid('object-uuid');
		$schema = new Schema();
		if ($previewUrl !== null) {
			$schema->setConfiguration(['previewUrl' => $previewUrl]);
		}

		return new DraftTarget($draft, new VersionsTarget($object, $schema, 'alice'));
	}

	private function mints(array $link): void {
		$this->links->method('mint')->willReturnCallback(
			function (LinkMintRequest $request) use ($link): array {
				$this->minted[] = $request;
				return $link;
			}
		);
	}

	public function testAReadOnlyDraftLinkIsMintedForTheCaller(): void {
		$this->mints(['anchor' => 'tok']);

		$answer = $this->preview('2027-01-01T00:00:00+00:00')->preview($this->found(null));

		$this->assertSame(201, $answer->getStatus());
		$request = $this->minted[0];
		$this->assertSame('alice', $request->minter);
		$this->assertSame('object-draft', $request->subjectType);
		$this->assertSame('draft-uuid', $request->subjectId);
		$this->assertSame(['read'], $request->terms->capabilities);
		$this->assertSame('2027-01-01T00:00:00+00:00', $request->terms->expiresAt);
		$this->assertSame('Preview v 2', $request->terms->label);
	}

	public function testWithoutAnExpiryTheLinkLapsesInADay(): void {
		$this->mints(['anchor' => 'tok']);

		$this->preview('  ')->preview($this->found(null));

		$expires = DateTime::createFromFormat(DateTime::ATOM, (string)$this->minted[0]->terms->expiresAt);
		$this->assertNotFalse($expires);
		$this->assertEqualsWithDelta((new DateTime('+24 hours'))->getTimestamp(), $expires->getTimestamp(), 60);
	}

	public function testASchemaWithoutAPreviewUrlAnswersNone(): void {
		$this->mints(['anchor' => 'tok', 'id' => 5]);

		$answer = $this->preview()->preview($this->found(null));

		$this->assertSame(['anchor' => 'tok', 'id' => 5, 'previewUrl' => null], $answer->getData());
	}

	public function testThePreviewUrlIsFilledWithTheObjectTheVersionAndTheToken(): void {
		$this->mints(['anchor' => 'a/b']);

		$answer = $this->preview()->preview($this->found('https://site.example/p/{uuid}?v={version}&t={token}'));

		$this->assertSame('https://site.example/p/object-uuid?v=v%202&t=a%2Fb', $answer->getData()['previewUrl']);
	}

	public function testARefusedMintIsABadRequest(): void {
		$this->links->method('mint')->willThrowException(new InvalidArgumentException('expiresAt is in the past'));

		$answer = $this->preview('2000-01-01T00:00:00+00:00')->preview($this->found(null));

		$this->assertSame(400, $answer->getStatus());
		$this->assertSame(['error' => 'expiresAt is in the past'], $answer->getData());
	}
}
