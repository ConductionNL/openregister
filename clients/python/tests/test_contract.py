# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2

import json
import re

import httpx

from openregister_client.contract import object_id, run_contract_suite
from openregister_client.generate import main


def instance(broken: str | None = None):
    """A small in-memory OpenRegister serving the routes the suite calls."""
    objects: dict[str, dict] = {}
    deleted: list[str] = []
    counter = {"next": 1}

    def handler(request: httpx.Request) -> httpx.Response:
        path = request.url.path.replace("/index.php/apps/openregister", "")
        method = request.method
        body = json.loads(request.content) if request.content else {}
        if broken is not None and re.search(broken, path):
            return httpx.Response(404, json={"message": "not found"})
        if path == "/api/versions":
            return httpx.Response(200, json={"versions": [{"version": "1", "status": "supported"}]})
        if path == "/api/capabilities":
            return httpx.Response(200, json={"contract": "1"})
        if method == "POST" and path in ("/api/registers", "/api/schemas"):
            counter["next"] += 1
            return httpx.Response(201, json={"id": counter["next"]})
        if method == "PUT" and path.startswith("/api/registers/"):
            return httpx.Response(200, json={})
        if method == "DELETE" and re.match(r"^/api/(registers|schemas)/", path):
            deleted.append(path)
            return httpx.Response(200, json={})
        if path == "/api/objects":
            return httpx.Response(200, json={"results": list(objects.values()), "total": len(objects)})
        match = re.match(r"^/api/objects/[^/]+/[^/]+(?:/([^/]+))?(?:/(audit-trails|files))?$", path)
        if match is None:
            return httpx.Response(404, json={"message": "no route"})
        oid, sub = match.groups()
        if sub is not None:
            return httpx.Response(200, json=[])
        if oid is None:
            if method == "POST":
                counter["next"] += 1
                obj = {**body, "id": f"obj-{counter['next']}"}
                objects[obj["id"]] = obj
                return httpx.Response(201, json=obj)
            return httpx.Response(200, json={"results": list(objects.values()), "total": len(objects)})
        obj = objects.get(oid)
        if obj is None:
            return httpx.Response(404, json={"message": "not found"})
        if method == "PATCH":
            obj.update(body)
        if method == "DELETE":
            del objects[oid]
            return httpx.Response(204)
        return httpx.Response(200, json=obj)

    return httpx.MockTransport(handler), deleted


def test_the_suite_passes_against_the_whole_surface_and_cleans_up():
    transport, deleted = instance()
    checks = run_contract_suite("https://cloud.example.nl", "admin", "p", transport=transport)
    assert [c for c in checks if not c.ok] == []
    assert [c.name for c in checks] == [
        "versions", "capabilities", "fixture", "objects.create", "objects.get", "objects.list",
        "objects.patch", "objects.search", "audit.forObject", "files.list", "objects.delete",
    ]
    assert len(deleted) == 2


def test_a_renamed_audit_route_fails_only_the_audit_check():
    transport, _ = instance(broken=r"/audit-trails$")
    checks = run_contract_suite("https://cloud.example.nl", "admin", "p", transport=transport)
    failed = [c for c in checks if not c.ok]
    assert [c.name for c in failed] == ["audit.forObject"]
    assert "404" in failed[0].detail


def test_a_failing_fixture_skips_the_object_checks():
    transport, deleted = instance(broken=r"^/api/schemas$")
    checks = run_contract_suite("https://cloud.example.nl", "admin", "p", transport=transport)
    assert [(c.name, c.ok) for c in checks] == [("versions", True), ("capabilities", True), ("fixture", False)]
    assert deleted == ["/api/registers/2"]


def test_object_id_reads_id_self_or_uuid():
    assert object_id({"id": 7}) == "7"
    assert object_id({"@self": {"id": "abc"}}) == "abc"
    assert object_id({"uuid": "u-1"}) == "u-1"
    assert object_id({}) is None


def test_contract_test_without_credentials_exits_2(monkeypatch, capsys):
    monkeypatch.delenv("OPENREGISTER_USER", raising=False)
    monkeypatch.delenv("OPENREGISTER_PASSWORD", raising=False)
    assert main(["contract-test", "--base-url", "https://cloud.example.nl"]) == 2
    assert "needs --user" in capsys.readouterr().err
