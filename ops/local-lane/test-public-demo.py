"""Text integrity checks for the local-only page-marker boundary adaptation."""
import runpy
import unittest
from pathlib import Path
module=runpy.run_path(str(Path(__file__).with_name('public-demo.py')))
repair=module['repair_marker_boundaries']
MARKER=b'<span class="page-marker" data-image-name="2"><span class="page-number">276</span><img src="/img/settings/page_left.svg" /></span>'
class BoundaryRepair(unittest.TestCase):
    def test_valid_text_is_byte_identical(self):
        original='Déjà été — texte'.encode()+MARKER
        self.assertEqual(repair(original),(original,[]))
    def test_each_possible_multibyte_boundary(self):
        for character in ['é','€','𐐀']:
            value=character.encode()
            for offset in range(1,len(value)):
                with self.subTest(character=character,offset=offset):
                    original=b'avant '+value[:offset]+MARKER+value[offset:]+b' apres'
                    fixed,positions=repair(original)
                    self.assertEqual(fixed,b'avant '+value+MARKER+b' apres')
                    self.assertEqual(len(positions),1)
    def test_unrelated_invalid_encoding_is_rejected(self):
        with self.assertRaises(UnicodeDecodeError):repair(b'avant \xff apres')
    def test_non_page_markup_is_not_moved(self):
        with self.assertRaises(UnicodeDecodeError):repair(b'\xc3<em>\xa9</em>')
class DuplicateIds(unittest.TestCase):
    def test_only_second_id_attribute_is_removed(self):
        original=b'<a id="ad_2" href="#bd_2">one</a><a id="ad_2" href="#bd_2">two</a>'
        repaired,ids=module['remove_duplicate_ids'](original)
        self.assertEqual(repaired,b'<a id="ad_2" href="#bd_2">one</a><a href="#bd_2">two</a>')
        self.assertEqual(ids,['ad_2'])
    def test_text_and_distinct_ids_unchanged(self):
        original=b'<a id="a">id="a"</a><span id="b">text</span>'
        self.assertEqual(module['remove_duplicate_ids'](original),(original,[]))
if __name__=='__main__':unittest.main()
