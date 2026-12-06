#!/usr/bin/env python3
"""Contract tests for the CSS-only deployment gate (no network or real site)."""
import importlib.util
import json
import pathlib
import tempfile
import unittest
from unittest.mock import patch

spec = importlib.util.spec_from_file_location('pull_design', pathlib.Path(__file__).with_name('pull-design.py'))
d = importlib.util.module_from_spec(spec)
spec.loader.exec_module(d)

class DesignTest(unittest.TestCase):
    def test_preview_promotion_rollback_and_drift(self):
        a,b,c = 'a'*40,'b'*40,'c'*40
        assets = {a:b'body{color:black}',b:b'body{color:blue}',c:b'body{color:red}'}
        desired = {'preview':a,'production':a}
        def fetch(url, limit):
            if url.endswith('/'+d.MANIFEST):
                return json.dumps(desired).encode()
            return assets[url.split('/')[5]]
        with tempfile.TemporaryDirectory() as t, patch.object(d,'fetch',side_effect=fetch), patch.object(d,'main_ref',return_value='d'*40):
            p=pathlib.Path(t)
            root,private=p/'www',p/'private'
            root.mkdir()
            (root/'portal-preview').mkdir()
            prod,prev=root/'style.css',root/'portal-preview/style.css'
            prod.write_bytes(assets[a])
            prev.write_bytes(assets[a])
            d.main(root,private)
            desired['preview']=b
            d.main(root,private)
            self.assertEqual(prev.read_bytes(),assets[b])
            self.assertEqual(prod.read_bytes(),assets[a])
            desired['production']=c
            with self.assertRaisesRegex(ValueError,'not been previewed'):
                d.main(root,private)
            self.assertEqual(prod.read_bytes(),assets[a])
            desired['production']=b
            d.main(root,private)
            self.assertEqual(prod.read_bytes(),assets[b])
            desired['production']=a
            d.main(root,private)
            self.assertEqual(prod.read_bytes(),assets[a])
            prod.write_bytes(b'local drift')
            with self.assertRaisesRegex(ValueError,'local drift'):
                d.main(root,private)

    def test_invalid_css(self):
        for bad in (b'',b' \n',b'\x00',b'\xff'):
            with self.assertRaises(ValueError):
                d.validate_css(bad)

if __name__ == '__main__':
    unittest.main()
