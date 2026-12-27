#!/usr/bin/env python3
"""Measure the objects API against its request budget (ConductionNL/openregister#17840).

Times list, search, read and create on one register and schema, warm, as the median of
five requests, at 1 and at N concurrent users. It also times one authenticated Nextcloud
request that OpenRegister does not handle (`/ocs/v2.php/cloud/user`). That baseline is what
every request pays before OpenRegister runs, so the figures can be read on any stack.

Usage:
    objects-api-budget.py --url http://127.0.0.1:8080 --user admin --password-file /opt/stack/admin-pass
        [--register perf] [--schema item] [--users 10] [--seed 30] [--json out.json] [--check]

With --check the script exits 1 when an operation at 1 user is over its budget:
300 ms for list, search and read, 500 ms for create.

Run it against a server without Xdebug: Xdebug in `develop` mode, as the cloud sandbox loads it,
adds 120 to 175 ms to every request on its own. Sign in with an app password rather than the
login password: Nextcloud checks a login password's hash on every request, which on its own adds
about 200 ms to every figure, the baseline included.

Only the standard library is used, so it runs in the cloud sandbox and in CI as it is.
"""

import argparse
import base64
import json
import statistics
import sys
import time
import urllib.error
import urllib.request
from concurrent.futures import ThreadPoolExecutor

BUDGET_MS = {"list": 300, "search": 300, "read": 300, "create": 500}
RUNS = 5
# Answers that ask the caller to retry: throttled (429), or a busy database (503, SQLite under concurrent writes).
REFUSED = (429, 503)


class Api:
    """A small client for the objects API with basic auth."""

    def __init__(self, url, user, password):
        self.url = url.rstrip("/")
        token = base64.b64encode(f"{user}:{password}".encode()).decode()
        self.headers = {
            "Authorization": f"Basic {token}",
            "OCS-APIRequest": "true",
            "Content-Type": "application/json",
            "Accept": "application/json",
        }

    def call(self, method, path, body=None):
        """Return (milliseconds, status, parsed body or None)."""
        data = None if body is None else json.dumps(body).encode()
        request = urllib.request.Request(self.url + path, data=data, method=method, headers=self.headers)
        start = time.perf_counter()
        try:
            with urllib.request.urlopen(request, timeout=60) as response:
                raw = response.read()
                status = response.status
        except urllib.error.HTTPError as error:
            raw = error.read()
            status = error.code
        elapsed = (time.perf_counter() - start) * 1000
        try:
            parsed = json.loads(raw) if raw else None
        except ValueError:
            parsed = None
        return elapsed, status, parsed


def ensure_target(api, register, schema, seed):
    """Create the register and schema when missing, seed objects, and return one object id."""
    base = "/index.php/apps/openregister/api"
    _, status, found = api.call("GET", f"{base}/objects/{register}/{schema}?_limit=1")
    if status == 404:
        _, _, created_schema = api.call("POST", f"{base}/schemas", {
            "title": schema.title(), "slug": schema,
            "properties": {
                "name": {"type": "string"},
                "amount": {"type": "integer"},
                "tags": {"type": "array", "items": {"type": "string"}},
            },
        })
        _, _, created_register = api.call("POST", f"{base}/registers", {"title": register.title(), "slug": register})
        api.call("PUT", f"{base}/registers/{created_register['id']}", {
            "title": register.title(), "slug": register, "schemas": [created_schema["id"]],
        })
        found = None

    total = (found or {}).get("total", 0) or 0
    for index in range(int(total), seed):
        api.call("POST", f"{base}/objects/{register}/{schema}", {"name": f"item {index}", "amount": index, "tags": ["a"]})

    _, _, page = api.call("GET", f"{base}/objects/{register}/{schema}?_limit=1")
    return page["results"][0]["@self"]["id"]


def operations(register, schema, object_id):
    """The operations measured, as (name, method, path, body)."""
    base = f"/index.php/apps/openregister/api/objects/{register}/{schema}"
    return [
        ("baseline", "GET", "/ocs/v2.php/cloud/user?format=json", None),
        ("list", "GET", f"{base}?_limit=20", None),
        ("search", "GET", f"{base}?_search=item&_limit=20", None),
        ("read", "GET", f"{base}/{object_id}", None),
        ("create", "POST", base, {"name": "budget probe", "amount": 1, "tags": []}),
    ]


def median_at(api, operation, users):
    """Median milliseconds of RUNS rounds, each `users` requests at once, after one warm-up round.

    Returns (median or None, refused): answers that ask the caller to come back later (429 when
    throttled, 503 when the database is busy, as SQLite answers concurrent writes) are counted,
    not timed, because they say nothing about how fast the API is. Any other error stops the run.
    """
    _, method, path, body = operation

    def one(_):
        elapsed, status, _ = api.call(method, path, body)
        if status >= 400 and status not in REFUSED:
            raise RuntimeError(f"{method} {path} answered {status}")
        return elapsed, status

    answers = []
    with ThreadPoolExecutor(max_workers=users) as pool:
        list(pool.map(one, range(users)))
        for _ in range(RUNS):
            answers.extend(pool.map(one, range(users)))
    timed = [elapsed for elapsed, status in answers if status not in REFUSED]
    throttled = len(answers) - len(timed)
    if timed == []:
        return None, throttled
    return round(statistics.median(timed)), throttled


def main():
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--url", default="http://127.0.0.1:8080")
    parser.add_argument("--user", default="admin")
    parser.add_argument("--password")
    parser.add_argument("--password-file")
    parser.add_argument("--register", default="perf")
    parser.add_argument("--schema", default="item")
    parser.add_argument("--users", type=int, default=10)
    parser.add_argument("--seed", type=int, default=30)
    parser.add_argument("--json")
    parser.add_argument("--check", action="store_true")
    args = parser.parse_args()

    password = args.password
    if password is None and args.password_file:
        with open(args.password_file, encoding="utf-8") as handle:
            password = handle.read().strip()
    if password is None:
        parser.error("give --password or --password-file")

    api = Api(args.url, args.user, password)
    object_id = ensure_target(api, args.register, args.schema, args.seed)

    results = {}
    throttled = {}
    for operation in operations(args.register, args.schema, object_id):
        name = operation[0]
        single, _ = median_at(api, operation, 1)
        crowd, crowd_throttled = median_at(api, operation, args.users)
        results[name] = {"1": single, str(args.users): crowd}
        throttled[name] = crowd_throttled

    baseline = results["baseline"]["1"]
    print(f"{'operation':<10}{'1 user':>10}{str(args.users) + ' users':>12}{'refused':>11}{'over baseline':>16}{'budget':>9}")
    for name, figures in results.items():
        budget = BUDGET_MS.get(name)
        over = "" if name == "baseline" else f"{figures['1'] - baseline} ms"
        crowd = "-" if figures[str(args.users)] is None else f"{figures[str(args.users)]} ms"
        print(f"{name:<10}{figures['1']:>8} ms{crowd:>12}{throttled[name]:>11}{over:>16}{(str(budget) + ' ms') if budget else '':>9}")

    if args.json:
        with open(args.json, "w", encoding="utf-8") as handle:
            json.dump({"users": args.users, "runs": RUNS, "medians_ms": results, "throttled": throttled, "budget_ms": BUDGET_MS}, handle, indent=2)

    if args.check:
        over_budget = [name for name, budget in BUDGET_MS.items() if results[name]["1"] > budget]
        if over_budget:
            print("over budget: " + ", ".join(over_budget))
            return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
