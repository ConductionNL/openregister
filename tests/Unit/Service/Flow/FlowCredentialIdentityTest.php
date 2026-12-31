<?php

/**
 * FlowCredentialIdentity: a flow set to the owner's identity uses its owner's credentials, anything else the runner's.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit helpers use positional args.

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\FlowCredentialIdentity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowCredentialIdentity::class)]
class FlowCredentialIdentityTest extends TestCase {

	/**
	 * A flow with this credential identity and owner.
	 *
	 * @param string|null $identity The credential identity setting.
	 * @param string|null $owner    The flow's owner.
	 *
	 * @return Flow The flow.
	 */
	private function flow(?string $identity, ?string $owner): Flow {
		$flow = new Flow();
		$flow->setCredentialIdentity($identity);
		$flow->setOwner($owner);
		return $flow;
	}

	public function testAnOwnerIdentityFlowRunsWithItsOwnersCredentials(): void {
		$flow = $this->flow(Flow::CREDENTIAL_IDENTITY_OWNER, 'alice');

		$this->assertSame('alice', FlowCredentialIdentity::resolve(flow: $flow, runAs: 'bob'));
		$this->assertSame('alice', FlowCredentialIdentity::resolve(flow: $flow, runAs: null));
	}

	public function testTheOwnerIsTrimmed(): void {
		$this->assertSame('alice', FlowCredentialIdentity::resolve(flow: $this->flow(Flow::CREDENTIAL_IDENTITY_OWNER, '  alice '), runAs: 'bob'));
	}

	/**
	 * An owner-identity flow without an owner falls back to the runner.
	 *
	 * @param string|null $owner The flow's owner.
	 *
	 * @return void
	 */
	#[DataProvider('missingOwners')]
	public function testAnOwnerIdentityFlowWithoutAnOwnerFallsBackToTheRunner(?string $owner): void {
		$this->assertSame('bob', FlowCredentialIdentity::resolve(flow: $this->flow(Flow::CREDENTIAL_IDENTITY_OWNER, $owner), runAs: 'bob'));
	}

	/**
	 * @return array<string, array{0: ?string}>
	 */
	public static function missingOwners(): array {
		return ['null' => [null], 'empty' => [''], 'blank' => ['   ']];
	}

	/**
	 * Any other setting uses the runner's credentials, even when the flow has an owner.
	 *
	 * @param string|null $identity The credential identity setting.
	 *
	 * @return void
	 */
	#[DataProvider('runnerIdentities')]
	public function testEveryOtherSettingRunsWithTheRunnersCredentials(?string $identity): void {
		$flow = $this->flow($identity, 'alice');

		$this->assertSame('bob', FlowCredentialIdentity::resolve(flow: $flow, runAs: 'bob'));
		$this->assertNull(FlowCredentialIdentity::resolve(flow: $flow, runAs: null));
	}

	/**
	 * @return array<string, array{0: ?string}>
	 */
	public static function runnerIdentities(): array {
		return ['runner' => [Flow::CREDENTIAL_IDENTITY_RUNNER], 'unset' => [null], 'unknown' => ['Owner']];
	}

	public function testWithoutAFlowTheRunnerIsUsed(): void {
		$this->assertSame('bob', FlowCredentialIdentity::resolve(flow: null, runAs: 'bob'));
		$this->assertNull(FlowCredentialIdentity::resolve(flow: null, runAs: null));
	}

	public function testTheContextKeyIsStable(): void {
		$this->assertSame('credentialIdentity', FlowCredentialIdentity::CONTEXT_KEY);
	}
}
