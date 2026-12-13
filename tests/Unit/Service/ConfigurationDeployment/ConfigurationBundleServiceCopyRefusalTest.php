<?php

/**
 * ConfigurationBundleService: copies refused for their layer or their ends,
 * and the bindings of a bundle that carries nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/configuration-deployment/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment;

use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationMatrixCopy;
use OCA\OpenRegister\Db\ConfigurationBinding;
use OCA\OpenRegister\Db\ConfigurationBindingMapperInterface;
use OCA\OpenRegister\Db\ConfigurationValueMapper;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationBundleService;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationDraftsInterface;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationLayer;
use OCA\OpenRegister\Service\ConfigurationDeployment\DeploymentRefusedException;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfigurationBundleService::class)]
#[UsesClass(ConfigurationLayer::class)]
#[UsesClass(ConfigurationMatrixCopy::class)]
#[UsesClass(DeploymentRefusedException::class)]
#[UsesClass(ConfigurationBinding::class)]
final class ConfigurationBundleServiceCopyRefusalTest extends TestCase {

	private ConfigurationBindingMapperInterface&MockObject $bindings;

	private ConfigurationValueMapper&MockObject $values;

	private ConfigurationDraftsInterface&MockObject $drafts;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->bindings = $this->createMock(ConfigurationBindingMapperInterface::class);
		$this->values   = $this->createMock(ConfigurationValueMapper::class);
		$this->drafts   = $this->createMock(ConfigurationDraftsInterface::class);
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return ConfigurationBundleService The service.
	 */
	private function service(): ConfigurationBundleService {
		return new ConfigurationBundleService($this->bindings, $this->values, $this->drafts, $this->createMock(IUserSession::class));
	}//end service()

	/**
	 * Copies refused before anything is read.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}>
	 */
	public static function refusedCopies(): array {
		return [
			'an unknown layer'      => ['permission.', 'a', 'b', 'galaxy', 'unknown layer "galaxy"'],
			'the instance layer'    => ['permission.', 'a', 'b', ConfigurationLayer::INSTANCE, 'a matrix is copied between two subjects or bundles, and the instance layer has neither'],
			'no source'             => ['permission.', '', 'b', ConfigurationLayer::SUBJECT, 'a copy needs a source and a target'],
			'no target'             => ['permission.', 'a', '', ConfigurationLayer::SUBJECT, 'a copy needs a source and a target'],
		];
	}//end refusedCopies()

	/**
	 * A copy refused for its layer or its ends reads and drafts nothing.
	 *
	 * @param string $prefix  The key prefix.
	 * @param string $fromRef The source.
	 * @param string $toRef   The target.
	 * @param string $layer   The layer.
	 * @param string $message The refusal.
	 *
	 * @return void
	 */
	#[DataProvider('refusedCopies')]
	public function testARefusedCopyReadsNothing(string $prefix, string $fromRef, string $toRef, string $layer, string $message): void {
		$this->values->expects($this->never())->method('findAtLayer');
		$this->drafts->expects($this->never())->method('draftValue');

		try {
			$this->service()->copyMatrix('set-1', new ConfigurationMatrixCopy($prefix, $fromRef, $toRef, $layer));
			$this->fail('the copy must be refused');
		} catch (DeploymentRefusedException $refusal) {
			$this->assertSame($message, $refusal->getMessage());
			$this->assertSame(400, $refusal->getStatusCode());
		}
	}//end testARefusedCopyReadsNothing()

	/**
	 * A bundle that carries no values overrides nothing, and the subject's own values are not read.
	 *
	 * @return void
	 */
	public function testABundleCarryingNothingListsBindingsWithoutOverrides(): void {
		$binding = new ConfigurationBinding();
		$binding->setSubject('schema-7');
		$binding->setSubjectType('schema');
		$binding->setCreatedBy('admin');
		$this->bindings->method('findByBundle')->with('base')->willReturn([$binding]);
		$this->values->expects($this->once())->method('findAtLayer')
			->with(ConfigurationLayer::BUNDLE, 'base')
			->willReturn([]);

		$this->assertSame(
			[['subject' => 'schema-7', 'subjectType' => 'schema', 'boundBy' => 'admin', 'overriding' => false, 'overrides' => []]],
			$this->service()->bindingsOf('base')
		);
	}//end testABundleCarryingNothingListsBindingsWithoutOverrides()
}//end class
