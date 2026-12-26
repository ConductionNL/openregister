# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
"""The contract suite (design D-5).

Runs every call of the D-2 surface against a live instance, so a change to
OpenRegister that breaks this published client fails before it merges. It
creates its own register and schema, works on one object, and removes all
three again.
"""

from __future__ import annotations

import time
from collections.abc import Callable
from dataclasses import dataclass
from typing import Any

import httpx

from . import CONTRACT_VERSION, OpenRegisterClient, OpenRegisterError


@dataclass(frozen=True)
class ContractCheck:
    """The outcome of one check of the suite."""

    name: str
    ok: bool
    detail: str


def object_id(obj: Any) -> str | None:
    """The id of an object as the routes answer it: ``id``, ``@self.id`` or ``uuid``."""
    if not isinstance(obj, dict):
        return None
    self_block = obj.get("@self")
    value = obj.get("id")
    if value is None and isinstance(self_block, dict):
        value = self_block.get("id")
    if value is None:
        value = obj.get("uuid")
    return None if value is None else str(value)


def _entries(answer: Any) -> list[Any] | None:
    if isinstance(answer, list):
        return answer
    if isinstance(answer, dict) and isinstance(answer.get("results"), list):
        return list(answer["results"])
    return None


def run_contract_suite(
    base_url: str, user: str, password: str, *, transport: httpx.BaseTransport | None = None,
) -> list[ContractCheck]:
    """Run the suite and return one entry per check; a failing check never raises."""
    checks: list[ContractCheck] = []
    stamp = format(int(time.time() * 1000), "x")
    root = base_url.rstrip("/") + "/index.php/apps/openregister"
    # Fixture calls sit outside the client surface: the library never manages registers.
    admin = httpx.Client(
        auth=httpx.BasicAuth(user, password),
        headers={"Accept": "application/json", "OCS-APIRequest": "true", "API-Version": CONTRACT_VERSION},
        transport=transport,
    )
    client = OpenRegisterClient(base_url, user=user, password=password, transport=transport)

    def fixture(method: str, path: str, body: Any = None) -> Any:
        response = admin.request(method, root + path, json=body)
        if not response.is_success:
            raise RuntimeError(f"{method} {path} answered {response.status_code}")
        return response.json() if response.content else {}

    def check(name: str, run: Callable[[], str]) -> bool:
        try:
            checks.append(ContractCheck(name, True, run()))
            return True
        except Exception as error:  # noqa: BLE001 - every failure is a reported check
            checks.append(ContractCheck(name, False, str(error)))
            return False

    def versions() -> str:
        answer = client.versions()
        entries = answer if isinstance(answer, list) else answer.get("versions") if isinstance(answer, dict) else None
        if not isinstance(entries, list) or not any(
            isinstance(e, dict) and str(e.get("version")) == CONTRACT_VERSION for e in entries
        ):
            raise RuntimeError(f"the instance does not list contract {CONTRACT_VERSION}")
        return f"lists contract {CONTRACT_VERSION}"

    def capabilities() -> str:
        client.capabilities()
        return "answers"

    check("versions", versions)
    check("capabilities", capabilities)

    made: dict[str, str] = {}

    def make_fixture() -> str:
        reg = fixture("POST", "/api/registers", {"slug": f"contract-{stamp}", "title": f"Contract suite {stamp}"})
        made["register"] = str(reg["id"])
        sch = fixture("POST", "/api/schemas", {
            "slug": f"contract-item-{stamp}",
            "title": f"Contract suite item {stamp}",
            "properties": {"title": {"type": "string"}},
        })
        made["schema"] = str(sch["id"])
        fixture("PUT", f"/api/registers/{made['register']}", {"schemas": [sch["id"]]})
        return f"register {made['register']}, schema {made['schema']}"

    try:
        if check("fixture", make_fixture):
            _object_checks(client, made["register"], made["schema"], stamp, check)
    finally:
        # A failure while cleaning up is not a contract failure.
        for kind in ("register", "schema"):
            if kind in made:
                try:
                    fixture("DELETE", f"/api/{kind}s/{made[kind]}")
                except Exception:  # noqa: BLE001,S110
                    pass
        client.close()
        admin.close()
    return checks


def _object_checks(
    client: OpenRegisterClient, register: str, schema: str, stamp: str, check: Callable[[str, Callable[[], str]], bool],
) -> None:
    state: dict[str, str] = {}

    def create() -> str:
        found = object_id(client.objects.create(register, schema, {"title": f"first {stamp}"}))
        if found is None:
            raise RuntimeError("the answer carries no id")
        state["id"] = found
        return f"created {found}"

    if not check("objects.create", create):
        return
    oid = state["id"]

    def get() -> str:
        obj = client.objects.get(register, schema, oid)
        if object_id(obj) != oid or obj.get("title") != f"first {stamp}":
            raise RuntimeError("the object read back differs from the one created")
        return "reads the object back"

    def listing() -> str:
        found = _entries(client.objects.list(register, schema))
        if found is None or not any(object_id(o) == oid for o in found):
            raise RuntimeError("the list does not hold the object")
        return f"{len(found)} object(s)"

    def patch() -> str:
        obj = client.objects.patch(register, schema, oid, {"title": f"second {stamp}"})
        if not isinstance(obj, dict) or obj.get("title") != f"second {stamp}":
            raise RuntimeError("the patch did not change the title")
        return "changes the title"

    def search() -> str:
        found = _entries(client.objects.search({"_search": stamp}))
        if found is None:
            raise RuntimeError("the answer is not a page of results")
        return f"{len(found)} result(s)"

    def audit() -> str:
        found = _entries(client.audit.for_object(register, schema, oid))
        if found is None:
            raise RuntimeError("the answer is not a list of audit entries")
        return f"{len(found)} entr{'y' if len(found) == 1 else 'ies'}"

    def files() -> str:
        found = _entries(client.files.list(register, schema, oid))
        if found is None:
            raise RuntimeError("the answer is not a list of files")
        return f"{len(found)} file(s)"

    def delete() -> str:
        client.objects.delete(register, schema, oid)
        try:
            client.objects.get(register, schema, oid)
        except OpenRegisterError as error:
            if error.status == 404:
                return "the object is gone"
            raise
        raise RuntimeError("the object can still be read after the delete")

    for name, run in (
        ("objects.get", get), ("objects.list", listing), ("objects.patch", patch), ("objects.search", search),
        ("audit.forObject", audit), ("files.list", files), ("objects.delete", delete),
    ):
        check(name, run)
