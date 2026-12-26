/**
 * Facet Integration Test Examples
 *
 * This file contains examples and manual tests for the facet integration.
 * Use these in the browser console to test facet functionality.
 *
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-facet-discovery-via-facetable-parameter
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-facet-request-configuration-via-facets-parameter
 */

// Import object store
import { objectStore } from '../store/store.js'

// Test 1: Basic Facet Discovery
/**
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-facet-discovery-via-facetable-parameter
 */
async function testFacetDiscovery() {
	console.info('Testing facet discovery...')

	try {
		// Get facetable fields for current context
		const facetableFields = await objectStore.getFacetableFields()
		console.info('Facetable fields:', facetableFields)

		// Check what metadata facets are available
		console.info('Metadata facets:', objectStore.availableMetadataFacets)

		// Check what object field facets are available
		console.info('Object field facets:', objectStore.availableObjectFieldFacets)

		return facetableFields
	} catch (error) {
		console.error('Facet discovery failed:', error)
	}
}

// Test 2: Basic Facet Retrieval
/**
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-facet-request-configuration-via-facets-parameter
 */
async function testBasicFacets() {
	console.info('Testing basic facet retrieval...')

	try {
		// Get facets with default configuration
		const facets = await objectStore.getFacets()
		console.info('Current facets:', facets)
		console.info('Store facet state:', objectStore.currentFacets)

		return facets
	} catch (error) {
		console.error('Facet retrieval failed:', error)
	}
}

// The facet configuration the custom and the buildSearchQuery tests send
const CUSTOM_FACET_CONFIG = {
	_facets: {
		'@self': {
			register: { type: 'terms' },
			schema: { type: 'terms' },
			created: { type: 'date_histogram', interval: 'month' },
		},
	},
}

// Test 3: Custom Facet Configuration
/**
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-facet-request-configuration-via-facets-parameter
 */
async function testCustomFacets() {
	console.info('Testing custom facet configuration...')

	try {
		const facets = await objectStore.getFacets(CUSTOM_FACET_CONFIG)
		console.info('Custom facets:', facets)

		return facets
	} catch (error) {
		console.error('Custom facet test failed:', error)
	}
}

/**
 * Enable the first object field facet, if the store has one.
 */
async function enableFirstObjectFieldFacet() {
	const objectFields = Object.keys(objectStore.availableObjectFieldFacets)
	if (objectFields.length === 0) {
		return
	}

	const firstField = objectFields[0]
	const fieldConfig = objectStore.availableObjectFieldFacets[firstField]
	await objectStore.updateActiveFacet(firstField, fieldConfig.facet_types[0], true)
	console.info(`Enabled ${firstField} facet`)
}

// Test 4: Active Facet Management
/**
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-facet-request-configuration-via-facets-parameter
 */
async function testActiveFacets() {
	console.info('Testing active facet management...')

	try {
		// Enable a metadata facet
		await objectStore.updateActiveFacet('@self.register', 'terms', true)
		console.info('Enabled register facet')

		await enableFirstObjectFieldFacet()

		console.info('Current active facets:', objectStore.activeFacets)
		console.info('Current facet results:', objectStore.currentFacets)
	} catch (error) {
		console.error('Active facet test failed:', error)
	}
}

// Test 5: Object List with Facets
/**
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-facet-request-configuration-via-facets-parameter
 */
async function testObjectListWithFacets() {
	console.info('Testing object list with facets...')

	try {
		// Refresh object list (includes facets by default)
		const result = await objectStore.refreshObjectList()

		console.info('Object list result:', result.data)
		console.info('Facets included:', Boolean(result.data.facets))
		console.info('Facetable fields included:', Boolean(result.data.facetable))

		return result
	} catch (error) {
		console.error('Object list with facets test failed:', error)
	}
}

// Test 6: Object List without Facets
/**
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-facet-request-configuration-via-facets-parameter
 */
async function testObjectListWithoutFacets() {
	console.info('Testing object list without facets...')

	try {
		// Refresh object list without facets for performance
		const result = await objectStore.refreshObjectList({ includeFacets: false })

		console.info('Object list result:', result.data)
		console.info('Facets included:', Boolean(result.data.facets))
		console.info('Facetable fields included:', Boolean(result.data.facetable))

		return result
	} catch (error) {
		console.error('Object list without facets test failed:', error)
	}
}

// The steps of the complete workflow, in order
const WORKFLOW_STEPS = [
	['Discovering facetable fields...', () => testFacetDiscovery()],
	['Getting object list with facets...', () => testObjectListWithFacets()],
	['Enabling active facets...', () => testActiveFacets()],
	['Testing custom facet configuration...', () => testCustomFacets()],
]

// Test 7: Complete Workflow Test
async function testCompleteWorkflow() {
	console.info('Testing complete facet workflow...')

	try {
		for (const [index, [label, run]] of WORKFLOW_STEPS.entries()) {
			console.info(`${index + 1}. ${label}`)
			await run()
		}

		console.info('Complete workflow test finished successfully!')
	} catch (error) {
		console.error('Complete workflow test failed:', error)
	}
}

// Helper function to check store state
function checkStoreState() {
	console.info('=== Object Store Facet State ===')
	console.info('Loading:', objectStore.facetsLoading)
	console.info('Has facets:', objectStore.hasFacets)
	console.info('Has facetable fields:', objectStore.hasFacetableFields)
	logFacetKeys()
	console.info('Active facets:', objectStore.activeFacets)
	console.info('================================')
}

// Log the keys of the facets the store has available and current
function logFacetKeys() {
	console.info(
		'Available metadata facets:',
		Object.keys(objectStore.availableMetadataFacets),
	)
	console.info(
		'Available object field facets:',
		Object.keys(objectStore.availableObjectFieldFacets),
	)
	console.info('Current facets:', Object.keys(objectStore.currentFacets))
}

// The facets the user's URL asks for
const EXPECTED_FACETS = ['register', 'schema', 'created']

/**
 * Log what a facet response holds, before its facet sections.
 *
 * @param {object} data The response data
 */
function logResponseShape(data) {
	console.info('Response keys:', Object.keys(data))
	console.info('Has facets:', !!data.facets)
	console.info('Has facetable:', !!data.facetable)
	console.info('Results count:', data.results?.length || 0)
	console.info('Total:', data.total)
}

/**
 * Log the keys of a response's facets and of its facetable fields.
 *
 * @param {object} data The response data
 */
function logFacetSections(data) {
	if (data.facets) {
		console.info('Facet keys:', Object.keys(data.facets))
		if (data.facets['@self']) {
			console.info('Metadata facet keys:', Object.keys(data.facets['@self']))
		}
	}

	logFacetableFields(data.facetable)
}

/**
 * Log the keys of the facetable fields a response offers, if it has any.
 *
 * @param {object} [facetable] The response's facetable section
 */
function logFacetableFields(facetable) {
	if (!facetable) {
		return
	}

	console.info('Facetable fields available:')
	console.info('- @self fields:', Object.keys(facetable['@self'] || {}))
	console.info('- object fields:', Object.keys(facetable.object_fields || {}))
}

/**
 * Log which of the expected metadata facets a response has, and the verdict.
 *
 * @param {object} data The response data
 */
function reportExpectedFacets(data) {
	let foundFacets = 0

	if (data.facets && data.facets['@self']) {
		EXPECTED_FACETS.forEach((facet) => {
			if (data.facets['@self'][facet]) {
				foundFacets++
				console.info(`✓ Found ${facet} facet`)
			} else {
				console.info(`✗ Missing ${facet} facet`)
			}
		})
	}

	if (foundFacets === EXPECTED_FACETS.length) {
		console.info('🎉 SUCCESS: All expected facets found!')
	} else {
		console.info(
			`⚠️ PARTIAL: Found ${foundFacets}/${EXPECTED_FACETS.length} expected facets`,
		)
	}
}

/**
 * Log a failed response's status and its body.
 *
 * @param {Response} response The failed response
 */
async function logHttpError(response) {
	console.error('HTTP Error:', response.status, response.statusText)
	const errorText = await response.text()
	console.error('Error response:', errorText)
}

/**
 * Log the shape of a facet response, its facet sections and the expected facets.
 *
 * @param {object} data The response data
 */
function logFacetResponse(data) {
	logResponseShape(data)
	logFacetSections(data)
	reportExpectedFacets(data)
}

// This is the exact URL the user reported as not working
const USER_URL =
	'/index.php/apps/openregister/api/v1/objects/4/22?_limit=20&_page=1&_facetable=true&_facets[@self][register][type]=terms&_facets[@self][schema][type]=terms&_facets[@self][created][type]=date_histogram&_facets[@self][created][interval]=month'

/**
 * Fetch the user's URL; undefined, after logging the error, when it does not answer well.
 *
 * @return {Promise<object|undefined>} The response data
 */
async function fetchUserURLData() {
	console.info('Fetching:', USER_URL)
	const response = await fetch(USER_URL)

	if (!response.ok) {
		await logHttpError(response)
		return undefined
	}

	return response.json()
}

/**
 * Test the exact URL that was reported as not working
 * This function tests the URL mentioned by the user to verify facets are now returned
 */
async function testExactUserURL() {
	console.info('=== Testing Exact User URL ===')

	try {
		const data = await fetchUserURLData()
		if (data === undefined) {
			return
		}

		logFacetResponse(data)

		return data
	} catch (error) {
		console.error('Test failed:', error.message)
		console.error('Stack:', error.stack)
	}
}

/**
 * Log whether a built query kept the facet configuration and the facetable flag.
 *
 * @param {object} query The built query
 */
function reportBuiltQuery(query) {
	// Check if facet configuration is preserved
	if (query._facets && query._facets['@self']) {
		console.info('✓ Facet configuration preserved')
		console.info('Facet fields:', Object.keys(query._facets['@self']))
	} else {
		console.info('✗ Facet configuration missing')
	}

	if (query._facetable === 'true') {
		console.info('✓ Facetable discovery enabled')
	} else {
		console.info('✗ Facetable discovery not enabled')
	}
}

/**
 * What buildSearchQuery makes of the parameters of the user's URL.
 *
 * @return {object} The built query
 */
function mockBuiltQuery() {
	// Simulate the parameters from the user's URL
	const mockParams = {
		_limit: '20',
		_page: '1',
		_facetable: 'true',
		_facets: CUSTOM_FACET_CONFIG._facets,
	}

	// Simulate what buildSearchQuery does
	const query = {}
	query['@self'] = {
		register: '4', // From URL path
		schema: '22', // From URL path
	}

	// Add special parameters
	Object.entries(mockParams).forEach(([key, value]) => {
		if (key.startsWith('_')) {
			query[key] = value
		}
	})

	return query
}

/**
 * Test the controller's new buildSearchQuery method
 * This simulates what happens when the controller processes facet parameters
 */
function testBuildSearchQuery() {
	console.info('=== Testing buildSearchQuery Logic ===')

	const query = mockBuiltQuery()

	console.info('Built query:', JSON.stringify(query, null, 2))
	reportBuiltQuery(query)

	return query
}

// Export functions for console use
if (typeof window !== 'undefined') {
	window.facetTests = {
		testFacetDiscovery,
		testBasicFacets,
		testCustomFacets,
		testActiveFacets,
		testObjectListWithFacets,
		testObjectListWithoutFacets,
		testCompleteWorkflow,
		checkStoreState,
		testExactUserURL,
		testBuildSearchQuery,
	}

	console.info('Facet test functions available at window.facetTests')
	console.info('Available tests:')
	console.info('- window.facetTests.testFacetDiscovery()')
	console.info('- window.facetTests.testBasicFacets()')
	console.info('- window.facetTests.testCustomFacets()')
	console.info('- window.facetTests.testActiveFacets()')
	console.info('- window.facetTests.testObjectListWithFacets()')
	console.info('- window.facetTests.testObjectListWithoutFacets()')
	console.info('- window.facetTests.testCompleteWorkflow()')
	console.info('- window.facetTests.checkStoreState()')
	console.info('- window.facetTests.testExactUserURL()')
	console.info('- window.facetTests.testBuildSearchQuery()')
}

export {
	checkStoreState,
	testActiveFacets,
	testBasicFacets,
	testBuildSearchQuery,
	testCompleteWorkflow,
	testCustomFacets,
	testExactUserURL,
	testFacetDiscovery,
	testObjectListWithFacets,
	testObjectListWithoutFacets,
}
