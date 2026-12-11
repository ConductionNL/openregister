<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\Nodes\LockStepContext;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteTemplate;
use OCA\OpenRegister\Service\Flow\Timer\TimerExtensionRequest;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Public methods under lib/Service/Flow that no test naming their class called:
 * ObjectWriteTemplate::lookup and ::isSkipped, LockStepContext::owner and ::targets,
 * TimerExtensionRequest::extension.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class FlowSmallUncalledMethodsDirectTest extends TestCase {

	public function testLookupFindsANestedValueAndTrimsThePath(): void {
		$template = new ObjectWriteTemplate();
		$json = ['case' => ['owner' => ['name' => 'Sanne'], 'count' => 0, 'flag' => false]];

		$this->assertSame(['found' => true, 'value' => 'Sanne'], $template->lookup('  case.owner.name ', $json));
		$this->assertSame(['found' => true, 'value' => 0], $template->lookup('case.count', $json));
		$this->assertSame(['found' => true, 'value' => false], $template->lookup('case.flag', $json));
	}//end testLookupFindsANestedValueAndTrimsThePath()

	public function testLookupTreatsAnEmptyPathAMissingKeyNullAndEmptyListAsNotFound(): void {
		$template = new ObjectWriteTemplate();
		$json = ['a' => ['b' => null, 'c' => [], 'd' => 'x']];
		$notFound = ['found' => false, 'value' => null];

		$this->assertSame($notFound, $template->lookup('   ', $json));
		$this->assertSame($notFound, $template->lookup('a.missing', $json));
		$this->assertSame($notFound, $template->lookup('a.b', $json));
		$this->assertSame($notFound, $template->lookup('a.c', $json));
		$this->assertSame($notFound, $template->lookup('a.d.deeper', $json));
	}//end testLookupTreatsAnEmptyPathAMissingKeyNullAndEmptyListAsNotFound()

	/**
	 * @return array<string, array{mixed, bool}>
	 */
	public static function skipValues(): array {
		return [
			'true'             => [true, true],
			'false'            => [false, false],
			'skip'             => ['skip', true],
			'skip, any case'   => ['  SKIP ', true],
			'another string'   => ['keep', false],
			'a number'         => [1, false],
			'missing'          => [null, false],
		];
	}//end skipValues()

	#[DataProvider('skipValues')]
	public function testIsSkippedReadsABooleanOrTheWordSkip(mixed $value, bool $expected): void {
		$json = $value === null ? [] : ['step' => ['skip' => $value]];
		$this->assertSame($expected, (new ObjectWriteTemplate())->isSkipped('step.skip', $json));
	}//end testIsSkippedReadsABooleanOrTheWordSkip()

	private function lockContext(?IUser $user = null): LockStepContext {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(static fn (string $uid): ?IUser => $uid === 'sanne' ? $user : null);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $args = []): string => vsprintf($text, $args));
		return new LockStepContext($users, $l10n);
	}//end lockContext()

	private function user(bool $enabled): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('isEnabled')->willReturn($enabled);
		return $user;
	}//end user()

	public function testOwnerAnswersTheEnabledUserTheRunActsAs(): void {
		$user = $this->user(true);
		$this->assertSame($user, $this->lockContext($user)->owner([FlowRunServiceInterface::RUN_AS_CONTEXT_KEY => ' sanne '], 'no owner'));
	}//end testOwnerAnswersTheEnabledUserTheRunActsAs()

	public function testOwnerRefusesWithoutARunAsUser(): void {
		$context = $this->lockContext($this->user(true));
		foreach ([[], [FlowRunServiceInterface::RUN_AS_CONTEXT_KEY => '  '], [FlowRunServiceInterface::RUN_AS_CONTEXT_KEY => 7]] as $given) {
			try {
				$context->owner($given, 'no owner');
				$this->fail('a run without a run-as user was accepted');
			} catch (RuntimeException $e) {
				$this->assertSame('no owner', $e->getMessage());
			}
		}
	}//end testOwnerRefusesWithoutARunAsUser()

	public function testOwnerRefusesAnUnknownOrDisabledAccount(): void {
		try {
			$this->lockContext(null)->owner([FlowRunServiceInterface::RUN_AS_CONTEXT_KEY => 'ghost'], 'no owner');
			$this->fail('an unknown account was accepted');
		} catch (RuntimeException $e) {
			$this->assertSame('This flow run acts as "ghost", which is not a user account.', $e->getMessage());
		}

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('This flow run acts as "sanne", whose account is disabled.');
		$this->lockContext($this->user(false))->owner([FlowRunServiceInterface::RUN_AS_CONTEXT_KEY => 'sanne'], 'no owner');
	}//end testOwnerRefusesAnUnknownOrDisabledAccount()

	public function testTargetsReadsEachItemsUuidOnceInOrder(): void {
		$items = [
			[FlowItems::JSON => ['uuid' => ' a ']],
			[FlowItems::JSON => ['uuid' => 'b']],
			[FlowItems::JSON => ['uuid' => 'a']],
		];
		$this->assertSame(['a', 'b'], $this->lockContext()->targets($items, [], 'no target'));
	}//end testTargetsReadsEachItemsUuidOnceInOrder()

	public function testTargetsRendersAConfiguredUuidAgainstEachItem(): void {
		$items = [
			[FlowItems::JSON => ['uuid' => 'self', 'case' => 'c-1']],
			[FlowItems::JSON => ['case' => 'c-2']],
		];
		$this->assertSame(['c-1', 'c-2'], $this->lockContext()->targets($items, ['uuid' => '{{ case }}'], 'no target'));
		$this->assertSame(['self'], $this->lockContext()->targets([$items[0]], ['uuid' => '   '], 'no target'));
	}//end testTargetsRendersAConfiguredUuidAgainstEachItem()

	public function testTargetsRefusesAnItemWithoutAUuid(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('no target');
		$this->lockContext()->targets([[FlowItems::JSON => ['uuid' => 'a']], [FlowItems::JSON => 'not a record']], [], 'no target');
	}//end testTargetsRefusesAnItemWithoutAUuid()

	public function testTargetsOfNoItemsIsEmpty(): void {
		$this->assertSame([], $this->lockContext()->targets([], ['uuid' => '{{ x }}'], 'no target'));
	}//end testTargetsOfNoItemsIsEmpty()

	public function testExtensionCarriesTheRequestAndTheGivenBasis(): void {
		$extension = (new TimerExtensionRequest('t-1', 3, 'days', 'waiting on the applicant'))->extension('deadline');

		$this->assertSame(3, $extension->amount);
		$this->assertSame('days', $extension->unit);
		$this->assertSame('waiting on the applicant', $extension->rationale);
		$this->assertSame('deadline', $extension->basis);
	}//end testExtensionCarriesTheRequestAndTheGivenBasis()
}//end class
