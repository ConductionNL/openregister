# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2

import importlib.util

import pytest

from openregister_client.generate import document_url, generate_models

FIXTURE = {
    "openapi": "3.1.0",
    "info": {"title": "zaken", "version": "1"},
    "paths": {},
    "components": {"schemas": {"zaak": {"type": "object", "properties": {"omschrijving": {"type": "string"}}, "required": ["omschrijving"]}}},
}


def test_the_document_url_asks_for_one_register_on_this_contract():
    assert document_url("https://x/", "zaken") == "https://x/index.php/apps/openregister/api/versions/1/oas?register=zaken"


def test_a_register_document_becomes_a_model_that_validates(tmp_path):
    pytest.importorskip("datamodel_code_generator")
    pydantic = pytest.importorskip("pydantic")
    source = generate_models(FIXTURE)
    path = tmp_path / "models.py"
    path.write_text(source)
    spec = importlib.util.spec_from_file_location("or_models", path)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    zaak = module.Zaak
    assert zaak(omschrijving="boom").omschrijving == "boom"
    with pytest.raises(pydantic.ValidationError):
        zaak()
