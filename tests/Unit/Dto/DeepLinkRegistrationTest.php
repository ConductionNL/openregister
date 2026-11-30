<?php

declare(strict_types=1);

/**
 * DeepLinkRegistration Unit Tests
 *
 * Tests URL template placeholder resolution including contact placeholders.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Dto
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace Unit\Dto;

use OCA\OpenRegister\Dto\DeepLinkRegistration;
use PHPUnit\Framework\TestCase;

/**
 * Test class for DeepLinkRegistration.
 */
class DeepLinkRegistrationTest extends TestCase {

	// -------------------------------------------------------------------------
	// Contact placeholder resolution
	// -------------------------------------------------------------------------

	public function testContactEmailPlaceholderIsUrlEncoded(): void {
		$reg = new DeepLinkRegistration(
			appId: 'procest',
			registerSlug: 'main',
			schemaSlug: 'zaken',
			urlTemplate: '/apps/procest/#/cases?email={contactEmail}'
		);

		$url = $reg->resolveUrl(
			objectData: ['uuid' => 'abc-123'],
			contactContext: [
				'contactEmail' => 'jan@example.nl',
				'contactName' => 'Jan de Vries',
				'contactId' => 'uid-456',
			]
		);

		$this->assertStringContainsString(urlencode('jan@example.nl'), $url);
		$this->assertStringNotContainsString('jan@example.nl', $url);
	}

	public function testContactNamePlaceholderIsUrlEncoded(): void {
		$reg = new DeepLinkRegistration(
			appId: 'procest',
			registerSlug: 'main',
			schemaSlug: 'zaken',
			urlTemplate: '/apps/procest/#/cases?name={contactName}'
		);

		$url = $reg->resolveUrl(
			objectData: ['uuid' => 'abc-123'],
			contactContext: [
				'contactEmail' => 'jan@example.nl',
				'contactName' => 'Jan de Vries',
				'contactId' => 'uid-456',
			]
		);

		$this->assertStringContainsString(urlencode('Jan de Vries'), $url);
	}

	public function testEntityIdPlaceholderIsReplacedWithUuid(): void {
		$reg = new DeepLinkRegistration(
			appId: 'procest',
			registerSlug: 'main',
			schemaSlug: 'zaken',
			urlTemplate: '/apps/procest/#/cases/{entityId}'
		);

		$url = $reg->resolveUrl(
			objectData: ['uuid' => 'abc-123'],
			contactContext: ['contactEmail' => 'test@example.nl']
		);

		$this->assertSame('/apps/procest/#/cases/abc-123', $url);
	}

	public function testContactIdPlaceholderIsUrlEncoded(): void {
		$reg = new DeepLinkRegistration(
			appId: 'procest',
			registerSlug: 'main',
			schemaSlug: 'zaken',
			urlTemplate: '/apps/procest/#/contact/{contactId}'
		);

		$url = $reg->resolveUrl(
			objectData: ['uuid' => 'abc-123'],
			contactContext: ['contactId' => 'vcard-uid-789']
		);

		$this->assertStringContainsString('vcard-uid-789', $url);
	}

	public function testBothObjectAndContactPlaceholdersCoexist(): void {
		$reg = new DeepLinkRegistration(
			appId: 'procest',
			registerSlug: 'main',
			schemaSlug: 'zaken',
			urlTemplate: '/apps/procest/#/cases/{uuid}?email={contactEmail}&name={contactName}'
		);

		$url = $reg->resolveUrl(
			objectData: ['uuid' => 'obj-uuid-111'],
			contactContext: [
				'contactEmail' => 'test@example.nl',
				'contactName' => 'Test User',
			]
		);

		$this->assertStringContainsString('obj-uuid-111', $url);
		$this->assertStringContainsString(urlencode('test@example.nl'), $url);
		$this->assertStringContainsString(urlencode('Test User'), $url);
	}

	public function testMissingContactContextLeavesPlaceholdersAsIs(): void {
		$reg = new DeepLinkRegistration(
			appId: 'procest',
			registerSlug: 'main',
			schemaSlug: 'zaken',
			urlTemplate: '/apps/procest/#/cases/{uuid}?email={contactEmail}'
		);

		// No contactContext = empty array (default).
		$url = $reg->resolveUrl(
			objectData: ['uuid' => 'abc-123']
		);

		// Without contact context, the {contactEmail} placeholder should remain.
		$this->assertStringContainsString('{contactEmail}', $url);
		$this->assertStringContainsString('abc-123', $url);
	}

	public function testOriginalObjectPlaceholdersStillWork(): void {
		$reg = new DeepLinkRegistration(
			appId: 'procest',
			registerSlug: 'main',
			schemaSlug: 'zaken',
			urlTemplate: '/apps/procest/#/{schema}/{uuid}'
		);

		$url = $reg->resolveUrl(
			objectData: [
				'uuid' => 'abc-123',
				'schema' => '5',
				'register' => '3',
			]
		);

		$this->assertSame('/apps/procest/#/5/abc-123', $url);
	}

	// -------------------------------------------------------------------------
	// Task route resolution (flow-task-search-provider, design D-3)
	// -------------------------------------------------------------------------

	public function testTaskUrlTemplateFillsTheTaskPlaceholdersEncoded(): void {
		$reg = new DeepLinkRegistration(
			appId: 'dossiq',
			registerSlug: 'main',
			schemaSlug: 'zaken',
			urlTemplate: '/apps/dossiq/#/cases/{uuid}',
			taskUrlTemplate: '/apps/dossiq/#/r/{register}/s/{schema}/cases/{objectUuid}/tasks/{taskUuid}?t={uuid}'
		);

		$url = $reg->resolveTaskUrl(taskData: ['uuid' => 'a b', 'objectUuid' => 'case/9', 'registerId' => 3, 'schemaId' => 12]);

		$this->assertSame('/apps/dossiq/#/r/3/s/12/cases/case%2F9/tasks/a%20b?t=a%20b', $url);
	}

	public function testNoTaskUrlTemplateResolvesToNull(): void {
		$reg = new DeepLinkRegistration('procest', 'main', 'zaken', '/apps/procest/#/cases/{uuid}');

		$this->assertNull($reg->taskUrlTemplate);
		$this->assertNull($reg->resolveTaskUrl(taskData: ['uuid' => 'task-1']));
	}

	public function testABlankTaskUrlTemplateResolvesToNull(): void {
		$reg = new DeepLinkRegistration('procest', 'main', 'zaken', '/apps/procest/#/cases/{uuid}', taskUrlTemplate: '  ');

		$this->assertNull($reg->resolveTaskUrl(taskData: ['uuid' => 'task-1']));
	}
	// -------------------------------------------------------------------------
	// File route resolution (file-hits-open-in-their-app)
	// -------------------------------------------------------------------------

	/**
	 * The file route fills its placeholders, URL-encoded, and leaves the registration it copies alone.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/file-hits-open-in-their-app/specs/deep-link-registry/spec.md#requirement-a-file-hit-opens-in-the-app-that-registered-a-file-route
	 */
	public function testFileUrlTemplateFillsTheFilePlaceholdersEncoded(): void {
		$base = new DeepLinkRegistration(appId: 'filinq', registerSlug: 'filinq', schemaSlug: 'dossier', urlTemplate: '/apps/filinq/dossiers/{uuid}');
		$reg  = $base->withFileUrlTemplate(fileUrlTemplate: '/apps/filinq/r/{register}/s/{schema}/{objectUuid}/my-documents?file={fileId}');

		$url = $reg->resolveFileUrl(fileData: ['fileId' => 70, 'objectUuid' => 'dos/1', 'register' => 3, 'schema' => 12]);

		$this->assertSame(expected: '/apps/filinq/r/3/s/12/dos%2F1/my-documents?file=70', actual: $url);
		$this->assertNull(actual: $base->fileUrlTemplate());
		$this->assertSame(expected: '/apps/filinq/dossiers/{uuid}', actual: $reg->urlTemplate);
	}//end testFileUrlTemplateFillsTheFilePlaceholdersEncoded()

	/**
	 * No route, a blank route or a file without an id resolve to null.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/file-hits-open-in-their-app/specs/deep-link-registry/spec.md#requirement-a-file-hit-opens-in-the-app-that-registered-a-file-route
	 */
	public function testNoBlankOrFilelessFileRouteResolvesToNull(): void {
		$none  = new DeepLinkRegistration(appId: 'procest', registerSlug: 'main', schemaSlug: 'zaken', urlTemplate: '/apps/procest/#/cases/{uuid}');
		$blank = $none->withFileUrlTemplate(fileUrlTemplate: ' ');
		$set   = $none->withFileUrlTemplate(fileUrlTemplate: '/apps/procest/files/{fileId}');

		$this->assertNull(actual: $none->resolveFileUrl(fileData: ['fileId' => 7]));
		$this->assertNull(actual: $blank->resolveFileUrl(fileData: ['fileId' => 7]));
		$this->assertNull(actual: $set->resolveFileUrl(fileData: ['fileId' => 0]));
		$this->assertNull(actual: $set->resolveFileUrl(fileData: []));
		$this->assertSame(expected: '/apps/procest/files/7', actual: $set->resolveFileUrl(fileData: ['fileId' => '7']));
	}//end testNoBlankOrFilelessFileRouteResolvesToNull()
}
