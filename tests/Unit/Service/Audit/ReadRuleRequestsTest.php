<?php

/**
 * Tests for the per-principal read requests behind a read entry's access rule.
 *
 * Pins that nothing is admitted before the requests are built for a block, that
 * a rule entry naming a principal the reader holds (a group, `authenticated`
 * or `public`) admits them, that an entry naming no principal of theirs does
 * not, that a user override admits only the named user, and that building the
 * requests returns a copy and leaves the original untouched.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Service\Audit\ReadRuleCaller;
use OCA\OpenRegister\Service\Audit\ReadRuleRequests;
use OCA\OpenRegister\Service\ConditionMatcherInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ReadRuleRequests.
 */
class ReadRuleRequestsTest extends TestCase {

	private ObjectEntityInterface&MockObject $object;

	private ConditionMatcherInterface&MockObject $matcher;

	protected function setUp(): void {
		parent::setUp();
		$this->object = $this->createMock(ObjectEntityInterface::class);
		$this->object->method('getOwner')->willReturn('owner-1');
		$this->object->method('getOrganisation')->willReturn('org-1');
		$this->object->method('getObject')->willReturn(['status' => 'open']);
		$this->matcher = $this->createMock(ConditionMatcherInterface::class);
	}

	private function requests(?string $userId, array $groups): ReadRuleRequests {
		return (new ReadRuleRequests(new ReadRuleCaller($userId, $groups), $this->object))
			->forBlock(['read' => []], $this->matcher);
	}

	public function testNothingIsAdmittedBeforeTheRequestsAreBuiltForABlock(): void {
		$unbuilt = new ReadRuleRequests(new ReadRuleCaller('alice', ['editors']), $this->object);

		$this->assertFalse($unbuilt->admits('editors'));
		$this->assertFalse($unbuilt->admits('public'));
	}

	public function testAnEntryNamingAGroupTheReaderHoldsAdmitsThem(): void {
		$requests = $this->requests('alice', ['editors']);

		$this->assertTrue($requests->admits('editors'));
		$this->assertTrue($requests->admits('authenticated'));
		$this->assertTrue($requests->admits('public'));
	}

	public function testAnEntryNamingNoPrincipalOfTheReaderDoesNotAdmitThem(): void {
		$requests = $this->requests('alice', ['editors']);

		$this->assertFalse($requests->admits('managers'));
		$this->assertFalse($requests->admits('admin'));
	}

	public function testAnAnonymousReaderIsAdmittedOnlyByThePublicEntry(): void {
		$requests = $this->requests(null, ['editors']);

		$this->assertTrue($requests->admits('public'));
		$this->assertFalse($requests->admits('authenticated'));
		$this->assertFalse($requests->admits('editors'));
	}

	public function testAUserOverrideAdmitsOnlyTheNamedUser(): void {
		$this->assertTrue($this->requests('alice', [])->admits('user:alice'));
		$this->assertFalse($this->requests('bob', [])->admits('user:alice'));
		$this->assertTrue($this->requests('alice', [])->admits(['user' => 'alice']));
	}

	public function testBuildingTheRequestsReturnsACopyAndLeavesTheOriginalUntouched(): void {
		$original = new ReadRuleRequests(new ReadRuleCaller('alice', ['editors']), $this->object);

		$built = $original->forBlock(['read' => ['editors']], $this->matcher);

		$this->assertNotSame($original, $built);
		$this->assertTrue($built->admits('editors'));
		$this->assertFalse($original->admits('editors'));
	}
}
