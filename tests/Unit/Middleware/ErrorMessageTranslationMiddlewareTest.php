<?php

/**
 * ErrorMessageTranslationMiddleware: a 4xx answer's message reads in the caller's language.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Middleware\ErrorMessageTranslationMiddleware;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * REQ-I18N-BE-001 (openregister#1904).
 *
 * @covers \OCA\OpenRegister\Middleware\ErrorMessageTranslationMiddleware
 *
 * @uses \OCA\OpenRegister\Service\ObjectSource\DbalWriteException
 * @uses \OCA\OpenRegister\Exception\ObjectStateMarker
 * @uses \OCA\OpenRegister\Exception\SchemaImportException
 * @uses \OCA\OpenRegister\Service\CapturedTime
 * @uses \OCA\OpenRegister\Db\Flow\FlowShares
 * @uses \OCA\OpenRegister\Exception\ObjectExistsException
 * @uses \OCA\OpenRegister\Service\Schema\SchemaChangeNote
 */
class ErrorMessageTranslationMiddlewareTest extends TestCase {

	/**
	 * The case plan validation and sentry refusals (#1904).
	 *
	 * @var list<string>
	 */
	private const CASE_PLAN_VALIDATION_KEYS = [
		"%s must be an object.",
		"%s needs a `key` of letters, digits, `_`, `.` or `-` (max 128).",
		"%s repeats item key '%s'; keys are unique within a plan.",
		"'%s'.repetition must be {\"max\": N} with N >= 1.",
		"%s must be a list of group ids, `user:<uid>` or `role:<name>` entries.",
		"%s criteria must be a list of sentries.",
		"%s has an if-part that is not a valid expression.",
		"%s must be an object with an on-part and/or an if-part.",
		"%s has neither an on-part nor an if-part.",
		"%s has an on-part without an event.",
		"%s names plan-item event '%s' without naming the item.",
		"%s names event '%s', which is not in the event catalog.",
	];

	/**
	 * The refusals CaseDefinitionNode throws (#1904).
	 *
	 * @var list<string>
	 */
	private const CASE_DEFINITION_NODE_KEYS = [
		"%s ('%s') has type '%s'; expected one of %s.",
		"'%s' is a milestone and cannot be discretionary: a milestone is never enabled.",
		"'%s' is a %s and cannot contain children; only a stage nests.",
		"'%s' is a %s and cannot bind a flow; only a stage or a process task is realised by a run.",
		"'%s' is a process task and names no flow; a process task without a flow would be work nobody does.",
		"'%s'.children must be a list.",
		"'%s' binds a flow and cannot also contain children.",
	];

	/**
	 * The middleware over a Dutch catalogue of one key.
	 *
	 * @param bool $broken Whether the translator throws.
	 *
	 * @return ErrorMessageTranslationMiddleware
	 */
	private function middleware(bool $broken=false): ErrorMessageTranslationMiddleware {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, array $parameters=[]) use ($broken): string {
				if ($broken === true) {
					throw new RuntimeException('catalogue unreadable');
				}

				$nl = [
					'You may not change this object.' => 'Je mag dit object niet wijzigen.',
					'The audit sink status requires the admin group' => 'De status van de auditbestemming vraagt de beheerdersgroep',
					'A subject needs uuid, register and schema.' => 'Een subject heeft uuid, register en schema nodig.',
					'You are not among the readers of this survey' => 'Je hoort niet bij de lezers van deze enquête',
					'Objects must be in the same register' => 'Objecten moeten in hetzelfde register staan',
					'Party "%s" cannot be its own parent' => 'Partij "%s" kan niet haar eigen ouder zijn',
					'This object already has a draft with the key "%s".' => 'Dit object heeft al een concept met de sleutel "%s".',
					'Calendar %s not found for user' => 'Agenda %s niet gevonden voor de gebruiker',
					'Case-plan evaluation of object %s did not settle within %s passes (MAX_CASCADE_DEPTH); the plan was rolled back to its state before evaluation.' => 'De evaluatie van het zaakplan van object %s kwam niet tot rust binnen %s rondes (MAX_CASCADE_DEPTH); het plan is teruggezet naar de toestand van vóór de evaluatie.',
					'Object with id %s not found' => 'Object met id %s niet gevonden',
					"Stage '%s' is not active; an ad-hoc item is attached to a live stage." => "Fase '%s' is niet actief; een ad-hocitem wordt aan een lopende fase gekoppeld.",
					'No such flow: %s' => 'Deze flow bestaat niet: %s',
					'The action %s can be undone for %s seconds after it runs, and that window closed on %s.' => 'De actie %s kan tot %s seconden na de uitvoering ongedaan worden gemaakt, en die termijn is verstreken op %s.',
					'No schema %s' => 'Geen schema %s',
					"Verb '%s' denied: no acting identity." => "Handeling '%s' geweigerd: geen handelende identiteit.",
					"The case cannot finish while required item '%s' is '%s'." => "De zaak kan niet worden afgerond zolang verplicht item '%s' '%s' is.",
					'No schema declares this notification' => 'Geen enkel schema declareert deze melding',
					'Object "%s" is not a party' => 'Object "%s" is geen partij',
					'"%s" follows no bundle' => '"%s" volgt geen bundel',
					'Parameter `%s` must be a string' => 'Parameter `%s` moet een tekst zijn',
					'Parameter `%s` must be an array' => 'Parameter `%s` moet een lijst zijn',
					'API version %s has been withdrawn. Use version %s.' => 'API-versie %s is ingetrokken. Gebruik versie %s.',
					'No transition allows moving "%s" from "%s" to "%s".' => 'Geen overgang staat toe om "%s" van "%s" naar "%s" te zetten.',
					'Object %s not found' => 'Object %s niet gevonden',
					'dueAfter is not a valid instant' => 'dueAfter is geen geldig tijdstip',
					'The plan on this object is anchored to register %s schema %s, not register %s schema %s.' => 'Het plan op dit object is verankerd aan register %s schema %s, niet aan register %s schema %s.',
					'"%s" cannot be "%s" while "%s" is "%s". Allowed: %s.' => '"%s" kan niet "%s" zijn zolang "%s" "%s" is. Toegestaan: %s.',
					'Required when %s' => 'Verplicht als %s',
					'Unknown link kind: %s.' => 'Onbekende soort koppeling: %s.',
					"'%s' is not a feed scope: use %s." => "'%s' is geen feedbereik: gebruik %s.",
					'dueAfter is not a valid instant' => 'dueAfter is geen geldig tijdstip',
					'You may not change these fields on this view: %s' => 'Je mag deze velden van deze weergave niet wijzigen: %s',
					'Validation failed' => 'Validatie mislukt',
					'Not logged in' => 'Niet ingelogd',
					'User does not have permission to unlock this object' => 'Je hebt geen toestemming om dit object te ontgrendelen',
					'Only a running job can be paused. This one is %s.' => 'Alleen een lopende taak kan worden gepauzeerd. Deze is %s.',
					'File is locked by %s' => 'Bestand is vergrendeld door %s',
					'This instance allows at most %s objects in one bulk job, and this selection holds %s. Narrow the selection, or ask an administrator to raise the ceiling.' => 'Deze installatie staat hoogstens %s objecten in één bulktaak toe, en deze selectie bevat er %s. Verklein de selectie, of vraag een beheerder de grens te verhogen.',
					'title' => 'titel',
					'A halt carries a reason.' => 'Een stilzetting heeft een reden.',
					'This request has already been answered.' => 'Dit verzoek is al beantwoord.',
					'A query is required.' => 'Een query is vereist.',
					'Unresolved conflicts. Confirm each conflicting property via "resolveConflicts" before applying.' => 'Onopgeloste conflicten. Bevestig elke conflicterende eigenschap via "resolveConflicts" voordat je toepast.',
					'Nothing may be destroyed now, so no list was drawn up.' => 'Er mag nu niets worden vernietigd, dus er is geen lijst opgesteld.',
					'Reading who calls this instance, and editing the version declaration, are administrator actions.' => 'Inzien wie deze instantie aanroept en de versiedeclaratie bewerken zijn beheerdershandelingen.',
					'The schema "%s" has no property "%s".' => 'Het schema "%s" heeft geen eigenschap "%s".',
					'Column mapping "%s" maps onto properties the schema does not have: %s.' => 'Kolomkoppeling "%s" verwijst naar eigenschappen die het schema niet heeft: %s.',
					'NocoDB answered %s while the base "%s" was read.' => 'NocoDB antwoordde %s bij het lezen van base "%s".',
					'_cursor pages by UUID and cannot be combined with %s' => '_cursor bladert op UUID en kan niet worden gecombineerd met %s',
					'Unknown trigger event "%s". The engine fires: %s.' => 'Onbekende triggergebeurtenis "%s". De engine kent: %s.',
					'An object trigger must name an "event" — one of: %s' => 'Een objecttrigger moet een "event" opgeven — een van: %s',
					'Query parameter "scheme" is required.' => 'De queryparameter "scheme" is verplicht.',
					'A webhook response "status" must be a whole number from 200 to 599.' => 'Een webhookantwoord "status" moet een geheel getal van 200 tot en met 599 zijn.',
					'postcode must be four digits and two letters, such as 2611AB' => 'postcode moet vier cijfers en twee letters zijn, zoals 2611AB',
					'An administrator cannot bar their own account.' => 'Een beheerder kan het eigen account niet blokkeren.',
					'That grant does not belong to this object' => 'Die toekenning hoort niet bij dit object',
					'An access link must expire in the future.' => 'Een toegangslink moet in de toekomst verlopen.',
					'scheduleHour must be between 0 and 23.' => 'scheduleHour moet tussen 0 en 23 liggen.',
					'This instance set is encrypted: give its passphrase or export key.' => 'Deze instantieset is versleuteld: geef de wachtwoordzin of de exportsleutel op.',
					'bbox values MUST be numeric' => 'De waarden van bbox moeten getallen zijn',
					'Kanban view is missing kanban.groupByField' => 'De kanbanweergave mist kanban.groupByField',
					'schema' => 'het schema',
					"property '%s'" => "eigenschap '%s'",
					"action '%s' in %s" => "actie '%s' in %s",
					"%s, property '%s'" => "%s, eigenschap '%s'",
					'Authorization rules for %s must be an array' => 'De autorisatieregels voor %s moeten een lijst zijn',
					"Authorization match for %s uses the unsupported operator '%s'; supported are %s" => "De autorisatievergelijking voor %s gebruikt de niet-ondersteunde operator '%s'; ondersteund zijn %s",
					"Role '%s' in %s must list at least one group id" => "Rol '%s' in %s moet minstens één groeps-ID noemen",
					"'_registry[state]' takes %s." => "'_registry[state]' neemt %s.",
					"'_registry[state]' takes a state or a list of states." => "'_registry[state]' neemt een status of een lijst met statussen.",
					'URN does not resolve on this instance' => 'Deze URN verwijst niet naar iets op deze installatie',
					'This export is not ready, has expired, or does not exist.' => 'Deze export is niet klaar, is verlopen of bestaat niet.',
				];

				return vsprintf(($nl[$text] ?? $text), $parameters);
			}
		);

		return new ErrorMessageTranslationMiddleware(l10n: $l10n);
	}//end middleware()

	/**
	 * A 403 refusal's message and error read Dutch; other members stay.
	 *
	 * @return void
	 */
	public function testARefusalIsTranslated(): void {
		$response = new JSONResponse(['message' => 'You may not change this object.', 'error' => 'You may not change this object.', 'code' => 'x'], 403);

		$out = $this->middleware()->afterController(null, 'update', $response);

		$this->assertSame(
			['message' => 'Je mag dit object niet wijzigen.', 'error' => 'Je mag dit object niet wijzigen.', 'code' => 'x'],
			$out->getData()
		);
		$this->assertSame(403, $out->getStatus());
	}//end testARefusalIsTranslated()

	/**
	 * Unknown and formatted messages, success and server errors, and non-JSON answers stay as they were.
	 *
	 * @return void
	 */
	public function testEverythingElseIsLeftAlone(): void {
		$cases = [
			new JSONResponse(['message' => 'No catalogue key.'], 422),
			new JSONResponse(['message' => 'Value 100% too high: You may not change this object.'], 422),
			new JSONResponse(['message' => 'You may not change this object.'], 200),
			new JSONResponse(['message' => 'You may not change this object.'], 500),
			new JSONResponse('You may not change this object.', 403),
		];
		foreach ($cases as $response) {
			$before = $response->getData();
			$this->assertSame($before, $this->middleware()->afterController(null, 'x', $response)->getData());
		}

		$plain = new DataResponse(['message' => 'You may not change this object.'], 403);
		$this->assertSame(['message' => 'You may not change this object.'], $this->middleware()->afterController(null, 'x', $plain)->getData());
	}//end testEverythingElseIsLeftAlone()

	/**
	 * A refusal with a value spliced in reads Dutch with the value kept, even a value holding a `%`.
	 *
	 * @return void
	 */
	public function testATemplatedRefusalIsTranslatedWithItsValue(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'Party "a-1" cannot be its own parent'], 400));
		$this->assertSame('Partij "a-1" kan niet haar eigen ouder zijn', $out->getData()['error']);

		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'Party "50%" cannot be its own parent'], 400));
		$this->assertSame('Partij "50%" kan niet haar eigen ouder zijn', $out->getData()['error']);

		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'Party "a-1" cannot be its own parent, twice'], 400));
		$this->assertSame('Party "a-1" cannot be its own parent, twice', $out->getData()['error']);

		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'Calendar personal not found for user'], 404));
		$this->assertSame('Agenda personal niet gevonden voor de gebruiker', $out->getData()['error']);

		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'Object with id 94ca3488-208e-4843-ae57-1d59431ca177 not found'], 404));
		$this->assertSame('Object met id 94ca3488-208e-4843-ae57-1d59431ca177 niet gevonden', $out->getData()['error']);
	}//end testATemplatedRefusalIsTranslatedWithItsValue()

	/**
	 * The flow, schema and party refusals of #1904 area 15 read Dutch with their value; a
	 * fixed sentence that starts like a template is its own key, and a longer refusal is
	 * not taken for the shorter template it starts with.
	 *
	 * @return void
	 */
	public function testTheAreaFifteenTemplatesCarryTheirValue(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'No such flow: 7c1d'], 404));
		$this->assertSame('Deze flow bestaat niet: 7c1d', $out->getData()['error']);

		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'No schema 12'], 404));
		$this->assertSame('Geen schema 12', $out->getData()['error']);

		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'No schema declares this notification'], 404));
		$this->assertSame('Geen enkel schema declareert deze melding', $out->getData()['error']);

		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'Object "p-1" is not a party'], 400));
		$this->assertSame('Object "p-1" is geen partij', $out->getData()['error']);

		$longer = 'Object "p-1" is not a party: its schema declares no party model';
		$out    = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => $longer], 400));
		$this->assertSame($longer, $out->getData()['error']);
	}//end testTheAreaFifteenTemplatesCarryTheirValue()

	/**
	 * A refusal that lists its values after a fixed sentence (#1904) reads Dutch with
	 * the list kept as sent.
	 *
	 * @return void
	 */
	public function testAListedValueRefusalCarriesItsList(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'Unknown link kind: foo, bar.'], 422));
		$this->assertSame('Onbekende soort koppeling: foo, bar.', $out->getData()['error']);

		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'You may not change these fields on this view: owner, isPublic'], 403));
		$this->assertSame('Je mag deze velden van deze weergave niet wijzigen: owner, isPublic', $out->getData()['error']);
	}//end testAListedValueRefusalCarriesItsList()

	/**
	 * A template that opens with its value (#1904 area 17) still reads Dutch, and a
	 * message that merely ends like it is left alone.
	 *
	 * @return void
	 */
	public function testATemplateThatOpensWithItsValueIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => '"openregister/core" follows no bundle'], 404));
		$this->assertSame('"openregister/core" volgt geen bundel', $out->getData()['error']);

		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'It follows no bundle'], 404));
		$this->assertSame('It follows no bundle', $out->getData()['error']);
	}//end testATemplateThatOpensWithItsValueIsTranslated()

	/**
	 * A template with two values carries both, in order (#1904 area 18).
	 *
	 * @return void
	 */
	public function testATemplateWithTwoValuesCarriesBoth(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'API version 1 has been withdrawn. Use version 2.'], 410));
		$this->assertSame('API-versie 1 is ingetrokken. Gebruik versie 2.', $out->getData()['error']);
	}//end testATemplateWithTwoValuesCarriesBoth()

	/**
	 * A lifecycle refusal that a write hook raises (#1904 area 19) carries its three
	 * values, in order, into the caller's language.
	 *
	 * @return void
	 */
	public function testALifecycleRefusalCarriesItsThreeValues(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'No transition allows moving "status" from "open" to "closed".', 'errors' => ['code' => 'lifecycle-invalid-transition']], 422));
		$this->assertSame('Geen overgang staat toe om "status" van "open" naar "closed" te zetten.', $out->getData()['error']);
		$this->assertSame(['code' => 'lifecycle-invalid-transition'], $out->getData()['errors']);
	}//end testALifecycleRefusalCarriesItsThreeValues()

	/**
	 * The shorter 'Object %s not found' (#1904 area 20) does not take the message the
	 * earlier 'Object with id %s not found' template answers: the first match wins.
	 *
	 * @return void
	 */
	public function testTheEarlierTemplateWinsOverAShorterOne(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'Object 7c1d not found'], 404));
		$this->assertSame('Object 7c1d niet gevonden', $out->getData()['error']);

		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'Object with id 7c1d not found'], 404));
		$this->assertSame('Object met id 7c1d niet gevonden', $out->getData()['error']);
	}//end testTheEarlierTemplateWinsOverAShorterOne()

	/**
	 * The fixed sentence that shares the start of the 'No schema %s' template is a key in
	 * every backend locale, so it is never translated through the template.
	 *
	 * @return void
	 */
	public function testTheNotificationSchemaRefusalIsInEveryCatalogue(): void {
		$key   = 'No schema declares this notification';
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			$this->assertArrayHasKey($key, $translations, basename($file));
			if (basename($file) !== 'en.json') {
				$this->assertNotSame($key, $translations[$key], basename($file));
			}
		}
	}//end testTheNotificationSchemaRefusalIsInEveryCatalogue()

	/**
	 * The fixed refusals of the integration links (calendar, Deck, mail, contact, task,
	 * note, Talk, xWiki, OpenProject, Polls, Cospend, Analytics, Photos, shares) are keys
	 * in every backend locale, translated everywhere but English (#1904 areas 5 to 8).
	 *
	 * @return void
	 */
	public function testTheIntegrationLinkRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Calendar event not found',
			'Calendar object is not a VEVENT',
			'Calendar object is not a VTODO',
			'Deck card not found',
			'Deck link not found',
			'Deck is not available',
			'Mail account not found',
			'Mail account not accessible to this user',
			'Task not found',
			'Contact not found',
			'Contact link not found',
			'Note not found',
			'Card already linked to this object',
			'Page already linked to this object',
			'Work package already linked to this object',
			'Room already linked to this object',
			'Report already linked to this object',
			'Project already linked to this object',
			'Poll already linked to this object',
			'Talk link not found',
			'xWiki link not found',
			'Time-tracker link not found',
			'Poll link not found',
			'Talk room not found',
			'Poll not found',
			'Photos album not found',
			'Share not found',
			'Title is required',
			'Page title is required',
			'Subject is required',
			'Space is required',
			'URL is required',
			'Report name is required',
			'Project name is required',
			'User not found',
			'Unsupported share type',
			'Party not found',
			'You may not change this object, so you cannot share its files.',
			'This schema does not allow external Talk participants',
			'Unknown entry type',
			'TimeManager entry not found',
			'Photo link not found',
			'Party link not found',
			'POI already linked to this object',
			'Operation already linked to this object',
			'OpenProject link not found',
			'Only administrators can unlink Flow operations',
			'Only administrators can link Flow operations',
			'Maps POI not found',
			'Map link not found',
			'Flow operation not found',
			'Flow link not found',
			'Entry already linked to this object',
			'Cospend project not found',
			'Cospend link not found',
			'Cospend bill not found',
			'Collectives page not found',
			'Collective link not found',
			'Bookmark not found',
			'Bookmark link not found',
			'Bookmark already linked to this object',
			'Bill already linked to this object',
			'Analytics report not found',
			'Analytics link not found',
			'Album already linked to this object',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheIntegrationLinkRefusalsAreInEveryCatalogue()

	/**
	 * The account, share, party, time-booking and external-table refusals are keys in
	 * every backend locale, translated everywhere but English (#1904 area 9).
	 *
	 * @return void
	 */
	public function testTheAccountAndSourceRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Invalid URL provided',
			'Invalid email address',
			'File does not belong to this object',
			'Current password is incorrect',
			'Avatar image must be smaller than 5 MB',
			'Authentication required',
			'A party query needs a search term',
			'No pending deactivation request',
			'Invalid expiration date',
			'Link a TimeManager client or task to this object before booking time on it',
			'This external table has no primary key; rows cannot be updated or deleted.',
			'The update contains no writable columns.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheAccountAndSourceRefusalsAreInEveryCatalogue()

	/**
	 * The general sign-in, admin-right and not-found refusals are keys in every backend
	 * locale, translated everywhere but English (#1904 area 10).
	 *
	 * @return void
	 */
	public function testTheGeneralRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Unauthorized',
			'Not signed in.',
			'No such flow',
			'Admin privileges required',
			'Schema not found',
			'Not found',
			'Request not permitted',
			'Entry not found',
			'Event not found',
			'Register or schema not found',
			'Not authenticated',
			'Access forbidden',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheGeneralRefusalsAreInEveryCatalogue()

	/**
	 * The configuration store's bundle, install, publish, trust, discovery and fetch
	 * refusals, the webhook body refusals and the test-run and recompute request refusals
	 * are keys in every backend locale, translated everywhere but English, with the
	 * camelCase names they mention kept (#1904).
	 *
	 * @return void
	 */
	public function testTheStoreWebhookAndRequestRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'A bundle needs a type.',
			'An install needs a type.',
			'An install needs a repo and a path.',
			'A publish needs a type, repo and path.',
			'A trust update needs a field or a trustKey.',
			'Discovery needs a topic.',
			'A fetch needs a repo and a path.',
			'The body must be JSON.',
			'The body is larger than 1 MB.',
			'A test run needs a flowId.',
			'Send either ids or filters, not both',
			'A scope is required',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) === 'en.json') {
					continue;
				}

				$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				preg_match_all('/\\b[a-z]+[A-Z][A-Za-z]*\\b/', $key, $names);
				foreach ($names[0] as $name) {
					$this->assertStringContainsString($name, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheStoreWebhookAndRequestRefusalsAreInEveryCatalogue()

	/**
	 * The data subject request, endpoint, export, file, hardening, inbound message,
	 * application, audit report, content report and note refusals are keys in every backend
	 * locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheDataSubjectHardeningFileAndNoteRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Object not found, not authorised, or immutable',
			'Invalid, expired, or already-used download token.',
			'Not found or not authorised.',
			'Authentication required.',
			'You are not authorised to act on this case.',
			'Object not found or update failed',
			'Admin privileges required to drive DSAR operations',
			'Endpoint not found',
			'Name and endpoint path are required',
			'Export profile not found',
			'The file of this export could not be opened.',
			'You may not read this file',
			'No such account.',
			'This account is not barred.',
			'That password was not confirmed.',
			'No such held grant.',
			'The message could not be read.',
			'Application not found',
			'Only administrators may generate audit reports.',
			'Reading reported content requires the reviewer group',
			'Visibility must be either internal or public',
			'This instance cannot restrict a note to groups',
			'File not found.',
			'No text has been extracted from this file yet.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheDataSubjectHardeningFileAndNoteRefusalsAreInEveryCatalogue()

	/**
	 * The last fixed 4xx refusals of #1904 (the counts shape and the activity object
	 * parameter) are keys in every backend locale, translated everywhere but English.
	 *
	 * @return void
	 */
	public function testTheCountsAndActivityObjectRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'counts must be an array of { register, schema, filter? } entries',
			'object query param must be in the form {register}/{schema}/{id}',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
					$this->assertStringContainsString('register, schema', str_replace('}/{', ', ', $translations[$key]), basename($file));
				}
			}
		}
	}//end testTheCountsAndActivityObjectRefusalsAreInEveryCatalogue()

	/**
	 * The object API, consistency repair, permissions audit, revert, schema migration,
	 * selectielijst, settings, transfer, webhook and configuration fetch refusals are keys
	 * in every backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheSettingsMigrationAndWebhookRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'A "plan" array is required',
			'Both "property" and "to" are required',
			'Configuration has no source URL',
			'Configuration is not from a remote source',
			'Failed to initiate transfer.',
			'Failed to list webhooks',
			'Failed to retrieve webhook logs',
			'Interval must be 0 (disabled) or at least 300 seconds (5 minutes)',
			'Invalid config',
			'Invalid migration plan',
			'Missing provider',
			'Must specify either datetime, auditTrailId, or version',
			'Name the check whose finding this repairs.',
			'POST on presence only departs, with _method=DELETE',
			'Send the selectielijst as an uploaded "file", or inline as "contents" with a "filename"',
			'The auditor group is not available',
			'_upsertOn and _failIfExists ask opposite things; send one of them.',
			'accentInsensitive must be true or false.',
			'format must be csv or json, and level group or user',
			'geocode requires either ?q=<address> or ?lon=&lat=',
			'include must be a list of relationRows, incoming or files.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheSettingsMigrationAndWebhookRefusalsAreInEveryCatalogue()

	/**
	 * The calculation, configuration, contact, deleted-object, flow, mapping, message
	 * dispatch, names, OpenAPI, purpose, quality audit and record export refusals are keys
	 * in every backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheFlowMappingDispatchAndAuditRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'A "calculation" object carrying an "expression" is required.',
			'A purpose with that code already exists',
			'Both `inputObject` and `mapping` are required',
			'Could not create share',
			'Failed to fetch configuration details',
			'Failed to fetch configurations',
			'Flow operations are configured by administrators',
			'Invalid app ID.',
			'Invalid request: ids array is required in request body',
			'Mapping error',
			'Missing required field: id',
			'Missing required parameter: subject',
			'More than one suspended run carries this key. Nothing was signalled; address the run by its uuid instead.',
			'No valid IDs provided in request',
			'Quality audit not found',
			'Quality audit run not found',
			'The OpenAPI document is not installed',
			'The audit trail for this object could not be read',
			'The conformance report is not available',
			'The dry run could not be completed.',
			'The record could not be exported.',
			'Use POST /contacts to link an existing contact',
			'_includeDestroyed needs deletedSince, an ISO 8601 date-time such as 2026-10-05T00:00:00+00:00',
			'deletedSince must be an ISO 8601 date-time, such as 2026-10-05T00:00:00+00:00',
			'object must name register, schema and id',
			'replyTo must be an e-mail address',
			'rows must be a list',
			'to must be an e-mail address or a list of them',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheFlowMappingDispatchAndAuditRefusalsAreInEveryCatalogue()

	/**
	 * The notification, search, tag, access link, export, keyed write and relation
	 * refusals are keys in every backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheNotificationSearchTagAndRelationRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'A "group" is required',
			'A "subject" is required',
			'A "template" object, or "reset": true, is required',
			'A derived object needs an "object" body to start from',
			'A reference recorded from text needs an "anchor", or nothing can withdraw it',
			'An "endsAt" is required',
			'Another call is writing the record with this key. Try again.',
			'Authentication is required',
			'Both "schema" and "notification" are required',
			'Both "startsAt" and "endsAt" must be readable moments',
			'Both start and end (the visible date range) are required',
			'Failed to load dashboard',
			'Geo filtering primitives not configured',
			'Invalid GitHub token',
			'No such relation on this object',
			'Register not found or not accessible',
			'Schema not found or not accessible',
			'Tag name is required',
			'The key could not be looked up, so nothing was written. Try again.',
			'The sender parameter is required',
			'This export has expired. Its file was removed; the record stays.',
			'This export was handed over directly and left no file to download.',
			'This link does not allow that.',
			'This link is closed with a password.',
			'This object changed since you read it. Re-read it and try again.',
			'Token is required',
			'User not authenticated',
			'You may read this object but not change it, so you cannot change its tags.',
			'audienceGroups must be a list of group ids',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheNotificationSearchTagAndRelationRefusalsAreInEveryCatalogue()

	/**
	 * The upload, configuration upload, credential share and app store refusals are keys
	 * in every backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheUploadCredentialAndStoreRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Every share entry needs a type of user or group and a non-blank id',
			'Expected only 1 file.',
			'Failed to decode JSON input',
			'Failed to decode JSON input.',
			'Failed to decode file content as JSON or YAML',
			'Failed to parse response body as JSON or YAML',
			'Failed to parse response body as JSON or YAML.',
			'Installing a store item requires an administrator.',
			'Invalid app id',
			'Malformed install target.',
			'Malformed item slug.',
			'Missing one of these keys in your POST body: file, url or json.',
			'The file must be sent as an uploaded file (multipart/form-data).',
			'The store item could not be resolved.',
			'The uploaded file is empty or cannot be read.',
			'The uploaded file is not valid JSON or YAML.',
			'This app declares no store.',
			'This store declares an install posture this server cannot enforce.',
			'This store does not install into a target.',
			'Upstream request failed',
			'sharedWith must be an array',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheUploadCredentialAndStoreRefusalsAreInEveryCatalogue()

	/**
	 * The trash recovery-window, register template, redaction review/custody, record template
	 * and anonymisation refusals are keys in every backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheTrashRedactionAndAnonymisationRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Administrator privileges are required to access anonymisation backend settings',
			'Administrator privileges are required to read the anonymisation pipeline',
			'Invalid method; expected one of: %s',
			'Only a signed-in person can check a document.',
			'Register or schema not found: %s',
			'This object can still be restored until %s. Destroying it before then requires the window to be waived explicitly.',
			'You cannot read this file.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheTrashRedactionAndAnonymisationRefusalsAreInEveryCatalogue()

	/**
	 * A case plan's 403 and 400 refusals read Dutch, each template keeping its values (#1904).
	 *
	 * @return void
	 */
	public function testACasePlanRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => "Verb 'complete' denied: no acting identity."], 403));
		$this->assertSame("Handeling 'complete' geweigerd: geen handelende identiteit.", $out->getData()['error']);

		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => "The case cannot finish while required item 'intake' is 'active'."], 400));
		$this->assertSame("De zaak kan niet worden afgerond zolang verplicht item 'intake' 'active' is.", $out->getData()['error']);
	}//end testACasePlanRefusalIsTranslated()

	/**
	 * The case plan access, key, result, finish and concurrency refusals are keys in every backend locale,
	 * translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheCasePlanRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			"Verb '%s' denied: no acting identity.",
			"Verb '%s' denied: the caller holds none of the item's authorizations.",
			"Verb '%s' denied: no authorization is declared for this item or its plan, so only an administrator may perform it.",
			"Verb 'list-items' denied: listing plan items across cases is an administrator's read.",
			"Item key '%s' already exists in this plan.",
			"Result '%s' is not in the case's allowed set [%s].",
			"The case cannot finish while required item '%s' is '%s'.",
			"Plan item '%s' was moved concurrently out of '%s'; this transition was not applied.",
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheCasePlanRefusalsAreInEveryCatalogue()

	/**
	 * The sync record, MCP, API token, rate-limit and malware scan
	 * refusals are keys in every backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheSyncMcpAndMalwareRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'No %s token provided',
			'No OAuth authorization server is configured for the MCP endpoint',
			'This source has no such record',
			'Too many requests',
			'Upload refused: archive member "%s" could not be scanned (%s)',
			'Upload refused: malware found in "%s" (%s)',
			'resolutions must be a list of {recordId, action}',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheSyncMcpAndMalwareRefusalsAreInEveryCatalogue()

	/**
	 * The inbox due-window 400 and the calendar feed scope refusal read Dutch, the template keeping its values (#1904).
	 *
	 * @return void
	 */
	public function testADueWindowOrFeedScopeRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'dueAfter is not a valid instant'], 400));
		$this->assertSame('dueAfter is geen geldig tijdstip', $out->getData()['error']);

		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['message' => "'week' is not a feed scope: use schema or view."], 400));
		$this->assertSame("'week' is geen feedbereik: gebruik schema or view.", $out->getData()['message']);
	}//end testADueWindowOrFeedScopeRefusalIsTranslated()

	/**
	 * The deny-list, due-window and feed-scope refusals are keys in every backend locale, translated everywhere
	 * but English (#1904).
	 *
	 * @return void
	 */
	public function testTheDenyListDueWindowAndFeedScopeRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'A deny list is required: {"deny": {"read": ["group"]}}',
			'dueAfter is not a valid instant',
			'dueBefore is not a valid instant',
			"'%s' is not a feed scope: use %s.",
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheDenyListDueWindowAndFeedScopeRefusalsAreInEveryCatalogue()

	/**
	 * The archival (destruction list, nomination, classification) and whole-base import
	 * refusals are keys in every backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheArchivalAndWholeBaseImportRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'A reviewer is a user id, or null to unassign',
			'Destruction list not found',
			'None of the objects may be destroyed now, so no list was created.',
			'Recomputing a nomination is recorded, so a reason is required',
			'Record not found',
			'The classification must be a selectielijst category (text) or null',
			'This destruction list has no entry for that record',
			'This entry has no reviewer; assign one before it can be answered',
			'This entry is somebody else\'s to answer',
			'This schema declares no archiving, so the record has no classification to set',
			'This schema declares no archiving, so there is nothing to nominate',
			'Importing a whole base is not available',
			'Only administrators may create registers, so only they may import a whole base',
			'Only administrators may import a whole base, so only they may roll one back',
			'Rolling back a whole base is not available',
			'The proposal changes are not valid JSON',
			'The row detail of this import run was pruned by the retention pass',
			'retryOf names an import run by its id',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheArchivalAndWholeBaseImportRefusalsAreInEveryCatalogue()

	/**
	 * A case plan stage refusal reads Dutch, keeping the stage key (#1904).
	 *
	 * @return void
	 */
	public function testACasePlanStageRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => "Stage 'intake' is not active; an ad-hoc item is attached to a live stage."], 400));
		$this->assertSame("Fase 'intake' is niet actief; een ad-hocitem wordt aan een lopende fase gekoppeld.", $out->getData()['error']);
	}//end testACasePlanStageRefusalIsTranslated()

	/**
	 * The case plan state, stage and enable refusals are keys in every backend locale, translated everywhere but
	 * English (#1904).
	 *
	 * @return void
	 */
	public function testTheCasePlanStageRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			"'%s' is not a plan-item state.",
			"No stage '%s' exists in this plan.",
			"'%s' is not a stage; an ad-hoc item is attached to a stage or to the plan root.",
			"Plan item '%s' is not enableable: it must be discretionary, available, under an active parent, with its entry criteria satisfied.",
			"Stage '%s' is not active; an ad-hoc item is attached to a live stage.",
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheCasePlanStageRefusalsAreInEveryCatalogue()

	/**
	 * The 422 for a case plan that does not settle reads Dutch, keeping the object and the pass count, and is a key
	 * in every backend locale (#1904).
	 *
	 * @return void
	 */
	public function testACasePlanCascadeBoundRefusalIsTranslated(): void {
		$message = 'Case-plan evaluation of object abc did not settle within 32 passes (MAX_CASCADE_DEPTH); '
			.'the plan was rolled back to its state before evaluation.';
		$out     = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => $message], 422));
		$this->assertSame(
			'De evaluatie van het zaakplan van object abc kwam niet tot rust binnen 32 rondes (MAX_CASCADE_DEPTH); '
				.'het plan is teruggezet naar de toestand van vóór de evaluatie.',
			$out->getData()['error']
		);

		$key = 'Case-plan evaluation of object %s did not settle within %s passes (MAX_CASCADE_DEPTH); '
			.'the plan was rolled back to its state before evaluation.';
		foreach (glob(__DIR__ . '/../../../l10n/*.json') as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			$this->assertArrayHasKey($key, $translations, basename($file));
			if (basename($file) !== 'en.json') {
				$this->assertNotSame($key, $translations[$key], basename($file));
			}
		}
	}//end testACasePlanCascadeBoundRefusalIsTranslated()

	/**
	 * A case plan ensure refusal reads Dutch, keeping all four ids (#1904).
	 *
	 * @return void
	 */
	public function testACasePlanAnchorRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'The plan on this object is anchored to register 1 schema 2, not register 3 schema 4.'], 400));
		$this->assertSame('Het plan op dit object is verankerd aan register 1 schema 2, niet aan register 3 schema 4.', $out->getData()['error']);
	}//end testACasePlanAnchorRefusalIsTranslated()

	/**
	 * The case plan ensure and date refusals are keys in every backend locale, translated everywhere but English
	 * (#1904).
	 *
	 * @return void
	 */
	public function testTheCasePlanEnsureRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			"'%s' exists as a %s on this object; it cannot be ensured as a %s.",
			"'%s' (%s) cannot carry state '%s'; its lifecycle reaches %s.",
			"The plan on this object is anchored to register %s schema %s, not register %s schema %s.",
			"'%s' is not a date: %s",
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheCasePlanEnsureRefusalsAreInEveryCatalogue()

	/**
	 * The schema, register and organisation management refusals (create, upload, delete,
	 * publish, imports, promotion, parent and membership rights) are keys in every backend
	 * locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheSchemaRegisterAndOrganisationRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Access denied to this organisation',
			'Admin privileges required to upload new schemas',
			'Configuration promotion is not available',
			'Could not determine schema for JSON import; pass a schema parameter.',
			'Deleting a schema and keeping its objects is for administrators.',
			'Deleting a schema with its objects is for administrators.',
			'Failed to set active organisation',
			'Import job not found',
			'Invalid jsonld mapping in schema configuration',
			'Invalid semantic role declaration in schema properties',
			'No property updates provided',
			'Only administrators can promote configuration',
			'Only administrators may create registers',
			'Only administrators may create schemas',
			'Only administrators may publish registers to GitHub',
			'Only an administrator can change orphanCleanup on a schema',
			'Only an administrator can import historic data.',
			'Only an administrator may let a rule read across organisations (crossOrganisation: true)',
			'Only an administrator or an administrator of the parent organisation may make it a parent.',
			'Only an administrator or an administrator of this organisation may change it. Members can read it.',
			'Organisation not found',
			'Schema parameter is required for CSV imports.',
			'This change would break published forms that submit into this schema. Their owning app refuses the change.',
			'This schema has no draft to publish',
			'User does not have permission to manage this register',
			'User does not have permission to manage this schema',
			'You do not have permission to update this schema',
			'importJobId is required',
			'targetOrganisation is required',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheSchemaRegisterAndOrganisationRefusalsAreInEveryCatalogue()

	/**
	 * A bulk job's closed undo window reads Dutch, keeping the action, window and moment (#1904).
	 *
	 * @return void
	 */
	public function testABulkJobUndoWindowRefusalIsTranslated(): void {
		$message = 'The action set-status can be undone for 3600 seconds after it runs, and that window closed on 2026-12-14T01:00:00+00:00.';
		$out     = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => $message, 'reason' => 'window-expired'], 422));
		$this->assertSame(
			'De actie set-status kan tot 3600 seconden na de uitvoering ongedaan worden gemaakt, en die termijn is verstreken op 2026-12-14T01:00:00+00:00.',
			$out->getData()['error']
		);
		$this->assertSame('window-expired', $out->getData()['reason']);
	}//end testABulkJobUndoWindowRefusalIsTranslated()

	/**
	 * The bulk job undo-ceiling and undo-window refusals are keys in every backend locale, translated everywhere
	 * but English (#1904).
	 *
	 * @return void
	 */
	public function testTheBulkJobUndoRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'This instance stores at most %s bytes of undo data per bulk job, and this one would store more. '
				.'Narrow the selection, write fewer properties, or ask an administrator to raise the ceiling.',
			'The action %s can be undone for %s seconds after it runs, and that window closed on %s.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheBulkJobUndoRefusalsAreInEveryCatalogue()

	/**
	 * The object API refusals (create and update rights, key lookups, upserts, locks, copy,
	 * move, merge and whole-schema validation) are keys in every backend locale, translated
	 * everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheObjectApiRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Schema not found.',
			'This schema declares no identity, so its objects have no key.',
			'No object has this key.',
			'More than one object has this key.',
			'You may not create objects in this schema.',
			'You may not update this object.',
			'An upsert needs a signed-in caller.',
			'Object not found in specified register/schema',
			'Only an administrator may break a lock',
			'This object was not locked, so no lock was released.',
			'A copy always creates a new object; it cannot upsert.',
			'Name the register and the schema this object is moving to.',
			'No such register or schema',
			'You may not move this object there.',
			'You may not merge these objects.',
			'Validating every object of a schema is for administrators.',
			'Register and schema parameters are required',
			'Name the property whose options you want, with ?property=<name>.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheObjectApiRefusalsAreInEveryCatalogue()

	/**
	 * The configuration, GitHub/GitLab publish, federation share, mapping, import preview and
	 * inbound message refusals are keys in every backend locale, translated everywhere but
	 * English (#1904).
	 *
	 * @return void
	 */
	public function testTheConfigurationFederationAndImportRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Configuration not found',
			'Owner and repo parameters are required',
			'Namespace and project parameters are required',
			'Only administrators may publish configurations to GitHub',
			'Only administrators may publish configurations to GitLab',
			'Only local configurations can be published',
			'Invalid source. Must be "github" or "gitlab"',
			'Missing required parameters: owner, repo, path',
			'Invalid, unaccepted or revoked share',
			'Could not read shared object',
			'Invalid share or read-only',
			'This share does not cover the object to create',
			'Not permitted for this recipient',
			'Mapping not found',
			'Import preview not found',
			'File not found or access denied',
			'This file is not a message',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheConfigurationFederationAndImportRefusalsAreInEveryCatalogue()

	/**
	 * The audit trail, bulk write, bulk job and deleted-object refusals are keys in every
	 * backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheAuditBulkAndDeletedRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Audit trail entries cannot be deleted',
			'Audit trail entries cannot be modified',
			'Audit trail not found',
			'identifier parameter is required',
			'Invalid register ID. Must be numeric.',
			'Invalid schema ID. Must be numeric.',
			'Invalid input. "uuids" array is required.',
			'Invalid input. "objects" array is required.',
			'User does not have permission to bulk-write objects on this schema',
			'Deleting every object of a schema or register is for administrators.',
			'Streaming bulk saves are for administrators. Send the batch without "stream".',
			'No such bulk job',
			'Object is not deleted',
			'User does not have permission to restore this object',
			'No object IDs provided',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheAuditBulkAndDeletedRefusalsAreInEveryCatalogue()

	/**
	 * The archival and selectielijst refusals were Dutch literals for every caller; they are
	 * English keys now, present in every backend locale and translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheArchivalRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Not authenticated',
			'Insufficient rights: the archivist role is required',
			'Second approval must be from a different archivist',
			'A reason for the rejection is required',
			'A reason for the legal hold is required',
			'A reason for releasing the legal hold is required',
			'objectId or schemaId is required',
			'registerId is required for a schema-wide legal hold',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheArchivalRefusalsAreInEveryCatalogue()

	/**
	 * The webhook, notification broadcast, group preference, template, scheduled report,
	 * view and transfer refusals are keys in every backend locale, translated everywhere
	 * but English (#1904).
	 *
	 * @return void
	 */
	public function testTheWebhookNotificationAndViewRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Webhook not found',
			'Webhook log not found',
			'Cannot retry a successful webhook delivery',
			'No payload available for retry',
			'Administrator privileges are required to manage webhooks',
			'Name and URL are required',
			'Unknown broadcast',
			'Unknown group',
			'Not a member of that group',
			'You do not administer that group',
			'Administrator required',
			'Scheduled report not found',
			'View not found',
			'A rejection needs a reason.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheWebhookNotificationAndViewRefusalsAreInEveryCatalogue()

	/**
	 * The OAuth connection, configuration store, schema migration, suspended-run signal,
	 * timeline admin, task note, duplicate reversal and session refusals are keys in every
	 * backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheConnectionStoreMigrationAndSessionRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Note message is required',
			'Connection not permitted',
			'Invalid connection request',
			'No store credential selected. Choose a GitHub credential in the Configuration store settings.',
			'No register contains this schema',
			'Run does not belong to this schema',
			'No suspended run is waiting for this key. The signal was not stored.',
			'No such entry kind',
			'No such reference pattern',
			'No such text block',
			'A search needs a term',
			'A reversal needs two objects.',
			'No session',
			'No active user session',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheConnectionStoreMigrationAndSessionRefusalsAreInEveryCatalogue()

	/**
	 * The rights and not-found refusals of contacts, integrations, grants, permissions,
	 * delegation, shares, parties, TMLO, OAuth providers, export keys and migrations are
	 * keys in every backend locale, translated everywhere but English (#1904 rights area).
	 *
	 * @return void
	 */
	public function testTheRightsAndNotFoundRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'The change could not be saved.',
			'You may not change this object, so you cannot change its contacts.',
			'You may not change this object, so you cannot change its integrations.',
			'Only an administrator may list the grants over another user.',
			'No such export key.',
			'Migration not found',
			'Reading who has access to this object needs the right to read its grants',
			'Reading who holds rights on this object needs the manage permission',
			'No such share',
			'No party holds that address',
			'TMLO is not enabled on this register',
			'This provider is not configured on this server',
			'Unknown user',
			'Not signed in',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheRightsAndNotFoundRefusalsAreInEveryCatalogue()

	/**
	 * The collections, object-action, timeline and duplicate-pair refusals are keys in
	 * every backend locale, translated everywhere but English (#1904 objects area).
	 *
	 * @return void
	 */
	public function testTheCollectionTimelineAndDuplicateRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Objects of this schema do not join collections',
			'Changing the collections of this object needs the right to update it',
			'Collection not found',
			'No such schema',
			'No such object',
			'Only an administrator declares what the timeline can carry',
			'Only someone who may manage this object can restrict an entry to groups',
			'This entry was not made from an inbound message',
			'A dismissal needs two different objects.',
			'You are not in a group this schema allows to dismiss duplicate pairs.',
			'One of the objects could not be read.',
			'This pair has no dismissal to undo.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheCollectionTimelineAndDuplicateRefusalsAreInEveryCatalogue()

	/**
	 * The flow builder's and flow runs' refusals (a nameless flow, a missing version or
	 * object, an assigned step, a run move without a reason, a missing flow right) are
	 * keys in every backend locale, translated everywhere but English (#1904 flow area).
	 *
	 * @return void
	 */
	public function testTheFlowRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'A flow needs a name.',
			'No such version',
			'No such object.',
			'You do not have permission to act on this object.',
			'This step is assigned; sign in as the assignee to answer it.',
			'This step is assigned to someone else.',
			'Say why these runs are being moved. The reason is kept on each of them.',
			'You do not have the "flow.update" right.',
			'Sign in to try a code step.',
			'Name the object: register, schema and objectId.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheFlowRefusalsAreInEveryCatalogue()

	/**
	 * The flow, retention, rights-matrix, standard-import, credential and delegation refusals
	 * are keys in every backend locale, translated everywhere but English (#1904 area 11).
	 *
	 * @return void
	 */
	public function testTheRetentionCredentialAndDelegationRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Flow authorization is unavailable.',
			'Second approval must be from a different archivist',
			'Rejection reason is required',
			'Destruction list is not in reviewable status',
			'Release reason is required',
			'Only an administrator can preview a rights matrix',
			'This schema was not imported from a standard; nothing to update from.',
			'Credential must be reconnected',
			'No such delegation request.',
			'No such delegation.',
			'The payload must be a JSON object.',
			'Invalid credential request',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheRetentionCredentialAndDelegationRefusalsAreInEveryCatalogue()

	/**
	 * The email and event link, shared-configuration, trust-configuration, migration-run,
	 * survivorship and case-plan refusals are keys in every backend locale, translated
	 * everywhere but English (#1904 area 12).
	 *
	 * @return void
	 */
	public function testTheSharedConfigurationAndLinkRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'You may not change this object, so you cannot change its emails.',
			'You may not change this object, so you cannot change its events.',
			'You are not allowed to package configuration for sharing.',
			'You are not allowed to install shared configuration.',
			'You are not allowed to publish configuration.',
			'You are not allowed to browse shared configuration.',
			'You are not allowed to fetch shared configuration.',
			'Only an administrator may read the trust configuration.',
			'Only an administrator may change the trust configuration.',
			'Run not found',
			'Object not found.',
			'This object has no case plan.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheSharedConfigurationAndLinkRefusalsAreInEveryCatalogue()

	/**
	 * The required-parameter refusals are keys in every backend locale, translated
	 * everywhere but English with each parameter name kept verbatim (#1904 area 14).
	 *
	 * @return void
	 */
	public function testTheRequiredParameterRefusalsKeepTheirParameterNames(): void {
		$keys  = [
			'name is required',
			'groupBy is required',
			'operationId is required',
			'calendarUri and eventUid are required',
			'objectId and reason are required',
			'schemaId and reason are required',
			'mailAccountId and messageId are required',
			'urn parameter is required',
			'url parameter is required',
			'urns array is required',
			'mailbox query parameter is required',
			'Event summary is required',
			'bookmarkId is required',
			'pageId is required',
			'collectiveId is required',
			'kvkNumber is required',
			'displayName is required',
			'cardId is required',
			'favoriteId is required',
			'partyUuid is required',
			'fileId is required',
			'boardId and stackId are required',
			'boardId, stackId and title are required',
			'lat and lng are required',
			'from and to are required',
			'source and path are required',
			'title is required',
			'address is required',
			'bsn is required',
			'status is required',
			'endpoint is required',
			'sender parameter is required',
			'mailAccountId and mailMessageId are required',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) === 'en.json') {
					continue;
				}

				$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				preg_match_all('/\\b[a-z]+[A-Z][A-Za-z]*\\b/', $key, $names);
				foreach ($names[0] as $name) {
					$this->assertStringContainsString($name, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheRequiredParameterRefusalsKeepTheirParameterNames()

	/**
	 * Every template is a key in every backend locale, and every translation keeps as many
	 * `%s` as its template and no other `%`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-with-a-value-in-it-answers-in-the-callers-language-too-req-i18n-be-002
	 */
	public function testEveryTemplateIsInEveryCatalogueWithItsPlaceholder(): void {
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach (ErrorMessageTranslationMiddleware::TEMPLATES as $template) {
				$values = substr_count($template, '%s');
				$this->assertSame($values, substr_count($template, '%'), 'template ' . $template);
				$this->assertArrayHasKey($template, $translations, basename($file));
				$this->assertSame($values, substr_count($translations[$template], '%s'), basename($file) . ': ' . $template);
				$this->assertSame($values, substr_count($translations[$template], '%'), basename($file) . ': ' . $template);
			}
		}
	}//end testEveryTemplateIsInEveryCatalogueWithItsPlaceholder()

	/**
	 * A translator failure keeps the refusal as it was.
	 *
	 * @return void
	 */
	public function testATranslatorFailureKeepsTheRefusal(): void {
		$response = new JSONResponse(['message' => 'You may not change this object.'], 403);

		$out = $this->middleware(broken: true)->afterController(null, 'x', $response);

		$this->assertSame([403, 'You may not change this object.'], [$out->getStatus(), $out->getData()['message']]);
	}//end testATranslatorFailureKeepsTheRefusal()

	/**
	 * REQ-I18N-BE-003: the findings in `errors` read Dutch; property names and codes stay.
	 *
	 * @return void
	 */
	public function testFindingsInsideErrorsAreTranslated(): void {
		$response = new JSONResponse(
			[
				'message' => 'Validation failed',
				'errors' => [
					['property' => 'title', 'code' => 'required-when', 'message' => 'Required when requestType eq Klacht'],
					['property' => 'title', 'code' => 'title', 'error' => 'You may not change this object.'],
				],
			],
			422
		);

		$out = $this->middleware()->afterController(null, 'create', $response);

		$this->assertSame(
			[
				'message' => 'Validatie mislukt',
				'errors' => [
					['property' => 'title', 'code' => 'required-when', 'message' => 'Verplicht als requestType eq Klacht'],
					['property' => 'title', 'code' => 'title', 'error' => 'Je mag dit object niet wijzigen.'],
				],
			],
			$out->getData()
		);
	}//end testFindingsInsideErrorsAreTranslated()

	/**
	 * REQ-I18N-BE-003: a hook refusal (the required-when guard) carries its findings
	 * in errors.errors[] and joins them into one summary; both read Dutch.
	 *
	 * @return void
	 */
	public function testAHookRefusalsNestedFindingsAndTheirSummaryAreTranslated(): void {
		$summary  = 'complaintCategory: Required when requestType eq Klacht. kvkNummer: Required when isCompany eq true.';
		$findings = [
			['property' => 'complaintCategory', 'message' => 'Required when requestType eq Klacht'],
			['property' => 'kvkNummer', 'message' => 'Required when isCompany eq true'],
		];
		$response = new JSONResponse(
			['error' => $summary, 'errors' => ['code' => 'required_when', 'message' => $summary, 'errors' => $findings]],
			422
		);

		$out = $this->middleware()->afterController(null, 'create', $response);

		$dutch = 'complaintCategory: Verplicht als requestType eq Klacht. kvkNummer: Verplicht als isCompany eq true.';
		$this->assertSame(
			[
				'error' => $dutch,
				'errors' => [
					'code' => 'required_when',
					'message' => $dutch,
					'errors' => [
						['property' => 'complaintCategory', 'message' => 'Verplicht als requestType eq Klacht'],
						['property' => 'kvkNummer', 'message' => 'Verplicht als isCompany eq true'],
					],
				],
			],
			$out->getData()
		);
	}//end testAHookRefusalsNestedFindingsAndTheirSummaryAreTranslated()

	/**
	 * A message that is not the join of the findings is never rebuilt, and a finding
	 * without a property leaves every message to the catalogue alone.
	 *
	 * @return void
	 */
	public function testOnlyTheExactSummaryIsRebuilt(): void {
		$findings = [['property' => 'title', 'message' => 'Required when a eq b']];
		$other    = new JSONResponse(['error' => 'title: Required when a eq b', 'errors' => ['message' => 'Something else.', 'errors' => $findings]], 422);
		$partial  = new JSONResponse(['error' => 'x: Required when a eq b.', 'errors' => [['message' => 'Required when a eq b']]], 422);

		$outOther   = $this->middleware()->afterController(null, 'create', $other)->getData();
		$outPartial = $this->middleware()->afterController(null, 'create', $partial)->getData();

		$this->assertSame(
			['title: Required when a eq b', 'Something else.', 'Verplicht als a eq b'],
			[$outOther['error'], $outOther['errors']['message'], $outOther['errors']['errors'][0]['message']]
		);
		$this->assertSame(['x: Required when a eq b.', 'Verplicht als a eq b'], [$outPartial['error'], $outPartial['errors'][0]['message']]);
	}//end testOnlyTheExactSummaryIsRebuilt()

	/**
	 * A guard's `property => sentence` map: a sentence matching a template reads Dutch,
	 * a code or identifier that happens to be a catalogue key is never looked up.
	 *
	 * @return void
	 */
	public function testAPropertyMapTranslatesTemplatesOnly(): void {
		$response = new JSONResponse(
			[
				'error' => '"subtype" cannot be "x" while "type" is "a". Allowed: b, c.',
				'errors' => [
					'code' => 'title',
					'message' => '"subtype" cannot be "x" while "type" is "a". Allowed: b, c.',
					'subtype' => '"subtype" cannot be "x" while "type" is "a". Allowed: b, c.',
					'object' => 'title',
					'status' => 422,
				],
			],
			422
		);

		$out = $this->middleware()->afterController(null, 'update', $response);

		$dutch = '"subtype" kan niet "x" zijn zolang "type" "a" is. Toegestaan: b, c.';
		$this->assertSame(
			[
				'error' => $dutch,
				'errors' => ['code' => 'title', 'message' => $dutch, 'subtype' => $dutch, 'object' => 'title', 'status' => 422],
			],
			$out->getData()
		);
	}//end testAPropertyMapTranslatesTemplatesOnly()

	/**
	 * A 2xx answer's errors are left alone, and a broken translator keeps the findings.
	 *
	 * @return void
	 */
	public function testFindingsOutsideARefusalOrWithABrokenTranslatorStay(): void {
		$findings = ['errors' => [['property' => 'title', 'message' => 'Required when a eq b'], 'title' => 'Required when a eq b']];

		$ok = $this->middleware()->afterController(null, 'x', new JSONResponse($findings, 200));
		$broken = $this->middleware(broken: true)->afterController(null, 'x', new JSONResponse($findings, 400));

		$this->assertSame([$findings, $findings], [$ok->getData(), $broken->getData()]);
	}//end testFindingsOutsideARefusalOrWithABrokenTranslatorStay()

	/**
	 * The refusals services throw (rights on shares, bundles, ownership, deny lists, read
	 * states, watchers and notifications; file names, versions and locks; register delete,
	 * schema resolution and new-object identity) are keys in every backend locale,
	 * translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheRefusalsServicesThrowAreInEveryCatalogue(): void {
		$keys  = [
			'Only the creator of a share may renew it.',
			'Only a live outgoing share can be renewed.',
			'This bundle would change a register you may not manage',
			'This bundle would change a schema you may not manage',
			'Only an administrator may install a bundle that seeds objects',
			'Only the owner or an administrator may change the deny list of this object',
			'The right to manage grants does not let its holder grant access to itself',
			'Emergency access is already held on this record and cannot be extended beyond the administered limit',
			'Only somebody who may edit this record can take ownership of it',
			'Only somebody who may assign every related record can assign this record with its related records',
			'Only somebody who may edit every related record can take ownership of this record with its related records',
			'Only a system operation can hand a record to the system',
			'The right to manage grants does not let its holder name its own group as the owner',
			'Only an administrator, or somebody holding assign on this record, may assign it to somebody else',
			'A read state is private to the user it belongs to',
			'A read state needs a signed-in user',
			'This object cannot carry a read state',
			'This object cannot be watched',
			'Only a user who may edit this object can see who follows it',
			'The object\'s schema could not be read, so its update right cannot be asked',
			'That notification is not yours',
			'Clearing a notification needs a signed-in user',
			'File name contains invalid characters',
			'Source file not found',
			'File versioning is not enabled on this instance',
			'Invalid version ID format',
			'Version not found',
			'Only the lock owner or an admin can unlock this file',
			'Only administrators can force-unlock files',
			'Cannot delete register: objects are still attached.',
			'Schema could not be resolved for this object; provide a valid register/schema.',
			'An identifier of only digits names a stored object by its id and cannot be the uuid of a new object.',
			'No id given to delete',
			'@self.expires must be a date and time, for example 2026-12-31T00:00:00+00:00.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheRefusalsServicesThrowAreInEveryCatalogue()

	/**
	 * The relation-decision shape, draft, condition-group (_where), task, checklist,
	 * portal-task upload, view and object-folder refusals services throw are keys in
	 * every backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheTaskConditionAndViewRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Invalid skipAnonymization shape: must be a boolean',
			'The decision contradicts skipAnonymization',
			'Invalid bases shape: must be null or array of strings',
			'Invalid bases shape: array elements must be strings',
			'Invalid decisionNote shape: must be a string or null',
			'This draft has already left draft.',
			'_where must be a condition group.',
			'_where is not valid JSON for a condition group.',
			'A condition group needs a "type" of "AND" or "OR".',
			'A condition group needs a non-empty "children" list.',
			'A condition must be a group or a leaf.',
			'A condition leaf needs a "field".',
			'A condition leaf needs a "value".',
			'A task trigger needs a source and a reason.',
			'A text field takes text.',
			'A task relation requires both a role and an objectUuid.',
			'The checklist must be a typed array of {id, label, description, checked} items, not a string containing JSON.',
			'The checklist must be a typed array of {id, label, description, checked} items.',
			'Every checklist item requires an id and a label.',
			'A task is blocked while the task it names in blockedBy is open. Name that task in blockedBy; the blocked state cannot be written.',
			'A task cannot wait on itself.',
			'No such task.',
			'No such portal task.',
			'This task requires at least one file (uploadRequired).',
			'This task is anchored to no case object, so a file has nowhere to land.',
			'Every uploaded file needs a name.',
			'View not found or access denied',
			'The object has no folder',
			'Not a folder',
			'Not found in this object',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheTaskConditionAndViewRefusalsAreInEveryCatalogue()

	/**
	 * The case-plan, case transition, bulk-job undo/pause/retry, reindex selection,
	 * import commit, flow timer (SLA, suspension, extension, escalation, working calendar)
	 * and consistency repair refusals are keys in every backend locale, translated
	 * everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheCasePlanJobAndTimerRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'An ad-hoc item cannot declare its own authorization; it derives it from its parent stage or the plan root.',
			'An ad-hoc item cannot be discretionary; it is entered by the act of attaching it.',
			'An ad-hoc item cannot carry children or a flow binding.',
			'A case-plan definition needs a non-empty `items` list.',
			'`settings` must be an object.',
			'`settings.results` must be a list of result names.',
			'`settings.writeThrough` must be an object of field names.',
			'A `zaaktype` document is required.',
			'A `result` is required to finish a case.',
			'A target state `to` is required.',
			'This job wrote nothing, so there is nothing to undo.',
			'An import job cannot be paused. Cancel it and run the import again.',
			'Every member of this job has already been applied, so there is nothing to retry.',
			'This selection holds no objects, so there is nothing to reindex.',
			'Send exactly one selection: a register and schema (with or without filters), or a list of object ids, not both.',
			'Send exactly one selection: a register and schema (with or without filters), or a list of object ids.',
			'A register selection names both the register and the schema by their numeric id.',
			'The filters are an object of object list filters.',
			'The ids are a non-empty list of object ids.',
			'Every id in the list is a non-empty object id.',
			'A commit must name the source file it is committing. Send the file again, or pass its sha256 as sourceHash.',
			'An SLA must have the shape {value, unit}.',
			'Suspending a term requires a non-empty reason: the suspension is itself a decision that has to be evidenced.',
			'An extension override requires an authorizing identity.',
			'Escalation rules must be an array of rules.',
			'An escalation rule is refused without an SLA: a warning before a breach is meaningless without the term it warns about.',
			'An extension requires a non-empty rationale.',
			'A working calendar requires a non-empty slug.',
			'An anchor moment is required; the diagnostic explains a term from a date you choose.',
			'A repair is performed by somebody, and no actor was named.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheCasePlanJobAndTimerRefusalsAreInEveryCatalogue()

	/**
	 * Refusals services build with a value spliced in (bulk-job state, lock holder,
	 * selection ceiling) read Dutch with their values (#1904).
	 *
	 * @return void
	 */
	public function testTheServiceRefusalTemplatesCarryTheirValues(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['message' => 'Only a running job can be paused. This one is completed.'], 409));
		$this->assertSame('Alleen een lopende taak kan worden gepauzeerd. Deze is completed.', $out->getData()['message']);

		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'File is locked by jan'], 423));
		$this->assertSame('Bestand is vergrendeld door jan', $out->getData()['error']);

		$ceiling = 'This instance allows at most 10,000 objects in one bulk job, and this selection holds 12500. '
			. 'Narrow the selection, or ask an administrator to raise the ceiling.';
		$out     = $this->middleware()->afterController(null, 'x', new JSONResponse(['message' => $ceiling], 422));
		$this->assertSame(
			'Deze installatie staat hoogstens 10,000 objecten in één bulktaak toe, en deze selectie bevat er 12500. '
				. 'Verklein de selectie, of vraag een beheerder de grens te verhogen.',
			$out->getData()['message']
		);
	}//end testTheServiceRefusalTemplatesCarryTheirValues()

	/**
	 * The templates of the refusals services build with a value spliced in are keys in
	 * every backend locale, translated everywhere but English, with as many values (#1904).
	 *
	 * @return void
	 */
	public function testTheServiceRefusalTemplatesAreInEveryCatalogue(): void {
		$keys  = [
			'Cannot delete schema: %s objects are still attached.',
			'Field not editable: %s',
			'Invalid capacity: must be one of %s',
			'Invalid decision: must be one of %s',
			'The uuid of a new object is written in lower case: use "%s".',
			'A file with name "%s" already exists for this object',
			'Cannot remove this schema: magic table %s holds rows of a register that no longer exists, so they cannot be checked for a freeze, an archive or a lock.',
			'The selectielijst category "%s" matches no selectielijst row.',
			'The selectielijst category in "%s" must be text.',
			'File is locked by %s',
			'Only a job that has stopped can be undone. This one is %s. Cancel it first, then undo what it managed to write.',
			'The action %s is not reversible, so this job recorded nothing to go back to. Nothing was undone.',
			'This job is already being undone by job %s. Read that one rather than starting a second reversal over the same objects.',
			'Only a running job can be paused. This one is %s.',
			'Only a paused job can be resumed. This one is %s.',
			'Only a job that has stopped can be retried. This one is %s.',
			'This instance allows at most %s objects in one bulk job, and this selection holds %s. Narrow the selection, or ask an administrator to raise the ceiling.',
			'The action %s cannot be committed without a written reason. Nothing was modified.',
			'The action %s refuses a selection spanning more than one schema version. This selection holds %s.',
			'This selection holds more than %s objects, the most one reindex may take. Rebuild the whole index instead.',
			'Property not owned by the registry: %s',
		];
		$this->assertSame([], array_values(array_diff($keys, ErrorMessageTranslationMiddleware::TEMPLATES)));
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				$this->assertSame(substr_count($key, '%s'), substr_count($translations[$key], '%s'), basename($file) . ': ' . $key);
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheServiceRefusalTemplatesAreInEveryCatalogue()

	/**
	 * The sign-in, token, consumer JWT, outside vault, credential broker, flow owner,
	 * schema re-import, Talk and mask-form refusals services throw are keys in every
	 * backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheAuthenticationAndCredentialRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'The issuer was not found',
			'Invalid username or password',
			'Invalid method',
			'Invalid token',
			'Not authorized',
			'Invalid API key',
			'One or more registers/schemas not found',
			'A flow needs a signed-in owner and an active organisation; refusing to create one that belongs to nobody.',
			'The outside vault connection has no login secret.',
			'The outside vault connection is not configured correctly.',
			'A personal credential cannot be read or stored without a signed-in user; pass the acting user.',
			'The outside vault holds no value for this reference.',
			'The outside vault refused the login.',
			'The outside vault could not be reached.',
			'The outside vault gave an unreadable answer.',
			'only an organisation administrator may connect a shared account',
			'Expired broker token',
			'Malformed broker token',
			'GitHub did not issue an installation token.',
			'No token has been provided',
			'The token algorithm is not supported',
			'The token has no time of creation',
			'The token has an invalid issue time',
			'The token has expired',
			'The token is not yet valid',
			'Schema has no recorded import source to update from.',
			'the credential named for re-authorisation is not manageable by this caller',
			'No Talk conversation token was given.',
			'Talk (spreed) is not installed, so no Talk message can be sent.',
			'anonymisation.maskForms must map an entity type to a mask form.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheAuthenticationAndCredentialRefusalsAreInEveryCatalogue()

	/**
	 * Inside errors, a number stays, a list under another key than `errors` is read
	 * as a finding, and a 5xx or non-JSON response is never touched.
	 *
	 * @return void
	 */
	public function testErrorsEntriesThatAreNoSentenceOrFindingStay(): void {
		$data = ['message' => 'Validation failed', 'errors' => ['count' => 3, 'items' => ['message' => 'Validation failed', 'code' => 'x']]];

		$translated = $this->middleware()->afterController(null, 'x', new JSONResponse($data, 422))->getData();
		$server = $this->middleware()->afterController(null, 'x', new JSONResponse($data, 500))->getData();
		$plain = $this->middleware()->afterController(null, 'x', new DataResponse($data, 400))->getData();

		$this->assertSame(
			['message' => 'Validatie mislukt', 'errors' => ['count' => 3, 'items' => ['message' => 'Validatie mislukt', 'code' => 'x']]],
			$translated
		);
		$this->assertSame([$data, $data], [$server, $plain]);
	}//end testErrorsEntriesThatAreNoSentenceOrFindingStay()

	/**
	 * The relation decision, BPMN import, provider decision, correction, archive, task form,
	 * MCP tool, idempotency, graph transfer, survey, redaction, scheduled message, object
	 * folder and chunked upload refusals services throw are keys in every backend locale,
	 * translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheNamedServiceRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'The relation was decided by somebody else in the meantime.',
			'The stored object could not be read, so it was not updated.',
			'Only the owner of this flow can change whose credentials its runs use.',
			'The file declares no bpmn:process, so there is no flow in it.',
			'The file is empty.',
			'Unknown decision.',
			'No enabled app declares this provider.',
			'The decision could not be recorded.',
			'A correction needs a reason. Say why the recorded value is wrong.',
			'A correction needs at least one value to correct.',
			'Cannot archive this object: its register and schema could not be resolved.',
			'This task has no subject object, so its form values have nowhere to be written.',
			'You may not add a task to this task list.',
			'The MCP server address must be an http or https URL.',
			'The credential for the MCP server may not be used by this flow.',
			'The MCP server could not be reached.',
			'The MCP server gave no answer to the call.',
			'A create with this Idempotency-Key is still running.',
			'This Idempotency-Key was already used for another create.',
			'An active run already exists for this schema.',
			'The object already belongs to that organisation',
			'The survey this invitation asks about no longer exists.',
			'This anonymised copy cannot be published: its redaction verdict could not be read.',
			'No such scheduled message on this object',
			'Only the author or a user who may update the object can cancel this message',
			'A file or folder with that name is already here',
			'Upload session not found',
			'Checksum mismatch: the assembled bytes do not have the declared SHA-256',
			'Creating a file from a URL is not available',
			'Send either content or source, not both',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheNamedServiceRefusalsAreInEveryCatalogue()

	/**
	 * The BPMN strict import, provider decision, graph transfer, query export, import cancel,
	 * random sequence, repair, reindex, purpose read, connector, federation, Talk, GraphQL time
	 * limit, provenance, engine task calendar and chunked upload refusals services throw are
	 * keys in every backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheRemainingNamedServiceRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'The file contains constructs this importer refuses, and strict was requested, so no flow was created.',
			'A decision needs the deciding administrator.',
			'The declaration is invalid; there is nothing to decide on.',
			'The declaration narrows a reviewed provider and is admitted without a decision.',
			'A transfer runs only on an approved preview: send the preview\'s digest as approval',
			'The graph or the policies changed since the approved preview: preview again and approve the new plan',
			'The relation walk stopped before it reached every object; a transfer of part of the graph is refused',
			'Name the organisation the object moves to (targetOrganisation)',
			'The result has no list to download. A download needs a query that returns a list of records.',
			'The import was cancelled from its bulk job.',
			'The random sequence has issued every code it has.',
			'This repair queues extractions, and no extraction queue is available to queue them on.',
			'The stored reindex selection names no known kind.',
			'Only a stored register and schema can be read for a purpose.',
			'The connector cannot record a call without its bodies, so the call is not made.',
			'OpenConnector app is not installed or enabled.',
			'The share could not be delivered to the other instance',
			'Talk posting is unavailable: no server container to reach the Talk app.',
			'The query exceeded its time limit before this part could run.',
			'The provenance ledger is not available.',
			'An engine task cannot be created through the object task endpoint; only OpenRegister projects engine tasks into a calendar.',
			'This calendar entry projects an engine task and the write-back gate is unavailable, so the change was not applied.',
			'size must be a positive whole number of bytes',
			'sha256 must be the 64 hex digit SHA-256 of the file',
			'A file name without a slash is required',
			'File source must hold a url',
			'Send the rows under \'files\'.',
			'The match key @provenance needs a migration record with a provider and a source identifier.',
			'Only a stored schema can be checked.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheRemainingNamedServiceRefusalsAreInEveryCatalogue()
	/**
	 * A schema authorization refusal reads in one language: the location it names
	 * (action, property, schema) is translated too, while the names it quotes stay (#1904).
	 *
	 * @return void
	 */
	public function testAnAuthorizationRefusalTranslatesItsLocation(): void {
		$cases = [
			"Authorization rules for action 'read' in schema must be an array"
				=> "De autorisatieregels voor actie 'read' in het schema moeten een lijst zijn",
			"Authorization match for action 'read' in property 'title', property 'schema' uses the unsupported operator '\$near'; supported are \$eq, \$in"
				=> "De autorisatievergelijking voor actie 'read' in eigenschap 'title', eigenschap 'schema' gebruikt de niet-ondersteunde operator '\$near'; ondersteund zijn \$eq, \$in",
			"Role 'editor' in property 'title' must list at least one group id"
				=> "Rol 'editor' in eigenschap 'title' moet minstens één groeps-ID noemen",
		];
		foreach ($cases as $message => $dutch) {
			$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => $message], 400));
			$this->assertSame($dutch, $out->getData()['error']);
		}
	}//end testAnAuthorizationRefusalTranslatesItsLocation()

	/**
	 * Locations nest at most four deep: a fifth nested location is kept as written, so a crafted message
	 * cannot recurse without end.
	 *
	 * @return void
	 */
	public function testANestedLocationStopsTranslatingAtDepthFour(): void {
		$message = "Authorization rules for action 'a' in action 'b' in action 'c' in action 'd' in action 'e' in schema must be an array";
		$out     = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => $message], 400));
		$this->assertSame(
			"De autorisatieregels voor actie 'a' in actie 'b' in actie 'c' in actie 'd' in action 'e' in schema moeten een lijst zijn",
			$out->getData()['error']
		);
	}//end testANestedLocationStopsTranslatingAtDepthFour()

	/**
	 * An empty message is no catalogue key: it stays empty without asking the translator.
	 *
	 * @return void
	 */
	public function testAnEmptyMessageNeverReachesTheTranslator(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->expects($this->never())->method('t');

		$out = (new ErrorMessageTranslationMiddleware(l10n: $l10n))->afterController(null, 'x', new JSONResponse(['message' => '', 'code' => 'x'], 400));
		$this->assertSame(['message' => '', 'code' => 'x'], $out->getData());
	}//end testAnEmptyMessageNeverReachesTheTranslator()

	/**
	 * A `_registry` lens refusal reads Dutch, whole or with the states it lists (#1904).
	 *
	 * @return void
	 */
	public function testARegistryLensRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => "'_registry[state]' takes active, archived."], 400));
		$this->assertSame("'_registry[state]' neemt active, archived.", $out->getData()['error']);

		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => "'_registry[state]' takes a state or a list of states."], 400));
		$this->assertSame("'_registry[state]' neemt een status of een lijst met statussen.", $out->getData()['error']);
	}//end testARegistryLensRefusalIsTranslated()

	/**
	 * The authorization validator's and query lenses' refusals, and the locations
	 * the validator splices in, are keys in every backend locale, translated
	 * everywhere but English, with as many values (#1904).
	 *
	 * @return void
	 */
	public function testTheAuthorizationAndLensRefusalsAreInEveryCatalogue(): void {
		$keys = [
			'schema',
			'property \'%s\'',
			'action \'%s\' in %s',
			'%s, property \'%s\'',
			'Invalid authorization action \'%s\' in %s. Must be one of: %s',
			'Authorization rules for %s must be an array',
			'Authorization for property \'%s\' must be an array',
			'Authorization rule for %s must be a string or conditional object',
			'Group ID in authorization for %s must be a non-empty string',
			'Conditional authorization \'match\' for %s must be an array',
			'Conditional authorization rule for %s must have a \'group\' key',
			'Conditional authorization \'group\' for %s must be a non-empty string',
			'Authorization \'crossOrganisation\' for %s must be true or false; set it to true only on a rule that may read other organisations\' rows',
			'Authorization match for %s needs a list as the \'%s\' operand',
			'Authorization match for %s needs an object naming \'schema\' and \'property\' as the \'$memberOf\' operand',
			'Authorization match for %s uses the unsupported operator \'%s\'; supported are %s',
			'Authorization flag \'%s\' in %s must be a boolean',
			'Authorization \'roles\' in %s must be a map of role name to group ids',
			'Authorization \'roles\' in %s names a role with no name',
			'Role \'%s\' in %s must list at least one group id',
			'Role \'%s\' in %s lists a group id that is not a non-empty string',
			'Authorization scope in %s must be one of: %s',
			'Authorization key \'onUndecidable\' in %s must be "closed" or "open"',
			'Authorization key \'reveal\' in %s must be "explicit"',
			'\'_registry\' does not know \'%s\'; it takes \'state\' and \'updatedBefore\'.',
			'\'_registry[state]\' takes %s.',
			'\'_element[%s]\' must name the fields one of its elements carries.',
			'\'_element\' block %s must name the fields one element carries.',
			'\'_registry\' takes \'state\' and/or \'updatedBefore\', as _registry[state]=active.',
			'\'_registry[state]\' takes a state or a list of states.',
			'\'_registry[updatedBefore]\' takes a date or date-time, as 2026-10-24 or 2026-10-24T09:00:00Z.',
			'\'_element\' must name an array property and the fields one of its elements carries.',
		];
		$this->assertSame([], array_values(array_diff(ErrorMessageTranslationMiddleware::LOCATED_TEMPLATES, ErrorMessageTranslationMiddleware::TEMPLATES)));
		$this->assertSame([], array_values(array_diff(ErrorMessageTranslationMiddleware::LOCATED_TEMPLATES, $keys)));
		$this->assertSame([], array_values(array_diff(ErrorMessageTranslationMiddleware::LOCATIONS, $keys)));
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				$this->assertSame(substr_count($key, '%s'), substr_count($translations[$key], '%s'), basename($file) . ': ' . $key);
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheAuthorizationAndLensRefusalsAreInEveryCatalogue()
	/**
	 * A view, map overview, report or duplicate-search refusal a controller returns
	 * as 400 or 422 reads Dutch (#1904).
	 *
	 * @return void
	 */
	public function testAViewOrReportRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'Kanban view is missing kanban.groupByField'], 400));
		$this->assertSame('De kanbanweergave mist kanban.groupByField', $out->getData()['error']);
	}//end testAViewOrReportRefusalIsTranslated()

	/**
	 * The view, map overview, report and duplicate-search refusals are keys in every
	 * backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheViewAndReportRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'calendar.endDateField must be a non-empty string when provided',
			'Presentation gallery.cardSize must be small, medium or large',
			'Kanban view is missing kanban.groupByField',
			'Kanban view requires a register and schema in its query',
			'Calendar view is missing calendar.dateField',
			'Calendar view requires a register and schema in its query',
			'A logged-in user is required to register a map overview',
			'overviewKey is required to register a map overview',
			'register and schema are required to register a map overview',
			'register and schema are required to query map points',
			'Give exactly one scope: objectIds, folderId or fileIds',
			'`having` MUST name a metric, e.g. having[count][gt]=10',
			'avg cannot be combined across registers; ask for sum and count instead',
			'`from` MUST be an ISO-8601 date or datetime',
			'`to` MUST be an ISO-8601 date or datetime',
			'A report section MUST have a register and a schema, its own or the template\'s `dataSource`.',
			'A report template MUST carry a non-empty `sections` array.',
			'The metric expression is empty',
			'The metric expression ends where a value was expected',
			'DATEDIFF needs two date fields',
			'DATEDIFF takes its unit quoted, as \'days\'',
			'COUNT needs a quoted value after = or !=',
			'Dashboard MUST carry a `widgets` array.',
			'DATEDIFF is not available here',
			'`dateRange.to` MUST NOT precede `dateRange.from`',
			'`thresholds` MUST be a list of {min?, level}',
			'Every threshold MUST name a `level`',
			'A report-template report needs options with a templateId.',
			'options.templateId is required for a report-template report.',
			'_presentation must be a presentation object',
			'`dateRange` ({from, to}) or `year` is required',
			'`register` and `year` (YYYY) are required',
			'folderId must be a folder id',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheViewAndReportRefusalsAreInEveryCatalogue()
	/**
	 * A timeseries, aggregation or geo query refusal a controller returns as 400 or
	 * 422 reads Dutch (#1904).
	 *
	 * @return void
	 */
	public function testAQueryRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'bbox values MUST be numeric'], 422));
		$this->assertSame('De waarden van bbox moeten getallen zijn', $out->getData()['error']);
	}//end testAQueryRefusalIsTranslated()

	/**
	 * The timeseries, aggregation and geo query refusals are keys in every backend
	 * locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheQueryRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'`field` is required',
			'`cumulative` requires `interval` (and `from`/`to`) to be set — it orders and accumulates over time buckets',
			'`fields` members MUST be non-empty strings',
			'`metrics` entries MUST be objects',
			'`from` and `to` are required when `interval` is set',
			'`from` and `to` MUST be parseable ISO-8601 datetimes',
			'`dateField` bounds a count that is not bucketed; with `interval` the period applies to `field` itself',
			'`from` and `to` are required when `dateField` is set',
			'`from` must lie before `to`: the period is [from, to)',
			'metrics list, when supplied, MUST NOT be empty',
			'a multi-metric `metrics` list MUST NOT be combined with dateBucket (time-bucket) aggregation',
			'each metrics entry MUST be an array with a `metric` key',
			'groupBy MUST include a non-empty `field` or a non-empty `fields` list',
			'groupBy fields MUST be distinct (duplicate field in groupBy list)',
			'groupBy MUST include a non-empty `field`; every group field MUST be a non-empty string',
			'groupBy and dateBucket MUST NOT be combined — pick one bucketing strategy',
			'cumulative MUST only be combined with a dateBucket (time-bucket) aggregation',
			'dateBucket MUST include non-empty `field`, `start`, `end`, `gap`',
			'bbox MUST be exactly 4 comma-separated decimal values',
			'bbox values MUST be numeric',
			'bbox west MUST be less than or equal to east',
			'bbox south MUST be less than or equal to north',
			'near coordinates and radius MUST be numeric',
			'radius MUST be greater than 0 meters',
			'geo.near and geo.radius MUST be used together — neither is meaningful alone',
			'geo.near MUST be `lon,lat` — exactly two values',
			'geo-search body MUST include a geometry object',
			'geo-search body MUST include at least one of: geometry.within, geometry.intersects',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheQueryRefusalsAreInEveryCatalogue()
	/**
	 * A whole-base import, instance set or import source refusal a controller returns
	 * as 400 or 409 reads Dutch (#1904).
	 *
	 * @return void
	 */
	public function testAnImportRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'This instance set is encrypted: give its passphrase or export key.'], 400));
		$this->assertSame('Deze instantieset is versleuteld: geef de wachtwoordzin of de exportsleutel op.', $out->getData()['error']);
	}//end testAnImportRefusalIsTranslated()

	/**
	 * The whole-base import, instance set and import source refusals are keys in
	 * every backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheImportRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'This import cannot be rolled back: only a completed whole-base import that was not rolled back before can be.',
			'The base export could not be staged for the import.',
			'The staged base export is gone.',
			'This is not an OpenRegister instance set.',
			'The instance set could not be staged for loading.',
			'This instance set is encrypted: give its passphrase or export key.',
			'This job has not written an instance set.',
			'The instance set this job wrote is no longer available; serialise again.',
			'The staged instance set is gone.',
			'Encrypted instance sets are not available here.',
			'The instance set could not be written.',
			'The base read from NocoDB could not be kept for the import.',
			'The NocoDB address must be an http or https address, for example https://app.nocodb.com.',
			'Name the NocoDB base by its id, as in the base\'s address (for example p8x3k2m9q1w7e5r).',
			'A personal API token is needed to read the NocoDB base.',
			'The file is not an Airtable base export: no tables with fields were found in it.',
			'The file is not a Baserow export: no database application was found in it.',
			'A source file is required to preview an import.',
			'The file is not a NocoDB base export: no tables with columns were found in it.',
			'The source file could not be staged for a background preview.',
			'No column headers were found in the source file.',
			'The source file is not a JSON document.',
			'The source file holds no list of objects. Pass a JSON array, or an object with a "results" array.',
			'A register is required to preview an import.',
			'A schema is required to preview an import.',
			'The record file cannot be read.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheImportRefusalsAreInEveryCatalogue()
	/**
	 * A flow progress, credential identity, draft pin, organisation halt or
	 * selectielijst import refusal a controller returns as 400 reads Dutch (#1904).
	 *
	 * @return void
	 */
	public function testAFlowOrHaltRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'A halt carries a reason.'], 400));
		$this->assertSame('Een stilzetting heeft een reden.', $out->getData()['error']);
	}//end testAFlowOrHaltRefusalIsTranslated()

	/**
	 * The flow progress, credential identity, draft pin, organisation halt and
	 * selectielijst import refusals are keys in every backend locale, translated
	 * everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheFlowAndHaltRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Parameter "from" must not be after "to".',
			'credentialIdentity must be "runner" or "owner".',
			'Pins must be a JSON object of step id to items.',
			'A halt needs an actor, and there is no session.',
			'Releasing a halt needs an actor, and there is no session.',
			'A halt names the app whose work stops.',
			'A halt carries a reason.',
			'The selectielijst file holds no rows',
			'The selectielijst CSV has no header row',
			'A selectielijst import names the version it is, so the rows it writes can be told from the ones already here',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheFlowAndHaltRefusalsAreInEveryCatalogue()
	/**
	 * A scheduled report refusal the controller returns as 422, and an access
	 * link refusal it returns as 400 under "message", read Dutch (#1904).
	 *
	 * @return void
	 */
	public function testAScheduledReportOrAccessLinkRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'scheduleHour must be between 0 and 23.'], 422));
		$this->assertSame('scheduleHour moet tussen 0 en 23 liggen.', $out->getData()['error']);
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['message' => 'An access link must expire in the future.'], 400));
		$this->assertSame('Een toegangslink moet in de toekomst verlopen.', $out->getData()['message']);
	}//end testAScheduledReportOrAccessLinkRefusalIsTranslated()

	/**
	 * The scheduled report and access link refusals are keys in every backend
	 * locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheScheduledReportAndAccessLinkRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'A name is required.',
			'A connection-health report is delivered by e-mail.',
			'Report templates are not available on this instance.',
			'A registerId is required.',
			'Register not found or not accessible.',
			'Schema not found or not accessible.',
			'CSV export requires a specific schemaId.',
			'scheduleHour must be between 0 and 23.',
			'scheduleDayOfWeek (0-6) is required when scheduleType is weekly.',
			'scheduleDayOfMonth (1-28) is required when scheduleType is monthly.',
			'recipients must be an array of email addresses.',
			'A logged-in user is required to mint an access link.',
			'A draft preview link can only read.',
			'An access link must name the subject it opens.',
			'Only a link that declares edit can carry a journey.',
			'Only a link over one object can declare edit.',
			'A link that declares edit must name the journey it changes the object through.',
			'A capability must be named as a string.',
			'An access link must carry an expiry: pass expiresAt as a date this instance can read.',
			'An access link must expire in the future.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheScheduledReportAndAccessLinkRefusalsAreInEveryCatalogue()
	/**
	 * A hardening refusal the controller returns as 400 under "error", and an
	 * object sharing refusal it returns as 400 under "message", read Dutch (#1904).
	 *
	 * @return void
	 */
	public function testAHardeningOrSharingRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'An administrator cannot bar their own account.'], 400));
		$this->assertSame('Een beheerder kan het eigen account niet blokkeren.', $out->getData()['error']);
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['message' => 'That grant does not belong to this object'], 400));
		$this->assertSame('Die toekenning hoort niet bij dit object', $out->getData()['message']);
	}//end testAHardeningOrSharingRefusalIsTranslated()

	/**
	 * The address allowlist, statement, held grant, bar and object sharing
	 * refusals are keys in every backend locale, translated everywhere but
	 * English (#1904).
	 *
	 * @return void
	 */
	public function testTheHardeningAndSharingRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'An address allowlist is kept for the admin and the api surface only.',
			'An address must be written out as text.',
			'Each entry must be an address or a range in CIDR notation, such as 192.0.2.0/24.',
			'An origin must be written out as text.',
			'An origin reads as https://example.nl, with no path.',
			'An origin is http or https.',
			'An origin carries no path, query or credentials.',
			'A statement carries a version, so an acceptance can name one.',
			'A statement carries the text a user is asked to accept.',
			'This instance publishes no statement, so there is nothing to accept.',
			'An acceptance is recorded against an account.',
			'A grant is held on a stored register or schema.',
			'A held grant is settled by a different administrator than the one who made it.',
			'A bar needs an account and a reason.',
			'An administrator cannot bar their own account.',
			'A grant needs a principal to grant to',
			'A valid email address is required',
			'Could not resolve the object folder to share',
			'Could not resolve the object folder',
			'No such grant',
			'That grant does not belong to this object',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheHardeningAndSharingRefusalsAreInEveryCatalogue()
	/**
	 * An import, instance set encryption, fetch URL or BAG address refusal a controller returns as 400 reads Dutch (#1904).
	 *
	 * @return void
	 */
	public function testAImportOrAddressRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['message' => 'postcode must be four digits and two letters, such as 2611AB'], 400));
		$this->assertSame('postcode moet vier cijfers en twee letters zijn, zoals 2611AB', $out->getData()['message']);
	}//end testAImportOrAddressRefusalIsTranslated()

	/**
	 * The an import, instance set encryption, fetch URL or BAG address refusal refusals are keys in every backend locale,
	 * translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheImportOrAddressRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'CSV import requires a specific schema',
			'JSON import requires a specific schema',
			'JSON import expects an array of objects',
			'CSV import requires a register',
			'An encryption block names mode passphrase or key.',
			'An encryption block with mode key names a keyId.',
			'This set was encrypted with a passphrase.',
			'An encryption block with mode passphrase names a passphrase.',
			'This set was encrypted with an export key.',
			'URL host could not be resolved.',
			'URL resolves to a non-public address and cannot be fetched.',
			'Invalid URL.',
			'Only http and https URLs are allowed.',
			'postcode must be four digits and two letters, such as 2611AB',
			'huisnummer must be a whole number from 1 to 99999',
			'huisletter must be one letter',
			'toevoeging must be up to four letters or digits',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheImportOrAddressRefusalsAreInEveryCatalogue()
	/**
	 * An identifier scheme migration or object merge refusal a controller returns as 400 reads Dutch (#1904).
	 *
	 * @return void
	 */
	public function testAnIdentifierSchemeOrMergeRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'Objects must be in the same register'], 400));
		$this->assertSame('Objecten moeten in hetzelfde register staan', $out->getData()['error']);
	}//end testAnIdentifierSchemeOrMergeRefusalIsTranslated()

	/**
	 * The identifier scheme migration and object merge refusals are keys in every backend locale,
	 * translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheIdentifierSchemeAndMergeRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Give the previous format of the identifier; it must differ from the current one.',
			'A scheme change rewrites counter identifiers; a random code has no number to carry over.',
			'Objects must be in the same register',
			'Objects must conform to the same schema',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheIdentifierSchemeAndMergeRefusalsAreInEveryCatalogue()
	/**
	 * A provided-text, federation share, delegation consent, delivery window or calendar feed refusal a controller returns as 400 reads Dutch (#1904).
	 *
	 * @return void
	 */
	public function testAFileTextOrDelegationRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'This request has already been answered.'], 400));
		$this->assertSame('Dit verzoek is al beantwoord.', $out->getData()['error']);
	}//end testAFileTextOrDelegationRefusalIsTranslated()

	/**
	 * The a provided-text, federation share, delegation consent, delivery window or calendar feed refusal refusals are keys in every backend locale,
	 * translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheFileTextOrDelegationRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'text is required and must be a non-empty string.',
			'words must be a list of {text, page, box}.',
			'entityTypes must be a list of entity type names.',
			'The query filter must be a set of conditions',
			'The query filter cannot name a register or schema; the share names them',
			'Only a pending share received from another instance can be accepted or declined',
			'A consent request needs both a principal and an identity.',
			'Acting as yourself is not delegation; no consent is needed.',
			'This request has already been answered.',
			'"timezone" must be a valid IANA timezone name.',
			'"days" must be an array of integers 0-6.',
			'"days" entries must be integers 0-6.',
			'A feed token must name the schema or view it covers.',
			'A logged-in user is required to mint a calendar feed token.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheFileTextOrDelegationRefusalsAreInEveryCatalogue()
	/**
	 * An action rights, address allowlist, listing cursor, analytics series or query preview refusal a controller returns as 400 reads Dutch (#1904).
	 *
	 * @return void
	 */
	public function testAQueryPreviewRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'A query is required.'], 400));
		$this->assertSame('Een query is vereist.', $out->getData()['error']);
	}//end testAQueryPreviewRefusalIsTranslated()
	/**
	 * A draft refusal VersionsController returns as 422 reads Dutch, the key it names kept (#1904).
	 *
	 * @return void
	 */
	public function testADraftRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'This object already has a draft with the key "spring-edit".'], 422));
		$this->assertSame('Dit object heeft al een concept met de sleutel "spring-edit".', $out->getData()['error']);
	}//end testADraftRefusalIsTranslated()

	/**
	 * The draft and version refusals are keys in every backend locale, translated everywhere but English,
	 * and the two with a value spliced in are templates (#1904).
	 *
	 * @return void
	 */
	public function testTheDraftRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'The key "main" is reserved for the published version.',
			'A draft key is lower-case letters and digits joined by single hyphens, at most %s characters.',
			'This object already has a draft with the key "%s".',
			'Creating a draft needs the right to change this object.',
			'This draft does not exist.',
			'Please sign in.',
			'This object does not exist.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				$this->assertSame(substr_count($key, '%s'), substr_count($translations[$key], '%s'), basename($file) . ': ' . $key);
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}

		$this->assertContains($keys[1], ErrorMessageTranslationMiddleware::TEMPLATES);
		$this->assertContains($keys[2], ErrorMessageTranslationMiddleware::TEMPLATES);
	}//end testTheDraftRefusalsAreInEveryCatalogue()

	/**
	 * The action rights, address allowlist, listing cursor, analytics series and query preview refusals are keys in every backend locale,
	 * translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheQueryPreviewOrSeriesRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'"nodeRights" must be an object of node type to right.',
			'Each address allowlist must be a list of addresses and ranges.',
			'_cursor must be empty for the first page or the _nextCursor of the previous page',
			'A logged-in user is required to register a series',
			'seriesKey is required to register a series',
			'A query-backed schema may contain only one statement.',
			'A query-backed schema must begin with SELECT or WITH.',
			'A query-backed schema may not bind placeholders; it runs as a derived table.',
			'A query is required.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheQueryPreviewOrSeriesRefusalsAreInEveryCatalogue()
	/**
	 * A flow trigger save refusal FlowController returns as 400 reads Dutch, with the values it carries (#1904).
	 *
	 * @return void
	 */
	public function testAFlowTriggerSaveRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'The schema "case" has no property "due".'], 400));
		$this->assertSame('Het schema "case" heeft geen eigenschap "due".', $out->getData()['error']);

		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'A webhook response "status" must be a whole number from 200 to 599.'], 400));
		$this->assertSame('Een webhookantwoord "status" moet een geheel getal van 200 tot en met 599 zijn.', $out->getData()['error']);
	}//end testAFlowTriggerSaveRefusalIsTranslated()

	/**
	 * The calendar, schedule and webhook trigger, webhook response and delegation store refusals are keys in every
	 * backend locale, translated everywhere but English, and each one carrying a value is a template (#1904).
	 *
	 * @return void
	 */
	public function testTheFlowTriggerSaveRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'A calendar trigger must carry a "runAs" naming the user its runs act as. Nobody is present when a date comes due, and the flow\'s owner is not used as a fallback.',
			'A calendar trigger must name the "dateProperty" whose value the moment is counted from.',
			'A calendar trigger must name the "register" and the "schema" whose records carry the date.',
			'A calendar trigger\'s "workingCalendar" names a calendar by its slug, as text.',
			'A cron expression has five space-separated fields (minute hour day month weekday); "%s" has %s.',
			'A schedule trigger must carry a "cron" expression — without one nothing ever starts it, which is indistinguishable from a flow with nothing to do.',
			'A schedule trigger must carry a "runAs" naming the user its runs act as. Nobody is present when a schedule fires, so there is no session to take an identity from, and the flow\'s owner is not used as a fallback — authoring a flow is not consent to unattended execution as its author.',
			'A schedule trigger\'s timezone must be a timezone identifier like "Europe/Amsterdam"; "%s" is not one.',
			'A webhook response "headers" must be an object of header names to text values.',
			'A webhook response "status" must be a whole number from 200 to 599.',
			'A webhook response may not set the "%s" header.',
			'An incoming-webhook trigger must carry a "runAs" naming the user its runs act as. The caller has no account here, and the flow\'s owner is not used as a fallback.',
			'Cannot verify that "%s" may schedule runs as "%s": the delegation store is unavailable. The trigger has not been saved.',
			'The calendar trigger\'s "dateProperty" names "%s", which is not a date. It accepts a property with the format %s.',
			'The calendar trigger\'s "offset" must be an ISO 8601 duration such as "-P30D" or "P1W"; "%s" is not.',
			'The calendar trigger\'s "runAs" names "%s", which is not an existing user account.',
			'The calendar trigger\'s schema "%s" cannot be found.',
			'The incoming-webhook trigger\'s "authentication" is "%s"; it must be one of %s.',
			'The incoming-webhook trigger\'s "runAs" names "%s", which is not an existing user account.',
			'The schedule trigger\'s "runAs" names "%s", which is not an existing user account. A run that cannot resolve its acting identity is refused rather than started.',
			'The schema "%s" has no property "%s".',
			'The webhook trigger "%s" declares a response, but the flow runs asynchronously, so the caller would never receive it. Set the flow\'s execution mode to "sync", or remove the response.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				$this->assertSame(substr_count($key, '%s'), substr_count($translations[$key], '%s'), basename($file) . ': ' . $key);
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}

		foreach ($keys as $key) {
			if (str_contains($key, '%s') === true) {
				$this->assertContains($key, ErrorMessageTranslationMiddleware::TEMPLATES, $key);
			}
		}
	}//end testTheFlowTriggerSaveRefusalsAreInEveryCatalogue()

	/**
	 * An object-action, vocabulary, collection or file-relation refusal reads Dutch (#1904).
	 *
	 * @return void
	 */
	public function testAnActionOrVocabularyRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['message' => 'Query parameter "scheme" is required.'], 400));
		$this->assertSame('De queryparameter "scheme" is verplicht.', $out->getData()['message']);
	}//end testAnActionOrVocabularyRefusalIsTranslated()

	/**
	 * The object-action, vocabulary, collection and file-relation refusals are keys in every backend locale,
	 * translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheActionAndVocabularyRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Send the inputs as an object "inputs".',
			'Send the selection as a non-empty list "ids" and the inputs as an object "inputs".',
			'Either "schema" and "property", or "scheme", must be given.',
			'Query parameter "scheme" is required.',
			'A collectionId is required',
			'The query parameter fileId is required',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheActionAndVocabularyRefusalsAreInEveryCatalogue()

	/**
	 * An object trigger save refusal FlowController returns as 400 reads Dutch, with the values it carries (#1904).
	 *
	 * @return void
	 */
	public function testAnObjectTriggerSaveRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'Unknown trigger event "object.moved". The engine fires: object.created, object.updated.'], 400));
		$this->assertSame('Onbekende triggergebeurtenis "object.moved". De engine kent: object.created, object.updated.', $out->getData()['error']);

		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'An object trigger must name an "event" — one of: object.created, object.updated'], 400));
		$this->assertSame('Een objecttrigger moet een "event" opgeven — een van: object.created, object.updated', $out->getData()['error']);
	}//end testAnObjectTriggerSaveRefusalIsTranslated()

	/**
	 * The object trigger event, subject, transition, changed-fields and scope refusals are keys in every backend
	 * locale, translated everywhere but English, and each one carrying a value is a template (#1904).
	 *
	 * @return void
	 */
	public function testTheObjectTriggerSaveRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'An object trigger must name one "%s". A trigger with no %s either matches nothing and never fires, or matches everything — and both are silent.',
			'A "transition" filter is an object of lists: {"actions": [..], "from": [..], "to": [..]}. An empty object starts the flow on every transition.',
			'A "transition" filter has no "%s" list; it holds: %s.',
			'"%s" filters %s only; this trigger names "%s".',
			'"%s" must be a non-empty list of names. Leave it out to match every value.',
			'"%s" holds only non-blank names.',
			'An object trigger must name an "event" — one of: %s',
			'Unknown trigger event "%s". The engine fires: %s.',
			'An object trigger scope names one "property" and one scalar "value", for example {"property": "caseType", "value": "<uuid>"}.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				$this->assertSame(substr_count($key, '%s'), substr_count($translations[$key], '%s'), basename($file) . ': ' . $key);
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}

		foreach ($keys as $key) {
			if (str_contains($key, '%s') === true) {
				$this->assertContains($key, ErrorMessageTranslationMiddleware::TEMPLATES, $key);
			}
		}
	}//end testTheObjectTriggerSaveRefusalsAreInEveryCatalogue()

	/**
	 * A survey, answer or task refusal reads Dutch (#1904).
	 *
	 * @return void
	 */
	public function testASurveyOrTaskRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'You are not among the readers of this survey'], 403));
		$this->assertSame('Je hoort niet bij de lezers van deze enquête', $out->getData()['error']);
	}//end testASurveyOrTaskRefusalIsTranslated()

	/**
	 * The survey, answer and task refusals are keys in every backend locale, translated everywhere but English
	 * (#1904). ObjectRelationsController's refusal now uses the existing key with its full stop.
	 *
	 * @return void
	 */
	public function testTheSurveyAndTaskRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Survey not found',
			'You are not among the readers of this survey',
			'The answers must be a list.',
			'The answers must be an object of field values.',
			'Task summary is required',
			'Field "data" must be an object of field values.',
			'You may not change this object.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheSurveyAndTaskRefusalsAreInEveryCatalogue()

	/**
	 * The administrator refusal ApiCallersController returns as 403 reads Dutch (#1904).
	 *
	 * @return void
	 */
	public function testAnApiCallersRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(
			null,
			'x',
			new JSONResponse(['error' => 'Reading who calls this instance, and editing the version declaration, are administrator actions.'], 403)
		);
		$this->assertSame('Inzien wie deze instantie aanroept en de versiedeclaratie bewerken zijn beheerdershandelingen.', $out->getData()['error']);
	}//end testAnApiCallersRefusalIsTranslated()

	/**
	 * The API caller, version declaration and vocabulary query refusals (4xx) are keys in every backend locale,
	 * translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheApiCallersAndVocabularyRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Send a "versions" list of version declarations.',
			'This declaration cannot be served, so it was not stored.',
			'Reading who calls this instance, and editing the version declaration, are administrator actions.',
			'Either "schema" and "property", or "scheme", must be given.',
			'Query parameter "scheme" is required.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheApiCallersAndVocabularyRefusalsAreInEveryCatalogue()

	/**
	 * The 409 SchemaImportController returns for unresolved conflicts reads Dutch and keeps its conflicts (#1904).
	 *
	 * @return void
	 */
	public function testASchemaImportConflictRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(
			null,
			'x',
			new JSONResponse(['error' => 'Unresolved conflicts. Confirm each conflicting property via "resolveConflicts" before applying.', 'conflicts' => ['c']], 409)
		);
		$this->assertSame('Onopgeloste conflicten. Bevestig elke conflicterende eigenschap via "resolveConflicts" voordat je toepast.', $out->getData()['error']);
		$this->assertSame(['c'], $out->getData()['conflicts']);
	}//end testASchemaImportConflictRefusalIsTranslated()

	/**
	 * The schema import and object action refusals (4xx) are keys in every backend locale,
	 * translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheSchemaImportAndObjectActionRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'A "reference" (type IRI / bare name / objecttype id) is required.',
			'Unresolved conflicts. Confirm each conflicting property via "resolveConflicts" before applying.',
			'Send the inputs as an object "inputs".',
			'Send the selection as a non-empty list "ids" and the inputs as an object "inputs".',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheSchemaImportAndObjectActionRefusalsAreInEveryCatalogue()

	/**
	 * A series visibility/chartType or cursor-conflict refusal reads Dutch, with the value it carries (#1904).
	 *
	 * @return void
	 */
	public function testASeriesOrCursorConflictRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => '_cursor pages by UUID and cannot be combined with _page'], 400));
		$this->assertSame('_cursor bladert op UUID en kan niet worden gecombineerd met _page', $out->getData()['error']);
	}//end testASeriesOrCursorConflictRefusalIsTranslated()

	/**
	 * The 401 a preference write answers a signed-out caller reads Dutch through the middleware (#1904).
	 *
	 * @return void
	 */
	public function testANotLoggedInRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'Not logged in'], 401));
		$this->assertSame('Niet ingelogd', $out->getData()['error']);
	}//end testANotLoggedInRefusalIsTranslated()

	/**
	 * The missing-parameter, extract range, sign-in and preference key refusals (4xx) are keys in
	 * every backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheMissingParameterAndSignInRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'key is required',
			'`subject` query parameter is required',
			'subject is required',
			'principal is required',
			'subjectIdType and subjectIdValue are required',
			'Requested period exceeds the maximum extract range',
			'transferListUuid is required',
			'Not logged in',
			'Invalid key',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheMissingParameterAndSignInRefusalsAreInEveryCatalogue()

	/**
	 * The series visibility/chartType and cursor-conflict refusals are templates and keys in every backend locale,
	 * translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheSeriesAndCursorConflictRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Invalid visibility — expected one of: %s',
			'Invalid chartType — expected one of: %s',
			'_cursor pages by UUID and cannot be combined with %s',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				$this->assertSame(1, substr_count($translations[$key], '%s'), basename($file) . ': ' . $key);
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}

		foreach ($keys as $key) {
			$this->assertContains($key, ErrorMessageTranslationMiddleware::TEMPLATES, $key);
		}
	}//end testTheSeriesAndCursorConflictRefusalsAreInEveryCatalogue()

	/**
	 * An import source refusal reads Dutch, with the values it carries in their places (#1904).
	 *
	 * @return void
	 */
	public function testAnImportSourceRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'Column mapping "kvk" maps onto properties the schema does not have: naam, adres.'], 400));
		$this->assertSame('Kolomkoppeling "kvk" verwijst naar eigenschappen die het schema niet heeft: naam, adres.', $out->getData()['error']);

		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'NocoDB answered 502 while the base "p1" was read.'], 400));
		$this->assertSame('NocoDB antwoordde 502 bij het lezen van base "p1".', $out->getData()['error']);
	}//end testAnImportSourceRefusalIsTranslated()

	/**
	 * The import preview, NocoDB, Baserow and source reader refusals are templates and keys in every backend
	 * locale, translated everywhere but English, with as many values as the template (#1904).
	 *
	 * @return void
	 */
	public function testTheImportSourceRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'The import run "%s" a retry names does not exist.',
			'The source format could not be determined from "%s". Pass format as one of: %s.',
			'Register "%s" was not found.',
			'Schema "%s" was not found.',
			'Column mapping "%s" maps onto a property the schema does not have: %s.',
			'Column mapping "%s" maps onto properties the schema does not have: %s.',
			'Column mapping "%s" was not found.',
			'The NocoDB base "%s" holds more than %s rows; import it from its export instead.',
			'NocoDB answered %s while the base "%s" was read.',
			'The Baserow database "%s" holds no tables.',
			'The Baserow export "%s" cannot be read.',
			'The Baserow export holds %s databases (%s); export the one base to import.',
			'Unknown source format "%s". Use one of: %s.',
			'The source file could not be read: %s',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				$this->assertSame(
					substr_count($key, '%s'),
					preg_match_all('/%(?:\d+\$)?s/', $translations[$key]),
					basename($file) . ': ' . $key
				);
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}

		foreach ($keys as $key) {
			$this->assertContains($key, ErrorMessageTranslationMiddleware::TEMPLATES, $key);
		}
	}//end testTheImportSourceRefusalsAreInEveryCatalogue()

	/**
	 * The lock refusals a client reads (403 on unlock and break-lock, 403 on lock) read Dutch (#1904).
	 *
	 * @return void
	 */
	public function testTheUnlockPermissionRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'User does not have permission to unlock this object'], 403));
		$this->assertSame('Je hebt geen toestemming om dit object te ontgrendelen', $out->getData()['error']);
	}//end testTheUnlockPermissionRefusalIsTranslated()

	/**
	 * The lock, unlock and break-lock refusals are keys in every backend locale, translated everywhere but
	 * English (#1904).
	 *
	 * @return void
	 */
	public function testTheLockRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'You may not lock this object.',
			'User does not have permission to unlock this object',
			'Only an administrator may break a lock',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheLockRefusalsAreInEveryCatalogue()

	/**
	 * The 422 ArchivalOverviewController returns when nothing may be destroyed reads Dutch and keeps its refusals (#1904).
	 *
	 * @return void
	 */
	public function testAnArchivalOverviewRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(
			null,
			'x',
			new JSONResponse(['error' => 'Nothing may be destroyed now, so no list was drawn up.', 'refused' => ['r']], 422)
		);
		$this->assertSame('Er mag nu niets worden vernietigd, dus er is geen lijst opgesteld.', $out->getData()['error']);
		$this->assertSame(['r'], $out->getData()['refused']);
	}//end testAnArchivalOverviewRefusalIsTranslated()

	/**
	 * The 400 the task inbox answers for an unparseable due window reads Dutch (#1904).
	 *
	 * @return void
	 */
	public function testAnInboxDueWindowRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'dueAfter is not a valid instant'], 400));
		$this->assertSame('dueAfter is geen geldig tijdstip', $out->getData()['error']);
	}//end testAnInboxDueWindowRefusalIsTranslated()

	/**
	 * The sharing deny-list and inbox due-window refusals (400) are keys in every backend locale,
	 * translated everywhere but English, the parameter names and the JSON example kept (#1904).
	 *
	 * @return void
	 */
	public function testTheDenyListAndDueWindowRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'A deny list is required: {"deny": {"read": ["group"]}}' => '{"deny": {"read": ["group"]}}',
			'dueAfter is not a valid instant'                        => 'dueAfter',
			'dueBefore is not a valid instant'                       => 'dueBefore',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key => $kept) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				$this->assertStringContainsString($kept, $translations[$key], basename($file) . ': ' . $key);
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheDenyListAndDueWindowRefusalsAreInEveryCatalogue()

	/**
	 * The access-link, bulk, forms, DMN import and archival overview refusals (4xx) are keys in every
	 * backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheBulkFormsDmnAndArchivalRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'The answers must be an object of field values.',
			'Every object of a mixed-schema bulk write must name its schema in @self.schema.',
			'One or more objects contain a UUID or unique field that conflicts with an existing record.',
			'The destination schema does not exist.',
			'Please sign in to send this form.',
			'The DMN file was not imported.',
			'Nothing may be destroyed now, so no list was drawn up.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheBulkFormsDmnAndArchivalRefusalsAreInEveryCatalogue()

	/**
	 * A URN, subject-export or upload refusal reads Dutch (#1904).
	 *
	 * @return void
	 */
	public function testAUrnExportOrUploadRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'URN does not resolve on this instance', 'urn' => 'urn:x'], 404));
		$this->assertSame('Deze URN verwijst niet naar iets op deze installatie', $out->getData()['error']);
		$this->assertSame('urn:x', $out->getData()['urn']);

		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'SUBJECT_EXPORT_UNAVAILABLE', 'message' => 'This export is not ready, has expired, or does not exist.'], 404));
		$this->assertSame('Deze export is niet klaar, is verlopen of bestaat niet.', $out->getData()['message']);
	}//end testAUrnExportOrUploadRefusalIsTranslated()

	/**
	 * The URN, subject-export and upload refusals are keys in every backend locale, translated everywhere but
	 * English (#1904).
	 *
	 * @return void
	 */
	public function testTheUrnExportAndUploadRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'URN does not resolve on this instance',
			'Too many URNs (max 1000 per request)',
			'No subject export with that identifier exists.',
			'This export is not ready, has expired, or does not exist.',
			'No file uploaded',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheUrnExportAndUploadRefusalsAreInEveryCatalogue()

	/**
	 * The 400 an action parameter of the wrong type answers reads Dutch, the parameter name kept (#1904).
	 *
	 * @return void
	 */
	public function testAnActionParameterTypeRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'Parameter `scope` must be a string'], 400));
		$this->assertSame('Parameter `scope` moet een tekst zijn', $out->getData()['error']);
	}//end testAnActionParameterTypeRefusalIsTranslated()

	/**
	 * The action parameter type refusals are templates and keys in every backend locale, translated
	 * everywhere but English, the parameter name kept in backticks (#1904).
	 *
	 * @return void
	 */
	public function testTheActionParameterTypeRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'Parameter `%s` must be a string',
			'Parameter `%s` must be an array',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				$this->assertStringContainsString('`%s`', $translations[$key], basename($file) . ': ' . $key);
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}

		foreach ($keys as $key) {
			$this->assertContains($key, ErrorMessageTranslationMiddleware::TEMPLATES, $key);
		}
	}//end testTheActionParameterTypeRefusalsAreInEveryCatalogue()

	/**
	 * The 403 AuditSinkController answers a non-admin reads Dutch through the middleware (#1904).
	 *
	 * @return void
	 */
	public function testAnAuditSinkRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'The audit sink status requires the admin group'], 403));
		$this->assertSame('De status van de auditbestemming vraagt de beheerdersgroep', $out->getData()['error']);
	}//end testAnAuditSinkRefusalIsTranslated()

	/**
	 * The audit sink, instance set, disclosure contact, registry subscription, survivorship,
	 * breaker and selectielijst refusals (4xx) are keys in every backend locale, translated
	 * everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheAdminBreakerAndSelectielijstRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'The audit sink status requires the admin group',
			'Only administrators may serialise or load an instance set',
			'No responsible disclosure contact is administered on this instance.',
			'No object is subscribed to this registry/identity.',
			'An "attribute" is required.',
			'No breaker with that key.',
			'Not a selectielijst URL this server resolves',
			'The selectielijst row could not be read',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheAdminBreakerAndSelectielijstRefusalsAreInEveryCatalogue()

	/**
	 * The 400 FlowNodeRunController returns for an incomplete subject reads Dutch (#1904).
	 *
	 * @return void
	 */
	public function testAFlowNodeRunSubjectRefusalIsTranslated(): void {
		$out = $this->middleware()->afterController(null, 'x', new JSONResponse(['error' => 'A subject needs uuid, register and schema.'], 400));
		$this->assertSame('Een subject heeft uuid, register en schema nodig.', $out->getData()['error']);
	}//end testAFlowNodeRunSubjectRefusalIsTranslated()

	/**
	 * The flow run, hardening, federated config, file relation, collection, audit settings and
	 * action rights refusals (4xx) are keys in every backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheFlowHardeningAndSettingsRefusalsAreInEveryCatalogue(): void {
		$keys  = [
			'The since parameter must be an ISO 8601 date or date-time.',
			'The completed-runs read needs a subject: pass the subject object uuid as `subject`.',
			'A subject needs uuid, register and schema.',
			'Send floors as a map of control to number.',
			'An install needs one owner/name repo and a path without empty, "." or ".." segments.',
			'The query parameter fileId is required',
			'A collectionId is required',
			"Send the group id under 'group'; an empty string clears it.",
			'"groups" must be an object of action to group ids.',
		];
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheFlowHardeningAndSettingsRefusalsAreInEveryCatalogue()

	/**
	 * Each case definition node refusal, as CaseDefinitionNode builds it, reads in the Dutch catalogue's words with
	 * its values in place: no earlier template claims it (#1904).
	 *
	 * @return void
	 */
	public function testTheCaseDefinitionNodeRefusalsRoundTripThroughTheDutchCatalogue(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);
		$cases      = [
			"%s ('%s') has type '%s'; expected one of %s."                                                       => ['items[2]', 'intake', 'chore', 'stage, humanTask, processTask, milestone'],
			"'%s' is a milestone and cannot be discretionary: a milestone is never enabled."                      => ['decided'],
			"'%s' is a %s and cannot contain children; only a stage nests."                                       => ['review', 'humanTask'],
			"'%s' is a %s and cannot bind a flow; only a stage or a process task is realised by a run."           => ['review', 'humanTask'],
			"'%s' is a process task and names no flow; a process task without a flow would be work nobody does." => ['archive'],
			"'%s'.children must be a list."                                                                       => ['intake'],
			"'%s' binds a flow and cannot also contain children."                                                 => ['intake'],
		];
		foreach ($cases as $key => $values) {
			$out = $middleware->afterController(null, 'x', new JSONResponse(['error' => vsprintf($key, $values)], 400));
			$this->assertSame(vsprintf($nl[$key], $values), $out->getData()['error'], $key);
		}
	}//end testTheCaseDefinitionNodeRefusalsRoundTripThroughTheDutchCatalogue()

	/**
	 * The case definition node refusals are keys in every backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheCaseDefinitionNodeRefusalsAreInEveryCatalogue(): void {
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach (self::CASE_DEFINITION_NODE_KEYS as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheCaseDefinitionNodeRefusalsAreInEveryCatalogue()

	/**
	 * Each case plan validation and sentry refusal, built with a real label, reads in the Dutch catalogue's words
	 * with its values in place: no earlier template claims it (#1904).
	 *
	 * @return void
	 */
	public function testTheCasePlanValidationRefusalsRoundTripThroughTheDutchCatalogue(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);
		$cases      = [
			["%s must be an object.", ["items[0].children[1]"]],
			["%s needs a `key` of letters, digits, `_`, `.` or `-` (max 128).", ["items[2]"]],
			["%s repeats item key '%s'; keys are unique within a plan.", ["items[3]", "review"]],
			["'%s'.repetition must be {\"max\": N} with N >= 1.", ["review"]],
			["%s must be a list of group ids, `user:<uid>` or `role:<name>` entries.", ["'review'.authorization"]],
			["%s criteria must be a list of sentries.", ["'review' entry"]],
			["%s has an if-part that is not a valid expression.", ["'review' entry sentry #1"]],
			["%s must be an object with an on-part and/or an if-part.", ["'review' exit sentry #2"]],
			["%s has neither an on-part nor an if-part.", ["'review' entry sentry #1"]],
			["%s has an on-part without an event.", ["'review' entry sentry #1"]],
			["%s names plan-item event '%s' without naming the item.", ["'review' entry sentry #1", "complete"]],
			["%s names event '%s', which is not in the event catalog.", ["'review' entry sentry #1", "exploded"]],
		];
		$this->assertCount(count(self::CASE_PLAN_VALIDATION_KEYS), $cases);
		foreach ($cases as [$key, $values]) {
			$out = $middleware->afterController(null, 'x', new JSONResponse(['error' => vsprintf($key, $values)], 400));
			$this->assertSame(vsprintf($nl[$key], $values), $out->getData()['error'], $key);
		}
	}//end testTheCasePlanValidationRefusalsRoundTripThroughTheDutchCatalogue()

	/**
	 * The case plan validation and sentry refusals are keys in every backend locale, translated everywhere but
	 * English (#1904).
	 *
	 * @return void
	 */
	public function testTheCasePlanValidationRefusalsAreInEveryCatalogue(): void {
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach (self::CASE_PLAN_VALIDATION_KEYS as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheCasePlanValidationRefusalsAreInEveryCatalogue()

	/**
	 * The ensured-history and system-caller refusals round-trip through the Dutch catalogue with their values in
	 * place, and are keys in every backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheCaseHistoryAndAppIdRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);
		$cases      = [
			["%s names item '%s', which the definition does not declare.", ["history[0]", "review"]],
			["%s has from-state '%s' and to-state '%s'; both must be plan-item states.", ["history[1]", "active", "exploded"]],
			["%s has an unreadable moment; `at` must be an ISO 8601 date-time.", ["history[2]"]],
			["'%s' is not an app id; a system caller names its app in lower case letters, digits and `_`.", ["My-App"]],
		];
		foreach ($cases as [$key, $values]) {
			$out = $middleware->afterController(null, 'x', new JSONResponse(['error' => vsprintf($key, $values)], 400));
			$this->assertSame(vsprintf($nl[$key], $values), $out->getData()['error'], $key);
		}

		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach (array_column($cases, 0) as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheCaseHistoryAndAppIdRefusalsAreTranslatedEverywhere()

	/**
	 * A case or task verb denied because its role does not resolve reads in the Dutch catalogue's words with the
	 * verb and role in place, and both reasons are keys in every backend locale, translated everywhere but English
	 * (#1904).
	 *
	 * @return void
	 */
	public function testAVerbDeniedForAnUnresolvableRoleIsTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);
		$cases      = [
			["Verb '%s' denied: role '%s' cannot be resolved because no group backend is available.", ["claim", "case-handlers"]],
			["Verb '%s' denied: role '%s' does not resolve to any group.", ["add-item", "case-handlers"]],
		];
		foreach ($cases as [$key, $values]) {
			$out = $middleware->afterController(null, 'x', new JSONResponse(['error' => vsprintf($key, $values)], 403));
			$this->assertSame(vsprintf($nl[$key], $values), $out->getData()['error'], $key);
		}

		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach (array_column($cases, 0) as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testAVerbDeniedForAnUnresolvableRoleIsTranslatedEverywhere()

	/**
	 * The merge refusals (self-merge, already merged, inactive survivor, unknown or expired operation, reference cap,
	 * unreadable properties, decision map mismatches, missing object) read in the Dutch catalogue's words with their
	 * values in place, and every one is a key in every backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheMergeRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);
		$cases      = [
			['Cannot merge an object into itself.', [], 404],
			['Source object has already been merged into another object.', [], 404],
			['Target object is not active and cannot receive a merge.', [], 404],
			['Merge operation not found.', [], 404],
			['Reversal window has expired.', [], 404],
			['Merge operation has no restorable snapshot.', [], 404],
			['"%s" is referenced from more than %s places. Merge it with a bulk job instead.', ['a1b2c3d4-uuid', '500'], 404],
			['This merge touches properties you may not read: %s.', ['bsn, iban'], 403],
			['A decision must name "from" or "into"; these did not: %s.', ['email, phone'], 422],
			['The decision map names properties this merge does not offer: %s.', ['nickname'], 422],
			['The decision map omits properties this merge offers: %s.', ['address, email'], 422],
			['Object "%s" was not found.', ['a1b2c3d4-uuid'], 404],
		];
		foreach ($cases as [$key, $values, $status]) {
			$out = $middleware->afterController(null, 'x', new JSONResponse(['error' => vsprintf($key, $values)], $status));
			$this->assertSame(vsprintf($nl[$key], $values), $out->getData()['error'], $key);
		}

		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach (array_column($cases, 0) as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheMergeRefusalsAreTranslatedEverywhere()

	/**
	 * The flow adoption refusals (no signed-in user, owned by someone else) and the delegation consent refusals
	 * (answering or withdrawing on someone else's behalf) read in the Dutch catalogue's words with their values in
	 * place, and every one is a key in every backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheAdoptionAndDelegationConsentRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);
		$cases      = [
			['Adopting a flow makes YOU its owner, so it needs a signed-in user.', [], 409],
			['This flow already belongs to "%s". Adoption is not a takeover.', ['bob'], 409],
			['Only "%s" or an administrator may answer a request to act as them; "%s" may not.', ['alice', 'mallory'], 403],
			['Only "%s" or an administrator may withdraw a grant over them.', ['alice'], 403],
		];
		foreach ($cases as [$key, $values, $status]) {
			$out = $middleware->afterController(null, 'x', new JSONResponse(['error' => vsprintf($key, $values)], $status));
			$this->assertSame(vsprintf($nl[$key], $values), $out->getData()['error'], $key);
		}

		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach (array_column($cases, 0) as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheAdoptionAndDelegationConsentRefusalsAreTranslatedEverywhere()

	/**
	 * A machine code in `error` stays as written even when the catalogue holds the same word, while the sentence
	 * next to it is translated: a configuration deployment 404 answers `unknown`, not the Dutch `onbekend` (#1904).
	 *
	 * @return void
	 */
	public function testAMachineCodeInErrorIsNotTranslated(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);
		$this->assertNotSame('unknown', $nl['unknown']);

		$out = $middleware->afterController(
			null,
			'x',
			new JSONResponse(['error' => 'unknown', 'message' => 'Merge operation not found.', 'errors' => [['error' => 'pending']]], 404)
		);
		$this->assertSame('unknown', $out->getData()['error']);
		$this->assertSame($nl['Merge operation not found.'], $out->getData()['message']);
		$this->assertSame('pending', $out->getData()['errors'][0]['error']);

		$sentence = $middleware->afterController(null, 'x', new JSONResponse(['error' => 'Merge operation not found.'], 404));
		$this->assertSame($nl['Merge operation not found.'], $sentence->getData()['error']);
	}//end testAMachineCodeInErrorIsNotTranslated()

	/**
	 * The configuration deployment refusals (draft sets, deployments, seeds, bundle bindings, four-eyes approval)
	 * answer `{"error": <code>, "message": <sentence>}`: the sentence reads in the Dutch catalogue's words with its
	 * values in place while the code stays as written, and every sentence is a key in every backend locale,
	 * translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheConfigurationDeploymentRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);
		$cases      = [
			['a draft set needs a name', [], 'invalid', 422],
			['no draft set "%s"', ['5f0c2a8e-uuid'], 'unknown', 404],
			['draft set "%s" holds no pending value to approve', ['Spring release'], 'empty', 409],
			['this instance requires an approver other than the author, and "%s" wrote this set', ['alice'], 'four-eyes', 403],
			['a deployed set cannot be discarded; roll its deployment back instead', [], 'state', 409],
			['No installed app offers the seed "%s".', ['decidiq'], 'unknown', 404],
			['deployment "%s" changed no value, so there is nothing to restore', ['Spring release'], 'empty', 409],
			['no deployment "%s"', ['5f0c2a8e-uuid'], 'unknown', 404],
			['draft set "%s" would change nothing', ['Spring release'], 'empty', 409],
			['a binding needs a bundle and a subject', [], 'invalid', 422],
			['"%s" already follows the bundle "%s"; unbind it before binding it to "%s"', ['zaken', 'base', 'extra'], 'state', 409],
			['this instance requires an approval before a set can be deployed', [], 'four-eyes', 403],
			['this instance requires an approver other than the author, and "%s" is both', ['alice'], 'four-eyes', 403],
		];
		foreach ($cases as [$key, $values, $code, $status]) {
			$body = ['error' => $code, 'message' => vsprintf($key, $values), 'refusals' => [], 'applied' => 0];
			$out  = $middleware->afterController(null, 'x', new JSONResponse($body, $status));
			$this->assertSame(vsprintf($nl[$key], $values), $out->getData()['message'], $key);
			$this->assertSame($code, $out->getData()['error'], $key);
		}

		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach (array_column($cases, 0) as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheConfigurationDeploymentRefusalsAreTranslatedEverywhere()

	/**
	 * The linked-entity 400s (unknown type, schema not found, no schema to check the write right against) read in the
	 * Dutch catalogue's words with their values in place, a schema id keeps the more specific "with ID" sentence,
	 * and every sentence is a key in every backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheLinkedEntityRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);
		$cases      = [
			['Cannot resolve schema for linked-entity write permission check.', []],
			['Schema not found: %s', ['s-404']],
			["Invalid linked entity type '%s'. Valid types: %s", ['bogus', 'calendar, contacts, mail']],
		];
		foreach ($cases as [$key, $values]) {
			$out = $middleware->afterController(null, 'x', new JSONResponse(['error' => vsprintf($key, $values)], 400));
			$this->assertSame(vsprintf($nl[$key], $values), $out->getData()['error'], $key);
		}

		$withId = $middleware->afterController(null, 'x', new JSONResponse(['error' => 'Schema not found with ID: 7'], 404));
		$this->assertSame(sprintf($nl['Schema not found with ID: %s'], '7'), $withId->getData()['error']);

		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach (array_column($cases, 0) as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheLinkedEntityRefusalsAreTranslatedEverywhere()

	/**
	 * The import commit refusals (changed source file, preview not completed) and the schema migration run refusals
	 * (only migrations roll back, already rolled back, an active run exists) read in the Dutch catalogue's words with
	 * their values in place, and every one is a key in every backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheImportCommitAndSchemaRunRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);
		$cases      = [
			['The source file changed since it was previewed, so the preview no longer describes it. Preview the new file and commit that.', [], 409],
			['This import is in state "%s". Only a completed preview can be committed.', ['committed'], 409],
			['Only migration runs can be rolled back.', [], 422],
			['Run #%s has already been rolled back.', ['42'], 409],
			['An active run (#%s) already exists for schema %s.', ['42', '7'], 409],
		];
		foreach ($cases as [$key, $values, $status]) {
			$out = $middleware->afterController(null, 'x', new JSONResponse(['error' => vsprintf($key, $values)], $status));
			$this->assertSame(vsprintf($nl[$key], $values), $out->getData()['error'], $key);
		}

		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach (array_column($cases, 0) as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
					if (str_contains($key, '#%s') === true) {
						$this->assertStringContainsString('#42', vsprintf($translations[$key], ['42', '7']), basename($file) . ': ' . $key);
					}
				}
			}
		}
	}//end testTheImportCommitAndSchemaRunRefusalsAreTranslatedEverywhere()

	/**
	 * The external-table write refusals of a DBAL-backed register (unique, foreign-key, not-null, check, column type;
	 * the 502 rejected write is not a client error and stays English) read in the Dutch catalogue's words, and every one is a key in every backend locale, translated
	 * everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheExternalTableWriteRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);
		$cases      = [
			['23505', 409],
			['23503', 409],
			['23502', 422],
			['23514', 422],
			['22001', 422],
		];
		$keys       = [];
		foreach ($cases as [$sqlState, $status]) {
			$exception = \OCA\OpenRegister\Service\ObjectSource\DbalWriteException::fromSqlState($sqlState);
			$this->assertSame($status, $exception->getStatusCode());
			$key   = $exception->getMessage();
			$keys[] = $key;
			$out   = $middleware->afterController(null, 'x', new JSONResponse(['error' => $key], $status));
			$this->assertSame($nl[$key], $out->getData()['error'], $key);
			$this->assertNotSame($key, $out->getData()['error'], $key);
		}

		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheExternalTableWriteRefusalsAreTranslatedEverywhere()

	/**
	 * The 409 answers of an object create (identifier taken, identifier held by a deleted object, duplicate rules
	 * matched) read in the Dutch catalogue's words with their values in place, and every one is a key in every
	 * backend locale, translated everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheObjectCreateConflictsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);
		$held       = \OCA\OpenRegister\Exception\ObjectExistsException::heldByDeletedObject('abc-1')->getMessage();
		$this->assertSame(sprintf('The identifier "%s" is held by a deleted object. Restore it, or destroy it from the trash to free the identifier; a claim that must be taken again is deleted with permanent: true.', 'abc-1'), $held);
		$cases = [
			['An object with identifier "%s" already exists.', ['abc-1']],
			["This object matches %s existing object(s) on the schema's duplicate rules and cannot be created.", ['3']],
			['The identifier "%s" is held by a deleted object. Restore it, or destroy it from the trash to free the identifier; a claim that must be taken again is deleted with permanent: true.', ['abc-1']],
		];
		foreach ($cases as [$key, $values]) {
			$out = $middleware->afterController(null, 'x', new JSONResponse(['error' => vsprintf($key, $values)], 409));
			$this->assertSame(vsprintf($nl[$key], $values), $out->getData()['error'], $key);
			$this->assertNotSame(vsprintf($key, $values), $out->getData()['error'], $key);
		}

		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach (array_column($cases, 0) as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheObjectCreateConflictsAreTranslatedEverywhere()

	/**
	 * The archived, frozen (with and without a state) and preserved write refusals read in the Dutch catalogue's
	 * words with the user, date and state in place, and every one is a key in every backend locale, translated
	 * everywhere but English (#1904).
	 *
	 * @return void
	 */
	public function testTheObjectStateWriteRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);
		$full       = new \OCA\OpenRegister\Exception\ObjectStateMarker(marker: ['by' => 'alice', 'at' => '2026-12-01', 'state' => 'closed']);
		$bare       = new \OCA\OpenRegister\Exception\ObjectStateMarker(marker: ['by' => 'alice', 'at' => '2026-12-01']);
		$cases      = [
			[\OCA\OpenRegister\Exception\ObjectStateMarker::ARCHIVED_TEMPLATE, ['alice', '2026-12-01'], $full->archivedMessage()],
			[\OCA\OpenRegister\Exception\ObjectStateMarker::FROZEN_ON_STATE_TEMPLATE, ['alice', '2026-12-01', 'closed'], $full->frozenMessage()],
			[\OCA\OpenRegister\Exception\ObjectStateMarker::FROZEN_TEMPLATE, ['alice', '2026-12-01'], $bare->frozenMessage()],
		];
		foreach ($cases as [$key, $values, $message]) {
			$this->assertSame(vsprintf($key, $values), $message);
			$out = $middleware->afterController(null, 'x', new JSONResponse(['error' => $message], 409));
			$this->assertSame(vsprintf($nl[$key], $values), $out->getData()['error'], $key);
			$this->assertNotSame($message, $out->getData()['error'], $key);
		}

		$preserved = $full->preservedMessage();
		$out       = $middleware->afterController(null, 'x', new JSONResponse(['error' => $preserved], 409));
		$this->assertSame($nl[$preserved], $out->getData()['error']);

		$keys  = array_merge(array_column($cases, 0), [$preserved]);
		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			foreach ($keys as $key) {
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file) . ': ' . $key);
					$this->assertSame(substr_count($key, '%s'), substr_count($translations[$key], '%s'), basename($file) . ': ' . $key);
				}
			}
		}
	}//end testTheObjectStateWriteRefusalsAreTranslatedEverywhere()

	/**
	 * The 423 answer of a locked object reads in the Dutch catalogue's words with the holder in place, and the key
	 * is translated in every backend locale but English (#1904).
	 *
	 * @return void
	 */
	public function testTheObjectLockedRefusalIsTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);
		$key        = 'Object is locked by %s';
		$out        = $middleware->afterController(null, 'x', new JSONResponse(['error' => sprintf($key, 'alice')], 423));
		$this->assertSame(sprintf($nl[$key], 'alice'), $out->getData()['error']);
		$this->assertNotSame(sprintf($key, 'alice'), $out->getData()['error']);

		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ($files as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			$this->assertArrayHasKey($key, $translations, basename($file));
			if (basename($file) !== 'en.json') {
				$this->assertNotSame($key, $translations[$key], basename($file));
				$this->assertSame(1, substr_count($translations[$key], '%s'), basename($file));
			}
		}
	}//end testTheObjectLockedRefusalIsTranslatedEverywhere()

	/**
	 * The standards-import refusals (invalid GGM intermediate, unregistered dialect, unknown reference,
	 * undetectable upload dialect) read in the Dutch catalogue's words with their values in place, and each
	 * is translated in every backend locale but English (#1904).
	 *
	 * @return void
	 */
	public function testTheSchemaImportRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);

		$ggm = 'GGM source is not a valid normalised GGM intermediate (missing "objecttypen").';
		$out = $middleware->afterController(null, 'x', new JSONResponse(['error' => $ggm], 422));
		$this->assertSame($nl[$ggm], $out->getData()['error']);

		$cases = [
			['No importer registered for dialect "%s". Available: %s.', ['rdf', 'ggm, schema-org'], 404],
			[\OCA\OpenRegister\Exception\SchemaImportException::UNKNOWN_REFERENCE_TEMPLATE, ['ggm', 'Zaak'], 404],
			[\OCA\OpenRegister\Exception\SchemaImportException::UNDETECTABLE_DIALECT_TEMPLATE, ['ggm, schema-org'], 422],
		];
		foreach ($cases as [$template, $values, $status]) {
			$sent = vsprintf($template, $values);
			$out  = $middleware->afterController(null, 'x', new JSONResponse(['error' => $sent], $status));
			$this->assertSame(vsprintf($nl[$template], $values), $out->getData()['error']);
			$this->assertNotSame($sent, $out->getData()['error']);
		}

		$this->assertSame(
			sprintf(\OCA\OpenRegister\Exception\SchemaImportException::UNKNOWN_REFERENCE_TEMPLATE, 'ggm', 'Zaak'),
			\OCA\OpenRegister\Exception\SchemaImportException::unknownReference(reference: 'Zaak', dialect: 'ggm')->getMessage()
		);
		$this->assertSame(
			sprintf(\OCA\OpenRegister\Exception\SchemaImportException::UNDETECTABLE_DIALECT_TEMPLATE, 'ggm, schema-org'),
			\OCA\OpenRegister\Exception\SchemaImportException::undetectableDialect(supported: ['ggm', 'schema-org'])->getMessage()
		);

		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach ([$ggm, ...array_column($cases, 0)] as $key) {
			foreach ($files as $file) {
				$translations = json_decode((string)file_get_contents($file), true)['translations'];
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file));
					$this->assertSame(substr_count($key, '%s'), substr_count($translations[$key], '%s'), basename($file));
				}
			}
		}
	}//end testTheSchemaImportRefusalsAreTranslatedEverywhere()

	/**
	 * The schema change-notice 400s and the load-shedding settings 400s read in the Dutch catalogue's words with
	 * their values in place, the sentences the code builds are the catalogued ones, and each is translated in
	 * every backend locale but English (#1904).
	 *
	 * @return void
	 */
	public function testTheChangeNoticeAndLoadSheddingRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);

		$cases = [
			['changeNotice must be a text.', []],
			['changeNotice may be at most %s characters.', ['2000']],
			['pressureEnabled must be true or false.', []],
			['%s must be a whole number from %s to %s.', ['breakerFailurePercent', '1', '100']],
		];
		foreach ($cases as [$key, $values]) {
			$sent = vsprintf($key, $values);
			$out  = $middleware->afterController(null, 'x', new JSONResponse(['error' => $sent], 400));
			$this->assertSame(vsprintf($nl[$key], $values), $out->getData()['error']);
			$this->assertNotSame($sent, $out->getData()['error']);
		}

		try {
			\OCA\OpenRegister\Service\Schema\SchemaChangeNote::of(note: str_repeat('x', 100000));
			$this->fail('An over-long change notice is refused.');
		} catch (\InvalidArgumentException $e) {
			$this->assertMatchesRegularExpression('/^changeNotice may be at most \d+ characters\.$/', $e->getMessage());
		}

		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach (array_column($cases, 0) as $key) {
			foreach ($files as $file) {
				$translations = json_decode((string)file_get_contents($file), true)['translations'];
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file));
					$this->assertSame(substr_count($key, '%s'), substr_count($translations[$key], '%s'), basename($file));
				}
			}
		}
	}//end testTheChangeNoticeAndLoadSheddingRefusalsAreTranslatedEverywhere()

	/**
	 * The lifecycle transition refusals (404 without a schema or lifecycle, 422 for an undeclared or disallowed
	 * transition) read in the Dutch catalogue's words with their values in place, and each is translated in every
	 * backend locale but English (#1904).
	 *
	 * @return void
	 */
	public function testTheLifecycleTransitionRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);

		$cases = [
			['Object schema could not be resolved.', [], 404],
			['Schema "%s" does not declare x-openregister-lifecycle.', ['zaak'], 404],
			['Transition "%s" is not declared on this schema.', ['close'], 422],
			['Transition "%s" is not allowed from current state "%s".', ['close', 'draft'], 422],
			['Transition "%s" is not allowed from the current state.', ['close'], 422],
		];
		foreach ($cases as [$key, $values, $status]) {
			$sent = vsprintf($key, $values);
			$out  = $middleware->afterController(null, 'x', new JSONResponse(['error' => $sent], $status));
			$this->assertSame(vsprintf($nl[$key], $values), $out->getData()['error'], $key);
			$this->assertNotSame($sent, $out->getData()['error'], $key);
		}

		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach (array_column($cases, 0) as $key) {
			foreach ($files as $file) {
				$translations = json_decode((string)file_get_contents($file), true)['translations'];
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file));
					$this->assertSame(substr_count($key, '%s'), substr_count($translations[$key], '%s'), basename($file));
				}
			}
		}
	}//end testTheLifecycleTransitionRefusalsAreTranslatedEverywhere()

	/**
	 * The time-capture 400s read in the Dutch catalogue's words with their values in place, the duration refusal
	 * the code builds is the catalogued template, and each is translated in every backend locale but English (#1904).
	 *
	 * @return void
	 */
	public function testTheTimeCaptureRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);

		$cases = [
			['start is required (an ISO 8601 date-time)', []],
			['start must be an ISO 8601 date-time', []],
			['durationMinutes must be a whole number from %s to %s', ['1', '1440']],
		];
		foreach ($cases as [$key, $values]) {
			$sent = vsprintf($key, $values);
			$out  = $middleware->afterController(null, 'x', new JSONResponse(['error' => $sent], 400));
			$this->assertSame(vsprintf($nl[$key], $values), $out->getData()['error'], $key);
			$this->assertNotSame($sent, $out->getData()['error'], $key);
		}

		try {
			\OCA\OpenRegister\Service\CapturedTime::fromFields(fields: ['start' => '2026-11-29T10:00:00Z', 'durationMinutes' => 0], taskName: 'x');
			$this->fail('A zero duration is refused.');
		} catch (\Exception $e) {
			$this->assertMatchesRegularExpression('/^durationMinutes must be a whole number from 1 to \d+$/', $e->getMessage());
		}

		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach (array_column($cases, 0) as $key) {
			foreach ($files as $file) {
				$translations = json_decode((string)file_get_contents($file), true)['translations'];
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file));
					$this->assertSame(substr_count($key, '%s'), substr_count($translations[$key], '%s'), basename($file));
				}
			}
		}
	}//end testTheTimeCaptureRefusalsAreTranslatedEverywhere()

	/**
	 * The transition engine's 403/400 refusals and the flow-progress window 400s read in the Dutch catalogue's
	 * words with their values in place, the window refusal the code builds is the catalogued template, and each is
	 * translated in every backend locale but English (#1904).
	 *
	 * @return void
	 */
	public function testTheTransitionAndProgressWindowRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);

		$cases = [
			['You do not have permission to transition object "%s".', ['zaak-12'], 403],
			['You do not have permission to read object "%s".', ['zaak-12'], 403],
			['Transition "%s" does not accept input field(s): %s.', ['close', '"reason", "note"'], 400],
			['Transition "%s" is missing required input field(s): %s.', ['close', '"outcome"'], 400],
			['Parameter "from" is too early: a window spans at most %s days.', ['366'], 400],
			['Parameter "%s" is not a date: %s', ['to', 'tomorrowish'], 400],
			['Field "data" must be an object of input values.', [], 400],
		];
		foreach ($cases as [$key, $values, $status]) {
			$sent = vsprintf($key, $values);
			$out  = $middleware->afterController(null, 'x', new JSONResponse(['error' => $sent], $status));
			$this->assertSame(vsprintf($nl[$key], $values), $out->getData()['error'], $key);
			$this->assertNotSame($sent, $out->getData()['error'], $key);
		}

		$period = new \ReflectionClass(\OCA\OpenRegister\Service\Flow\FlowProgressPeriod::class);
		$source = (string)file_get_contents((string)$period->getFileName());
		$this->assertStringContainsString("'Parameter \"from\" is too early: a window spans at most %s days.'", $source);
		$this->assertStringContainsString("'Parameter \"%s\" is not a date: %s'", $source);

		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach (array_column($cases, 0) as $key) {
			if (str_contains($key, '%s') === true) {
				$this->assertContains($key, ErrorMessageTranslationMiddleware::TEMPLATES, $key);
			}

			foreach ($files as $file) {
				$translations = json_decode((string)file_get_contents($file), true)['translations'];
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file));
					$this->assertSame(substr_count($key, '%s'), substr_count($translations[$key], '%s'), basename($file));
				}
			}
		}
	}//end testTheTransitionAndProgressWindowRefusalsAreTranslatedEverywhere()

	/**
	 * The flow share-list 400s and the decision-table 409s read in the Dutch catalogue's words with their values in
	 * place, a share refusal the code builds is the catalogued template, and each is translated in every backend
	 * locale but English (#1904).
	 *
	 * @return void
	 */
	public function testTheFlowShareAndDecisionTableRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);

		$cases = [
			['sharedWith must be a list of entries.', [], 400],
			['Share entry %s is not an object.', ['2'], 400],
			['Share entry %s: id must be a non-empty name without commas.', ['0'], 400],
			['Share entry %s: type must be "user" or "group".', ['1'], 400],
			['Share entry %s: permission must be "read" or "run".', ['3'], 400],
			['More than one decision table has the key "%s" (%s); the key must name exactly one.', ['tarief', 'a-1, b-2'], 409],
			['A decision table with the key "%s" already exists; change the decision id or update that table.', ['tarief'], 409],
		];
		foreach ($cases as [$key, $values, $status]) {
			$sent = vsprintf($key, $values);
			$out  = $middleware->afterController(null, 'x', new JSONResponse(['error' => $sent], $status));
			$this->assertSame(vsprintf($nl[$key], $values), $out->getData()['error'], $key);
			$this->assertNotSame($sent, $out->getData()['error'], $key);
		}

		try {
			\OCA\OpenRegister\Db\Flow\FlowShares::normalise(entries: [['type' => 'robot', 'id' => 'r2']]);
			$this->fail('A share entry of an unknown type is refused.');
		} catch (\InvalidArgumentException $e) {
			$this->assertSame('Share entry 0: type must be "user" or "group".', $e->getMessage());
		}

		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach (array_column($cases, 0) as $key) {
			if (str_contains($key, '%s') === true) {
				$this->assertContains($key, ErrorMessageTranslationMiddleware::TEMPLATES, $key);
			}

			foreach ($files as $file) {
				$translations = json_decode((string)file_get_contents($file), true)['translations'];
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file));
					$this->assertSame(substr_count($key, '%s'), substr_count($translations[$key], '%s'), basename($file));
				}
			}
		}
	}//end testTheFlowShareAndDecisionTableRefusalsAreTranslatedEverywhere()

	/**
	 * The service-account 422s, the identifier-scheme migration 400s and the text-search configuration 400 read in
	 * the Dutch catalogue's words with their values in place, and each is translated in every backend locale but
	 * English (#1904).
	 *
	 * @return void
	 */
	public function testTheServiceAccountIdentifierMigrationAndSearchConfigRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);

		$cases = [
			['A service account needs a name.', [], 422],
			['A service account needs an owner group.', [], 422],
			['A service account needs a contact name.', [], 422],
			['A service account needs a contact e-mail.', [], 422],
			['A service account needs a purpose.', [], 422],
			['A user "%s" already exists.', ['svc-koppeling'], 422],
			['The user "%s" could not be created.', ['svc-koppeling'], 422],
			['The owner group "%s" does not exist.', ['team-zaken'], 422],
			['"%s" is not a generated identifier.', ['title'], 400],
			['The previous format is not usable: %s', ['Unknown token {x}'], 400],
			['Schema %s has no property "%s".', ['12', 'zaaknummer'], 400],
			['Unknown text search configuration for %s. Known: %s.', ['search.textSearchConfig', 'dutch, simple'], 400],
		];
		foreach ($cases as [$key, $values, $status]) {
			$sent = vsprintf($key, $values);
			$out  = $middleware->afterController(null, 'x', new JSONResponse(['error' => $sent], $status));
			$this->assertSame(vsprintf($nl[$key], $values), $out->getData()['error'], $key);
			$this->assertNotSame($sent, $out->getData()['error'], $key);
		}

		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach (array_column($cases, 0) as $key) {
			if (str_contains($key, '%s') === true) {
				$this->assertContains($key, ErrorMessageTranslationMiddleware::TEMPLATES, $key);
			}

			foreach ($files as $file) {
				$translations = json_decode((string)file_get_contents($file), true)['translations'];
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file));
					$this->assertSame(substr_count($key, '%s'), substr_count($translations[$key], '%s'), basename($file));
				}
			}
		}
	}//end testTheServiceAccountIdentifierMigrationAndSearchConfigRefusalsAreTranslatedEverywhere()

	/**
	 * The object deny-list 400s and the link-expiry 400 the sharing endpoint answers in `message` read in the Dutch
	 * catalogue's words with their values in place, and each is translated in every backend locale but English (#1904).
	 *
	 * @return void
	 */
	public function testTheDenyListAndLinkExpiryRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);

		$cases = [
			['A deny names a verb such as "read" for each list of principals', []],
			['The deny of "%s" must be a list of principals', ['read']],
			['The deny of "%s" names a principal that is not a name', ['update']],
			['The deny of "%s" reaches the owner through "%s": a record keeps the person who manages it. Deny the groups or accounts to keep out instead.', ['read', 'behandelaars']],
			['Could not read that expiry date', []],
		];
		foreach ($cases as [$key, $values]) {
			$sent = vsprintf($key, $values);
			$out  = $middleware->afterController(null, 'x', new JSONResponse(['message' => $sent], 400));
			$this->assertSame(vsprintf($nl[$key], $values), $out->getData()['message'], $key);
			$this->assertNotSame($sent, $out->getData()['message'], $key);
		}

		$files = glob(__DIR__ . '/../../../l10n/*.json');
		$this->assertCount(37, $files);
		foreach (array_column($cases, 0) as $key) {
			if (str_contains($key, '%s') === true) {
				$this->assertContains($key, ErrorMessageTranslationMiddleware::TEMPLATES, $key);
			}

			foreach ($files as $file) {
				$translations = json_decode((string)file_get_contents($file), true)['translations'];
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file));
					$this->assertSame(substr_count($key, '%s'), substr_count($translations[$key], '%s'), basename($file));
				}
			}
		}
	}//end testTheDenyListAndLinkExpiryRefusalsAreTranslatedEverywhere()

	/**
	 * The share "what crosses" 400s the federation controller answers in `error` read in the Dutch catalogue's words
	 * with the part list in place, and each is translated in every backend locale but English (#1904).
	 *
	 * @return void
	 */
	public function testTheShareCrossesRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);

		$cases = [
			'What crosses must be a list of: %s',
			'Unknown part of an object to share; known parts are: %s',
		];
		foreach ($cases as $key) {
			$sent = vsprintf($key, ['data, files, timeline']);
			$out  = $middleware->afterController(null, 'x', new JSONResponse(['error' => $sent], 400));
			$this->assertSame(vsprintf($nl[$key], ['data, files, timeline']), $out->getData()['error'], $key);
			$this->assertNotSame($sent, $out->getData()['error'], $key);
			$this->assertContains($key, ErrorMessageTranslationMiddleware::TEMPLATES, $key);

			foreach (glob(__DIR__ . '/../../../l10n/*.json') as $file) {
				$translations = json_decode((string)file_get_contents($file), true)['translations'];
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file));
					$this->assertSame(1, substr_count($translations[$key], '%s'), basename($file));
				}
			}
		}
	}//end testTheShareCrossesRefusalsAreTranslatedEverywhere()

	/**
	 * The object graph transfer refusals the transfer controller answers in `message` (policy gaps, foreign objects,
	 * unreadable objects, unknown target organisation, invalid policy) read in the Dutch catalogue's words with the
	 * value in place, and each is translated in every backend locale but English (#1904).
	 *
	 * @return void
	 */
	public function testTheObjectGraphTransferRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);

		$cases = [
			['Name a policy (move, copy or drop) for the schemas the transfer reaches: %s', 'contacts, notes', 400],
			[
				'These objects belong to another organisation than the one the transfer leaves and cannot be moved; copy or drop them: %s',
				'5b0c3f1e-0000-4000-8000-000000000001',
				400,
			],
			['The transfer reaches an object you may not read: %s', '5b0c3f1e-0000-4000-8000-000000000002', 403],
			['Organisation not found: %s', '5b0c3f1e-0000-4000-8000-000000000003', 404],
			['The policy for schema %s must be move, copy or drop', '42', 400],
		];
		foreach ($cases as [$key, $value, $status]) {
			$sent = sprintf($key, $value);
			$out  = $middleware->afterController(null, 'x', new JSONResponse(['message' => $sent], $status));
			$this->assertSame(sprintf($nl[$key], $value), $out->getData()['message'], $key);
			$this->assertNotSame($sent, $out->getData()['message'], $key);
			$this->assertContains($key, ErrorMessageTranslationMiddleware::TEMPLATES, $key);

			foreach (glob(__DIR__ . '/../../../l10n/*.json') as $file) {
				$translations = json_decode((string)file_get_contents($file), true)['translations'];
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file));
					$this->assertSame(1, substr_count($translations[$key], '%s'), basename($file));
				}
			}
		}
	}//end testTheObjectGraphTransferRefusalsAreTranslatedEverywhere()

	/**
	 * The external-table write refusals that carry no SQLSTATE (composite id shape, generic constraint, unknown or
	 * non-scalar property, missing composite key column), which ObjectSourceErrorMiddleware answers in `error`, read
	 * in the Dutch catalogue's words with the column in place, and each is translated in every backend locale but
	 * English (#1904).
	 *
	 * @return void
	 */
	public function testTheExternalTableShapeRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);

		$cases = [
			["The object id does not match the table's composite key shape.", null, 400],
			['A constraint on the external table was violated.', null, 422],
			['Property "%s" is not a column of the external table.', 'postcode', 400],
			['Property "%s" must be a scalar value.', 'postcode', 400],
			['Composite-key inserts must supply every key column; "%s" is missing.', 'order_id', 400],
		];
		foreach ($cases as [$key, $value, $status]) {
			$sent     = $key;
			$expected = $nl[$key];
			if ($value !== null) {
				$sent     = sprintf($key, $value);
				$expected = sprintf($nl[$key], $value);
				$this->assertContains($key, ErrorMessageTranslationMiddleware::TEMPLATES, $key);
			}

			$out = $middleware->afterController(null, 'x', new JSONResponse(['error' => $sent], $status));
			$this->assertSame($expected, $out->getData()['error'], $key);
			$this->assertNotSame($sent, $out->getData()['error'], $key);

			foreach (glob(__DIR__ . '/../../../l10n/*.json') as $file) {
				$translations = json_decode((string)file_get_contents($file), true)['translations'];
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file));
					$this->assertSame(substr_count($key, '%s'), substr_count($translations[$key], '%s'), basename($file));
				}
			}
		}
	}//end testTheExternalTableShapeRefusalsAreTranslatedEverywhere()

	/**
	 * The 4xx sentences controllers write themselves (object key, audit category, code step right and items, schema
	 * classification and import reference, inbox counts, content report status, URN lookup, translation
	 * object, schema delete dispositions, flow subject schema and graph body, share grant check, read rate limit)
	 * read in the Dutch catalogue's words with their values in place, and each is translated in every backend locale
	 * but English (#1904).
	 *
	 * @return void
	 */
	public function testTheControllerWrittenRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);

		$cases = [
			['The key needs a value for: %s.', ['kvkNumber, branch']],
			['category must be "%s" or "%s"', ['domain', 'administrative']],
			['Trying a code step needs the right %s.', ['flow.code']],
			['items must be a list of at most %s objects.', ['50']],
			['classification must be one of: %s.', ['public, internal']],
			['A "reference" identifying the %s type/objecttype to import is required.', ['GGM']],
			['counts must be a list of at most %s inbox queries', ['50']],
			['status must be one of: %s', ['open, resolved']],
			['URL is not an OpenRegister object reference', []],
			['object not found', []],
			['force and deleteObjects are mutually exclusive: force orphans the objects, deleteObjects removes them. Pick one.', []],
			["The subject's schema could not be resolved.", []],
			[
				'Body does not describe a flow graph: it needs a non-empty "nodes" list whose entries carry an "id", '
				. 'and a non-empty "edges" list whose entries carry "from"/"to".',
				[],
			],
			['The grant could not be checked against your own rights', []],
			['Rate limit exceeded', []],
		];
		foreach ($cases as [$key, $values]) {
			$sent = vsprintf($key, $values);
			$out  = $middleware->afterController(null, 'x', new JSONResponse(['error' => $sent], 400));
			$this->assertSame(vsprintf($nl[$key], $values), $out->getData()['error'], $key);
			$this->assertNotSame($sent, $out->getData()['error'], $key);
			if ($values !== []) {
				$this->assertContains($key, ErrorMessageTranslationMiddleware::TEMPLATES, $key);
			}

			foreach (glob(__DIR__ . '/../../../l10n/*.json') as $file) {
				$translations = json_decode((string)file_get_contents($file), true)['translations'];
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file));
					$this->assertSame(substr_count($key, '%s'), substr_count($translations[$key], '%s'), basename($file));
				}
			}
		}
	}//end testTheControllerWrittenRefusalsAreTranslatedEverywhere()

	/**
	 * The save refusals a create or update answers with 403 (WriteFailureAnswer) are translated.
	 *
	 * A malformed data URI in a file property and a dry run against an externally
	 * served schema reach the caller as `{"error": <message>}` with status 403,
	 * so each message is a key in every backend catalogue (#1904).
	 *
	 * @return void
	 */
	public function testTheSaveInputRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);

		$keys = [
			'Invalid data URI format',
			'Invalid base64 content in data URI',
			'Invalid base64 content',
			'A dry run cannot preview a write to a schema served from an external source.',
		];
		foreach ($keys as $key) {
			$out = $middleware->afterController(null, 'x', new JSONResponse(['error' => $key], 403));
			$this->assertSame($nl[$key], $out->getData()['error'], $key);
			$this->assertNotSame($key, $out->getData()['error'], $key);

			foreach (glob(__DIR__ . '/../../../l10n/*.json') as $file) {
				$translations = json_decode((string)file_get_contents($file), true)['translations'];
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file));
				}
			}
		}
	}//end testTheSaveInputRefusalsAreTranslatedEverywhere()

	/**
	 * The file property refusals of the object save path (upload guard, file property handler, uploaded file
	 * reader) reach the caller through WriteFailureAnswer as `{"error": <message>}` with status 403; each is a
	 * template, read in the Dutch catalogue's words with its values in place, and translated in every backend
	 * locale but English (#1904).
	 *
	 * @return void
	 */
	public function testTheFilePropertyRefusalsAreTranslatedEverywhere(): void {
		$nl   = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($nl[$text] ?? $text), $parameters)
		);
		$middleware = new ErrorMessageTranslationMiddleware(l10n: $l10n);

		$cases = [
			['File at %s contains script shebang. Script files are blocked for security reasons.', ['attachment']],
			['File at %s contains PHP code. PHP files are blocked for security reasons.', ['attachments[2]']],
			["File at %s has invalid type '%s'. Allowed types: %s", ['attachment', 'text/html', 'application/pdf, image/png']],
			['File at %s exceeds maximum size (%s bytes). File size: %s bytes', ['attachment', '1048576', '2097152']],
			[
				'File at %s is an executable file (.%s). Executable files are blocked for security reasons. '
				. 'Allowed formats: documents, images, archives, data files.',
				['attachment', 'exe'],
			],
			["File at %s has executable MIME type '%s'. Executable files are blocked for security reasons.", ['attachment', 'application/x-msdownload']],
			['File at %s contains executable code (%s). Executable files are blocked for security reasons.', ['attachment', 'ELF']],
			["File property '%s' only accepts files in the object's folder", ['attachment']],
			["Property '%s' is configured as array but received non-array value", ['attachments']],
			["Unsupported file input type for property '%s'", ['attachment']],
			["File object for property '%s' has no downloadable URL", ['attachment']],
			['Unable to fetch file from URL: %s', ['https://example.com/a%20b.pdf']],
			["Failed to read uploaded file for field '%s'", ['attachment']],
		];
		foreach ($cases as [$key, $values]) {
			$this->assertContains($key, ErrorMessageTranslationMiddleware::TEMPLATES, $key);
			$sent = vsprintf($key, $values);
			$out  = $middleware->afterController(null, 'x', new JSONResponse(['error' => $sent], 403));
			$this->assertSame(vsprintf($nl[$key], $values), $out->getData()['error'], $key);
			$this->assertNotSame($sent, $out->getData()['error'], $key);

			foreach (glob(__DIR__ . '/../../../l10n/*.json') as $file) {
				$translations = json_decode((string)file_get_contents($file), true)['translations'];
				$this->assertArrayHasKey($key, $translations, basename($file));
				if (basename($file) !== 'en.json') {
					$this->assertNotSame($key, $translations[$key], basename($file));
					$this->assertSame(substr_count($key, '%s'), substr_count($translations[$key], '%s'), basename($file));
				}
			}
		}
	}//end testTheFilePropertyRefusalsAreTranslatedEverywhere()

}//end class
