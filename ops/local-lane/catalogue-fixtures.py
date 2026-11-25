#!/usr/bin/env python3
"""Populate only the isolated refactor lane with synthetic catalogue review data."""
import argparse
import base64
import json
import lane

parser = argparse.ArgumentParser()
parser.add_argument('--apply', action='store_true', required=True)
parser.parse_args()
lane.validate()
assert lane.META['lane'] == 'reader-refactor'
assets = {
    'uploads/pdf/catalogue-demo.pdf': base64.b64decode('JVBERi0xLjcKJcK1wrYKCjEgMCBvYmoKPDwvVHlwZS9DYXRhbG9nL1BhZ2VzIDIgMCBSPj4KZW5kb2JqCgoyIDAgb2JqCjw8L1R5cGUvUGFnZXMvQ291bnQgMS9LaWRzWzQgMCBSXT4+CmVuZG9iagoKMyAwIG9iago8PC9Gb250PDwvaGVsdiA1IDAgUj4+Pj4KZW5kb2JqCgo0IDAgb2JqCjw8L1R5cGUvUGFnZS9NZWRpYUJveFswIDAgNTk1IDg0Ml0vUm90YXRlIDAvUmVzb3VyY2VzIDMgMCBSL1BhcmVudCAyIDAgUi9Db250ZW50c1s2IDAgUl0+PgplbmRvYmoKCjUgMCBvYmoKPDwvVHlwZS9Gb250L1N1YnR5cGUvVHlwZTEvQmFzZUZvbnQvSGVsdmV0aWNhL0VuY29kaW5nL1dpbkFuc2lFbmNvZGluZz4+CmVuZG9iagoKNiAwIG9iago8PC9MZW5ndGggMTE5L0ZpbHRlci9GbGF0ZURlY29kZT4+CnN0cmVhbQp42iXLMQoCUQwE0D6nyA1MspsZF8RCsLETfidW+j8WWth4fuNKijBvEnnLoYmr1bgylDRtL9k8+vOj7tqGXnYJOAMLHB0TMizuYXPH4Fy6Cicu6JW3yJ/SmatbXSUjDDd45age/65k1LfXzv21neTY5CxfiPEhHgplbmRzdHJlYW0KZW5kb2JqCgp4cmVmCjAgNwowMDAwMDAwMDAwIDY1NTM1IGYgCjAwMDAwMDAwMTYgMDAwMDAgbiAKMDAwMDAwMDA2MiAwMDAwMCBuIAowMDAwMDAwMTE0IDAwMDAwIG4gCjAwMDAwMDAxNTUgMDAwMDAgbiAKMDAwMDAwMDI2MiAwMDAwMCBuIAowMDAwMDAwMzUxIDAwMDAwIG4gCgp0cmFpbGVyCjw8L1NpemUgNy9Sb290IDEgMCBSL0lEWzxDMjk4QzJBMjQ0NDNDMjlBQzNCNDQzQzI4MDI0QzM5Nj48MkRFMzgyNDc5QzNCODNDRjI0MUY1NDQ2RURFQjI1QjA+XT4+CnN0YXJ0eHJlZgo1MzkKJSVFT0YK'),
    'uploads_images/catalogue-demo.svg': '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 160 220"><rect width="160" height="220" fill="#f7f5ee"/><rect x="10" y="10" width="140" height="200" fill="none" stroke="#49754a"/><text x="80" y="95" text-anchor="middle" font-size="18" fill="#49754a">VARIANCE</text><text x="80" y="125" text-anchor="middle" font-size="12" fill="#663030">Démonstration</text></svg>'.encode(),
}
for name, contents in assets.items():
    path = lane.ROOT / '.lane' / name
    if path.exists():
        assert path.read_bytes() == contents, 'Unexpected fixture asset drift: ' + name
    else:
        with path.open('xb') as output:
            output.write(contents)
cid = lane.compose('ps', '-q', 'laravel').strip()
assert cid, 'Start the refactor lane first'
lane.run(lane.DOCKER + ['cp', str(lane.ROOT / 'ops/local-lane/catalogue-fixtures.php'), cid + ':/tmp/catalogue-fixtures.php'])
result = json.loads(lane.compose('exec', '-T', 'laravel', 'php', '/tmp/catalogue-fixtures.php'))
print(json.dumps(result, indent=2))
