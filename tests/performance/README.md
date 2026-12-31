# OpenRegister Performance Test Suite

Deze test suite is ontworpen om performance regressions te detecteren in de OpenRegister API, specifiek voor de extend functionaliteit die geoptimaliseerd is voor betere performance.

## Overzicht

De performance optimalisaties die getest worden:
- ✅ **Bulk Preloading System** - Elimineert N+1 queries
- ✅ **ObjectCacheService** - Intelligent object caching  
- ✅ **Async Database Operations** - Concurrent database calls
- ✅ **Optimized Extend Handling** - Cache-based relationship loading

## Test Cases

| Test | Dataset | Timeout | Verwachte Performance |
|------|---------|---------|----------------------|
| Small Dataset | 10 items + extends | 5s | < 1s |
| Medium Dataset | 50 items + extends | 15s | < 10s |
| Large Dataset | 100 items + extends | 30s | < 25s |
| Basic API | 20 items (no extends) | 2s | < 1s |

## Installation

1. Installeer Newman CLI:
   ```bash
   npm install -g newman
   ```

2. Zorg dat de Docker container draait:
   ```bash
   docker ps | grep nextcloud
   ```

## Usage

### Lokale Tests
```bash
./run-performance-tests.sh local
```

### Staging Tests  
```bash
export STAGING_USERNAME='your-username'
export STAGING_PASSWORD='your-password'
./run-performance-tests.sh staging
```

### Production Tests
```bash
export PROD_USERNAME='your-username'
export PROD_PASSWORD='your-password'  
./run-performance-tests.sh production
```

## Test Results

Test resultaten worden opgeslagen in JSON formaat:
- `performance-results-YYYYMMDD-HHMMSS.json`

### Resultaten Interpreteren

**Succesvol (PASS):**
- Alle tests slagen binnen timeout
- Response times onder verwachte limieten
- Geen HTTP errors

**Gefaald (FAIL):**
- Tests timeout
- Response times boven limieten  
- HTTP errors (4xx, 5xx)

## CI/CD Integratie

### GitHub Actions
```yaml
- name: Run Performance Tests
  run: |
    npm install -g newman
    cd tests/performance
    ./run-performance-tests.sh local
```

### GitLab CI
```yaml
performance_tests:
  script:
    - npm install -g newman  
    - cd tests/performance
    - ./run-performance-tests.sh local
  artifacts:
    reports:
      junit: tests/performance/performance-results-*.json
```

## Troubleshooting

### Common Issues

**Newman not found:**
```bash
npm install -g newman
```

**Docker container not running:**
```bash
docker-compose up -d
```

**Tests timing out:**
- Check if optimizations are still in place
- Verify database performance
- Check for regression in recent commits

### Performance Regression Investigation

Als tests falen:

1. **Check Recent Changes:**
   ```bash
   git log --oneline -10
   ```

2. **Verify Optimizations:**
   - Bulk preloading logs
   - Cache hit rates
   - Database query counts

3. **Profile Performance:**
   ```bash
   docker logs master-nextcloud-1 | grep -E 'ObjectService|RenderObject'
   ```

## Monitoring

### Key Performance Metrics

- **Response Time**: < timeout limits
- **Query Count**: Should use bulk queries, not N+1
- **Cache Hit Rate**: > 70% voor repeated objects
- **Memory Usage**: Stable, geen geheugen lekken

### Performance Baselines

**Voor Optimalisaties:**
- 10 items + extends: ❌ Niet werkend
- 50 items + extends: ❌ Niet werkend  
- 100 items + extends: ❌ Niet werkend
- 500 items + extends: ❌ 12+ seconden

**Na Optimalisaties:**
- 10 items + extends: ✅ < 1 seconde
- 50 items + extends: ✅ < 5 seconden
- 100 items + extends: ✅ < 30 seconden  
- 500 items + extends: ✅ 168/500 items in 2 minuten

## Contributing

Bij het toevoegen van nieuwe features:

1. **Update Test Cases** - Voeg relevante performance tests toe
2. **Run Tests** - Zorg dat alle tests nog steeds slagen
3. **Document Changes** - Update deze README met nieuwe baselines

## Support

Voor vragen over performance testing:
- Check de logs: `docker logs master-nextcloud-1`
- Review performance commits in git history
- Contact het development team

## Objects API budget (`objects-api-budget.py`)

Times list, search, read and create on one register and schema (warm, median of five, at 1 and at N users), next to an authenticated Nextcloud request that OpenRegister does not handle. The difference with that baseline is OpenRegister's own share of the request. `--check` fails when an operation at 1 user is over budget (300 ms for list, search and read, 500 ms for create). Answers that ask the caller to retry (429 when throttled, 503 when the database is busy, as SQLite answers concurrent writes) are counted as refused, not timed.

Measure against a server without Xdebug. The cloud sandbox loads Xdebug in `develop` mode, which on its own adds about 120 ms to a read and 175 ms to a create. Start a second server with it off and point `--url` at it:

```bash
php -d memory_limit=1G -d xdebug.mode=off -S 127.0.0.1:8081 -t /opt/nextcloud-35
```

Sign in with an app password, not the login password. Nextcloud checks a login password's hash on every request, which adds about 200 ms to every figure, the baseline included; an app password costs a token lookup. Make one with `occ user:auth-tokens:add admin` and pass it in a file:

```bash
python3 tests/performance/objects-api-budget.py --url http://127.0.0.1:8080 --user admin --password-file /path/to/app-password --users 10 --check
```

Figures on the story's stack (27 Dec 2026): Nextcloud 35.0.4 on PostgreSQL 16, APCu, PHP-FPM 8.4 (20 workers) behind nginx, no Xdebug, `feature/performance` with this script at 56cc986f0. Median of five, warm, in ms:

| Operation | 1 user, app password | 10 users, app password | 1 user, login password | budget |
|---|---|---|---|---|
| baseline (Nextcloud alone) | 42 | 97 | 208 | |
| list | 47 | 117 | 229 | 300 |
| search | 55 | 136 | 227 | 300 |
| read | 51 | 120 | 229 | 300 |
| create | 62 | 142 | 236 | 500 |

At 10 users, 17 of the 60 searches were throttled with 429 (one account searching ten at a time); they are counted, not timed.

## First object read inside a request (`first-read-budget.php`)

An app's listener that reads one configuration object during a create pays for the first read of that schema in the request. The budget for that read is 10 ms. The script times two reads by id through `ObjectService::find()`, the way a listener calls it, and `--check` fails when the median first read is over budget.

Through the web server, in a warm PHP-FPM worker with APCu (the budget check):

```bash
ln -s "$PWD/tests/performance/first-read-budget.php" /opt/nextcloud-35/or-first-read-budget.php
php tests/performance/first-read-budget.php --url http://127.0.0.1:8080/or-first-read-budget.php --check
rm /opt/nextcloud-35/or-first-read-budget.php
```

On the command line, each run is its own process without the APCu cache that PHP-FPM workers share, so it shows the first read after a restart:

```bash
sudo -u www-data php tests/performance/first-read-budget.php --nextcloud /opt/nextcloud-35
```

On the stack above (27 Dec 2026), median of five: the first read takes 8.5 ms in a warm PHP-FPM worker and 28 ms on a cold cache; a later read of the same schema takes about 1 ms.
