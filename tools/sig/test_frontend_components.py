#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Conduction <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
"""Tests of tools/sig/frontend_components.py on a small hand-checkable module graph."""
import os
import sys
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import frontend_components as fc  # noqa: E402


class SpecifierTest(unittest.TestCase):
    def test_every_import_form_is_read(self):
        text = """
import Foo from './Foo.vue'
import { a, b } from '@/store/store.js'
import './side-effect'
export { c } from '../shared/c'
const lazy = () => import('./Lazy.vue')
const old = require('./old')
import axios from '@nextcloud/axios'
"""
        self.assertEqual(fc.SPECIFIER.findall(text),
                         ["./Foo.vue", "@/store/store.js", "./side-effect", "../shared/c", "./Lazy.vue", "./old",
                          "@nextcloud/axios"])


class ResolveTest(unittest.TestCase):
    FILES = {"src/views/A.vue", "src/store/store.js", "src/shared/c/index.ts", "src/views/old.js"}

    def test_relative_alias_extension_and_index(self):
        self.assertEqual(fc.resolve("", "src/views/B.vue", "./A.vue", self.FILES), "src/views/A.vue")
        self.assertEqual(fc.resolve("", "src/views/B.vue", "./old", self.FILES), "src/views/old.js")
        self.assertEqual(fc.resolve("", "src/views/B.vue", "@/store/store", self.FILES), "src/store/store.js")
        self.assertEqual(fc.resolve("", "src/views/B.vue", "../shared/c", self.FILES), "src/shared/c/index.ts")

    def test_a_package_or_unknown_file_is_no_edge(self):
        self.assertIsNone(fc.resolve("", "src/views/B.vue", "@nextcloud/axios", self.FILES))
        self.assertIsNone(fc.resolve("", "src/views/B.vue", "./Missing", self.FILES))


class AreaTest(unittest.TestCase):
    def test_feature_words_decide_the_area(self):
        self.assertEqual(fc.area_of("src/views/register/RegisterDetail.vue"), "Core")
        self.assertEqual(fc.area_of("src/store/modules/search.ts"), "Search")
        self.assertEqual(fc.area_of("src/modals/webhook/EditWebhook.vue"), "Integrations")
        self.assertEqual(fc.area_of("src/views/logs/AuditTrailIndex.vue"), "Compliance")

    def test_a_file_without_a_feature_word_is_kernel(self):
        self.assertEqual(fc.area_of("src/App.vue"), "Kernel")
        self.assertEqual(fc.area_of("src/composables/sidebarToggle.js"), "Kernel")


if __name__ == "__main__":
    unittest.main()
