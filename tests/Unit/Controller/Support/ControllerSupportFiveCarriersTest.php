<?php

/**
 * First tests of the five carriers in lib/Controller/Support that no test named: each keeps what it was
 * given, read-only, and ConfigurationAction is not generic unless asked.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\OpenRegister\Controller\Support\ArchivalNominationSubject;
use OCA\OpenRegister\Controller\Support\ConfigurationAction;
use OCA\OpenRegister\Controller\Support\CredentialCaller;
use OCA\OpenRegister\Controller\Support\LinkRemoval;
use OCA\OpenRegister\Controller\Support\RepositoryCallFailure;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Controller\Support\ArchivalNominationSubject::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ConfigurationAction::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\CredentialCaller::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\LinkRemoval::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\RepositoryCallFailure::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ControllerSupportFiveCarriersTest extends TestCase {

	/**
	 * A configuration action keeps its id, verb and failure text, and is not generic by default.
	 *
	 * @return void
	 */
	public function testAConfigurationActionKeepsWhatItWasGiven(): void {
		$action = new ConfigurationAction(12, 'export', 'Could not export the configuration');

		$this->assertSame(12, $action->id);
		$this->assertSame('export', $action->verb);
		$this->assertSame('Could not export the configuration', $action->failure);
		$this->assertFalse($action->generic);
		$this->assertTrue((new ConfigurationAction(12, 'export', 'x', true))->generic);

		$this->expectException(Error::class);
		$action->verb = 'import';
	}

	/**
	 * A credential caller keeps its uid and groups, read-only.
	 *
	 * @return void
	 */
	public function testACredentialCallerKeepsUidAndGroups(): void {
		$caller = new CredentialCaller('anna', ['admin', 'kcc']);

		$this->assertSame('anna', $caller->uid);
		$this->assertSame(['admin', 'kcc'], $caller->groups);

		$this->expectException(Error::class);
		$caller->groups = [];
	}

	/**
	 * A link removal keeps the object, the link type and the linked entity.
	 *
	 * @return void
	 */
	public function testALinkRemovalKeepsItsParts(): void {
		$removal = new LinkRemoval('o-1', 'mail', 'm-42');

		$this->assertSame(['o-1', 'mail', 'm-42'], [$removal->objectUuid, $removal->type, $removal->entityId]);

		$this->expectException(Error::class);
		$removal->type = 'deck';
	}

	/**
	 * A repository call failure keeps the log line and the context, read-only.
	 *
	 * @return void
	 */
	public function testARepositoryCallFailureKeepsLogAndContext(): void {
		$failure = new RepositoryCallFailure('GitHub search failed', 'search');

		$this->assertSame('GitHub search failed', $failure->log);
		$this->assertSame('search', $failure->context);

		$this->expectException(Error::class);
		$failure->log = '';
	}

	/**
	 * An archival nomination subject keeps the very object and schema it was given.
	 *
	 * @return void
	 */
	public function testAnArchivalNominationSubjectKeepsObjectAndSchema(): void {
		$object  = new ObjectEntity();
		$schema  = new Schema();
		$subject = new ArchivalNominationSubject('o-1', $object, $schema);

		$this->assertSame('o-1', $subject->id);
		$this->assertSame($object, $subject->object);
		$this->assertSame($schema, $subject->schema);

		$this->expectException(Error::class);
		$subject->id = 'o-2';
	}
}//end class
