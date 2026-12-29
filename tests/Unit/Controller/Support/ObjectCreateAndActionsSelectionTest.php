<?php

/**
 * ObjectCreate::saver, ObjectCreateControls and ObjectActionsSelection::startOn.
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

use OCA\OpenRegister\Controller\Support\ObjectActionsSelection;
use OCA\OpenRegister\Controller\Support\ObjectCreate;
use OCA\OpenRegister\Controller\Support\ObjectCreateControls;
use OCA\OpenRegister\Controller\Support\WriteCaller;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionBulkInterface;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionRequest;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionSelection;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A create saves the body into the resolved table with the caller's controls; a bulk action starts on the selection.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectCreate::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectCreateControls::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectActionsSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WriteCaller::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\BulkJob::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionSelection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ClientWrite::class)]
class ObjectCreateAndActionsSelectionTest extends TestCase {
	private function controls(array $params, WriteCaller $caller): ObjectCreateControls {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
		return new ObjectCreateControls($request, $caller);
	}

	public function testTheControlsReadTheUnderscoreParams(): void {
		$controls = $this->controls(['_failIfExists' => 'true', '_dedupOverride' => '1', '_upsertOn' => '  email '], new WriteCaller([], false));
		$this->assertTrue($controls->failIfExists);
		$this->assertTrue($controls->dedupOverride);
		$this->assertSame('email', $controls->upsertOn);

		$none = $this->controls([], new WriteCaller([], false));
		$this->assertFalse($none->failIfExists);
		$this->assertFalse($none->dedupOverride);
		$this->assertSame('', $none->upsertOn);
		$this->assertFalse($this->controls(['_failIfExists' => 'no'], new WriteCaller([], false))->failIfExists);
	}

	public function testTheSaverSavesTheBodyIntoTheResolvedTable(): void {
		$saved   = new ObjectEntity();
		$service = $this->createMock(ObjectOperationsInterface::class);
		$service->expects($this->once())->method('saveObject')->with(
			['title' => 'Nieuw'],
			$this->callback(
				static fn (ObjectSaveOptions $options): bool => $options->target->register === 3 && $options->target->schema === 8
					&& $options->uuid === 'u-1' && $options->uploadedFiles === ['file' => ['name' => 'a.pdf']]
					&& $options->policy->failIfExists === true && $options->policy->dedupOverride === false
			),
			true,
			true
		)->willReturn($saved);

		$create = new ObjectCreate(
			[],
			['register' => 3, 'schema' => 8],
			$service,
			$this->controls(['_failIfExists' => true], new WriteCaller(['file' => ['name' => 'a.pdf']], true))
		);
		$this->assertSame($saved, ($create->saver(['title' => 'Nieuw']))('u-1'));
	}

	public function testAnUnscopedCallerWithoutUploadsSavesWithoutRbacOrFiles(): void {
		$service = $this->createMock(ObjectOperationsInterface::class);
		$service->expects($this->once())->method('saveObject')->with(
			[],
			$this->callback(
				static fn (ObjectSaveOptions $options): bool => $options->uuid === null && $options->uploadedFiles === null
					&& $options->policy->dedupOverride === true
			),
			false,
			true
		)->willReturn(new ObjectEntity());

		$create = new ObjectCreate([], ['register' => 1, 'schema' => 2], $service, $this->controls(['_dedupOverride' => 'on'], new WriteCaller([], false)));
		($create->saver([]))(null);
	}

	public function testABulkActionStartsOnTheRoutedSelection(): void {
		$schema = new Schema();
		$job    = new BulkJob();
		$bulk   = $this->createMock(ObjectActionBulkInterface::class);
		$bulk->expects($this->once())->method('start')->with(
			$this->callback(
				static fn (ObjectActionSelection $selection): bool => $selection->schema === $schema && $selection->register === 'zaken'
					&& $selection->schemaRef === 'zaak' && $selection->ids === ['a', 'b']
			),
			$this->callback(static fn (ObjectActionRequest $request): bool => $request->key === 'close' && $request->given === ['reason' => 'klaar'])
		)->willReturn($job);

		$selection = new ObjectActionsSelection(['register' => 'zaken', 'schema' => 'zaak'], 'close', ['a', 'b'], ['reason' => 'klaar']);
		$this->assertSame($job, $selection->startOn($bulk, $schema));
	}
}
