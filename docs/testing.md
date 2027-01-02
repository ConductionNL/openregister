# Testing

This document describes the testing strategy and CI/CD pipeline for OpenRegister.

## CI/CD Pipeline Architecture

OpenRegister uses a comprehensive two-stage CI/CD pipeline that ensures code quality and functionality across multiple database and storage configurations.

```mermaid
graph TB
    Start([Push/PR to Branch]) --> Stage1{Stage 1: Code Quality}
    
    Stage1 --> PHPQA[PHPQA Analysis<br/>PHPCS, PHPMD, Psalm]
    Stage1 --> DependencyCheck[Dependency & License Check<br/>composer audit]
    Stage1 --> ContainerScan[Container Security Scan<br/>Trivy]
    
    PHPQA --> QualityGate{All Quality<br/>Checks Pass?}
    DependencyCheck --> QualityGate
    ContainerScan --> QualityGate
    
    QualityGate -->|No| FailStage1[❌ Pipeline Failed<br/>Fix Quality Issues]
    QualityGate -->|Yes| Stage2{Stage 2: Functionality Tests<br/>Parallel Execution}
    
    Stage2 --> PG_Normal[PostgreSQL<br/>Normal Storage]
    Stage2 --> PG_Magic[PostgreSQL<br/>Magic Mapper]
    Stage2 --> MySQL_Normal[MySQL<br/>Normal Storage]
    Stage2 --> MySQL_Magic[MySQL<br/>Magic Mapper]
    
    PG_Normal --> Newman1[Newman Tests<br/>CRUD + Relations]
    PG_Magic --> Newman2[Newman Tests<br/>Dual Storage Mode]
    MySQL_Normal --> Newman3[Newman Tests<br/>CRUD + Relations]
    MySQL_Magic --> Newman4[Newman Tests<br/>Dual Storage Mode]
    
    Newman1 --> Results{All Tests Pass?}
    Newman2 --> Results
    Newman3 --> Results
    Newman4 --> Results
    
    Results -->|No| FailStage2[❌ Tests Failed<br/>Review Artifacts]
    Results -->|Yes| Summary[✅ Generate Summary Report]
    
    Summary --> PRComment[Comment on PR<br/>with Results]
    PRComment --> Success([✅ Pipeline Success])
    
    FailStage1 --> End([End])
    FailStage2 --> End
    Success --> End
    
    style Stage1 fill:#e1f5ff,stroke:#0288d1
    style Stage2 fill:#fff9e1,stroke:#ffa726
    style QualityGate fill:#f0f4ff,stroke:#5e35b1
    style Results fill:#f0f4ff,stroke:#5e35b1
    style Success fill:#e8f5e9,stroke:#43a047
    style FailStage1 fill:#ffebee,stroke:#e53935
    style FailStage2 fill:#ffebee,stroke:#e53935
    
    style PG_Normal fill:#e3f2fd,stroke:#1976d2
    style PG_Magic fill:#e3f2fd,stroke:#1976d2
    style MySQL_Normal fill:#fff3e0,stroke:#f57c00
    style MySQL_Magic fill:#fff3e0,stroke:#f57c00
```

## Stage 1: Code Quality

Stage 1 runs sequentially and must pass before Stage 2 begins. All checks must succeed.

### PHPQA Analysis
- **PHPCS**: Code style checks (0 errors required)
- **PHPMD**: Code quality analysis (≤150 violations threshold)
- **Psalm**: Static type analysis (0 errors required)

**Thresholds:**
- PHPCS Errors: **Must be 0**
- Psalm Errors: **Must be 0**
- PHPMD Violations: **Must be ≤150**

### Dependency & License Check
- Security vulnerability scanning (`composer audit`)
- License compliance validation
- Composer.json validation

### Container Security Scan
- Trivy vulnerability scanner
- Scans base Docker images
- SARIF report uploaded to GitHub Security

## Stage 2: Functionality Tests

Stage 2 runs 4 test jobs in parallel for fast feedback. Each job tests a unique combination of database and storage mode.

### Test Matrix

| Job # | Database | Storage Mode | Description |
|-------|----------|--------------|-------------|
| 1 | PostgreSQL | Normal (Blob) | Objects stored as JSON in single table |
| 2 | PostgreSQL | Magic Mapper | Objects stored in dedicated schema tables |
| 3 | MySQL | Normal (Blob) | Objects stored as JSON in single table |
| 4 | MySQL | Magic Mapper | Objects stored in dedicated schema tables |

### Database Configurations

#### PostgreSQL
- **Image**: `pgvector/pgvector:pg16`
- **Extensions**: pgvector, pg_trgm (for search)
- **Port**: 5432

#### MySQL
- **Image**: `mysql:8.0`
- **Charset**: utf8mb4
- **Port**: 3306

### Storage Modes

#### Normal Storage (JSON Blob)
Objects are stored as JSON in the `oc_openregister_objects` table:
```json
{
  "uuid": "123e4567-e89b-12d3-a456-426614174000",
  "schema": "Person",
  "object": {
    "name": "John Doe",
    "email": "john@example.com"
  }
}
```

#### Magic Mapper (Multi-table)
Objects are stored in dedicated tables with proper database columns:
```sql
CREATE TABLE oc_openregister_person (
  _id BIGINT PRIMARY KEY,
  _uuid VARCHAR(255),
  _name VARCHAR(255),
  name VARCHAR(255),
  email VARCHAR(255)
);
```

### Newman Integration Tests

Each test job runs the complete Newman test suite:

**Tests Included:**
- CRUD operations (Create, Read, Update, Delete)
- Relations testing (/uses and /used endpoints)
- Search functionality
- Filtering and pagination
- Validation rules
- Error handling

**Test Collections:**
- `openregister-crud.postman_collection.json` - Main CRUD tests
- Dual storage mode tests (Normal + Magic Mapper)

**Running Locally:**
```bash
# Normal storage tests
cd tests/integration
./run-tests.sh

# Dual storage tests (both modes)
./run-dual-storage-tests.sh
```

## Test Results & Artifacts

### Artifacts Uploaded (30-day retention)
- PHPQA reports (HTML + JSON)
- Newman test results (HTML + JSON)
- License report (JSON)
- Trivy security scan (SARIF)

### PR Comments
Automated PR comments include:
- Quality score breakdown
- Test results matrix
- Pass/fail status for each job
- Links to detailed artifacts

Example:
```
# 🎯 CI Pipeline Results

## Stage 1: Code Quality ✅
All quality checks passed!

## Stage 2: Functionality Tests

| Database | Storage Mode | Status |
|----------|--------------|--------|
| PostgreSQL | Normal (Blob) | ✅ success |
| PostgreSQL | Magic Mapper | ✅ success |
| MySQL | Normal (Blob) | ✅ success |
| MySQL | Magic Mapper | ✅ success |

📊 Detailed reports available in workflow artifacts.
```

## Local Testing

### Prerequisites
```bash
# Install dependencies
composer install
npm install -g newman newman-reporter-htmlextra

# Start Docker environment
cd apps-extra/openregister
docker-compose up -d
```

### Running Quality Checks
```bash
# PHP Lint
composer lint

# Code Style (PHPCS)
composer phpcs

# Static Analysis (Psalm)
composer psalm

# Code Quality (PHPMD)
composer phpmd

# All Quality Checks
composer phpqa
```

### Running Integration Tests
```bash
# Single storage mode
cd tests/integration
./run-tests.sh

# Both storage modes
./run-dual-storage-tests.sh --verbose

# Specific environment
export BASE_URL=http://localhost:8080
export ADMIN_USER=admin
export ADMIN_PASSWORD=admin
./run-tests.sh --mode ci --clean
```

## Quality Standards

### PHPCS (Code Style)
- **Target**: 0 errors
- **Standard**: Custom ruleset based on PEAR + Squiz + PSR
- **Config**: `phpcs.xml`

**Common violations:**
- Line length > 125 characters (warning)
- Missing doc comments
- Incorrect spacing

### Psalm (Static Analysis)
- **Target**: 0 errors
- **Level**: 4 (balanced)
- **Config**: `psalm.xml`

**Common violations:**
- Missing type hints
- Invalid return types
- Undefined variables

### PHPMD (Code Quality)
- **Target**: ≤150 violations
- **Config**: `phpmd.xml`

**Acceptable violations (with suppressions):**
- BooleanArgumentFlag - API pattern for filters
- ExcessiveMethodLength - Complex business logic
- CyclomaticComplexity - Complex algorithms
- StaticAccess - Framework requirements

## Continuous Integration

### Triggers
The CI pipeline runs on:
- Push to `main`, `master`, `development`, `dev`
- Pull requests to these branches
- Manual workflow dispatch

### Branch Protection
Recommended branch protection rules:
- ✅ Require status checks to pass
- ✅ Require CI pipeline success
- ✅ Require up-to-date branches
- ✅ Require code review approval

### Workflow Files
- `.github/workflows/ci-pipeline.yml` - Main CI/CD pipeline
- `.github/workflows/quality-check.yml` - Legacy quality checks
- `.github/workflows/newman-tests.yml` - Legacy Newman tests

## Performance

### Pipeline Execution Time
- **Stage 1**: ~5-10 minutes
- **Stage 2**: ~15-20 minutes (parallel)
- **Total**: ~20-30 minutes

### Optimization
- ✅ Parallel test execution (4 jobs)
- ✅ Docker layer caching
- ✅ Composer dependency caching
- ✅ Newman report caching

## Troubleshooting

### Pipeline Failures

#### Stage 1 Failures
**PHPCS Errors:**
```bash
# Auto-fix style issues
composer phpcs:fix

# Check remaining issues
composer phpcs
```

**Psalm Errors:**
```bash
# Update baseline (if intentional)
composer psalm:baseline

# Check specific file
vendor/bin/psalm lib/Service/MyService.php
```

**PHPMD Violations:**
```bash
# Generate report
composer phpmd > phpmd-report.txt

# Add suppression (see below)
```

#### Stage 2 Failures
**Newman Test Failures:**
```bash
# Run locally with verbose output
cd tests/integration
./run-tests.sh --verbose

# Check specific collection
newman run openregister-crud.postman_collection.json \
  --env-var "base_url=http://localhost:8080" \
  --reporters cli,htmlextra
```

**Database Connection Issues:**
```bash
# Check database service
docker-compose ps

# Check logs
docker-compose logs db

# Restart services
docker-compose restart
```

### PHPMD Suppressions

For architectural patterns that are intentional, add inline suppressions:

```php
/**
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
 * Reason: Boolean flags are part of the established API pattern for filtering
 */
public function searchObjects(
    array $filters = [],
    bool $_rbac = true,
    bool $_multitenancy = true
): array {
    // ...
}
```

**Common suppressions:**
- `BooleanArgumentFlag` - Filter flags in API methods
- `ExcessiveMethodLength` - Complex business logic
- `CyclomaticComplexity` - Complex algorithms
- `NPathComplexity` - Complex decision paths
- `StaticAccess` - Framework static methods

## Test Coverage Strategy

OpenRegister uses a dual coverage approach to achieve 100% code coverage:

### Unit Tests (PHPUnit)

Unit tests verify individual classes in isolation. All external dependencies are mocked.

- **Config**: `phpunit-unit.xml` with `bootstrap-unit.php` (no Nextcloud server)
- **Base class**: `PHPUnit\Framework\TestCase` (NOT `Test\TestCase`)
- **Location**: `tests/Unit/` mirroring `lib/` structure
- **Run**: `composer test:unit`
- **Coverage**: `composer test:coverage`

**Key patterns:**
- Real entity instances (not mocks) for Nextcloud Entity subclasses — `__call` magic breaks PHPUnit 10+ mocking
- Real `ArrayLoader` instances (final class, cannot be mocked)
- Named arguments on PHPUnit API calls (`assertSame(expected: ..., actual: ...)`); positional arguments on Entity setters and on a mock's own `method()` and `expects()`, where a name fails at runtime
- `#[DataProvider]` for parameterized tests
- Test ALL code paths: if/else branches, try/catch, early returns, null checks

**Spec**: `openspec/specs/unit-test-coverage/spec.md`

### API Integration Tests (Newman/Postman)

Newman tests verify the full API surface end-to-end via HTTP requests.

- **Collections**: `tests/integration/*.postman_collection.json`
- **Run locally**: `cd tests/integration && ./run-tests.sh`
- **Dual storage**: `./run-dual-storage-tests.sh` (both Normal + Magic Mapper)
- **CI**: Runs against 4 combinations (PostgreSQL/MySQL x Normal/MagicMapper)

**Current coverage: 71 of 376 routes (18.9%)**

| Collection | Purpose |
|------------|---------|
| `openregister-crud.postman_collection.json` | Core CRUD operations |
| `openregister-referential-integrity.postman_collection.json` | Cascading delete tests |
| `magic-mapper-import.postman_collection.json` | Import tests |

**Spec**: `openspec/specs/api-test-coverage/spec.md`

### Code Coverage from Integration Tests (PCOV)

Integration tests can measure server-side code coverage using PCOV. This captures which PHP lines execute during API requests — complementing unit test coverage.

**How it works:**
1. A `coverage-prepend.php` script starts PCOV collection on every PHP request
2. A shutdown function writes `.cov` files to a temporary directory
3. After Newman runs, `phpcov merge` combines all `.cov` files into a clover report
4. The combined unit + API coverage shows total project coverage

**Setup:**
```bash
# Enable PCOV in PHP config (Docker)
echo "auto_prepend_file=/var/www/html/custom_apps/openregister/tests/integration/coverage-prepend.php" >> /usr/local/etc/php/conf.d/pcov.ini
echo "pcov.enabled=1" >> /usr/local/etc/php/conf.d/pcov.ini

# Run Newman tests (coverage collected automatically)
cd tests/integration && ./run-tests.sh

# Merge coverage files
phpcov merge --clover=coverage/api-clover.xml /tmp/openregister-coverage/

# Combine with unit test coverage
phpcov merge --clover=coverage/combined-clover.xml coverage/
```

### Mutation Testing (Infection)

Coverage says a line ran; a mutation score says a wrong result fails a test.
[Infection](https://infection.github.io/) lives in its own vendor-bin namespace
(`vendor-bin/infection`), so the main `composer.lock` is untouched. It needs a
coverage driver (PCOV or Xdebug). It is **not** a CI gate yet.

```bash
composer bin infection install
# Mutate named files against only the unit tests that name the class:
composer test:mutation -- lib/Service/Audit/PurposeGuard.php lib/Service/Rbac/DenyEntryMatcher.php
# No arguments: the whole infection.json5 source against the full Unit suite (slow).
composer test:mutation
```

Reports land in `vendor-bin/infection/vendor/run/<INFECTION_TAG or default>/`
(`infection-log.txt`, `infection-summary.txt`, `infection-log.json`,
`per-mutator.md`). `vendor-bin/infection/run.sh` explains its two workarounds:
Infection runs from its own directory (the project autoloader carries
nikic/php-parser v4 from Psalm, which shadows Infection's v5), and with
`OPENREGISTER_TEST_SKIP_NC=1` (Infection aborts the initial run on the first
STDERR byte, and `tests/bootstrap.php` prints a notice there).

**First score (Infection 0.35.10, PCOV, 9 Nov 2026), covered-code MSI per access class:**

| Class | Before | After | Mutants |
| --- | ---: | ---: | ---: |
| Service/Audit/PurposeGuard | 72% | 94% | 66 |
| Service/Deletion/DestroyRightService | 50% | 89% | 57 |
| Service/Rbac/DenyEntryMatcher | 66% | 98% | 48 |
| Service/Party/PartyIndicatorGuard | 65% | 96% | 47 |
| Service/Rbac/TokenGrantValidator | 67% | 97% | 67 |
| Service/Object/ObjectReadAccess | 68% | 100% | 20 |
| Service/Deletion/DeletedObjectAuthorizer | 80% | 98% | 47 |
| Service/Rbac/InheritedGrantLister | 60% | 90% | 30 |
| Service/Audit/HistoryEntryRedactor | 72% | 90% | 94 |
| Service/Rbac/AccessReviewGate | 95% | 96% | 70 |
| **All ten** | **71.4%** (384/538) | **94.3%** (515/546) | |

Mutation code coverage is 100% for each, so MSI equals covered-code MSI. A few
mutant counts grew because Infection only mutates covered lines and the new
tests cover more. The survivors left are equivalent (a `(string)` cast on a
getter that already returns a string, a `return false` whose removal falls
through to the same `false`) or log/message wording, not decisions; the
`*MutationTest.php` file next to each class's tests kills the rest.

### Coverage Guard

The `scripts/coverage-guard.php` script prevents coverage regressions. It compares the current clover report against `.coverage-baseline` and fails if coverage dropped.

```bash
# Check coverage hasn't regressed
composer coverage:check

# Update baseline after improvements
composer coverage:update
```

## Best Practices

### Before Committing
1. Run `composer phpqa` locally
2. Run `./tests/integration/run-tests.sh`
3. Fix all PHPCS errors (0 required)
4. Fix all Psalm errors (0 required)
5. Update documentation if needed

### Writing Unit Tests
1. Extend `PHPUnit\Framework\TestCase` — never `Test\TestCase`
2. Mock all dependencies — no database, no server
3. Test ALL code paths (if/else, try/catch, null checks)
4. Use `#[DataProvider]` for parameterized scenarios
5. Use real entity instances, not mocks (Entity `__call` limitation)
6. Verify side effects with `expects()` / `with()` / `willReturn()`

### Writing Newman Tests
1. Test both success and error paths for each endpoint
2. Always assert HTTP status code AND response body structure
3. Store IDs in collection variables for subsequent requests
4. Clean up created resources at the end of the collection
5. Test both storage modes (Normal + Magic Mapper)
6. Include descriptive test names for failure diagnostics

### Code Quality
1. Keep methods under 100 lines
2. Keep cyclomatic complexity under 10
3. Avoid else expressions (early returns)
4. Add PHPDoc blocks for all public methods
5. Use type hints everywhere

## Resources

- [GitHub Actions Documentation](https://docs.github.com/en/actions)
- [Newman CLI Documentation](https://learning.postman.com/docs/running-collections/using-newman-cli/command-line-integration-with-newman/)
- [PHPCS Documentation](https://github.com/squizlabs/PHP_CodeSniffer/wiki)
- [Psalm Documentation](https://psalm.dev/docs/)
- [PHPMD Documentation](https://phpmd.org/documentation/index.html)
- [PCOV Documentation](https://github.com/krakjoe/pcov)
- [phpcov Documentation](https://github.com/sebastianbergmann/phpcov)
